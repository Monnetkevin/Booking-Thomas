<?php

namespace App\Services;

use App\Enums\SecurityEvent;
use App\Exceptions\Users\CaptchaRequiredException;
use App\Exceptions\Users\TwoFactorException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Security\DeviceService;
use App\Services\Security\HumanVerifier;
use App\Services\Security\SecurityLogService;
use App\Services\Security\TwoFactor\TwoFactorService;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Connexion des comptes du back-office (session « web » utilisée par Sanctum).
 */
class AuthService
{
    /** Tentatives autorisées par e-mail et adresse IP avant blocage temporaire. */
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Échecs autorisés sur un même compte, toutes adresses IP confondues : un attaquant qui
     * change d'adresse ne peut pas essayer des mots de passe sans fin.
     */
    public const MAX_ATTEMPTS_PER_ACCOUNT = 20;

    public const ACCOUNT_DECAY_SECONDS = 900;

    /** Échecs depuis une même adresse IP (en une heure) après lesquels le défi anti-robot est exigé. */
    public const CAPTCHA_AFTER_FAILURES = 3;

    public const CAPTCHA_DECAY_SECONDS = 3600;

    /** Compte dont le mot de passe vient d'être vérifié, en attente du second facteur. */
    private const PENDING = 'connexion_en_attente';

    public const PENDING_MINUTES = 5;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly StatefulGuard $guard,
        private readonly Hasher $hasher,
        private readonly TwoFactorService $twoFactor,
        private readonly DeviceService $devices,
        private readonly Session $session,
        private readonly HumanVerifier $humans,
        private readonly SecurityLogService $securityLog,
    ) {}

    /**
     * Vérifie l'e-mail et le mot de passe d'un compte actif, puis ouvre la session, sauf si la
     * double authentification est activée et que l'appareil n'est pas de confiance : le second
     * facteur est alors attendu 5 minutes ({@see completeTwoFactor()}). Le message d'erreur est le même que
     * l'e-mail existe ou non. Après 3 échecs depuis la même adresse IP, le défi anti-robot est
     * exigé avant même de vérifier le mot de passe.
     *
     * @throws ValidationException
     * @throws CaptchaRequiredException
     */
    public function login(string $email, string $password, bool $remember, ?string $ip, ?string $userAgent = null, ?string $deviceToken = null, ?string $captchaToken = null): LoginResult
    {
        $throttleKey = $this->throttleKey($email, $ip);
        $accountKey = 'compte|'.$this->throttleKey($email, null);
        $captchaKey = 'connexion-captcha|'.$ip;
        // Une connexion commencée et laissée en attente du code (autre compte, même navigateur)
        // ne doit pas pouvoir être finie avec le seul code après celle-ci.
        $this->session->forget(self::PENDING);
        $this->ensureIsNotRateLimited($throttleKey, self::MAX_ATTEMPTS, $email);
        $this->ensureIsNotRateLimited($accountKey, self::MAX_ATTEMPTS_PER_ACCOUNT, $email);
        if (RateLimiter::attempts($captchaKey) >= self::CAPTCHA_AFTER_FAILURES && ! $this->humans->verify($captchaToken, $ip)) {
            $this->securityLog->record(SecurityEvent::LoginThrottled, $email);

            throw new CaptchaRequiredException;
        }

        $user = $this->users->findByEmail($email);
        // Même coût de hachage que le compte existe ou non : le temps de réponse ne trahit rien.
        $passwordMatches = $this->hasher->check($password, $user->password ?? $this->dummyHash());

        if (! $user || ! $user->is_active || ! $passwordMatches) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);
            RateLimiter::hit($accountKey, self::ACCOUNT_DECAY_SECONDS);
            $captchaFailures = RateLimiter::hit($captchaKey, self::CAPTCHA_DECAY_SECONDS);
            $this->securityLog->record(SecurityEvent::LoginFailed, $email);

            // Défi exigé au prochain essai : signalé dès cet échec, le formulaire l'affiche tout de suite.
            throw ValidationException::withMessages(['email' => __('auth.failed')]
                + ($captchaFailures >= self::CAPTCHA_AFTER_FAILURES ? ['captcha' => __('auth.captcha_required', [], 'fr')] : []));
        }

        RateLimiter::clear($throttleKey);
        RateLimiter::clear($accountKey);
        // Compteur anti-robot de l'adresse IP non remis à zéro : une connexion réussie sur un
        // compte ne doit pas rouvrir les essais sur les autres. Il expire seul au bout d'une heure.
        if ($user->hasTwoFactor() && ! $this->devices->isTrusted($user, $deviceToken)) {
            $this->session->put(self::PENDING, [
                'user_id' => $user->id,
                'password' => $this->passwordFingerprint($user),
                'remember' => $remember,
                'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
            ]);

            return LoginResult::twoFactorRequired($user);
        }

        return $this->open($user, $remember, $deviceToken, $userAgent, $ip, trustDevice: false);
    }

    /**
     * Second facteur du compte dont le mot de passe vient d'être vérifié : ouvre la session et,
     * si demandé et permis au rôle, fait de l'appareil un appareil de confiance.
     *
     * @throws TwoFactorException aucun mot de passe vérifié depuis moins de 5 minutes
     * @throws ValidationException compte introuvable ou désactivé, code faux, trop d'essais
     */
    public function completeTwoFactor(string $code, bool $rememberDevice, ?string $deviceToken, ?string $userAgent, ?string $ip): LoginResult
    {
        $pending = $this->session->get(self::PENDING);
        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->session->forget(self::PENDING);

            throw TwoFactorException::sessionExpired();
        }

        // Mot de passe changé depuis (réinitialisé par le propriétaire) : l'ancien ne finit pas la connexion.
        $user = $this->users->find((int) $pending['user_id']);
        if ($user === null || ! $user->is_active || ! hash_equals((string) ($pending['password'] ?? ''), $this->passwordFingerprint($user))) {
            $this->securityLog->record(SecurityEvent::LoginFailed, $user?->email);

            throw ValidationException::withMessages(['code' => __('auth.failed')]);
        }
        $this->twoFactor->verify($user, $code);
        $this->session->forget(self::PENDING);

        return $this->open($user, (bool) $pending['remember'], $deviceToken, $userAgent, $ip, $rememberDevice);
    }

    /**
     * Ouvre la session et note l'appareil (alerte s'il est inconnu du compte). « Se souvenir de
     * moi » refusé au super admin, comme les appareils de confiance (il dispenserait du code).
     */
    private function open(User $user, bool $remember, ?string $deviceToken, ?string $userAgent, ?string $ip, bool $trustDevice): LoginResult
    {
        $this->guard->login($user, $remember && $user->role->allowsTrustedDevices());
        $deviceToken = $this->devices->recordLogin($user, $deviceToken, $userAgent, $ip, $trustDevice);
        $this->users->touchLastLogin($user);

        return LoginResult::authenticated($user, $deviceToken);
    }

    /** Empreinte du mot de passe vérifié, gardée dans la session plutôt que son hachage. */
    private function passwordFingerprint(User $user): string
    {
        return hash_hmac('sha256', (string) $user->password, (string) config('app.key'));
    }

    private function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= $this->hasher->make('mot-de-passe-factice');
    }

    public function logout(): void
    {
        $this->guard->logout();
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(string $throttleKey, int $maxAttempts, string $email): void
    {
        if (! RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            return;
        }
        $this->securityLog->record(SecurityEvent::LoginThrottled, $email);

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
        ])->status(429);
    }

    private function throttleKey(string $email, ?string $ip): string
    {
        return Str::transliterate(Str::lower($email).'|'.$ip);
    }
}

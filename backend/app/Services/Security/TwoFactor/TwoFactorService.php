<?php

namespace App\Services\Security\TwoFactor;

use App\Enums\AuditAction;
use App\Enums\SecurityEvent;
use App\Exceptions\Users\TwoFactorException;
use App\Models\User;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Security\DeviceService;
use App\Services\Security\SecurityLogService;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Facades\Cache as CacheLocks;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Double authentification par application (TOTP) : activation (secret, QR code, premier code),
 * vérification à la connexion (code ou code de secours à usage unique), nouveaux codes de
 * secours, réinitialisation par le super admin ou en ligne de commande. Personne ne la désactive
 * pour son propre compte.
 */
class TwoFactorService
{
    public const RECOVERY_CODES = 8;

    /**
     * Codes faux acceptés par compte en 15 minutes avant blocage : quelqu'un qui connaît le mot
     * de passe ne peut essayer qu'environ 480 codes par jour (≈ 0,15 % de chances).
     */
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 900;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly TotpAuthenticator $totp,
        private readonly DeviceService $devices,
        private readonly AuditLogger $audit,
        private readonly Hasher $hasher,
        private readonly Cache $cache,
        private readonly SecurityLogService $securityLog,
    ) {}

    /**
     * Nouveau secret, pas encore actif : il le devient au premier code confirmé.
     *
     * @return array{secret: string, uri: string, qr_svg: string}
     *
     * @throws TwoFactorException déjà activée
     * @throws ValidationException mot de passe faux
     */
    public function start(User $user, string $password): array
    {
        if ($user->hasTwoFactor()) {
            throw TwoFactorException::alreadyEnabled();
        }
        $this->ensurePassword($user, $password);
        $secret = $this->totp->generateSecret();
        $this->users->updateTwoFactor($user, ['two_factor_secret' => $secret]);
        $uri = $this->totp->provisioningUri((string) config('app.name'), $user->email, $secret);

        return ['secret' => $secret, 'uri' => $uri, 'qr_svg' => $this->totp->qrCodeSvg($uri)];
    }

    /**
     * Active la double authentification avec le premier code de l'application. Sous le verrou
     * du compte, compte relu dedans : un double envoi n'enregistre pas d'autres codes de secours
     * que ceux montrés.
     *
     * @return list<string> codes de secours, montrés une seule fois
     *
     * @throws TwoFactorException déjà activée ou pas commencée
     * @throws ValidationException code faux ou trop d'essais
     * @throws LockTimeoutException verrou toujours pris après 5 secondes
     */
    public function confirm(User $user, string $code): array
    {
        $code = $this->normalize($code);

        return $this->lock($user)->block(5, function () use ($user, $code): array {
            if ($user->refresh()->hasTwoFactor()) {
                throw TwoFactorException::alreadyEnabled();
            }
            if ($user->two_factor_secret === null) {
                throw TwoFactorException::notStarted();
            }
            $this->ensureIsNotRateLimited($user);
            $step = $this->totp->verify($user->two_factor_secret, $code, null);
            if ($step === null) {
                $this->fail($user);
            }
            $this->rememberStep($user, $step);
            RateLimiter::clear($this->throttleKey($user));

            $codes = $this->newRecoveryCodes();
            // Les cookies « se souvenir de moi » d'avant l'activation reconnecteraient sans code.
            $this->users->updateTwoFactor($user, ['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes, 'remember_token' => Str::random(60)]);
            $this->audit->record(AuditAction::UserTwoFactorEnabled, $user);

            return $codes;
        });
    }

    /**
     * Second facteur à la connexion : code de l'application (jamais deux fois le même) ou code
     * de secours (consommé). Tout se fait sous un verrou par compte, compte relu dedans : deux
     * requêtes simultanées ne valident pas le même code, et une rafale de requêtes parallèles
     * n'essaie pas plus de codes que le compteur n'en permet.
     *
     * @throws ValidationException code faux ou trop d'essais
     * @throws LockTimeoutException verrou toujours pris après 5 secondes
     */
    public function verify(User $user, string $code): void
    {
        $code = $this->normalize($code);
        $this->lock($user)->block(5, function () use ($user, $code): void {
            $this->ensureIsNotRateLimited($user);
            if ($user->refresh()->hasTwoFactor() && $user->two_factor_secret !== null
                && ($this->verifyTotp($user, $code) || $this->useRecoveryCode($user, $code))) {
                RateLimiter::clear($this->throttleKey($user));

                return;
            }

            $this->fail($user);
        });
    }

    /**
     * Nouveaux codes de secours (les anciens ne valent plus), mot de passe exigé.
     *
     * @return list<string>
     *
     * @throws TwoFactorException pas activée
     * @throws ValidationException mot de passe faux
     */
    public function regenerateRecoveryCodes(User $user, string $password): array
    {
        if (! $user->hasTwoFactor()) {
            throw TwoFactorException::notEnabled();
        }
        $this->ensurePassword($user, $password);
        $codes = $this->newRecoveryCodes();
        $this->users->updateTwoFactor($user, ['two_factor_recovery_codes' => $codes]);

        return $codes;
    }

    /**
     * Efface la double authentification, les appareils de confiance et les cookies « se souvenir
     * de moi » : le compte la réactivera, mot de passe à l'appui (une session ouverte sur un
     * appareil perdu ne suffit pas).
     */
    public function reset(User $user): void
    {
        $this->users->updateTwoFactor($user, ['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'remember_token' => Str::random(60)]);
        $this->devices->revokeTrust($user);
        $this->cache->forget($this->stepKey($user));
        $this->audit->record(AuditAction::UserTwoFactorReset, $user);
        $this->securityLog->record(SecurityEvent::TwoFactorReset, $user->email);
    }

    /**
     * Mot de passe du compte, avec son propre compteur d'essais : une session volée ne permet
     * pas de le deviner sans fin, ni de bloquer la connexion du propriétaire.
     *
     * @throws ValidationException mot de passe faux ou trop d'essais
     */
    private function ensurePassword(User $user, string $password): void
    {
        $this->ensureIsNotRateLimited($user, 'password');
        if (! $this->hasher->check($password, $user->password)) {
            $this->fail($user, 'password', __('auth.password'));
        }
    }

    /** Code tel que les applications l'affichent (« 123 456 ») : espaces retirées. */
    private function normalize(string $code): string
    {
        return (string) preg_replace('/\s+/', '', $code);
    }

    private function verifyTotp(User $user, string $code): bool
    {
        $lastStep = $this->cache->get($this->stepKey($user));
        $step = $this->totp->verify((string) $user->two_factor_secret, $code, is_int($lastStep) ? $lastStep : null);
        if ($step === null) {
            return false;
        }
        $this->rememberStep($user, $step);

        return true;
    }

    private function useRecoveryCode(User $user, string $code): bool
    {
        $code = Str::upper($code);
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $index => $candidate) {
            if (hash_equals($candidate, $code)) {
                unset($codes[$index]);
                $this->users->updateTwoFactor($user, ['two_factor_recovery_codes' => array_values($codes)]);

                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> 8 codes « XXXXX-XXXXX »
     */
    private function newRecoveryCodes(): array
    {
        return array_map(
            fn () => Str::upper(Str::random(5).'-'.Str::random(5)),
            range(1, self::RECOVERY_CODES),
        );
    }

    /** Dernier pas de temps utilisé : un code intercepté ne resert pas (fenêtre de ±30 s). */
    private function rememberStep(User $user, int $step): void
    {
        $this->cache->put($this->stepKey($user), $step, now()->addMinutes(5));
    }

    /**
     * @throws ValidationException
     */
    private function fail(User $user, string $field = 'code', ?string $message = null): never
    {
        RateLimiter::hit($this->throttleKey($user, $field), self::DECAY_SECONDS);
        $this->securityLog->record(SecurityEvent::TwoFactorFailed, $user->email);

        throw ValidationException::withMessages([$field => $message ?? __('users.two_factor.invalid_code', [], 'fr')]);
    }

    /**
     * @throws ValidationException
     */
    private function ensureIsNotRateLimited(User $user, string $field = 'code'): void
    {
        $key = $this->throttleKey($user, $field);
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->securityLog->record(SecurityEvent::LoginThrottled, $user->email);

            throw ValidationException::withMessages([
                $field => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ])->status(429);
        }
    }

    /**
     * Compteurs séparés pour les codes et pour le mot de passe redemandé (codes de secours, QR
     * code) : des mots de passe faux dans ces formulaires ne bloquent pas la connexion suivante.
     */
    private function throttleKey(User $user, string $field = 'code'): string
    {
        return 'double-authentification|'.($field === 'code' ? '' : $field.'|').$user->id;
    }

    /** Verrou par compte des vérifications de code. */
    private function lock(User $user): Lock
    {
        return CacheLocks::lock($this->stepKey($user).'|verrou', 10);
    }

    private function stepKey(User $user): string
    {
        return 'double-authentification-pas|'.$user->id;
    }
}

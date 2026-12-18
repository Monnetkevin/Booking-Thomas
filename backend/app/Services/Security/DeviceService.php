<?php

namespace App\Services\Security;

use App\Events\NewDeviceLogin;
use App\Models\User;
use App\Models\UserDevice;
use App\Repositories\Contracts\UserDeviceRepositoryInterface;
use Illuminate\Support\Str;

/**
 * Appareils des comptes, reconnus par un jeton aléatoire (cookie HttpOnly « device_id », un an ;
 * seule son empreinte SHA-256 est en base), jamais par l'adresse IP :
 * - connexion depuis un appareil inconnu : alerte ({@see NewDeviceLogin}) ;
 * - « se souvenir de cet appareil » : plus de code de double authentification pendant 30 jours
 *   (jamais pour le super admin).
 */
class DeviceService
{
    public const COOKIE = 'device_id';

    public const TRUST_DAYS = 30;

    public function __construct(private readonly UserDeviceRepositoryInterface $devices) {}

    /** Cet appareil dispense le compte du code (appareil de confiance, rôle autorisé). */
    public function isTrusted(User $user, ?string $token): bool
    {
        if (! $this->isWellFormed($token) || ! $user->role->allowsTrustedDevices()) {
            return false;
        }

        return $this->devices->find($user, hash('sha256', (string) $token))?->isTrusted() ?? false;
    }

    /**
     * Note la connexion réussie depuis cet appareil (nouveau jeton s'il n'en a pas) et, si
     * demandé et permis au rôle, en fait un appareil de confiance, sous un nouveau jeton choisi
     * par le serveur (jamais un jeton apporté par le navigateur) ; les autres comptes connectés
     * depuis ce navigateur suivent le nouveau jeton. Un appareil inconnu du compte déclenche
     * l'alerte, sauf à la toute première connexion du compte (à appeler avant de noter la date
     * de connexion) ; une alerte qui échoue (file d'attente indisponible) est journalisée sans
     * empêcher la connexion.
     *
     * @return string jeton à (re)poser dans le cookie
     */
    public function recordLogin(User $user, ?string $token, ?string $userAgent, ?string $ip, bool $trust): string
    {
        $token = $this->isWellFormed($token) ? (string) $token : Str::random(64);
        $attributes = [
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 250, ''),
            'ip' => $ip,
            'last_used_at' => now(),
        ];
        $device = $this->devices->find($user, hash('sha256', $token));
        if ($trust && $user->role->allowsTrustedDevices()) {
            $previousHash = hash('sha256', $token);
            $token = Str::random(64);
            $attributes['trusted_until'] = now()->addDays(self::TRUST_DAYS);
            // Même navigateur, même cookie pour tous ses comptes : aucun ne doit le croire inconnu.
            $this->devices->rehash($previousHash, hash('sha256', $token));
        }
        $attributes['token_hash'] = hash('sha256', $token);

        if ($device instanceof UserDevice) {
            $this->devices->update($device, $attributes);

            return $token;
        }

        $this->devices->create(['user_id' => $user->id, ...$attributes]);
        // Première connexion du compte : pas d'alerte (date gardée, même si ses appareils sont purgés).
        if ($user->last_login_at !== null) {
            rescue(fn () => NewDeviceLogin::dispatch($user, $attributes['user_agent'], $ip, now()->toImmutable()));
        }

        return $token;
    }

    public function revokeTrust(User $user): void
    {
        $this->devices->revokeTrust($user);
    }

    private function isWellFormed(?string $token): bool
    {
        return $token !== null && preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1;
    }
}

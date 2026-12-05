<?php

namespace App\Services\Security\TwoFactor;

use App\Models\User;
use App\Repositories\Contracts\TrustedDeviceRepositoryInterface;
use Illuminate\Support\Str;

/**
 * « Se souvenir de cet appareil » : après une double authentification réussie, un jeton
 * aléatoire (cookie HttpOnly, 30 jours) dispense de code sur cet appareil. Seule son empreinte
 * SHA-256 est en base. Jamais pour le super admin.
 */
class TrustedDeviceService
{
    public const COOKIE = 'trusted_device';

    public const DAYS = 30;

    public function __construct(private readonly TrustedDeviceRepositoryInterface $devices) {}

    /** Jeton à poser dans le cookie, ou null si le rôle ne le permet pas. */
    public function issue(User $user, ?string $userAgent, ?string $ip): ?string
    {
        if (! $user->role->allowsTrustedDevices()) {
            return null;
        }
        $token = Str::random(64);
        $this->devices->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 250, ''),
            'ip' => $ip,
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        return $token;
    }

    /** Cet appareil dispense le compte de code (jeton valable, rôle autorisé). */
    public function isTrusted(User $user, ?string $token): bool
    {
        if ($token === null || $token === '' || ! $user->role->allowsTrustedDevices()) {
            return false;
        }
        $device = $this->devices->findValid($user, hash('sha256', $token));
        if ($device === null) {
            return false;
        }
        $this->devices->touch($device);

        return true;
    }

    public function forgetAll(User $user): void
    {
        $this->devices->deleteForUser($user);
    }
}

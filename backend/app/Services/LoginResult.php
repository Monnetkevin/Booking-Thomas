<?php

namespace App\Services;

use App\Models\User;

/**
 * Issue d'une étape de connexion : session ouverte, ou second facteur attendu (mot de passe
 * juste, session pas encore ouverte). Après le second facteur, jeton éventuel de l'appareil de
 * confiance à poser en cookie.
 */
final readonly class LoginResult
{
    private function __construct(
        public User $user,
        public bool $twoFactorRequired,
        public ?string $trustedDeviceToken = null,
    ) {}

    public static function authenticated(User $user, ?string $trustedDeviceToken = null): self
    {
        return new self($user, false, $trustedDeviceToken);
    }

    public static function twoFactorRequired(User $user): self
    {
        return new self($user, true);
    }
}

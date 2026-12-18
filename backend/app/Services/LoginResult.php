<?php

namespace App\Services;

use App\Models\User;

/**
 * Issue d'une étape de connexion : session ouverte, ou second facteur attendu (mot de passe
 * juste, session pas encore ouverte). Session ouverte : jeton de l'appareil à (re)poser en cookie.
 */
final readonly class LoginResult
{
    private function __construct(
        public User $user,
        public bool $twoFactorRequired,
        public ?string $deviceToken = null,
    ) {}

    public static function authenticated(User $user, string $deviceToken): self
    {
        return new self($user, false, $deviceToken);
    }

    public static function twoFactorRequired(User $user): self
    {
        return new self($user, true);
    }
}

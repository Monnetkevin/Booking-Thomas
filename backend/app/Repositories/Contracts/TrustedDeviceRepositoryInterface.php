<?php

namespace App\Repositories\Contracts;

use App\Models\TrustedDevice;
use App\Models\User;

interface TrustedDeviceRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): TrustedDevice;

    /** Appareil non expiré de ce compte, retrouvé par l'empreinte de son jeton. */
    public function findValid(User $user, string $tokenHash): ?TrustedDevice;

    public function touch(TrustedDevice $device): void;

    /** Oublie tous les appareils du compte (mot de passe changé, double authentification réinitialisée). */
    public function deleteForUser(User $user): void;
}

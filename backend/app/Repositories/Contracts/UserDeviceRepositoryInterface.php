<?php

namespace App\Repositories\Contracts;

use App\Models\User;
use App\Models\UserDevice;

interface UserDeviceRepositoryInterface
{
    /** Appareil de ce compte, retrouvé par l'empreinte du jeton de son cookie. */
    public function find(User $user, string $tokenHash): ?UserDevice;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): UserDevice;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(UserDevice $device, array $attributes): void;

    /** Nouveau jeton d'un navigateur : les appareils de tous ses comptes passent à sa nouvelle empreinte. */
    public function rehash(string $fromHash, string $toHash): void;

    /** Plus aucun appareil de confiance pour ce compte (mot de passe changé, double authentification réinitialisée). */
    public function revokeTrust(User $user): void;
}

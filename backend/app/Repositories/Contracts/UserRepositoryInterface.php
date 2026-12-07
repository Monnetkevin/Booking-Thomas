<?php

namespace App\Repositories\Contracts;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

interface UserRepositoryInterface
{
    public function findByEmail(string $email): ?User;

    public function find(int $id): ?User;

    /**
     * Comptes de ces rôles, rôle par rôle dans l'ordre donné, puis par nom.
     *
     * @param  list<UserRole>  $roles
     * @return Collection<int, User>
     */
    public function byRoles(array $roles): Collection;

    /**
     * Comptes actifs d'un rôle : destinataires des notifications.
     *
     * @return Collection<int, User>
     */
    public function activeByRole(UserRole $role): Collection;

    /**
     * @param  list<UserRole>  $roles
     * @return Collection<int, User>
     */
    public function activeByRoles(array $roles): Collection;

    /** Au moins un compte de ce rôle, actif ou non. */
    public function existsWithRole(UserRole $role): bool;

    /** Note la connexion réussie (sans toucher à updated_at). */
    public function touchLastLogin(User $user): void;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User;

    /**
     * Champs de la double authentification (secret, codes de secours, date d'activation) et jeton
     * « se souvenir de moi », hors affectation de masse : aucune donnée de requête ne peut les
     * atteindre par update().
     *
     * @param  array{two_factor_secret?: string|null, two_factor_recovery_codes?: list<string>|null, two_factor_confirmed_at?: \DateTimeInterface|null, remember_token?: string}  $attributes
     */
    public function updateTwoFactor(User $user, array $attributes): User;

    /** Nouveau mot de passe et nouveau jeton « se souvenir de moi » (les anciens cookies ne valent plus). */
    public function updatePassword(User $user, string $password): User;
}

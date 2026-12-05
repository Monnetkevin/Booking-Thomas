<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Comptes du back-office : l'admin gère le ménage, le super admin gère les admins
 * ({@see UserRole::manageableRoles()}). Personne ne gère son propre rôle, donc
 * personne ne se désactive. Chacun règle ses propres préférences de notification.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->role->manageableRoles() !== [];
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, User $account): bool
    {
        return $user->canManage($account);
    }

    public function managePreferences(User $user, User $account): bool
    {
        return $user->is_active && $user->is($account);
    }
}

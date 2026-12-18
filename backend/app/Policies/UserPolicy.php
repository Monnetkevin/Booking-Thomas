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
        return $user->is_active && $user->role->visibleRoles() !== [];
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->role->manageableRoles() !== [];
    }

    public function update(User $user, User $account): bool
    {
        return $user->canManage($account);
    }

    /** Activer sa double authentification ou renouveler ses codes de secours : son propre compte seulement. */
    public function manageTwoFactor(User $user, User $account): bool
    {
        return $user->is_active && $user->is($account);
    }

    /** Réinitialiser la double authentification d'un autre compte : le super admin seul, jamais la sienne. */
    public function resetTwoFactor(User $user, User $account): bool
    {
        return $user->isActiveSuperAdmin() && in_array($account->role, $user->role->visibleRoles(), true);
    }

    public function managePreferences(User $user, User $account): bool
    {
        return $user->is_active && $user->is($account);
    }
}

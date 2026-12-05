<?php

namespace App\Enums;

/**
 * Rôles du back-office : le propriétaire des logements (admin) gère le site ; le ménage voit
 * son planning ; le super admin (un seul compte, créé en ligne de commande) gère les comptes
 * admin et la sécurité, sans aucun accès aux données du site. Le rôle Gestionnaire a été
 * retiré (décision du 2026-11-22), il pourra revenir.
 */
enum UserRole: string
{
    case SuperAdmin = 'superadmin';
    case Admin = 'admin';
    case Housekeeping = 'housekeeping';

    /**
     * Rôles des comptes que ce rôle invite, active, désactive et renomme : seule règle des
     * droits sur les comptes (Policy, validation et liste).
     *
     * @return list<self>
     */
    public function manageableRoles(): array
    {
        return match ($this) {
            self::SuperAdmin => [self::Admin],
            self::Admin => [self::Housekeeping],
            self::Housekeeping => [],
        };
    }

    /**
     * @return list<string>
     */
    public function manageableValues(): array
    {
        return array_map(fn (self $role) => $role->value, $this->manageableRoles());
    }
}

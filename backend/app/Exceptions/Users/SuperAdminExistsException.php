<?php

namespace App\Exceptions\Users;

use App\Exceptions\DomainException;

/** Création refusée : le compte super admin est unique. */
class SuperAdminExistsException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('users.errors.superadmin_exists', [], 'fr'));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'superadmin_exists';
    }
}

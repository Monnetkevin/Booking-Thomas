<?php

namespace App\Exceptions\Users;

use App\Exceptions\DomainException;

/** Action refusée sur un compte : envoyer un lien de mot de passe à un compte désactivé. */
class AccountLockoutException extends DomainException
{
    public function __construct(private readonly string $reason)
    {
        parent::__construct(__("users.errors.$reason", [], 'fr'));
    }

    public static function inactive(): self
    {
        return new self('inactive_account');
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return $this->reason;
    }
}

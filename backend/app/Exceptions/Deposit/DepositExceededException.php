<?php

namespace App\Exceptions\Deposit;

use App\Exceptions\DomainException;

/** Débit supérieur à ce qui reste de la caution. */
class DepositExceededException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('deposit.errors.exceeded', [], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'deposit_exceeded';
    }
}

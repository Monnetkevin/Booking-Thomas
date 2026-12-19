<?php

namespace App\Exceptions\Deposit;

use App\Exceptions\DomainException;

/** Banque qui refuse le débit ou demande la confirmation du voyageur : rien n'est débité. */
class DepositDeclinedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('deposit.errors.declined', [], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'deposit_declined';
    }
}

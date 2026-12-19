<?php

namespace App\Exceptions\Deposit;

use App\Exceptions\DomainException;

/** Caution impossible à débiter : avant l'arrivée, délai passé, séjour annulé ou carte retirée. */
class DepositNotChargeableException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('deposit.errors.not_chargeable', [], 'fr'));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'deposit_not_chargeable';
    }
}

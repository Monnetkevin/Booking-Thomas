<?php

namespace App\Exceptions\Deposit;

use App\Exceptions\DomainException;

/** Prestataire injoignable pendant le débit : rien n'est enregistré, le même envoi peut être refait. */
class DepositChargeFailedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('deposit.errors.charge_failed', [], 'fr'));
    }

    protected function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'deposit_charge_failed';
    }
}

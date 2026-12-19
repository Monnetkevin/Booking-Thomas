<?php

namespace App\Exceptions\Deposit;

use App\Exceptions\DomainException;
use App\Support\Money;

/** Débit précédent, resté sans réponse, qui avait abouti : l'hôte vérifie avant d'en demander un autre. */
class DepositAlreadyChargedException extends DomainException
{
    public function __construct(int $amount)
    {
        parent::__construct(__('deposit.errors.already_charged', ['amount' => Money::format($amount)], 'fr'));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'deposit_already_charged';
    }
}

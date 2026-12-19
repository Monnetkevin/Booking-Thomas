<?php

namespace App\Enums;

enum PaymentType: string
{
    case Payment = 'payment';
    case Refund = 'refund';
    /** Débit de la caution (dégât) : ni prix du séjour, ni revenu, ni encaissé à rembourser. */
    case Deposit = 'deposit';
    /** Remboursement, en tout ou partie, d'un débit de la caution. */
    case DepositRefund = 'deposit_refund';

    public function isRefund(): bool
    {
        return $this === self::Refund || $this === self::DepositRefund;
    }
}

<?php

namespace App\Services\Payment;

/** Remboursement fait chez le prestataire, au montant réellement rendu. */
final readonly class CardRefund
{
    public function __construct(
        public string $id,
        /** Montant rendu, en centimes. */
        public int $amount,
    ) {}
}

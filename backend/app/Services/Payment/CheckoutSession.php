<?php

namespace App\Services\Payment;

/** Page de paiement ouverte chez le prestataire. */
final readonly class CheckoutSession
{
    public function __construct(
        public string $id,
        /** Adresse vers laquelle rediriger le voyageur. */
        public string $url,
    ) {}
}

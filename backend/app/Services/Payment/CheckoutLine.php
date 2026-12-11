<?php

namespace App\Services\Payment;

/** Ligne du récapitulatif de la page de paiement, en centimes (jamais négative). */
final readonly class CheckoutLine
{
    public function __construct(
        public string $name,
        public int $amount,
        public ?string $description = null,
    ) {}
}

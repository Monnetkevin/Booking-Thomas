<?php

namespace App\Services\Booking;

/** Ce que l'hôte peut encore rembourser sur une réservation, et comment. */
final readonly class Refundable
{
    public function __construct(
        /** Encaissé net (paiements réussis moins remboursements), en centimes. */
        public int $paid,
        /** Paiement par carte (Stripe) où rendre l'argent ; null : remboursement versé hors ligne. Jamais exposé. */
        public ?string $cardPaymentIntentId,
    ) {}

    /** @return array{paid: int, by_card: bool} */
    public function toArray(): array
    {
        return ['paid' => $this->paid, 'by_card' => $this->cardPaymentIntentId !== null];
    }
}

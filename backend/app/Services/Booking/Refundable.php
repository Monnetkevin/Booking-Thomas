<?php

namespace App\Services\Booking;

/** Ce que l'hôte peut encore rembourser sur une réservation, et comment. */
final readonly class Refundable
{
    public function __construct(
        /** Encaissé net (paiements réussis moins remboursements), en centimes : plafond d'un remboursement versé hors ligne. */
        public int $paid,
        /** Paiement par carte (Stripe) où rendre l'argent ; null : remboursement versé hors ligne. Jamais exposé. */
        public ?string $cardPaymentIntentId = null,
        /** Ce que la carte peut encore rendre, au plus l'encaissé ; 0 sans carte. */
        public int $card = 0,
    ) {}

    /** @return array{paid: int, card: int|null} */
    public function toArray(): array
    {
        return ['paid' => $this->paid, 'card' => $this->cardPaymentIntentId !== null ? $this->card : null];
    }
}

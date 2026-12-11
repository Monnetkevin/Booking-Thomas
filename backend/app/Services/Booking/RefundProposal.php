<?php

namespace App\Services\Booking;

/**
 * Remboursement proposé à l'annulation (spec « Annulation et remboursement ») : le palier
 * du barème s'applique à l'hébergement et aux options, ménage et taxe de séjour sont
 * rendus en entier ; jamais plus que ce qui a été encaissé. L'admin peut l'ajuster.
 */
final readonly class RefundProposal
{
    public function __construct(
        /** Jours entre aujourd'hui et l'arrivée (négatif si le séjour a commencé). */
        public int $daysBeforeArrival,
        /** Part remboursée de l'hébergement et des options, selon le barème. */
        public int $percent,
        /** Montant dû selon le barème, en centimes. */
        public int $byPolicy,
        /** Déjà encaissé (paiements réussis moins remboursements), en centimes. */
        public int $paid,
        /** Paiement débité sur la carte (Stripe), où le remboursement est rendu ; null : versé hors ligne. Jamais exposé. */
        public ?string $cardPaymentIntentId = null,
        /** Ce qui reste du débit de la carte, seul montant que Stripe peut encore rendre. */
        public int $cardRemaining = 0,
    ) {}

    /** Montant proposé : celui du barème, plafonné à ce qui a été encaissé. */
    public function amount(): int
    {
        return min($this->byPolicy, $this->paid);
    }

    /** Part rendue sur la carte ; le reste (part réglée hors ligne) est à verser hors application. */
    public function card(): int
    {
        return $this->cardPaymentIntentId !== null ? min($this->amount(), $this->cardRemaining) : 0;
    }

    /**
     * @return array{days_before_arrival: int, percent: int, by_policy: int, paid: int, amount: int, card: int, offline: int}
     */
    public function toArray(): array
    {
        return [
            'days_before_arrival' => $this->daysBeforeArrival,
            'percent' => $this->percent,
            'by_policy' => $this->byPolicy,
            'paid' => $this->paid,
            'amount' => $this->amount(),
            'card' => $this->card(),
            'offline' => $this->amount() - $this->card(),
        ];
    }
}

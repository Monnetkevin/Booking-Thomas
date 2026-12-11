<?php

namespace App\Services\Payment;

use App\Enums\PaymentEventKind;

/** Événement de paiement d'une réservation, traduit depuis l'événement du prestataire. */
final readonly class PaymentEvent
{
    public function __construct(
        public PaymentEventKind $kind,
        /** Référence de la réservation (BT-…), portée par les métadonnées ; null : retrouvée par le paiement. */
        public ?string $reference,
        public ?string $paymentIntentId = null,
        /** Montant autorisé ou du remboursement échoué, en centimes. */
        public int $amount = 0,
        /** Page terminée : la carte est bien autorisée, prête à être débitée. */
        public bool $authorized = false,
        /** Remboursement Stripe concerné (re_…), pour un remboursement échoué. */
        public ?string $refundId = null,
        /** Page de paiement terminée (cs_…), comparée à celle de la réservation. */
        public ?string $sessionId = null,
    ) {}
}

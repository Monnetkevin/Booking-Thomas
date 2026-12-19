<?php

namespace App\Services\Payment;

use App\Enums\PaymentType;
use App\Exceptions\Payment\RefundFailedException;
use App\Models\Booking;
use App\Repositories\Contracts\BookingRepositoryInterface;

/**
 * Remboursement sur la carte, sous le verrou du logement et en dernier dans la transaction : un
 * refus de Stripe annule tout. Un remboursement de l'application = un remboursement Stripe,
 * relié par son identifiant (un refus après coup le retrouve, webhook refund.failed). La clé
 * d'idempotence vient de l'appelant (fenêtre de l'hôte, annulation) et est enregistrée avec le
 * remboursement, ici et chez Stripe : un nouvel essai après une réponse perdue reprend le même
 * remboursement, même après 24 h, à son montant. Les remboursements ne se font que depuis
 * l'application.
 */
class CardRefunder
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * L'appelant tient le verrou du logement et a relu les paiements de la réservation.
     *
     * @param  bool  $byGuest  demandé par le voyageur : message d'erreur dans sa langue
     * @param  PaymentType  $type  remboursement du séjour, ou d'un débit de la caution
     * @param  string|null  $stripeKey  clé qui retrouve le remboursement chez Stripe, si elle diffère de celle enregistrée
     * @return int montant réellement rendu, en centimes
     *
     * @throws RefundFailedException remboursement refusé ou prestataire injoignable : rien n'est enregistré
     */
    public function refund(Booking $booking, string $paymentIntentId, int $amount, string $idempotencyKey, bool $byGuest = false, PaymentType $type = PaymentType::Refund, ?string $stripeKey = null): int
    {
        try {
            $refund = $this->gateway->refund($paymentIntentId, $amount, $stripeKey ?? $idempotencyKey, "$idempotencyKey-$amount");
        } catch (PaymentUnavailableException $e) {
            report($e);

            throw new RefundFailedException(byGuest: $byGuest);
        }
        // Montant réellement rendu : celui d'un remboursement déjà fait avec cette clé peut
        // différer (palier du barème franchi depuis l'essai dont la réponse s'est perdue).
        $this->bookings->recordRefund($booking, $refund->amount, $paymentIntentId, $refund->id, $idempotencyKey, $type);

        return $refund->amount;
    }
}

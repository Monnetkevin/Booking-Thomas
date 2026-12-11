<?php

namespace App\Services\Payment;

use App\Enums\PaymentType;
use App\Exceptions\Payment\RefundFailedException;
use App\Models\Booking;
use App\Models\Payment;
use App\Repositories\Contracts\BookingRepositoryInterface;

/**
 * Remboursement sur la carte, sous le verrou du logement et en dernier dans la transaction : un
 * refus de Stripe annule tout. Un remboursement de l'application = un remboursement Stripe,
 * relié par son identifiant (un refus après coup le retrouve, webhook refund.failed). La clé
 * d'idempotence est le rang du remboursement sur ce paiement : après une réponse perdue, rien
 * n'est enregistré, et le nouvel essai reprend le même rang, donc le même remboursement chez
 * Stripe, jamais un second. Les remboursements ne se font que depuis l'application.
 */
class CardRefunder
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly PaymentGateway $gateway,
    ) {}

    /**
     * Paiements de la réservation chargés et relus sous le verrou.
     *
     * @param  bool  $byGuest  demandé par le voyageur : message d'erreur dans sa langue
     *
     * @throws RefundFailedException remboursement refusé ou prestataire injoignable : rien n'est enregistré
     */
    public function refund(Booking $booking, string $paymentIntentId, int $amount, bool $byGuest = false): void
    {
        $rank = $booking->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::Refund && $payment->stripe_payment_intent_id === $paymentIntentId)
            ->count() + 1;
        try {
            $refundId = $this->gateway->refund($paymentIntentId, $amount, "refund-{$paymentIntentId}-{$rank}");
        } catch (PaymentUnavailableException $e) {
            report($e);

            throw new RefundFailedException(byGuest: $byGuest);
        }
        $this->bookings->recordRefund($booking, $amount, $paymentIntentId, $refundId);
    }
}

<?php

namespace App\Services\Booking;

use App\Enums\AuditAction;
use App\Enums\PaymentType;
use App\Exceptions\Payment\RefundFailedException;
use App\Exceptions\Refund\RefundExceedsPaidException;
use App\Mail\RefundIssuedGuest;
use App\Models\Booking;
use App\Models\Payment;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Notifications\HostNotifier;
use App\Services\Payment\CardRefunder;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\DB;

/**
 * Remboursement décidé par l'hôte, total ou partiel, pour n'importe quelle raison (geste,
 * souci pendant le séjour, trop-perçu), sans toucher à la réservation : au plus
 * l'encaissé net, rendu sur la carte si elle a été débitée, sinon noté comme versé hors ligne.
 */
class BookingRefundService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly RefundCalculator $calculator,
        private readonly CardRefunder $cardRefunder,
        private readonly AuditLogger $audit,
        private readonly HostNotifier $host,
        private readonly Mailer $mailer,
    ) {}

    /**
     * Ce qui reste à rembourser (paiements chargés). Payée par carte : au plus ce qui reste du
     * débit de cette carte, seul paiement sur lequel Stripe peut rendre (une part réglée hors
     * ligne en plus se rend hors de l'application).
     */
    public function refundable(Booking $booking): Refundable
    {
        $paid = $this->calculator->paid($booking);
        $card = $this->calculator->cardPayment($booking);
        if ($card !== null) {
            $charged = (int) $booking->payments
                ->first(fn (Payment $payment) => $payment->type === PaymentType::Payment && $payment->stripe_payment_intent_id === $card)
                ?->amount;
            $paid = min($paid, $charged - $this->bookings->cardRefunded($card));
        }

        return new Refundable(max(0, $paid), $card);
    }

    /**
     * Rembourse $amount centimes. Sous le verrou du logement (celui de l'annulation) :
     * encaissé relu, remboursement enregistré puis rendu sur la carte en dernier (un refus de
     * Stripe annule tout).
     *
     * @param  string|null  $message  message au voyageur (e-mail) ; pas au journal, qui n'est pas
     *                                effacé à l'anonymisation
     *
     * @throws RefundExceedsPaidException plus que l'encaissé
     * @throws RefundFailedException carte non remboursée : rien n'est enregistré
     */
    public function refund(Booking $booking, int $amount, ?string $message, bool $notifyGuest): Booking
    {
        $refundable = DB::transaction(function () use ($booking, $amount): Refundable {
            $this->availability->lockApartment($booking->apartment_id);
            $refundable = $this->refundable($this->bookings->loadDetails($booking));
            if ($amount > $refundable->paid) {
                throw new RefundExceedsPaidException;
            }
            $this->bookings->recordRefund($booking, $amount, $refundable->cardPaymentIntentId);
            if ($refundable->cardPaymentIntentId !== null) {
                $this->cardRefunder->settle($refundable->cardPaymentIntentId);
            }

            return $refundable;
        });

        $byCard = $refundable->cardPaymentIntentId !== null;
        $this->audit->record(AuditAction::BookingRefunded, $booking, null, ['refunded' => $amount, 'by_card' => $byCard]);
        if ($notifyGuest && filled($booking->guest_email)) {
            $this->mailer->to([['email' => $booking->guest_email, 'name' => $booking->guest_name]])
                ->queue(new RefundIssuedGuest($booking, $amount, $byCard, $message, $this->host->recipients()[0] ?? null));
        }

        return $booking->refresh();
    }
}

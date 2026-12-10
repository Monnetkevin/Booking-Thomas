<?php

namespace App\Services\Booking;

use App\Enums\AuditAction;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Events\StayScheduleChanged;
use App\Exceptions\Booking\BookingNotCancellableException;
use App\Exceptions\Booking\RefundChangedException;
use App\Exceptions\Payment\RefundFailedException;
use App\Mail\BookingCancelledGuest;
use App\Models\Booking;
use App\Models\Payment;
use App\Notifications\Host\BookingCancelledByGuestNotification;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BlockConflictService;
use App\Services\Housekeeping\StayChange;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Annulation d'une réservation confirmée, par l'hôte (back-office) ou par le voyageur (page
 * de suivi) : nuits libérées, conflits qu'elles portaient levés, ménage prévenu, journal.
 * Le remboursement suit le barème copié dans la réservation : rendu sur la carte (Stripe) si
 * elle a été débitée, sinon noté comme versé hors ligne.
 */
class BookingCancellationService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly AvailabilityService $availabilityService,
        private readonly BlockConflictService $conflicts,
        private readonly RefundCalculator $refunds,
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $audit,
        private readonly HostNotifier $host,
        private readonly NotificationDispatcher $notifications,
        private readonly Mailer $mailer,
    ) {}

    /** Remboursement si l'on annule aujourd'hui (paiements chargés). */
    public function propose(Booking $booking): RefundProposal
    {
        return $this->refunds->propose($this->bookings->loadDetails($booking), CarbonImmutable::instance(Date::today()));
    }

    /** Montant remboursé, pour une réservation annulée ; null sinon (paiements chargés). */
    public function refunded(Booking $booking): ?int
    {
        if ($booking->status !== BookingStatus::Cancelled) {
            return null;
        }

        return (int) $this->bookings->loadDetails($booking)->payments
            ->filter(fn (Payment $payment) => $payment->type === PaymentType::Refund && $payment->status === PaymentStatus::Succeeded)
            ->sum('amount');
    }

    /**
     * Remboursement si le voyageur annule aujourd'hui, ou null s'il ne peut pas annuler en ligne.
     * Il le peut pour une réservation confirmée, payée par carte (remboursée chez Stripe), dont le
     * séjour n'a pas commencé ; une réservation réglée hors ligne s'annule auprès de l'hôte, qui
     * rend lui-même l'argent.
     */
    public function guestRefund(Booking $booking): ?RefundProposal
    {
        if ($booking->status !== BookingStatus::Confirmed || ! $booking->arrival->isAfter(Date::today())) {
            return null;
        }
        $proposal = $this->propose($booking);

        return $proposal->cardPaymentIntentId !== null ? $proposal : null;
    }

    /**
     * Annulation par le voyageur, au remboursement qu'il a vu : s'il a changé entre-temps
     * (palier franchi à minuit), rien n'est annulé et la page affiche le nouveau montant.
     *
     * @throws BookingNotCancellableException plus annulable en ligne (séjour commencé, déjà annulée, réglée hors ligne)
     * @throws RefundChangedException montant affiché dépassé
     * @throws RefundFailedException carte non remboursée : la réservation reste confirmée
     */
    public function cancelByGuest(Booking $booking, int $expectedRefund): Booking
    {
        $proposal = $this->guestRefund($booking) ?? throw new BookingNotCancellableException(byGuest: true);
        if ($proposal->amount() !== $expectedRefund) {
            throw new RefundChangedException;
        }

        $this->cancel($booking, $proposal, ['by' => 'guest'], byGuest: true);
        $this->notifications->dispatch(new BookingCancelledByGuestNotification($booking, $proposal->amount()));
        $this->notifyGuest($booking);

        return $booking->refresh();
    }

    /** E-mail d'annulation au voyageur, s'il a une adresse ; renvoie s'il est parti. */
    public function notifyGuest(Booking $booking): bool
    {
        if (blank($booking->guest_email)) {
            return false;
        }
        $this->mailer->to([['email' => $booking->guest_email, 'name' => $booking->guest_name]])
            ->queue(new BookingCancelledGuest($booking, $this->host->recipients()[0] ?? null));

        return true;
    }

    /**
     * Annule une réservation confirmée et enregistre le remboursement du barème : les revenus
     * d'une réservation annulée en tiennent compte. Payée par carte, elle est remboursée chez
     * Stripe en dernier dans la transaction, comme le débit à la validation : un refus de
     * Stripe annule tout et la réservation reste confirmée ; une fois Stripe d'accord, il ne
     * reste que la validation de la transaction. Le statut, changé sous verrou, empêche un
     * second remboursement.
     *
     * @param  array<string, mixed>  $audit  précisions du journal (auteur, voyageur prévenu)
     * @param  bool  $byGuest  par le voyageur : refusée si le séjour a commencé entre-temps, messages dans sa langue
     *
     * @throws BookingNotCancellableException réservation qui n'est plus confirmée
     * @throws RefundFailedException
     */
    public function cancel(Booking $booking, RefundProposal $proposal, array $audit, bool $byGuest = false): void
    {
        $cancelled = DB::transaction(function () use ($booking, $proposal, $byGuest): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $block = $this->availability->bookingBlock($booking);
            if (! $this->bookings->cancelIfConfirmed($booking, $byGuest ? Date::today() : null)) {
                return false;
            }
            $this->availability->releaseBooking($booking);
            $this->conflicts->release($booking->apartment_id, $booking->arrival, $booking->departure);
            if ($proposal->amount() > 0) {
                $this->bookings->recordRefund($booking, $proposal->amount(), $proposal->cardPaymentIntentId);
                if ($proposal->cardPaymentIntentId !== null) {
                    $this->refundCard($proposal->cardPaymentIntentId, $proposal->amount(), $byGuest);
                }
            }
            if ($block !== null) {
                StayScheduleChanged::dispatch(StayChange::cancelled($block));
            }

            return true;
        });
        if (! $cancelled) {
            throw new BookingNotCancellableException(byGuest: $byGuest);
        }

        $this->availabilityService->flushApartment($booking->apartment_id);
        $this->audit->record(AuditAction::BookingCancelled, $booking,
            ['status' => 'confirmed'],
            ['status' => 'cancelled', 'refunded' => $proposal->amount(), 'by_card' => $proposal->cardPaymentIntentId !== null, ...$audit],
        );
    }

    /**
     * Remboursement sur la carte : un seul par paiement (voir PaymentGateway::refund).
     *
     * @throws RefundFailedException
     */
    private function refundCard(string $paymentIntentId, int $amount, bool $byGuest): void
    {
        try {
            $this->gateway->refund($paymentIntentId, $amount);
        } catch (PaymentUnavailableException $e) {
            report($e);

            throw new RefundFailedException(byGuest: $byGuest);
        }
    }
}

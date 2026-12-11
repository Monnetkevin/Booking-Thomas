<?php

namespace App\Services\Booking;

use App\Enums\AuditAction;
use App\Enums\BookingStatus;
use App\Events\StayScheduleChanged;
use App\Exceptions\Booking\BookingNotCancellableException;
use App\Exceptions\Booking\RefundChangedException;
use App\Exceptions\Payment\RefundFailedException;
use App\Mail\BookingCancelledGuest;
use App\Models\Booking;
use App\Notifications\Host\BookingCancelledByGuestNotification;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BlockConflictService;
use App\Services\Housekeeping\StayChange;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payment\CardRefunder;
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
        private readonly CardRefunder $cardRefunder,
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
        return $booking->status === BookingStatus::Cancelled ? $this->refunds->refunded($this->bookings->loadDetails($booking)) : null;
    }

    /**
     * Remboursement si le voyageur annule aujourd'hui, ou null s'il ne peut pas annuler en ligne.
     * Il le peut pour une réservation confirmée, dont le séjour n'a pas commencé et dont la carte
     * couvre tout le remboursement (rendu chez Stripe) ; une réservation réglée hors ligne, même en
     * partie, s'annule auprès de l'hôte, qui rend lui-même cette part.
     */
    public function guestRefund(Booking $booking): ?RefundProposal
    {
        if ($booking->status !== BookingStatus::Confirmed || ! $booking->arrival->isAfter(Date::today())) {
            return null;
        }
        $proposal = $this->propose($booking);

        return $proposal->refundable->cardPaymentIntentId !== null && $proposal->card() === $proposal->amount() ? $proposal : null;
    }

    /**
     * Annulation par le voyageur, au remboursement qu'il a vu : s'il a changé entre-temps
     * (palier franchi à minuit), rien n'est annulé et la page affiche le nouveau montant. Tout est
     * vérifié sous le verrou (voir cancel()) : un double envoi reçoit « plus annulable ».
     *
     * @throws BookingNotCancellableException plus annulable en ligne (séjour commencé, déjà annulée, réglée hors ligne)
     * @throws RefundChangedException montant affiché dépassé
     * @throws RefundFailedException carte non remboursée : la réservation reste confirmée
     */
    public function cancelByGuest(Booking $booking, int $expectedRefund): Booking
    {
        $proposal = $this->cancel($booking, ['by' => 'guest'], $expectedRefund);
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
     * second remboursement. Le remboursement est calculé sous le verrou, celui des remboursements
     * de l'hôte : un geste fait entre-temps est relu, le remboursement reste plafonné à l'encaissé.
     *
     * @param  array<string, mixed>  $audit  précisions du journal (auteur, voyageur prévenu)
     * @param  int|null  $expectedRefund  par le voyageur, le remboursement qu'il a vu : refusée s'il
     *                                    ne peut plus annuler en ligne (guestRefund) ou si le montant a
     *                                    changé entre-temps, messages dans sa langue
     *
     * @throws BookingNotCancellableException réservation qui n'est plus confirmée (ou plus annulable par le voyageur)
     * @throws RefundChangedException montant vu par le voyageur dépassé
     * @throws RefundFailedException
     */
    public function cancel(Booking $booking, array $audit, ?int $expectedRefund = null): RefundProposal
    {
        $byGuest = $expectedRefund !== null;
        $proposal = DB::transaction(function () use ($booking, $byGuest, $expectedRefund): ?RefundProposal {
            $this->availability->lockApartment($booking->apartment_id);
            $proposal = $byGuest ? $this->guestRefund($booking->refresh()) : $this->propose($booking);
            if ($proposal === null) {
                return null;
            }
            if ($byGuest && $proposal->amount() !== $expectedRefund) {
                throw new RefundChangedException;
            }
            $block = $this->availability->bookingBlock($booking);
            if (! $this->bookings->cancelIfConfirmed($booking)) {
                return null;
            }
            $this->availability->releaseBooking($booking);
            $this->conflicts->release($booking->apartment_id, $booking->arrival, $booking->departure);
            // Sur la carte, au plus ce qui reste de son débit ; le reste (part réglée hors ligne)
            // est noté hors ligne. La carte en dernier : un refus de Stripe annule tout. Une seule
            // annulation par réservation, donc une seule clé : un remboursement déjà fait avec elle
            // est repris, jamais versé une seconde fois (refusé s'il était d'un autre montant).
            $card = $proposal->card();
            if ($proposal->amount() > $card) {
                $this->bookings->recordRefund($booking, $proposal->amount() - $card);
            }
            if ($card > 0) {
                $this->cardRefunder->refund($booking, (string) $proposal->refundable->cardPaymentIntentId, $card, "cancel-{$booking->reference}", $byGuest);
            }
            if ($block !== null) {
                StayScheduleChanged::dispatch(StayChange::cancelled($block));
            }

            return $proposal;
        });
        if ($proposal === null) {
            throw new BookingNotCancellableException(byGuest: $byGuest);
        }

        $this->availabilityService->flushApartment($booking->apartment_id);
        $this->audit->record(AuditAction::BookingCancelled, $booking,
            ['status' => 'confirmed'],
            ['status' => 'cancelled', 'refunded' => $proposal->amount(), 'by_card' => $proposal->card() > 0, ...$audit],
        );

        return $proposal;
    }
}

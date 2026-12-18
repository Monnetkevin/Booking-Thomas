<?php

namespace App\Services\Booking;

use App\Enums\AuditAction;
use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\PaymentStatus;
use App\Exceptions\Booking\BookingNotAwaitingApprovalException;
use App\Exceptions\Coupon\CouponLimitReachedException;
use App\Exceptions\Payment\CaptureFailedException;
use App\Models\Booking;
use App\Notifications\Host\ApprovalReminderNotification;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Coupon\CouponRedeemer;
use App\Services\Ical\IcalImportService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;
use Illuminate\Support\Facades\DB;

/**
 * Décision de l'hôte sur une réservation payée (carte autorisée). Valider : calendriers des
 * plateformes relus, carte débitée, réservation confirmée (e-mails avec le PDF). Refuser :
 * nuits libérées, autorisation annulée, aucun débit. Sans réponse, un rappel part à mi-délai
 * et la réservation est refusée à l'échéance.
 */
class BookingApprovalService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $lifecycle,
        private readonly IcalImportService $imports,
        private readonly PaymentGateway $gateway,
        private readonly NotificationDispatcher $notifications,
        private readonly AuditLogger $audit,
        private readonly AvailabilityRepositoryInterface $availability,
        private readonly CouponRedeemer $coupons,
    ) {}

    /**
     * @throws BookingNotAwaitingApprovalException plus à valider (ou nuits prises à la relecture)
     * @throws CouponLimitReachedException code promo épuisé par d'autres réservations validées
     * @throws CaptureFailedException carte non débitée : la réservation reste à valider
     */
    public function approve(Booking $booking): Booking
    {
        $this->ensureAwaitingApproval($booking);

        // Dernière relecture des plateformes : un séjour sur ces nuits fait refuser la réservation.
        $this->imports->refreshApartment($booking->apartment_id);

        // Verrou du logement, celui que prend tout refus (BookingService::decline) : la carte
        // n'est débitée que si la réservation attend toujours l'hôte, jamais après un refus. Après
        // le débit, seulement des écritures en base : si elles échouaient, le webhook du débit
        // (payment_intent.succeeded) confirme la réservation.
        $captured = DB::transaction(function () use ($booking): bool {
            $this->availability->lockApartment($booking->apartment_id);
            $this->ensureAwaitingApproval($booking->refresh());
            if (! $this->coupons->withinLimits($booking)) {
                throw new CouponLimitReachedException;
            }

            $paymentIntentId = $this->bookings->authorizationOf($booking);
            if ($paymentIntentId === null) {
                return false;
            }
            try {
                $this->gateway->capture($paymentIntentId);
            } catch (PaymentUnavailableException $e) {
                report($e);

                return false;
            }
            $this->bookings->updatePaymentStatus($paymentIntentId, PaymentStatus::Succeeded);
            // Journal dans la transaction, comme le refus : gardé même si un e-mail échoue ensuite.
            $this->audit->record(AuditAction::BookingApproved, $booking);
            $this->lifecycle->confirm($booking);

            return true;
        });

        if (! $captured) {
            throw new CaptureFailedException;
        }

        return $booking->refresh();
    }

    /**
     * @throws BookingNotAwaitingApprovalException déjà validée ou refusée
     */
    public function decline(Booking $booking): Booking
    {
        if (! $this->lifecycle->decline($booking, DeclineReason::Host)) {
            throw new BookingNotAwaitingApprovalException;
        }

        return $booking;
    }

    /**
     * Rappel urgent à l'hôte pour chaque réservation à valider arrivée à mi-délai, seulement si
     * elle attend toujours en base (mise à jour conditionnelle) : jamais après une validation ou
     * un refus faits entre-temps.
     *
     * @return int nombre de rappels envoyés
     */
    public function remindDueApprovals(): int
    {
        return $this->bookings->approvalsToRemind(now(), now()->addHours(BookingService::REMINDER_HOURS))
            ->filter(fn (Booking $booking) => $this->bookings->transition($booking, BookingStatus::AwaitingApproval, ['approval_reminded_at' => now()]))
            ->each(fn (Booking $booking) => $this->notifications->dispatch(new ApprovalReminderNotification($booking)))
            ->count();
    }

    /**
     * Refuse les réservations restées sans réponse de l'hôte dans le délai : aucun débit.
     *
     * @return int nombre de réservations refusées
     */
    public function declineOverdueApprovals(): int
    {
        return $this->bookings->overdueApprovals(now())
            ->filter(fn (Booking $booking) => $this->lifecycle->decline($booking, DeclineReason::Timeout))
            ->count();
    }

    /** À valider et dans le délai (expires_at) : passé l'échéance, le voyageur a été promis un refus sans frais. */
    private function ensureAwaitingApproval(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::AwaitingApproval || $booking->expires_at === null || $booking->expires_at->isPast()) {
            throw new BookingNotAwaitingApprovalException;
        }
    }
}

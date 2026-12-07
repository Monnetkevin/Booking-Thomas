<?php

namespace App\Services\Booking;

use App\Enums\AuditAction;
use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\IcalSyncTrigger;
use App\Enums\PaymentStatus;
use App\Exceptions\Booking\BookingNotAwaitingApprovalException;
use App\Exceptions\Payment\CaptureFailedException;
use App\Models\Booking;
use App\Notifications\Host\ApprovalReminderNotification;
use App\Notifications\Host\CaptureFailedNotification;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Repositories\Contracts\IcalFeedRepositoryInterface;
use App\Services\Audit\AuditLogger;
use App\Services\Ical\IcalImportService;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;

/**
 * Décision de l'hôte sur une réservation payée (carte autorisée). Valider : calendriers des
 * plateformes relus, carte débitée, réservation confirmée (e-mails avec le PDF). Refuser :
 * nuits libérées, autorisation annulée, aucun débit. Sans réponse, un rappel part à mi-délai
 * et la réservation est refusée à l'échéance (BookingService::declineOverdueApprovals).
 */
class BookingApprovalService
{
    /** Rappel à l'hôte quand il reste ce délai pour répondre (12 h sur 24). */
    public const REMINDER_HOURS = 12;

    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $lifecycle,
        private readonly IcalFeedRepositoryInterface $feeds,
        private readonly IcalImportService $imports,
        private readonly PaymentGateway $gateway,
        private readonly NotificationDispatcher $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws BookingNotAwaitingApprovalException plus à valider (ou nuits prises à la relecture)
     * @throws CaptureFailedException carte non débitée : la réservation reste à valider
     */
    public function approve(Booking $booking): Booking
    {
        $this->ensureAwaitingApproval($booking);

        // Dernière relecture des plateformes : un séjour sur ces nuits fait refuser la réservation.
        foreach ($this->feeds->importableFor($booking->apartment_id) as $feed) {
            $this->imports->sync($feed, IcalSyncTrigger::Manual);
        }
        $this->ensureAwaitingApproval($booking->refresh());

        $paymentIntentId = $this->bookings->authorizationOf($booking);
        try {
            if ($paymentIntentId === null) {
                throw new PaymentUnavailableException("Aucune autorisation pour {$booking->reference}.");
            }
            $this->gateway->capture($paymentIntentId);
        } catch (PaymentUnavailableException $e) {
            report($e);
            $this->notifications->dispatch(new CaptureFailedNotification($booking));

            throw new CaptureFailedException;
        }

        $this->bookings->updatePaymentStatus($paymentIntentId, PaymentStatus::Succeeded);
        $this->lifecycle->confirm($booking);
        $this->audit->record(AuditAction::BookingApproved, $booking);

        return $booking;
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
     * Rappel urgent à l'hôte pour chaque réservation à valider arrivée à mi-délai.
     *
     * @return int nombre de rappels envoyés
     */
    public function remindDueApprovals(): int
    {
        $due = $this->bookings->approvalsDueBefore(now()->addHours(self::REMINDER_HOURS));
        foreach ($due as $booking) {
            $this->bookings->update($booking, ['approval_reminded_at' => now()]);
            $this->notifications->dispatch(new ApprovalReminderNotification($booking));
        }

        return $due->count();
    }

    private function ensureAwaitingApproval(Booking $booking): void
    {
        if ($booking->status !== BookingStatus::AwaitingApproval) {
            throw new BookingNotAwaitingApprovalException;
        }
    }
}

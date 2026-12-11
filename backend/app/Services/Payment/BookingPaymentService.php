<?php

namespace App\Services\Payment;

use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentStatus;
use App\Jobs\CancelPaymentAuthorization;
use App\Models\Booking;
use App\Notifications\Host\RefundFailedNotification;
use App\Notifications\Host\UnexpectedCaptureNotification;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingService;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\DB;

/**
 * Effets d'un événement de paiement sur la réservation. Chaque traitement est rejouable
 * sans effet de plus (transitions conditionnelles, autorisation enregistrée une fois).
 *
 * - Paiement étranger (autre page de paiement, autre montant) : jamais enregistré, autorisation
 *   annulée, réservation inchangée. Débit ou annulation d'un autre paiement que le sien : ignoré.
 * - Page terminée, carte autorisée, sur la page et pour le total de la réservation : nuits bloquées et réservation à valider par l'hôte
 *   (jamais confirmée directement), même expirée entre-temps. Nuits prises par un autre
 *   paiement, logement plus en ligne ou arrivée passée : refusée, autorisation annulée,
 *   voyageur et hôte prévenus.
 * - Page fermée sans paiement : réservation expirée.
 * - Montant débité (validation par l'hôte) : paiement réussi, réservation confirmée ; débit
 *   sur une réservation refusée ou expirée : alerte urgente à l'hôte.
 * - Autorisation annulée : paiement marqué annulé ; réservation encore à valider refusée.
 * - Remboursement refusé par la banque : marqué échoué, hôte prévenu.
 */
class BookingPaymentService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $bookingService,
        private readonly NotificationDispatcher $notifications,
        private readonly AvailabilityRepositoryInterface $availability,
    ) {}

    public function handle(PaymentEvent $event): void
    {
        $booking = $event->reference !== null
            ? $this->bookings->findByReference($event->reference)
            : $this->bookings->findByPaymentIntent((string) $event->paymentIntentId);
        if ($booking === null) {
            return;
        }

        match ($event->kind) {
            PaymentEventKind::CheckoutCompleted => $this->authorized($booking, $event),
            PaymentEventKind::CheckoutExpired => $this->bookingService->expire($booking),
            PaymentEventKind::PaymentCaptured => $this->captured($booking, $event),
            PaymentEventKind::AuthorizationCanceled => $this->canceled($booking, $event),
            PaymentEventKind::RefundFailed => $this->refundFailed($booking, $event),
        };
    }

    private function authorized(Booking $booking, PaymentEvent $event): void
    {
        // Paiement non abouti (refusé, en cours) : rien à faire, la réservation expirera.
        if (! $event->authorized || $event->paymentIntentId === null) {
            return;
        }
        if ($event->sessionId !== $booking->stripe_checkout_session_id || $event->amount !== $booking->total_amount) {
            CancelPaymentAuthorization::dispatch($event->paymentIntentId);

            return;
        }
        $this->bookings->recordAuthorization($booking, $event->paymentIntentId, $event->amount);

        if ($this->bookingService->awaitApproval($booking)) {
            return;
        }

        // Paiement non retenu : jamais de paiement sans réservation, elle est refusée sans débit.
        $this->bookingService->refusePayment($booking);
    }

    /**
     * @throws PaymentNotReadyException débit reçu avant l'autorisation (événements dans le
     *                                  désordre) : le job sera repris
     */
    private function captured(Booking $booking, PaymentEvent $event): void
    {
        if ($booking->status === BookingStatus::Pending) {
            throw new PaymentNotReadyException("Débit reçu avant l'autorisation de {$booking->reference}.");
        }
        if (! $this->isAuthorizationOf($booking, $event)) {
            return;
        }
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Succeeded);
        $this->bookingService->confirm($booking);

        // Débit sur une réservation refusée ou expirée (capture faite dans le tableau de bord
        // Stripe) : argent encaissé sans séjour, l'hôte décide du remboursement.
        if (in_array($booking->refresh()->status, [BookingStatus::Declined, BookingStatus::Expired], true)) {
            $this->notifications->dispatch(new UnexpectedCaptureNotification($booking));
        }
    }

    /**
     * Remboursement refusé par la banque après coup : il est marqué échoué, retrouvé par son
     * identifiant Stripe (l'encaissé remonte d'autant, comme chez Stripe), et l'hôte est prévenu,
     * l'argent est à rendre autrement. Sous le verrou du logement, celui des remboursements.
     * Événement renvoyé : rien à marquer, rien de plus.
     */
    private function refundFailed(Booking $booking, PaymentEvent $event): void
    {
        $failed = DB::transaction(function () use ($booking, $event): bool {
            $this->availability->lockApartment($booking->apartment_id);

            return $this->bookings->markRefundFailed((string) $event->refundId);
        });
        if ($failed) {
            $this->notifications->dispatch(new RefundFailedNotification($booking, $event->amount));
        }
    }

    /** Autorisation annulée chez Stripe : une réservation encore à valider est refusée. */
    private function canceled(Booking $booking, PaymentEvent $event): void
    {
        if (! $this->isAuthorizationOf($booking, $event)) {
            return;
        }
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Canceled);
        $this->bookingService->decline($booking, DeclineReason::AuthorizationCanceled);
    }

    /** Paiement enregistré pour la réservation : un autre (paiement étranger annulé) ne la change pas. */
    private function isAuthorizationOf(Booking $booking, PaymentEvent $event): bool
    {
        return $event->paymentIntentId === $this->bookings->authorizationOf($booking);
    }
}

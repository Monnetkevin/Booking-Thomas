<?php

namespace App\Services\Payment;

use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentStatus;
use App\Mail\BookingDeclinedGuest;
use App\Models\Booking;
use App\Notifications\Host\LatePaymentNotification;
use App\Notifications\Host\UnexpectedCaptureNotification;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingService;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\Mail;

/**
 * Effets d'un événement de paiement sur la réservation. Chaque traitement est rejouable
 * sans effet de plus (transitions conditionnelles, autorisation enregistrée une fois).
 *
 * - Page terminée, carte autorisée : réservation à valider par l'hôte (jamais confirmée
 *   directement). Déjà expirée : nuits reprises si elles sont libres, sinon autorisation
 *   annulée ; l'hôte est alerté dans les deux cas.
 * - Page fermée sans paiement : réservation expirée, nuits libérées.
 * - Montant débité (validation par l'hôte) : paiement réussi, réservation confirmée ; débit
 *   sur une réservation refusée ou expirée : alerte urgente à l'hôte.
 * - Autorisation annulée : paiement marqué annulé ; réservation encore à valider refusée.
 */
class BookingPaymentService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $bookingService,
        private readonly PaymentGateway $gateway,
        private readonly NotificationDispatcher $notifications,
        private readonly HostNotifier $host,
    ) {}

    /**
     * @throws PaymentUnavailableException annulation d'autorisation impossible : à rejouer
     */
    public function handle(PaymentEvent $event): void
    {
        $booking = $this->bookings->findByReference($event->reference);
        if ($booking === null) {
            return;
        }

        match ($event->kind) {
            PaymentEventKind::CheckoutCompleted => $this->authorized($booking, $event),
            PaymentEventKind::CheckoutExpired => $this->bookingService->expire($booking),
            PaymentEventKind::PaymentCaptured => $this->captured($booking, $event),
            PaymentEventKind::AuthorizationCanceled => $this->canceled($booking, $event),
        };
    }

    private function authorized(Booking $booking, PaymentEvent $event): void
    {
        // Paiement non abouti (refusé, en cours) : rien à faire, la réservation expirera.
        if (! $event->authorized || $event->paymentIntentId === null) {
            return;
        }
        $this->bookings->recordAuthorization($booking, $event->paymentIntentId, $event->amount);

        if ($this->bookingService->awaitApproval($booking) || $booking->status !== BookingStatus::Expired) {
            return;
        }

        // Paiement arrivé après l'expiration : jamais de paiement sans réservation. Nuits reprises :
        // l'hôte reçoit « réservation à valider » ; sinon autorisation annulée, tous deux prévenus.
        if ($this->bookingService->reinstate($booking)) {
            return;
        }
        $this->gateway->cancelAuthorization($event->paymentIntentId);
        $this->bookings->updatePaymentStatus($event->paymentIntentId, PaymentStatus::Canceled);
        $this->notifications->dispatch(new LatePaymentNotification($booking));
        if (filled($booking->guest_email)) {
            Mail::to($booking->guest_email, $booking->guest_name)->queue(new BookingDeclinedGuest($booking, $this->host->recipients()[0] ?? null));
        }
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
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Succeeded);
        $this->bookingService->confirm($booking);

        // Débit sur une réservation refusée ou expirée (capture faite dans le tableau de bord
        // Stripe) : argent encaissé sans séjour, l'hôte décide du remboursement.
        if (! in_array($booking->refresh()->status, [BookingStatus::Confirmed, BookingStatus::Completed], true)) {
            $this->notifications->dispatch(new UnexpectedCaptureNotification($booking));
        }
    }

    /** Autorisation annulée chez Stripe : une réservation encore à valider est refusée. */
    private function canceled(Booking $booking, PaymentEvent $event): void
    {
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Canceled);
        $this->bookingService->decline($booking, DeclineReason::AuthorizationCanceled);
    }
}

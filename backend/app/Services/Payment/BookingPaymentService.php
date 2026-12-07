<?php

namespace App\Services\Payment;

use App\Enums\BookingStatus;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Notifications\Host\LatePaymentNotification;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingService;
use App\Services\Notifications\NotificationDispatcher;

/**
 * Effets d'un événement de paiement sur la réservation. Chaque traitement est rejouable
 * sans effet de plus (transitions conditionnelles, autorisation enregistrée une fois).
 *
 * - Page terminée, carte autorisée : réservation à valider par l'hôte (jamais confirmée
 *   directement). Déjà expirée : nuits reprises si elles sont libres, sinon autorisation
 *   annulée ; l'hôte est alerté dans les deux cas.
 * - Page fermée sans paiement : réservation expirée, nuits libérées.
 * - Montant débité (validation par l'hôte) : paiement réussi, réservation confirmée.
 * - Autorisation annulée : paiement marqué annulé.
 */
class BookingPaymentService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $bookingService,
        private readonly PaymentGateway $gateway,
        private readonly NotificationDispatcher $notifications,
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
            PaymentEventKind::AuthorizationCanceled => $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Canceled),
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

        // Paiement arrivé après l'expiration : jamais de paiement sans réservation.
        $reinstated = $this->bookingService->reinstate($booking);
        if (! $reinstated) {
            $this->gateway->cancelAuthorization($event->paymentIntentId);
            $this->bookings->updatePaymentStatus($event->paymentIntentId, PaymentStatus::Canceled);
        }
        $this->notifications->dispatch(new LatePaymentNotification($booking, $reinstated));
    }

    private function captured(Booking $booking, PaymentEvent $event): void
    {
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Succeeded);
        $this->bookingService->confirm($booking);
    }
}

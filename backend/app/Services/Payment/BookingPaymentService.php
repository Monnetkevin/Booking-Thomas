<?php

namespace App\Services\Payment;

use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Notifications\Host\RefundFailedNotification;
use App\Notifications\Host\UnexpectedCaptureNotification;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Booking\BookingService;
use App\Services\Deposit\DepositChargeService;
use App\Services\Deposit\DepositLinkService;
use App\Services\Deposit\SavedCardService;
use App\Services\Notifications\NotificationDispatcher;

/**
 * Effets d'un événement de paiement sur la réservation. Chaque traitement est rejouable
 * sans effet de plus (transitions conditionnelles, autorisation enregistrée une fois).
 * Seul le serveur crée la page de paiement d'une réservation, et l'événement est signé par
 * Stripe : un paiement porte toujours la page et le total de sa réservation.
 *
 * - Page terminée, carte autorisée (et enregistrée, avec une caution) : réservation à valider par l'hôte si ses nuits sont
 *   libres, sinon refusée et autorisation annulée (BookingService::paymentAuthorized).
 * - Page expirée sans paiement : client créé par un essai de carte refusé supprimé chez Stripe.
 * - Montant débité (validation par l'hôte) : paiement réussi, réservation confirmée ; débit
 *   sur une réservation refusée : alerte urgente à l'hôte.
 * - Autorisation annulée : paiement marqué annulé ; réservation encore à valider refusée.
 * - Caution débitée ou lien payé : enregistré s'il ne l'est pas déjà, sans toucher à la réservation.
 * - Lien de paiement de la caution expiré : l'hôte peut réessayer.
 * - Remboursement refusé par la banque : marqué échoué, hôte prévenu.
 */
class BookingPaymentService
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly BookingService $bookingService,
        private readonly NotificationDispatcher $notifications,
        private readonly DepositChargeService $deposits,
        private readonly DepositLinkService $depositLinks,
        private readonly SavedCardService $cards,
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
            PaymentEventKind::CheckoutExpired => $this->cards->discard((string) $event->customerId),
            PaymentEventKind::PaymentCaptured => $this->captured($booking, $event),
            PaymentEventKind::AuthorizationCanceled => $this->canceled($booking, $event),
            PaymentEventKind::DepositCharged => $this->depositCharged($booking, $event),
            PaymentEventKind::DepositLinkExpired => $this->depositLinks->expired($booking, (string) $event->depositKey, $event->amount),
            PaymentEventKind::RefundFailed => $this->refundFailed($booking, $event),
        };
    }

    private function depositCharged(Booking $booking, PaymentEvent $event): void
    {
        $key = (string) $event->depositKey;
        if (! $this->depositLinks->paid($booking, $key, (string) $event->paymentIntentId, $event->amount)) {
            $this->deposits->record($booking, (string) $event->paymentIntentId, $event->amount, $key);
        }
    }

    private function authorized(Booking $booking, PaymentEvent $event): void
    {
        $this->bookings->recordAuthorization($booking, (string) $event->paymentIntentId, $event->amount);
        // Même si la réservation est refusée ensuite : la carte sera retirée de Stripe.
        if ($event->customerId !== null) {
            $this->bookings->update($booking, ['stripe_customer_id' => $event->customerId]);
        }
        $this->bookingService->paymentAuthorized($booking);
    }

    private function captured(Booking $booking, PaymentEvent $event): void
    {
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Succeeded);
        $this->bookingService->confirm($booking);

        // Débit sur une réservation refusée (capture faite dans le tableau de bord Stripe) :
        // argent encaissé sans séjour, l'hôte décide du remboursement. Alerte à chaque traitement
        // (un nouvel essai après un envoi raté la renvoie ; dans le centre, elle n'est pas répétée).
        if ($booking->refresh()->status === BookingStatus::Declined) {
            $this->notifications->dispatch(new UnexpectedCaptureNotification($booking));
        }
    }

    /**
     * Remboursement refusé par la banque après coup : il est marqué échoué, retrouvé par son
     * identifiant Stripe (l'encaissé remonte d'autant, comme chez Stripe), et l'hôte est prévenu,
     * l'argent est à rendre autrement. Événement renvoyé : rien à marquer, rien de plus.
     */
    private function refundFailed(Booking $booking, PaymentEvent $event): void
    {
        if ($this->bookings->markRefundFailed((string) $event->refundId)) {
            $this->notifications->dispatch(new RefundFailedNotification($booking, $event->amount));
        }
    }

    /** Autorisation annulée chez Stripe : une réservation encore à valider est refusée. */
    private function canceled(Booking $booking, PaymentEvent $event): void
    {
        $this->bookings->updatePaymentStatus((string) $event->paymentIntentId, PaymentStatus::Canceled);
        $this->bookingService->decline($booking, DeclineReason::AuthorizationCanceled);
    }
}

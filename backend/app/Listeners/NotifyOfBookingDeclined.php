<?php

namespace App\Listeners;

use App\Enums\DeclineReason;
use App\Events\BookingDeclined;
use App\Jobs\CancelPaymentAuthorization;
use App\Mail\BookingDeclinedGuest;
use App\Notifications\Host\BookingDeclinedNotification;
use App\Notifications\Host\LatePaymentNotification;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\Mail;

/**
 * Réservation refusée (ou paiement tardif refusé) : autorisation de la carte annulée (job
 * repris si Stripe est injoignable), voyageur prévenu dans sa langue, hôte informé d'un refus
 * automatique (un refus qu'il a fait lui-même ne lui est pas notifié ; un paiement tardif, par
 * une alerte urgente). Rien pour le ménage : le séjour n'a jamais été au planning.
 */
class NotifyOfBookingDeclined
{
    public function __construct(
        private readonly BookingRepositoryInterface $bookings,
        private readonly HostNotifier $host,
        private readonly NotificationDispatcher $notifications,
    ) {}

    public function handle(BookingDeclined $event): void
    {
        $booking = $event->booking;

        // Autorisation annulée chez Stripe (cause du refus) : rien à annuler.
        $paymentIntentId = $event->reason === DeclineReason::AuthorizationCanceled ? null : $this->bookings->authorizationOf($booking);
        if ($paymentIntentId !== null) {
            CancelPaymentAuthorization::dispatch($paymentIntentId);
        }
        if (filled($booking->guest_email)) {
            Mail::to($booking->guest_email, $booking->guest_name)->queue(new BookingDeclinedGuest($booking, $this->host->recipients()[0] ?? null));
        }
        match ($event->reason) {
            DeclineReason::Host => null,
            DeclineReason::LatePayment => $this->notifications->dispatch(new LatePaymentNotification($booking)),
            default => $this->notifications->dispatch(new BookingDeclinedNotification($booking, $event->reason)),
        };
    }
}

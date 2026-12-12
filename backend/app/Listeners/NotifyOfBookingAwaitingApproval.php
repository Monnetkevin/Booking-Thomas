<?php

namespace App\Listeners;

use App\Events\BookingAwaitingApproval;
use App\Mail\BookingRequestReceivedGuest;
use App\Notifications\Host\BookingAwaitingApprovalNotification;
use App\Services\Notifications\HostNotifier;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Support\Facades\Mail;

/**
 * Réservation payée à valider : « demande reçue » au voyageur (dans sa langue, sans PDF ni
 * adresse exacte, qui arrivent avec la confirmation) et notification urgente à l'hôte,
 * aussi envoyée par e-mail. Rien pour le ménage tant que l'hôte n'a pas validé.
 */
class NotifyOfBookingAwaitingApproval
{
    public function __construct(
        private readonly NotificationDispatcher $notifications,
        private readonly HostNotifier $host,
    ) {}

    public function handle(BookingAwaitingApproval $event): void
    {
        $booking = $event->booking;

        if (filled($booking->guest_email)) {
            Mail::to($booking->guest_email, $booking->guest_name)->queue(new BookingRequestReceivedGuest($booking, $this->host->recipients()[0] ?? null));
        }
        $this->notifications->dispatch(new BookingAwaitingApprovalNotification($booking));
    }
}

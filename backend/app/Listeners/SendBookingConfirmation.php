<?php

namespace App\Listeners;

use App\Events\BookingConfirmed;
use App\Mail\BookingConfirmedGuest;
use App\Services\Notifications\HostNotifier;
use Illuminate\Support\Facades\Mail;

/**
 * Confirmation au voyageur, dans sa langue et avec le PDF, si l'hôte le veut et que son
 * e-mail est connu. Rien pour l'hôte : c'est lui qui valide ou saisit la réservation.
 */
class SendBookingConfirmation
{
    public function __construct(private readonly HostNotifier $host) {}

    public function handle(BookingConfirmed $event): void
    {
        $booking = $event->booking;

        if ($event->notifyGuest && filled($booking->guest_email)) {
            Mail::to($booking->guest_email, $booking->guest_name)->queue(new BookingConfirmedGuest($booking, $this->host->recipients()[0] ?? null));
        }
    }
}

<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/** Réservation annulée par le voyageur depuis sa page de suivi, remboursée selon le barème. */
class BookingCancelledByGuestNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking, public readonly int $refunded)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::BookingCancelled;
    }

    public function level(): NotificationLevel
    {
        // Urgent : l'hôte doit savoir vite que ces nuits se revendent (e-mail, qu'il peut couper).
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __('notifications.booking_cancelled.title', ['apartment' => $this->booking->apartment->getTranslation('name', 'fr')], 'fr');
    }

    public function body(): string
    {
        return __('notifications.booking_cancelled.body', [
            'guest' => $this->booking->guest_name,
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, 'fr'),
            'refunded' => Money::format($this->refunded),
        ], 'fr');
    }

    public function link(): string
    {
        return '/admin/reservations/'.$this->booking->reference;
    }

    public function dedupeKey(): string
    {
        return 'booking:'.$this->booking->id;
    }
}

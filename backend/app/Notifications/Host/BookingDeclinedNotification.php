<?php

namespace App\Notifications\Host;

use App\Enums\DeclineReason;
use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\StayDates;

/** Réservation refusée automatiquement (paiement non retenu, délai dépassé, séjour d'une plateforme, autorisation annulée). */
class BookingDeclinedNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking, public readonly DeclineReason $reason)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::BookingDeclined;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Info;
    }

    public function title(): string
    {
        return __('notifications.booking_declined.title', ['apartment' => $this->booking->apartment->getTranslation('name', 'fr')], 'fr');
    }

    public function body(): string
    {
        return __('notifications.booking_declined.'.$this->reason->value, [
            'guest' => $this->booking->guest_name,
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, 'fr'),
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

<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/** Validation impossible : la carte du voyageur n'a pas pu être débitée, la réservation reste à valider. */
class CaptureFailedNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::CaptureFailed;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __('notifications.capture_failed.title', ['apartment' => $this->booking->apartment->getTranslation('name', 'fr')], 'fr');
    }

    public function body(): string
    {
        return __('notifications.capture_failed.body', [
            'guest' => $this->booking->guest_name,
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, 'fr'),
            'total' => Money::format($this->booking->total_amount),
        ], 'fr');
    }

    public function link(): string
    {
        return '/admin/reservations/'.$this->booking->reference;
    }

    public function dedupeKey(): string
    {
        return 'capture-failed:'.$this->booking->id;
    }
}

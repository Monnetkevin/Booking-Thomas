<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/** Remboursement sur la carte refusé par la banque après coup : l'argent est à rendre autrement. */
class RefundFailedNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking, public readonly int $amount)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::RefundFailed;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __('notifications.refund_failed.title', ['apartment' => $this->booking->apartment->getTranslation('name', 'fr')], 'fr');
    }

    public function body(): string
    {
        return __('notifications.refund_failed.body', [
            'guest' => $this->booking->guest_name,
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, 'fr'),
            'amount' => Money::format($this->amount),
        ], 'fr');
    }

    public function link(): string
    {
        return '/admin/reservations/'.$this->booking->reference;
    }
}

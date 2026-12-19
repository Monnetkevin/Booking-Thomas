<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/** Lien de paiement de la caution : payé par le voyageur, ou expiré sans paiement (délai pour débiter qui court : urgent, donc aussi par e-mail). */
class DepositLinkNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking, public readonly int $amount, public readonly bool $paid)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::DepositLink;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __($this->paid ? 'notifications.deposit_link.paid_title' : 'notifications.deposit_link.expired_title', [
            'apartment' => $this->booking->apartment->getTranslation('name', 'fr'),
        ], 'fr');
    }

    public function body(): string
    {
        return __($this->paid ? 'notifications.deposit_link.paid' : 'notifications.deposit_link.expired', [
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

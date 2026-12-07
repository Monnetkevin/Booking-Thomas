<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/**
 * Paiement reçu sur une réservation déjà expirée (webhook en retard) : nuits reprises et
 * réservation à valider, ou nuits prises entre-temps et autorisation annulée (aucun débit).
 */
class LatePaymentNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking, public readonly bool $reinstated)
    {
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::LatePayment;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __('notifications.late_payment.title', ['reference' => $this->booking->reference], 'fr');
    }

    public function body(): string
    {
        return __('notifications.late_payment.'.($this->reinstated ? 'reinstated' : 'canceled'), [
            'guest' => $this->booking->guest_name,
            'apartment' => $this->booking->apartment->getTranslation('name', 'fr'),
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
        return 'late-payment:'.$this->booking->id;
    }
}

<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/**
 * Paiement reçu trop tard pour être validé : réservation expirée dont les nuits ont été prises
 * entre-temps (webhook en retard), ou heure d'arrivée passée. Autorisation annulée, aucun
 * débit. (Nuits encore libres et arrivée à venir : la réservation est reprise et l'hôte reçoit
 * « réservation à valider ».)
 */
class LatePaymentNotification extends BackOfficeNotification
{
    public function __construct(public readonly Booking $booking)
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
        return __('notifications.late_payment.body', [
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

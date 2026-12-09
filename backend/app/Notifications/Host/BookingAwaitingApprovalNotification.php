<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/** Réservation directe payée (carte autorisée), à valider ou refuser avant son échéance (24 h au plus) : urgente. */
class BookingAwaitingApprovalNotification extends BackOfficeNotification
{
    /** Échéance lue à la création : la notification part en différé, après une éventuelle validation. */
    private readonly ?string $deadline;

    public function __construct(public readonly Booking $booking)
    {
        $this->deadline = $booking->expires_at?->timezone('Europe/Paris')->format('d/m à H:i');
        parent::__construct();
    }

    public function type(): NotificationType
    {
        return NotificationType::BookingAwaitingApproval;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __('notifications.booking_awaiting_approval.title', ['apartment' => $this->booking->apartment->getTranslation('name', 'fr')], 'fr');
    }

    public function body(): string
    {
        return __('notifications.booking_awaiting_approval.body', [
            'guest' => $this->booking->guest_name,
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, 'fr'),
            'guests' => $this->booking->adults + $this->booking->children,
            'total' => Money::format($this->booking->total_amount),
            // 24 h au plus, moins quand l'arrivée est plus proche : l'échéance réelle.
            'deadline' => $this->deadline,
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

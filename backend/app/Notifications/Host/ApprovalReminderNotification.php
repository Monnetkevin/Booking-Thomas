<?php

namespace App\Notifications\Host;

use App\Enums\NotificationLevel;
use App\Enums\NotificationType;
use App\Models\Booking;
use App\Notifications\BackOfficeNotification;
use App\Support\Money;
use App\Support\StayDates;

/** Rappel : réservation à valider dont l'échéance approche (refus automatique ensuite). */
class ApprovalReminderNotification extends BackOfficeNotification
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
        return NotificationType::ApprovalReminder;
    }

    public function level(): NotificationLevel
    {
        return NotificationLevel::Urgent;
    }

    public function title(): string
    {
        return __('notifications.approval_reminder.title', ['apartment' => $this->booking->apartment->getTranslation('name', 'fr')], 'fr');
    }

    public function body(): string
    {
        return __('notifications.approval_reminder.body', [
            'guest' => $this->booking->guest_name,
            'dates' => StayDates::range($this->booking->arrival, $this->booking->departure, 'fr'),
            'total' => Money::format($this->booking->total_amount),
            'deadline' => $this->deadline,
        ], 'fr');
    }

    public function link(): string
    {
        return '/admin/reservations/'.$this->booking->reference;
    }

    public function dedupeKey(): string
    {
        return 'approval-reminder:'.$this->booking->id;
    }
}

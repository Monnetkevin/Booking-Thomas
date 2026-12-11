<?php

namespace App\Enums;

/**
 * Types de notification du back-office : à qui ils s'adressent et comment ils peuvent
 * partir par e-mail. Un nouveau type = un nouveau cas et sa classe de notification.
 */
enum NotificationType: string
{
    case IcalConflict = 'ical_conflict';
    case IcalFeedFailing = 'ical_feed_failing';
    case IcalEmptyCalendarRefused = 'ical_empty_calendar_refused';
    case IcalFeedRecovered = 'ical_feed_recovered';
    case BookingConfirmed = 'booking_confirmed';
    case BookingAwaitingApproval = 'booking_awaiting_approval';
    case LatePayment = 'late_payment';
    case ApprovalReminder = 'approval_reminder';
    case UnexpectedCapture = 'unexpected_capture';
    case RefundFailed = 'refund_failed';
    case BookingDeclined = 'booking_declined';
    case BookingCancelled = 'booking_cancelled';
    case ContactMessage = 'contact_message';
    case ReviewSubmitted = 'review_submitted';
    case StayChanged = 'stay_changed';
    case DailySummary = 'daily_summary';
    case NewDeviceLogin = 'new_device_login';

    public function audience(): UserRole
    {
        return match ($this) {
            self::StayChanged, self::DailySummary => UserRole::Housekeeping,
            default => UserRole::Admin,
        };
    }

    /**
     * Peut partir par e-mail. Les réservations confirmées et les messages de contact sont
     * déjà envoyés, avec leur contenu complet, aux adresses du réglage « e-mails de notification ».
     */
    public function emailable(): bool
    {
        return ! in_array($this, [self::BookingConfirmed, self::ContactMessage], true);
    }

    /**
     * E-mail toujours envoyé, l'hôte ne peut pas le couper : deux voyageurs sur les mêmes nuits,
     * réservation à valider (et son rappel), paiement non retenu (nuits prises, logement retiré, arrivée passée),
     * carte impossible à débiter ou débitée sur une réservation refusée, remboursement refusé par la banque.
     */
    public function emailForced(): bool
    {
        return in_array($this, [self::IcalConflict, self::BookingAwaitingApproval, self::ApprovalReminder, self::LatePayment, self::UnexpectedCapture, self::RefundFailed], true);
    }

    /** E-mail activé par défaut, avant tout réglage du compte. */
    public function emailByDefault(): bool
    {
        return match ($this) {
            // Simple information : dans le back-office, par e-mail seulement si l'hôte le choisit.
            self::IcalFeedRecovered, self::ReviewSubmitted, self::NewDeviceLogin, self::BookingDeclined => false,
            default => $this->emailable(),
        };
    }

    /**
     * Types qu'un rôle peut recevoir, dans l'ordre d'affichage des préférences.
     *
     * @return list<self>
     */
    public static function for(UserRole $role): array
    {
        return array_values(array_filter(self::cases(), fn (self $type) => $type->audience() === $role));
    }
}

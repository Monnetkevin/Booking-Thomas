<?php

namespace App\Enums;

/** État du règlement d'une réservation, pour la liste du back-office. */
enum BookingPaymentState: string
{
    /** Paiement en cours, ou carte autorisée en attente de la validation par l'hôte. */
    case Awaiting = 'awaiting';
    /** Rien reçu (réservation saisie à la main non réglée, ou expirée). */
    case Unpaid = 'unpaid';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    public static function of(BookingStatus $status, int $paid, int $refunded): self
    {
        return match (true) {
            in_array($status, [BookingStatus::Pending, BookingStatus::AwaitingApproval], true) => self::Awaiting,
            $paid <= 0 => self::Unpaid,
            $refunded >= $paid => self::Refunded,
            $refunded > 0 => self::PartiallyRefunded,
            default => self::Paid,
        };
    }
}

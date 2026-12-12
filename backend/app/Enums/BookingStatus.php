<?php

namespace App\Enums;

/**
 * pending → awaiting_approval | declined (paiement non retenu) | expired ; expired →
 * awaiting_approval | declined (paiement en retard) ; awaiting_approval → confirmed (validée
 * par l'hôte, carte débitée) | declined (refusée, autorisation annulée) ; confirmed →
 * completed | cancelled. Le paiement est intégral : la carte
 * est autorisée au paiement et débitée à la validation, sans statut « paid » distinct.
 * Une réservation saisie à la main est confirmée directement.
 */
enum BookingStatus: string
{
    case Pending = 'pending';
    /** Carte autorisée, nuits bloquées : l'hôte a 24 h pour valider ou refuser. */
    case AwaitingApproval = 'awaiting_approval';
    case Confirmed = 'confirmed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    /** Refusée par l'hôte, sans réponse sous 24 h, nuits prises (plateforme, autre paiement) : rien débité. */
    case Declined = 'declined';

    /** Statuts dont les nuits sont occupées (une demande non payée n'en bloque aucune). */
    public function holdsNights(): bool
    {
        return in_array($this, [self::AwaitingApproval, self::Confirmed, self::Completed], true);
    }
}

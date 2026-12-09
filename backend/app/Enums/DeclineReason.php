<?php

namespace App\Enums;

/** Pourquoi une réservation à valider a été refusée (journal, e-mail, notification). */
enum DeclineReason: string
{
    /** Refus de l'hôte depuis le back-office. */
    case Host = 'host';
    /** Pas de réponse de l'hôte dans les 24 h. */
    case Timeout = 'timeout';
    /** Séjour importé d'une plateforme sur les mêmes nuits. */
    case PlatformStay = 'platform_stay';
    /** Autorisation annulée chez Stripe (tableau de bord, autorisation échue). */
    case AuthorizationCanceled = 'authorization_canceled';
    /** Paiement non retenu : nuits prises entre-temps (autre paiement, plateforme), logement retiré, ou heure d'arrivée passée. */
    case LatePayment = 'late_payment';
}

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
    /** Paiement arrivé trop tard : nuits prises entre-temps, ou heure d'arrivée passée (réservation expirée). */
    case LatePayment = 'late_payment';
}

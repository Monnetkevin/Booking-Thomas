<?php

namespace App\Enums;

/** Événements de paiement traités, quel que soit le prestataire. */
enum PaymentEventKind: string
{
    /** Page de paiement terminée (carte autorisée si le paiement a abouti). */
    case CheckoutCompleted = 'checkout_completed';
    /** Page de paiement fermée sans paiement. */
    case CheckoutExpired = 'checkout_expired';
    /** Montant débité (capture à la validation par l'hôte). */
    case PaymentCaptured = 'payment_captured';
    /** Autorisation annulée (refus, délai dépassé, autorisation échue). */
    case AuthorizationCanceled = 'authorization_canceled';
    /** Remboursement fait par l'application, refusé plus tard par la banque (carte fermée…). */
    case RefundFailed = 'refund_failed';
}

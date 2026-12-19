<?php

namespace App\Enums;

/** Événements de paiement traités, quel que soit le prestataire. */
enum PaymentEventKind: string
{
    /** Page de paiement terminée : carte autorisée. */
    case CheckoutCompleted = 'checkout_completed';
    /** Page de paiement expirée sans paiement, après un essai de carte refusé. */
    case CheckoutExpired = 'checkout_expired';
    /** Montant débité (capture à la validation par l'hôte). */
    case PaymentCaptured = 'payment_captured';
    /** Caution débitée (dégât), sans rapport avec le paiement du séjour. */
    case DepositCharged = 'deposit_charged';
    /** Lien de paiement de la caution expiré sans paiement. */
    case DepositLinkExpired = 'deposit_link_expired';
    /** Autorisation annulée (refus, délai dépassé, autorisation échue). */
    case AuthorizationCanceled = 'authorization_canceled';
    /** Remboursement fait par l'application, refusé plus tard par la banque (carte fermée…). */
    case RefundFailed = 'refund_failed';
}

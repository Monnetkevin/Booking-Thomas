<?php

namespace App\Services\Payment;

/**
 * Prestataire de paiement (Stripe en production, faux prestataire dans les tests). Les
 * services métier ne connaissent que cette interface, jamais le SDK du prestataire.
 */
interface PaymentGateway
{
    /**
     * Ouvre une page de paiement hébergée par le prestataire. Le montant est seulement
     * autorisé sur la carte : il n'est débité qu'à la validation par l'hôte.
     *
     * @throws PaymentUnavailableException prestataire injoignable ou demande refusée
     */
    public function createCheckout(CheckoutRequest $request): CheckoutSession;

    /**
     * Ferme une page de paiement encore ouverte : plus aucun paiement possible. Sans effet
     * sur une page déjà fermée (payée, expirée).
     *
     * @throws PaymentUnavailableException prestataire injoignable
     */
    public function expireCheckout(string $sessionId): void;
}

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
     * Annule une autorisation : le montant est libéré sur la carte, rien n'est débité. Sans
     * effet sur une autorisation déjà annulée.
     *
     * @throws PaymentAlreadyCapturedException montant déjà débité : état définitif
     * @throws PaymentUnavailableException prestataire injoignable
     */
    public function cancelAuthorization(string $paymentIntentId): void;

    /**
     * Débite le montant autorisé (validation par l'hôte). Une autorisation ne se débite qu'une fois.
     *
     * @throws PaymentUnavailableException débit refusé ou prestataire injoignable
     */
    public function capture(string $paymentIntentId): void;

    /**
     * Rend sur la carte du voyageur un total de $amount pour ce paiement : ce qui est déjà
     * remboursé (réponse perdue au premier essai, remboursement fait depuis le tableau de bord
     * du prestataire) est déduit, et rien n'est envoyé s'il couvre déjà le montant.
     *
     * @throws PaymentUnavailableException remboursement refusé ou prestataire injoignable
     */
    public function refund(string $paymentIntentId, int $amount): void;
}

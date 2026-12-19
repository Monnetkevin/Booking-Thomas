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
     * effet sur une autorisation déjà annulée ou déjà débitée.
     *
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
     * Rembourse $amount centimes sur la carte de ce paiement. Même clé : le remboursement déjà
     * fait est renvoyé, à son montant, jamais un second (nouvel essai après une réponse perdue,
     * même au-delà de 24 h) ; s'il a été refusé par la banque ou annulé, un nouveau est fait.
     *
     * @param  string|null  $attemptKey  clé de l'essai, si elle change d'une fenêtre à l'autre : Stripe répète
     *                                   pendant 24 h l'erreur reçue avec une même clé
     *
     * @throws PaymentUnavailableException remboursement refusé ou prestataire injoignable
     */
    public function refund(string $paymentIntentId, int $amount, string $idempotencyKey, ?string $attemptKey = null): CardRefund;

    /**
     * Débite $amount centimes sur la carte enregistrée d'un client, sans lui (caution).
     *
     * @param  string  $reference  réservation, retrouvée par le webhook du débit
     * @param  string  $key  clé du débit, gardée avec lui chez le prestataire (findDepositCharge)
     * @param  int  $attempt  essai : le prestataire ne refait jamais le même, mais rejoue aussi ses erreurs
     * @return string paiement Stripe (pi_…)
     *
     * @throws CardDeclinedException refus de la banque, confirmation demandée, plus de carte ou demande refusée : rien n'est débité
     * @throws PaymentUnavailableException prestataire injoignable : débit peut-être fait, le webhook le dira
     */
    public function chargeSavedCard(string $customerId, int $amount, string $reference, string $key, int $attempt): string;

    /**
     * Débit réussi de la caution portant cette clé (réponse perdue) ; null : il n'a pas eu lieu.
     *
     * @throws PaymentUnavailableException prestataire injoignable
     */
    public function findDepositCharge(string $customerId, string $key): ?string;

    /**
     * Paiement d'une page de paiement fermée, si elle a été payée ; null sinon.
     *
     * @throws PaymentUnavailableException prestataire injoignable
     */
    public function findCheckoutPayment(string $sessionId): ?string;

    /**
     * Supprime un client et sa carte enregistrée. Sans effet sur un client déjà supprimé.
     *
     * @throws PaymentUnavailableException prestataire injoignable
     */
    public function deleteCustomer(string $customerId): void;
}

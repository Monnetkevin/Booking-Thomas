<?php

namespace App\Services\Payment;

use App\Exceptions\Payment\InvalidWebhookException;

/** Webhooks du prestataire de paiement : authenticité et traduction des événements. */
interface PaymentWebhooks
{
    /**
     * Vérifie la signature de la requête et lit l'événement.
     *
     * @throws InvalidWebhookException signature absente ou fausse, contenu illisible
     */
    public function receive(string $payload, ?string $signature): WebhookEvent;

    /**
     * Événement de paiement d'une réservation, ou null s'il ne nous concerne pas (autre type,
     * paiement sans référence de réservation).
     *
     * @throws PaymentUnavailableException prestataire injoignable (détails à relire)
     */
    public function translate(WebhookEvent $event): ?PaymentEvent;
}

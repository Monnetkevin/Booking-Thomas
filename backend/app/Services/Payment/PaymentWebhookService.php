<?php

namespace App\Services\Payment;

use App\Exceptions\Payment\InvalidWebhookException;
use App\Jobs\ProcessPaymentEvent;
use App\Repositories\Contracts\StripeEventRepositoryInterface;

/**
 * Webhooks de paiement : réception rapide (signature, enregistrement, mise en file), puis
 * traitement par un job. Un événement déjà traité est ignoré (Stripe peut l'envoyer
 * plusieurs fois) ; un traitement qui échoue est repris par le job pendant 24 h, et un
 * événement que Stripe renvoie entre-temps est remis en file.
 */
class PaymentWebhookService
{
    public function __construct(
        private readonly PaymentWebhooks $webhooks,
        private readonly StripeEventRepositoryInterface $events,
        private readonly BookingPaymentService $payments,
    ) {}

    /**
     * @throws InvalidWebhookException requête qui ne vient pas du prestataire
     */
    public function receive(string $payload, ?string $signature): void
    {
        $event = $this->webhooks->receive($payload, $signature);

        if ($this->events->record($event->id, $event->type, $event->payload)) {
            ProcessPaymentEvent::dispatch($event->id);
        }
    }

    /**
     * Traite un événement enregistré, puis le marque traité (seulement en cas de succès).
     *
     * @throws PaymentUnavailableException prestataire injoignable : le job sera repris
     */
    public function process(string $eventId): void
    {
        $stored = $this->events->find($eventId);
        if ($stored === null || $stored->processed_at !== null) {
            return;
        }

        $event = $this->webhooks->translate(new WebhookEvent($stored->id, $stored->type, $stored->payload));
        if ($event !== null) {
            $this->payments->handle($event);
        }
        $this->events->markProcessed($stored);
    }
}

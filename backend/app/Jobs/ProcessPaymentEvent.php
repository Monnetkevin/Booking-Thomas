<?php

namespace App\Jobs;

use App\Services\Payment\PaymentWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Traite un événement de paiement reçu par le webhook ; chaque traitement est rejouable sans
 * effet de plus (BookingPaymentService). Stripe a déjà reçu sa réponse et ne renverra pas l'événement : le job est donc
 * repris pendant 24 h si le prestataire est injoignable (jamais d'autorisation oubliée).
 */
class ProcessPaymentEvent implements ShouldQueue
{
    use Queueable;

    /** @var list<int> secondes avant chaque nouvelle tentative (la dernière se répète) */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public readonly string $eventId) {}

    /** Nombre d'essais illimité jusqu'à cette date (remplace $tries). */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(PaymentWebhookService $webhooks): void
    {
        $webhooks->process($this->eventId);
    }
}

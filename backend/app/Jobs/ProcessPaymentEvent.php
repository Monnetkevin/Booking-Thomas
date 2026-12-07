<?php

namespace App\Jobs;

use App\Services\Payment\PaymentWebhookService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Traite un événement de paiement reçu par le webhook. Un seul traitement à la fois par
 * événement ; repris quelques fois si le prestataire est injoignable, puis au renvoi de Stripe.
 */
class ProcessPaymentEvent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> secondes avant chaque nouvelle tentative */
    public array $backoff = [10, 60, 300];

    public int $uniqueFor = 600;

    public function __construct(public readonly string $eventId) {}

    public function uniqueId(): string
    {
        return $this->eventId;
    }

    public function handle(PaymentWebhookService $webhooks): void
    {
        $webhooks->process($this->eventId);
    }
}

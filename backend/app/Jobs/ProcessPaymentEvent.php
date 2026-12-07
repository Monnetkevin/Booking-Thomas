<?php

namespace App\Jobs;

use App\Services\Payment\PaymentWebhookService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Traite un événement de paiement reçu par le webhook. Un seul traitement à la fois par
 * événement. Stripe a déjà reçu sa réponse et ne renverra pas l'événement : le job est donc
 * repris pendant 24 h si le prestataire est injoignable (jamais d'autorisation oubliée).
 */
class ProcessPaymentEvent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** @var list<int> secondes avant chaque nouvelle tentative (la dernière se répète) */
    public array $backoff = [10, 60, 300, 900];

    /** Verrou gardé tant que le job peut être repris : jamais deux traitements du même événement. */
    public int $uniqueFor = 86400;

    public function __construct(public readonly string $eventId) {}

    public function uniqueId(): string
    {
        return $this->eventId;
    }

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

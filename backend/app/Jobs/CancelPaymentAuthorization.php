<?php

namespace App\Jobs;

use App\Services\Payment\PaymentAlreadyCapturedException;
use App\Services\Payment\PaymentGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Annule l'autorisation de carte d'une réservation refusée, ou d'un paiement étranger : le
 * montant est libéré, rien n'est débité. Repris pendant 24 h si le prestataire est injoignable ; Stripe confirme
 * l'annulation par le webhook payment_intent.canceled. Montant déjà débité : jamais repris,
 * le webhook du débit (payment_intent.succeeded) alerte déjà l'hôte.
 */
class CancelPaymentAuthorization implements ShouldQueue
{
    use Queueable;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public readonly string $paymentIntentId) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
    }

    public function handle(PaymentGateway $gateway): void
    {
        try {
            $gateway->cancelAuthorization($this->paymentIntentId);
        } catch (PaymentAlreadyCapturedException $e) {
            report($e);
        }
    }
}

<?php

namespace App\Services\Payment;

use App\Enums\PaymentEventKind;
use App\Exceptions\Payment\InvalidWebhookException;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\CardException;
use Stripe\Exception\ExceptionInterface;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\PermissionException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe Checkout, page hébergée par Stripe (aucune donnée de carte sur nos serveurs).
 *
 * Capture manuelle : le montant est autorisé au paiement et débité seulement quand l'hôte
 * valide la réservation (sinon l'autorisation est annulée, sans frais). Carte seule, voir
 * params().
 */
class StripePaymentGateway implements PaymentGateway, PaymentWebhooks
{
    /** Repère ces sessions dans le tableau de bord Stripe. */
    public const INTEGRATION = 'booking-thomas-reservation-qkzmvtwr';

    public function __construct(
        private readonly StripeClient $stripe,
        /** Secret de signature des webhooks (whsec_…) ; sans lui, tout webhook est refusé. */
        private readonly ?string $webhookSecret = null,
    ) {}

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        try {
            $session = $this->stripe->checkout->sessions->create(self::params($request));
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }

        return new CheckoutSession($session->id, (string) $session->url);
    }

    public function cancelAuthorization(string $paymentIntentId): void
    {
        try {
            // Pas de clé d'idempotence fixe, comme pour capture() : Stripe rendrait 24 h la même
            // erreur passagère à chaque nouvel essai. Une annulation en double est traitée ci-dessous.
            $this->stripe->paymentIntents->cancel($paymentIntentId);
        } catch (InvalidRequestException $e) {
            // Déjà annulée, ou déjà débitée (le webhook du débit alerte alors l'hôte) : plus rien à
            // faire, carte seule oblige (jamais d'autre état).
            if ($e->getStripeCode() !== 'payment_intent_unexpected_state') {
                throw new PaymentUnavailableException($e->getMessage(), 0, $e);
            }
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }
    }

    public function capture(string $paymentIntentId): void
    {
        try {
            // Pas de clé d'idempotence fixe : Stripe rendrait 24 h la même erreur passagère à
            // chaque nouvel essai. Un double débit est impossible : Stripe refuse de débiter
            // deux fois la même autorisation (la validation est de plus sous verrou).
            $this->stripe->paymentIntents->capture($paymentIntentId);
        } catch (InvalidRequestException $e) {
            // Débit déjà fait (réponse perdue au premier essai) : c'est un succès.
            if ($e->getStripeCode() !== 'payment_intent_unexpected_state' || $this->statusOf($paymentIntentId) !== 'succeeded') {
                throw new PaymentUnavailableException($e->getMessage(), 0, $e);
            }
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }
    }

    public function refund(string $paymentIntentId, int $amount, string $idempotencyKey, ?string $attemptKey = null): CardRefund
    {
        $attemptKey ??= $idempotencyKey;
        try {
            // Clé gardée aussi dans le remboursement : Stripe oublie les clés d'idempotence après
            // 24 h. Un remboursement déjà fait avec elle (réponse perdue) est repris, à son montant,
            // jamais refait. Refusé par la banque ou annulé, il n'a rien rendu : un nouveau est fait,
            // avec une autre clé chez Stripe (qui renverrait sinon l'ancien pendant 24 h).
            $failed = 0;
            foreach ($this->stripe->refunds->all(['payment_intent' => $paymentIntentId, 'limit' => 100])->data as $refund) {
                if (($refund->metadata['key'] ?? null) !== $idempotencyKey) {
                    continue;
                }
                if (! in_array($refund->status, ['failed', 'canceled'], true)) {
                    return new CardRefund($refund->id, $refund->amount);
                }
                $failed++;
            }

            $refund = $this->stripe->refunds->create(
                ['payment_intent' => $paymentIntentId, 'amount' => $amount, 'metadata' => ['key' => $idempotencyKey]],
                ['idempotency_key' => $failed === 0 ? $attemptKey : "{$attemptKey}-{$failed}"],
            );

            return new CardRefund($refund->id, $refund->amount);
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }
    }

    public function chargeSavedCard(string $customerId, int $amount, string $reference, string $key, int $attempt): string
    {
        try {
            // Un client par réservation, avec une seule carte.
            $card = $this->stripe->customers->allPaymentMethods($customerId, ['type' => 'card', 'limit' => 1])->data[0] ?? null;
            if ($card === null) {
                throw new CardDeclinedException('Aucune carte enregistrée.');
            }
            $payment = $this->stripe->paymentIntents->create([
                'amount' => $amount,
                'currency' => 'eur',
                'customer' => $customerId,
                'payment_method' => $card->id,
                'allowed_payment_method_types' => ['card'],
                'off_session' => true,
                'confirm' => true,
                'description' => "Caution · réservation $reference",
                // Pas booking_reference : ce débit n'est pas le paiement du séjour (voir translate).
                'metadata' => ['deposit_reference' => $reference, 'deposit_key' => $key],
            ], ['idempotency_key' => "$key-$attempt"]);
        } catch (CardException $e) {
            throw new CardDeclinedException($e->getMessage(), 0, $e);
        } catch (InvalidRequestException|AuthenticationException|PermissionException $e) {
            // Refus net de Stripe (client supprimé, droit manquant) : rien n'est débité, l'hôte peut
            // envoyer un lien. Signalé : c'est un réglage à corriger, pas la banque.
            report($e);

            throw new CardDeclinedException($e->getMessage(), 0, $e);
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }
        if ($payment->status !== 'succeeded') {
            throw new CardDeclinedException("Débit non abouti : {$payment->status}.");
        }

        return $payment->id;
    }

    public function findDepositCharge(string $customerId, string $key): ?string
    {
        try {
            foreach ($this->stripe->paymentIntents->all(['customer' => $customerId, 'limit' => 100])->data as $payment) {
                if (($payment->metadata['deposit_key'] ?? null) === $key && $payment->status === 'succeeded') {
                    return $payment->id;
                }
            }
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }

        return null;
    }

    public function findCheckoutPayment(string $sessionId): ?string
    {
        try {
            $session = $this->stripe->checkout->sessions->retrieve($sessionId);
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }

        return $session->payment_status === 'paid' ? (string) $session->payment_intent : null;
    }

    public function deleteCustomer(string $customerId): void
    {
        try {
            $this->stripe->customers->delete($customerId);
        } catch (InvalidRequestException $e) {
            // Déjà supprimé (réponse perdue au premier essai) : c'est un succès.
            if ($e->getStripeCode() !== 'resource_missing') {
                throw new PaymentUnavailableException($e->getMessage(), 0, $e);
            }
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }
    }

    /** Statut relu chez Stripe ; null s'il est injoignable (rien n'est supposé). */
    private function statusOf(string $paymentIntentId): ?string
    {
        try {
            return $this->stripe->paymentIntents->retrieve($paymentIntentId)->status;
        } catch (ExceptionInterface) {
            return null;
        }
    }

    public function receive(string $payload, ?string $signature): WebhookEvent
    {
        if (blank($this->webhookSecret) || blank($signature)) {
            throw new InvalidWebhookException;
        }
        try {
            $event = Webhook::constructEvent($payload, $signature, $this->webhookSecret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            throw new InvalidWebhookException;
        }

        return new WebhookEvent($event->id, $event->type, self::essentials($event->toArray()));
    }

    /**
     * Ce que le traitement lit de l'événement, et rien d'autre : l'événement entier contient les
     * coordonnées du payeur (customer_details), qui n'ont pas à être gardées dans le journal.
     *
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private static function essentials(array $event): array
    {
        $object = $event['data']['object'] ?? [];

        return ['data' => ['object' => array_intersect_key($object, array_flip(['id', 'object', 'payment_intent', 'customer', 'amount', 'amount_total', 'metadata']))]];
    }

    public function translate(WebhookEvent $event): ?PaymentEvent
    {
        /** @var array<string, mixed> $object */
        $object = $event->payload['data']['object'] ?? [];
        // Remboursement échoué : il ne porte pas les métadonnées, la réservation est retrouvée par
        // son paiement.
        if ($event->type === 'refund.failed') {
            $paymentIntentId = $object['payment_intent'] ?? null;

            return is_string($paymentIntentId) && is_string($object['id'] ?? null)
                ? new PaymentEvent(PaymentEventKind::RefundFailed, null, $paymentIntentId, (int) ($object['amount'] ?? 0), refundId: $object['id'])
                : null;
        }
        // Débit de la caution : à part, il ne valide jamais la réservation.
        if (is_string($object['metadata']['deposit_reference'] ?? null)) {
            $reference = $object['metadata']['deposit_reference'];
            $key = (string) ($object['metadata']['deposit_key'] ?? '');

            return match ($event->type) {
                'payment_intent.succeeded' => new PaymentEvent(PaymentEventKind::DepositCharged, $reference, $object['id'], (int) ($object['amount'] ?? 0), depositKey: $key),
                'checkout.session.expired' => new PaymentEvent(PaymentEventKind::DepositLinkExpired, $reference, amount: (int) ($object['amount_total'] ?? 0), depositKey: $key),
                default => null,
            };
        }
        $reference = $object['metadata']['booking_reference'] ?? null;
        if (! is_string($reference) || $reference === '') {
            return null;
        }

        return match ($event->type) {
            // Carte seule : page terminée = carte autorisée, pour le total de la page.
            'checkout.session.completed' => is_string($object['payment_intent'] ?? null)
                ? new PaymentEvent(PaymentEventKind::CheckoutCompleted, $reference, $object['payment_intent'], (int) ($object['amount_total'] ?? 0), customerId: $object['customer'] ?? null)
                : null,
            'checkout.session.expired' => is_string($object['customer'] ?? null)
                ? new PaymentEvent(PaymentEventKind::CheckoutExpired, $reference, customerId: $object['customer'])
                : null,
            'payment_intent.succeeded' => new PaymentEvent(PaymentEventKind::PaymentCaptured, $reference, $object['id']),
            'payment_intent.canceled' => new PaymentEvent(PaymentEventKind::AuthorizationCanceled, $reference, $object['id']),
            default => null,
        };
    }

    /**
     * Paramètres de la session Checkout.
     *
     * @return array<string, mixed>
     */
    public static function params(CheckoutRequest $request): array
    {
        // Métadonnées distinctes : une caution payée ne valide jamais la réservation (voir translate).
        $metadata = $request->depositKey === null
            ? ['booking_reference' => $request->reference]
            : ['deposit_reference' => $request->reference, 'deposit_key' => $request->depositKey];

        return array_filter([
            'mode' => 'payment',
            'integration_identifier' => self::INTEGRATION,
            'client_reference_id' => $request->reference,
            'customer_email' => $request->customerEmail,
            // Un client par réservation, qui ne porte que cette carte (voir SavedCardService).
            'customer_creation' => $request->saveCard ? 'always' : null,
            'locale' => $request->locale,
            'submit_type' => $request->depositKey === null ? 'book' : 'pay',
            // Carte seule, quel que soit le réglage du tableau de bord : autorisation puis débit à
            // la validation, remboursement sur la carte (pas de Klarna, Satispay… ni de paiement
            // confirmé après coup, que le site ne traite pas).
            'allowed_payment_method_types' => ['card'],
            'line_items' => array_map(fn (CheckoutLine $line) => [
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $line->amount,
                    'product_data' => array_filter(['name' => $line->name, 'description' => $line->description]),
                ],
            ], $request->lines),
            'payment_intent_data' => array_filter([
                'capture_method' => $request->depositKey === null ? 'manual' : null,
                'setup_future_usage' => $request->saveCard ? 'off_session' : null,
                'description' => $request->description,
                'metadata' => $metadata,
            ]),
            'metadata' => $metadata,
            'custom_text' => ['submit' => ['message' => $request->notice]],
            'expires_at' => $request->expiresAt->getTimestamp(),
            'success_url' => $request->successUrl,
            'cancel_url' => $request->cancelUrl,
        ], fn ($value) => $value !== null);
    }
}

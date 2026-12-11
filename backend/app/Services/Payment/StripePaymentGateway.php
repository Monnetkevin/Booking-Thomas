<?php

namespace App\Services\Payment;

use App\Enums\PaymentEventKind;
use App\Exceptions\Payment\InvalidWebhookException;
use Stripe\Exception\ExceptionInterface;
use Stripe\Exception\InvalidRequestException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Stripe Checkout, page hébergée par Stripe (aucune donnée de carte sur nos serveurs).
 *
 * Capture manuelle : le montant est autorisé au paiement et débité seulement quand l'hôte
 * valide la réservation (sinon l'autorisation est annulée, sans frais). Stripe ne propose
 * donc que les moyens de paiement qui l'acceptent (cartes, Apple Pay, Google Pay, Link).
 * Pas de liste de moyens de paiement : ceux du tableau de bord Stripe s'appliquent.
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
            $session = $this->stripe->checkout->sessions->create(
                self::params($request),
                // Une seule session par réservation, même si la demande est rejouée.
                ['idempotency_key' => 'checkout-'.$request->reference],
            );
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
            if ($e->getStripeCode() !== 'payment_intent_unexpected_state') {
                throw new PaymentUnavailableException($e->getMessage(), 0, $e);
            }
            // Déjà annulée : c'est un succès. Déjà débitée, la même erreur revient : jamais un
            // succès (le voyageur serait prévenu que rien n'est débité), ni à réessayer.
            match ($this->statusOf($paymentIntentId)) {
                'canceled' => null,
                'succeeded' => throw new PaymentAlreadyCapturedException($e->getMessage(), 0, $e),
                default => throw new PaymentUnavailableException($e->getMessage(), 0, $e),
            };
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

    public function refund(string $paymentIntentId, int $amount): void
    {
        try {
            // Déjà rendu (réponse perdue avant un nouvel essai) : seul le reste est remboursé. Les
            // remboursements ne se font que depuis l'application, le total chez Stripe ne dépasse
            // donc jamais celui qu'elle a enregistré.
            // Pas de clé d'idempotence fixe, comme pour capture() : Stripe rendrait 24 h la même
            // erreur (solde insuffisant…) à chaque nouvel essai.
            $refunded = 0;
            foreach ($this->stripe->refunds->all(['payment_intent' => $paymentIntentId, 'limit' => 100])->data as $refund) {
                if (! in_array($refund->status, ['failed', 'canceled'], true)) {
                    $refunded += (int) $refund->amount;
                }
            }
            if ($refunded < $amount) {
                $this->stripe->refunds->create(['payment_intent' => $paymentIntentId, 'amount' => $amount - $refunded]);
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

        return ['data' => ['object' => array_intersect_key($object, array_flip(['id', 'object', 'payment_intent', 'amount', 'amount_received', 'metadata']))]];
    }

    public function translate(WebhookEvent $event): ?PaymentEvent
    {
        /** @var array<string, mixed> $object */
        $object = $event->payload['data']['object'] ?? [];
        // Remboursement échoué : il ne porte pas les métadonnées, la réservation est retrouvée par
        // son paiement.
        if ($event->type === 'refund.failed') {
            $paymentIntentId = $object['payment_intent'] ?? null;

            return is_string($paymentIntentId)
                ? new PaymentEvent(PaymentEventKind::RefundFailed, null, $paymentIntentId, (int) ($object['amount'] ?? 0))
                : null;
        }
        $reference = $object['metadata']['booking_reference'] ?? null;
        if (! is_string($reference) || $reference === '') {
            return null;
        }

        return match ($event->type) {
            'checkout.session.completed' => $this->completedCheckout($reference, $object),
            'checkout.session.expired' => new PaymentEvent(PaymentEventKind::CheckoutExpired, $reference),
            'payment_intent.succeeded' => new PaymentEvent(PaymentEventKind::PaymentCaptured, $reference, $object['id'], (int) $object['amount_received']),
            'payment_intent.canceled' => new PaymentEvent(PaymentEventKind::AuthorizationCanceled, $reference, $object['id']),
            default => null,
        };
    }

    /**
     * Page terminée : l'autorisation est relue chez Stripe (statut « requires_capture » et
     * montant réellement autorisé), plutôt que déduite de l'état de la session.
     *
     * @param  array<string, mixed>  $session
     */
    private function completedCheckout(string $reference, array $session): PaymentEvent
    {
        $paymentIntentId = $session['payment_intent'] ?? null;
        if (! is_string($paymentIntentId)) {
            return new PaymentEvent(PaymentEventKind::CheckoutCompleted, $reference);
        }
        try {
            $intent = $this->stripe->paymentIntents->retrieve($paymentIntentId);
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }

        return new PaymentEvent(
            PaymentEventKind::CheckoutCompleted,
            $reference,
            $paymentIntentId,
            (int) $intent->amount_capturable,
            authorized: $intent->status === 'requires_capture',
        );
    }

    /**
     * Paramètres de la session Checkout.
     *
     * @return array<string, mixed>
     */
    public static function params(CheckoutRequest $request): array
    {
        $metadata = ['booking_reference' => $request->reference];

        return array_filter([
            'mode' => 'payment',
            'integration_identifier' => self::INTEGRATION,
            'client_reference_id' => $request->reference,
            'customer_email' => $request->customerEmail,
            'locale' => $request->locale,
            'submit_type' => 'book',
            // Carte seule, quel que soit le réglage du tableau de bord : autorisation puis débit à
            // la validation, remboursement sur la carte (pas de Klarna, Satispay… ni de paiement
            // confirmé après coup, que le site ne traite pas).
            'allowed_payment_method_types' => ['card'],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'eur',
                    'unit_amount' => $request->amount,
                    'product_data' => ['name' => $request->label, 'description' => $request->description],
                ],
            ]],
            'payment_intent_data' => [
                'capture_method' => 'manual',
                'description' => $request->description,
                'metadata' => $metadata,
            ],
            'metadata' => $metadata,
            'custom_text' => ['submit' => ['message' => $request->notice]],
            'expires_at' => $request->expiresAt->getTimestamp(),
            'success_url' => $request->successUrl,
            'cancel_url' => $request->cancelUrl,
        ], fn ($value) => $value !== null);
    }
}

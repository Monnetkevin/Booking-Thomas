<?php

namespace App\Services\Payment;

use Stripe\Exception\ExceptionInterface;
use Stripe\Exception\InvalidRequestException;
use Stripe\StripeClient;

/**
 * Stripe Checkout, page hébergée par Stripe (aucune donnée de carte sur nos serveurs).
 *
 * Capture manuelle : le montant est autorisé au paiement et débité seulement quand l'hôte
 * valide la réservation (sinon l'autorisation est annulée, sans frais). Stripe ne propose
 * donc que les moyens de paiement qui l'acceptent (cartes, Apple Pay, Google Pay, Link).
 * Pas de liste de moyens de paiement : ceux du tableau de bord Stripe s'appliquent.
 */
class StripePaymentGateway implements PaymentGateway
{
    /** Repère ces sessions dans le tableau de bord Stripe. */
    public const INTEGRATION = 'booking-thomas-reservation-qkzmvtwr';

    public function __construct(private readonly StripeClient $stripe) {}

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

    public function expireCheckout(string $sessionId): void
    {
        try {
            $this->stripe->checkout->sessions->expire($sessionId);
        } catch (InvalidRequestException) {
            // Page déjà fermée (payée ou expirée d'elle-même) : rien à faire.
        } catch (ExceptionInterface $e) {
            throw new PaymentUnavailableException($e->getMessage(), 0, $e);
        }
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

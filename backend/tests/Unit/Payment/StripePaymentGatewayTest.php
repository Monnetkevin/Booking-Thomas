<?php

use App\Services\Payment\CheckoutRequest;
use App\Services\Payment\StripePaymentGateway;
use Carbon\CarbonImmutable;

function checkoutRequest(?string $email = 'camille@example.com'): CheckoutRequest
{
    return new CheckoutRequest(
        reference: 'BT-ABCD1234',
        amount: 28600,
        label: 'Le Cocon',
        description: 'mar. 17 nov. 2026 → ven. 20 nov. 2026 · réservation BT-ABCD1234',
        notice: 'Votre carte est seulement autorisée.',
        customerEmail: $email,
        locale: 'fr',
        successUrl: 'https://exemple.test/reservation/BT-ABCD1234?signature=x',
        cancelUrl: 'https://exemple.test/reservation/BT-ABCD1234?signature=x',
        expiresAt: CarbonImmutable::parse('2026-11-10 14:31:00'),
    );
}

it('autorise seulement le montant : débit à la validation par l’hôte', function () {
    $params = StripePaymentGateway::params(checkoutRequest());

    expect($params['mode'])->toBe('payment')
        ->and($params['payment_intent_data']['capture_method'])->toBe('manual')
        ->and($params['allowed_payment_method_types'])->toBe(['card'])
        ->and($params['payment_intent_data']['metadata'])->toBe(['booking_reference' => 'BT-ABCD1234'])
        ->and($params['metadata'])->toBe(['booking_reference' => 'BT-ABCD1234'])
        ->and($params['client_reference_id'])->toBe('BT-ABCD1234')
        // Une seule ligne au total calculé par le serveur, en centimes d'euro.
        ->and($params['line_items'])->toBe([[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'eur',
                'unit_amount' => 28600,
                'product_data' => ['name' => 'Le Cocon', 'description' => 'mar. 17 nov. 2026 → ven. 20 nov. 2026 · réservation BT-ABCD1234'],
            ],
        ]])
        ->and($params['custom_text']['submit']['message'])->toBe('Votre carte est seulement autorisée.')
        ->and($params['expires_at'])->toBe(CarbonImmutable::parse('2026-11-10 14:31:00')->getTimestamp());
});

it('laisse Stripe choisir les moyens de paiement (tableau de bord)', function () {
    expect(StripePaymentGateway::params(checkoutRequest()))->not->toHaveKey('payment_method_types');
});

it('n’envoie pas d’e-mail vide', function () {
    expect(StripePaymentGateway::params(checkoutRequest(null)))->not->toHaveKey('customer_email');
});

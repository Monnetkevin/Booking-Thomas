<?php

use App\Services\Payment\CheckoutLine;
use App\Services\Payment\CheckoutRequest;
use App\Services\Payment\StripePaymentGateway;
use Carbon\CarbonImmutable;

function checkoutRequest(?string $email = 'camille@example.com', bool $saveCard = false): CheckoutRequest
{
    return new CheckoutRequest(
        reference: 'BT-ABCD1234',
        lines: [new CheckoutLine('Le Cocon · 3 nuits', 26600, 'mar. 17 nov. 2026 → ven. 20 nov. 2026 · réservation BT-ABCD1234'), new CheckoutLine('Frais de ménage', 2000)],
        description: 'mar. 17 nov. 2026 → ven. 20 nov. 2026 · réservation BT-ABCD1234',
        notice: 'Votre carte est seulement autorisée.',
        customerEmail: $email,
        locale: 'fr',
        successUrl: 'https://exemple.test/reservation/BT-ABCD1234?signature=x',
        cancelUrl: 'https://exemple.test/reservation/BT-ABCD1234?signature=x',
        expiresAt: CarbonImmutable::parse('2026-11-10 14:31:00'),
        saveCard: $saveCard,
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
        // Une ligne par élément du prix, en centimes d'euro ; pas de description vide.
        ->and($params['line_items'])->toBe([[
            'quantity' => 1,
            'price_data' => [
                'currency' => 'eur',
                'unit_amount' => 26600,
                'product_data' => ['name' => 'Le Cocon · 3 nuits', 'description' => 'mar. 17 nov. 2026 → ven. 20 nov. 2026 · réservation BT-ABCD1234'],
            ],
        ], [
            'quantity' => 1,
            'price_data' => ['currency' => 'eur', 'unit_amount' => 2000, 'product_data' => ['name' => 'Frais de ménage']],
        ]])
        ->and($params['custom_text']['submit']['message'])->toBe('Votre carte est seulement autorisée.')
        ->and($params['expires_at'])->toBe(CarbonImmutable::parse('2026-11-10 14:31:00')->getTimestamp());
});

it('enregistre la carte seulement s’il y a une caution, sans changer l’autorisation', function () {
    $params = StripePaymentGateway::params(checkoutRequest(saveCard: true));
    expect($params['customer_creation'])->toBe('always')
        ->and($params['payment_intent_data']['setup_future_usage'])->toBe('off_session')
        ->and($params['payment_intent_data']['capture_method'])->toBe('manual');

    $params = StripePaymentGateway::params(checkoutRequest());
    expect($params)->not->toHaveKey('customer_creation')
        ->and($params['payment_intent_data'])->not->toHaveKey('setup_future_usage');
});

it('n’envoie pas d’e-mail vide', function () {
    expect(StripePaymentGateway::params(checkoutRequest(null)))->not->toHaveKey('customer_email');
});

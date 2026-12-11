<?php

use App\Services\Payment\PaymentUnavailableException;
use App\Services\Payment\StripePaymentGateway;
use Stripe\StripeClient;

beforeEach(function () {
    $this->gateway = new StripePaymentGateway(new StripeClient(['api_key' => 'sk_test_tests', 'max_network_retries' => 0]));
    $this->stripeHttp->errors['POST /v1/payment_intents/pi_1/capture'] = [400, ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'Déjà débité.']];
});

it('tient pour réussi un débit déjà fait (réponse perdue au premier essai)', function () {
    $this->stripeHttp->responses['GET /v1/payment_intents/pi_1'] = ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded'];

    $this->gateway->capture('pi_1');

    expect($this->stripeHttp->requests)->toBe(['POST /v1/payment_intents/pi_1/capture', 'GET /v1/payment_intents/pi_1']);
});

it('signale l’échec d’un débit sur une autorisation annulée', function () {
    $this->stripeHttp->responses['GET /v1/payment_intents/pi_1'] = ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'canceled'];

    $this->gateway->capture('pi_1');
})->throws(PaymentUnavailableException::class);

it('tient pour terminée l’annulation d’une autorisation déjà annulée ou déjà débitée', function () {
    $this->stripeHttp->errors['POST /v1/payment_intents/pi_1/cancel'] = [400, ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'Déjà annulée.']];

    $this->gateway->cancelAuthorization('pi_1');

    expect($this->stripeHttp->requests)->toBe(['POST /v1/payment_intents/pi_1/cancel'])
        // Pas de clé d'idempotence fixe : Stripe rejouerait 24 h une première erreur passagère.
        ->and(collect($this->stripeHttp->headers['POST /v1/payment_intents/pi_1/cancel'])->contains(fn (string $header) => str_starts_with(strtolower($header), 'idempotency-key')))->toBeFalse();
});

it('rembourse le montant exact avec la clé donnée et renvoie le remboursement', function () {
    $this->stripeHttp->responses['POST /v1/refunds'] = ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded'];

    expect($this->gateway->refund('pi_1', 19500, 'refund-pi_1-1'))->toBe('re_1')
        ->and($this->stripeHttp->requests)->toBe(['POST /v1/refunds'])
        ->and($this->stripeHttp->params['POST /v1/refunds'])->toMatchArray(['payment_intent' => 'pi_1', 'amount' => 19500])
        // Même clé au nouvel essai (réponse perdue) : Stripe renvoie le même remboursement.
        ->and(collect($this->stripeHttp->headers['POST /v1/refunds'])->contains(fn (string $header) => strtolower($header) === 'idempotency-key: refund-pi_1-1'))->toBeTrue();
});

it('signale un remboursement refusé par Stripe', function () {
    $this->stripeHttp->errors['POST /v1/refunds'] = [400, ['type' => 'invalid_request_error', 'code' => 'balance_insufficient', 'message' => 'Solde insuffisant.']];

    $this->gateway->refund('pi_1', 19500, 'refund-pi_1-1');
})->throws(PaymentUnavailableException::class);

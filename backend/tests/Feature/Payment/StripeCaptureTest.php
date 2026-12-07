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

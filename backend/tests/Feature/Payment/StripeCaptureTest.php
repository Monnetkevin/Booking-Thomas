<?php

use App\Jobs\CancelPaymentAuthorization;
use App\Services\Payment\PaymentAlreadyCapturedException;
use App\Services\Payment\PaymentUnavailableException;
use App\Services\Payment\StripePaymentGateway;
use Stripe\StripeClient;
use Tests\Fakes\FakePaymentGateway;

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

it('tient pour réussie l’annulation d’une autorisation déjà annulée', function () {
    $this->stripeHttp->errors['POST /v1/payment_intents/pi_1/cancel'] = [400, ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'Déjà annulée.']];
    $this->stripeHttp->responses['GET /v1/payment_intents/pi_1'] = ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'canceled'];

    $this->gateway->cancelAuthorization('pi_1');

    expect($this->stripeHttp->requests)->toBe(['POST /v1/payment_intents/pi_1/cancel', 'GET /v1/payment_intents/pi_1'])
        // Pas de clé d'idempotence fixe : Stripe rejouerait 24 h une première erreur passagère.
        ->and(collect($this->stripeHttp->headers['POST /v1/payment_intents/pi_1/cancel'])->contains(fn (string $header) => str_starts_with(strtolower($header), 'idempotency-key')))->toBeFalse();
});

it('ne tient jamais pour annulée une autorisation déjà débitée', function () {
    $this->stripeHttp->errors['POST /v1/payment_intents/pi_1/cancel'] = [400, ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'Déjà débitée.']];
    $this->stripeHttp->responses['GET /v1/payment_intents/pi_1'] = ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded'];

    $this->gateway->cancelAuthorization('pi_1');
})->throws(PaymentAlreadyCapturedException::class);

it('réessaie une annulation qui a échoué, sans rejouer la première réponse de Stripe', function () {
    $this->stripeHttp->errors['POST /v1/payment_intents/pi_1/cancel'] = [400, ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'En cours.']];
    $this->stripeHttp->responses['GET /v1/payment_intents/pi_1'] = ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'processing'];

    $this->gateway->cancelAuthorization('pi_1');
})->throws(PaymentUnavailableException::class);

it('ne reprend pas le job d’annulation d’une autorisation déjà débitée', function () {
    $payments = new FakePaymentGateway;
    $payments->alreadyCaptured = true;

    (new CancelPaymentAuthorization('pi_1'))->handle($payments);

    expect($payments->canceled)->toBe([]);
});

it('rembourse un paiement qui n’a pas encore de remboursement, sans clé d’idempotence fixe', function () {
    $this->stripeHttp->responses['GET /v1/refunds'] = ['object' => 'list', 'data' => [['id' => 're_0', 'object' => 'refund', 'status' => 'failed']], 'has_more' => false];
    $this->stripeHttp->responses['POST /v1/refunds'] = ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded'];

    $this->gateway->refund('pi_1', 19500);

    expect($this->stripeHttp->requests)->toBe(['GET /v1/refunds', 'POST /v1/refunds'])
        // Stripe rejouerait 24 h une première erreur (solde insuffisant…) avec une clé fixe.
        ->and(collect($this->stripeHttp->headers['POST /v1/refunds'])->contains(fn (string $header) => str_starts_with(strtolower($header), 'idempotency-key')))->toBeFalse();
});

it('ne rembourse pas deux fois un paiement déjà remboursé (réponse perdue, tableau de bord)', function () {
    $this->stripeHttp->responses['GET /v1/refunds'] = ['object' => 'list', 'data' => [['id' => 're_1', 'object' => 'refund', 'status' => 'pending', 'amount' => 19500]], 'has_more' => false];

    $this->gateway->refund('pi_1', 19500);

    expect($this->stripeHttp->requests)->toBe(['GET /v1/refunds']);
});

it('ne rembourse que le reste quand une partie a déjà été rendue depuis le tableau de bord', function () {
    $this->stripeHttp->responses['GET /v1/refunds'] = ['object' => 'list', 'data' => [['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 5000]], 'has_more' => false];
    $this->stripeHttp->responses['POST /v1/refunds'] = ['id' => 're_2', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 14500];

    $this->gateway->refund('pi_1', 19500);

    expect($this->stripeHttp->requests)->toBe(['GET /v1/refunds', 'POST /v1/refunds'])
        ->and($this->stripeHttp->params['POST /v1/refunds'])->toMatchArray(['payment_intent' => 'pi_1', 'amount' => 14500]);
});

it('signale un remboursement refusé par Stripe', function () {
    $this->stripeHttp->responses['GET /v1/refunds'] = ['object' => 'list', 'data' => [], 'has_more' => false];
    $this->stripeHttp->errors['POST /v1/refunds'] = [400, ['type' => 'invalid_request_error', 'code' => 'balance_insufficient', 'message' => 'Solde insuffisant.']];

    $this->gateway->refund('pi_1', 19500);
})->throws(PaymentUnavailableException::class);

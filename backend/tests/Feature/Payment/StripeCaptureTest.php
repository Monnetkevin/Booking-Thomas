<?php

use App\Services\Payment\CardRefund;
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

/** Remboursements déjà faits sur le paiement, tels que Stripe les liste. */
function stripeRefunds(array $refunds = []): void
{
    test()->stripeHttp->responses['GET /v1/refunds'] = ['object' => 'list', 'data' => $refunds, 'has_more' => false];
}

it('rembourse le montant exact avec la clé donnée et renvoie le remboursement', function () {
    stripeRefunds([['id' => 're_0', 'object' => 'refund', 'amount' => 5000, 'status' => 'succeeded', 'metadata' => ['key' => 'refund-autre']]]);
    $this->stripeHttp->responses['POST /v1/refunds'] = ['id' => 're_1', 'object' => 'refund', 'amount' => 19500, 'status' => 'succeeded'];

    expect($this->gateway->refund('pi_1', 19500, 'refund-pi_1-1'))->toEqual(new CardRefund('re_1', 19500))
        ->and($this->stripeHttp->requests)->toBe(['GET /v1/refunds', 'POST /v1/refunds'])
        ->and($this->stripeHttp->params['POST /v1/refunds'])->toMatchArray(['payment_intent' => 'pi_1', 'amount' => 19500, 'metadata' => ['key' => 'refund-pi_1-1']])
        // Même clé au nouvel essai (réponse perdue) : Stripe renvoie le même remboursement.
        ->and(collect($this->stripeHttp->headers['POST /v1/refunds'])->contains(fn (string $header) => strtolower($header) === 'idempotency-key: refund-pi_1-1'))->toBeTrue();
});

it('reprend à son montant un remboursement déjà fait avec la même clé, même après les 24 h de Stripe', function () {
    stripeRefunds([['id' => 're_1', 'object' => 'refund', 'amount' => 19500, 'status' => 'succeeded', 'metadata' => ['key' => 'cancel-BT-1']]]);

    // Palier franchi depuis l'essai dont la réponse s'est perdue : rien n'est refait, le montant
    // réellement rendu est renvoyé.
    expect($this->gateway->refund('pi_1', 10000, 'cancel-BT-1'))->toEqual(new CardRefund('re_1', 19500))
        ->and($this->stripeHttp->requests)->toBe(['GET /v1/refunds']);
});

it('refait un remboursement de même clé refusé par la banque, avec une autre clé chez Stripe', function () {
    stripeRefunds([['id' => 're_1', 'object' => 'refund', 'amount' => 19500, 'status' => 'failed', 'metadata' => ['key' => 'cancel-BT-1']]]);
    $this->stripeHttp->responses['POST /v1/refunds'] = ['id' => 're_2', 'object' => 'refund', 'amount' => 19500, 'status' => 'pending'];

    expect($this->gateway->refund('pi_1', 19500, 'cancel-BT-1'))->toEqual(new CardRefund('re_2', 19500))
        ->and($this->stripeHttp->params['POST /v1/refunds']['metadata'])->toBe(['key' => 'cancel-BT-1'])
        ->and(collect($this->stripeHttp->headers['POST /v1/refunds'])->contains(fn (string $header) => strtolower($header) === 'idempotency-key: cancel-bt-1-1'))->toBeTrue();
});

it('signale un remboursement refusé par Stripe', function () {
    stripeRefunds();
    $this->stripeHttp->errors['POST /v1/refunds'] = [400, ['type' => 'invalid_request_error', 'code' => 'balance_insufficient', 'message' => 'Solde insuffisant.']];

    $this->gateway->refund('pi_1', 19500, 'refund-pi_1-1');
})->throws(PaymentUnavailableException::class);

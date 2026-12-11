<?php

use App\Services\Payment\PaymentUnavailableException;
use App\Services\Payment\RefundAlreadyMadeException;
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
    stripeRefunds([['id' => 're_0', 'object' => 'refund', 'amount' => 5000, 'metadata' => ['key' => 'refund-autre']]]);
    $this->stripeHttp->responses['POST /v1/refunds'] = ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded'];

    expect($this->gateway->refund('pi_1', 19500, 'refund-pi_1-1'))->toBe('re_1')
        ->and($this->stripeHttp->requests)->toBe(['GET /v1/refunds', 'POST /v1/refunds'])
        ->and($this->stripeHttp->params['POST /v1/refunds'])->toMatchArray(['payment_intent' => 'pi_1', 'amount' => 19500, 'metadata' => ['key' => 'refund-pi_1-1']])
        // Même clé au nouvel essai (réponse perdue) : Stripe renvoie le même remboursement.
        ->and(collect($this->stripeHttp->headers['POST /v1/refunds'])->contains(fn (string $header) => strtolower($header) === 'idempotency-key: refund-pi_1-1'))->toBeTrue();
});

it('reprend un remboursement déjà fait avec la même clé, même après les 24 h de Stripe', function () {
    stripeRefunds([['id' => 're_1', 'object' => 'refund', 'amount' => 19500, 'status' => 'succeeded', 'metadata' => ['key' => 'refund-pi_1-1']]]);

    expect($this->gateway->refund('pi_1', 19500, 'refund-pi_1-1'))->toBe('re_1')
        ->and($this->stripeHttp->requests)->toBe(['GET /v1/refunds']);
    // Même clé pour un autre montant : déjà rendu, rien n'est refait.
    expect(fn () => $this->gateway->refund('pi_1', 10000, 'refund-pi_1-1'))->toThrow(RefundAlreadyMadeException::class)
        ->and($this->stripeHttp->requests)->not->toContain('POST /v1/refunds');
});

it('ne prend pas pour réussi un remboursement de même clé refusé par la banque', function () {
    stripeRefunds([['id' => 're_1', 'object' => 'refund', 'amount' => 19500, 'status' => 'failed', 'metadata' => ['key' => 'refund-pi_1-1']]]);

    // Échec ordinaire (rien n'a été rendu), pas « déjà remboursé ».
    expect(fn () => $this->gateway->refund('pi_1', 19500, 'refund-pi_1-1'))
        ->toThrow(fn (PaymentUnavailableException $e) => expect($e)->not->toBeInstanceOf(RefundAlreadyMadeException::class))
        ->and($this->stripeHttp->requests)->toBe(['GET /v1/refunds']);
});

it('signale un remboursement refusé par Stripe', function () {
    stripeRefunds();
    $this->stripeHttp->errors['POST /v1/refunds'] = [400, ['type' => 'invalid_request_error', 'code' => 'balance_insufficient', 'message' => 'Solde insuffisant.']];

    $this->gateway->refund('pi_1', 19500, 'refund-pi_1-1');
})->throws(PaymentUnavailableException::class);

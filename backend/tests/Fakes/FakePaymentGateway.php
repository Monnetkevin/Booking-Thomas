<?php

namespace Tests\Fakes;

use App\Services\Payment\CheckoutRequest;
use App\Services\Payment\CheckoutSession;
use App\Services\Payment\PaymentAlreadyCapturedException;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentUnavailableException;

/** Prestataire de paiement des tests : aucune requête réseau, demandes gardées pour le test. */
class FakePaymentGateway implements PaymentGateway
{
    /** @var list<CheckoutRequest> */
    public array $checkouts = [];

    /** @var list<string> autorisations annulées */
    public array $canceled = [];

    /** @var list<string> montants débités */
    public array $captured = [];

    /** @var list<array{string, int}> remboursements : [paiement, montant] */
    public array $refunds = [];

    /** @var array<string, string> remboursement créé par clé d'idempotence */
    public array $refundKeys = [];

    /** Simule un débit refusé (autorisation échue, carte bloquée). */
    public bool $captureFails = false;

    /** Simule un prestataire injoignable. */
    public bool $unavailable = false;

    /** Simule une autorisation déjà débitée, qu'on ne peut plus annuler. */
    public bool $alreadyCaptured = false;

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }
        $this->checkouts[] = $request;
        $id = 'cs_test_'.count($this->checkouts);

        return new CheckoutSession($id, "https://checkout.stripe.test/c/pay/$id");
    }

    public function cancelAuthorization(string $paymentIntentId): void
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }
        if ($this->alreadyCaptured) {
            throw new PaymentAlreadyCapturedException('Déjà débitée (test).');
        }
        $this->canceled[] = $paymentIntentId;
    }

    public function capture(string $paymentIntentId): void
    {
        if ($this->unavailable || $this->captureFails) {
            throw new PaymentUnavailableException('Débit refusé (test).');
        }
        $this->captured[] = $paymentIntentId;
    }

    public function refund(string $paymentIntentId, int $amount, string $idempotencyKey): string
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Remboursement refusé (test).');
        }
        // Comme Stripe : même clé, même remboursement.
        if (! isset($this->refundKeys[$idempotencyKey])) {
            $this->refunds[] = [$paymentIntentId, $amount];
            $this->refundKeys[$idempotencyKey] = 're_test_'.count($this->refunds);
        }

        return $this->refundKeys[$idempotencyKey];
    }
}

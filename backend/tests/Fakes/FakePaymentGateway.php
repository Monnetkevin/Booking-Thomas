<?php

namespace Tests\Fakes;

use App\Services\Payment\CardDeclinedException;
use App\Services\Payment\CardRefund;
use App\Services\Payment\CheckoutRequest;
use App\Services\Payment\CheckoutSession;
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

    /** @var array<string, CardRefund> remboursement créé par clé d'idempotence */
    public array $refundKeys = [];

    /** @var list<string> clients supprimés, avec leur carte */
    public array $deletedCustomers = [];

    /** @var list<array{string, int}> débits de la caution : [client, montant] */
    public array $depositCharges = [];

    /** @var array<string, string> débit réussi de la caution par clé */
    public array $depositKeys = [];

    /** @var array<string, string> paiement par page de paiement payée */
    public array $paidCheckouts = [];

    /** Simule un débit de la caution fait, mais dont la réponse se perd. */
    public bool $depositResponseLost = false;

    /** Simule une banque qui refuse le débit de la caution. */
    public bool $cardDeclined = false;

    /** Simule un débit refusé (autorisation échue, carte bloquée). */
    public bool $captureFails = false;

    /** Simule un prestataire injoignable. */
    public bool $unavailable = false;

    public function createCheckout(CheckoutRequest $request): CheckoutSession
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }
        $this->checkouts[] = $request;
        $id = 'cs_test_'.count($this->checkouts);

        return new CheckoutSession($id, "https://checkout.stripe.test/c/pay/$id");
    }

    public function findCheckoutPayment(string $sessionId): ?string
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }

        return $this->paidCheckouts[$sessionId] ?? null;
    }

    public function cancelAuthorization(string $paymentIntentId): void
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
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

    public function refund(string $paymentIntentId, int $amount, string $idempotencyKey, ?string $attemptKey = null): CardRefund
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Remboursement refusé (test).');
        }
        // Comme Stripe : même clé, même remboursement, à son montant.
        if (! isset($this->refundKeys[$idempotencyKey])) {
            $this->refunds[] = [$paymentIntentId, $amount];
            $this->refundKeys[$idempotencyKey] = new CardRefund('re_test_'.count($this->refunds), $amount);
        }

        return $this->refundKeys[$idempotencyKey];
    }

    public function chargeSavedCard(string $customerId, int $amount, string $reference, string $key, int $attempt): string
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }
        if ($this->cardDeclined) {
            throw new CardDeclinedException('Carte refusée (test).');
        }
        $this->depositCharges[] = [$customerId, $amount];

        $this->depositKeys[$key] = 'pi_caution_'.count($this->depositCharges);
        if ($this->depositResponseLost) {
            throw new PaymentUnavailableException('Réponse perdue (test).');
        }

        return $this->depositKeys[$key];
    }

    public function findDepositCharge(string $customerId, string $key): ?string
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }

        return $this->depositKeys[$key] ?? null;
    }

    public function deleteCustomer(string $customerId): void
    {
        if ($this->unavailable) {
            throw new PaymentUnavailableException('Prestataire injoignable (test).');
        }
        $this->deletedCustomers[] = $customerId;
    }
}

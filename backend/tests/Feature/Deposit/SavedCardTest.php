<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentEventKind;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Booking;
use App\Models\User;
use App\Services\Deposit\SavedCardService;
use App\Services\Payment\BookingPaymentService;
use App\Services\Payment\CheckoutService;
use App\Services\Payment\PaymentEvent;
use App\Services\Payment\PaymentUnavailableException;
use App\Services\Payment\PaymentWebhooks;
use App\Services\Payment\StripePaymentGateway;
use App\Services\Payment\WebhookEvent;
use App\Services\Privacy\GuestPrivacyService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;
use Stripe\StripeClient;

beforeEach(fn () => Mail::fake());

it('demande à Stripe d’enregistrer la carte seulement pour une réservation avec caution', function () {
    $checkout = app(CheckoutService::class);
    $checkout->start(Booking::factory()->pending()->create(['deposit_amount' => 40000]));
    $checkout->start(Booking::factory()->pending()->create());

    expect($this->payments->checkouts[0]->saveCard)->toBeTrue()
        ->and($this->payments->checkouts[1]->saveCard)->toBeFalse();
});

it('lit le client Stripe dans la page de paiement terminée', function () {
    $event = fn (array $object) => app(PaymentWebhooks::class)->translate(new WebhookEvent('evt_1', 'checkout.session.completed', ['data' => ['object' => [
        'payment_intent' => 'pi_1', 'amount_total' => 28600, 'metadata' => ['booking_reference' => 'BT-1'], ...$object,
    ]]]));

    expect($event(['customer' => 'cus_1'])->customerId)->toBe('cus_1')
        ->and($event(['customer' => null])->customerId)->toBeNull();
});

it('garde le client Stripe, même quand le paiement arrive trop tard : la carte sera retirée', function () {
    // Nuits à venir, mais logement retiré du site pendant le paiement.
    $booking = Booking::factory()->pending()->create(['deposit_amount' => 40000]);
    $booking->apartment->update(['status' => 'draft']);

    app(BookingPaymentService::class)->handle(new PaymentEvent(PaymentEventKind::CheckoutCompleted, $booking->reference, 'pi_1', 28600, customerId: 'cus_1'));

    expect($booking->refresh()->status)->toBe(BookingStatus::Declined)
        ->and($booking->stripe_customer_id)->toBe('cus_1');
});

it('retire de Stripe la carte des réservations refusées, jamais celle d’un séjour à venir ou d’un paiement en retard', function () {
    $declined = Booking::factory()->create(['status' => BookingStatus::Declined, 'stripe_customer_id' => 'cus_refusee']);
    Booking::factory()->create(['status' => BookingStatus::Expired, 'stripe_customer_id' => 'cus_paiement_en_retard']);
    Booking::factory()->create(['status' => BookingStatus::AwaitingApproval, 'stripe_customer_id' => 'cus_a_valider']);
    Booking::factory()->create(['status' => BookingStatus::Confirmed, 'stripe_customer_id' => 'cus_confirmee']);

    $this->artisan('deposits:remove-cards')->assertSuccessful();

    expect($this->payments->deletedCustomers)->toBe(['cus_refusee'])
        ->and($declined->refresh()->stripe_customer_id)->toBeNull()
        ->and(Booking::whereNotNull('stripe_customer_id')->count())->toBe(3);
});

it('retire la carte une fois le délai pour débiter passé, à l’annulation ou à l’anonymisation', function () {
    Date::setTestNow('2026-12-21 04:00:00');
    $booking = fn (string $customer, array $attributes = []) => Booking::factory()->create([
        'status' => BookingStatus::Completed, 'arrival' => '2026-12-10', 'departure' => '2026-12-13', 'stripe_customer_id' => $customer, ...$attributes,
    ]);
    $booking('cus_delai_passe');
    $booking('cus_dernier_jour', ['departure' => '2026-12-14']);
    $booking('cus_annulee', ['status' => BookingStatus::Cancelled, 'arrival' => '2027-01-10', 'departure' => '2027-01-12']);
    $booking('cus_anonyme', ['departure' => '2026-12-18', 'anonymized_at' => now()]);
    // Un lien de paiement se paie sans la carte enregistrée ; un débit sans réponse se vérifie avec elle.
    foreach (['cus_lien_en_attente' => 'deposit-link-1', 'cus_debit_sans_reponse' => 'deposit-2'] as $customer => $key) {
        $booking($customer)->payments()->create(['type' => PaymentType::Deposit, 'status' => PaymentStatus::Pending, 'amount' => 12000, 'idempotency_key' => $key]);
    }

    app(SavedCardService::class)->removeUnused();

    expect($this->payments->deletedCustomers)->toEqualCanonicalizing(['cus_delai_passe', 'cus_annulee', 'cus_anonyme', 'cus_lien_en_attente']);
});

it('garde le client Stripe à l’anonymisation, jusqu’au retrait de la carte', function () {
    $booking = Booking::factory()->create(['status' => BookingStatus::Completed, 'arrival' => '2026-01-10', 'departure' => '2026-01-12', 'stripe_customer_id' => 'cus_1']);
    app(GuestPrivacyService::class)->anonymize($booking);

    expect($booking->refresh()->stripe_customer_id)->toBe('cus_1');
    $this->artisan('deposits:remove-cards')->assertSuccessful();
    expect($booking->refresh()->stripe_customer_id)->toBeNull();
});

it('dit sur la fiche que la carte est supprimée', function () {
    $booking = Booking::factory()->create(['status' => BookingStatus::Completed, 'deposit_amount' => 40000, 'stripe_customer_id' => 'cus_1']);
    $path = "/api/admin/bookings/{$booking->reference}";
    $this->actingAs(User::factory()->create())->getJson($path)->assertJsonPath('data.deposit.card_removed', false);

    $booking->update(['stripe_customer_id' => null]);
    $this->getJson($path)->assertJsonPath('data.deposit.card_removed', true)->assertJsonPath('data.deposit.chargeable', false);
});

it('supprime le client créé par une carte refusée quand la page de paiement expire', function () {
    $booking = Booking::factory()->pending()->create(['deposit_amount' => 40000]);
    $event = fn (?string $customer) => app(PaymentWebhooks::class)->translate(new WebhookEvent('evt_1', 'checkout.session.expired', ['data' => ['object' => [
        'customer' => $customer, 'metadata' => ['booking_reference' => $booking->reference],
    ]]]));
    expect($event(null))->toBeNull();

    app(BookingPaymentService::class)->handle($event('cus_essai'));
    expect($this->payments->deletedCustomers)->toBe(['cus_essai']);
});

it('reprend le lendemain quand Stripe est injoignable', function () {
    $booking = Booking::factory()->create(['status' => BookingStatus::Declined, 'stripe_customer_id' => 'cus_1']);

    $this->payments->unavailable = true;
    $this->artisan('deposits:remove-cards')->assertSuccessful();
    expect($booking->refresh()->stripe_customer_id)->toBe('cus_1');

    $this->payments->unavailable = false;
    $this->artisan('deposits:remove-cards')->assertSuccessful();
    expect($booking->refresh()->stripe_customer_id)->toBeNull();
});

it('planifie le retrait des cartes chaque jour', function () {
    $event = collect(Schedule::events())->first(fn ($event) => str_contains((string) $event->command, 'deposits:remove-cards'));

    expect($event?->expression)->toBe('0 4 * * *');
});

describe('suppression du client chez Stripe', function () {
    beforeEach(fn () => $this->gateway = new StripePaymentGateway(new StripeClient(['api_key' => 'sk_test_tests', 'max_network_retries' => 0])));

    it('tient pour supprimé un client qui n’existe plus', function () {
        $this->stripeHttp->errors['DELETE /v1/customers/cus_1'] = [404, ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such customer']];

        $this->gateway->deleteCustomer('cus_1');

        expect($this->stripeHttp->requests)->toBe(['DELETE /v1/customers/cus_1']);
    });

    it('signale un droit manquant ou une panne', function () {
        $this->stripeHttp->errors['DELETE /v1/customers/cus_1'] = [403, ['type' => 'invalid_request_error', 'message' => 'Permission manquante']];

        $this->gateway->deleteCustomer('cus_1');
    })->throws(PaymentUnavailableException::class);
});

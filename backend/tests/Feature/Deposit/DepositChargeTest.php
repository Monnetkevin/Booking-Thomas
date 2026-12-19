<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\DepositChargedGuest;
use App\Mail\RefundIssuedGuest;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

beforeEach(function () {
    Date::setTestNow('2026-12-12 10:00:00');
    Mail::fake();
    $this->admin = User::factory()->create();
    $this->apartment = Apartment::factory()->create(['name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon']]);
    // Séjour de 345 € en cours, payé par carte, caution de 400 € acceptée.
    $this->booking = directBooking($this->apartment, '2026-12-10', '2026-12-13');
    $this->booking->update([
        'guest_email' => 'camille@example.com', 'locale' => 'fr', 'total_amount' => 34500,
        'deposit_amount' => 40000, 'deposit_accepted_at' => now(), 'stripe_customer_id' => 'cus_1',
    ]);
    $this->booking->payments()->create(['type' => PaymentType::Payment, 'amount' => 34500, 'status' => PaymentStatus::Succeeded, 'stripe_payment_intent_id' => 'pi_sejour']);
});

function chargeDeposit(Booking $booking, int $amount, ?string $key = null, string $reason = 'Vitre cassée')
{
    return test()->actingAs(test()->admin)->postJson("/api/admin/bookings/{$booking->reference}/deposit-charges", [
        'amount' => $amount, 'reason' => $reason, 'key' => $key ?? (string) Str::uuid(),
    ]);
}

function depositCharge(Booking $booking): Payment
{
    return $booking->payments()->where('type', PaymentType::Deposit)->sole();
}

/** Webhook Stripe signé d'un débit réussi de la caution. */
function depositWebhook(Booking $booking, string $paymentIntentId, int $amount, string $key, string $id = 'evt_caution')
{
    $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => 'payment_intent.succeeded', 'data' => ['object' => [
        'id' => $paymentIntentId, 'object' => 'payment_intent', 'amount' => $amount,
        'metadata' => ['deposit_reference' => $booking->reference, 'deposit_key' => $key],
    ]]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "$timestamp.$payload", TestCase::STRIPE_WEBHOOK_SECRET);

    return test()->call('POST', '/api/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
    ], $payload);
}

it('débite la caution sur la carte enregistrée, voyageur prévenu du motif, journal sans le motif', function () {
    chargeDeposit($this->booking, 12000)->assertNoContent();

    expect($this->payments->depositCharges)->toBe([['cus_1', 12000]])
        ->and(depositCharge($this->booking))
        ->amount->toBe(12000)->status->toBe(PaymentStatus::Succeeded)->reason->toBe('Vitre cassée')
        ->and(AuditLog::query()->where('action', 'deposit.charged')->sole()->after)->toBe(['charged' => 12000]);
    Mail::assertQueued(DepositChargedGuest::class, fn (DepositChargedGuest $mail) => $mail->hasTo('camille@example.com')
        && $mail->amount === 12000 && $mail->chargeReason === 'Vitre cassée');
});

it('montre la caution sur la fiche, à part de l’encaissé du séjour', function () {
    chargeDeposit($this->booking, 12000)->assertNoContent();

    $this->getJson("/api/admin/bookings/{$this->booking->reference}")
        ->assertJsonPath('data.deposit.amount', 40000)
        ->assertJsonPath('data.deposit.charged', 12000)
        ->assertJsonPath('data.deposit.remaining', 28000)
        ->assertJsonPath('data.deposit.deadline', '2026-12-20')
        ->assertJsonPath('data.deposit.chargeable', true)
        ->assertJsonPath('data.refundable', ['paid' => 34500, 'card' => 34500])
        ->assertJsonFragment(['type' => 'deposit', 'reason' => 'Vitre cassée', 'deposit_refundable' => 12000]);
});

it('ne débite qu’une fois un double envoi', function () {
    $key = (string) Str::uuid();
    chargeDeposit($this->booking, 12000, $key)->assertNoContent();
    chargeDeposit($this->booking, 12000, $key)->assertNoContent();

    expect($this->payments->depositCharges)->toHaveCount(1)
        ->and($this->booking->payments()->where('type', 'deposit')->count())->toBe(1);
    Mail::assertQueuedCount(1);
});

it('ne dépasse jamais la caution acceptée, tous débits compris', function () {
    chargeDeposit($this->booking, 30000)->assertNoContent();
    chargeDeposit($this->booking, 10001)->assertStatus(422)->assertJsonPath('code', 'deposit_exceeded');
    chargeDeposit($this->booking, 10000)->assertNoContent();

    expect($this->payments->depositCharges)->toHaveCount(2);
});

it('débite du jour d’arrivée au septième jour après le départ, inclus', function (string $today, int $status) {
    Date::setTestNow("$today 10:00:00");
    chargeDeposit($this->booking, 12000)->assertStatus($status);
})->with([
    'veille de l’arrivée' => ['2026-12-09', 409],
    'jour d’arrivée' => ['2026-12-10', 204],
    'sept jours après le départ' => ['2026-12-20', 204],
    'huit jours après le départ' => ['2026-12-21', 409],
]);

it('refuse sans séjour confirmé, sans carte ou sans caution', function (array $changes) {
    $this->booking->update($changes);
    chargeDeposit($this->booking, 12000)->assertStatus(409)->assertJsonPath('code', 'deposit_not_chargeable');

    expect($this->payments->depositCharges)->toBe([]);
})->with([
    'annulée' => [['status' => BookingStatus::Cancelled]],
    'carte retirée' => [['stripe_customer_id' => null]],
    'sans caution' => [['deposit_amount' => 0]],
]);

it('n’enregistre rien si la banque refuse ou si Stripe ne répond pas', function () {
    $this->payments->cardDeclined = true;
    chargeDeposit($this->booking, 12000)->assertStatus(422)->assertJsonPath('code', 'deposit_declined');

    $this->payments->cardDeclined = false;
    $this->payments->unavailable = true;
    chargeDeposit($this->booking, 12000)->assertStatus(502)->assertJsonPath('code', 'deposit_charge_failed');

    expect($this->booking->payments()->where('type', 'deposit')->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

it('demande un montant et un motif, à l’administrateur seulement', function () {
    chargeDeposit($this->booking, 0, reason: ' ')->assertStatus(422)->assertJsonValidationErrors(['amount', 'reason']);

    $this->admin = User::factory()->housekeeping()->create();
    chargeDeposit($this->booking, 12000)->assertForbidden();
});

it('enregistre par le webhook un débit dont la réponse s’est perdue, une seule fois, sans toucher au séjour', function () {
    $key = 'deposit-'.Str::uuid();
    depositWebhook($this->booking, 'pi_caution', 12000, $key)->assertOk();
    depositWebhook($this->booking, 'pi_caution', 12000, $key, 'evt_autre')->assertOk();

    expect(depositCharge($this->booking))->amount->toBe(12000)->reason->toBeNull()
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
    Mail::assertQueued(DepositChargedGuest::class, 1);
});

it('ne double pas au webhook un débit déjà enregistré', function () {
    $key = (string) Str::uuid();
    chargeDeposit($this->booking, 12000, $key)->assertNoContent();
    depositWebhook($this->booking, 'pi_caution_1', 12000, "deposit-$key")->assertOk();

    expect(depositCharge($this->booking)->reason)->toBe('Vitre cassée');
    Mail::assertQueuedCount(1);
});

it('rembourse un débit en tout ou partie, jamais plus, sur la carte débitée', function () {
    chargeDeposit($this->booking, 12000)->assertNoContent();
    $path = "/api/admin/bookings/{$this->booking->reference}/deposit-refunds";
    $refund = fn (int $amount, ?int $payment = null) => $this->postJson($path, [
        'payment_id' => $payment ?? depositCharge($this->booking)->id, 'amount' => $amount, 'key' => (string) Str::uuid(),
    ]);

    $refund(5000)->assertNoContent();
    $refund(7001)->assertStatus(422)->assertJsonPath('code', 'refund_exceeds_paid');
    // Le paiement du séjour ne se rembourse pas par ici.
    $refund(100, $this->booking->payments()->where('type', 'payment')->sole()->id)->assertStatus(422);

    expect($this->payments->refunds)->toBe([['pi_caution_1', 5000]])
        ->and($this->booking->payments()->where('type', 'deposit_refund')->sole()->amount)->toBe(5000)
        ->and(AuditLog::query()->where('action', 'deposit.refunded')->sole()->after)->toBe(['refunded' => 5000]);
    Mail::assertQueued(RefundIssuedGuest::class, 1);
    $this->getJson("/api/admin/bookings/{$this->booking->reference}")
        ->assertJsonPath('data.deposit.charged', 7000)
        ->assertJsonPath('data.refundable', ['paid' => 34500, 'card' => 34500]);
});

it('annonce le débit au voyageur dans sa langue', function () {
    $this->booking->update(['locale' => 'en']);
    (new DepositChargedGuest($this->booking, 12000, 'Broken window'))
        ->assertHasSubject("Charge on your security deposit ({$this->booking->reference})")
        ->assertSeeInHtml('€120.00')->assertSeeInHtml('Broken window');
});

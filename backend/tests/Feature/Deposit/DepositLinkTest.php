<?php

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\DepositLinkGuest;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Notification as StoredNotification;
use App\Models\User;
use App\Notifications\Host\DepositLinkNotification;
use App\Services\Payment\StripePaymentGateway;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

beforeEach(function () {
    Date::setTestNow('2026-12-14 10:00:00');
    Mail::fake();
    $this->admin = User::factory()->create();
    $this->booking = directBooking(Apartment::factory()->create(['name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon']]), '2026-12-10', '2026-12-13');
    $this->booking->update([
        'guest_email' => 'camille@example.com', 'locale' => 'fr', 'total_amount' => 34500,
        'deposit_amount' => 40000, 'deposit_accepted_at' => now(), 'stripe_customer_id' => 'cus_1',
    ]);
});

function sendDepositLink(Booking $booking, int $amount = 12000, ?string $key = null, string $action = 'deposit-links')
{
    return test()->actingAs(test()->admin)->postJson("/api/admin/bookings/{$booking->reference}/$action", [
        'amount' => $amount, 'reason' => 'Vitre cassée', 'key' => $key ?? (string) Str::uuid(),
    ]);
}

/** Événement Stripe signé du lien de paiement. */
function depositLinkWebhook(Booking $booking, string $type, array $object, string $id = 'evt_lien')
{
    $key = $booking->payments()->where('type', 'deposit')->latest('id')->value('idempotency_key');
    $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => [
        ...$object, 'metadata' => ['deposit_reference' => $booking->reference, 'deposit_key' => $key],
    ]]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "$timestamp.$payload", TestCase::STRIPE_WEBHOOK_SECRET);

    return test()->call('POST', '/api/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
    ], $payload);
}

it('envoie au voyageur un lien du montant demandé, débit en attente', function () {
    sendDepositLink($this->booking)->assertNoContent();

    $request = $this->payments->checkouts[0];
    $params = StripePaymentGateway::params($request);
    expect($params['metadata'])->toHaveKeys(['deposit_reference', 'deposit_key'])->not->toHaveKey('booking_reference')
        ->and($params['line_items'][0]['price_data']['unit_amount'])->toBe(12000)
        ->and($params['submit_type'])->toBe('pay')
        ->and($params['payment_intent_data'])->not->toHaveKeys(['capture_method', 'setup_future_usage'])
        ->and($this->booking->payments()->sole())
        ->type->toBe(PaymentType::Deposit)->status->toBe(PaymentStatus::Pending)->amount->toBe(12000)->reason->toBe('Vitre cassée')
        ->and(AuditLog::query()->where('action', 'deposit.link_sent')->sole()->after)->toBe(['requested' => 12000]);
    Mail::assertQueued(DepositLinkGuest::class, fn (DepositLinkGuest $mail) => $mail->hasTo('camille@example.com') && $mail->amount === 12000 && $mail->url !== '');
});

it('ne permet qu’un débit à la fois : ni carte ni second lien tant qu’un lien est actif', function () {
    $key = (string) Str::uuid();
    sendDepositLink($this->booking, key: $key)->assertNoContent();
    // Double envoi de la même fenêtre : rien de plus.
    sendDepositLink($this->booking, key: $key)->assertNoContent();
    sendDepositLink($this->booking, 8000, $key)->assertStatus(409);
    sendDepositLink($this->booking)->assertStatus(409)->assertJsonPath('code', 'deposit_not_chargeable');
    sendDepositLink($this->booking, action: 'deposit-charges')->assertStatus(409);

    expect($this->payments->checkouts)->toHaveCount(1)->and($this->payments->depositCharges)->toBe([]);
    Mail::assertQueuedCount(1);
    $this->getJson("/api/admin/bookings/{$this->booking->reference}")
        ->assertJsonPath('data.deposit.chargeable', false)->assertJsonPath('data.deposit.charged', 0);
});

it('marque le lien payé une seule fois et prévient l’hôte, sans toucher à la réservation', function () {
    sendDepositLink($this->booking)->assertNoContent();
    $paid = ['id' => 'pi_lien', 'object' => 'payment_intent', 'amount' => 12000];
    depositLinkWebhook($this->booking, 'payment_intent.succeeded', $paid)->assertOk();
    depositLinkWebhook($this->booking, 'payment_intent.succeeded', $paid, 'evt_double')->assertOk();

    expect($this->booking->payments()->sole())->status->toBe(PaymentStatus::Succeeded)->stripe_payment_intent_id->toBe('pi_lien')
        ->and(StoredNotification::query()->where('type', 'deposit_link')->sole()->data['title'])->toContain('Caution payée');
    $this->getJson("/api/admin/bookings/{$this->booking->reference}")
        ->assertJsonPath('data.deposit.charged', 12000)->assertJsonPath('data.deposit.chargeable', true)
        ->assertJsonPath('data.payments.0.deposit_refundable', 12000);
});

it('rend la main à l’hôte quand le lien expire', function () {
    sendDepositLink($this->booking)->assertNoContent();
    depositLinkWebhook($this->booking, 'checkout.session.expired', ['id' => 'cs_1', 'object' => 'checkout.session', 'amount_total' => 12000])->assertOk();

    expect($this->booking->payments()->sole()->status)->toBe(PaymentStatus::Canceled)
        ->and(StoredNotification::query()->where('type', 'deposit_link')->sole()->data['title'])->toContain('expiré');
    sendDepositLink($this->booking)->assertNoContent();
});

it('ne bloque plus après un jour, même sans l’annonce d’expiration de Stripe', function () {
    sendDepositLink($this->booking)->assertNoContent();
    Date::setTestNow(now()->addHours(25));
    $this->payments->unavailable = true;
    sendDepositLink($this->booking, action: 'deposit-charges')->assertStatus(502);

    $this->payments->unavailable = false;
    sendDepositLink($this->booking, action: 'deposit-charges')->assertNoContent();
    expect($this->booking->payments()->oldest('id')->first()->status)->toBe(PaymentStatus::Canceled)
        ->and(StoredNotification::query()->where('type', 'deposit_link')->sole()->data['title'])->not->toContain('Caution payée');
});

it('retrouve un lien payé dont le webhook s’est perdu, sans débiter la carte en plus', function (bool $daily) {
    sendDepositLink($this->booking)->assertNoContent();
    $this->payments->paidCheckouts = ['cs_test_1' => 'pi_lien'];
    Date::setTestNow(now()->addHours(25));

    $daily
        ? $this->artisan('deposits:remove-cards')->assertSuccessful()
        : sendDepositLink($this->booking, action: 'deposit-charges')->assertStatus(409)->assertJsonPath('code', 'deposit_already_charged');

    expect($this->payments->depositCharges)->toBe([])
        ->and($this->booking->payments()->sole())->status->toBe(PaymentStatus::Succeeded)->stripe_payment_intent_id->toBe('pi_lien')
        ->and(StoredNotification::query()->where('type', 'deposit_link')->sole()->data['title'])->toContain('Caution payée');
})->with([true, false]);

it('prévient aussi l’hôte par e-mail', function () {
    expect((new DepositLinkNotification($this->booking, 12000, false))->via($this->admin))->toContain('mail');
});

it('n’enregistre ni n’envoie rien si Stripe ne répond pas, ou hors du délai', function () {
    $this->payments->unavailable = true;
    sendDepositLink($this->booking)->assertStatus(502);
    $this->payments->unavailable = false;
    Date::setTestNow('2026-12-21 10:00:00');
    sendDepositLink($this->booking)->assertStatus(409);

    expect($this->booking->payments()->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

it('rédige le lien dans la langue du voyageur', function () {
    $this->booking->update(['locale' => 'en']);
    (new DepositLinkGuest($this->booking, 12000, 'Broken window', 'https://checkout.stripe.test/c/1', now()->addHours(23)))
        ->assertSeeInHtml('Pay €120.00')->assertSeeInHtml('Broken window')->assertSeeInHtml('https://checkout.stripe.test/c/1', false)
        ->assertSeeInHtml('09:00');
});

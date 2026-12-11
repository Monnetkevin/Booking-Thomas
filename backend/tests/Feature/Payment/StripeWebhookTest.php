<?php

use App\Enums\ApartmentStatus;
use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Events\BookingConfirmed;
use App\Jobs\ProcessPaymentEvent;
use App\Mail\BookingDeclinedGuest;
use App\Mail\BookingRequestReceivedGuest;
use App\Models\Apartment;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Notification as StoredNotification;
use App\Models\Payment;
use App\Models\RatePeriod;
use App\Models\StripeEvent;
use App\Models\User;
use App\Notifications\Host\UnexpectedCaptureNotification;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Repositories\Contracts\StripeEventRepositoryInterface;
use App\Services\Booking\BookingService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    Mail::fake();
    RateLimiter::clear('bookings');
    app(SettingRepositoryInterface::class)->put('tourist_tax', ['mode' => 'per_adult_night', 'amount' => 100]);
    $this->host = User::factory()->create();
    $this->apartment = Apartment::factory()->create([
        'slug' => 'le-cocon', 'name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon'],
        'capacity' => 4, 'min_stay' => 2, 'max_stay' => 14, 'cleaning_fee' => 4000, 'turnover_days' => 0,
    ]);
    RatePeriod::factory()->for($this->apartment)->create([
        'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30', 'nightly_price' => 8000, 'weekend_supplement' => null,
    ]);
    $this->postJson('/api/bookings', [
        'apartment' => 'le-cocon', 'arrival' => '2026-11-17', 'departure' => '2026-11-20', 'adults' => 2,
        'name' => 'Camille Martin', 'email' => 'camille@example.com', 'phone' => '+33 6 12 34 56 78', 'country' => 'fr', 'accept_terms' => true,
    ])->assertCreated();
    $this->booking = Booking::firstOrFail();
});

/** Envoie un événement Stripe signé comme le ferait Stripe (horodatage réel : tolérance de 5 min). */
function stripeWebhook(string $type, array $object, string $id = 'evt_1', ?string $secret = null)
{
    $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "$timestamp.$payload", $secret ?? TestCase::STRIPE_WEBHOOK_SECRET);

    return test()->call('POST', '/api/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
    ], $payload);
}

/** Session Checkout terminée : carte autorisée pour le total de la page. */
function completedCheckout(string $reference, string $paymentIntentId = 'pi_1', string $sessionId = 'cs_test_1'): array
{
    return [
        'id' => $sessionId, 'object' => 'checkout.session', 'payment_intent' => $paymentIntentId, 'amount_total' => 28600,
        'metadata' => ['booking_reference' => $reference],
    ];
}

it('refuse un webhook dont la signature est fausse', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference), secret: 'whsec_pirate')
        ->assertStatus(400)
        ->assertJsonPath('code', 'invalid_webhook');

    $this->call('POST', '/api/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(400);

    expect(StripeEvent::count())->toBe(0)
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Pending);
});

it('met la réservation payée en attente de validation, jamais confirmée directement', function () {
    Event::fake([BookingConfirmed::class]);

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    $booking = $this->booking->fresh();
    $payment = Payment::firstOrFail();
    expect($booking->status)->toBe(BookingStatus::AwaitingApproval)
        ->and($booking->expires_at->toIso8601String())->toBe(now()->addHours(24)->toIso8601String())
        ->and(AvailabilityBlock::firstOrFail()->is_active)->toBeTrue()
        ->and($payment->status)->toBe(PaymentStatus::Authorized)
        ->and($payment->amount)->toBe(28600)
        ->and($payment->stripe_payment_intent_id)->toBe('pi_1')
        ->and(StripeEvent::firstOrFail()->processed_at)->not->toBeNull();
    Event::assertNotDispatched(BookingConfirmed::class);
});

it('prévient le voyageur (demande reçue) et l’hôte (réservation à valider, urgente)', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    Mail::assertQueued(BookingRequestReceivedGuest::class, fn ($mail) => $mail->hasTo('camille@example.com') && $mail->attachments() === []);
    $notification = StoredNotification::query()->where('type', 'booking_awaiting_approval')->sole();
    expect($notification->notifiable_id)->toBe($this->host->id)
        ->and($notification->data['title'])->toBe('Réservation à valider : Le Cocon')
        ->and($notification->data['body'])->toContain('Camille Martin')->toContain('avant le 11/11 à 14:00');
});

it('refuse sans frais un paiement reçu après l’heure d’arrivée : l’hôte ne peut plus valider', function () {
    app(SettingRepositoryInterface::class)->put('booking.min_notice_days', 0);
    $this->apartment->update(['check_in_time' => '16:00']);
    $this->travelTo('2026-11-17 17:10');

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and(AvailabilityBlock::where('is_active', true)->count())->toBe(0)
        ->and($this->payments->canceled)->toBe(['pi_1'])
        ->and(StoredNotification::query()->sole()->type)->toBe(NotificationType::BookingDeclined);
    Mail::assertNotQueued(BookingRequestReceivedGuest::class);
    Mail::assertQueued(BookingDeclinedGuest::class);
});

it('n’envoie pas de rappel juste après « à valider » quand l’échéance est à moins de 12 h', function () {
    app(SettingRepositoryInterface::class)->put('booking.min_notice_days', 0);
    $this->apartment->update(['check_in_time' => '16:00']);
    $this->travelTo('2026-11-17 09:00');

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();
    $this->travel(1)->minutes();
    $this->artisan('bookings:expire')->assertSuccessful();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval)
        ->and($this->booking->fresh()->expires_at->toDateTimeString())->toBe('2026-11-17 16:00:00')
        ->and(StoredNotification::query()->where('type', 'approval_reminder')->exists())->toBeFalse();
});

it('ramène l’échéance de validation à l’heure d’arrivée quand elle tombe avant 24 h', function () {
    $this->apartment->update(['check_in_time' => '16:00']);
    $this->travelTo('2026-11-16 22:00');

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    expect($this->booking->fresh()->expires_at->toDateTimeString())->toBe('2026-11-17 16:00:00')
        ->and(StoredNotification::query()->where('type', 'booking_awaiting_approval')->sole()->data['body'])->toContain('avant le 17/11 à 16:00');
});

it('traite une seule fois un événement reçu deux fois', function () {
    $checkout = completedCheckout($this->booking->reference);

    stripeWebhook('checkout.session.completed', $checkout)->assertOk();
    stripeWebhook('checkout.session.completed', $checkout)->assertOk();

    Mail::assertQueuedCount(1);
    expect(Payment::count())->toBe(1)
        ->and(test()->stripeHttp->requests)->toBe([]);
});

it('reprend au renvoi de Stripe un événement enregistré mais jamais mis en file', function () {
    $checkout = completedCheckout($this->booking->reference);
    // Reçu, mais file d'attente indisponible : Stripe n'a pas eu de réponse et renvoie l'événement.
    app(StripeEventRepositoryInterface::class)->record('evt_1', 'checkout.session.completed', ['data' => ['object' => $checkout]]);

    stripeWebhook('checkout.session.completed', $checkout)->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval);
});

it('bloque les dates au premier paiement et refuse sans débit le second sur les mêmes nuits', function () {
    $this->postJson('/api/bookings', [
        'apartment' => 'le-cocon', 'arrival' => '2026-11-18', 'departure' => '2026-11-21', 'adults' => 2,
        'name' => 'Alex Durand', 'email' => 'alex@example.com', 'phone' => '+33 6 00 00 00 00', 'country' => 'fr', 'accept_terms' => true,
    ])->assertCreated();
    $second = Booking::where('guest_email', 'alex@example.com')->sole();

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();
    stripeWebhook('checkout.session.completed', completedCheckout($second->reference, 'pi_2', 'cs_test_2'), 'evt_2')->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval)
        // Payé à temps mais nuits prises : « refusée », comme le dit l'e-mail, pas « expirée ».
        ->and($second->fresh()->status)->toBe(BookingStatus::Declined)
        ->and(AvailabilityBlock::where('is_active', true)->sole()->booking_id)->toBe($this->booking->id)
        ->and($this->payments->canceled)->toBe(['pi_2'])
        ->and(StoredNotification::query()->where('type', 'booking_declined')->count())->toBe(1);
    Mail::assertQueued(BookingDeclinedGuest::class, fn (BookingDeclinedGuest $mail) => $mail->hasTo('alex@example.com'));
});

it('reprend les nuits encore libres d’un paiement arrivé après l’expiration', function () {
    app(BookingService::class)->expire($this->booking);

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval)
        ->and(AvailabilityBlock::where('is_active', true)->count())->toBe(1)
        ->and($this->payments->canceled)->toBe([]);
    // Une seule alerte à l'hôte : « réservation à valider ».
    Mail::assertQueued(BookingRequestReceivedGuest::class);
    expect(StoredNotification::query()->sole()->type)->toBe(NotificationType::BookingAwaitingApproval);
});

it('ne reprend pas un paiement arrivé après l’expiration pour une arrivée déjà passée', function () {
    app(BookingService::class)->expire($this->booking);
    $this->travelTo('2026-11-19 10:00');

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and($this->payments->canceled)->toBe(['pi_1']);
    Mail::assertQueued(BookingDeclinedGuest::class);
});

it('annule l’autorisation d’un paiement arrivé après l’expiration quand les nuits sont prises', function () {
    app(BookingService::class)->expire($this->booking);
    AvailabilityBlock::factory()->for($this->apartment)->create(['starts_on' => '2026-11-18', 'ends_on' => '2026-11-21']);

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and($this->payments->canceled)->toBe(['pi_1'])
        // Annulation demandée par le job ; Stripe la confirme par payment_intent.canceled.
        ->and(Payment::firstOrFail()->status)->toBe(PaymentStatus::Authorized)
        ->and(StoredNotification::query()->where('type', 'booking_declined')->sole()->data['body'])->toContain('rien n’est débité');
    Mail::assertNotQueued(BookingRequestReceivedGuest::class);
    Mail::assertQueued(BookingDeclinedGuest::class, fn (BookingDeclinedGuest $mail) => $mail->hasTo($this->booking->guest_email));
});

it('refuse sans débit un paiement pour un logement dépublié ou supprimé pendant le paiement', function () {
    $this->apartment->update(['status' => ApartmentStatus::Draft]);

    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and(AvailabilityBlock::count())->toBe(0)
        ->and($this->payments->canceled)->toBe(['pi_1']);
    Mail::assertNotQueued(BookingRequestReceivedGuest::class);
});

it('confirme la réservation quand le montant est débité', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    stripeWebhook('payment_intent.succeeded', [
        'id' => 'pi_1', 'object' => 'payment_intent', 'metadata' => ['booking_reference' => $this->booking->reference],
    ], 'evt_2')->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and(Payment::firstOrFail()->status)->toBe(PaymentStatus::Succeeded);
});

it('enregistre l’annulation d’une autorisation', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();

    stripeWebhook('payment_intent.canceled', [
        'id' => 'pi_1', 'object' => 'payment_intent', 'metadata' => ['booking_reference' => $this->booking->reference],
    ], 'evt_2')->assertOk();

    // Encore à valider : refusée, nuits libérées.
    expect(Payment::firstOrFail()->status)->toBe(PaymentStatus::Canceled)
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and(AvailabilityBlock::where('is_active', true)->count())->toBe(0);
    Mail::assertQueued(BookingDeclinedGuest::class);
});

it('alerte l’hôte d’un débit sur une réservation refusée', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();
    app(BookingService::class)->decline($this->booking->fresh(), DeclineReason::Host);

    stripeWebhook('payment_intent.succeeded', [
        'id' => 'pi_1', 'object' => 'payment_intent', 'metadata' => ['booking_reference' => $this->booking->reference],
    ], 'evt_2')->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and(StoredNotification::query()->where('type', 'unexpected_capture')->sole()->level->value)->toBe('urgent');
});

it('n’envoie qu’une alerte pour un débit traité deux fois (livraison en double)', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();
    app(BookingService::class)->decline($this->booking->fresh(), DeclineReason::Host);
    Notification::fake();

    $succeeded = ['id' => 'pi_1', 'object' => 'payment_intent', 'metadata' => ['booking_reference' => $this->booking->reference]];
    stripeWebhook('payment_intent.succeeded', $succeeded, 'evt_2')->assertOk();
    stripeWebhook('payment_intent.succeeded', $succeeded, 'evt_3')->assertOk();

    Notification::assertSentTimes(UnexpectedCaptureNotification::class, 1);
});

it('n’alerte pas l’hôte quand le débit confirme la réservation', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();
    stripeWebhook('payment_intent.succeeded', [
        'id' => 'pi_1', 'object' => 'payment_intent', 'metadata' => ['booking_reference' => $this->booking->reference],
    ], 'evt_2')->assertOk();

    expect(StoredNotification::query()->where('type', 'unexpected_capture')->exists())->toBeFalse();
});

it('n’alerte pas l’hôte d’un débit en retard sur une réservation annulée après confirmation', function () {
    stripeWebhook('checkout.session.completed', completedCheckout($this->booking->reference))->assertOk();
    app(BookingService::class)->confirm($this->booking->fresh());
    $this->booking->update(['status' => BookingStatus::Cancelled]);

    stripeWebhook('payment_intent.succeeded', [
        'id' => 'pi_1', 'object' => 'payment_intent', 'metadata' => ['booking_reference' => $this->booking->reference],
    ], 'evt_2')->assertOk();

    expect(StoredNotification::query()->where('type', 'unexpected_capture')->exists())->toBeFalse();
});

it('ignore les événements qui ne concernent pas une réservation', function () {
    stripeWebhook('customer.created', ['id' => 'cus_1', 'object' => 'customer'])->assertOk();
    stripeWebhook('checkout.session.completed', ['id' => 'cs_autre', 'metadata' => []], 'evt_2')->assertOk();

    expect(StripeEvent::whereNull('processed_at')->count())->toBe(0)
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Pending);
});

it('reprend le traitement pendant 24 h : Stripe ne renverra pas un événement déjà accepté', function () {
    $job = new ProcessPaymentEvent('evt_1');

    expect($job->retryUntil()->getTimestamp())->toBe(now()->addDay()->getTimestamp())
        ->and($job->backoff)->toBe([10, 60, 300, 900]);
});

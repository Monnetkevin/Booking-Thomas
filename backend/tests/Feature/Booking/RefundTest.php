<?php

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\RefundIssuedGuest;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Notification as StoredNotification;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\CardRefund;
use App\Services\Payment\PaymentGateway;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

beforeEach(function () {
    Date::setTestNow('2026-11-20 10:00:00');
    Mail::fake();
    $this->admin = User::factory()->create();
    $this->apartment = Apartment::factory()->create(['name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon']]);
    $this->booking = refundTestBooking($this->apartment, '2026-12-10', '2026-12-13');
});

/** Réservation confirmée de 345 €, débitée par carte (ou réglée hors ligne), barème modéré. */
function refundTestBooking(Apartment $apartment, string $arrival, string $departure, ?string $paymentIntentId = 'pi_carte'): Booking
{
    $booking = directBooking($apartment, $arrival, $departure);
    $booking->update([
        'guest_email' => 'camille@example.com', 'locale' => 'fr',
        'accommodation_amount' => 30000, 'cleaning_fee' => 4500, 'tourist_tax' => 0, 'total_amount' => 34500,
        'cancellation_policy' => ['policy' => 'moderate', 'tiers' => [['days_before' => 5, 'refund_percent' => 100], ['days_before' => 0, 'refund_percent' => 50]]],
    ]);
    Payment::query()->create(['booking_id' => $booking->id, 'type' => PaymentType::Payment, 'amount' => 34500, 'status' => PaymentStatus::Succeeded, 'stripe_payment_intent_id' => $paymentIntentId]);

    return $booking->fresh();
}

function refundPath(Booking $booking): string
{
    return "/api/admin/bookings/{$booking->reference}/refunds";
}

/** Événement Stripe signé, comme le ferait Stripe. */
function refundWebhook(string $type, array $object, string $id)
{
    $payload = json_encode(['id' => $id, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', "$timestamp.$payload", TestCase::STRIPE_WEBHOOK_SECRET);

    return test()->call('POST', '/api/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$signature",
    ], $payload);
}

it('rembourse un geste sur la carte sans toucher à la réservation, voyageur prévenu, journal', function () {
    $this->actingAs($this->admin)
        ->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'message' => 'Désolés pour le chauffage.', 'notify_guest' => true])
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.refundable', ['paid' => 29500, 'card' => 29500]);

    expect($this->payments->refunds)->toBe([['pi_carte', 5000]])
        ->and($this->booking->payments()->where('type', 'refund')->sole())
        ->amount->toBe(5000)->stripe_payment_intent_id->toBe('pi_carte')
        ->and(AuditLog::query()->where('action', 'booking.refunded')->sole()->after)
        ->toMatchArray(['refunded' => 5000, 'by_card' => true])->not->toHaveKey('message');
    Mail::assertQueued(RefundIssuedGuest::class, fn (RefundIssuedGuest $mail) => $mail->amount === 5000 && $mail->byCard);
});

it('rembourse chaque geste sur la carte pour son propre montant', function () {
    $this->actingAs($this->admin);
    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'notify_guest' => false])->assertOk();
    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 2000, 'notify_guest' => false])->assertOk();

    expect($this->payments->refunds)->toBe([['pi_carte', 5000], ['pi_carte', 2000]]);
    Mail::assertNothingQueued();
});

it('ne perd pas un geste déjà rendu à l’annulation : Stripe rend le barème en plus', function () {
    $this->actingAs($this->admin);
    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'notify_guest' => false])->assertOk();
    // 20 jours avant l'arrivée : 100 %, plafonné à l'encaissé restant (29 500).
    $this->postJson("/api/admin/bookings/{$this->booking->reference}/cancel", ['notify_guest' => false])->assertOk();

    expect($this->payments->refunds)->toBe([['pi_carte', 5000], ['pi_carte', 29500]]);
});

it('refuse de rembourser plus que l’encaissé net', function () {
    $this->actingAs($this->admin);
    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 30000, 'notify_guest' => false])->assertOk();

    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 4501, 'notify_guest' => false])
        ->assertStatus(422)->assertJsonPath('code', 'refund_exceeds_paid');

    expect($this->booking->payments()->where('type', 'refund')->count())->toBe(1);
});

it('plafonne au débit de la carte une réservation payée en partie hors ligne', function () {
    // 345 € par carte, puis 50 € réglés hors ligne : Stripe ne peut rendre que les 345 €.
    $this->booking->payments()->create(['type' => PaymentType::Payment, 'amount' => 5000, 'status' => PaymentStatus::Succeeded]);
    $this->actingAs($this->admin);

    $this->getJson("/api/admin/bookings/{$this->booking->reference}")->assertJsonPath('data.refundable', ['paid' => 39500, 'card' => 34500]);
    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 34501, 'notify_guest' => false])
        ->assertStatus(422)->assertJsonPath('code', 'refund_exceeds_paid');
    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 34500, 'notify_guest' => false])->assertOk();

    expect($this->payments->refunds)->toBe([['pi_carte', 34500]]);
});

it('annule une réservation payée en partie hors ligne : la carte rend son débit, le reste est noté hors ligne', function () {
    $this->booking->payments()->create(['type' => PaymentType::Payment, 'amount' => 5000, 'status' => PaymentStatus::Succeeded]);
    $this->booking->update(['accommodation_amount' => 35000, 'total_amount' => 39500]);
    $this->actingAs($this->admin);

    $this->postJson("/api/admin/bookings/{$this->booking->reference}/cancel", ['notify_guest' => false])->assertOk();

    expect($this->payments->refunds)->toBe([['pi_carte', 34500]])
        ->and($this->booking->payments()->where('type', 'refund')->orderBy('id')->get(['amount', 'stripe_payment_intent_id'])->toArray())
        ->toBe([['amount' => 5000, 'stripe_payment_intent_id' => null], ['amount' => 34500, 'stripe_payment_intent_id' => 'pi_carte']]);
});

it('note hors ligne le remboursement d’une réservation réglée hors ligne', function () {
    $offline = refundTestBooking($this->apartment, '2026-12-20', '2026-12-22', null);

    $this->actingAs($this->admin)->postJson(refundPath($offline), ['key' => (string) Str::uuid(), 'amount' => 1000, 'notify_guest' => true])
        ->assertOk()->assertJsonPath('data.refundable.card', null);

    expect($this->payments->refunds)->toBe([])
        ->and($offline->payments()->where('type', 'refund')->sole()->stripe_payment_intent_id)->toBeNull();
    Mail::assertQueued(RefundIssuedGuest::class, fn (RefundIssuedGuest $mail) => ! $mail->byCard);
});

it('n’enregistre rien quand Stripe refuse le remboursement', function () {
    $this->payments->unavailable = true;

    $this->actingAs($this->admin)->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'notify_guest' => true])
        ->assertStatus(502)->assertJsonPath('code', 'refund_failed');

    expect($this->booking->payments()->where('type', 'refund')->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'booking.refunded')->exists())->toBeFalse();
    Mail::assertNothingQueued();
});

it('enregistre le montant réellement rendu par un remboursement déjà fait avec la même clé', function () {
    // Remboursement de 80 € fait au premier envoi, réponse perdue ; renvoyé ensuite pour 50 €.
    $this->mock(PaymentGateway::class)->shouldReceive('refund')->andReturn(new CardRefund('re_perdu', 8000));

    $this->actingAs($this->admin)->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'notify_guest' => true])
        ->assertOk();

    $refund = $this->booking->payments()->where('type', 'refund')->sole();
    expect($refund->amount)->toBe(8000)
        ->and($refund->stripe_refund_id)->toBe('re_perdu');
});

it('réserve les remboursements à l’administrateur', function () {
    $this->actingAs(User::factory()->housekeeping()->create());

    $this->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 1000, 'notify_guest' => false])->assertForbidden();
});

it('marque échoué un remboursement refusé par la banque et prévient l’hôte, une seule fois', function () {
    $this->actingAs($this->admin)->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'notify_guest' => false])->assertOk();

    // Carte fermée : Stripe annonce l'échec, puis renvoie le même événement.
    refundWebhook('refund.failed', ['id' => 're_test_1', 'object' => 'refund', 'payment_intent' => 'pi_carte', 'amount' => 5000], 'evt_f1')->assertOk();
    refundWebhook('refund.failed', ['id' => 're_test_1', 'object' => 'refund', 'payment_intent' => 'pi_carte', 'amount' => 5000], 'evt_f1')->assertOk();
    // Un remboursement inconnu (autre identifiant) ne touche à rien.
    refundWebhook('refund.failed', ['id' => 're_inconnu', 'object' => 'refund', 'payment_intent' => 'pi_carte', 'amount' => 5000], 'evt_f2')->assertOk();

    expect($this->booking->payments()->where('type', 'refund')->sole()->status)->toBe(PaymentStatus::Failed);
    $this->getJson("/api/admin/bookings/{$this->booking->reference}")->assertJsonPath('data.refundable.paid', 34500);
    expect(StoredNotification::query()->where('type', 'refund_failed')->sole()->data['body'])->toContain('50,00');
    $this->getJson("/api/admin/bookings/{$this->booking->reference}")->assertJsonFragment(['event' => 'refund_failed', 'amount' => 5000]);
});

it('note hors ligne un remboursement d’une réservation payée par carte, au choix de l’hôte', function () {
    // Carte fermée : l'hôte rend l'argent par virement et l'enregistre, sans Stripe.
    $this->actingAs($this->admin)->postJson(refundPath($this->booking), ['key' => (string) Str::uuid(), 'amount' => 5000, 'notify_guest' => false, 'offline' => true])
        ->assertOk()->assertJsonPath('data.refundable', ['paid' => 29500, 'card' => 29500]);

    expect($this->payments->refunds)->toBe([])
        ->and($this->booking->payments()->where('type', 'refund')->sole()->stripe_payment_intent_id)->toBeNull();
});

it('rend un double envoi ou un nouvel essai sans effet de plus : même clé, même remboursement', function (bool $offline) {
    $this->actingAs($this->admin);
    $key = (string) Str::uuid();
    // Réponse perdue après le remboursement : l'hôte renvoie la même fenêtre, même pour tout ce qui reste.
    $this->postJson(refundPath($this->booking), ['key' => $key, 'amount' => 34500, 'notify_guest' => true, 'offline' => $offline])->assertOk();
    $this->postJson(refundPath($this->booking), ['key' => $key, 'amount' => 34500, 'notify_guest' => true, 'offline' => $offline])
        ->assertOk()->assertJsonPath('data.refundable', null);

    expect($this->booking->payments()->where('type', 'refund')->count())->toBe(1)
        ->and($this->payments->refunds)->toBe($offline ? [] : [['pi_carte', 34500]])
        ->and(AuditLog::count())->toBe(1);
    Mail::assertQueuedCount(1);
})->with(['sur la carte' => false, 'hors ligne' => true]);

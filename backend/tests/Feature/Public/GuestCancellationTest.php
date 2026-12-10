<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Mail\BookingCancelledGuest;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Notification as StoredNotification;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Host\BookingCancelledByGuestNotification;
use App\Services\Booking\BookingLinks;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Date::setTestNow('2026-11-20 10:00:00');
    Mail::fake();
    $this->host = User::factory()->create();
    $this->apartment = Apartment::factory()->create(['name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon']]);
    // 3 jours avant l'arrivée : 50 % de l'hébergement (15 000), ménage rendu (4 500).
    $this->booking = cardPaidBooking($this->apartment, '2026-11-23', '2026-11-26');
});

/** Réservation confirmée, débitée par carte, au barème modéré (100 % jusqu'à 5 jours avant, puis 50 %). */
function cardPaidBooking(Apartment $apartment, string $arrival, string $departure, string $paymentIntentId = 'pi_carte'): Booking
{
    $booking = directBooking($apartment, $arrival, $departure);
    $booking->update([
        'guest_email' => 'camille@example.com', 'locale' => 'en',
        'accommodation_amount' => 30000, 'cleaning_fee' => 4500, 'tourist_tax' => 0, 'total_amount' => 34500,
        'cancellation_policy' => ['policy' => 'moderate', 'tiers' => [['days_before' => 5, 'refund_percent' => 100], ['days_before' => 0, 'refund_percent' => 50]]],
    ]);
    Payment::query()->create(['booking_id' => $booking->id, 'type' => 'payment', 'amount' => 34500, 'status' => PaymentStatus::Succeeded, 'stripe_payment_intent_id' => $paymentIntentId]);

    return $booking->fresh();
}

function guestCancelPath(Booking $booking): string
{
    return "/api/bookings/{$booking->reference}/cancel?signature=".app(BookingLinks::class)->signature('bookings.cancel', $booking);
}

function guestTrackingPath(Booking $booking): string
{
    return "/api/bookings/{$booking->reference}?signature=".app(BookingLinks::class)->signature('bookings.show', $booking);
}

it('montre au voyageur le remboursement prévu et de quoi annuler, tant que le séjour n’a pas commencé', function () {
    $this->getJson(guestTrackingPath($this->booking))->assertOk()
        ->assertJsonPath('data.refund', ['days_before_arrival' => 3, 'percent' => 50, 'paid' => 34500, 'amount' => 19500])
        ->assertJsonPath('data.cancel_signature', app(BookingLinks::class)->signature('bookings.cancel', $this->booking))
        ->assertJsonPath('data.refunded', null);

    // Séjour commencé (arrivée aujourd'hui) : plus d'annulation en ligne.
    $started = cardPaidBooking($this->apartment, '2026-11-20', '2026-11-22', 'pi_autre');
    $this->getJson(guestTrackingPath($started))
        ->assertJsonPath('data.refund', null)
        ->assertJsonPath('data.cancel_signature', null);
    $this->postJson(guestCancelPath($started), ['refund' => 0])
        ->assertUnprocessable()->assertJsonPath('code', 'booking_not_cancellable');
});

it('annule à la demande du voyageur : carte remboursée, hôte et voyageur prévenus, journal', function () {
    $this->postJson(guestCancelPath($this->booking), ['refund' => 19500])->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.refunded', 19500)
        ->assertJsonPath('data.refund', null);

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($this->booking->availabilityBlock->fresh()->is_active)->toBeFalse()
        ->and($this->payments->refunds)->toBe([['pi_carte', 19500]])
        ->and(AuditLog::sole()->after)->toMatchArray(['status' => 'cancelled', 'refunded' => 19500, 'by_card' => true, 'by' => 'guest'])
        ->and(StoredNotification::query()->where('type', 'booking_cancelled')->sole()->data['body'])->toContain('195,00');
    Mail::assertQueued(BookingCancelledGuest::class, fn ($mail) => $mail->hasTo('camille@example.com'));
    // Alerte urgente : l'hôte la reçoit aussi par e-mail.
    expect((new BookingCancelledByGuestNotification($this->booking, 19500))->via($this->host))->toContain('mail');

    // Une seconde demande ne rembourse rien de plus.
    $this->postJson(guestCancelPath($this->booking), ['refund' => 19500])->assertUnprocessable();
    expect($this->payments->refunds)->toHaveCount(1);
});

it('n’annule pas si le remboursement a changé depuis l’affichage', function () {
    $this->postJson(guestCancelPath($this->booking), ['refund' => 34500], ['Accept-Language' => 'en'])
        ->assertConflict()
        ->assertJsonPath('code', 'refund_changed')
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'has changed'));

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($this->payments->refunds)->toBe([]);
});

it('garde la réservation confirmée quand Stripe refuse le remboursement', function () {
    $this->payments->unavailable = true;

    $this->postJson(guestCancelPath($this->booking), ['refund' => 19500], ['Accept-Language' => 'en'])
        ->assertStatus(502)
        ->assertJsonPath('code', 'refund_failed')
        ->assertJsonPath('message', fn (string $message) => str_contains($message, 'remains confirmed'));

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
    Mail::assertNothingQueued();
});

it('laisse à l’hôte l’annulation d’une réservation réglée hors ligne', function () {
    $this->booking->payments()->update(['stripe_payment_intent_id' => null]);

    $this->getJson(guestTrackingPath($this->booking))
        ->assertJsonPath('data.refund', null)
        ->assertJsonPath('data.cancel_signature', null);
    $this->postJson(guestCancelPath($this->booking), ['refund' => 19500])
        ->assertUnprocessable()->assertJsonPath('code', 'booking_not_cancellable');

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('refuse une annulation sans la signature de cette route', function () {
    $showSignature = app(BookingLinks::class)->signature('bookings.show', $this->booking);

    $this->postJson("/api/bookings/{$this->booking->reference}/cancel?signature={$showSignature}", ['refund' => 19500])->assertForbidden();
    $this->postJson("/api/bookings/{$this->booking->reference}/cancel", ['refund' => 19500])->assertForbidden();
    $this->postJson(guestCancelPath($this->booking), [])->assertJsonValidationErrors('refund');

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

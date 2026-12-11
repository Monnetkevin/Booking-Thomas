<?php

use App\Enums\BookingStatus;
use App\Enums\DeclineReason;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Mail\BookingConfirmedGuest;
use App\Mail\BookingDeclinedGuest;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\IcalFeed;
use App\Models\IcalSyncLog;
use App\Models\Notification as StoredNotification;
use App\Models\User;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Services\Booking\BookingService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    Mail::fake();
    app(SettingRepositoryInterface::class)->put('notifications.admin_emails', ['hote@example.com']);
    $this->admin = User::factory()->create();
    $this->apartment = Apartment::factory()->create();
    $this->booking = directBooking($this->apartment, '2026-12-18', '2026-12-21', BookingStatus::AwaitingApproval);
    $this->booking->update(['expires_at' => now()->addDay(), 'guest_email' => 'camille@example.com']);
    $this->booking->payments()->create(['type' => PaymentType::Payment, 'amount' => 30000, 'status' => PaymentStatus::Authorized, 'stripe_payment_intent_id' => 'pi_1']);
    $this->actingAs($this->admin);
});

function approveUrl(Booking $booking, string $action): string
{
    return "/api/admin/bookings/{$booking->reference}/$action";
}

/** Le calendrier Airbnb du logement contient désormais ce séjour. */
function airbnbStay(Apartment $apartment, string $arrival, string $departure): void
{
    IcalFeed::factory()->for($apartment)->create();
    $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:HM-1\r\nDTSTART;VALUE=DATE:".str_replace('-', '', $arrival)
        ."\r\nDTEND;VALUE=DATE:".str_replace('-', '', $departure)."\r\nSUMMARY:Reserved\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    Http::fake(['www.airbnb.fr/*' => Http::response($ics)]);
}

it('valide une réservation : carte débitée, réservation confirmée, journal', function () {
    $this->postJson(approveUrl($this->booking, 'approve'))
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');

    expect($this->payments->captured)->toBe(['pi_1'])
        ->and($this->booking->payments()->sole()->status)->toBe(PaymentStatus::Succeeded)
        ->and(AuditLog::query()->where('action', 'booking.approved')->exists())->toBeTrue();
    Mail::assertQueued(BookingConfirmedGuest::class);

    // Webhook du débit reçu après coup, puis renvoyé : la date « payé » de l'historique ne bouge pas.
    $paidAt = $this->booking->payments()->sole()->updated_at;
    $this->travel(1)->hours();
    app(BookingRepositoryInterface::class)->updatePaymentStatus('pi_1', PaymentStatus::Succeeded);
    expect($this->booking->payments()->sole()->updated_at->equalTo($paidAt))->toBeTrue();
});

it('garde la réservation à valider quand la carte n’est pas débitée', function () {
    $this->payments->captureFails = true;

    $this->postJson(approveUrl($this->booking, 'approve'))
        ->assertStatus(502)
        ->assertJsonPath('code', 'capture_failed');

    expect($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval);
    Mail::assertNotQueued(BookingConfirmedGuest::class);
});

it('ne valide pas une réservation dont le code promo a atteint sa limite', function () {
    $coupon = Coupon::factory()->create(['code' => 'UNE', 'max_uses' => 1]);
    $redeem = fn (Booking $booking) => CouponRedemption::query()->create([
        'coupon_id' => $coupon->id, 'booking_id' => $booking->id, 'email' => 'autre@example.com', 'code' => 'UNE', 'discount_amount' => 1000,
    ]);
    $redeem($this->booking);
    $redeem(directBooking($this->apartment, '2026-12-01', '2026-12-04'));

    $this->postJson(approveUrl($this->booking, 'approve'))
        ->assertStatus(409)
        ->assertJsonPath('code', 'coupon_limit_reached');

    expect($this->payments->captured)->toBe([])
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval);
});

it('valide une réservation dont le code promo reste sous sa limite', function () {
    $coupon = Coupon::factory()->create(['code' => 'DEUX', 'max_uses' => 2]);
    CouponRedemption::query()->create([
        'coupon_id' => $coupon->id, 'booking_id' => $this->booking->id, 'email' => 'camille@example.com', 'code' => 'DEUX', 'discount_amount' => 1000,
    ]);

    $this->postJson(approveUrl($this->booking, 'approve'))->assertOk();
});

it('relit les calendriers avant de valider : un séjour Airbnb sur ces nuits fait refuser la réservation', function () {
    airbnbStay($this->apartment, '2026-12-19', '2026-12-22');

    $this->postJson(approveUrl($this->booking, 'approve'))
        ->assertConflict()
        ->assertJsonPath('code', 'booking_not_awaiting_approval');

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and($this->payments->captured)->toBe([])
        ->and($this->payments->canceled)->toBe(['pi_1'])
        ->and(IcalSyncLog::query()->sole()->trigger->value)->toBe('manual')
        ->and(StoredNotification::query()->where('type', 'booking_declined')->sole()->data['body'])->toContain('plateforme');
    Mail::assertQueued(BookingDeclinedGuest::class, fn (BookingDeclinedGuest $mail) => $mail->hasTo('camille@example.com'));
    // Refus automatique, même déclenché par le clic de l'hôte : pas à son nom dans l'historique.
    $declined = collect($this->getJson(approveUrl($this->booking, ''))->json('data.history'))->firstWhere('event', 'declined');
    expect($declined['by'])->toBeNull();
});

it('refuse une réservation : autorisation annulée, nuits libérées, voyageur prévenu', function () {
    $this->postJson(approveUrl($this->booking, 'decline'))
        ->assertOk()
        ->assertJsonPath('data.status', 'declined');

    expect($this->payments->canceled)->toBe(['pi_1'])
        ->and(AvailabilityBlock::query()->where('is_active', true)->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'booking.declined')->exists())->toBeTrue()
        // Refus fait par l'hôte lui-même : pas de notification.
        ->and(StoredNotification::query()->where('type', 'booking_declined')->exists())->toBeFalse()
        ->and(collect($this->getJson(approveUrl($this->booking, ''))->json('data.history'))->firstWhere('event', 'declined')['by'])->toBe($this->admin->name);
    Mail::assertQueued(BookingDeclinedGuest::class);
});

it('ne valide ni ne refuse une réservation qui n’attend plus l’hôte', function () {
    $this->postJson(approveUrl($this->booking, 'decline'))->assertOk();

    $this->postJson(approveUrl($this->booking, 'decline'))->assertConflict();
    $this->postJson(approveUrl($this->booking, 'approve'))->assertConflict();
    expect($this->payments->captured)->toBe([]);
});

it('réserve la décision à l’administrateur', function () {
    $this->actingAs(User::factory()->housekeeping()->create());

    $this->postJson(approveUrl($this->booking, 'approve'))->assertForbidden();
    $this->postJson(approveUrl($this->booking, 'decline'))->assertForbidden();
});

it('rappelle l’hôte une seule fois à mi-délai, puis refuse la réservation à l’échéance', function () {
    $this->artisan('bookings:expire')->assertSuccessful();
    expect(StoredNotification::query()->where('type', 'approval_reminder')->exists())->toBeFalse();

    $this->travel(13)->hours();
    $this->artisan('bookings:expire')->assertSuccessful();
    $this->artisan('bookings:expire')->assertSuccessful();
    expect(StoredNotification::query()->where('type', 'approval_reminder')->count())->toBe(1)
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval);

    $this->travel(12)->hours();
    $this->artisan('bookings:expire')->assertSuccessful();
    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and($this->payments->canceled)->toBe(['pi_1'])
        ->and(StoredNotification::query()->where('type', 'booking_declined')->sole()->data['body'])->toContain('dans le délai');
    $this->getJson(approveUrl($this->booking, ''))->assertJsonPath('data.history', fn (array $history) => collect($history)->contains('event', 'declined'));
    Mail::assertQueued(BookingDeclinedGuest::class);
});

it('ne rappelle pas une réservation dont l’échéance est déjà passée : elle est refusée', function () {
    $this->travel(25)->hours();

    $this->artisan('bookings:expire')->assertSuccessful();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Declined)
        ->and(StoredNotification::query()->where('type', 'approval_reminder')->exists())->toBeFalse();
});

it('ne débite pas une réservation refusée pendant la relecture des calendriers', function () {
    // Refus concurrent (échéance, autre synchronisation) juste avant la prise du verrou.
    IcalFeed::factory()->for($this->apartment)->create();
    Http::fake(['www.airbnb.fr/*' => function () {
        app(BookingService::class)->decline($this->booking->fresh(), DeclineReason::Timeout);

        return Http::response("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR\r\n");
    }]);

    $this->postJson(approveUrl($this->booking, 'approve'))->assertConflict();

    expect($this->payments->captured)->toBe([])
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Declined);
});

it('ne débite plus une réservation dont le délai de 24 h est dépassé', function () {
    // Planificateur arrêté : la réservation n'a pas encore été refusée.
    $this->travel(25)->hours();

    $this->postJson(approveUrl($this->booking, 'approve'))->assertConflict();

    expect($this->payments->captured)->toBe([]);
});

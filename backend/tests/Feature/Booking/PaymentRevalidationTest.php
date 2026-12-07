<?php

use App\Enums\BookingStatus;
use App\Models\Apartment;
use App\Models\Booking;
use App\Models\IcalFeed;
use App\Models\IcalSyncLog;
use App\Models\RatePeriod;
use App\Repositories\Contracts\SettingRepositoryInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    Mail::fake();
    RateLimiter::clear('bookings');
    app(SettingRepositoryInterface::class)->put('tourist_tax', ['mode' => 'per_adult_night', 'amount' => 100]);
    $this->apartment = Apartment::factory()->create(['slug' => 'le-cocon', 'capacity' => 4, 'min_stay' => 2, 'max_stay' => 14, 'turnover_days' => 0]);
    RatePeriod::factory()->for($this->apartment)->create(['starts_on' => '2026-11-01', 'ends_on' => '2026-11-30', 'nightly_price' => 8000, 'weekend_supplement' => null]);
    IcalFeed::factory()->for($this->apartment)->create();
});

function bookNightsToPay(): TestResponse
{
    return test()->postJson('/api/bookings', [
        'apartment' => 'le-cocon', 'arrival' => '2026-11-17', 'departure' => '2026-11-20', 'adults' => 2,
        'name' => 'Camille Martin', 'email' => 'camille@example.com', 'phone' => '+33 6 12 34 56 78', 'country' => 'fr', 'accept_terms' => true,
    ]);
}

/** Calendrier Airbnb servi au moment du paiement. */
function airbnbAtPayment(string $events): void
{
    Http::fake(['www.airbnb.fr/*' => Http::response("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n{$events}END:VCALENDAR\r\n")]);
}

it('relit le calendrier Airbnb avant d’ouvrir la page de paiement', function () {
    airbnbAtPayment("BEGIN:VEVENT\r\nUID:HM-1\r\nDTSTART;VALUE=DATE:20261125\r\nDTEND;VALUE=DATE:20261127\r\nSUMMARY:Reserved\r\nEND:VEVENT\r\n");

    bookNightsToPay()->assertCreated();

    expect($this->payments->checkouts)->toHaveCount(1)
        ->and(IcalSyncLog::query()->sole()->trigger->value)->toBe('payment');
});

it('n’ouvre pas de page de paiement quand les nuits viennent d’être prises sur Airbnb', function () {
    airbnbAtPayment("BEGIN:VEVENT\r\nUID:HM-1\r\nDTSTART;VALUE=DATE:20261118\r\nDTEND;VALUE=DATE:20261121\r\nSUMMARY:Reserved\r\nEND:VEVENT\r\n");

    bookNightsToPay()
        ->assertConflict()
        ->assertJsonPath('code', 'dates_unavailable')
        ->assertJsonPath('message', 'Ces dates ne sont plus disponibles. Merci d’en choisir d’autres.');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Expired)
        ->and($this->payments->checkouts)->toBe([]);
});

it('ouvre quand même la page de paiement si Airbnb ne répond pas', function () {
    Http::fake(['www.airbnb.fr/*' => fn () => throw new ConnectionException('Délai dépassé')]);

    bookNightsToPay()->assertCreated();

    // Au journal, mais ni compté dans l'état du flux ni alerté : un seul essai court.
    expect($this->payments->checkouts)->toHaveCount(1)
        ->and(Booking::query()->sole()->status)->toBe(BookingStatus::Pending)
        ->and(IcalSyncLog::query()->sole()->status->value)->toBe('failed')
        ->and(IcalFeed::query()->sole()->consecutive_failures)->toBe(0)
        ->and(IcalFeed::query()->sole()->last_synced_at)->toBeNull();
});

<?php

use App\Enums\ApartmentStatus;
use App\Enums\CouponTarget;
use App\Enums\CouponType;
use App\Enums\ExtraPricing;
use App\Models\Apartment;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Extra;
use App\Models\RatePeriod;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Services\Booking\Stay;
use App\Services\Pricing\PriceCalculator;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;

/*
 * Critère d'acceptation de la spec : « le prix affiché est le prix prélevé, au centime ».
 * Prix volontairement « tordus » (centimes, pourcentages) pour exercer les arrondis.
 */
beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    RateLimiter::clear('bookings');
    // 5 % du prix de la nuit par voyageur, par adulte, sans plafond.
    app(SettingRepositoryInterface::class)->put('tourist_tax', ['mode' => 'percentage', 'percentage' => 5, 'cap_per_adult_night' => null]);
    $this->apartment = Apartment::factory()->create([
        'slug' => 'le-cocon', 'status' => ApartmentStatus::Published, 'capacity' => 4, 'min_stay' => 1, 'max_stay' => 14,
        'cleaning_fee' => 3333, 'turnover_days' => 0,
    ]);
    RatePeriod::factory()->for($this->apartment)->create([
        'starts_on' => '2026-11-01', 'ends_on' => '2027-03-31', 'nightly_price' => 9999, 'weekend_supplement' => 1234,
    ]);
    $this->extra = Extra::factory()->create(['name' => ['fr' => 'Petit-déjeuner', 'en' => 'Breakfast'], 'price' => 1155, 'pricing' => ExtraPricing::PerGuestNight, 'max_quantity' => 1, 'lead_time_hours' => 0]);
    $this->extra->apartments()->attach($this->apartment);
});

/** Vendredi 20 → lundi 23 novembre : deux nuits de week-end, 2 adultes et 1 enfant, petit-déjeuner. */
function oddStay(array $overrides = []): array
{
    return [...['apartment' => 'le-cocon', 'arrival' => '2026-11-20', 'departure' => '2026-11-23', 'adults' => 2, 'children' => 1], ...$overrides];
}

function guestDetails(): array
{
    return ['name' => 'Camille Martin', 'email' => 'camille@example.com', 'phone' => '+33 6 12 34 56 78', 'country' => 'FR', 'accept_terms' => true];
}

it('arrondit la taxe en pourcentage au centime, nuit par nuit', function () {
    // Nuit de semaine : 99,99 € / 3 voyageurs × 5 % = 1,6665 € → 1,67 € par adulte.
    // Nuit de week-end : 112,33 € / 3 × 5 % = 1,87216… € → 1,87 € par adulte.
    $quote = app(PriceCalculator::class)->calculate($this->apartment, Stay::fromStrings('2026-11-20', '2026-11-23', 2, 1));

    expect(array_column($quote->nights, 'price'))->toBe([11233, 11233, 9999])
        ->and($quote->touristTax)->toBe((187 + 187 + 167) * 2);
});

it('réserve au centime près le prix affiché par le devis, options comprises', function () {
    $extras = [['id' => $this->extra->id]];
    $quote = $this->postJson('/api/quotes', oddStay(['extras' => $extras]))->assertOk()->json('data');

    $booking = $this->postJson('/api/bookings', [...oddStay(['extras' => $extras]), ...guestDetails()])->assertCreated();

    $stored = Booking::query()->sole();
    expect($booking->json('data.total'))->toBe($quote['total'])
        ->and($stored->total_amount)->toBe($quote['total'])
        ->and($stored->tourist_tax)->toBe($quote['tourist_tax'])
        ->and($stored->extras_amount)->toBe($quote['extras'])
        ->and(array_sum(array_column($stored->price_breakdown['lines'], 'amount')))->toBe($quote['total']);
});

it('réserve au centime près le prix affiché avec un code promo en pourcentage', function () {
    // 15 % de l'hébergement, du ménage et de l'option visée : arrondi au centime une seule fois.
    Coupon::factory()->create(['code' => 'AUTOMNE', 'type' => CouponType::Percent, 'value' => 15, 'target' => CouponTarget::Both, 'extra_id' => $this->extra->id]);
    $extras = [['id' => $this->extra->id]];

    $quote = $this->postJson('/api/coupons/validate', oddStay(['extras' => $extras, 'code' => 'automne']))->assertOk()->json('data');
    $base = 11233 + 11233 + 9999 + 3333 + $quote['extras'];
    expect($quote['discount'])->toBe((int) round($base * 15 / 100));

    $this->postJson('/api/bookings', [...oddStay(['extras' => $extras]), 'coupon' => 'automne', ...guestDetails()])->assertCreated()
        ->assertJsonPath('data.total', $quote['total']);

    $stored = Booking::query()->sole();
    expect($stored->total_amount)->toBe($quote['total'])
        ->and($stored->discount_amount)->toBe($quote['discount'])
        ->and(array_sum(array_column($stored->price_breakdown['lines'], 'amount')))->toBe($quote['total']);
});

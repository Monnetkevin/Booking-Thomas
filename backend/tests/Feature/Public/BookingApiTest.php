<?php

use App\Enums\BookingStatus;
use App\Models\Apartment;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\RatePeriod;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Repositories\Eloquent\BookingRepository;
use App\Services\Booking\BookingService;
use App\Services\Security\HumanVerifier;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    RateLimiter::clear('bookings');
    app(SettingRepositoryInterface::class)->put('tourist_tax', ['mode' => 'per_adult_night', 'amount' => 100]);
    app(SettingRepositoryInterface::class)->put('cancellation_policies', [
        'moderate' => [['days_before' => 5, 'refund_percent' => 100], ['days_before' => 0, 'refund_percent' => 50]],
    ]);

    $this->apartment = Apartment::factory()->create([
        'slug' => 'le-cocon', 'capacity' => 4, 'min_stay' => 2, 'max_stay' => 14, 'cleaning_fee' => 4000, 'turnover_days' => 0,
    ]);
    RatePeriod::factory()->for($this->apartment)->create([
        'starts_on' => '2026-11-01', 'ends_on' => '2026-11-30', 'nightly_price' => 8000, 'weekend_supplement' => null,
    ]);
});

function bookingPayload(array $overrides = []): array
{
    return array_merge([
        'apartment' => 'le-cocon', 'arrival' => '2026-11-17', 'departure' => '2026-11-20', 'adults' => 2, 'children' => 1,
        'name' => 'Camille Martin', 'email' => 'camille@example.com', 'phone' => '+33 6 12 34 56 78',
        'country' => 'fr', 'message' => 'Arrivée vers 18 h.', 'accept_terms' => true,
    ], $overrides);
}

it('crée une réservation en attente, au prix recalculé par le serveur', function () {
    $response = $this->postJson('/api/bookings', bookingPayload(['total' => 1]), ['Accept-Language' => 'en'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.total', 24000 + 4000 + 600)
        ->assertJsonPath('data.expires_at', now()->addMinutes(40)->toIso8601String())
        ->assertJsonPath('data.tracking_url', fn (string $url) => str_contains($url, '/en/reservation/BT-') && str_contains($url, 'signature='));

    $booking = Booking::firstOrFail();
    expect($response->json('data.reference'))->toBe($booking->reference)->toMatch('/^BT-[A-Z0-9]{8}$/')
        ->and($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->guest_country)->toBe('FR')
        ->and($booking->locale)->toBe('en')
        ->and($booking->accommodation_amount)->toBe(24000)
        ->and($booking->tourist_tax)->toBe(600)
        ->and($booking->price_breakdown['nights'])->toHaveCount(3)
        ->and($booking->cancellation_policy)->toBe([
            'policy' => 'moderate',
            'tiers' => [['days_before' => 5, 'refund_percent' => 100], ['days_before' => 0, 'refund_percent' => 50]],
        ]);

    // Dates bloquées seulement au paiement : un client qui ferme la page Stripe ne retient rien.
    expect(AvailabilityBlock::count())->toBe(0);
});

it('fige la caution en vigueur : la modifier ensuite ne change pas la réservation', function () {
    app(SettingRepositoryInterface::class)->put('booking.deposit_amount', 40000);
    $this->postJson('/api/bookings', bookingPayload(['accepted_deposit' => 40000]))->assertCreated();
    app(SettingRepositoryInterface::class)->put('booking.deposit_amount', 60000);

    $booking = Booking::sole();
    expect($booking->deposit_amount)->toBe(40000)
        ->and($booking->deposit_accepted_at?->toDateTimeString())->toBe('2026-11-10 14:00:00')
        // Annoncée aussi sur la page de paiement, au même montant.
        ->and($this->payments->checkouts[0]->notice)->toContain("400,00\u{00A0}€")->toContain('7 jours après votre départ');
});

it('refuse la réservation sans l’accord du voyageur sur la caution, au montant en vigueur', function () {
    app(SettingRepositoryInterface::class)->put('booking.deposit_amount', 40000);

    $this->postJson('/api/bookings', bookingPayload())
        ->assertJsonValidationErrors(['accepted_deposit' => 'Merci d’accepter la caution']);
    // Montant vu avant un changement de réglage : accord redemandé.
    $this->postJson('/api/bookings', bookingPayload(['accepted_deposit' => 30000]))
        ->assertJsonValidationErrors(['accepted_deposit' => "400,00\u{00A0}€"]);

    expect(Booking::count())->toBe(0);
});

it('ne demande ni ne garde d’accord quand la caution est désactivée', function () {
    $this->postJson('/api/bookings', bookingPayload(['accepted_deposit' => 40000]))->assertCreated();

    $booking = Booking::sole();
    expect($booking->deposit_amount)->toBe(0)
        ->and($booking->deposit_accepted_at)->toBeNull()
        ->and($this->payments->checkouts[0]->notice)->not->toContain('Caution');
});

it('laisse les dates libres aux autres voyageurs tant que le paiement n’est pas reçu', function () {
    $this->postJson('/api/bookings', bookingPayload())->assertCreated();
    $this->postJson('/api/bookings', bookingPayload(['email' => 'alex@example.com', 'name' => 'Alex Durand']))->assertCreated();

    expect(Booking::where('status', BookingStatus::Pending)->count())->toBe(2)
        ->and(AvailabilityBlock::count())->toBe(0);
});

it('ouvre la page de paiement Stripe du montant calculé par le serveur', function () {
    $response = $this->postJson('/api/bookings', bookingPayload(['total' => 1]), ['Accept-Language' => 'en'])
        ->assertCreated()
        ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.test/c/pay/cs_test_1');

    $booking = Booking::firstOrFail();
    $request = $this->payments->checkouts[0];
    expect($request->reference)->toBe($booking->reference)
        // Détail du prix, ligne par ligne, dans la langue du voyageur.
        ->and(array_map(fn ($line) => [$line->name, $line->amount], $request->lines))->toBe([
            [$this->apartment->getTranslation('name', 'en').' · 3 nights', 24000],
            ['Cleaning fee', 4000],
            [$request->lines[2]->name, 600],
        ])
        ->and($request->description)->toContain($booking->reference)
        ->and($request->notice)->toContain('24 hours')
        ->and($request->customerEmail)->toBe('camille@example.com')
        ->and($request->locale)->toBe('en')
        // Retour après paiement signalé à la page de suivi (« confirmation en cours ») ; abandon : suivi seul.
        ->and($request->successUrl)->toBe($response->json('data.tracking_url').'&retour=paiement')
        ->and($request->cancelUrl)->toBe($response->json('data.tracking_url'))
        // Page fermée avant la libération des nuits (40 minutes).
        ->and($request->expiresAt->toIso8601String())->toBe(now()->addMinutes(31)->toIso8601String());
});

it('libère les nuits quand le paiement est indisponible', function () {
    $this->payments->unavailable = true;

    $this->postJson('/api/bookings', bookingPayload())
        ->assertStatus(503)
        ->assertJsonPath('code', 'payment_unavailable');

    expect(Booking::firstOrFail()->status)->toBe(BookingStatus::Expired)
        ->and(AvailabilityBlock::where('is_active', true)->exists())->toBeFalse();

    // Le voyageur réessaie une fois le paiement revenu : les nuits sont libres.
    $this->payments->unavailable = false;
    $this->postJson('/api/bookings', bookingPayload())->assertCreated();
});

it('refuse un séjour hors des règles du logement', function () {
    $this->postJson('/api/bookings', bookingPayload(['adults' => 4, 'children' => 2]))->assertUnprocessable();
    expect(Booking::count())->toBe(0);
});

it('exige les coordonnées et l’acceptation des CGV', function () {
    // Adresse sans domaine complet : refusée par Stripe, donc dès le formulaire.
    $this->postJson('/api/bookings', bookingPayload(['accept_terms' => false, 'country' => 'France', 'phone' => '', 'email' => 'camille@domaine']))
        ->assertJsonValidationErrors(['accept_terms', 'country', 'phone', 'email']);
});

it('refuse une réservation si le défi anti-robot échoue', function () {
    $this->app->instance(HumanVerifier::class, new class implements HumanVerifier
    {
        public function verify(?string $token, ?string $ip): bool
        {
            return false;
        }
    });

    $this->postJson('/api/bookings', bookingPayload())->assertJsonValidationErrors('captcha');
    expect(Booking::count())->toBe(0);
});

it('répond 404 pour un logement non publié', function () {
    Apartment::factory()->draft()->create(['slug' => 'brouillon']);

    $this->postJson('/api/bookings', bookingPayload(['apartment' => 'brouillon']))->assertNotFound();
});

it('limite à 5 réservations par minute et par adresse IP', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/bookings', bookingPayload(['arrival' => "2026-11-0$i", 'departure' => '2026-11-0'.($i + 2)]));
    }

    $this->postJson('/api/bookings', bookingPayload())->assertTooManyRequests();
});

it('expire une réservation non payée après 40 minutes', function () {
    $this->postJson('/api/bookings', bookingPayload())->assertCreated();

    Date::setTestNow('2026-11-10 14:39:00');
    $this->artisan('bookings:expire')->assertSuccessful();
    expect(Booking::firstOrFail()->status)->toBe(BookingStatus::Pending);

    Date::setTestNow('2026-11-10 14:41:00');
    $this->artisan('bookings:expire')->expectsOutputToContain('1 réservation(s) expirée(s)')->assertSuccessful();

    expect(Booking::firstOrFail()->status)->toBe(BookingStatus::Expired);
});

it('n’expire pas une réservation payée entre-temps', function () {
    $this->postJson('/api/bookings', bookingPayload())->assertCreated();
    $booking = Booking::firstOrFail();
    Date::setTestNow('2026-11-10 14:41:00');

    // La tâche d'expiration a déjà lu la réservation « pending » quand le paiement arrive.
    $bookings = Mockery::mock(BookingRepository::class)->makePartial();
    $bookings->shouldReceive('overduePending')->andReturnUsing(function () use ($booking) {
        $stale = Booking::query()->whereKey($booking->id)->get();
        app(BookingService::class)->paymentAuthorized($booking);

        return $stale;
    });
    $this->instance(BookingRepositoryInterface::class, $bookings);

    $this->artisan('bookings:expire')->expectsOutputToContain('0 réservation(s) expirée(s)')->assertSuccessful();

    expect($booking->fresh()->status)->toBe(BookingStatus::AwaitingApproval)
        ->and(AvailabilityBlock::firstOrFail()->is_active)->toBeTrue();
});

it('accepte le paiement d’une demande expirée entre-temps dont les nuits sont libres', function () {
    $this->postJson('/api/bookings', bookingPayload())->assertCreated();
    $stale = Booking::firstOrFail();
    Date::setTestNow('2026-11-10 14:41:00');
    $this->artisan('bookings:expire')->assertSuccessful();

    // Le modèle en main date d'avant l'expiration : il se croit encore « pending ».
    app(BookingService::class)->paymentAuthorized($stale);

    expect($stale->fresh()->status)->toBe(BookingStatus::AwaitingApproval)
        ->and(AvailabilityBlock::where('is_active', true)->count())->toBe(1);
});

it('planifie l’expiration chaque minute', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('bookings:expire')->assertSuccessful();
});

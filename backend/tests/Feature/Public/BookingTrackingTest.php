<?php

use App\Enums\BookingStatus;
use App\Models\Apartment;
use App\Models\Booking;
use App\Services\Booking\BookingLinks;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    Storage::fake('public');
    config(['booking.frontend_url' => 'https://exemple.fr']);

    $this->apartment = Apartment::factory()->create([
        'slug' => 'le-cocon', 'name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon'],
        'address' => '12 bis rue de la Paix', 'check_in_time' => '16:00:00', 'check_out_time' => '10:00:00',
    ]);
    $this->booking = Booking::factory()->for($this->apartment)->create([
        'reference' => 'BT-ABCD2345', 'status' => BookingStatus::Pending, 'locale' => 'fr',
        'arrival' => '2026-11-17', 'departure' => '2026-11-20', 'adults' => 2, 'children' => 1,
        'expires_at' => now()->addMinutes(30), 'total_amount' => 28600,
    ]);
});

function trackingPath(Booking $booking): string
{
    return "/api/bookings/{$booking->reference}?signature=".app(BookingLinks::class)->signature('bookings.show', $booking);
}

it('donne au voyageur un lien de suivi signé vers la page du site, dans sa langue', function () {
    $url = app(BookingLinks::class)->trackingUrl($this->booking);
    expect($url)->toStartWith('https://exemple.fr/reservation/BT-ABCD2345?signature=');

    $this->booking->locale = 'en';
    expect(app(BookingLinks::class)->trackingUrl($this->booking))->toStartWith('https://exemple.fr/en/reservation/BT-ABCD2345?signature=');
});

it('affiche la réservation avec un lien signé valide', function () {
    $this->getJson(trackingPath($this->booking), ['Accept-Language' => 'en'])
        ->assertOk()
        ->assertJsonPath('data.reference', 'BT-ABCD2345')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.expires_at', now()->addMinutes(30)->toIso8601String())
        ->assertJsonPath('data.stay.nights', 3)
        ->assertJsonPath('data.stay.children', 1)
        ->assertJsonPath('data.apartment.name', 'The Cocoon')
        ->assertJsonPath('data.apartment.check_in_time', '16:00')
        ->assertJsonPath('data.apartment.check_out_time', '10:00')
        ->assertJsonPath('data.price.total', 28600);

    // Départ tardif convenu : heure du séjour, l'heure du logement reste la sienne.
    $this->booking->update(['check_out_time' => '14:00:00']);
    $this->getJson(trackingPath($this->booking))
        ->assertJsonPath('data.stay.check_out_time', '14:00')
        ->assertJsonPath('data.apartment.check_out_time', '10:00');
});

it('donne la page de paiement à reprendre tant qu’elle est ouverte', function () {
    // Page Stripe ouverte 31 minutes, nuits retenues 40 : ici, réservation créée il y a 10 minutes.
    $this->booking->update(['stripe_checkout_url' => 'https://checkout.stripe.test/c/pay/cs_1', 'expires_at' => now()->addMinutes(30)]);
    $this->getJson(trackingPath($this->booking))
        ->assertJsonPath('data.checkout_url', 'https://checkout.stripe.test/c/pay/cs_1')
        // Échéance de paiement affichée : fermeture de la page Stripe, 9 min avant la libération des nuits.
        ->assertJsonPath('data.checkout_expires_at', now()->addMinutes(21)->toIso8601String());

    // Page Stripe fermée (plus de 31 minutes) alors que les nuits sont encore retenues.
    $this->booking->update(['expires_at' => now()->addMinutes(8)]);
    $this->getJson(trackingPath($this->booking))->assertJsonPath('data.checkout_url', null);

    // Payée : plus rien à reprendre.
    $this->booking->update(['expires_at' => now()->addMinutes(30), 'status' => BookingStatus::AwaitingApproval]);
    $this->getJson(trackingPath($this->booking))->assertJsonPath('data.checkout_url', null);
});

it('ne donne l’adresse exacte qu’une fois la réservation confirmée', function () {
    $this->getJson(trackingPath($this->booking))->assertJsonPath('data.apartment.address', 'rue de la Paix');

    $this->booking->update(['status' => BookingStatus::Confirmed, 'confirmed_at' => now()]);
    $this->getJson(trackingPath($this->booking))
        ->assertJsonPath('data.apartment.address', '12 bis rue de la Paix')
        ->assertJsonPath('data.expires_at', null);
});

it('refuse un lien sans signature, falsifié ou celui d’une autre réservation', function () {
    $other = Booking::factory()->for($this->apartment)->create(['reference' => 'BT-ZZZZ9999']);

    $this->getJson('/api/bookings/BT-ABCD2345')->assertForbidden();
    $this->getJson('/api/bookings/BT-ABCD2345?signature=faux')->assertForbidden();
    $this->getJson('/api/bookings/BT-ZZZZ9999?signature='.app(BookingLinks::class)->signature('bookings.show', $this->booking))
        ->assertForbidden();
    $this->getJson(trackingPath($other))->assertOk();
});

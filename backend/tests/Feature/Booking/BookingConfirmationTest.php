<?php

use App\Enums\BookingStatus;
use App\Mail\BookingConfirmedGuest;
use App\Models\Apartment;
use App\Models\Booking;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Services\Booking\BookingConfirmationPdf;
use App\Services\Booking\BookingLinks;
use App\Services\Booking\BookingService;
use App\Services\Booking\BookingSummary;
use App\Support\Money;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Date::setTestNow('2026-11-10 14:00:00');
    config(['app.name' => 'Nom du site', 'booking.frontend_url' => 'https://exemple.fr']);
    app(SettingRepositoryInterface::class)->put('notifications.admin_emails', ['hote@example.com']);

    $apartment = Apartment::factory()->create([
        'name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon'], 'address' => '12 rue de la Paix',
        'check_in_time' => '16:00:00', 'check_out_time' => '10:00:00',
    ]);
    $this->booking = Booking::factory()->for($apartment)->create([
        'reference' => 'BT-ABCD2345', 'status' => BookingStatus::AwaitingApproval, 'locale' => 'en',
        'guest_name' => 'Camille Martin', 'guest_email' => 'camille@example.com', 'guest_phone' => '+33 6 12 34 56 78',
        'arrival' => '2026-12-18', 'departure' => '2026-12-21', 'children' => 1,
        'expires_at' => now()->addMinutes(30),
        'cancellation_policy' => ['policy' => 'moderate', 'tiers' => [['days_before' => 5, 'refund_percent' => 100]]],
    ]);
});

it('formate les montants dans la langue du lecteur', function () {
    expect(Money::format(31600, 'fr'))->toBe("316,00\u{00A0}€")
        ->and(Money::format(31600, 'en'))->toBe('€316.00');
});

it('confirme la réservation et envoie la confirmation au voyageur seulement', function () {
    Mail::fake();

    app(BookingService::class)->confirm($this->booking);

    $booking = $this->booking->fresh();
    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->confirmed_at)->not->toBeNull()
        ->and($booking->expires_at)->toBeNull();
    Mail::assertQueued(BookingConfirmedGuest::class, fn ($mail) => $mail->hasTo('camille@example.com') && $mail->locale === 'en');
    Mail::assertQueuedCount(1);
});

it('n’envoie rien de plus si la confirmation arrive deux fois', function () {
    Mail::fake();
    $service = app(BookingService::class);

    $service->confirm($this->booking);
    $service->confirm($this->booking->fresh());

    Mail::assertQueuedCount(1);
});

it('ne confirme jamais une réservation qui n’a pas été payée', function () {
    Mail::fake();
    $this->booking->update(['status' => BookingStatus::Pending]);

    app(BookingService::class)->confirm($this->booking);

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Pending);
    Mail::assertNothingQueued();
});

it('ne confirme pas une réservation expirée', function () {
    Mail::fake();
    $this->booking->update(['status' => BookingStatus::Expired]);

    app(BookingService::class)->confirm($this->booking);

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Expired);
    Mail::assertNothingQueued();
});

it('rédige la confirmation du voyageur dans sa langue, avec son lien de suivi et le PDF', function () {
    $this->booking->update(['status' => BookingStatus::Confirmed]);
    $mail = new BookingConfirmedGuest($this->booking, 'hote@example.com');

    $mail->assertHasSubject('Booking confirmed: The Cocoon (BT-ABCD2345)')
        ->assertSeeInHtml('Your booking is confirmed')
        ->assertSeeInHtml('Fri 18 Dec 2026, from 16:00')
        ->assertSeeInHtml('2 adults, 1 child')
        ->assertSeeInHtml('€286.00')
        ->assertSeeInHtml('https://exemple.fr/en/reservation/BT-ABCD2345?signature=', false)
        ->assertSeeInText('100% refunded up to 5 days before check-in')
        ->assertHasReplyTo('hote@example.com');

    $attachments = $mail->attachments();
    expect($attachments)->toHaveCount(1)
        ->and($attachments[0]->as)->toBe('confirmation-BT-ABCD2345.pdf')
        ->and($attachments[0]->mime)->toBe('application/pdf');
});

it('rappelle la caution dans l’e-mail et le PDF de confirmation, seulement s’il y en a une', function () {
    (new BookingConfirmedGuest($this->booking))->assertDontSeeInHtml('Security deposit');

    $this->booking->update(['deposit_amount' => 40000]);
    (new BookingConfirmedGuest($this->booking))
        ->assertSeeInHtml('Security deposit of €400.00: nothing is charged or held')
        ->assertSeeInHtml('up to 7 days after your departure');

    $pdf = view('pdf.booking-confirmation', [
        'booking' => $this->booking, 'summary' => app(BookingSummary::class)->for($this->booking, 'en'), 'issuedOn' => '', 'registration' => null,
    ])->render();
    expect($pdf)->toContain('Security deposit of €400.00');
});

it('produit un PDF de confirmation avec le logo, l’adresse de contact et le lien de suivi', function () {
    config(['mail.from.address' => 'reservation@exemple.fr']);

    expect(app(BookingConfirmationPdf::class)->render($this->booking))
        ->toStartWith('%PDF-')
        ->toContain('/Subtype /Image')
        ->toContain('mailto:reservation@exemple.fr')
        ->toContain('https://exemple.fr/en/reservation/BT-ABCD2345?signature=');
});

it('ne donne le PDF qu’avec un lien signé et pour une réservation confirmée', function () {
    $path = fn () => '/api/bookings/BT-ABCD2345/pdf?signature='.app(BookingLinks::class)->signature('bookings.pdf', $this->booking);

    $this->get($path())->assertNotFound();
    $this->get('/api/bookings/BT-ABCD2345/pdf')->assertForbidden();

    $this->booking->update(['status' => BookingStatus::Confirmed]);
    $this->get($path())
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="confirmation-BT-ABCD2345.pdf"');
});

it('montre le lien du PDF sur la page de suivi une fois la réservation confirmée', function () {
    $show = fn () => $this->getJson('/api/bookings/BT-ABCD2345?signature='.app(BookingLinks::class)->signature('bookings.show', $this->booking));

    $show()->assertJsonPath('data.pdf_url', null);
    $this->booking->update(['status' => BookingStatus::Confirmed]);
    $show()->assertJsonPath('data.pdf_url', fn (string $url) => str_starts_with($url, 'https://exemple.fr/api/bookings/BT-ABCD2345/pdf?signature='));
});

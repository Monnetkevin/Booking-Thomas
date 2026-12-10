<?php

use App\Enums\AuditAction;
use App\Enums\BlockType;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Mail\BookingCancelledGuest;
use App\Mail\BookingConfirmedGuest;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\IcalFeed;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\Housekeeping\StayChangedNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Date::setTestNow('2026-11-20 10:00:00');
    Mail::fake();
    $this->actingAs(User::factory()->create());
    $this->apartment = Apartment::factory()->create(['name' => ['fr' => 'Le Cocon', 'en' => 'The Cocoon']]);
});

/** Réservation confirmée, payée, au barème modéré (100 % jusqu'à 5 jours avant, puis 50 %). */
function paidBooking(Apartment $apartment, string $arrival, string $departure, array $attributes = []): Booking
{
    $booking = directBooking($apartment, $arrival, $departure);
    $booking->update([
        'accommodation_amount' => 30000, 'cleaning_fee' => 4500, 'tourist_tax' => 0, 'total_amount' => 34500,
        'cancellation_policy' => ['policy' => 'moderate', 'tiers' => [['days_before' => 5, 'refund_percent' => 100], ['days_before' => 0, 'refund_percent' => 50]]],
        ...$attributes,
    ]);
    Payment::query()->create(['booking_id' => $booking->id, 'type' => 'payment', 'amount' => 34500, 'status' => PaymentStatus::Succeeded]);

    return $booking->fresh();
}

it('liste les réservations, arrivées les plus proches d’abord, et les filtre', function () {
    $other = Apartment::factory()->create();
    paidBooking($this->apartment, '2026-12-10', '2026-12-12', ['guest_name' => 'Camille Martin']);
    paidBooking($this->apartment, '2026-12-01', '2026-12-04', ['guest_name' => 'Léa Dupont', 'source' => BookingSource::Manual]);
    paidBooking($other, '2027-01-05', '2027-01-08', ['status' => BookingStatus::Cancelled]);

    $this->getJson('/api/admin/bookings')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.guest_name', 'Léa Dupont')
        ->assertJsonPath('data.0.apartment.name', 'Le Cocon')
        ->assertJsonPath('data.0.nights', 3);
    $this->getJson('/api/admin/bookings?status=cancelled')->assertJsonCount(1, 'data');
    $this->getJson("/api/admin/bookings?apartment_id={$other->id}")->assertJsonCount(1, 'data');
    $this->getJson('/api/admin/bookings?source=manual')->assertJsonCount(1, 'data');
    $this->getJson('/api/admin/bookings?search=camille')->assertJsonCount(1, 'data');
    $this->getJson('/api/admin/bookings?search=100%25')->assertJsonCount(0, 'data');
    $this->getJson('/api/admin/bookings?from=2026-12-03&to=2026-12-11')->assertJsonCount(2, 'data');
    $this->getJson('/api/admin/bookings?status=inconnu')->assertJsonValidationErrors('status');
    $this->getJson('/api/admin/bookings?apartment_id=99999999999')->assertJsonValidationErrors('apartment_id');
});

it('montre la fiche, ses paiements et le remboursement proposé selon le barème', function () {
    $early = paidBooking($this->apartment, '2026-12-10', '2026-12-12');
    $late = paidBooking($this->apartment, '2026-11-23', '2026-11-25');

    $this->getJson("/api/admin/bookings/{$early->reference}")->assertOk()
        ->assertJsonPath('data.payments.0.amount', 34500)
        ->assertJsonPath('data.refund_proposal', ['days_before_arrival' => 20, 'percent' => 100, 'by_policy' => 34500, 'paid' => 34500, 'amount' => 34500, 'by_card' => false]);
    // 3 jours avant : 50 % de l'hébergement, ménage rendu en entier.
    $this->getJson("/api/admin/bookings/{$late->reference}")
        ->assertJsonPath('data.refund_proposal.percent', 50)
        ->assertJsonPath('data.refund_proposal.amount', 19500);
});

it('corrige les coordonnées, les notes de ménage et l’heure de départ, journalisées sans les coordonnées', function () {
    $booking = paidBooking($this->apartment, '2026-12-10', '2026-12-12');

    $this->patchJson("/api/admin/bookings/{$booking->reference}", ['guest_phone' => ' 06 11 22 33 44 ', 'housekeeping_notes' => 'Lit bébé', 'check_out_time' => '14:00'])
        ->assertOk()
        ->assertJsonPath('data.guest_phone', '06 11 22 33 44')
        ->assertJsonPath('data.housekeeping_notes', 'Lit bébé')
        ->assertJsonPath('data.check_out_time', '14:00')
        ->assertJsonPath('data.apartment_check_out_time', '10:00');

    $log = AuditLog::sole();
    expect($log->action)->toBe(AuditAction::BookingUpdated)
        ->and($log->before['fields'])->toEqualCanonicalizing(['guest_phone', 'housekeeping_notes', 'check_out_time'])
        ->and(json_encode([$log->before, $log->after]))->not->toContain('06 11');

    // Même heure renvoyée : rien ne change ; vide : retour à l'heure du logement ; heure impossible refusée.
    $this->patchJson("/api/admin/bookings/{$booking->reference}", ['check_out_time' => '14:00'])->assertOk();
    expect(AuditLog::count())->toBe(1);
    $this->patchJson("/api/admin/bookings/{$booking->reference}", ['check_out_time' => ''])->assertOk()->assertJsonPath('data.check_out_time', null);
    $this->patchJson("/api/admin/bookings/{$booking->reference}", ['check_out_time' => '25:00'])->assertJsonValidationErrors('check_out_time');
    // Après l'heure de départ du logement et avant son heure d'arrivée seulement.
    $apartment = $booking->apartment->fresh();
    foreach ([substr((string) $apartment->check_in_time, 0, 5), substr((string) $apartment->check_out_time, 0, 5), '08:00'] as $time) {
        $this->patchJson("/api/admin/bookings/{$booking->reference}", ['check_out_time' => $time])
            ->assertJsonValidationErrors(['check_out_time' => 'avant l’heure d’arrivée']);
    }
    // Pas de départ tardif sur une réservation qui n'est pas confirmée.
    $booking->update(['status' => BookingStatus::Cancelled]);
    $this->patchJson("/api/admin/bookings/{$booking->reference}", ['check_out_time' => '14:00'])
        ->assertJsonValidationErrors(['check_out_time' => 'confirmée']);
});

it('normalise les coordonnées et garde l’e-mail d’une réservation du site', function () {
    $direct = paidBooking($this->apartment, '2026-12-10', '2026-12-12', ['guest_email' => 'camille@example.com']);
    $manual = paidBooking($this->apartment, '2026-12-20', '2026-12-22', ['source' => BookingSource::Manual, 'guest_email' => 'paul@example.com']);

    $this->patchJson("/api/admin/bookings/{$direct->reference}", ['guest_email' => null])->assertJsonValidationErrors('guest_email');
    $this->patchJson("/api/admin/bookings/{$direct->reference}", ['guest_email' => '  '])->assertJsonValidationErrors('guest_email');
    $this->patchJson("/api/admin/bookings/{$direct->reference}", ['guest_email' => ' Camille@Example.COM ', 'guest_country' => 'fr'])
        ->assertOk()
        ->assertJsonPath('data.guest_email', 'camille@example.com')
        ->assertJsonPath('data.guest_country', 'FR');
    $this->patchJson("/api/admin/bookings/{$manual->reference}", ['guest_email' => null])->assertOk()->assertJsonPath('data.guest_email', null);
});

it('annule une réservation : nuits libérées, conflit levé, ménage et voyageur prévenus, journal', function () {
    Notification::fake();
    $cleaner = User::factory()->housekeeping()->create();
    $booking = paidBooking($this->apartment, '2026-11-25', '2026-11-28', ['guest_email' => 'camille@example.com', 'locale' => 'en']);
    $airbnb = AvailabilityBlock::factory()->for($this->apartment)->between('2026-11-26', '2026-11-29')->create([
        'type' => BlockType::Ical, 'ical_feed_id' => IcalFeed::factory()->for($this->apartment)->create()->id, 'external_uid' => 'HM1', 'has_conflict' => true,
    ]);

    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => true])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.refund_proposal', null);

    expect($booking->fresh()->availabilityBlock->is_active)->toBeFalse()
        ->and($airbnb->fresh()->has_conflict)->toBeFalse()
        ->and($booking->payments()->where('type', 'refund')->sole()->amount)->toBe(34500)
        ->and(AuditLog::sole()->after)->toMatchArray(['status' => 'cancelled', 'refunded' => 34500, 'guest_notified' => true]);
    Notification::assertSentTo($cleaner, StayChangedNotification::class, fn ($n) => $n->change->kind->value === 'cancelled');
    Mail::assertQueued(BookingCancelledGuest::class, fn ($mail) => $mail->hasTo('camille@example.com')
        && str_contains($mail->render(), 'has been cancelled'));

    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])
        ->assertUnprocessable()->assertJsonPath('code', 'booking_not_cancellable');
});

it('enregistre le remboursement du barème à l’annulation : les revenus ne gardent que la part conservée', function () {
    // 3 jours avant l'arrivée : 50 % de l'hébergement (15 000), ménage rendu (4 500).
    $booking = paidBooking($this->apartment, '2026-11-23', '2026-11-26');

    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])
        ->assertOk();

    expect($booking->payments()->where('type', 'refund')->sole())
        ->amount->toBe(19500)->status->toBe(PaymentStatus::Succeeded);
    $this->getJson('/api/admin/dashboard')->assertJsonPath('data.figures.revenue.value', 15000);
});

it('rembourse sur la carte une réservation payée par carte, une seule fois', function () {
    // 3 jours avant l'arrivée : 50 % de l'hébergement (15 000), ménage rendu (4 500).
    $booking = paidBooking($this->apartment, '2026-11-23', '2026-11-26');
    $booking->payments()->update(['stripe_payment_intent_id' => 'pi_carte']);
    // Seconde autorisation, jamais débitée : ce n'est pas elle qui est remboursée.
    Payment::query()->create(['booking_id' => $booking->id, 'type' => 'payment', 'amount' => 34500, 'status' => PaymentStatus::Canceled, 'stripe_payment_intent_id' => 'pi_annulee']);

    $this->getJson("/api/admin/bookings/{$booking->reference}")->assertJsonPath('data.refund_proposal.by_card', true);
    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])->assertOk();
    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])->assertUnprocessable();

    expect($this->payments->refunds)->toBe([['pi_carte', 19500, "refund-{$booking->reference}-19500"]])
        ->and(AuditLog::sole()->after)->toMatchArray(['refunded' => 19500, 'by_card' => true])
        ->and($booking->payments()->where('type', 'refund')->sole())
        ->amount->toBe(19500)->status->toBe(PaymentStatus::Succeeded)->stripe_payment_intent_id->toBe('pi_carte');
});

it('garde la réservation confirmée quand Stripe refuse le remboursement', function () {
    $booking = paidBooking($this->apartment, '2026-12-10', '2026-12-12');
    $booking->payments()->update(['stripe_payment_intent_id' => 'pi_carte']);
    $this->payments->unavailable = true;

    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => true])
        ->assertStatus(502)->assertJsonPath('code', 'refund_failed');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->availabilityBlock->fresh()->is_active)->toBeTrue()
        ->and($booking->payments()->where('type', 'refund')->exists())->toBeFalse()
        ->and(AuditLog::count())->toBe(0);
    Mail::assertNotQueued(BookingCancelledGuest::class);
});

it('n’enregistre aucun remboursement quand le barème ne rend rien', function () {
    $booking = paidBooking($this->apartment, '2026-11-18', '2026-11-22');

    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])
        ->assertOk();

    expect($booking->payments()->where('type', 'refund')->exists())->toBeFalse();
});

it('annule sans prévenir le voyageur, et refuse une réservation en attente de paiement', function () {
    $booking = paidBooking($this->apartment, '2026-12-10', '2026-12-12');
    $pending = directBooking($this->apartment, '2026-12-20', '2026-12-22', BookingStatus::Pending);

    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])->assertOk();
    $this->postJson("/api/admin/bookings/{$pending->reference}/cancel", ['notify_guest' => false])->assertUnprocessable();

    Mail::assertNotQueued(BookingCancelledGuest::class);
});

it('renvoie la confirmation et donne le PDF d’une réservation confirmée seulement', function () {
    $booking = paidBooking($this->apartment, '2026-12-10', '2026-12-12', ['guest_email' => 'camille@example.com']);
    $cancelled = paidBooking($this->apartment, '2026-12-20', '2026-12-22', ['status' => BookingStatus::Cancelled]);

    $this->postJson("/api/admin/bookings/{$booking->reference}/resend-confirmation")->assertNoContent();
    Mail::assertQueued(BookingConfirmedGuest::class, fn ($mail) => $mail->hasTo('camille@example.com'));
    $this->postJson("/api/admin/bookings/{$cancelled->reference}/resend-confirmation")->assertJsonPath('code', 'booking_not_confirmed');

    $this->get("/api/admin/bookings/{$booking->reference}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/api/admin/bookings/{$cancelled->reference}/pdf")->assertNotFound();
});

it('garde le PDF et la confirmation d’une réservation passée dont le logement a été supprimé', function () {
    $booking = paidBooking($this->apartment, '2026-10-10', '2026-10-12', ['guest_email' => 'camille@example.com', 'status' => BookingStatus::Completed]);
    $this->apartment->delete();

    $this->get("/api/admin/bookings/{$booking->reference}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->postJson("/api/admin/bookings/{$booking->reference}/resend-confirmation")->assertNoContent();
    Mail::assertQueued(BookingConfirmedGuest::class, fn ($mail) => $mail->hasTo('camille@example.com') && $mail->render() !== '');
});

it('répond 401 en JSON à un téléchargement sans session, au lieu d’une erreur serveur', function () {
    auth()->logout();

    $this->get('/api/admin/statistics.csv')->assertUnauthorized()->assertJsonStructure(['message']);
});

it('réserve les réservations à l’administrateur', function () {
    $booking = paidBooking($this->apartment, '2026-12-10', '2026-12-12');
    $this->actingAs(User::factory()->housekeeping()->create());

    $this->getJson('/api/admin/bookings')->assertForbidden();
    $this->getJson("/api/admin/bookings/{$booking->reference}")->assertForbidden();
    $this->postJson("/api/admin/bookings/{$booking->reference}/cancel", ['notify_guest' => false])->assertForbidden();
    $this->get("/api/admin/bookings/{$booking->reference}/pdf")->assertForbidden();
});

it('filtre par onglet, compte chaque onglet et donne l’état du règlement', function () {
    $upcoming = paidBooking($this->apartment, '2026-12-10', '2026-12-12');
    paidBooking($this->apartment, '2026-11-19', '2026-11-22');
    $past = paidBooking($this->apartment, '2026-11-01', '2026-11-03', ['status' => BookingStatus::Completed]);
    Payment::query()->create(['booking_id' => $past->id, 'type' => 'refund', 'amount' => 10000, 'status' => PaymentStatus::Succeeded]);
    paidBooking($this->apartment, '2026-12-20', '2026-12-22', ['status' => BookingStatus::Cancelled]);
    directBooking($this->apartment, '2027-01-10', '2027-01-12', BookingStatus::Pending);
    $toApprove = directBooking($this->apartment, '2027-02-10', '2027-02-12', BookingStatus::AwaitingApproval);

    $this->getJson('/api/admin/bookings')
        ->assertJsonPath('meta.counts', ['all' => 6, 'to_approve' => 1, 'upcoming' => 1, 'ongoing' => 1, 'past' => 1, 'cancelled' => 1])
        ->assertJsonPath('data.0.reference', $past->reference)
        ->assertJsonPath('data.0.payment_state', 'partially_refunded')
        ->assertJsonPath('data.4.payment_state', 'awaiting');
    $this->getJson('/api/admin/bookings?stage=to_approve')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reference', $toApprove->reference);
    $this->getJson('/api/admin/bookings?stage=upcoming')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.reference', $upcoming->reference)
        ->assertJsonPath('data.0.payment_state', 'paid')
        ->assertJsonPath('meta.counts.all', 6);
    $this->getJson('/api/admin/bookings?stage=later')->assertJsonValidationErrors('stage');
});

it('exporte la liste filtrée en CSV, sans coordonnées et sans formule exécutable', function () {
    paidBooking($this->apartment, '2026-12-10', '2026-12-12', ['guest_name' => '=HYPERLINK("x")', 'guest_email' => 'secret@example.com']);
    paidBooking($this->apartment, '2026-12-20', '2026-12-22', ['status' => BookingStatus::Cancelled]);

    $response = $this->get('/api/admin/bookings.csv?stage=upcoming')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = (string) $response->getContent();

    expect($csv)->toStartWith("\u{FEFF}Référence;Voyageur;Logement")
        ->toContain("'=HYPERLINK")
        ->toContain('345,00')
        ->not->toContain('secret@example.com')
        ->and(substr_count($csv, "\r\n"))->toBe(2)
        ->and(AuditLog::query()->where('action', AuditAction::BookingsExported->value)->sole()->after)->toBe(['rows' => 1, 'filters' => ['stage' => 'upcoming']]);
});

it('a un libellé d’export pour chaque statut de réservation', function () {
    foreach (BookingStatus::cases() as $status) {
        expect(__('booking.statuses.'.$status->value))->not->toStartWith('booking.statuses.');
    }
    expect(__('booking.statuses.awaiting_approval'))->toBe('À valider')
        ->and(__('booking.statuses.declined'))->toBe('Refusée');
});

it('retrace l’historique de la réservation : paiements, corrections avec leur auteur, séjour à venir', function () {
    $booking = paidBooking($this->apartment, '2026-12-10', '2026-12-12');
    $this->patchJson("/api/admin/bookings/{$booking->reference}", ['housekeeping_notes' => 'Lit bébé'])->assertOk();

    $history = $this->getJson("/api/admin/bookings/{$booking->reference}")->assertOk()->json('data.history');

    expect(array_column($history, 'event'))->toBe(['created', 'paid', 'updated', 'arrival', 'departure'])
        ->and($history[1]['amount'])->toBe(34500)
        ->and($history[2]['by'])->toBe(auth()->user()->name)
        ->and($history[3]['upcoming'])->toBeTrue();
});

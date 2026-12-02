<?php

use App\Enums\ApartmentStatus;
use App\Enums\BlockType;
use App\Enums\BookingStatus;
use App\Models\Amenity;
use App\Models\Apartment;
use App\Models\AuditLog;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\IcalFeed;
use App\Models\RatePeriod;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    Queue::fake();
    $this->actingAs(User::factory()->create());
});

function addPhoto(Apartment $apartment): void
{
    $apartment->addMedia(UploadedFile::fake()->image('salon.jpg', 1200, 800))
        ->toMediaCollection(Apartment::PHOTOS);
}

describe('création et modification', function () {
    it('crée un logement en brouillon avec un slug tiré du nom', function () {
        $amenities = Amenity::factory()->count(2)->create();

        $response = $this->postJson('/api/admin/apartments', apartmentPayload([
            'amenity_ids' => $amenities->pluck('id')->all(),
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.slug', 'le-cocon')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.name.en', 'The Cocoon')
            ->assertJsonPath('data.cleaning_fee', 4500)
            ->assertJsonPath('data.check_in_time', '16:00')
            ->assertJsonCount(2, 'data.amenity_ids');

        // Traduction vide ignorée : l'anglais retombera sur le français.
        expect(Apartment::sole()->getTranslations('description'))->toBe(['fr' => 'Bohème, rotin et lumière.']);
    });

    it('rend le slug unique', function () {
        Apartment::factory()->create(['slug' => 'le-cocon']);

        $this->postJson('/api/admin/apartments', apartmentPayload(['slug' => 'ignore']))->assertJsonPath('data.slug', 'le-cocon-2');
    });

    it('place un nouveau logement en fin de liste', function () {
        Apartment::factory()->create(['position' => 4]);

        $this->postJson('/api/admin/apartments', apartmentPayload())->assertJsonPath('data.position', 5);
    });

    it('valide les champs en français', function () {
        $this->postJson('/api/admin/apartments', apartmentPayload([
            'name' => ['fr' => ''],
            'postal_code' => '72',
            'min_stay' => 5,
            'max_stay' => 3,
            'check_in_time' => '25:00',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['postal_code', 'max_stay', 'check_in_time'])
            ->assertJsonValidationErrors(['name.fr' => 'Le champ nom (français) est obligatoire.']);
    });

    it('modifie un logement sans toucher à son statut ni accepter de slug saisi', function () {
        $apartment = Apartment::factory()->create(['status' => ApartmentStatus::Published, 'name' => ['fr' => 'Le Cocon'], 'slug' => 'le-cocon']);

        $this->putJson("/api/admin/apartments/{$apartment->id}", apartmentPayload([
            'slug' => 'adresse-choisie',
            'capacity' => 6,
            'status' => 'draft',
        ]))
            ->assertOk()
            ->assertJsonPath('data.slug', 'le-cocon')
            ->assertJsonPath('data.capacity', 6)
            ->assertJsonPath('data.status', 'published');
    });

    it('recalcule l’adresse de la page quand le nom français change', function () {
        $apartment = Apartment::factory()->create(['name' => ['fr' => 'Le Cocon'], 'slug' => 'le-cocon']);
        Apartment::factory()->create(['slug' => 'nid-doux']);

        $this->putJson("/api/admin/apartments/{$apartment->id}", apartmentPayload(['name' => ['fr' => 'Nid doux', 'en' => 'Cosy nest']]))
            ->assertJsonPath('data.slug', 'nid-doux-2');

        // Seul le nom anglais change : l'adresse de la page reste la même.
        $this->putJson("/api/admin/apartments/{$apartment->id}", apartmentPayload(['name' => ['fr' => 'Nid doux', 'en' => 'Sweet nest']]))
            ->assertJsonPath('data.slug', 'nid-doux-2');

        // Nom anglais vidé : il est effacé, pas gardé.
        $this->putJson("/api/admin/apartments/{$apartment->id}", apartmentPayload(['name' => ['fr' => 'Nid doux', 'en' => '']]))->assertOk();
        expect($apartment->fresh()->getTranslations('name'))->toBe(['fr' => 'Nid doux']);
    });

    it('liste les logements dans l’ordre, filtrés par statut, avec le prix de la période en cours', function () {
        $draft = Apartment::factory()->draft()->create(['position' => 1]);
        $published = Apartment::factory()->create(['position' => 0]);
        RatePeriod::factory()->for($published)->create([
            'starts_on' => now()->subMonth(), 'ends_on' => now()->addMonth(), 'nightly_price' => 8500,
        ]);

        $this->getJson('/api/admin/apartments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $published->id)
            ->assertJsonPath('data.0.base_price', 8500)
            ->assertJsonPath('data.1.id', $draft->id)
            ->assertJsonPath('data.1.base_price', null);

        $this->getJson('/api/admin/apartments?status=draft')->assertJsonCount(1, 'data');
    });

    it('réordonne les logements', function () {
        [$a, $b] = Apartment::factory()->count(2)->create();

        $this->putJson('/api/admin/apartments/order', ['ids' => [$b->id, $a->id]])->assertNoContent();

        expect($b->fresh()->position)->toBe(0)->and($a->fresh()->position)->toBe(1);
    });
});

describe('publication', function () {
    it('refuse de publier un logement incomplet en listant ce qui manque', function () {
        $apartment = Apartment::factory()->draft()->create(['description' => ['fr' => '']]);

        $this->postJson("/api/admin/apartments/{$apartment->id}/publish")
            ->assertUnprocessable()
            ->assertJsonPath('code', 'apartment_not_publishable')
            ->assertJsonPath('details.missing.*.key', ['description', 'photos', 'rates']);

        expect($apartment->fresh()->status)->toBe(ApartmentStatus::Draft);
    });

    it('publie un logement complet puis le repasse en brouillon', function () {
        $apartment = Apartment::factory()->draft()->create();
        addPhoto($apartment);
        RatePeriod::factory()->for($apartment)->create([
            'starts_on' => now()->addDay(), 'ends_on' => now()->addMonths(3),
        ]);

        $this->postJson("/api/admin/apartments/{$apartment->id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson("/api/admin/apartments/{$apartment->id}/unpublish")->assertOk()->assertJsonPath('data.status', 'draft');

        // Mise en ligne et retrait journalisés.
        expect(AuditLog::query()->orderBy('id')->pluck('action')->map->value->all())->toBe(['apartment.published', 'apartment.unpublished']);
    });

    it('journalise des frais de ménage fixés dès la création', function () {
        $this->postJson('/api/admin/apartments', apartmentPayload())->assertCreated();

        $log = AuditLog::query()->sole();
        expect($log->action->value)->toBe('apartment.price_updated')
            ->and($log->before)->toBe(['cleaning_fee' => 0])
            ->and($log->after)->toBe(['cleaning_fee' => 4500]);
    });

    it('journalise un changement de frais de ménage, pas une modification sans changement de prix', function () {
        $apartment = Apartment::factory()->create(['cleaning_fee' => 4000]);

        $this->putJson("/api/admin/apartments/{$apartment->id}", apartmentPayload(['cleaning_fee' => 9000]))->assertOk();
        $this->putJson("/api/admin/apartments/{$apartment->id}", apartmentPayload(['cleaning_fee' => 9000]))->assertOk();

        $log = AuditLog::query()->sole();
        expect($log->action->value)->toBe('apartment.price_updated')
            ->and($log->before)->toBe(['cleaning_fee' => 4000])
            ->and($log->after)->toBe(['cleaning_fee' => 9000]);
    });

    it('ne compte pas une période tarifaire déjà terminée', function () {
        $apartment = Apartment::factory()->draft()->create();
        addPhoto($apartment);
        RatePeriod::factory()->for($apartment)->create(['starts_on' => '2020-01-01', 'ends_on' => '2020-12-31']);

        $this->postJson("/api/admin/apartments/{$apartment->id}/publish")
            ->assertJsonPath('details.missing.*.key', ['rates']);
    });

    it('refuse de repasser en brouillon un logement qui a un séjour à venir ou en cours', function (array $dates) {
        $apartment = Apartment::factory()->create();
        Booking::factory()->for($apartment)->create([...$dates, 'status' => BookingStatus::Confirmed]);

        $this->postJson("/api/admin/apartments/{$apartment->id}/unpublish")
            ->assertConflict()
            ->assertJsonPath('code', 'apartment_has_upcoming_stays')
            ->assertJsonPath('message', __('apartments.errors.upcoming_stays_unpublish'));

        expect($apartment->fresh()->status)->toBe(ApartmentStatus::Published)
            ->and(AuditLog::query()->count())->toBe(0);
    })->with([
        'à venir' => [fn () => ['arrival' => now()->addDays(3)->toDateString(), 'departure' => now()->addDays(6)->toDateString()]],
        'en cours' => [fn () => ['arrival' => now()->subDay()->toDateString(), 'departure' => now()->addDays(2)->toDateString()]],
    ]);

    it('repasse en brouillon un logement dont les séjours sont passés ou annulés', function () {
        $apartment = Apartment::factory()->create();
        Booking::factory()->for($apartment)->create([
            'arrival' => now()->subDays(5)->toDateString(), 'departure' => now()->toDateString(), 'status' => BookingStatus::Completed,
        ]);
        Booking::factory()->for($apartment)->create(['status' => BookingStatus::Cancelled]);

        $this->postJson("/api/admin/apartments/{$apartment->id}/unpublish")->assertOk()->assertJsonPath('data.status', 'draft');
    });

    it('laisse en brouillon un logement déjà en brouillon, même avec un séjour à venir', function () {
        $apartment = Apartment::factory()->draft()->create();
        Booking::factory()->for($apartment)->create(['status' => BookingStatus::Confirmed]);

        $this->postJson("/api/admin/apartments/{$apartment->id}/unpublish")->assertOk()->assertJsonPath('data.status', 'draft');
    });

    it('compte un séjour Airbnb à venir, pas une date fermée sur Airbnb', function () {
        $apartment = Apartment::factory()->create();
        $feed = IcalFeed::factory()->for($apartment)->create();
        $closure = AvailabilityBlock::factory()->for($apartment)->create([
            'type' => BlockType::Ical, 'ical_feed_id' => $feed->id, 'note' => 'Airbnb (Not available)',
        ]);
        AvailabilityBlock::factory()->for($apartment)->between(now()->addDays(40)->toDateString(), now()->addDays(43)->toDateString())->create([
            'type' => BlockType::Ical, 'ical_feed_id' => $feed->id, 'note' => 'Reserved',
        ]);

        $this->postJson("/api/admin/apartments/{$apartment->id}/unpublish")->assertConflict();
        $this->deleteJson("/api/admin/apartments/{$apartment->id}")->assertConflict();

        // Seule la date fermée reste : le logement peut repasser en brouillon.
        AvailabilityBlock::query()->whereKeyNot($closure->id)->delete();
        $this->postJson("/api/admin/apartments/{$apartment->id}/unpublish")->assertOk();
    });
});

describe('suppression', function () {
    it('supprime un logement sans séjour à venir en gardant son historique', function () {
        $apartment = Apartment::factory()->create(['slug' => 'le-cocon']);
        $past = Booking::factory()->for($apartment)->create([
            'arrival' => now()->subDays(10), 'departure' => now()->subDays(7), 'status' => BookingStatus::Completed,
        ]);

        $feed = IcalFeed::factory()->for($apartment)->create();

        $this->deleteJson("/api/admin/apartments/{$apartment->id}")->assertNoContent();

        $this->assertSoftDeleted($apartment);
        $this->assertModelExists($past);
        // Plus de synchronisation pour un logement supprimé.
        expect($feed->fresh()->is_active)->toBeFalse();
        $this->getJson('/api/admin/apartments')->assertJsonCount(0, 'data');
        $this->getJson("/api/admin/apartments/{$apartment->id}")->assertNotFound();
        // Le slug d'un logement supprimé n'est pas réattribué.
        $this->postJson('/api/admin/apartments', apartmentPayload())->assertJsonPath('data.slug', 'le-cocon-2');
    });

    it('refuse de supprimer un logement qui a un séjour à venir', function () {
        $apartment = Apartment::factory()->create();
        Booking::factory()->for($apartment)->create();

        $this->deleteJson("/api/admin/apartments/{$apartment->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'apartment_has_upcoming_stays');

        $this->assertModelExists($apartment);
    });

    it('ignore les réservations expirées ou annulées', function () {
        $apartment = Apartment::factory()->create();
        Booking::factory()->for($apartment)->create(['status' => BookingStatus::Cancelled]);

        $this->deleteJson("/api/admin/apartments/{$apartment->id}")->assertNoContent();
        $this->assertSoftDeleted($apartment);
    });
});

describe('droits', function () {
    it('refuse le rôle ménage', function () {
        $this->actingAs(User::factory()->housekeeping()->create());

        $this->getJson('/api/admin/apartments')->assertForbidden();
    });

    it('refuse les visiteurs', function () {
        auth()->guard('web')->logout();

        $this->getJson('/api/admin/apartments')->assertUnauthorized();
    });
});

test('la liste donne le nombre de logements par statut et l’occupation du mois des logements publiés', function () {
    Date::setTestNow('2026-11-20 10:00:00');
    $published = Apartment::factory()->create(['status' => ApartmentStatus::Published, 'bedrooms' => 2, 'city' => 'Le Mans']);
    $draft = Apartment::factory()->create(['status' => ApartmentStatus::Draft]);
    // 6 nuits sur 30 en novembre.
    directBooking($published, '2026-11-10', '2026-11-16');

    $this->getJson('/api/admin/apartments')
        ->assertOk()
        ->assertJsonPath('meta.counts', ['all' => 2, 'draft' => 1, 'published' => 1])
        ->assertJsonPath("meta.occupancy.{$published->id}", 20)
        ->assertJsonPath("meta.occupancy.{$draft->id}", null)
        ->assertJsonPath('data.0.bedrooms', 2)
        ->assertJsonPath('data.0.city', 'Le Mans');
});

test('la liste donne la période de prix en cours de chaque logement et ses frais de ménage', function () {
    Date::setTestNow('2026-11-20 10:00:00');
    $apartment = Apartment::factory()->create(['cleaning_fee' => 4000]);
    RatePeriod::factory()->for($apartment)->create(['label' => 'Hiver', 'starts_on' => '2026-11-01', 'ends_on' => '2027-02-28', 'nightly_price' => 9500, 'weekend_supplement' => 1500, 'min_stay' => 2]);

    $this->getJson('/api/admin/apartments')
        ->assertJsonPath('data.0.cleaning_fee', 4000)
        ->assertJsonPath('data.0.current_rate.label', 'Hiver')
        ->assertJsonPath('data.0.current_rate.nightly_price', 9500)
        ->assertJsonPath('data.0.current_rate.weekend_supplement', 1500);
});

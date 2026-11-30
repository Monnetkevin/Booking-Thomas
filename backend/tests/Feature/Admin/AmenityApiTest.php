<?php

use App\Models\Amenity;
use App\Models\Apartment;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('crée un équipement avec une clé tirée du libellé français, puis le renomme sans changer la clé', function () {
    Amenity::factory()->create(['key' => 'jacuzzi_prive']);

    $id = $this->postJson('/api/admin/amenities', ['label_fr' => ' Jacuzzi privé ', 'label_en' => ''])->assertCreated()
        ->assertJsonPath('data.key', 'jacuzzi_prive_2')
        ->assertJsonPath('data.label', ['fr' => 'Jacuzzi privé'])
        ->assertJsonPath('data.apartments_count', 0)
        ->json('data.id');

    $this->putJson("/api/admin/amenities/$id", ['label_fr' => 'Spa privatif', 'label_en' => 'Private spa'])->assertOk()
        ->assertJsonPath('data.key', 'jacuzzi_prive_2')
        ->assertJsonPath('data.label', ['fr' => 'Spa privatif', 'en' => 'Private spa']);

    // Anglais effacé : il disparaît, le site retombe sur le français.
    $this->putJson("/api/admin/amenities/$id", ['label_fr' => 'Spa privatif', 'label_en' => ''])->assertOk()
        ->assertJsonPath('data.label', ['fr' => 'Spa privatif']);
    expect(Amenity::find($id)->getTranslations('label'))->toBe(['fr' => 'Spa privatif']);
});

it('valide le libellé français', function () {
    $this->postJson('/api/admin/amenities', ['label_fr' => ' ', 'label_en' => str_repeat('a', 81)])
        ->assertJsonValidationErrors(['label_fr', 'label_en']);
});

it('liste le nombre de logements qui cochent chaque équipement', function () {
    $wifi = Amenity::factory()->create();
    Apartment::factory()->count(2)->create()->each(fn (Apartment $apartment) => $apartment->amenities()->attach($wifi));
    Apartment::factory()->create()->amenities()->attach($wifi);
    Apartment::query()->latest('id')->first()->delete();

    $this->getJson('/api/admin/amenities')->assertOk()->assertJsonPath('data.0.apartments_count', 2);
});

it('supprime un équipement que personne ne coche, refuse sinon', function () {
    $free = Amenity::factory()->create();
    $used = Amenity::factory()->create();
    Apartment::factory()->create()->amenities()->attach($used);

    $this->deleteJson("/api/admin/amenities/$free->id")->assertNoContent();
    $this->deleteJson("/api/admin/amenities/$used->id")->assertStatus(409)
        ->assertJsonPath('code', 'amenity_in_use')
        ->assertJsonPath('details.apartments', 1);

    expect(Amenity::query()->pluck('id')->all())->toBe([$used->id]);
});

it('réserve la gestion des équipements à l’administrateur', function () {
    $amenity = Amenity::factory()->create();
    $this->actingAs(User::factory()->housekeeping()->create());

    $this->postJson('/api/admin/amenities', ['label_fr' => 'Piscine'])->assertForbidden();
    $this->putJson("/api/admin/amenities/$amenity->id", ['label_fr' => 'Piscine'])->assertForbidden();
    $this->deleteJson("/api/admin/amenities/$amenity->id")->assertForbidden();
});

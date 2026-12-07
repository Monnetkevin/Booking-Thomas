<?php

use App\Mail\AccountPasswordLink;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost:5173']]);
    $this->withHeader('Origin', 'http://localhost:5173');
    Mail::fake();
    $this->superAdmin = User::factory()->superAdmin()->create(['name' => 'Kevin']);
    $this->admin = User::factory()->create(['name' => 'Thomas']);
});

it('liste au super admin les admins (qu’il gère) puis le ménage (2FA seulement), sans lui-même', function () {
    User::factory()->housekeeping()->create(['name' => 'Alice']);

    $this->actingAs($this->superAdmin)->getJson('/api/superadmin/users')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0', fn (array $user) => $user['name'] === 'Thomas' && $user['can_manage'] === true && $user['two_factor_enabled'] === true)
        ->assertJsonPath('data.1', fn (array $user) => $user['name'] === 'Alice' && $user['can_manage'] === false && $user['can_reset_two_factor'] === true);
});

it('laisse le super admin inviter un admin, puis désactiver et réactiver le seul admin', function () {
    $this->actingAs($this->superAdmin)->postJson('/api/superadmin/users', ['name' => 'Nouvel admin', 'email' => 'nouvel@example.com'])
        ->assertCreated()
        ->assertJsonPath('data.role', 'admin');
    Mail::assertQueued(AccountPasswordLink::class, fn (AccountPasswordLink $mail) => $mail->hasTo('nouvel@example.com') && $mail->invitation);

    $this->patchJson("/api/superadmin/users/{$this->admin->id}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    $this->patchJson("/api/superadmin/users/{$this->admin->id}", ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
    $this->postJson("/api/superadmin/users/{$this->admin->id}/password-reset")->assertNoContent();
});

it('ne laisse le super admin toucher ni au ménage, ni à son compte, ni créer un autre super admin', function () {
    $cleaner = User::factory()->housekeeping()->create();
    $this->actingAs($this->superAdmin);

    $this->patchJson("/api/superadmin/users/{$cleaner->id}", ['is_active' => false])->assertForbidden();
    $this->patchJson("/api/superadmin/users/{$this->superAdmin->id}", ['is_active' => false])->assertForbidden();
    $this->postJson('/api/superadmin/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'superadmin'])->assertJsonValidationErrors('role');
    $this->postJson('/api/superadmin/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'housekeeping'])->assertJsonValidationErrors('role');
});

it('ne donne au super admin aucun accès aux données du site', function () {
    $this->actingAs($this->superAdmin);

    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.role', 'superadmin');
    foreach (['/api/admin/apartments', '/api/admin/bookings', '/api/admin/users', '/api/admin/settings', '/api/admin/notifications', '/api/admin/cleaning-schedule'] as $url) {
        $this->getJson($url)->assertForbidden();
    }
});

it('réserve l’espace sécurité au super admin', function () {
    foreach ([$this->admin, User::factory()->housekeeping()->create()] as $user) {
        $this->actingAs($user);
        $this->getJson('/api/superadmin/users')->assertForbidden();
        $this->getJson('/api/superadmin/audit-logs')->assertForbidden();
        $this->getJson('/api/superadmin/errors')->assertForbidden();
    }

    $this->superAdmin->update(['is_active' => false]);
    $this->actingAs($this->superAdmin->fresh())->getJson('/api/superadmin/users')->assertUnauthorized();
});

it('crée le super admin en ligne de commande, une seule fois', function () {
    $this->superAdmin->delete();

    $this->artisan('users:create-superadmin', ['email' => ' Kevin@Example.com '])->assertSuccessful();
    $created = User::query()->where('email', 'kevin@example.com')->sole();
    expect($created->role->value)->toBe('superadmin');
    Mail::assertQueued(AccountPasswordLink::class, fn (AccountPasswordLink $mail) => $mail->hasTo('kevin@example.com') && $mail->invitation);

    $this->artisan('users:create-superadmin', ['email' => 'autre@example.com'])->assertFailed();
    $this->artisan('users:create-superadmin', ['email' => 'pas-une-adresse'])->assertFailed();
    expect(User::query()->where('role', 'superadmin')->count())->toBe(1);
});

it('renvoie un lien au super admin existant quand la commande est relancée avec son adresse', function () {
    $this->superAdmin->update(['email' => 'kevin@example.com']);

    $this->artisan('users:create-superadmin', ['email' => 'KEVIN@example.com'])->assertSuccessful();

    Mail::assertQueued(AccountPasswordLink::class, fn (AccountPasswordLink $mail) => $mail->hasTo('kevin@example.com') && ! $mail->invitation);
    expect(User::query()->where('role', 'superadmin')->count())->toBe(1);
    $this->artisan('users:create-superadmin', ['email' => $this->admin->email])->assertFailed();

    // Désactivé : message d'erreur, pas de trace.
    $this->superAdmin->update(['is_active' => false]);
    $this->artisan('users:create-superadmin', ['email' => 'kevin@example.com'])->assertFailed();
});

it('refuse un second super admin jusque dans la base', function () {
    User::factory()->superAdmin()->create();
})->throws(QueryException::class);

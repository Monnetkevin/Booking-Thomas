<?php

use App\Models\User;
use App\Services\Security\HumanVerifier;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // Requêtes « venant de la SPA » : Sanctum active alors la session et le cookie.
    config(['sanctum.stateful' => ['localhost:5173']]);
    $this->withHeader('Origin', 'http://localhost:5173');

    $this->admin = User::factory()->withoutTwoFactor()->create([
        'email' => 'hote@example.com',
        'password' => 'un-mot-de-passe-solide',
    ]);
});

it('connecte un administrateur et renvoie son profil', function () {
    $this->postJson('/api/auth/login', [
        'email' => 'HOTE@example.com',
        'password' => 'un-mot-de-passe-solide',
    ])
        ->assertOk()
        ->assertJsonPath('data.email', 'hote@example.com')
        ->assertJsonPath('data.role', 'admin')
        ->assertJsonMissingPath('data.password');

    $this->assertAuthenticatedAs($this->admin, 'web');
    $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.id', $this->admin->id);
});

it('refuse un mauvais mot de passe sans dire si le compte existe', function (string $email) {
    $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'faux-mot-de-passe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => __('auth.failed')]);

    $this->assertGuest('web');
})->with(['hote@example.com', 'inconnu@example.com']);

it('enregistre les e-mails en minuscules', function () {
    $user = User::factory()->withoutTwoFactor()->create(['email' => '  Thomas@Example.COM ', 'password' => 'un-mot-de-passe-solide']);

    expect($user->email)->toBe('thomas@example.com');
    $this->postJson('/api/auth/login', ['email' => 'thomas@example.com', 'password' => 'un-mot-de-passe-solide'])->assertOk();
});

it('refuse un compte désactivé', function () {
    $this->admin->update(['is_active' => false]);

    $this->postJson('/api/auth/login', ['email' => 'hote@example.com', 'password' => 'un-mot-de-passe-solide'])
        ->assertUnprocessable();
});

it('bloque après 5 tentatives échouées', function () {
    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/auth/login', ['email' => 'hote@example.com', 'password' => 'faux']);
    }

    $this->postJson('/api/auth/login', ['email' => 'hote@example.com', 'password' => 'un-mot-de-passe-solide'])
        ->assertStatus(429);
});

it('exige le défi anti-robot après 3 échecs depuis la même adresse IP', function () {
    // Seul le jeton « humain » passe le défi.
    $this->app->instance(HumanVerifier::class, new class implements HumanVerifier
    {
        public function verify(?string $token, ?string $ip): bool
        {
            return $token === 'humain';
        }
    });
    foreach (['a@example.com', 'b@example.com'] as $email) {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'faux'])->assertUnprocessable()
            ->assertJsonValidationErrors('email')->assertJsonMissingValidationErrors('captcha');
    }
    // Le 3e échec annonce le défi : le formulaire l'affiche sans attendre un refus de plus.
    $this->postJson('/api/auth/login', ['email' => 'c@example.com', 'password' => 'faux'])->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'captcha']);

    $credentials = ['email' => 'hote@example.com', 'password' => 'un-mot-de-passe-solide'];
    $this->postJson('/api/auth/login', $credentials)->assertUnprocessable()->assertJsonPath('code', 'captcha_required');
    $this->postJson('/api/auth/login', [...$credentials, 'captcha_token' => 'robot'])->assertJsonPath('code', 'captcha_required');
    $this->postJson('/api/auth/login', [...$credentials, 'captcha_token' => 'humain'])->assertOk();
    // Une connexion réussie ne remet pas le compteur de l'adresse à zéro.
    $this->postJson('/api/auth/login', $credentials)->assertJsonPath('code', 'captcha_required');
    // Une autre adresse IP n'est pas concernée (withServerVariables vaut pour la suite du test).
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.9.9'])->postJson('/api/auth/login', $credentials)->assertOk();
});

it('bloque un compte après 20 échecs, même depuis des adresses IP différentes', function () {
    foreach (range(1, 20) as $attempt) {
        // 4 essais par adresse : la limite par adresse (5) n'est jamais atteinte.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.intdiv($attempt, 4)])
            ->postJson('/api/auth/login', ['email' => 'hote@example.com', 'password' => 'faux'])
            ->assertStatus(422);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->postJson('/api/auth/login', ['email' => 'hote@example.com', 'password' => 'un-mot-de-passe-solide'])
        ->assertStatus(429);
});

it('déconnecte et invalide la session', function () {
    $this->actingAs($this->admin, 'web');

    $this->postJson('/api/auth/logout')->assertNoContent();

    $this->assertGuest('web');
});

it('répond 401 aux visiteurs non connectés', function () {
    $this->getJson('/api/auth/me')->assertUnauthorized();
});

describe('rôles', function () {
    beforeEach(function () {
        Route::middleware(['api', 'auth:sanctum', 'role:admin'])->get('/api/admin/_test', fn () => 'ok');
    });

    it('ouvre le back-office aux administrateurs', function () {
        $this->actingAs($this->admin)->getJson('/api/admin/_test')->assertOk();
    });

    it('le ferme au rôle ménage (403)', function () {
        $this->actingAs(User::factory()->housekeeping()->create())->getJson('/api/admin/_test')->assertForbidden();
    });

    it('déconnecte un compte désactivé pendant sa session (401)', function () {
        $this->admin->update(['is_active' => false]);

        $this->actingAs($this->admin)->getJson('/api/admin/_test')->assertUnauthorized();
    });

    it('donne au rôle ménage accès à son profil', function () {
        $this->actingAs(User::factory()->housekeeping()->create())
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', 'housekeeping');
    });
});

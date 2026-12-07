<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Security\DeviceService;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost:5173']]);
    $this->withHeader('Origin', 'http://localhost:5173');
    Date::setTestNow('2026-12-05 10:00:00');
});

/** Code de l'application pour ce secret, au pas de temps donné (décalage en pas de 30 s). */
function totp(string $secret = UserFactory::TWO_FACTOR_SECRET, int $offset = 0): string
{
    $google2fa = new Google2FA;

    return $google2fa->oathTotp($secret, $google2fa->getTimestamp() + $offset);
}

/** Nouvelle « requête du navigateur » : le compte est relu depuis la session. */
function nextRequest(): void
{
    app('auth')->forgetGuards();
}

function login(string $email, string $password = 'password', bool $remember = false): TestResponse
{
    return test()->postJson('/api/auth/login', ['email' => $email, 'password' => $password, 'remember' => $remember]);
}

describe('activation', function () {
    beforeEach(fn () => $this->admin = User::factory()->withoutTwoFactor()->create());

    it('ferme l’administration à un admin sans double authentification, sauf l’activation', function () {
        login($this->admin->email)->assertOk()->assertJsonPath('data.two_factor_setup_required', true);
        nextRequest();

        $this->getJson('/api/admin/apartments')->assertForbidden()->assertJsonPath('code', 'two_factor_setup_required');
        $this->getJson('/api/auth/me')->assertOk();
        $this->postJson('/api/auth/me/two-factor', ['password' => 'password'])->assertOk();
    });

    it('active la double authentification au premier code juste et donne 8 codes de secours', function () {
        $this->admin->forceFill(['remember_token' => 'ancien'])->save();
        $this->actingAs($this->admin);
        // Mot de passe exigé : une session volée ne suffit pas pour enrôler son application.
        $this->postJson('/api/auth/me/two-factor', ['password' => 'faux'])->assertJsonValidationErrors('password');
        $setup = $this->postJson('/api/auth/me/two-factor', ['password' => 'password'])->assertOk()
            ->assertJsonPath('data.uri', fn (string $uri) => str_starts_with($uri, 'otpauth://totp/'))
            ->assertJsonPath('data.qr_svg', fn (string $svg) => str_contains($svg, '<svg'))
            ->json('data');

        $this->postJson('/api/auth/me/two-factor/confirm', ['code' => '000000'])->assertJsonValidationErrors('code');
        $codes = $this->postJson('/api/auth/me/two-factor/confirm', ['code' => totp($setup['secret'])])->assertOk()->json('data.recovery_codes');

        expect($codes)->toHaveCount(8)
            ->and($this->admin->fresh()->hasTwoFactor())->toBeTrue()
            // Les cookies « se souvenir de moi » d'avant l'activation ne reconnectent plus sans code.
            ->and($this->admin->fresh()->remember_token)->not->toBe('ancien')
            ->and($this->admin->fresh()->getRawOriginal('two_factor_secret'))->not->toContain($setup['secret'])
            ->and(AuditLog::query()->where('action', 'user.two_factor_enabled')->count())->toBe(1);
        $this->getJson('/api/admin/apartments')->assertOk();
        $this->postJson('/api/auth/me/two-factor', ['password' => 'password'])->assertStatus(409)->assertJsonPath('code', 'two_factor_already_enabled');
    });

    it('bloque l’activation après 5 mots de passe faux (session volée)', function () {
        $this->actingAs($this->admin);
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/auth/me/two-factor', ['password' => 'faux'])->assertJsonValidationErrors('password');
        }

        $this->postJson('/api/auth/me/two-factor', ['password' => 'password'])->assertStatus(429)->assertJsonValidationErrors('password');
    });

    it('laisse la double authentification facultative au ménage', function () {
        $this->actingAs(User::factory()->housekeeping()->withoutTwoFactor()->create())->getJson('/api/admin/cleaning-schedule')->assertOk();
    });

    it('n’offre aucune route pour désactiver sa propre double authentification', function () {
        $this->actingAs(User::factory()->create())->deleteJson('/api/auth/me/two-factor')->assertStatus(405);
    });
});

describe('connexion', function () {
    beforeEach(fn () => $this->admin = User::factory()->create());

    it('demande le code après le mot de passe, sans ouvrir la session avant', function () {
        login($this->admin->email)->assertStatus(202)
            ->assertJsonPath('code', 'two_factor_required')
            ->assertJsonPath('remember_device_allowed', true);
        nextRequest();
        $this->getJson('/api/auth/me')->assertUnauthorized();

        $this->postJson('/api/auth/two-factor', ['code' => '000000'])->assertJsonValidationErrors('code');
        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertOk()->assertJsonPath('data.email', $this->admin->email);
        nextRequest();
        $this->getJson('/api/auth/me')->assertOk();
    });

    it('refuse un code déjà utilisé', function () {
        $code = totp();
        login($this->admin->email);
        $this->postJson('/api/auth/two-factor', ['code' => $code])->assertOk();
        $this->postJson('/api/auth/logout');
        nextRequest();

        login($this->admin->email)->assertStatus(202);
        $this->postJson('/api/auth/two-factor', ['code' => $code])->assertJsonValidationErrors('code');
    });

    it('accepte un code de secours une seule fois', function () {
        login($this->admin->email);
        $this->postJson('/api/auth/two-factor', ['code' => 'aaaaa-bbbbb'])->assertOk();
        expect($this->admin->fresh()->two_factor_recovery_codes)->toBe([]);
    });

    it('exige un mot de passe vérifié depuis moins de 5 minutes', function () {
        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertUnprocessable()->assertJsonPath('code', 'two_factor_session_expired');

        login($this->admin->email);
        Date::setTestNow(now()->addMinutes(6));
        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertJsonPath('code', 'two_factor_session_expired');
    });

    it('annule la connexion en attente quand un autre compte se connecte sur le même navigateur', function () {
        login($this->admin->email)->assertStatus(202);
        $cleaner = User::factory()->housekeeping()->withoutTwoFactor()->create();
        login($cleaner->email)->assertOk();

        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertJsonPath('code', 'two_factor_session_expired');
    });

    it('accepte le code tel que l’application l’affiche, avec une espace', function () {
        login($this->admin->email);
        $code = totp();

        $this->postJson('/api/auth/two-factor', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertOk();
    });

    it('bloque après 5 codes faux', function () {
        login($this->admin->email);
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/auth/two-factor', ['code' => '000000'])->assertUnprocessable();
        }
        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertStatus(429);

        // Blocage de 15 minutes, pas d'une seule.
        Date::setTestNow(now()->addMinutes(5));
        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertStatus(429);
    });

    it('oublie les codes faux de l’activation une fois celle-ci réussie', function () {
        $user = User::factory()->withoutTwoFactor()->create();
        $this->actingAs($user);
        $secret = $this->postJson('/api/auth/me/two-factor', ['password' => 'password'])->json('data.secret');
        foreach (range(1, 4) as $attempt) {
            $this->postJson('/api/auth/me/two-factor/confirm', ['code' => '000000'])->assertUnprocessable();
        }
        $this->postJson('/api/auth/me/two-factor/confirm', ['code' => totp($secret)])->assertOk();

        expect(RateLimiter::attempts('double-authentification|'.$user->id))->toBe(0);
    });

    it('ne bloque pas la connexion après des mots de passe faux dans les formulaires de la 2FA', function () {
        $admin = User::factory()->create();
        $this->actingAs($admin);
        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/auth/me/two-factor/recovery-codes', ['password' => 'faux'])->assertJsonValidationErrors('password');
        }
        $this->postJson('/api/auth/me/two-factor/recovery-codes', ['password' => 'password'])->assertStatus(429);
        $this->postJson('/api/auth/logout');
        $this->app['auth']->forgetGuards();

        login($admin->email)->assertStatus(202);
        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertOk();
    });

    it('refuse un compte désactivé, ou dont le mot de passe a changé, entre le mot de passe et le code', function (array $change) {
        login($this->admin->email);
        $this->admin->update($change);

        $this->postJson('/api/auth/two-factor', ['code' => totp()])->assertJsonValidationErrors('code');
        $this->assertGuest('web');
    })->with([
        'désactivé' => [['is_active' => false]],
        'mot de passe changé' => [['password' => 'Nouveau-mot-de-passe-2026']],
    ]);

    it('se souvient de l’appareil 30 jours, jusqu’au changement de mot de passe', function () {
        login($this->admin->email);
        $response = $this->postJson('/api/auth/two-factor', ['code' => totp(), 'remember_device' => true])->assertOk()
            ->assertCookie(DeviceService::COOKIE);
        $token = $response->getCookie(DeviceService::COOKIE)->getValue();
        expect(UserDevice::query()->sole())->token_hash->toBe(hash('sha256', $token))->isTrusted()->toBeTrue();
        $this->postJson('/api/auth/logout');
        nextRequest();

        $this->withCredentials()->withCookie(DeviceService::COOKIE, $token);
        login($this->admin->email)->assertOk();
        $this->postJson('/api/auth/logout');
        nextRequest();

        Date::setTestNow(now()->addDays(31));
        login($this->admin->email)->assertStatus(202);
        Date::setTestNow('2026-12-05 10:00:00');

        $this->postJson('/api/auth/password', ['email' => $this->admin->email, 'token' => Password::broker()->createToken($this->admin), 'password' => 'Nouveau-2026-mdp', 'password_confirmation' => 'Nouveau-2026-mdp'])->assertNoContent();
        // Confiance retirée, l'appareil reste connu (pas d'alerte à la prochaine connexion).
        expect(UserDevice::query()->sole()->isTrusted())->toBeFalse();
        login($this->admin->email, 'Nouveau-2026-mdp')->assertStatus(202);
    });

    it('choisit lui-même le jeton de l’appareil de confiance, jamais celui du navigateur', function () {
        $planted = str_repeat('k', 64);
        $this->withCredentials()->withCookie(DeviceService::COOKIE, $planted);
        login($this->admin->email);

        $token = $this->postJson('/api/auth/two-factor', ['code' => totp(), 'remember_device' => true])->assertOk()->getCookie(DeviceService::COOKIE)->getValue();

        expect($token)->not->toBe($planted)
            ->and(UserDevice::query()->sole())->token_hash->toBe(hash('sha256', $token))->isTrusted()->toBeTrue();
    });

    it('garde l’appareil connu des autres comptes du même navigateur quand il devient de confiance', function () {
        $shared = str_repeat('s', 64);
        $cleaner = User::factory()->housekeeping()->create();
        UserDevice::query()->create(['user_id' => $cleaner->id, 'token_hash' => hash('sha256', $shared), 'last_used_at' => now(), 'trusted_until' => now()->addDays(10)]);
        $this->withCredentials()->withCookie(DeviceService::COOKIE, $shared);
        login($this->admin->email);

        $token = $this->postJson('/api/auth/two-factor', ['code' => totp(), 'remember_device' => true])->assertOk()->getCookie(DeviceService::COOKIE)->getValue();

        expect(UserDevice::query()->where('user_id', $cleaner->id)->sole())->token_hash->toBe(hash('sha256', $token))->isTrusted()->toBeTrue()
            ->and(UserDevice::query()->where('user_id', $this->admin->id)->sole())->token_hash->toBe(hash('sha256', $token));
    });

    it('ne se souvient jamais de l’appareil du super admin', function () {
        $superAdmin = User::factory()->superAdmin()->create();

        login($superAdmin->email, remember: true)->assertStatus(202)->assertJsonPath('remember_device_allowed', false);
        $this->postJson('/api/auth/two-factor', ['code' => totp(), 'remember_device' => true])->assertOk()
            ->assertCookieMissing(auth()->guard('web')->getRecallerName());
        expect(UserDevice::query()->sole()->isTrusted())->toBeFalse();
    });
});

describe('codes de secours et réinitialisation', function () {
    it('renouvelle les codes de secours avec le mot de passe', function () {
        $this->actingAs($admin = User::factory()->create());

        $this->postJson('/api/auth/me/two-factor/recovery-codes', ['password' => 'faux'])->assertJsonValidationErrors('password');
        $codes = $this->postJson('/api/auth/me/two-factor/recovery-codes', ['password' => 'password'])->assertOk()->json('data.recovery_codes');

        expect($codes)->toHaveCount(8)->and($admin->fresh()->two_factor_recovery_codes)->toBe($codes);
    });

    it('laisse le super admin seul réinitialiser la double authentification d’un admin ou du ménage', function () {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->create();
        $cleaner = User::factory()->housekeeping()->create();
        UserDevice::query()->create(['user_id' => $admin->id, 'token_hash' => str_repeat('a', 64), 'last_used_at' => now(), 'trusted_until' => now()->addDay()]);
        $admin->forceFill(['remember_token' => 'ancien'])->save();

        $this->actingAs($admin)->deleteJson("/api/superadmin/users/{$cleaner->id}/two-factor")->assertForbidden();
        $this->actingAs($superAdmin)->deleteJson("/api/superadmin/users/{$superAdmin->id}/two-factor")->assertForbidden();
        $this->deleteJson("/api/superadmin/users/{$admin->id}/two-factor")->assertNoContent();
        $this->deleteJson("/api/superadmin/users/{$cleaner->id}/two-factor")->assertNoContent();

        expect($admin->fresh()->hasTwoFactor())->toBeFalse()
            ->and($admin->fresh()->two_factor_secret)->toBeNull()
            ->and($admin->fresh()->remember_token)->not->toBe('ancien')
            ->and($cleaner->fresh()->hasTwoFactor())->toBeFalse()
            ->and(UserDevice::query()->sole()->isTrusted())->toBeFalse()
            ->and(AuditLog::query()->where('action', 'user.two_factor_reset')->count())->toBe(2);
        $this->actingAs($admin->fresh())->getJson('/api/admin/apartments')->assertJsonPath('code', 'two_factor_setup_required');
    });

    it('réinitialise en ligne de commande, en secours', function () {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->artisan('users:reset-two-factor', ['email' => $superAdmin->email])->assertSuccessful();
        $this->artisan('users:reset-two-factor', ['email' => 'inconnu@example.com'])->assertFailed();

        expect($superAdmin->fresh()->hasTwoFactor())->toBeFalse();
    });
});

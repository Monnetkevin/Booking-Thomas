<?php

use App\Models\User;
use App\Repositories\Contracts\SecurityLogRepositoryInterface;
use App\Repositories\Logs\DailyJsonLog;
use App\Repositories\Logs\SecurityLogRepository;
use App\Services\Security\HumanVerifier;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost:5173']]);
    $this->withHeader('Origin', 'http://localhost:5173')
        ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0');
    $this->directory = storage_path('framework/testing/securite-'.uniqid());
    File::ensureDirectoryExists($this->directory);
    $path = $this->directory.'/security.log';
    $this->app->instance(SecurityLogRepositoryInterface::class, new SecurityLogRepository(
        Log::build(['driver' => 'daily', 'path' => $path, 'level' => 'info', 'formatter' => JsonFormatter::class]),
        new DailyJsonLog($path),
    ));
    $this->superAdmin = User::factory()->superAdmin()->create();
});

afterEach(fn () => File::deleteDirectory($this->directory));

it('note échecs, blocages, codes faux et réinitialisations, et les montre au super admin', function () {
    $admin = User::factory()->create(['email' => 'hote@example.com']);
    // 5 échecs puis 3 requêtes bloquées : le blocage n'est noté qu'une fois.
    foreach (range(1, 8) as $attempt) {
        $this->postJson('/api/auth/login', ['email' => 'inconnu@example.com', 'password' => 'faux']);
    }
    $this->postJson('/api/auth/login', ['email' => 'hote@example.com', 'password' => 'password'])->assertStatus(202);
    $this->postJson('/api/auth/two-factor', ['code' => '000000'])->assertUnprocessable();
    $this->actingAs($this->superAdmin)->deleteJson("/api/superadmin/users/{$admin->id}/two-factor")->assertNoContent();

    $events = $this->getJson('/api/superadmin/security-events')->assertOk()->json('data');

    expect(array_column($events, 'event'))->toBe(['two_factor_reset', 'two_factor_failed', 'login_throttled', ...array_fill(0, 5, 'login_failed')])
        ->and($events[1])->toMatchArray(['email' => 'hote@example.com', 'ip' => '127.0.0.1', 'device' => 'Firefox sur Windows'])
        ->and($events[2]['email'])->toBe('inconnu@example.com')
        // Réinitialisation faite par le super admin : ni son adresse ni son navigateur.
        ->and($events[0])->toMatchArray(['email' => 'hote@example.com', 'ip' => null, 'device' => null]);
});

it('note les tentatives refusées faute de captcha, et borne la longueur du navigateur', function () {
    $this->app->instance(HumanVerifier::class, new class implements HumanVerifier
    {
        public function verify(?string $token, ?string $ip): bool
        {
            return false;
        }
    });
    foreach (['a@example.com', 'b@example.com', 'c@example.com'] as $email) {
        $this->postJson('/api/auth/login', ['email' => $email, 'password' => 'faux']);
    }
    $this->withHeader('User-Agent', str_repeat('x', 300_000))
        ->postJson('/api/auth/login', ['email' => 'd@example.com', 'password' => 'faux'])->assertJsonPath('code', 'captcha_required');

    $events = $this->actingAs($this->superAdmin)->getJson('/api/superadmin/security-events')->assertOk()->json('data');

    expect($events)->toHaveCount(4)
        ->and($events[0])->toMatchArray(['event' => 'login_throttled', 'email' => 'd@example.com']);
});

it('ferme le journal de sécurité à l’administrateur', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/superadmin/security-events')->assertForbidden();
});

it('n’écrit rien pour une connexion réussie', function () {
    $user = User::factory()->withoutTwoFactor()->create();
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

    $this->actingAs($this->superAdmin)->getJson('/api/superadmin/security-events')->assertOk()->assertJsonCount(0, 'data');
});

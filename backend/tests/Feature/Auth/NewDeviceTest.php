<?php

use App\Events\NewDeviceLogin;
use App\Mail\NewDeviceLoginMail;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\Security\DeviceService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;

const NAVIGATEUR = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0';

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost:5173']]);
    $this->withHeader('Origin', 'http://localhost:5173')->withHeader('User-Agent', NAVIGATEUR);
    Mail::fake();
    $this->admin = User::factory()->create(['name' => 'Thomas']);
    $this->cleaner = User::factory()->housekeeping()->withoutTwoFactor()->create(['name' => 'Alice', 'password' => 'Menage-2026-ok']);
});

/** Connexion du compte ménage, avec le cookie d'appareil s'il est donné ; renvoie le cookie reçu. */
function connect(User $user, ?string $device = null): string
{
    if ($device !== null) {
        test()->withCredentials()->withCookie(DeviceService::COOKIE, $device);
    }
    $token = test()->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'Menage-2026-ok'])
        ->assertOk()->assertCookie(DeviceService::COOKIE)->getCookie(DeviceService::COOKIE)->getValue();
    test()->postJson('/api/auth/logout');
    app('auth')->forgetGuards();

    return $token;
}

it('reconnaît l’appareil par son cookie, sans alerte à la toute première connexion', function () {
    $device = connect($this->cleaner);
    expect(connect($this->cleaner, $device))->toBe($device);

    Mail::assertNothingQueued();
    expect(UserDevice::query()->sole())->token_hash->toBe(hash('sha256', $device))->user_agent->toBe(NAVIGATEUR);
});

it('alerte par e-mail le compte connecté depuis un appareil inconnu, et l’admin pour un compte ménage', function () {
    connect($this->cleaner);
    connect($this->cleaner, str_repeat('b', 64));

    Mail::assertQueued(NewDeviceLoginMail::class, fn (NewDeviceLoginMail $mail) => $mail->hasTo($this->cleaner->email)
        && str_contains($mail->render(), 'Firefox sur Windows')
        && str_contains($mail->render(), '127.0.0.1'));
    $notification = Notification::query()->where('notifiable_id', $this->admin->id)->sole();
    expect($notification->type->value)->toBe('new_device_login')
        ->and($notification->data['title'])->toBe('Connexion de Alice depuis un nouvel appareil');
});

it('alerte encore après la purge des appareils d’un compte inutilisé', function () {
    $this->cleaner->forceFill(['last_login_at' => now()->subYears(2)])->save();

    connect($this->cleaner);

    Mail::assertQueued(NewDeviceLoginMail::class, 1);
});

it('ouvre la session même si l’alerte échoue (file d’attente indisponible)', function () {
    Exceptions::fake();
    Event::listen(NewDeviceLogin::class, fn () => throw new RuntimeException('file indisponible'));
    connect($this->cleaner);

    connect($this->cleaner, str_repeat('d', 64));

    Exceptions::assertReported(RuntimeException::class);
    expect(UserDevice::query()->where('token_hash', hash('sha256', str_repeat('d', 64)))->exists())->toBeTrue();
});

it('n’informe pas l’admin des nouveaux appareils des autres admins', function () {
    $other = User::factory()->withoutTwoFactor()->create(['password' => 'Menage-2026-ok']);
    connect($other);
    connect($other, str_repeat('c', 64));

    Mail::assertQueued(NewDeviceLoginMail::class, 1);
    expect(Notification::query()->count())->toBe(0);
});

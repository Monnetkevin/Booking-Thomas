<?php

use App\Models\User;
use App\Repositories\Contracts\ApplicationErrorRepositoryInterface;
use App\Repositories\Logs\ApplicationErrorRepository;
use App\Repositories\Logs\DailyJsonLog;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    Date::setTestNow('2026-12-05 12:00:00');
    $this->directory = storage_path('framework/testing/erreurs-'.uniqid());
    File::ensureDirectoryExists($this->directory);
    $this->app->instance(ApplicationErrorRepositoryInterface::class, new ApplicationErrorRepository(new DailyJsonLog($this->directory.'/errors.log')));
    $this->superAdmin = User::factory()->superAdmin()->create();
});

afterEach(fn () => File::deleteDirectory($this->directory));

/** Ligne écrite par le canal « errors » (JsonFormatter de Monolog). */
function errorLine(string $datetime, string $message, array $context = []): string
{
    return json_encode(['message' => $message, 'context' => $context, 'level' => 400, 'level_name' => 'ERROR', 'channel' => 'local', 'datetime' => $datetime, 'extra' => []])."\n";
}

it('montre les erreurs récentes, la plus récente d’abord, sans le contexte de la requête', function () {
    File::put($this->directory.'/errors-2026-12-04.log', errorLine('2026-12-04T09:00:00+00:00', 'Ancienne'));
    File::put($this->directory.'/errors-2026-12-05.log', errorLine('2026-12-05T08:00:00+00:00', 'Première du jour')
        ."ligne illisible\n"
        .errorLine('2026-12-05T10:00:00+00:00', "SQLSTATE[23505]: Unique violation: doublon (Connection: pgsql, SQL: insert into bookings (guest_email) values (voyageur@example.com))\nsuite", [
            'exception' => ['class' => 'Illuminate\\Database\\QueryException', 'message' => 'x', 'code' => 0, 'file' => base_path('app/Services/X.php').':42'],
            'userId' => 7,
            'email' => 'voyageur@example.com',
        ]));

    $response = $this->actingAs($this->superAdmin)->getJson('/api/superadmin/errors')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.message', 'SQLSTATE[23505]: Unique violation: doublon')
        ->assertJsonPath('data.0.exception', 'Illuminate\\Database\\QueryException')
        ->assertJsonPath('data.0.location', 'app/Services/X.php:42')
        ->assertJsonPath('data.1.message', 'Première du jour')
        ->assertJsonPath('data.2.message', 'Ancienne');

    expect($response->getContent())->not->toContain('voyageur@example.com')->not->toContain('userId');
});

it('masque la valeur citée par une erreur SQL et les adresses e-mail de toute erreur', function () {
    File::put($this->directory.'/errors-2026-12-05.log', errorLine('2026-12-05T08:00:00+00:00', 'SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "voyageur@example.com"')
        .errorLine('2026-12-05T09:00:00+00:00', 'Action App\\Http\\FooController@show not defined, Class "App\\Services\\Absent" not found')
        .errorLine('2026-12-05T10:00:00+00:00', 'Expected response code "250" but got code "550", with message "550 5.1.1 <voyageur@example.com>: Recipient address rejected".'));

    $this->actingAs($this->superAdmin)->getJson('/api/superadmin/errors')->assertOk()
        ->assertJsonPath('data.0.message', 'Expected response code "250" but got code "550", with message "550 5.1.1 <…>: Recipient address rejected".')
        ->assertJsonPath('data.1.message', 'Action App\\Http\\FooController@show not defined, Class "App\\Services\\Absent" not found')
        ->assertJsonPath('data.2.message', 'SQLSTATE[22P02]: Invalid text representation: 7 ERROR:  invalid input syntax for type uuid: "…"');
});

it('ne lit que les fichiers des 7 derniers jours, même s’il en reste de plus anciens', function () {
    File::put($this->directory.'/errors-2026-11-20.log', errorLine('2026-11-20T09:00:00+00:00', 'Trop ancienne'));
    File::put($this->directory.'/errors-2026-11-29.log', errorLine('2026-11-29T09:00:00+00:00', 'Il y a 6 jours'));

    $this->actingAs($this->superAdmin)->getJson('/api/superadmin/errors')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.message', 'Il y a 6 jours');
});

it('ne renvoie rien tant qu’aucune erreur n’a été écrite', function () {
    $this->actingAs($this->superAdmin)->getJson('/api/superadmin/errors')->assertOk()->assertJsonCount(0, 'data');
});

it('écrit toujours les erreurs dans le canal « errors »', function () {
    expect(config('logging.channels.stack.channels'))->toContain('errors')
        ->and(config('logging.channels.errors.level'))->toBe('error');
});

<?php

use App\Exceptions\Booking\StayNotAllowedException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\ArrayTransport;

/** E-mails d'alerte envoyés par le transport « array » des tests. */
function alertesEnvoyees(): array
{
    /** @var ArrayTransport $transport */
    $transport = app('mailer')->getSymfonyTransport();

    return collect($transport->messages())->map(fn (SentMessage $message) => $message->getOriginalMessage())->all();
}

beforeEach(function () {
    $this->store = tempnam(sys_get_temp_dir(), 'alertes');
    unlink($this->store);
    config([
        'logging.channels.alerte.recipient' => 'alerte@example.com',
        'logging.channels.alerte.store' => $this->store,
    ]);
});

afterEach(function () {
    @unlink($this->store);
});

it('répond sur la route de santé quand la base et Redis répondent', function () {
    $this->get('/up')->assertOk();
});

it('répond 500 sur la route de santé quand Redis ne répond pas', function () {
    config(['app.debug' => false, 'database.redis.default.port' => 1]);
    Redis::purge('default');

    $this->get('/up')->assertStatus(500);
});

it('envoie une erreur par e-mail, une seule fois par heure pour la même erreur', function () {
    Log::channel('alerte')->error('Échec de la synchronisation');
    Log::channel('alerte')->error('Échec de la synchronisation');
    Log::channel('alerte')->error('Autre panne');
    Log::channel('alerte')->warning('Simple avertissement');

    $alertes = alertesEnvoyees();
    expect($alertes)->toHaveCount(2)
        ->and($alertes[0]->getTo()[0]->getAddress())->toBe('alerte@example.com')
        ->and($alertes[0]->getSubject())->toContain('Erreur : Échec de la synchronisation')
        ->and($alertes[1]->getSubject())->toContain('Autre panne');
});

it("n'envoie rien sans adresse d'alerte", function () {
    config(['logging.channels.alerte.recipient' => '']);

    Log::channel('alerte')->error('Échec de la synchronisation');

    expect(alertesEnvoyees())->toBeEmpty();
});

it("n'envoie rien avec un expéditeur invalide, sans casser les autres logs", function () {
    config(['mail.from.address' => '']);

    Log::channel('alerte')->error('Échec de la synchronisation');

    expect(alertesEnvoyees())->toBeEmpty();
});

it("n'envoie rien avec le mailer « log », sans boucler sur la pile de logs", function () {
    config([
        'mail.default' => 'log',
        'logging.default' => 'stack',
        'logging.channels.stack.channels' => ['alerte'],
    ]);

    expect(fn () => Log::error('Échec de la synchronisation'))->not->toThrow(Throwable::class);
});

it("n'envoie pas d'alerte pour une règle métier refusée", function () {
    Route::get('/api/test-regle-metier', fn () => throw new StayNotAllowedException([
        ['code' => 'unavailable', 'message' => 'Ces dates ne sont pas disponibles.'],
    ]));
    config(['logging.default' => 'alerte']);

    $this->getJson('/api/test-regle-metier')->assertStatus(422)->assertJsonPath('code', 'stay_not_allowed');

    expect(alertesEnvoyees())->toBeEmpty();
});

it('envoie une alerte pour une erreur du serveur', function () {
    Route::get('/api/test-panne', fn () => throw new RuntimeException('Panne inattendue'));
    config(['logging.default' => 'alerte']);

    $this->getJson('/api/test-panne')->assertStatus(500);

    expect(alertesEnvoyees())->toHaveCount(1);
});

<?php

use App\Logging\OncePerPeriodHandler;
use Monolog\Handler\AbstractHandler;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;

/** Envoi en panne : lève une exception tant que $down est vrai. */
class FlakyAlertHandler extends AbstractHandler
{
    public bool $down = true;

    public int $sent = 0;

    public function handle(LogRecord $record): bool
    {
        if ($this->down) {
            throw new RuntimeException('SMTP injoignable');
        }
        $this->sent++;

        return false;
    }
}

function uneErreur(int $id): RuntimeException
{
    return new RuntimeException("Échec pour la réservation {$id}");
}

beforeEach(function () {
    $this->store = tempnam(sys_get_temp_dir(), 'alertes');
    unlink($this->store);
});

afterEach(function () {
    @unlink($this->store);
});

it('regroupe la même exception levée au même endroit, même si son texte change', function () {
    $sent = new TestHandler;
    $logger = new Logger('alerte', [new OncePerPeriodHandler($sent, $this->store, 3600)]);

    foreach ([1, 2, 3] as $id) {
        $logger->error(uneErreur($id)->getMessage(), ['exception' => uneErreur($id)]);
    }
    $logger->error('Autre erreur', ['exception' => new LogicException('Autre erreur')]);
    $logger->warning('Simple avertissement');

    expect($sent->getRecords())->toHaveCount(2);
});

it('renvoie la même erreur une fois la période écoulée', function () {
    $sent = new TestHandler;
    file_put_contents($this->store, (time() - 3601).' '.md5('Error Panne')."\n");
    $logger = new Logger('alerte', [new OncePerPeriodHandler($sent, $this->store, 3600)]);

    $logger->error('Panne');

    expect($sent->getRecords())->toHaveCount(1);
});

it('ignore un envoi qui échoue sans le retenter à chaque occurrence', function () {
    $flaky = new FlakyAlertHandler(Level::Error);
    $logger = new Logger('alerte', [new OncePerPeriodHandler($flaky, $this->store, 3600)]);

    $logger->error('Panne');
    $flaky->down = false;
    $logger->error('Panne');
    $logger->error('Autre panne');

    expect($flaky->sent)->toBe(1);
});

<?php

namespace App\Logging;

use Monolog\Handler\AbstractHandler;
use Monolog\Handler\HandlerInterface;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Transmet chaque erreur aussitôt au gestionnaire enveloppé (l'envoi d'e-mail), mais une même
 * erreur au plus une fois par période. Même erreur : même classe d'exception levée au même
 * endroit (le texte varie avec les identifiants ou le SQL), ou même message sans exception.
 *
 * Un envoi qui échoue est ignoré (une alerte ne doit jamais faire planter le code qui journalise)
 * et compte comme fait : pendant une panne du serveur d'e-mails, l'alerte est perdue mais
 * l'erreur reste dans les logs. Les envois sont notés dans un petit fichier (« horodatage clé »
 * par ligne), réécrit à chaque envoi sans les entrées expirées.
 */
class OncePerPeriodHandler extends AbstractHandler
{
    public function __construct(
        private readonly HandlerInterface $handler,
        private readonly string $store,
        private readonly int $period,
        Level $level = Level::Error,
    ) {
        parent::__construct($level, true);
    }

    public function handle(LogRecord $record): bool
    {
        if (! $this->isHandling($record)) {
            return false;
        }

        $now = time();
        $key = self::key($record);
        $sent = $this->recentlySent($now);
        if (isset($sent[$key])) {
            return false;
        }

        // Tentative notée avant l'envoi : même si le serveur d'e-mails est en panne ou lent,
        // une erreur répétée ne retente pas (et n'attend pas) à chaque occurrence.
        $sent[$key] = $now;
        $lines = array_map(fn (string $sentKey, int $at) => "{$at} {$sentKey}", array_keys($sent), $sent);
        @file_put_contents($this->store, implode("\n", $lines)."\n", LOCK_EX);

        try {
            $this->handler->handle($record);
        } catch (Throwable) {
            // L'erreur d'origine reste dans les autres logs.
        }

        return false;
    }

    private static function key(LogRecord $record): string
    {
        $exception = $record->context['exception'] ?? null;
        $origin = $exception instanceof Throwable
            ? $exception::class.'@'.$exception->getFile().':'.$exception->getLine()
            : $record->message;

        return md5($record->level->name.' '.$origin);
    }

    /**
     * @return array<string, int> clé → horodatage de l'envoi, pour les envois de la période
     */
    private function recentlySent(int $now): array
    {
        $lines = is_file($this->store) ? (@file($this->store, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $sent = [];
        foreach ($lines as $line) {
            [$at, $key] = array_pad(explode(' ', $line, 2), 2, '');
            if ((int) $at > $now - $this->period && $key !== '') {
                $sent[$key] = (int) $at;
            }
        }

        return $sent;
    }
}

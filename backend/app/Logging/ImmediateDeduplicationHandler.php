<?php

namespace App\Logging;

use Monolog\Handler\DeduplicationHandler;
use Monolog\LogRecord;

/**
 * DeduplicationHandler qui envoie chaque erreur aussitôt : l'original garde les messages en
 * mémoire jusqu'à la fin du processus, donc jamais pour les workers (queue, scheduler).
 * Les messages sous le niveau surveillé sont ignorés.
 */
class ImmediateDeduplicationHandler extends DeduplicationHandler
{
    public function handle(LogRecord $record): bool
    {
        if ($record->level->isLowerThan($this->deduplicationLevel)) {
            return false;
        }

        parent::handle($record);
        $this->flush();

        return false === $this->bubble;
    }
}

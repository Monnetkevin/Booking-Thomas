<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Erreur du serveur telle que l'espace sécurité l'affiche : date, niveau, message et, pour une
 * exception, sa classe et l'endroit où elle a été levée. Jamais le contexte de la requête.
 */
final readonly class ApplicationError
{
    public function __construct(
        public Carbon $occurredAt,
        public string $level,
        public string $message,
        public ?string $exception,
        public ?string $location,
    ) {}
}

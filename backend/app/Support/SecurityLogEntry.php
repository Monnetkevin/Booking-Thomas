<?php

namespace App\Support;

use App\Enums\SecurityEvent;
use Illuminate\Support\Carbon;

/** Entrée du journal de sécurité : quoi, quand, pour quelle adresse e-mail, depuis où. */
final readonly class SecurityLogEntry
{
    public function __construct(
        public Carbon $occurredAt,
        public SecurityEvent $event,
        public ?string $email,
        public ?string $ip,
        public ?string $userAgent,
    ) {}
}

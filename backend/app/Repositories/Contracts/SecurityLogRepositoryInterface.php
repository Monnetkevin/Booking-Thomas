<?php

namespace App\Repositories\Contracts;

use App\Enums\SecurityEvent;
use App\Support\SecurityLogEntry;

interface SecurityLogRepositoryInterface
{
    public function write(SecurityEvent $event, ?string $email, ?string $ip, ?string $userAgent): void;

    /**
     * Entrées les plus récentes d'abord, au plus $limit, sur les $days derniers jours.
     *
     * @return list<SecurityLogEntry>
     */
    public function latest(int $limit, int $days): array;
}

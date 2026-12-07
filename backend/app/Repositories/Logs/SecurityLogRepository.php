<?php

namespace App\Repositories\Logs;

use App\Enums\SecurityEvent;
use App\Repositories\Contracts\SecurityLogRepositoryInterface;
use App\Support\SecurityLogEntry;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;

/**
 * Journal de sécurité : canal de logs « security » (fichier JSON quotidien, 90 jours, voir
 * config/logging.php), écrit et relu ici.
 */
class SecurityLogRepository implements SecurityLogRepositoryInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly DailyJsonLog $log,
    ) {}

    public function write(SecurityEvent $event, ?string $email, ?string $ip, ?string $userAgent): void
    {
        $this->logger->info($event->value, ['email' => $email, 'ip' => $ip, 'user_agent' => $userAgent]);
    }

    public function latest(int $limit, int $days): array
    {
        return $this->log->latest($limit, $days, $this->parse(...));
    }

    /**
     * @param  array<mixed>  $record
     */
    private function parse(array $record): ?SecurityLogEntry
    {
        $event = SecurityEvent::tryFrom(is_string($record['message'] ?? null) ? $record['message'] : '');
        if ($event === null || ! is_string($record['datetime'] ?? null)) {
            return null;
        }
        $context = is_array($record['context'] ?? null) ? $record['context'] : [];
        $text = fn (string $key): ?string => is_string($context[$key] ?? null) ? $context[$key] : null;

        return new SecurityLogEntry(Carbon::parse($record['datetime']), $event, $text('email'), $text('ip'), $text('user_agent'));
    }
}

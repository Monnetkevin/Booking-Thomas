<?php

namespace App\Repositories\Logs;

use App\Repositories\Contracts\ApplicationErrorRepositoryInterface;
use App\Support\ApplicationError;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Lit les fichiers quotidiens du canal de logs « errors » (une ligne JSON par erreur, voir
 * config/logging.php). Le contexte (utilisateur, requête, SQL lié) n'est jamais renvoyé.
 */
class ApplicationErrorRepository implements ApplicationErrorRepositoryInterface
{
    private const MESSAGE_LENGTH = 500;

    public function __construct(private readonly DailyJsonLog $log) {}

    public function latest(int $limit, int $days): array
    {
        return $this->log->latest($limit, $days, $this->parse(...));
    }

    /**
     * @param  array<mixed>  $record
     */
    private function parse(array $record): ?ApplicationError
    {
        if (! is_string($record['datetime'] ?? null) || ! is_string($record['message'] ?? null)) {
            return null;
        }
        $exception = $record['context']['exception'] ?? null;
        $exception = is_array($exception) ? $exception : null;

        return new ApplicationError(
            occurredAt: Carbon::parse($record['datetime']),
            level: is_string($record['level_name'] ?? null) ? $record['level_name'] : 'ERROR',
            message: Str::limit($this->withoutSiteData($record['message']), self::MESSAGE_LENGTH),
            exception: is_string($exception['class'] ?? null) ? $exception['class'] : null,
            location: is_string($exception['file'] ?? null) ? $this->relative($exception['file']) : null,
        );
    }

    /**
     * Message sans données du site : première ligne seulement ; une erreur SQL cite la requête et
     * ses valeurs (noms, e-mails, montants) après « (Connection: », et la valeur fautive entre
     * guillemets dans son libellé : seuls l'état SQLSTATE et le libellé restent, valeurs masquées.
     * Les adresses e-mail sont masquées dans toute erreur (envoi d'un e-mail refusé, par exemple).
     */
    private function withoutSiteData(string $message): string
    {
        $message = rtrim(Str::before(Str::before($message, "\n"), ' (Connection:'));
        $message = str_starts_with($message, 'SQLSTATE') ? (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '"…"', $message) : $message;

        // Adresse avec un domaine à point : « Controller@show » ou « paquet@1 » restent lisibles.
        return (string) preg_replace('/[\w.+-]+(?:@|%40)[\w-]+(?:\.[\w-]+)*\.[a-z]{2,}/i', '…', $message);
    }

    /** « app/Services/X.php:42 » plutôt que le chemin complet du serveur. */
    private function relative(string $file): string
    {
        return Str::after($file, base_path().DIRECTORY_SEPARATOR);
    }
}

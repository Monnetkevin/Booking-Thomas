<?php

namespace App\Repositories\Logs;

use App\Repositories\Contracts\ApplicationErrorRepositoryInterface;
use App\Support\ApplicationError;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Lit les fichiers quotidiens du canal de logs « errors » (une ligne JSON par erreur, voir
 * config/logging.php). Seule la fin de chaque fichier est lue : une rafale d'erreurs ne fait
 * pas charger des mégaoctets. Le contexte (utilisateur, requête, SQL lié) n'est jamais renvoyé.
 */
class ApplicationErrorRepository implements ApplicationErrorRepositoryInterface
{
    /** Octets lus à la fin de chaque fichier. */
    private const TAIL_BYTES = 262_144;

    private const MESSAGE_LENGTH = 500;

    /**
     * @param  string  $path  chemin du canal (storage/logs/errors.log), les fichiers sont errors-AAAA-MM-JJ.log
     */
    public function __construct(private readonly string $path) {}

    public function latest(int $limit, int $days): array
    {
        $errors = [];
        foreach ($this->files($days) as $file) {
            foreach (array_reverse($this->tail($file)) as $line) {
                $error = $this->parse($line);
                if ($error !== null) {
                    $errors[] = $error;
                }
                if (count($errors) >= $limit) {
                    return $errors;
                }
            }
        }

        return $errors;
    }

    /**
     * Fichiers du canal datés des $days derniers jours (aujourd'hui compris), le plus récent
     * d'abord. Un fichier n'existe que les jours avec erreur : on filtre sur la date du nom.
     *
     * @return list<string>
     */
    private function files(int $days): array
    {
        $prefix = preg_replace('/\.log$/', '', $this->path).'-';
        $since = Carbon::today()->subDays($days - 1)->toDateString();
        $files = array_values(array_filter(
            glob($prefix.'????-??-??.log') ?: [],
            fn (string $file) => substr($file, strlen($prefix), 10) >= $since,
        ));
        rsort($files);

        return $files;
    }

    /**
     * Lignes complètes de la fin du fichier, dans l'ordre du fichier.
     *
     * @return list<string>
     */
    private function tail(string $file): array
    {
        $size = filesize($file);
        $handle = fopen($file, 'rb');
        if ($size === false || $handle === false) {
            return [];
        }
        $offset = max(0, $size - self::TAIL_BYTES);
        fseek($handle, $offset);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        $lines = explode("\n", $content);
        if ($offset > 0) {
            array_shift($lines); // ligne coupée par le début de la lecture
        }

        return array_values(array_filter($lines, fn (string $line) => $line !== ''));
    }

    private function parse(string $line): ?ApplicationError
    {
        $record = json_decode($line, true);
        if (! is_array($record) || ! is_string($record['datetime'] ?? null) || ! is_string($record['message'] ?? null)) {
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
     */
    private function withoutSiteData(string $message): string
    {
        $message = rtrim(Str::before(Str::before($message, "\n"), ' (Connection:'));

        return str_starts_with($message, 'SQLSTATE') ? (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '"…"', $message) : $message;
    }

    /** « app/Services/X.php:42 » plutôt que le chemin complet du serveur. */
    private function relative(string $file): string
    {
        return Str::after($file, base_path().DIRECTORY_SEPARATOR);
    }
}

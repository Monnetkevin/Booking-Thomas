<?php

namespace App\Repositories\Logs;

use Illuminate\Support\Carbon;

/**
 * Fichiers quotidiens d'un canal de logs au format JSON (une ligne par entrée, fichiers
 * canal-AAAA-MM-JJ.log). Seule la fin de chaque fichier est lue : une rafale d'entrées ne
 * fait pas charger des mégaoctets.
 */
final class DailyJsonLog
{
    /** Octets lus à la fin de chaque fichier. */
    private const TAIL_BYTES = 262_144;

    /**
     * @param  string  $path  chemin du canal (storage/logs/errors.log), les fichiers sont errors-AAAA-MM-JJ.log
     */
    public function __construct(private readonly string $path) {}

    /**
     * Entrées les plus récentes d'abord, au plus $limit, sur les $days derniers jours ; une
     * ligne illisible ou refusée par $parse (null) est sautée.
     *
     * @template T
     *
     * @param  callable(array<mixed>): (T|null)  $parse
     * @return list<T>
     */
    public function latest(int $limit, int $days, callable $parse): array
    {
        $entries = [];
        foreach ($this->files($days) as $file) {
            foreach (array_reverse($this->tail($file)) as $line) {
                $record = json_decode($line, true);
                $entry = is_array($record) ? $parse($record) : null;
                if ($entry !== null) {
                    $entries[] = $entry;
                }
                if (count($entries) >= $limit) {
                    return $entries;
                }
            }
        }

        return $entries;
    }

    /**
     * Fichiers du canal datés des $days derniers jours (aujourd'hui compris), le plus récent
     * d'abord. Un fichier n'existe que les jours avec une entrée : on filtre sur la date du nom.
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
}

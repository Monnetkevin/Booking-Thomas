<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Dates et heures d'un séjour telles qu'affichées dans les e-mails et le PDF : « ven. 18 déc. 2026 », « 10 h 30 ». */
final class StayDates
{
    public static function day(CarbonInterface $date, string $locale): string
    {
        return $date->locale($locale)->translatedFormat('D j M Y');
    }

    /** « 16:00 » → « 16 h », « 10:30 » → « 10 h 30 » ; « — » sans heure (messages au ménage). */
    public static function time(?string $time): string
    {
        if ($time === null || $time === '') {
            return '—';
        }
        [$hour, $minute] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $minute === 0 ? "$hour h" : sprintf('%d h %02d', $hour, $minute);
    }

    /** « ven. 18 déc. 2026 → lun. 21 déc. 2026 » (arrivée → départ). */
    public static function range(CarbonInterface $arrival, CarbonInterface $departure, string $locale): string
    {
        return self::day($arrival, $locale).' → '.self::day($departure, $locale);
    }
}

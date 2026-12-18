<?php

namespace App\Support;

/** Navigateur et système lisibles (« Firefox sur Windows ») tirés de l'en-tête User-Agent. */
final class UserAgent
{
    /** Ordre important : Edge et Opera se disent aussi Chrome, Chrome se dit aussi Safari (CriOS, FxiOS : Chrome et Firefox sur iPhone). */
    private const BROWSERS = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'FxiOS/' => 'Firefox', 'CriOS/' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'];

    /** Ordre important : Android se dit aussi Linux, l'iPhone se dit aussi Mac OS. */
    private const SYSTEMS = ['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'Linux' => 'Linux'];

    public static function describe(?string $userAgent): string
    {
        $browser = self::first(self::BROWSERS, (string) $userAgent);
        $system = self::first(self::SYSTEMS, (string) $userAgent);

        return match (true) {
            $browser !== null && $system !== null => __('security.device.browser_on', ['browser' => $browser, 'system' => $system], 'fr'),
            default => $browser ?? $system ?? __('security.device.unknown', [], 'fr'),
        };
    }

    /**
     * @param  array<string, string>  $names
     */
    private static function first(array $names, string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}

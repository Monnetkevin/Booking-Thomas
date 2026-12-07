<?php

namespace App\Enums;

/** Origine d'une synchronisation, qui fixe sa patience envers la plateforme. */
enum IcalSyncTrigger: string
{
    /** Tâche planifiée toutes les 15 minutes : 10 secondes, 3 tentatives (spec). */
    case Scheduled = 'scheduled';
    /** Bouton « Synchroniser maintenant » : l'hôte attend la réponse, une seule tentative. */
    case Manual = 'manual';
    /**
     * Relecture juste avant la page de paiement ou la validation par l'hôte : le voyageur ou
     * l'hôte attend, 5 secondes et une tentative ; injoignable, le paiement continue.
     */
    case Payment = 'payment';

    public function timeoutSeconds(): int
    {
        return $this === self::Payment ? 5 : 10;
    }

    public function attempts(): int
    {
        return match ($this) {
            self::Scheduled => 3,
            self::Manual, self::Payment => 1,
        };
    }
}

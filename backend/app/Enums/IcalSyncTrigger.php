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
     * Relecture juste avant la page de paiement : le voyageur attend, 5 secondes et une
     * tentative ; injoignable, le paiement continue.
     */
    case Payment = 'payment';

    public function timeoutSeconds(): int
    {
        return $this === self::Payment ? 5 : 10;
    }

    /**
     * Un échec compte dans l'état du flux et ses alertes (« calendrier injoignable »). Pas
     * celui d'une relecture avant paiement : un seul essai court, au gré des voyageurs, ne
     * prouve pas une panne ; il reste au journal.
     */
    public function countsFailures(): bool
    {
        return $this !== self::Payment;
    }

    public function attempts(): int
    {
        return match ($this) {
            self::Scheduled => 3,
            self::Manual, self::Payment => 1,
        };
    }
}

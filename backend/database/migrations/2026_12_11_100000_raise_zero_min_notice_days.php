<?php

use App\Repositories\Contracts\SettingRepositoryInterface;
use Illuminate\Database\Migrations\Migration;

/**
 * Délai minimal de réservation d'au moins un jour : une arrivée le jour même, payée après
 * l'heure d'arrivée, dépasserait aussitôt l'échéance de validation par l'hôte et serait refusée.
 * Les réglages n'acceptent plus 0 ; une valeur 0 déjà enregistrée passe à 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        $settings = app(SettingRepositoryInterface::class);
        if ((int) $settings->get('booking.min_notice_days', 1) < 1) {
            $settings->put('booking.min_notice_days', 1);
        }
    }

    public function down(): void
    {
        // Rien à rétablir : 0 n'est plus une valeur permise.
    }
};

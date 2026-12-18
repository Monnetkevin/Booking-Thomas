<?php

namespace App\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

/**
 * Route de santé /up (sonde externe, script de déploiement) : répond 500 si PostgreSQL ou
 * Redis (file d'attente, sessions) ne répond pas, au lieu de seulement vérifier que Laravel démarre.
 *
 * Exception assumée à la règle « accès à la base par un Repository » : sonde technique, aucune
 * donnée métier lue.
 */
class CheckServicesHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        DB::select('select 1');
        Redis::connection()->ping();
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Types de notification retirés (« Nouvelle réservation confirmée », « Paiement non retenu ») :
 * les notifications déjà reçues ne seraient plus lisibles (type absent de NotificationType).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notifications')->whereIn('type', ['booking_confirmed', 'late_payment'])->delete();
    }

    public function down(): void
    {
        // Rien à rétablir : ces types n'existent plus.
    }
};

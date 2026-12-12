<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clé d'un remboursement (celle envoyée à Stripe, ou celle de la fenêtre de l'hôte pour un
 * remboursement hors ligne) : un double envoi ou un nouvel essai n'en enregistre pas un second.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('idempotency_key', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('idempotency_key');
        });
    }
};

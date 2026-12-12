<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Événements Stripe reçus par le webhook : enregistrés dès la réception, traités par un job.
 * processed_at n'est posé qu'une fois le traitement réussi : un événement reçu deux fois est
 * traité une fois, un événement dont le traitement a échoué est repris (job, renvoi de Stripe).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('type', 100);
            $table->jsonb('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stripe_events');
    }
};

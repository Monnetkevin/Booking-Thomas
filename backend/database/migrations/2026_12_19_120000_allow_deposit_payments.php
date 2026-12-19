<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Débits de la caution parmi les paiements (type « deposit ») : leur motif, la page de paiement du
 * lien envoyé au voyageur (relue chez Stripe si son webhook se perd), et une seule ligne
 * par paiement Stripe, comme pour le séjour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->text('reason')->nullable();
            $table->string('stripe_checkout_session_id')->nullable();
        });
        DB::statement("CREATE UNIQUE INDEX payments_deposit_intent_unique ON payments (stripe_payment_intent_id) WHERE type = 'deposit' AND stripe_payment_intent_id IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_deposit_intent_unique');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['reason', 'stripe_checkout_session_id']);
        });
    }
};

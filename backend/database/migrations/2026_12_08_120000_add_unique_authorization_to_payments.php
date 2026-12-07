<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Une seule ligne de paiement par autorisation Stripe (les remboursements partiels d'un même
 * paiement restent possibles : index partiel sur type = payment).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX payments_payment_intent_unique ON payments (stripe_payment_intent_id) WHERE type = 'payment' AND stripe_payment_intent_id IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS payments_payment_intent_unique');
    }
};

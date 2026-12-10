<?php

use App\Services\Availability\AvailabilityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les nuits ne sont plus bloquées qu'au paiement : libère celles que l'ancien parcours bloquait
 * pour les réservations en attente de paiement ou expirées (sinon elles resteraient prises sur le
 * site et dans l'export iCal, et un paiement tardif se heurterait à son propre blocage).
 */
return new class extends Migration
{
    public function up(): void
    {
        $blocks = DB::table('availability_blocks')
            ->where('is_active', true)
            ->whereIn('booking_id', DB::table('bookings')->select('id')->whereIn('status', ['pending', 'expired']));

        $apartmentIds = (clone $blocks)->distinct()->pluck('apartment_id');
        $blocks->update(['is_active' => false, 'updated_at' => now()]);

        $availability = app(AvailabilityService::class);
        $apartmentIds->each(fn (int $apartmentId) => $availability->flushApartment($apartmentId));
    }

    public function down(): void
    {
        // Rien à rétablir : ces nuits n'ont plus à être bloquées.
    }
};

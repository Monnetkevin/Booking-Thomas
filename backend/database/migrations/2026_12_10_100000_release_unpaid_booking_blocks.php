<?php

use App\Services\Availability\AvailabilityService;
use App\Services\Availability\BlockConflictService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Les nuits ne sont plus bloquées qu'au paiement : libère celles que l'ancien parcours bloquait
 * pour les réservations en attente de paiement ou expirées (sinon elles resteraient prises sur le
 * site et dans l'export iCal, et un paiement tardif se heurterait à son propre blocage). Les
 * séjours des plateformes signalés en conflit avec ces nuits sont réexaminés, comme à l'expiration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $blocks = DB::table('availability_blocks')
            ->where('is_active', true)
            ->whereIn('booking_id', DB::table('bookings')->select('id')->whereIn('status', ['pending', 'expired']));

        $released = (clone $blocks)->get(['apartment_id', 'starts_on', 'ends_on']);
        $blocks->update(['is_active' => false, 'updated_at' => now()]);

        $conflicts = app(BlockConflictService::class);
        foreach ($released as $block) {
            $conflicts->release((int) $block->apartment_id, CarbonImmutable::parse($block->starts_on), CarbonImmutable::parse($block->ends_on));
        }
        $availability = app(AvailabilityService::class);
        $released->pluck('apartment_id')->unique()->each(fn ($apartmentId) => $availability->flushApartment((int) $apartmentId));
    }

    public function down(): void
    {
        // Rien à rétablir : ces nuits n'ont plus à être bloquées.
    }
};

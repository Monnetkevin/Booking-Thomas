<?php

namespace App\Events;

use App\Enums\DeclineReason;
use App\Models\Booking;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Réservation à valider refusée, nuits libérées ; ou paiement arrivé après l'expiration sur des
 * nuits prises (DeclineReason::LatePayment, réservation restée expirée). Diffusé après la transaction : l'annulation
 * de l'autorisation, l'e-mail au voyageur et la notification de l'hôte ne bloquent jamais le refus.
 */
class BookingDeclined implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Booking $booking, public readonly DeclineReason $reason) {}
}

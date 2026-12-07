<?php

namespace App\Events;

use App\Models\Booking;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Carte autorisée : la réservation attend la validation de l'hôte. Diffusé après la
 * transaction : une panne d'un listener (e-mail, notification) n'annule jamais le paiement reçu.
 */
class BookingAwaitingApproval implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Booking $booking) {}
}

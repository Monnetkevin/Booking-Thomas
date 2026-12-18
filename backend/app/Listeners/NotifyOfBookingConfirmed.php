<?php

namespace App\Listeners;

use App\Events\BookingConfirmed;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Services\Housekeeping\HousekeepingNotifier;
use App\Services\Housekeeping\StayChange;

/**
 * Réservation directe confirmée : nouveau séjour pour le ménage. Rien pour l'hôte, c'est lui qui
 * valide (ou saisit) la réservation.
 */
class NotifyOfBookingConfirmed
{
    public function __construct(
        private readonly HousekeepingNotifier $housekeeping,
        private readonly AvailabilityRepositoryInterface $availability,
    ) {}

    public function handle(BookingConfirmed $event): void
    {
        $booking = $event->booking;
        $block = $this->availability->bookingBlock($booking);
        if ($block !== null) {
            $this->housekeeping->stayChanged(StayChange::added($block, $booking->adults + $booking->children));
        }
    }
}

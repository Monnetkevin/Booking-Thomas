<?php

namespace App\Exceptions\Booking;

use App\Exceptions\DomainException;

/** Seule une réservation confirmée s'annule ; une réservation en attente de paiement expire. */
class BookingNotCancellableException extends DomainException
{
    /** @param  bool  $byGuest  voyageur sur sa page de suivi : message pour lui, dans sa langue */
    public function __construct(bool $byGuest = false)
    {
        parent::__construct($byGuest ? __('booking.errors.not_cancellable_guest') : __('booking.errors.not_cancellable', [], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'booking_not_cancellable';
    }
}

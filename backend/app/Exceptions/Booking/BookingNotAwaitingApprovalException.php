<?php

namespace App\Exceptions\Booking;

use App\Exceptions\DomainException;

/**
 * Validation ou refus d'une réservation qui n'attend plus l'hôte : déjà validée, refusée
 * (délai dépassé, nuits prises sur une plateforme à la relecture du calendrier).
 */
class BookingNotAwaitingApprovalException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('booking.errors.not_awaiting_approval', [], 'fr'));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'booking_not_awaiting_approval';
    }
}

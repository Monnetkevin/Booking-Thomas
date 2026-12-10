<?php

namespace App\Exceptions\Booking;

use App\Exceptions\DomainException;

/** Remboursement affiché au voyageur dépassé (palier du barème franchi) : rien n'est annulé. */
class RefundChangedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('booking.errors.refund_changed'));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'refund_changed';
    }
}

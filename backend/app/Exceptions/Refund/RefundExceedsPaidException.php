<?php

namespace App\Exceptions\Refund;

use App\Exceptions\DomainException;

/** Remboursement supérieur à ce qui reste encaissé sur la réservation. */
class RefundExceedsPaidException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('booking.errors.refund_exceeds_paid', [], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'refund_exceeds_paid';
    }
}

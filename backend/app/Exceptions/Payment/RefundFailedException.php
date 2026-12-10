<?php

namespace App\Exceptions\Payment;

use App\Exceptions\DomainException;

/** Carte impossible à rembourser à l'annulation : la réservation reste confirmée. */
class RefundFailedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('booking.errors.refund_failed', [], 'fr'));
    }

    protected function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'refund_failed';
    }
}

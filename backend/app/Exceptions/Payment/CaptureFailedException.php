<?php

namespace App\Exceptions\Payment;

use App\Exceptions\DomainException;

/** Carte impossible à débiter à la validation : la réservation reste à valider. */
class CaptureFailedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('booking.errors.capture_failed', [], 'fr'));
    }

    protected function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'capture_failed';
    }
}

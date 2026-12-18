<?php

namespace App\Exceptions\Payment;

use App\Exceptions\DomainException;

/** Webhook dont la signature ne correspond pas : il ne vient pas du prestataire. */
class InvalidWebhookException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Signature du webhook invalide.');
    }

    protected function status(): int
    {
        return 400;
    }

    public function errorCode(): string
    {
        return 'invalid_webhook';
    }
}

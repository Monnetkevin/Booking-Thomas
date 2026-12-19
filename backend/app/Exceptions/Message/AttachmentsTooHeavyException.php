<?php

namespace App\Exceptions\Message;

use App\Exceptions\DomainException;

/** Pièces jointes au-delà de 10 Mo, photos réduites. */
class AttachmentsTooHeavyException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('mail.guest_message.errors.too_heavy', [], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'message_too_heavy';
    }
}

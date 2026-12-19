<?php

namespace App\Exceptions\Message;

use App\Exceptions\DomainException;

/** Envoi non confirmé : messagerie injoignable, ou réponse perdue (l'e-mail a pu partir). */
class MessageNotSentException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('mail.guest_message.errors.not_sent', [], 'fr'));
    }

    protected function status(): int
    {
        return 502;
    }

    public function errorCode(): string
    {
        return 'message_not_sent';
    }
}

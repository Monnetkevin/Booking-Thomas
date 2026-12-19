<?php

namespace App\Exceptions\Message;

use App\Exceptions\DomainException;

/** Photo jointe abîmée ou illisible. */
class AttachmentUnreadableException extends DomainException
{
    public function __construct(string $name)
    {
        parent::__construct(__('mail.guest_message.errors.unreadable', ['name' => $name], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'message_unreadable';
    }
}

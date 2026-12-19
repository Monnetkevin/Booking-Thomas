<?php

namespace App\Services\Message;

/** Pièce jointe prête à envoyer, gardée en mémoire seulement. */
final readonly class MailAttachment
{
    public function __construct(public string $name, public string $mime, public string $contents) {}
}

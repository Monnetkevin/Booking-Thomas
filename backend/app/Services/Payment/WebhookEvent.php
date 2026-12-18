<?php

namespace App\Services\Payment;

/** Événement reçu du prestataire, signature vérifiée, tel qu'il est enregistré. */
final readonly class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public string $type,
        public array $payload,
    ) {}
}

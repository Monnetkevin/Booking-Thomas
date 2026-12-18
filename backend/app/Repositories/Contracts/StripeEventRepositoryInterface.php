<?php

namespace App\Repositories\Contracts;

use App\Models\StripeEvent;

interface StripeEventRepositoryInterface
{
    /**
     * Enregistre un événement reçu, sans écraser un exemplaire déjà reçu.
     *
     * @param  array<string, mixed>  $payload
     * @return bool true s'il reste à traiter : nouveau, ou reçu sans avoir été traité (mise en
     *              file échouée, Stripe renvoie l'événement faute de réponse)
     */
    public function record(string $id, string $type, array $payload): bool;

    public function find(string $id): ?StripeEvent;

    public function markProcessed(StripeEvent $event): void;
}

<?php

namespace App\Repositories\Eloquent;

use App\Models\StripeEvent;
use App\Repositories\Contracts\StripeEventRepositoryInterface;

class StripeEventRepository implements StripeEventRepositoryInterface
{
    public function record(string $id, string $type, array $payload): bool
    {
        // Insertion sans erreur si Stripe renvoie l'événement (même identifiant).
        StripeEvent::query()->insertOrIgnore([
            'id' => $id,
            'type' => $type,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return StripeEvent::query()->whereKey($id)->whereNull('processed_at')->exists();
    }

    public function find(string $id): ?StripeEvent
    {
        return StripeEvent::query()->find($id);
    }

    public function markProcessed(StripeEvent $event): void
    {
        $event->update(['processed_at' => now()]);
    }
}

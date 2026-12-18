<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Compte du back-office vu par l'administrateur.
 *
 * @mixin User
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'is_self' => $request->user()?->is($this->resource) ?? false,
            'two_factor_enabled' => $this->resource->hasTwoFactor(),
            // Actions offertes au compte connecté (l'API les vérifie de nouveau à chaque appel).
            'can_manage' => $request->user()?->can('update', $this->resource) ?? false,
            'can_reset_two_factor' => $request->user()?->can('resetTwoFactor', $this->resource) ?? false,
        ];
    }
}

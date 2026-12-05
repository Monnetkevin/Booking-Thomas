<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Appareil sur lequel la double authentification n'est plus demandée pendant 30 jours. Seule
 * l'empreinte du jeton est gardée ; le jeton lui-même est dans un cookie HttpOnly.
 *
 * @property int $user_id
 * @property string $token_hash
 * @property Carbon|null $last_used_at
 * @property Carbon $expires_at
 */
#[Fillable(['user_id', 'token_hash', 'user_agent', 'ip', 'last_used_at', 'expires_at'])]
class TrustedDevice extends Model
{
    use MassPrunable;

    /**
     * Appareils expirés, supprimés chaque nuit (model:prune).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('expires_at', '<', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

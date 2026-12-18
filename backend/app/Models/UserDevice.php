<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Appareil depuis lequel un compte s'est déjà connecté, reconnu par le cookie HttpOnly
 * « device_id » (seule son empreinte est gardée). Appareil de confiance de la double
 * authentification jusqu'à trusted_until.
 *
 * @property int $user_id
 * @property string $token_hash
 * @property string|null $user_agent
 * @property string|null $ip
 * @property Carbon $last_used_at
 * @property Carbon|null $trusted_until
 */
#[Fillable(['user_id', 'token_hash', 'user_agent', 'ip', 'last_used_at', 'trusted_until'])]
class UserDevice extends Model
{
    use MassPrunable;

    /** Durée de vie du cookie : un appareil inutilisé depuis plus longtemps est oublié. */
    public const KEEP_DAYS = 365;

    /**
     * Appareils inutilisés depuis un an, supprimés chaque nuit (model:prune).
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('last_used_at', '<', now()->subDays(self::KEEP_DAYS));
    }

    public function isTrusted(): bool
    {
        return $this->trusted_until !== null && $this->trusted_until->isFuture();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'trusted_until' => 'datetime',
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

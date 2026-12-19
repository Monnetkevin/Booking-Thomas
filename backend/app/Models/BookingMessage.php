<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace d'un e-mail écrit au voyageur par l'hôte ; le texte et les pièces jointes ne sont que dans
 * l'e-mail et sa copie.
 *
 * @property int $id
 * @property int $booking_id
 * @property int|null $user_id
 * @property string|null $subject
 * @property Carbon $created_at
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'subject'])]
class BookingMessage extends Model
{
    public const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

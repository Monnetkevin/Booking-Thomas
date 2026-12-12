<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Utilisation d'un code par une réservation, avec la réduction et le code figés.
 *
 * @property int $coupon_id
 * @property int $booking_id
 * @property string $email
 * @property string $code
 * @property int $discount_amount
 */
#[Fillable(['coupon_id', 'booking_id', 'email', 'code', 'discount_amount'])]
class CouponRedemption extends Model
{
    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}

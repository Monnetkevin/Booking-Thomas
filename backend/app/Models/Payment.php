<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Services\Deposit\DepositLinkService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un enregistrement par mouvement d'argent (paiement, remboursement, débit de la caution), en centimes.
 *
 * @property int $id
 * @property int $booking_id
 * @property PaymentType $type
 * @property int $amount
 * @property PaymentStatus $status
 * @property string|null $stripe_payment_intent_id
 * @property string|null $idempotency_key
 * @property string|null $reason motif d'un débit de la caution
 * @property string|null $stripe_checkout_session_id page de paiement d'un lien de la caution
 * @property Carbon|null $created_at
 */
#[Fillable([
    'booking_id', 'type', 'amount', 'status', 'stripe_payment_intent_id',
    'stripe_charge_id', 'stripe_refund_id', 'idempotency_key', 'reason', 'stripe_checkout_session_id',
])]
class Payment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PaymentType::class,
            'status' => PaymentStatus::class,
        ];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** Débit de la caution payé par le voyageur avec un lien, et non pris sur sa carte enregistrée. */
    public function isDepositLink(): bool
    {
        return $this->type === PaymentType::Deposit && str_starts_with((string) $this->idempotency_key, DepositLinkService::KEY_PREFIX);
    }

    /**
     * Lien que le voyageur peut encore payer. Après un jour sa page est fermée chez Stripe : sans
     * annonce du webhook, c'est un débit à vérifier (DepositChargeService::verifyUncertain).
     */
    public function isActiveDepositLink(): bool
    {
        return $this->isDepositLink() && $this->status === PaymentStatus::Pending && $this->created_at?->gt(now()->subDay()) === true;
    }
}

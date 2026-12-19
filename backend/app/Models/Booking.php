<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property BookingStatus $status
 * @property BookingSource $source
 * @property string|null $guest_email absent pour certaines réservations saisies à la main
 * @property CarbonImmutable $arrival
 * @property CarbonImmutable $departure
 * @property Carbon|null $expires_at
 * @property Carbon|null $approval_reminded_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $anonymized_at voyageur anonymisé (RGPD) : coordonnées effacées
 * @property string|null $check_out_time heure de départ convenue (« 14:00:00 ») ; null = heure du logement
 * @property string|null $stripe_customer_id client Stripe qui porte la carte enregistrée pour la caution ; null = pas (ou plus) de carte
 * @property int $deposit_amount caution, en centimes (plafond d'un débit en cas de dégât) ; 0 = pas de caution
 * @property Carbon|null $deposit_accepted_at accord du voyageur sur la caution, pour le montant deposit_amount
 * @property array<string, mixed> $price_breakdown
 * @property array{policy: string, tiers: list<array{days_before: int, refund_percent: int}>} $cancellation_policy
 */
#[Fillable([
    'reference', 'apartment_id', 'source', 'status', 'guest_name', 'guest_email', 'guest_phone',
    'guest_country', 'guest_message', 'locale', 'adults', 'children', 'housekeeping_notes', 'check_out_time',
    'arrival', 'departure', 'accommodation_amount', 'cleaning_fee', 'extras_amount', 'tourist_tax',
    'discount_amount', 'extras_discount_amount', 'total_amount', 'deposit_amount', 'deposit_accepted_at', 'price_breakdown', 'cancellation_policy',
    'stripe_customer_id', 'stripe_checkout_session_id', 'expires_at', 'approval_reminded_at', 'confirmed_at', 'cancelled_at',
    'anonymized_at',
])]
class Booking extends Model
{
    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    /** Valeur par défaut de la base, connue aussi avant une relecture (réservation à la main : pas de caution). */
    protected $attributes = ['deposit_amount' => 0];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => BookingSource::class,
            'status' => BookingStatus::class,
            'arrival' => 'immutable_date',
            'departure' => 'immutable_date',
            'price_breakdown' => 'array',
            'cancellation_policy' => 'array',
            'deposit_accepted_at' => 'datetime',
            'expires_at' => 'datetime',
            'approval_reminded_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'anonymized_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function nights(): int
    {
        return (int) $this->arrival->diffInDays($this->departure);
    }

    /**
     * Avec les logements supprimés : les réservations passées restent consultables (PDF, e-mails).
     *
     * @return BelongsTo<Apartment, $this>
     */
    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class)->withTrashed();
    }

    /** @return HasOne<AvailabilityBlock, $this> */
    public function availabilityBlock(): HasOne
    {
        return $this->hasOne(AvailabilityBlock::class);
    }

    /** @return HasMany<BookingExtra, $this> */
    public function extras(): HasMany
    {
        return $this->hasMany(BookingExtra::class);
    }

    /** @return HasOne<Review, $this> */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<BookingMessage, $this> e-mails écrits au voyageur par l'hôte */
    public function messages(): HasMany
    {
        return $this->hasMany(BookingMessage::class);
    }
}

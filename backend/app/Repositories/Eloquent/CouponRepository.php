<?php

namespace App\Repositories\Eloquent;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Repositories\Contracts\CouponRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CouponRepository implements CouponRepositoryInterface
{
    public function findByCode(string $code, bool $lock = false): ?Coupon
    {
        return Coupon::query()
            ->where('code', mb_strtoupper(trim($code)))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->with(['apartments', 'extra'])
            ->first();
    }

    public function lockForRedemption(int $id): ?Coupon
    {
        return Coupon::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function activeAutomatic(): Collection
    {
        return Coupon::query()->where('automatic', true)->where('is_active', true)->with(['apartments', 'extra'])->orderBy('id')->get();
    }

    public function usesCount(Coupon $coupon, ?string $email = null): int
    {
        return CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->tap(self::counted(...))
            ->when($email !== null, fn (Builder $query) => $query->where('email', mb_strtolower((string) $email)))
            ->count();
    }

    public function recordRedemption(int $couponId, string $code, Booking $booking, string $email, int $discount): void
    {
        CouponRedemption::query()->create([
            'coupon_id' => $couponId,
            'booking_id' => $booking->id,
            'email' => mb_strtolower($email),
            'code' => $code,
            'discount_amount' => $discount,
        ]);
    }

    public function redemptionOf(Booking $booking): ?CouponRedemption
    {
        return CouponRedemption::query()->where('booking_id', $booking->id)->first();
    }

    public function allWithUsage(): Collection
    {
        return Coupon::query()
            ->with(['apartments' => fn ($query) => $query->orderBy('position'), 'extra'])
            ->withCount(['redemptions as uses_count' => self::counted(...)])
            ->withSum(['redemptions as discount_total' => self::counted(...)], 'discount_amount')
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get();
    }

    public function create(array $attributes, array $apartmentIds): Coupon
    {
        $coupon = Coupon::query()->create($attributes);
        $coupon->apartments()->sync($apartmentIds);

        return $coupon->load(['apartments', 'extra']);
    }

    public function update(Coupon $coupon, array $attributes, array $apartmentIds): Coupon
    {
        $coupon->update($attributes);
        $coupon->apartments()->sync($apartmentIds);

        return $coupon->load(['apartments', 'extra']);
    }

    public function anonymizeRedemptions(array $bookingIds): void
    {
        CouponRedemption::query()->whereIn('booking_id', $bookingIds)->update(['email' => 'anonymise']);
    }

    /**
     * Une utilisation compte une fois la réservation validée par l'hôte : une demande non payée,
     * à valider, refusée, expirée ou annulée ne retient pas le code.
     *
     * @param  Builder<CouponRedemption>  $query
     */
    private static function counted(Builder $query): void
    {
        $query->whereHas('booking', fn (Builder $booking) => $booking->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Completed]));
    }
}

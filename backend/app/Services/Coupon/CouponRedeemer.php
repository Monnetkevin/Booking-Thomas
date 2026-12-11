<?php

namespace App\Services\Coupon;

use App\Exceptions\Coupon\CouponInvalidException;
use App\Models\Booking;
use App\Models\Coupon;
use App\Repositories\Contracts\CouponRepositoryInterface;
use App\Services\Pricing\Quote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * Utilisation d'un code ou d'une offre par une réservation, dans sa transaction. Un code
 * saisi est verrouillé puis revérifié (actif, période de validité, limites au total et par
 * e-mail). Une offre automatique n'est pas revérifiée : le voyageur n'a rien saisi, on ne
 * refuse pas sa réservation. L'utilisation ne compte dans les limites qu'une fois la
 * réservation validée par l'hôte (CouponRepository::counted) : plusieurs demandes en cours
 * peuvent donc dépasser une limite, et la validation revérifie les limites du code (withinLimits).
 */
class CouponRedeemer
{
    public function __construct(private readonly CouponRepositoryInterface $coupons) {}

    /**
     * @throws CouponInvalidException code désactivé, expiré ou épuisé entre le devis et la réservation
     */
    public function redeem(Quote $quote, Booking $booking, string $email): void
    {
        if ($quote->couponId === null) {
            return;
        }
        $coupon = $this->coupons->lockForRedemption($quote->couponId);
        if ($coupon === null || (! $coupon->automatic && ! $this->stillValid($coupon, $email))) {
            throw new CouponInvalidException;
        }

        $this->coupons->recordRedemption($coupon, $booking, $email, $quote->discount);
    }

    /**
     * À la validation par l'hôte, dans sa transaction : le code saisi pour cette réservation
     * reste-t-il sous ses limites (au total et par e-mail) ? Les autres conditions (actif,
     * période) ont été vérifiées à la réservation ; une offre automatique n'est pas revérifiée.
     */
    public function withinLimits(Booking $booking): bool
    {
        $redemption = $this->coupons->redemptionOf($booking);
        if ($redemption === null) {
            return true;
        }
        $coupon = $this->coupons->lockForRedemption($redemption->coupon_id);

        return $coupon === null || $coupon->automatic || $this->underLimits($coupon, $redemption->email);
    }

    private function stillValid(Coupon $coupon, string $email): bool
    {
        $today = CarbonImmutable::instance(Date::today());

        return $coupon->is_active
            && ($coupon->starts_on === null || $today->gte($coupon->starts_on))
            && ($coupon->ends_on === null || $today->lte($coupon->ends_on))
            && $this->underLimits($coupon, $email);
    }

    private function underLimits(Coupon $coupon, string $email): bool
    {
        return ($coupon->max_uses === null || $this->coupons->usesCount($coupon) < $coupon->max_uses)
            && ($coupon->max_uses_per_email === null || $this->coupons->usesCount($coupon, $email) < $coupon->max_uses_per_email);
    }
}

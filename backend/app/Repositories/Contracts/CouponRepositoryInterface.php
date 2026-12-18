<?php

namespace App\Repositories\Contracts;

use App\Models\Booking;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Database\Eloquent\Collection;

interface CouponRepositoryInterface
{
    /** Code saisi (insensible à la casse), verrouillé si demandé (enregistrement d'une utilisation). */
    public function findByCode(string $code, bool $lock = false): ?Coupon;

    /** Code ou offre verrouillé pour enregistrer une utilisation. */
    public function lockForRedemption(int $id): ?Coupon;

    /** @return Collection<int, Coupon> */
    public function activeAutomatic(): Collection;

    /** Utilisations qui comptent : réservations validées par l'hôte (confirmées ou terminées). */
    public function usesCount(Coupon $coupon, ?string $email = null): int;

    public function recordRedemption(int $couponId, string $code, Booking $booking, string $email, int $discount): void;

    /** Utilisation d'un code par cette réservation, s'il y en a une. */
    public function redemptionOf(Booking $booking): ?CouponRedemption;

    /**
     * Tous les codes et offres, avec logements, option visée, utilisations qui comptent
     * (uses_count) et montant remisé (discount_total).
     *
     * @return Collection<int, Coupon>
     */
    public function allWithUsage(): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $apartmentIds
     */
    public function create(array $attributes, array $apartmentIds): Coupon;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $apartmentIds
     */
    public function update(Coupon $coupon, array $attributes, array $apartmentIds): Coupon;

    /**
     * Efface l'e-mail des utilisations de code de ces réservations (elles restent comptées).
     *
     * @param  list<int>  $bookingIds
     */
    public function anonymizeRedemptions(array $bookingIds): void;
}

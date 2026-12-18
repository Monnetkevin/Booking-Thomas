<?php

namespace App\Exceptions\Coupon;

use App\Exceptions\DomainException;

/** Validation d'une réservation dont le code promo a atteint sa limite : l'hôte la refuse. */
class CouponLimitReachedException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('booking.errors.coupon_limit_reached', [], 'fr'));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'coupon_limit_reached';
    }
}

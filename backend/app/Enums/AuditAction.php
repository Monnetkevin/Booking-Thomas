<?php

namespace App\Enums;

/** Actions sensibles du back-office, inscrites au journal d'audit (spec « Back-office »). */
enum AuditAction: string
{
    case BookingCreated = 'booking.created';
    case BookingUpdated = 'booking.updated';
    case BookingCancelled = 'booking.cancelled';
    case BookingApproved = 'booking.approved';
    case BookingDeclined = 'booking.declined';
    case BookingRefunded = 'booking.refunded';
    case DepositCharged = 'deposit.charged';
    case DepositLinkSent = 'deposit.link_sent';
    case DepositRefunded = 'deposit.refunded';
    case BlockCreated = 'block.created';
    case BlockDeleted = 'block.deleted';
    case ApartmentDeleted = 'apartment.deleted';
    case ApartmentPublished = 'apartment.published';
    case ApartmentUnpublished = 'apartment.unpublished';
    case ApartmentPriceUpdated = 'apartment.price_updated';
    case RatePeriodCreated = 'rate_period.created';
    case RatePeriodUpdated = 'rate_period.updated';
    case RatePeriodDeleted = 'rate_period.deleted';
    case SettingsUpdated = 'settings.updated';
    case UserInvited = 'user.invited';
    case UserUpdated = 'user.updated';
    case UserPasswordLinkSent = 'user.password_link_sent';
    case UserTwoFactorEnabled = 'user.two_factor_enabled';
    case UserTwoFactorReset = 'user.two_factor_reset';
    case PlatformRevenuesSaved = 'platform_revenues.saved';
    /** Ancien import CSV des revenus (abandonné) : gardé pour lire le journal existant. */
    case PlatformPayoutsImported = 'platform_payouts.imported';
    case BookingsExported = 'bookings.exported';
    case ReviewPublished = 'review.published';
    case ReviewRejected = 'review.rejected';
    case ReviewReplied = 'review.replied';
    case ExtraCreated = 'extra.created';
    case ExtraUpdated = 'extra.updated';
    case CouponCreated = 'coupon.created';
    case CouponUpdated = 'coupon.updated';
    case GuestDataExported = 'guest.exported';
    case GuestAnonymized = 'guest.anonymized';

    /**
     * Le détail avant/après est montré au super admin pour les actions sur les comptes
     * seulement : celui des autres actions (montants, notes, tarifs) est une donnée du site.
     */
    public function showsDetails(): bool
    {
        return in_array($this, [self::UserInvited, self::UserUpdated, self::UserPasswordLinkSent, self::UserTwoFactorEnabled, self::UserTwoFactorReset], true);
    }
}

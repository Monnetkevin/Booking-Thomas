<?php

namespace App\Providers;

use App\Repositories\Contracts\AmenityRepositoryInterface;
use App\Repositories\Contracts\ApartmentPhotoRepositoryInterface;
use App\Repositories\Contracts\ApartmentRepositoryInterface;
use App\Repositories\Contracts\ApplicationErrorRepositoryInterface;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\AvailabilityRepositoryInterface;
use App\Repositories\Contracts\BookingRepositoryInterface;
use App\Repositories\Contracts\ContactMessageRepositoryInterface;
use App\Repositories\Contracts\CouponRepositoryInterface;
use App\Repositories\Contracts\ExtraRepositoryInterface;
use App\Repositories\Contracts\IcalFeedRepositoryInterface;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\PlatformRevenueRepositoryInterface;
use App\Repositories\Contracts\RatePeriodRepositoryInterface;
use App\Repositories\Contracts\ReviewRepositoryInterface;
use App\Repositories\Contracts\SecurityLogRepositoryInterface;
use App\Repositories\Contracts\SettingRepositoryInterface;
use App\Repositories\Contracts\StripeEventRepositoryInterface;
use App\Repositories\Contracts\UserDeviceRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\AmenityRepository;
use App\Repositories\Eloquent\ApartmentPhotoRepository;
use App\Repositories\Eloquent\ApartmentRepository;
use App\Repositories\Eloquent\AuditLogRepository;
use App\Repositories\Eloquent\AvailabilityRepository;
use App\Repositories\Eloquent\BookingRepository;
use App\Repositories\Eloquent\ContactMessageRepository;
use App\Repositories\Eloquent\CouponRepository;
use App\Repositories\Eloquent\ExtraRepository;
use App\Repositories\Eloquent\IcalFeedRepository;
use App\Repositories\Eloquent\NotificationRepository;
use App\Repositories\Eloquent\PlatformRevenueRepository;
use App\Repositories\Eloquent\RatePeriodRepository;
use App\Repositories\Eloquent\ReviewRepository;
use App\Repositories\Eloquent\SettingRepository;
use App\Repositories\Eloquent\StripeEventRepository;
use App\Repositories\Eloquent\UserDeviceRepository;
use App\Repositories\Eloquent\UserRepository;
use App\Repositories\Logs\ApplicationErrorRepository;
use App\Repositories\Logs\DailyJsonLog;
use App\Repositories\Logs\SecurityLogRepository;
use App\Services\AuthService;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

/**
 * Liaison des interfaces de repositories à leurs implémentations Eloquent.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        UserRepositoryInterface::class => UserRepository::class,
        PlatformRevenueRepositoryInterface::class => PlatformRevenueRepository::class,
        BookingRepositoryInterface::class => BookingRepository::class,
        StripeEventRepositoryInterface::class => StripeEventRepository::class,
        ApartmentRepositoryInterface::class => ApartmentRepository::class,
        ApartmentPhotoRepositoryInterface::class => ApartmentPhotoRepository::class,
        AmenityRepositoryInterface::class => AmenityRepository::class,
        RatePeriodRepositoryInterface::class => RatePeriodRepository::class,
        AvailabilityRepositoryInterface::class => AvailabilityRepository::class,
        ContactMessageRepositoryInterface::class => ContactMessageRepository::class,
        IcalFeedRepositoryInterface::class => IcalFeedRepository::class,
        SettingRepositoryInterface::class => SettingRepository::class,
        NotificationRepositoryInterface::class => NotificationRepository::class,
        AuditLogRepositoryInterface::class => AuditLogRepository::class,
        ReviewRepositoryInterface::class => ReviewRepository::class,
        ExtraRepositoryInterface::class => ExtraRepository::class,
        CouponRepositoryInterface::class => CouponRepository::class,
        UserDeviceRepositoryInterface::class => UserDeviceRepository::class,
    ];

    public function register(): void
    {
        $this->app->when(AuthService::class)
            ->needs(StatefulGuard::class)
            ->give(function ($app): StatefulGuard {
                /** @var StatefulGuard */
                return $app->make(AuthFactory::class)->guard('web');
            });

        // Fichiers des canaux de logs « errors » et « security ».
        $this->app->singleton(ApplicationErrorRepositoryInterface::class, fn (): ApplicationErrorRepository => new ApplicationErrorRepository(
            new DailyJsonLog((string) config('logging.channels.errors.path')),
        ));
        $this->app->singleton(SecurityLogRepositoryInterface::class, fn (): SecurityLogRepository => new SecurityLogRepository(
            Log::channel('security'),
            new DailyJsonLog((string) config('logging.channels.security.path')),
        ));
    }
}

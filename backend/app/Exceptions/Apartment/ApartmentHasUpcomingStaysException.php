<?php

namespace App\Exceptions\Apartment;

use App\Exceptions\DomainException;

class ApartmentHasUpcomingStaysException extends DomainException
{
    private function __construct(string $messageKey)
    {
        parent::__construct(__($messageKey));
    }

    public static function forDeletion(): self
    {
        return new self('apartments.errors.upcoming_stays');
    }

    public static function forUnpublish(): self
    {
        return new self('apartments.errors.upcoming_stays_unpublish');
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'apartment_has_upcoming_stays';
    }
}

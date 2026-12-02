<?php

namespace App\Exceptions\Apartment;

use App\Exceptions\DomainException;

class ApartmentHasUpcomingStaysException extends DomainException
{
    /**
     * @param  string  $messageKey  message selon l'action refusée (suppression, passage en brouillon)
     */
    public function __construct(string $messageKey = 'apartments.errors.upcoming_stays')
    {
        parent::__construct(__($messageKey));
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

<?php

namespace App\Exceptions\Amenity;

use App\Exceptions\DomainException;

/** Un équipement coché sur un logement ne se supprime pas : le décocher d'abord. */
class AmenityInUseException extends DomainException
{
    public function __construct(private readonly int $apartments)
    {
        parent::__construct(trans_choice('apartments.errors.amenity_in_use', $apartments, ['count' => $apartments]));
    }

    protected function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'amenity_in_use';
    }

    public function details(): array
    {
        return ['apartments' => $this->apartments];
    }
}

<?php

namespace App\Repositories\Eloquent;

use App\Models\Amenity;
use App\Repositories\Contracts\AmenityRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class AmenityRepository implements AmenityRepositoryInterface
{
    public function all(): Collection
    {
        return Amenity::query()->withCount('apartments')->orderBy('id')->get();
    }

    public function keyExists(string $key): bool
    {
        return Amenity::query()->where('key', $key)->exists();
    }

    public function create(array $attributes): Amenity
    {
        return Amenity::query()->create($attributes)->loadCount('apartments');
    }

    public function update(Amenity $amenity, array $attributes): Amenity
    {
        $amenity->update($attributes);

        return $amenity->loadCount('apartments');
    }

    public function apartmentCount(Amenity $amenity): int
    {
        return $amenity->apartments()->count();
    }

    public function delete(Amenity $amenity): void
    {
        $amenity->delete();
    }
}

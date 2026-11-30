<?php

namespace App\Repositories\Contracts;

use App\Models\Amenity;
use Illuminate\Database\Eloquent\Collection;

interface AmenityRepositoryInterface
{
    /**
     * Catalogue, avec le nombre de logements (non supprimés) qui cochent chaque équipement.
     *
     * @return Collection<int, Amenity>
     */
    public function all(): Collection;

    public function keyExists(string $key): bool;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Amenity;

    /**
     * Remplace toutes les traductions du libellé (une langue absente est effacée).
     *
     * @param  array<string, string>  $label
     */
    public function updateLabel(Amenity $amenity, array $label): Amenity;

    public function apartmentCount(Amenity $amenity): int;

    public function delete(Amenity $amenity): void;
}

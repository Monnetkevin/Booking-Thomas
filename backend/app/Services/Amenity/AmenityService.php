<?php

namespace App\Services\Amenity;

use App\Exceptions\Amenity\AmenityInUseException;
use App\Models\Amenity;
use App\Repositories\Contracts\AmenityRepositoryInterface;
use App\Services\Catalog\CatalogCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Catalogue des équipements que l'hôte coche pour chaque logement : l'admin les crée,
 * les renomme et supprime ceux qu'aucun logement ne coche. La clé, tirée du libellé
 * français à la création, ne change plus : elle sert dans l'adresse du filtre du site.
 */
class AmenityService
{
    public function __construct(
        private readonly AmenityRepositoryInterface $amenities,
        private readonly CatalogCache $catalog,
    ) {}

    /**
     * @return Collection<int, Amenity>
     */
    public function catalog(): Collection
    {
        return $this->amenities->all();
    }

    /**
     * @param  array<string, string>  $label
     */
    public function create(array $label): Amenity
    {
        $amenity = $this->amenities->create(['key' => $this->uniqueKey($label['fr']), 'label' => $label]);
        $this->catalog->flush();

        return $amenity;
    }

    /**
     * @param  array<string, string>  $label
     */
    public function update(Amenity $amenity, array $label): Amenity
    {
        // Remplace toutes les traductions : un anglais effacé retombe sur le français.
        $amenity = $this->amenities->update($amenity, ['label' => $label]);
        $this->catalog->flush();

        return $amenity;
    }

    public function delete(Amenity $amenity): void
    {
        $count = $this->amenities->apartmentCount($amenity);
        if ($count > 0) {
            throw new AmenityInUseException($count);
        }

        $this->amenities->delete($amenity);
        $this->catalog->flush();
    }

    /** Clé au format des équipements d'origine (« lave_linge »), suffixée si elle existe déjà. */
    private function uniqueKey(string $label): string
    {
        $base = Str::slug($label, '_') ?: 'equipement';
        $key = $base;
        for ($suffix = 2; $this->amenities->keyExists($key); $suffix++) {
            $key = "{$base}_{$suffix}";
        }

        return $key;
    }
}

<?php

namespace App\Services\Extra;

use App\Models\Extra;

/** Option retenue pour un séjour, vérifiée : disponible dans le logement, quantité permise. */
final readonly class SelectedExtra
{
    public function __construct(public Extra $extra, public int $quantity) {}

    /**
     * Heure de départ donnée au séjour par les options de départ tardif choisies : la plus
     * tardive ; null = heure du logement.
     *
     * @param  list<self>  $selected
     */
    public static function checkOutTime(array $selected): ?string
    {
        $times = array_filter(array_map(fn (self $item) => $item->extra->check_out_time, $selected));

        return $times === [] ? null : max($times);
    }
}

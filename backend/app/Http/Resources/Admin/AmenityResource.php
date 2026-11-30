<?php

namespace App\Http\Resources\Admin;

use App\Models\Amenity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Amenity
 */
class AmenityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'label' => $this->getTranslations('label'),
            'icon' => $this->icon,
            // Logements qui cochent l'équipement : la suppression est refusée au-dessus de 0.
            'apartments_count' => $this->whenCounted('apartments'),
        ];
    }
}

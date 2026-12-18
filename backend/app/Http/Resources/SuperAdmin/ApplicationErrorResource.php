<?php

namespace App\Http\Resources\SuperAdmin;

use App\Support\ApplicationError;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ApplicationError $resource
 */
class ApplicationErrorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'occurred_at' => $this->resource->occurredAt->toIso8601String(),
            'level' => $this->resource->level,
            'message' => $this->resource->message,
            'exception' => $this->resource->exception,
            'location' => $this->resource->location,
        ];
    }
}

<?php

namespace App\Http\Resources\SuperAdmin;

use App\Support\SecurityLogEntry;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SecurityLogEntry $resource
 */
class SecurityLogEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'occurred_at' => $this->resource->occurredAt->toIso8601String(),
            'event' => $this->resource->event->value,
            'email' => $this->resource->email,
            'ip' => $this->resource->ip,
            /** Navigateur et système lisibles (« Firefox sur Windows »). */
            'device' => $this->resource->userAgent === null ? null : UserAgent::describe($this->resource->userAgent),
        ];
    }
}

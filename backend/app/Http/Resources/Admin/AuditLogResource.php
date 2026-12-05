<?php

namespace App\Http\Resources\Admin;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entrée du journal pour le super admin : qui, quoi, quand, d'où ; le détail avant/après pour
 * les actions sur les comptes seulement ({@see AuditAction::showsDetails()}).
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'user' => $this->user?->name,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'before' => $this->action->showsDetails() ? $this->before : null,
            'after' => $this->action->showsDetails() ? $this->after : null,
            'ip' => $this->ip,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}

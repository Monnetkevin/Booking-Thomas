<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Rules\PersonName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Nom d'un compte, activation ou désactivation, rôle parmi ceux que l'auteur gère. */
class UpdateUserRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:100', PersonName::RULE],
            'is_active' => ['sometimes', 'boolean'],
            'role' => ['sometimes', 'string', Rule::in($this->actorRole()->manageableValues())],
        ];
    }

    /**
     * @return array{name?: string, is_active?: bool, role?: UserRole}
     */
    public function accountData(): array
    {
        // Booléens stricts : « 0 » ou "false" ne doivent pas contourner les garde-fous du service.
        $data = [];
        if ($this->has('name')) {
            $data['name'] = $this->string('name')->toString();
        }
        if ($this->has('is_active')) {
            $data['is_active'] = $this->boolean('is_active');
        }
        if ($this->has('role')) {
            $data['role'] = UserRole::from($this->string('role')->toString());
        }

        return $data;
    }

    private function actorRole(): UserRole
    {
        /** @var User $actor */
        $actor = $this->user();

        return $actor->role;
    }
}

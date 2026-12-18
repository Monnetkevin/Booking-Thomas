<?php

namespace App\Http\Requests\Admin\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Rules\PersonName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Invitation d’un compte : nom, e-mail (unique, sans tenir compte de la casse), rôle parmi ceux
 * que l’auteur gère (le ménage pour l’admin, admin pour le super admin), le premier par défaut.
 */
class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', PersonName::RULE],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
            'role' => ['sometimes', 'string', Rule::in($this->actorRole()->manageableValues())],
        ];
    }

    public function role(): UserRole
    {
        return UserRole::from($this->validated('role', $this->actorRole()->manageableValues()[0] ?? ''));
    }

    private function actorRole(): UserRole
    {
        /** @var User $actor */
        $actor = $this->user();

        return $actor->role;
    }
}

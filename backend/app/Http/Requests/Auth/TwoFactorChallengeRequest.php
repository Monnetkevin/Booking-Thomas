<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/** Second facteur à la connexion : code de l'application ou code de secours. */
class TwoFactorChallengeRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20'],
            'remember_device' => ['sometimes', 'boolean'],
        ];
    }
}

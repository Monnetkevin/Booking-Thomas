<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
            // Défi anti-robot, exigé après 3 échecs depuis la même adresse IP.
            'captcha_token' => ['nullable', 'string', 'max:2048'],
        ];
    }
}

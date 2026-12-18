<?php

namespace App\Exceptions\Users;

use App\Exceptions\DomainException;

/**
 * Trop d'échecs de connexion depuis cette adresse IP : le défi anti-robot (Turnstile) est
 * exigé avant de vérifier le mot de passe.
 */
class CaptchaRequiredException extends DomainException
{
    public function __construct()
    {
        parent::__construct(__('auth.captcha_required', [], 'fr'));
    }

    protected function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'captcha_required';
    }
}

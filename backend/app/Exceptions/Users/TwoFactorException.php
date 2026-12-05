<?php

namespace App\Exceptions\Users;

use App\Exceptions\DomainException;

/**
 * Double authentification : déjà activée (elle ne se refait pas, seul le super admin la
 * réinitialise), pas encore commencée, ou pas activée (codes de secours).
 */
class TwoFactorException extends DomainException
{
    public function __construct(private readonly string $reason, private readonly int $httpStatus)
    {
        parent::__construct(__("users.two_factor.$reason", [], 'fr'));
    }

    public static function alreadyEnabled(): self
    {
        return new self('already_enabled', 409);
    }

    public static function notStarted(): self
    {
        return new self('not_started', 422);
    }

    public static function notEnabled(): self
    {
        return new self('not_enabled', 422);
    }

    /** Mot de passe vérifié il y a plus de 5 minutes, ou jamais : tout recommencer. */
    public static function sessionExpired(): self
    {
        return new self('session_expired', 422);
    }

    protected function status(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): string
    {
        return "two_factor_$this->reason";
    }
}

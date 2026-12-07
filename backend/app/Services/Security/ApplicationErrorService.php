<?php

namespace App\Services\Security;

use App\Repositories\Contracts\ApplicationErrorRepositoryInterface;
use App\Support\ApplicationError;

/** Erreurs récentes du serveur, pour l'espace sécurité du super admin. */
class ApplicationErrorService
{
    /** Erreurs affichées au plus. */
    public const LIMIT = 100;

    /** Jours de fichiers lus (le canal en garde 30). */
    public const DAYS = 7;

    public function __construct(private readonly ApplicationErrorRepositoryInterface $errors) {}

    /**
     * @return list<ApplicationError>
     */
    public function recent(): array
    {
        return $this->errors->latest(self::LIMIT, self::DAYS);
    }
}

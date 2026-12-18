<?php

namespace App\Repositories\Contracts;

use App\Support\ApplicationError;

interface ApplicationErrorRepositoryInterface
{
    /**
     * Erreurs les plus récentes d'abord, au plus $limit, sur les $days derniers jours.
     *
     * @return list<ApplicationError>
     */
    public function latest(int $limit, int $days): array;
}

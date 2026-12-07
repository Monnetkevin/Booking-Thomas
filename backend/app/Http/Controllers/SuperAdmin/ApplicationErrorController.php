<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SuperAdmin\ApplicationErrorResource;
use App\Services\Security\ApplicationErrorService;
use App\Support\ApplicationError;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Erreurs récentes du serveur (lecture seule). */
class ApplicationErrorController extends Controller
{
    public function __construct(private readonly ApplicationErrorService $errors) {}

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', ApplicationError::class);

        return ApplicationErrorResource::collection($this->errors->recent());
    }
}

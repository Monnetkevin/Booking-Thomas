<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SuperAdmin\SecurityLogEntryResource;
use App\Services\Security\SecurityLogService;
use App\Support\SecurityLogEntry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Journal de sécurité (lecture seule). */
class SecurityLogController extends Controller
{
    public function __construct(private readonly SecurityLogService $log) {}

    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', SecurityLogEntry::class);

        return SecurityLogEntryResource::collection($this->log->recent());
    }
}

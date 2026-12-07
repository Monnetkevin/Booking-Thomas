<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Users\StoreUserRequest;
use App\Http\Requests\Admin\Users\UpdateUserRequest;
use App\Http\Resources\Admin\AccountResource;
use App\Models\User;
use App\Services\Security\TwoFactor\TwoFactorService;
use App\Services\Users\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Comptes du back-office : invitation, activation, lien de mot de passe. Servi sous /api/admin
 * (l'admin gère le ménage) et /api/superadmin (le super admin gère les admins).
 */
class UserController extends Controller
{
    public function __construct(
        private readonly UserService $users,
        private readonly TwoFactorService $twoFactor,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        /** @var User $actor */
        $actor = $request->user();

        return AccountResource::collection($this->users->list($actor));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        Gate::authorize('create', User::class);

        $user = $this->users->invite($request->string('name')->toString(), $request->string('email')->toString(), $request->role());

        return (new AccountResource($user))->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): AccountResource
    {
        Gate::authorize('update', $user);

        return new AccountResource($this->users->update($user, $request->accountData()));
    }

    /** Le compte devra réactiver sa double authentification (téléphone perdu…). Super admin seul. */
    public function resetTwoFactor(User $user): Response
    {
        Gate::authorize('resetTwoFactor', $user);

        $this->twoFactor->reset($user);

        return response()->noContent();
    }

    public function sendPasswordReset(User $user): Response
    {
        Gate::authorize('update', $user);

        $this->users->sendPasswordReset($user);

        return response()->noContent();
    }
}

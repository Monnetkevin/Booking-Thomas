<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ConfirmPasswordRequest;
use App\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Models\User;
use App\Services\Security\TwoFactor\TwoFactorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Double authentification du compte connecté : activation et codes de secours. */
class TwoFactorController extends Controller
{
    public function __construct(private readonly TwoFactorService $twoFactor) {}

    /**
     * Secret et QR code à scanner, mot de passe exigé (une session volée ne suffit pas pour
     * enrôler son application) ; la double authentification n'est active qu'au premier code.
     */
    public function store(ConfirmPasswordRequest $request): JsonResponse
    {
        $user = $this->self($request);
        $setup = $this->twoFactor->start($user, $request->string('password')->toString());

        return response()->json(['data' => $setup]);
    }

    public function confirm(ConfirmTwoFactorRequest $request): JsonResponse
    {
        $user = $this->self($request);

        return response()->json(['data' => ['recovery_codes' => $this->twoFactor->confirm($user, $request->string('code')->toString())]]);
    }

    public function recoveryCodes(ConfirmPasswordRequest $request): JsonResponse
    {
        $user = $this->self($request);
        $codes = $this->twoFactor->regenerateRecoveryCodes($user, $request->string('password')->toString());

        return response()->json(['data' => ['recovery_codes' => $codes]]);
    }

    private function self(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        Gate::authorize('manageTwoFactor', $user);

        return $user;
    }
}

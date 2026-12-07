<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\TwoFactorChallengeRequest;
use App\Http\Resources\UserResource;
use App\Models\UserDevice;
use App\Services\AuthService;
use App\Services\LoginResult;
use App\Services\Security\DeviceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Authentification de la SPA par cookie de session (Sanctum, garde « web »).
 * La SPA appelle d'abord GET /sanctum/csrf-cookie, puis POST /api/auth/login, et si la
 * réponse est 202 « two_factor_required », POST /api/auth/two-factor avec le code.
 */
class SessionController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function store(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            email: $request->string('email')->toString(),
            password: $request->string('password')->toString(),
            remember: $request->boolean('remember'),
            ip: $request->ip(),
            userAgent: $request->userAgent(),
            deviceToken: $this->cookie($request),
            captchaToken: $request->string('captcha_token')->toString() ?: null,
        );

        if ($result->twoFactorRequired) {
            return response()->json([
                'code' => 'two_factor_required',
                'remember_device_allowed' => $result->user->role->allowsTrustedDevices(),
            ], 202);
        }

        return $this->authenticated($request, $result);
    }

    public function twoFactor(TwoFactorChallengeRequest $request): JsonResponse
    {
        $result = $this->auth->completeTwoFactor(
            code: $request->string('code')->toString(),
            rememberDevice: $request->boolean('remember_device'),
            deviceToken: $this->cookie($request),
            userAgent: $request->userAgent(),
            ip: $request->ip(),
        );

        return $this->authenticated($request, $result);
    }

    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function destroy(Request $request): Response
    {
        $this->auth->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /** Profil du compte connecté, et cookie de l'appareil (un an, HttpOnly) pour le reconnaître. */
    private function authenticated(Request $request, LoginResult $result): JsonResponse
    {
        // Nouvel identifiant de session après connexion (fixation de session).
        $request->session()->regenerate();

        return (new UserResource($result->user))->response()->withCookie(cookie(
            name: DeviceService::COOKIE,
            value: (string) $result->deviceToken,
            minutes: UserDevice::KEEP_DAYS * 24 * 60,
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    private function cookie(Request $request): ?string
    {
        $value = $request->cookie(DeviceService::COOKIE);

        return is_string($value) ? $value : null;
    }
}

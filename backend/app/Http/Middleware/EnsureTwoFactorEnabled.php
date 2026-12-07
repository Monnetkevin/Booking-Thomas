<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage : ->middleware('two-factor'), après auth et role. Un admin ou le super admin sans double
 * authentification activée reçoit 403 « two_factor_setup_required » : seules la session et
 * l'activation lui restent ouvertes. Le ménage, pour qui elle est facultative, passe.
 */
class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->needsTwoFactorSetup()) {
            return response()->json([
                'message' => __('users.two_factor.setup_required', [], 'fr'),
                'code' => 'two_factor_setup_required',
            ], 403);
        }

        return $next($request);
    }
}

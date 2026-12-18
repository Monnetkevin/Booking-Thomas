<?php

use App\Exceptions\DatesUnavailableException;
use App\Exceptions\DomainException;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Authentification de la SPA par cookie de session (Sanctum), même domaine que l'API.
        $middleware->statefulApi();
        // Pas de route « login » côté Laravel : un visiteur non connecté reçoit un 401 JSON
        // sur l'API (même pour un téléchargement PDF ou CSV), la SPA l'envoie vers sa connexion.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/admin/connexion');
        $middleware->alias(['role' => EnsureUserHasRole::class, 'two-factor' => EnsureTwoFactorEnabled::class]);
        $middleware->api(append: [SetLocaleFromRequest::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Contrainte d'exclusion PostgreSQL : « ces dates ne sont plus disponibles » (409).
        $exceptions->map(fn (QueryException $e) => DatesUnavailableException::isExclusionViolation($e)
            ? DatesUnavailableException::from($e)
            : $e);

        // Règle métier refusée (422, 409…) : réponse normale au client, pas une erreur du
        // serveur. Ni journalisée ni envoyée par e-mail d'alerte.
        $exceptions->dontReport(DomainException::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

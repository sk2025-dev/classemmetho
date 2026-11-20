<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureUtf8Encoding;
use App\Http\Middleware\ApiUtf8Encoding;
use App\Http\Middleware\EnsureFimecoResponsable;
use App\Http\Middleware\EnsureFimecoPointFocal;
use App\Http\Middleware\EnsureDataConsentValidated;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'conducteur/inscriptions/*/approve',
            'conducteur/inscriptions/*/reject',
            'conducteur/dashboard/inscriptions/*/approve',
            'conducteur/dashboard/inscriptions/*/reject',
        ]);

        $middleware->web(prepend: [
            EnsureUtf8Encoding::class,
        ], append: [
            \App\Http\Middleware\SacrementLegacyGuard::class,
            HandleInertiaRequests::class,
            EnsureDataConsentValidated::class,
        ]);

        $middleware->api(prepend: [
            ApiUtf8Encoding::class,
        ]);

        $middleware->statefulApi();

        $middleware->alias([
            'role' => CheckRole::class,
            'fimeco' => EnsureFimecoResponsable::class,
            'fimeco.classe' => EnsureFimecoPointFocal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Réponse JSON propre pour 429 Too Many Requests sur les routes API
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException $e, \Illuminate\Http\Request $request) {
            if ($request->is('api/*') || $request->wantsJson()) {
                $retryAfter = $e->getHeaders()['Retry-After'] ?? 60;
                return response()->json([
                    'message' => 'Trop de requêtes. Veuillez patienter avant de réessayer.',
                    'retry_after' => (int) $retryAfter,
                ], 429)->header('Retry-After', (string) $retryAfter);
            }
        });
    })->create();

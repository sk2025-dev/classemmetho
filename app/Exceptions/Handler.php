<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Illuminate\Session\TokenMismatchException;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Rendu personnalisé pour les requêtes Inertia / Web
        $this->renderable(function (Throwable $e, $request) {
            // Ne pas intercepter les requêtes API/JSON qui attendent une réponse JSON
            if ($request->expectsJson() || $request->is('api/*')) {
                return null;
            }

            // Récupérer le code de statut HTTP
            $status = $this->getStatusCode($e);

            // Ne traiter que les erreurs HTTP 400+ et 500+
            if ($status < 400) {
                return null;
            }

            // En local avec debug, laisser la page de debug pour 500
            if ($status === 500 && app()->environment('local') && config('app.debug')) {
                return null;
            }

            // Message personnalisé selon le code d'erreur
            $message = $this->getErrorMessage($status, $e);

            // Rendre la page d'erreur Inertia
            return response()->json(
                ['status' => $status, 'message' => $message],
                $status
            )->header('X-Inertia', 'true')
                ->header('X-Inertia-Location', $request->fullUrl());
        });
    }

    /**
     * Render an exception into an HTTP response.
     */
    public function render($request, Throwable $exception)
    {
        // Gérer les exceptions de contrainte UNIQUE
        if ($exception instanceof \App\Exceptions\UniqueConstraintViolationException) {
            return response()->json([
                'success' => false,
                'message' => $exception->getHumanMessage(),
                'field' => $exception->getField(),
                'value' => $exception->getValue(),
                'type' => 'UniqueConstraintViolation',
                'errors' => [$exception->toArray()],
                'timestamp' => now()->toIso8601String(),
            ], 422);
        }

        // Gérer les erreurs QueryException (erreurs DB)
        if ($exception instanceof QueryException) {
            // Vérifier si c'est une erreur UNIQUE
            if (strpos($exception->getMessage(), 'Duplicate entry') !== false) {
                // Extraire l'info de l'erreur
                preg_match("/Duplicate entry '(.+?)' for key '(.+?)'/", $exception->getMessage(), $matches);
                $value = $matches[1] ?? 'Unknown';
                $key = $matches[2] ?? 'Unknown';

                // Extraire le nom du champ du nom de la clé
                // Format: table_field_unique => field
                preg_match('/([a-z_]+)_unique/', $key, $fieldMatches);
                $field = $fieldMatches[1] ?? 'email';

                return response()->json([
                    'success' => false,
                    'message' => "La valeur '$value' existe déjà dans la base de données.",
                    'field' => $field,
                    'value' => $value,
                    'type' => 'DatabaseConstraintViolation',
                    'timestamp' => now()->toIso8601String(),
                ], 422);
            }
        }

        // Gérer les ValidationException (validations Laravel)
        if ($exception instanceof ValidationException) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'type' => 'ValidationError',
                'errors' => $exception->errors(),
                'timestamp' => now()->toIso8601String(),
            ], 422);
        }

        // Gérer les erreurs 419 (CSRF Token Mismatch) pour les requêtes web
        if ($exception instanceof TokenMismatchException) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Votre session a expiré. Veuillez actualiser la page et réessayer.',
                ], 419);
            }
            return response()->json(
                ['status' => 419, 'message' => 'Votre session a expiré par mesure de sécurité. Veuillez actualiser la page et réessayer.'],
                419
            )->header('X-Inertia', 'true')
                ->header('X-Inertia-Location', $request->fullUrl());
        }

        // Gérer ModelNotFoundException -> 404
        if ($exception instanceof ModelNotFoundException) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Ressource non trouvée.',
                ], 404);
            }
        }

        // Gérer AuthenticationException -> 401
        if ($exception instanceof AuthenticationException) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Authentification requise.',
                ], 401);
            }
        }

        // Gérer AuthorizationException -> 403
        if ($exception instanceof AuthorizationException) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Accès refusé. Vous n\'avez pas les autorisations nécessaires.',
                ], 403);
            }
        }

        // Gérer TooManyRequestsHttpException -> 429
        if ($exception instanceof TooManyRequestsHttpException) {
            $retryAfter = $exception->getHeaders()['Retry-After'] ?? 60;
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Trop de requêtes. Veuillez patienter avant de réessayer.',
                    'retry_after' => (int) $retryAfter,
                ], 429)->header('Retry-After', (string) $retryAfter);
            }
        }

        return parent::render($request, $exception);
    }

    /**
     * Obtenir le code de statut HTTP de l'exception
     */
    protected function getStatusCode(Throwable $e): int
    {
        if ($e instanceof HttpException) {
            return $e->getStatusCode();
        }

        if ($e instanceof TokenMismatchException) {
            return 419;
        }

        if ($e instanceof ModelNotFoundException) {
            return 404;
        }

        if ($e instanceof AuthenticationException) {
            return 401;
        }

        if ($e instanceof AuthorizationException) {
            return 403;
        }

        if ($e instanceof ValidationException) {
            return 422;
        }

        if ($e instanceof TooManyRequestsHttpException) {
            return 429;
        }

        if ($e instanceof QueryException) {
            return 500;
        }

        return 500;
    }

    /**
     * Obtenir le message d'erreur personnalisé selon le code de statut
     */
    protected function getErrorMessage(int $status, Throwable $e): string
    {
        return match ($status) {
            400 => 'La demande envoyée n\'a pas pu être comprise. Vérifiez les informations saisies et réessayez.',
            401 => 'Votre session a expiré ou vous devez être connecté pour accéder à cette page.',
            403 => 'Vous n\'avez pas les autorisations nécessaires pour accéder à cette ressource.',
            404 => 'La page ou le document que vous recherchez n\'existe pas ou a été déplacé.',
            405 => 'La méthode demandée n\'est pas autorisée pour cette ressource.',
            419 => 'Votre session a expiré par mesure de sécurité. Veuillez actualiser la page et réessayer.',
            422 => 'Les données fournies ne sont pas valides.',
            429 => 'Vous avez effectué trop de requêtes en peu de temps. Veuillez patienter quelques instants avant de réessayer.',
            500 => 'Une erreur technique inattendue s\'est produite. Notre équipe en a été informée.',
            502, 503, 504 => 'L\'application est actuellement en maintenance ou temporairement surchargée. Merci de réessayer dans quelques minutes.',
            default => 'Une erreur est survenue. Veuillez réessayer plus tard.',
        };
    }
}
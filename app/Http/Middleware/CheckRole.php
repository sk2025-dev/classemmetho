<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        if (!Auth::check()) {
            return redirect('/login');
        }

        $user = Auth::user();
        $userRole = trim((string) $user->role);
        $isFamilyResponsible = (bool) ($user->is_family_responsible ?? false);

        // Mapper certains rôles vers un rôle effectif pour partager les mêmes accès.
        $effectiveRole = $userRole;
        if (in_array($userRole, ['pasteur', 'responsable'], true)) {
            $effectiveRole = 'responsable_famille';
        } elseif ($userRole === 'tresorier') {
            $effectiveRole = 'membre_famille';
        }

        if ($userRole === 'admin') {
            return $next($request);
        }

        if (
            in_array($effectiveRole, $roles, true) ||
            in_array($userRole, $roles, true) ||
            ($isFamilyResponsible && in_array('responsable_famille', $roles, true))
        ) {
            return $next($request);
        }

        // Le bureau_conducteur a accès aux routes du conducteur
        // Traité comme un conducteur à part entière (routes, middlewares et vérifications internes)
        if ($userRole === 'bureau_conducteur' && in_array('conducteur', $roles, true)) {
            return $next($request);
        }

        // Le bureau_conducteur a aussi accès aux routes bureau_conducteur
        if ($userRole === 'bureau_conducteur' && in_array('bureau_conducteur', $roles, true)) {
            return $next($request);
        }

        // Un responsable de famille (rôle réel, pas effectiveRole) a aussi les droits d'un membre de famille
        // Cela ne doit pas s'appliquer aux pasteurs qui ont effectiveRole = responsable_famille
        if ($userRole === 'responsable_famille' && in_array('membre_famille', $roles, true)) {
            return $next($request);
        }

        // Le conducteur désigné président des conducteurs (via is_president_conducteurs) accède aussi au module Bureau des Conducteurs.
        if (in_array('bureau_conducteur', $roles, true) && $user->isPresidentConducteurs()) {
            return $next($request);
        }

        // Le membre/responsable de famille désigné secrétariat accède aussi au module
        // Secrétariat, en plus de son espace habituel (désignation, pas un rôle exclusif).
        if (in_array('secretariat', $roles, true) && (bool) ($user->is_secretariat ?? false)) {
            return $next($request);
        }

        // Le membre/responsable de famille désigné trésorier accède aux routes trésorier (role:conducteur)
        // Vérifie la fonction unique ET les fonctions multiples (pivot)
        if (in_array('conducteur', $roles, true) && in_array($userRole, ['membre_famille', 'responsable_famille'], true)) {
            $fonctionNom = strtolower(trim((string) ($user->fonction?->nom ?? '')));
            $normalizedMultiFonctions = $user->fonctions->map(function ($f) {
                return strtolower(trim((string) $f->nom));
            })->toArray();

            if (in_array($fonctionNom, ['trésorier', 'tresorier'], true)
                || in_array('trésorier', $normalizedMultiFonctions, true)
                || in_array('tresorier', $normalizedMultiFonctions, true)) {
                return $next($request);
            }
        }

        abort(403, 'Accès non autorisé pour ce rôle.');
    }
}

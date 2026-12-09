<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\PhotoHelper;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class LoginController extends Controller
{
    /**
     * Afficher le formulaire de connexion
     */
    public function show()
    {
        return Inertia::render('login');
    }

    /**
     * Authentifier l'utilisateur et le connecter avec blocage progressif
     * Clé : code_membre|ip (normalisée)
     * 1-2 échecs : pas de blocage, message tentatives restantes
     * 3e échec : 30s, puis doublement (60s, 120s, 240s...), max 900s
     */
    public function login(Request $request)
    {
        Log::info('Login attempt received');

        // Validation
        $request->validate([
            'code_membre' => ['required', 'string'],
            'password' => ['required', 'string'],
            'redirect_to' => ['nullable', 'string', 'max:2048'],
        ], [
            'code_membre.required' => 'Veuillez entrer votre code membre.',
            'password.required' => 'Le mot de passe est requis.',
        ]);

        $login = trim((string) $request->input('code_membre'));
        $normalizedLogin = mb_strtoupper($login);
        $password = $request->input('password');

        // Clé de blocage : IP seulement (anti-énumération code_membre)
        // + hash code_membre pour suivi tentatives par utilisateur (sans exposer l'IP)
        $ip = $request->ip();
        $codeHash = hash_hmac('sha256', $normalizedLogin, config('app.key'));
        $throttleKey = 'login_throttle:' . $codeHash . '|' . $ip;

        // Vérifier si bloqué avant toute tentative
        $blocked = $this->checkThrottle($throttleKey);
        if ($blocked) {
            return $this->throttleResponse($request, $blocked);
        }

        // Chercher par code membre (incluant soft-deleted), en ignorant les espaces de bord et la casse
        $user = User::withTrashed()
            ->whereRaw('UPPER(TRIM(code_membre)) = ?', [$normalizedLogin])
            ->first();

        // Message générique pour éviter l'énumération d'utilisateurs
        $genericErrorMessage = 'Code membre ou mot de passe incorrect.';

        // Utilisateur non trouvé
        if (!$user) {
            Log::warning('Login attempt with non-existent member code');
            $throttleResult = $this->recordFailedAttempt($throttleKey);

            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                if ($throttleResult['is_blocked']) {
                    return response()->json([
                        'message' => $throttleResult['message'],
                        'retry_after' => $throttleResult['remaining'],
                    ], 429)->header('Retry-After', (string) $throttleResult['remaining']);
                }
                return response()->json(['message' => $throttleResult['message']], 422);
            }

            if ($throttleResult['is_blocked']) {
                throw ValidationException::withMessages([
                    'code_membre' => $throttleResult['message'],
                ]);
            }

            throw ValidationException::withMessages([
                'code_membre' => $throttleResult['message'],
            ]);
        }

        // Vérifier si le compte est soft-deleted
        if ($user->trashed()) {
            Log::warning('Login attempt on deleted account', ['user_id' => $user->id]);
            $throttleResult = $this->recordFailedAttempt($throttleKey);

            $deletedMessage = 'Ce compte a été supprimé. Veuillez contacter l administrateur.';

            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                if ($throttleResult['is_blocked']) {
                    return response()->json([
                        'message' => $throttleResult['message'],
                        'retry_after' => $throttleResult['remaining'],
                    ], 429)->header('Retry-After', (string) $throttleResult['remaining']);
                }
                return response()->json(['message' => $deletedMessage], 422);
            }

            throw ValidationException::withMessages([
                'code_membre' => $deletedMessage,
            ]);
        }

        // Vérifier le mot de passe
        if (! $this->passwordMatches($password, (string) $user->password)) {
            Log::warning('Failed login attempt', ['user_id' => $user->id]);
            $throttleResult = $this->recordFailedAttempt($throttleKey);

            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                if ($throttleResult['is_blocked']) {
                    return response()->json([
                        'message' => $throttleResult['message'],
                        'retry_after' => $throttleResult['remaining'],
                    ], 429)->header('Retry-After', (string) $throttleResult['remaining']);
                }
                return response()->json(['message' => $throttleResult['message']], 422);
            }

            if ($throttleResult['is_blocked']) {
                throw ValidationException::withMessages([
                    'password' => $throttleResult['message'],
                ]);
            }

            throw ValidationException::withMessages([
                'password' => $throttleResult['message'],
            ]);
        }

        // Vérifier si le compte est actif
        $isInactiveByStatus = in_array(
            strtolower((string) ($user->status ?? $user->statut ?? 'active')),
            ['inactive', 'inactif'],
            true
        );

        if ((isset($user->is_active) && $user->is_active === false) || $isInactiveByStatus) {
            Log::warning('Login attempt on inactive account', ['user_id' => $user->id]);
            $throttleResult = $this->recordFailedAttempt($throttleKey);

            $inactiveMessage = 'Ce compte est inactif. Veuillez contacter l administrateur.';

            if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                if ($throttleResult['is_blocked']) {
                    return response()->json([
                        'message' => $throttleResult['message'],
                        'retry_after' => $throttleResult['remaining'],
                    ], 429)->header('Retry-After', (string) $throttleResult['remaining']);
                }
                return response()->json(['message' => $inactiveMessage], 422);
            }

            throw ValidationException::withMessages([
                'code_membre' => $inactiveMessage,
            ]);
        }

        // Succès : réinitialiser le compteur de blocage
        $this->clearThrottle($throttleKey);

        // Authentifier l'utilisateur
        Auth::login($user);

        // Regénérer la session pour la sécurité
        $request->session()->regenerate();

        // Logger la connexion
        Log::info('User logged in successfully', [
            'user_id' => $user->id,
        ]);

        // Mettre à jour last_login_at
        $user->update(['last_login_at' => now()]);

        // Déterminer la route de redirection selon le rôle
        $redirectRoute = match ($user->role) {
            'admin' => 'admin.dashboard',
            'conducteur' => 'conducteur.dashboard',
            'bureau_conducteur' => 'conducteur.dashboard',
            'responsable_famille' => 'responsable_famille.dashboard',
            'pasteur' => 'pasteur.dashboard',
            'membre_famille' => 'membre_famille.dashboard',
            'tresorier' => 'membre_famille.dashboard',
            default => 'dashboard',
        };

        $redirectUrl = route($redirectRoute);
        $requestedRedirect = trim((string) $request->input('redirect_to', ''));

        if (
            $requestedRedirect !== ''
            && $this->isSafeLocalRedirect($requestedRedirect)
            && $this->canUseCustomRedirect($user, $requestedRedirect)
        ) {
            $redirectUrl = $requestedRedirect;
        }

        // Si c'est une requête JSON/AJAX (fetch depuis le login)
        if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json([
                'success' => true,
                'message' => 'Authentification réussie',
                'user' => [
                    'id' => $user->id,
                    'prenom' => $user->prenom,
                    'nom' => $user->nom,
                    'email' => $user->email,
                    'code_membre' => $user->code_membre,
                    'identifier' => $user->identifier,
                    'role' => $user->role,
                    'photo_url' => $user->profile_photo_url
                        ?: PhotoHelper::getImageUrl($user->photo_path),
                ],
                'redirect_url' => $redirectUrl
            ], 200);
        }

        // Redirection classique avec les données en session flash
        return redirect()->to($redirectUrl)
            ->with('success', 'Bienvenue ' . $user->nom . '!')
            ->with('just_logged_in', true)
            ->with('user_welcome_name', $user->nom);
    }

    /**
     * Vérifier si la clé est bloquée
     * Retourne null si non bloqué, ou ['available_at', 'remaining_seconds'] si bloqué
     */
    private function checkThrottle(string $key): ?array
    {
        $data = Cache::get($key);

        if (! $data) {
            return null;
        }

        $availableAt = $data['available_at'] ?? 0;
        $now = time();

        // Si pas de blocage programmé (available_at = 0), pas de blocage
        if ($availableAt === 0) {
            return null;
        }

        // Blocage actif ?
        if ($now < $availableAt) {
            return [
                'available_at' => $availableAt,
                'remaining' => $availableAt - $now,
            ];
        }

        // Blocage expiré : lever le blocage mais conserver le compteur attempts
        $data['available_at'] = 0;
        Cache::put($key, $data, 3600);
        return null;
    }

    /**
     * Enregistrer une tentative échouée et calculer le prochain blocage
     * Retourne ['attempts', 'available_at', 'remaining', 'is_blocked', 'message']
     * 1-2 échecs : pas de blocage, message avec tentatives restantes
     * 3e+ : bloque, retourne 429 avec retry_after
     */
    private function recordFailedAttempt(string $key): array
    {
        $data = Cache::get($key, [
            'attempts' => 0,
            'available_at' => 0,
        ]);

        $data['attempts'] = ($data['attempts'] ?? 0) + 1;
        $attempts = $data['attempts'];

        // Blocage progressif à partir du 3e échec
        $isBlocked = false;
        $remaining = 0;
        $message = '';

        if ($attempts >= 3) {
            $delay = min(30 * (2 ** ($attempts - 3)), 900);
            $data['available_at'] = time() + $delay;
            $isBlocked = true;
            $remaining = $delay;
            $message = "Identifiants incorrects. Trop de tentatives : veuillez patienter {$remaining} seconde(s) avant de réessayer.";
        } else {
            $remainingAttempts = 3 - $attempts;
            $message = "Identifiants incorrects. Il vous reste {$remainingAttempts} tentative(s) avant blocage temporaire.";
        }

        Cache::put($key, $data, 3600);

        return [
            'attempts' => $attempts,
            'available_at' => $data['available_at'] ?? 0,
            'remaining' => $remaining,
            'is_blocked' => $isBlocked,
            'message' => $message,
        ];
    }

    /**
     * Réinitialiser complètement le compteur de blocage
     */
    private function clearThrottle(string $key): void
    {
        Cache::forget($key);
    }

    /**
     * Réponse de blocage (429) avec message clair et header Retry-After
     */
    private function throttleResponse(Request $request, array $blocked)
    {
        $remaining = $blocked['remaining'];
        $minutes = (int) ceil($remaining / 60);

        $message = "Trop de tentatives de connexion. Veuillez patienter {$remaining} seconde(s) avant de réessayer.";
        if ($minutes > 1) {
            $message = "Trop de tentatives de connexion. Veuillez patienter {$minutes} minute(s) avant de réessayer.";
        }

        $response = [
            'message' => $message,
            'retry_after' => $remaining,
        ];

        if ($request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json($response, 429)
                ->header('Retry-After', (string) $remaining)
                ->header('X-RateLimit-Reset', (string) $blocked['available_at']);
        }

        // Pour les requêtes web classiques, on lance une ValidationException avec le message
        throw ValidationException::withMessages([
            'code_membre' => $message,
        ]);
    }

    private function isSafeLocalRedirect(string $redirect): bool
    {
        if (str_starts_with($redirect, 'http://') || str_starts_with($redirect, 'https://') || str_starts_with($redirect, '//')) {
            return false;
        }

        return str_starts_with($redirect, '/');
    }

    private function canUseCustomRedirect(User $user, string $redirect): bool
    {
        $normalized = mb_strtolower($redirect);

        if (str_contains($normalized, '/membre-famille/tresorerie')) {
            return in_array($user->role, ['membre_famille', 'tresorier'], true);
        }

        return true;
    }

    private function passwordMatches(string $password, string $hashedPassword): bool
    {
        return Hash::check($password, $hashedPassword);
    }

    /**
     * Déconnecter l'utilisateur
     */
    public function logout(Request $request)
    {
        Log::info('User logged out', ['user_id' => Auth::id()]);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Vous avez été déconnecté.');
    }
}
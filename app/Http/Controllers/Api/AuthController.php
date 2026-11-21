<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Authentifie via code_membre + password et retourne un token Sanctum.
     * Destiné aux clients sans session navigateur partagée (appli mobile, scripts).
     * Blocage progressif : 1-2 échecs = pas de blocage, 3e = 30s, puis doublement max 15min.
     */
    public function login(Request $request)
    {
        $request->validate([
            'code_membre' => ['required', 'string'],
            'password'    => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $normalizedLogin = mb_strtoupper(trim((string) $request->input('code_membre')));

        // Clé de blocage : IP seulement + hash code_membre (anti-énumération)
        $ip = $request->ip();
        $codeHash = hash_hmac('sha256', $normalizedLogin, config('app.key'));
        $throttleKey = 'api_login_throttle:' . $codeHash . '|' . $ip;

        // Vérifier si bloqué avant toute tentative
        $blocked = $this->checkThrottle($throttleKey);
        if ($blocked) {
            return $this->throttleResponse($request, $blocked);
        }

        $user = User::withTrashed()
            ->whereRaw('UPPER(TRIM(code_membre)) = ?', [$normalizedLogin])
            ->first();

        $genericErrorMessage = 'Code membre ou mot de passe incorrect.';

        if (!$user || $user->trashed() || !Hash::check((string) $request->input('password'), (string) $user->password)) {
            Log::warning('API login failed');
            $throttleResult = $this->recordFailedAttempt($throttleKey);

            if ($throttleResult['is_blocked']) {
                return response()->json([
                    'message' => $throttleResult['message'],
                    'retry_after' => $throttleResult['remaining'],
                ], 429)->header('Retry-After', (string) $throttleResult['remaining']);
            }

            throw ValidationException::withMessages([
                'code_membre' => $throttleResult['message'],
            ]);
        }

        $isInactiveByStatus = in_array(
            strtolower((string) ($user->status ?? 'active')),
            ['inactive', 'inactif'],
            true
        );

        if ((isset($user->is_active) && $user->is_active === false) || $isInactiveByStatus) {
            $throttleResult = $this->recordFailedAttempt($throttleKey);

            if ($throttleResult['is_blocked']) {
                return response()->json([
                    'message' => $throttleResult['message'],
                    'retry_after' => $throttleResult['remaining'],
                ], 429)->header('Retry-After', (string) $throttleResult['remaining']);
            }

            throw ValidationException::withMessages([
                'code_membre' => 'Ce compte est inactif. Veuillez contacter l administrateur.',
            ]);
        }

        // Succès : réinitialiser le compteur de blocage
        $this->clearThrottle($throttleKey);

        $deviceName = $request->input('device_name', 'mobile');
        $token = $user->createToken($deviceName)->plainTextToken;

        $user->update(['last_login_at' => now()]);

        Log::info('API login success', ['user_id' => $user->id, 'device_name' => $deviceName]);

        return response()->json([
            'token' => $token,
            'user'  => [
                'id'          => $user->id,
                'prenom'      => $user->prenom,
                'nom'         => $user->nom,
                'email'       => $user->email,
                'code_membre' => $user->code_membre,
                'identifier'  => $user->identifier,
                'role'        => $user->role,
            ],
        ]);
    }

    /**
     * Vérifier si la clé est bloquée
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

        return response()->json([
            'message' => $message,
            'retry_after' => $remaining,
        ], 429)->header('Retry-After', (string) $remaining)
                 ->header('X-RateLimit-Reset', (string) $blocked['available_at']);
    }

    /**
     * Révoque le token utilisé pour la requête courante.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    /**
     * Retourne l'utilisateur authentifié via le token courant.
     */
    public function me(Request $request)
    {
        return response()->json(['user' => $request->user()]);
    }
}
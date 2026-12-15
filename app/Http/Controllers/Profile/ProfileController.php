<?php

namespace App\Http\Controllers\Profile;

use App\Helpers\PhotoHelper;
use App\Http\Controllers\Controller;
use App\Models\Classe;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ProfileController extends Controller
{
    /**
     * Afficher le profil de l'utilisateur
     */
    public function show()
    {
        $user = Auth::user();
        $classe = $user->role === 'conducteur' ? $user->classe : null;

        return Inertia::render('Profile/Show', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'nom' => $user->nom,
                'prenom' => $user->prenom,
                'email' => $user->email,
                'code_membre' => $user->code_membre,
                'identifier' => $user->identifier,
                'role' => $user->role,
                'created_at' => $user->created_at,
                'last_login_at' => $user->last_login_at,
                'profile_photo_url' => $user->profile_photo_url ?: PhotoHelper::getPhotoUrl($user->photo_path, $user->prenom, $user->nom),
                'signature_url' => $user->signature_path ? '/storage/' . ltrim($user->signature_path, '/') : null,
                'classe_cachet_url' => $classe ? PhotoHelper::getImageUrl($classe->cachet_path) : null,
                'classe_theme_texte' => $classe?->theme_texte,
                'classe_nom' => $classe?->nom,
            ]
        ]);
    }

    /**
     * Mettre a jour le profil de l'utilisateur
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        // Protection: seul un admin peut modifier is_president_conducteurs
        if ($request->has('is_president_conducteurs')) {
            $requestedValue = (bool) $request->input('is_president_conducteurs');
            $currentValue = (bool) $user->is_president_conducteurs;
            if ($requestedValue !== $currentValue) {
                abort(403, 'Seul un administrateur peut nommer ou révoquer un membre du Bureau des conducteurs.');
            }
        }

        $validated = $request->validate([
            'nom' => 'nullable|string|max:255',
            'prenom' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255|unique:users,email,' . $user->id,
            'telephone' => 'nullable|string|max:20',
        ], [
            'email.unique' => 'Cet email est deja utilise.',
            'email.email' => 'Veuillez entrer une adresse email valide.',
        ]);

        // Ne jamais écraser is_president_conducteurs pour un non-admin
        unset($validated['is_president_conducteurs']);
        $user->update(array_filter($validated));

        return back()->with('success', 'Profil mis a jour avec succes.');
    }

    /**
     * Mettre a jour la photo de profil de l'utilisateur connecte.
     */
    public function updatePhoto(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,png,jpg,gif|max:5120',
        ], [
            'photo.required' => 'Veuillez selectionner une photo.',
            'photo.image' => 'Le fichier doit etre une image.',
            'photo.max' => 'La photo ne doit pas depasser 5 Mo.',
        ]);

        PhotoHelper::deletePhoto($user->photo_path);

        $path = $validated['photo']->store('photos/users', 'public');

        $user->update([
            'photo_path' => $path,
            // Laisser l'accesseur profile_photo_url recalculer depuis photo_path.
            'profile_photo_url' => null,
        ]);

        return back()->with('success', 'Photo de profil mise a jour avec succes.');
    }

    /**
     * Changer l'identifiant de l'utilisateur
     */
    public function updateIdentifier(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_identifier' => 'required|string|min:3|max:50|unique:users,identifier,' . $user->id,
        ], [
            'new_identifier.unique' => 'Cet identifiant technique est deja utilise.',
            'new_identifier.min' => 'L\'identifiant doit contenir au moins 3 caracteres.',
        ]);

        // Verifier le mot de passe actuel
        if (!Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Le mot de passe actuel est incorrect.']);
        }

        // Mettre a jour l'identifiant
        $oldIdentifier = $user->identifier;
        $user->update(['identifier' => strtoupper($validated['new_identifier'])]);

        return back()->with('success', "Identifiant technique change de '{$oldIdentifier}' a '{$user->identifier}'.");
    }

    /**
     * Changer le mot de passe de l'utilisateur
     */
    public function changePassword(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'password' => [
                'required',
                'string',
                'min:8',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[a-zA-Z\d@$!%*?&]+$/',
            ],
        ], [
            'password.min' => 'Le mot de passe doit contenir au moins 8 caracteres.',
            'password.regex' => 'Le mot de passe doit contenir au moins une majuscule, une minuscule, un chiffre et un caractere special (@$!%*?&).',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        // Verifier le mot de passe actuel
        if (!Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Le mot de passe actuel est incorrect.']);
        }

        // Mettre a jour le mot de passe
        $user->update([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);

        return back()->with('success', 'Votre mot de passe a ete change avec succes.');
    }
    /**
     * Mettre a jour la signature electronique.
     */
    public function updateSignature(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'signature' => 'required|image|mimes:png,jpg,jpeg|max:2048',
        ], [
            'signature.required' => 'La signature est obligatoire.',
            'signature.image' => 'Le fichier doit etre une image.',
        ]);

        $file = $validated['signature'];
        $ext = $file->getClientOriginalExtension();
        $path = $file->storeAs("signatures/{$user->id}", "signature.{$ext}", 'public');

        $user->update([
            'signature_path' => $path,
        ]);

        return back()->with('success', 'Signature mise a jour avec succes.');
    }

    /**
     * Mettre a jour le cachet de la classe geree par le conducteur connecte.
     */
    public function updateClasseCachet(Request $request)
    {
        $user = Auth::user();

        if ($user->role !== 'conducteur' || !$user->classe_id) {
            return back()->withErrors(['cachet' => 'Vous ne gerez aucune classe.']);
        }

        $classe = Classe::findOrFail($user->classe_id);

        $validated = $request->validate([
            'cachet' => 'required|image|mimes:png,jpg,jpeg|max:2048',
        ], [
            'cachet.required' => 'Le cachet est obligatoire.',
            'cachet.image' => 'Le fichier doit etre une image.',
        ]);

        PhotoHelper::deletePhoto($classe->cachet_path);
        $classe->update([
            'cachet_path' => $validated['cachet']->store('classes/cachets', 'public'),
        ]);

        return back()->with('success', 'Cachet de la classe mis a jour avec succes.');
    }

    /**
     * Mettre a jour le theme (verset) de la carte virtuelle de la classe geree
     * par le conducteur connecte.
     */
    public function updateClasseTheme(Request $request)
    {
        $user = Auth::user();

        if ($user->role !== 'conducteur' || !$user->classe_id) {
            return back()->withErrors(['theme_texte' => 'Vous ne gerez aucune classe.']);
        }

        $classe = Classe::findOrFail($user->classe_id);

        $validated = $request->validate([
            'theme_texte' => 'nullable|string|max:255',
        ]);

        $classe->update([
            'theme_texte' => $validated['theme_texte'] ?? null,
        ]);

        return back()->with('success', 'Theme de la carte virtuelle mis a jour avec succes.');
    }
}

<?php

namespace App\Http\Controllers\Pasteur;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\User;
use App\Models\Fonction;
use App\Helpers\PhoneHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\Mail;
use App\Mail\SendCredentials;
use Illuminate\Validation\ValidationException;

class MemberController extends Controller
{
    public function show($id)
    {
        $member = User::with('family', 'classe', 'fonctions', 'ville', 'sacrements')
            ->findOrFail($id);

        $auth = Auth::user();

        if ($member->family_id !== $auth->family_id) {
            return abort(403, 'Accès non autorisé');
        }

        $member->is_pasteur = $member->id === $auth->id;
        $member->setAttribute('fonction_ids', $member->fonctions->pluck('id')->values()->all());

        return Inertia::render('Pasteur/Members/ShowMember', [
            'member' => $member,
            'family' => $member->family,
            'auth' => $auth,
        ]);
    }

    public function create(Request $request)
    {
        $auth = Auth::user();
        $family = $auth->family;

        if (!$family) {
            return abort(403, 'Pas de famille associée');
        }

        $forbiddenFonctionIds = Fonction::forbiddenForAssignation()->pluck('id')->toArray();

        return Inertia::render('Pasteur/Members/CreateMember', [
            'family' => $family,
            'forbiddenFonctionIds' => $forbiddenFonctionIds,
        ]);
    }

    public function store(Request $request)
    {
        $auth = Auth::user();
        $family = $auth->family;

        if (!$family) {
            return abort(403, 'Pas de famille associée');
        }

        // Validation avec messages personnalisés
        $validated = $request->validate(
            [
                'nom' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\'-]+$/u'],
                'prenom' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\s\'-]+$/u'],
                'email' => ['nullable', 'email:rfc', 'unique:users,email'],
                'telephone' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'telephone2' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'genre' => ['required', 'in:M,F'],
                'date_naissance' => ['nullable', 'date', 'before_or_equal:today'],
                'lieu_naissance' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'numero_cni' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9\s-]{6,20}$/i'],
                'statut_marital' => ['nullable', 'string', 'max:50'],
                'date_mariage' => ['nullable', 'date', 'before_or_equal:today'],
                'lieu_mariage' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'employment_status' => ['nullable', 'in:TRAVAILLEUR,ETUDIANT,RETRAITE,SANS_EMPLOI'],
                'profession' => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\s\'-]+$/u'],
                'niveau_etude' => ['nullable', 'string', 'max:100'],
                'fonction_ids' => ['nullable', 'array'],
                'fonction_ids.*' => ['integer', 'exists:fonctions,id'],
                'relation' => ['nullable', 'string', 'max:100'],
                'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
                // Sacrements
                'baptise' => ['nullable', 'in:0,1'],
                'date_bapteme' => ['nullable', 'date', 'before_or_equal:today', 'required_if:baptise,1'],
                'lieu_bapteme' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:baptise,1'],
                'premiere_communion' => ['nullable', 'in:0,1'],
                'date_premiere_communion' => ['nullable', 'date', 'before_or_equal:today', 'required_if:premiere_communion,1'],
                'lieu_premiere_communion' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:premiere_communion,1'],
                'marie_religieusement' => ['nullable', 'in:0,1'],
                'date_mariage_religieux' => ['nullable', 'date', 'before_or_equal:today', 'required_if:marie_religieusement,1'],
                'lieu_mariage_religieux' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:marie_religieusement,1'],
            ],
            [
                'nom.required' => 'Le nom est obligatoire',
                'nom.min' => 'Le nom doit contenir au moins 2 caractères',
                'nom.max' => 'Le nom ne doit pas dépasser 50 caractères',
                'nom.regex' => 'Le nom ne peut contenir que des lettres, espaces, tirets et apostrophes',
                'prenom.required' => 'Le prénom est obligatoire',
                'prenom.min' => 'Le prénom doit contenir au moins 2 caractères',
                'prenom.max' => 'Le prénom ne doit pas dépasser 100 caractères',
                'prenom.regex' => 'Le prénom ne peut contenir que des lettres, espaces, tirets et apostrophes',
                'email.email' => 'L\'adresse email doit être valide',
                'email.unique' => 'Cette adresse email est déjà utilisée',
                'genre.required' => 'Le genre est obligatoire',
                'genre.in' => 'Le genre doit être Homme ou Femme',
                'date_naissance.date' => 'La date de naissance doit être valide',
                'date_naissance.before_or_equal' => 'La date de naissance ne peut pas être dans le futur',
                'lieu_naissance.regex' => 'Le lieu de naissance ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'date_mariage.date' => 'La date de mariage doit être valide',
                'date_mariage.before_or_equal' => 'La date de mariage ne peut pas être dans le futur',
                'lieu_mariage.regex' => 'Le lieu de mariage ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'telephone.regex' => 'Le téléphone doit contenir 8 à 15 chiffres (format: +225..., 00225... ou 07...)',
                'telephone2.regex' => 'Le téléphone doit contenir 8 à 15 chiffres (format: +225..., 00225... ou 07...)',
                'numero_cni.regex' => 'Le numéro CNI doit contenir 6 à 20 caractères (lettres, chiffres, espaces ou tirets)',
                'profession.max' => 'La profession ne doit pas dépasser 255 caractères',
                'profession.regex' => 'La profession ne peut contenir que des lettres, espaces, tirets et apostrophes',
                'photo.image' => 'Le fichier doit être une image valide',
                'photo.mimes' => 'L\'image doit être au format JPEG, PNG ou JPG',
                'photo.max' => 'L\'image ne doit pas dépasser 5MB',
                'date_bapteme.required_if' => 'La date du baptême est obligatoire si vous avez coché le baptême',
                'date_bapteme.before_or_equal' => 'La date du baptême ne peut pas être dans le futur',
                'lieu_bapteme.regex' => 'Le lieu du baptême ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'date_premiere_communion.required_if' => 'La date de la première communion est obligatoire si vous avez coché',
                'date_premiere_communion.before_or_equal' => 'La date de la première communion ne peut pas être dans le futur',
                'lieu_premiere_communion.regex' => 'Le lieu de la première communion ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'date_mariage_religieux.required_if' => 'La date du mariage religieux est obligatoire si vous avez coché',
                'date_mariage_religieux.before_or_equal' => 'La date du mariage religieux ne peut pas être dans le futur',
                'lieu_mariage_religieux.regex' => 'Le lieu du mariage religieux ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
            ]
        );

        // Validations métier supplémentaires
        $this->validateBusinessRules($validated);

        if (empty($validated['email'])) {
            $validated['email'] = null;
        }

        // Handle photo upload
        $photoPath = null;
        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            $photoPath = $request->file('photo')->store('photos/users', 'public');
        } elseif (is_string($request->input('photo')) && !empty($request->input('photo'))) {
            $photoPath = $this->resolvePhotoPathFromInput($request->input('photo'));
        }

        // Ensure identifier is generated
        $identifier = User::generateIdentifier($validated['nom'], $validated['prenom'], $validated['date_naissance'] ?? null);

        $user = User::create([
            'identifier' => $identifier,
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'email' => $validated['email'],
            'telephone' => $validated['telephone'] ?? null,
            'telephone2' => $validated['telephone2'] ?? null,
            'genre' => $validated['genre'],
            'date_naissance' => $validated['date_naissance'] ?? null,
            'employment_status' => $validated['employment_status'] ?? null,
            'profession' => $validated['profession'] ?? null,
            'niveau_etude' => $validated['niveau_etude'] ?? null,
            'relation' => $validated['relation'] ?? null,
            'password' => bcrypt('11111'),
            'role' => 'membre_famille',
            'family_id' => $family->id,
            'classe_id' => $family->classe_id,
            'ville_id' => $family->ville_id,
            'photo_path' => $photoPath,
        ]);

        // Sync fonctions via pivot
        $fonctionIds = array_filter(array_map('intval', $validated['fonction_ids'] ?? []));
        $user->fonctions()->sync($fonctionIds);
        if (!empty($fonctionIds)) {
            $user->update(['fonction_id' => $fonctionIds[0]]);
        }

        // Create sacrament record
        \App\Models\UserSacrement::create([
            'user_id' => $user->id,
            'baptise' => (bool)($validated['baptise'] ?? false),
            'bapteme_date' => !empty($validated['date_bapteme']) ? $validated['date_bapteme'] : null,
            'bapteme_lieu' => !empty($validated['lieu_bapteme']) ? $validated['lieu_bapteme'] : null,
            'premiere_communion' => (bool)($validated['premiere_communion'] ?? false),
            'premiere_communion_date' => !empty($validated['date_premiere_communion']) ? $validated['date_premiere_communion'] : null,
            'premiere_communion_lieu' => !empty($validated['lieu_premiere_communion']) ? $validated['lieu_premiere_communion'] : null,
            'marie_religieusement' => (bool)($validated['marie_religieusement'] ?? false),
            'mariage_religieux_date' => !empty($validated['date_mariage_religieux']) ? $validated['date_mariage_religieux'] : null,
            'mariage_religieux_lieu' => !empty($validated['lieu_mariage_religieux']) ? $validated['lieu_mariage_religieux'] : null,
            'est_marie' => $validated['statut_marital'] === 'Marié(e)',
            'mariage_civil_date' => !empty($validated['date_mariage']) ? $validated['date_mariage'] : null,
            'mariage_civil_lieu' => !empty($validated['lieu_mariage']) ? $validated['lieu_mariage'] : null,
            'est_divorce' => $validated['statut_marital'] === 'Divorcé(e)',
            'est_veuf' => $validated['statut_marital'] === 'Veuf(ve)',
            'dot_effectue' => $validated['statut_marital'] === 'Dote',
        ]);

        // Envoyer les identifiants
        try {
            $tempPassword = '11111';
            Mail::to($user->email)->send(new SendCredentials($user, $identifier, $tempPassword));
            $user->credentials_sent_at = now();
            $user->save();
        } catch (\Exception $e) {
            logger()->warning('Send email SendCredentials failed for user id ' . $user->id . ': ' . $e->getMessage());
        }

        return redirect()
            ->route('pasteur.inscriptions')
            ->with('success', 'Membre ajouté avec succès');
    }

    public function edit($id)
    {
        $member = User::with('family', 'classe', 'fonctions', 'ville', 'sacrements')
            ->findOrFail($id);

        $auth = Auth::user();

        if ($member->family_id !== $auth->family_id) {
            return abort(403, 'Accès non autorisé');
        }

        $member->setAttribute('fonction_ids', $member->fonctions->pluck('id')->values()->all());

        $fonctions = Fonction::select('id', 'nom', 'description')
            ->orderBy('nom')
            ->get();

        return Inertia::render('Pasteur/Members/EditMember', [
            'member' => $member,
            'family' => $member->family,
            'fonctions' => $fonctions,
        ]);
    }

    public function update(Request $request, $id)
    {
        $member = User::findOrFail($id);
        $auth = Auth::user();

        // Vérifier que l'utilisateur connecté est pasteur de cette famille
        if ($member->family_id !== $auth->family_id) {
            return abort(403, 'Accès non autorisé');
        }

        // Protection: seul un admin peut modifier is_president_conducteurs
        if ($request->has('is_president_conducteurs')) {
            $requestedValue = (bool) $request->input('is_president_conducteurs');
            $currentValue = (bool) $member->is_president_conducteurs;
            if ($requestedValue !== $currentValue) {
                abort(403, 'Seul un administrateur peut nommer ou révoquer un membre du Bureau des conducteurs.');
            }
        }

        // Validation
        $validated = $request->validate(
            [
                'nom' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\'-]+$/u'],
                'prenom' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\s\'-]+$/u'],
                'email' => ['nullable', 'email:rfc', 'unique:users,email,' . $id],
                'telephone' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'telephone2' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'genre' => ['required', 'in:M,F'],
                'date_naissance' => ['nullable', 'date', 'before_or_equal:today'],
                'lieu_naissance' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'numero_cni' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9\s-]{6,20}$/i'],
                'statut_marital' => ['nullable', 'string', 'max:50'],
                'date_mariage' => ['nullable', 'date', 'before_or_equal:today'],
                'lieu_mariage' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'employment_status' => ['nullable', 'in:TRAVAILLEUR,ETUDIANT,RETRAITE,SANS_EMPLOI'],
                'profession' => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\s\'-]+$/u'],
                'niveau_etude' => ['nullable', 'string', 'max:100'],
                'fonction_ids' => ['nullable', 'array'],
                'fonction_ids.*' => ['integer', 'exists:fonctions,id'],
                'relation' => ['nullable', 'string', 'max:100'],
                'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],
                'baptise' => ['nullable', 'in:0,1'],
                'date_bapteme' => ['nullable', 'date', 'before_or_equal:today', 'required_if:baptise,1'],
                'lieu_bapteme' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:baptise,1'],
                'premiere_communion' => ['nullable', 'in:0,1'],
                'date_premiere_communion' => ['nullable', 'date', 'before_or_equal:today', 'required_if:premiere_communion,1'],
                'lieu_premiere_communion' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:premiere_communion,1'],
                'marie_religieusement' => ['nullable', 'in:0,1'],
                'date_mariage_religieux' => ['nullable', 'date', 'before_or_equal:today', 'required_if:marie_religieusement,1'],
                'lieu_mariage_religieux' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:marie_religieusement,1'],
            ],
            [
                'nom.required' => 'Le nom est obligatoire',
                'nom.min' => 'Le nom doit contenir au moins 2 caractères',
                'nom.max' => 'Le nom ne doit pas dépasser 50 caractères',
                'nom.regex' => 'Le nom ne peut contenir que des lettres, espaces, tirets et apostrophes',
                'prenom.required' => 'Le prénom est obligatoire',
                'prenom.min' => 'Le prénom doit contenir au moins 2 caractères',
                'prenom.max' => 'Le prénom ne doit pas dépasser 100 caractères',
                'prenom.regex' => 'Le prénom ne peut contenir que des lettres, espaces, tirets et apostrophes',
                'email.email' => 'L\'adresse email doit être valide',
                'email.unique' => 'Cette adresse email est déjà utilisée',
                'genre.required' => 'Le genre est obligatoire',
                'genre.in' => 'Le genre doit être Homme ou Femme',
                'date_naissance.date' => 'La date de naissance doit être valide',
                'date_naissance.before_or_equal' => 'La date de naissance ne peut pas être dans le futur',
                'lieu_naissance.regex' => 'Le lieu de naissance ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'date_mariage.date' => 'La date de mariage doit être valide',
                'date_mariage.before_or_equal' => 'La date de mariage ne peut pas être dans le futur',
                'lieu_mariage.regex' => 'Le lieu de mariage ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'telephone.regex' => 'Le téléphone doit contenir 8 à 15 chiffres (format: +225..., 00225... ou 07...)',
                'telephone2.regex' => 'Le téléphone doit contenir 8 à 15 chiffres (format: +225..., 00225... ou 07...)',
                'numero_cni.regex' => 'Le numéro CNI doit contenir 6 à 20 caractères (lettres, chiffres, espaces ou tirets)',
                'profession.max' => 'La profession ne doit pas dépasser 255 caractères',
                'profession.regex' => 'La profession ne peut contenir que des lettres, espaces, tirets et apostrophes',
                'photo.image' => 'Le fichier doit être une image valide',
                'photo.mimes' => 'L\'image doit être au format JPEG, PNG ou JPG',
                'photo.max' => 'L\'image ne doit pas dépasser 5MB',
                'date_bapteme.required_if' => 'La date du baptême est obligatoire si vous avez coché le baptême',
                'date_bapteme.before_or_equal' => 'La date du baptême ne peut pas être dans le futur',
                'lieu_bapteme.regex' => 'Le lieu du baptême ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'date_premiere_communion.required_if' => 'La date de la première communion est obligatoire si vous avez coché',
                'date_premiere_communion.before_or_equal' => 'La date de la première communion ne peut pas être dans le futur',
                'lieu_premiere_communion.regex' => 'Le lieu de la première communion ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
                'date_mariage_religieux.required_if' => 'La date du mariage religieux est obligatoire si vous avez coché',
                'date_mariage_religieux.before_or_equal' => 'La date du mariage religieux ne peut pas être dans le futur',
                'lieu_mariage_religieux.regex' => 'Le lieu du mariage religieux ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes',
            ]
        );

        // Validations métier supplémentaires
        $this->validateBusinessRules($validated);

        // Handle photo upload
        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            $validated['photo_path'] = $request->file('photo')->store('photos/users', 'public');
        } elseif (is_string($request->input('photo')) && !empty($request->input('photo'))) {
            $validated['photo_path'] = $this->resolvePhotoPathFromInput($request->input('photo'));
        }

        // Mettre à jour les infos du membre
        $member->update([
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'email' => $validated['email'] ?? $member->email,
            'telephone' => $validated['telephone'] ?? $member->telephone,
            'telephone2' => $validated['telephone2'] ?? $member->telephone2,
            'genre' => $validated['genre'],
            'date_naissance' => $validated['date_naissance'] ?? $member->date_naissance,
            'employment_status' => $validated['employment_status'] ?? $member->employment_status,
            'profession' => $validated['profession'] ?? $member->profession,
            'niveau_etude' => $validated['niveau_etude'] ?? $member->niveau_etude,
            'relation' => $validated['relation'] ?? $member->relation,
            'photo_path' => $validated['photo_path'] ?? $member->photo_path,
            'profile_photo_url' => isset($validated['photo_path'])
                ? '/storage/' . ltrim($validated['photo_path'], '/')
                : $member->profile_photo_url,
        ]);

        // Sync fonctions via pivot
        $fonctionIds = array_filter(array_map('intval', $validated['fonction_ids'] ?? []));
        $member->fonctions()->sync($fonctionIds);
        if (!empty($fonctionIds)) {
            $member->update(['fonction_id' => $fonctionIds[0]]);
        }

        // Mettre à jour les sacrements
        if ($member->sacrements) {
            $member->sacrements->update([
                'baptise' => (bool)($validated['baptise'] ?? false),
                'bapteme_date' => !empty($validated['date_bapteme']) ? $validated['date_bapteme'] : null,
                'bapteme_lieu' => !empty($validated['lieu_bapteme']) ? $validated['lieu_bapteme'] : null,
                'premiere_communion' => (bool)($validated['premiere_communion'] ?? false),
                'premiere_communion_date' => !empty($validated['date_premiere_communion']) ? $validated['date_premiere_communion'] : null,
                'premiere_communion_lieu' => !empty($validated['lieu_premiere_communion']) ? $validated['lieu_premiere_communion'] : null,
                'marie_religieusement' => (bool)($validated['mariage_religieux'] ?? false),
                'mariage_religieux_date' => !empty($validated['date_mariage_religieux']) ? $validated['date_mariage_religieux'] : null,
                'mariage_religieux_lieu' => !empty($validated['lieu_mariage_religieux']) ? $validated['lieu_mariage_religieux'] : null,
                'est_marie' => $validated['statut_marital'] === 'Marié(e)',
                'mariage_civil_date' => !empty($validated['date_mariage']) ? $validated['date_mariage'] : null,
                'mariage_civil_lieu' => !empty($validated['lieu_mariage']) ? $validated['lieu_mariage'] : null,
                'est_divorce' => $validated['statut_marital'] === 'Divorcé(e)',
                'est_veuf' => $validated['statut_marital'] === 'Veuf(ve)',
                'dot_effectue' => $validated['statut_marital'] === 'Dote',
            ]);
        } else {
            \App\Models\UserSacrement::create([
                'user_id' => $member->id,
                'baptise' => (bool)($validated['baptise'] ?? false),
                'bapteme_date' => !empty($validated['date_bapteme']) ? $validated['date_bapteme'] : null,
                'bapteme_lieu' => !empty($validated['lieu_bapteme']) ? $validated['lieu_bapteme'] : null,
                'premiere_communion' => (bool)($validated['premiere_communion'] ?? false),
                'premiere_communion_date' => !empty($validated['date_premiere_communion']) ? $validated['date_premiere_communion'] : null,
                'premiere_communion_lieu' => !empty($validated['lieu_premiere_communion']) ? $validated['lieu_premiere_communion'] : null,
                'marie_religieusement' => (bool)($validated['mariage_religieux'] ?? false),
                'mariage_religieux_date' => !empty($validated['date_mariage_religieux']) ? $validated['date_mariage_religieux'] : null,
                'mariage_religieux_lieu' => !empty($validated['lieu_mariage_religieux']) ? $validated['lieu_mariage_religieux'] : null,
                'est_marie' => $validated['statut_marital'] === 'Marié(e)',
                'mariage_civil_date' => !empty($validated['date_mariage']) ? $validated['date_mariage'] : null,
                'mariage_civil_lieu' => !empty($validated['lieu_mariage']) ? $validated['lieu_mariage'] : null,
                'est_divorce' => $validated['statut_marital'] === 'Divorcé(e)',
                'est_veuf' => $validated['statut_marital'] === 'Veuf(ve)',
                'dot_effectue' => $validated['statut_marital'] === 'Dote',
            ]);
        }

        return redirect()
            ->route('pasteur.members.show', $id)
            ->with('success', 'Modifications sauvegardées avec succès');
    }

    /**
     * Validations métier : cohérence genre/relation, dates sacrements
     */
    private function validateBusinessRules(array $validated): void
    {
        $errors = [];

        // 1. Cohérence genre ↔ relation de famille
        $genre = $validated['genre'] ?? null;
        $relation = $validated['relation'] ?? null;

        $masculineRelations = ['Père', 'Grand-père', 'Fils', 'Frère', 'Oncle', 'Cousin', 'Époux', 'Beau-père', 'Beau-fils', 'Tuteur', 'Neveu', 'Demi-frère', 'Petit-fils', 'Arrière-grand-père', 'Beau-frère', 'Gendre', 'Parrain'];
        $feminineRelations = ['Mère', 'Grand-mère', 'Fille', 'Sœur', 'Tante', 'Cousine', 'Épouse', 'Belle-mère', 'Belle-fille', 'Tutrice', 'Nièce', 'Demi-sœur', 'Petite-fille', 'Arrière-grand-mère', 'Belle-sœur', 'Marraine'];

        if ($genre === 'M' && $relation && in_array($relation, $feminineRelations, true)) {
            $errors['relation'] = "La relation « {$relation} » est incompatible avec le genre Masculin.";
        } elseif ($genre === 'F' && $relation && in_array($relation, $masculineRelations, true)) {
            $errors['relation'] = "La relation « {$relation} » est incompatible avec le genre Féminin.";
        }

        // 2. Cohérence dates sacrements : baptême <= première communion <= mariage religieux
        $dateBapteme = $validated['date_bapteme'] ?? null;
        $datePremiereCommunion = $validated['date_premiere_communion'] ?? null;
        $dateMariageReligieux = $validated['date_mariage_religieux'] ?? null;

        if ($dateBapteme && $datePremiereCommunion && $dateBapteme > $datePremiereCommunion) {
            $errors['date_premiere_communion'] = 'La date de la première communion doit être postérieure ou égale à la date du baptême.';
        }

        // 3. Date baptême <= date naissance + 1 jour (baptême ne peut pas être avant naissance)
        $dateNaissance = $validated['date_naissance'] ?? null;
        if ($dateBapteme && $dateNaissance && $dateBapteme < $dateNaissance) {
            $errors['date_bapteme'] = 'La date du baptême ne peut pas être antérieure à la date de naissance.';
        }

        if ($datePremiereCommunion && $dateNaissance && $datePremiereCommunion < $dateNaissance) {
            $errors['date_premiere_communion'] = 'La date de la première communion ne peut pas être antérieure à la date de naissance.';
        }

        if ($dateMariageReligieux && $dateNaissance && $dateMariageReligieux < $dateNaissance) {
            $errors['date_mariage_religieux'] = 'La date du mariage religieux ne peut pas être antérieure à la date de naissance.';
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function resolvePhotoPathFromInput(?string $photo): ?string
    {
        if (empty($photo)) {
            return null;
        }

        $photo = trim($photo);

        if (str_starts_with($photo, '/storage/')) {
            return ltrim(substr($photo, strlen('/storage/')), '/');
        }

        if (str_starts_with($photo, 'storage/')) {
            return ltrim(substr($photo, strlen('storage/')), '/');
        }

        if (str_starts_with($photo, 'http://') || str_starts_with($photo, 'https://')) {
            $parsed = parse_url($photo);
            if (!empty($parsed['path']) && str_contains($parsed['path'], '/storage/')) {
                $relative = substr($parsed['path'], strpos($parsed['path'], '/storage/') + strlen('/storage/'));
                return ltrim($relative, '/');
            }
            return null;
        }

        return ltrim($photo, '/');
    }
}

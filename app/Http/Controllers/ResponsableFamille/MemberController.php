<?php

namespace App\Http\Controllers\ResponsableFamille;

use App\Http\Controllers\Controller;
use App\Helpers\PhotoHelper;
use App\Helpers\PhoneHelper;
use App\Models\Family;
use App\Models\User;
use App\Models\Fonction;
use App\Models\Ville;
use App\Services\TransferWorkflowService;
use App\Services\CampagneSacrementService;
use App\Support\SacrementAccess;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Illuminate\Support\Facades\Mail;
use App\Mail\SendCredentials;

class MemberController extends Controller
{
    private function sacrementContinuation(Request $request, Family $family): ?string
    {
        $actor = $request->user();
        abort_unless($actor && SacrementAccess::responsable($actor) && (int) $actor->family_id === (int) $family->id, 403);
        $data = $request->validate(['sacrement' => ['nullable', Rule::in(CampagneSacrementService::TYPES_GATED)]]);
        return $data['sacrement'] ?? null;
    }

    private function isTransferLocked(User|Family|null $record): bool
    {
        return app(TransferWorkflowService::class)->isTransferLocked($record);
    }

    /**
     * Les colonnes de statut matrimonial (statut_marital, date_mariage,
     * lieu_mariage) ont été retirées de la table users : la donnée vit
     * désormais dans user_sacrements. On injecte ici une valeur dérivée
     * (même patron que Admin\UserManagementController) pour que :
     *  - la fiche ShowMember affiche le vrai statut matrimonial ;
     *  - le formulaire EditMember soit pré-rempli — sans cela, update()
     *      reçoivent un statut vide et effacent est_marie/divorce/veuf/dot.
     */
    private function injectStatutMatrimonial(User $member): User
    {
        $sacrements = $member->sacrements;
        $statutMarital = 'Célibataire';
        if ($sacrements) {
            if ($sacrements->est_marie) {
                $statutMarital = 'Marié(e)';
            } elseif ($sacrements->est_divorce) {
                $statutMarital = 'Divorcé(e)';
            } elseif ($sacrements->est_veuf) {
                $statutMarital = 'Veuf(ve)';
            } elseif ($sacrements->dot_effectue) {
                $statutMarital = 'Dote';
            }
        }
        $member->setAttribute('statut_marital', $statutMarital);
        $member->setAttribute(
            'date_mariage',
            $sacrements?->mariage_civil_date?->toDateString()
        );
        $member->setAttribute('lieu_mariage', $sacrements?->mariage_civil_lieu);
        return $member;
    }

    public function show($id)
    {
        // Récupérer le membre (utilisateur) avec ses relations et sacrements
        $member = User::with('family', 'classe', 'tribu', 'fonctions', 'ville', 'sacrements')
            ->findOrFail($id);

        // S'assurer que l'utilisateur connecté est responsable de cette famille
        $auth = Auth::user();

        // Vérifier que le membre appartient à une famille dont l'utilisateur est responsable
        if ($member->family_id !== $auth->family_id) {
            return abort(403, 'Accès non autorisé');
        }

        // Ajouter l'information de responsable
        $member->is_responsable = $member->id === $member->family->responsable_id;
        $member->profile_photo_url = $member->profile_photo_url
            ?: PhotoHelper::getPhotoUrl($member->photo_path, $member->prenom, $member->nom);

        // Statut matrimonial dérivé des sacrements (colonnes users supprimées)
        $this->injectStatutMatrimonial($member);

        // Libellés français : le rôle réel (et non « Responsable/Membre » binaire)
        // et le vrai statut du compte (users.status : active/inactive),
        // pour que la fiche ne masche jamais une valeur en dur.
        $member->setAttribute('role_label', User::roleLabel($member->role));
        $member->setAttribute(
            'status_label',
            $member->status === 'inactive' ? 'Inactif' : 'Actif'
        );

        return Inertia::render('ResponsableFamille/Members/ShowMember', [
            'member' => $member,
            'family' => $member->family,
            'auth' => $auth,
        ]);
    }

    public function create(Request $request)
    {
        $family = Family::findOrFail($request->query('family_id'));
        $sacrement = $this->sacrementContinuation($request, $family);

        if ($this->isTransferLocked($family)) {
            return redirect()->route('responsable_famille.inscriptions')
                ->with('error', 'Aucune nouvelle action n\'est possible sur une famille en transfert ou archivee.');
        }

        $forbiddenFonctionIds = Fonction::forbiddenForAssignation()->pluck('id')->toArray();

        return Inertia::render('ResponsableFamille/Members/CreateMember', [
            'family' => $family,
            'sacrementRetour' => $sacrement,
            'forbiddenFonctionIds' => $forbiddenFonctionIds,
        ]);
    }

    public function store(Request $request)
    {
        $familyId = $request->query('family_id');
        $family = Family::findOrFail($familyId);
        $sacrement = $this->sacrementContinuation($request, $family);

        if ($this->isTransferLocked($family)) {
            if ($sacrement && $request->expectsJson()) {
                throw ValidationException::withMessages(['family_id' => 'Aucun membre ne peut être ajouté à une famille en transfert ou archivée.']);
            }
            return redirect()->route('responsable_famille.inscriptions')
                ->with('error', 'Aucune nouvelle action n\'est possible sur une famille en transfert ou archivee.');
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
                'date_naissance' => $sacrement ? ['required', 'date', 'before_or_equal:today'] : ['nullable', 'date', 'before_or_equal:today'],
                'lieu_naissance' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'numero_cni' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9\s-]{6,20}$/i'],
                'statut_marital' => ['nullable', 'string', 'max:50'],
                'date_mariage' => ['nullable', 'date', 'before_or_equal:today'],
                'lieu_mariage' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'employment_status' => ['nullable', 'in:TRAVAILLEUR,ETUDIANT,RETRAITE,SANS_EMPLOI'],
                'profession' => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\s\'-]+$/u'],
                'niveau_etude' => ['nullable', 'string', 'max:100'],
                'fonction_id' => ['nullable', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                    if (Fonction::isForbidden($value)) {
                        $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                    }
                }],
                'fonction_ids' => ['nullable', 'array'],
                'fonction_ids.*' => ['integer', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                    if (Fonction::isForbidden($value)) {
                        $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                    }
                }],
                'ville_id' => ['nullable', 'exists:villes,id'],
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

        if ($sacrement) {
            $existing = User::withTrashed()
                ->whereRaw('LOWER(TRIM(nom)) = ?', [mb_strtolower(trim($validated['nom']))])
                ->whereRaw('LOWER(TRIM(prenom)) = ?', [mb_strtolower(trim($validated['prenom']))])
                ->whereDate('date_naissance', $validated['date_naissance'])
                ->first();
            if ($existing) {
                throw ValidationException::withMessages(['nom' => (int) $existing->family_id === (int) $family->id && !$existing->trashed()
                    ? 'Cette personne figure déjà dans votre famille. Revenez à l’inscription et sélectionnez-la dans la liste.'
                    : 'Une fiche existe déjà pour cette personne. Faites vérifier son rattachement familial avant de l’inscrire, sans créer de doublon.']);
            }
        }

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

        // Ensure identifier is generated so DB non-null constraint is satisfied
        $identifier = User::generateIdentifier($validated['nom'], $validated['prenom'], $validated['date_naissance'] ?? null);

        $resolvedFonctionIds = $this->resolveFonctionIds($validated);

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
            'family_id' => $familyId,
            'classe_id' => $family->classe_id,
            'ville_id' => $family->ville_id,
            'fonction_id' => $resolvedFonctionIds[0] ?? null,
            'photo_path' => $photoPath,
            'profile_photo_url' => $photoPath ? '/storage/' . ltrim($photoPath, '/') : null,
        ]);

        $user->fonctions()->sync($resolvedFonctionIds);

        // Create sacrament record for this user
        \App\Models\UserSacrement::create([
            'user_id' => $user->id,
            // Sacrements religieux
            'baptise' => (bool)($validated['baptise'] ?? false),
            'bapteme_date' => !empty($validated['date_bapteme']) ? $validated['date_bapteme'] : null,
            'bapteme_lieu' => !empty($validated['lieu_bapteme']) ? $validated['lieu_bapteme'] : null,
            'premiere_communion' => (bool)($validated['premiere_communion'] ?? false),
            'premiere_communion_date' => !empty($validated['date_premiere_communion']) ? $validated['date_premiere_communion'] : null,
            'premiere_communion_lieu' => !empty($validated['lieu_premiere_communion']) ? $validated['lieu_premiere_communion'] : null,
            'marie_religieusement' => (bool)($validated['mariage_religieux'] ?? false),
            'mariage_religieux_date' => !empty($validated['date_mariage_religieux']) ? $validated['date_mariage_religieux'] : null,
            'mariage_religieux_lieu' => !empty($validated['lieu_mariage_religieux']) ? $validated['lieu_mariage_religieux'] : null,
            // Statut matrimonial civil (mappé depuis les champs du formulaire)
            'est_marie' => $validated['statut_marital'] === 'Marié(e)',
            'mariage_civil_date' => !empty($validated['date_mariage']) ? $validated['date_mariage'] : null,
            'mariage_civil_lieu' => !empty($validated['lieu_mariage']) ? $validated['lieu_mariage'] : null,
            'est_divorce' => $validated['statut_marital'] === 'Divorcé(e)',
            'est_veuf' => $validated['statut_marital'] === 'Veuf(ve)',
            'dot_effectue' => $validated['statut_marital'] === 'Dote',
        ]);

        // Envoyer les identifiants par e-mail (mot de passe temporaire '11111') via queue
        try {
            $tempPassword = '11111';
            Mail::to($user->email)->send(new SendCredentials($user, $identifier, $tempPassword));
            $user->credentials_sent_at = now();
            $user->save();
        } catch (\Exception $e) {
            // Ne pas bloquer la création de l'utilisateur si l'envoi échoue
            logger()->warning('Send email SendCredentials failed for user id ' . $user->id . ': ' . $e->getMessage());
        }

        if ($sacrement) {
            $redirect = route('sacrements.index', ['inscription' => 1, 'membre_id' => $user->id, 'type_acte' => $sacrement]);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Membre ajouté à votre famille. Vous pouvez maintenant poursuivre son inscription.', 'redirect_url' => $redirect]);
            }
            return redirect()->to($redirect)->with('success', 'Membre ajouté à votre famille. Poursuivez son inscription au sacrement.');
        }

        return redirect()
            ->route('responsable_famille.inscriptions', ['family_id' => $familyId])
            ->with('success', 'Membre ajouté avec succès');
    }

    public function edit($id)
    {
        // Récupérer le membre avec ses relations et sacrements
        $member = User::with('family', 'classe', 'fonctions', 'ville', 'sacrements')
            ->findOrFail($id);

        // S'assurer que l'utilisateur connecté est responsable de cette famille
        $auth = Auth::user();

        // Vérifier que le membre appartient à une famille dont l'utilisateur est responsable
        if ($member->family_id !== $auth->family_id) {
            return abort(403, 'Accès non autorisé');
        }

        // Récupérer les fonctions disponibles
        if ($this->isTransferLocked($member)) {
            return redirect()->route('responsable_famille.inscriptions')
                ->with('error', 'Aucune modification n\'est possible sur cet ancien membre ou sur un transfert en cours.');
        }

        $fonctions = Fonction::select('id', 'nom', 'description')
            ->orderBy('nom')
            ->get();
        $villes = Ville::select('id', 'nom')
            ->orderBy('nom')
            ->get();
        $forbiddenFonctionIds = Fonction::forbiddenForAssignation()->pluck('id')->toArray();
        $member->profile_photo_url = $member->profile_photo_url
            ?: PhotoHelper::getPhotoUrl($member->photo_path, $member->prenom, $member->nom);
        $member->setAttribute(
            'fonction_ids',
            $member->fonctions()->pluck('fonctions.id')->values()->all()
        );
        // Pré-remplit statut matrimonial / mariage civil depuis user_sacrements
        // pour que la soumission du formulaire ne les efface pas.
        $this->injectStatutMatrimonial($member);

        return Inertia::render('ResponsableFamille/Members/EditMember', [
            'member' => $member,
            'family' => $member->family,
            'fonctions' => $fonctions,
            'villes' => $villes,
            'forbiddenFonctionIds' => $forbiddenFonctionIds,
        ]);
    }

    public function update(Request $request, $id)
    {
        $member = User::findOrFail($id);
        $auth = Auth::user();

        // Vérifier que l'utilisateur connecté est responsable de cette famille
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

        // Validation avec messages personnalisés
        if ($this->isTransferLocked($member)) {
            return redirect()->route('responsable_famille.inscriptions')
                ->with('error', 'Aucune modification n\'est possible sur cet ancien membre ou sur un transfert en cours.');
        }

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
                'fonction_id' => ['nullable', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                    if (Fonction::isForbidden($value)) {
                        $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                    }
                }],
                'fonction_ids' => ['nullable', 'array'],
                'fonction_ids.*' => ['integer', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                    if (Fonction::isForbidden($value)) {
                        $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                    }
                }],
                'ville_id' => ['nullable', 'exists:villes,id'],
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

        // Enregistrer les anciennes valeurs pour l'audit
        $oldData = $member->only([
            'nom',
            'prenom',
            'email',
            'telephone',
            'telephone2',
            'genre',
            'date_naissance',
            'profession',
            'fonction_id',
            'relation',
            'photo_path'
        ]);

        // Handle photo upload
        if ($request->hasFile('photo') && $request->file('photo')->isValid()) {
            $photoPath = $request->file('photo')->store('photos/users', 'public');
            $validated['photo_path'] = $photoPath;
        } elseif (is_string($request->input('photo')) && !empty($request->input('photo'))) {
            $validated['photo_path'] = $this->resolvePhotoPathFromInput($request->input('photo'));
        }

        // Mettre à jour l'utilisateur (colonnes qui existent dans users)
        $resolvedFonctionIds = $this->resolveFonctionIds($validated, $member->fonction_id);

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
            'fonction_id' => $resolvedFonctionIds[0] ?? $member->fonction_id,
            'ville_id' => $validated['ville_id'] ?? $member->ville_id,
            'relation' => $validated['relation'] ?? $member->relation,
            'photo_path' => $validated['photo_path'] ?? $member->photo_path,
            'profile_photo_url' => isset($validated['photo_path'])
                ? '/storage/' . ltrim($validated['photo_path'], '/')
                : $member->profile_photo_url,
        ]);

        $member->fonctions()->sync($resolvedFonctionIds);

        // Enregistrer les modifications dans l'audit
        $newData = $member->only([
            'nom',
            'prenom',
            'email',
            'telephone',
            'telephone2',
            'genre',
            'date_naissance',
            'statut_marital',
            'date_mariage',
            'lieu_mariage',
            'profession',
            'fonction_id',
            'relation',
            'photo_path'
        ]);

        $changes = [];
        foreach ($oldData as $key => $value) {
            if ($oldData[$key] != $newData[$key]) {
                $changes[$key] = [
                    'old' => $oldData[$key],
                    'new' => $newData[$key]
                ];
            }
        }

        // Mettre à jour les sacrements (relation hasOne)
        if ($member->sacrements) {
            $member->sacrements->update([
                // Sacrements religieux
                'baptise' => (bool)($validated['baptise'] ?? false),
                'bapteme_date' => !empty($validated['date_bapteme']) ? $validated['date_bapteme'] : null,
                'bapteme_lieu' => !empty($validated['lieu_bapteme']) ? $validated['lieu_bapteme'] : null,
                'premiere_communion' => (bool)($validated['premiere_communion'] ?? false),
                'premiere_communion_date' => !empty($validated['date_premiere_communion']) ? $validated['date_premiere_communion'] : null,
                'premiere_communion_lieu' => !empty($validated['lieu_premiere_communion']) ? $validated['lieu_premiere_communion'] : null,
                'marie_religieusement' => (bool)($validated['mariage_religieux'] ?? false),
                'mariage_religieux_date' => !empty($validated['date_mariage_religieux']) ? $validated['date_mariage_religieux'] : null,
                'mariage_religieux_lieu' => !empty($validated['lieu_mariage_religieux']) ? $validated['lieu_mariage_religieux'] : null,
                // Statut matrimonial civil (mappé depuis les champs du formulaire)
                'est_marie' => $validated['statut_marital'] === 'Marié(e)',
                'mariage_civil_date' => !empty($validated['date_mariage']) ? $validated['date_mariage'] : null,
                'mariage_civil_lieu' => !empty($validated['lieu_mariage']) ? $validated['lieu_mariage'] : null,
                'est_divorce' => $validated['statut_marital'] === 'Divorcé(e)',
                'est_veuf' => $validated['statut_marital'] === 'Veuf(ve)',
                'dot_effectue' => $validated['statut_marital'] === 'Dote',
            ]);
        } else {
            // Créer le record de sacrements s'il n'existe pas
            \App\Models\UserSacrement::create([
                'user_id' => $member->id,
                // Sacrements religieux
                'baptise' => (bool)($validated['baptise'] ?? false),
                'bapteme_date' => !empty($validated['date_bapteme']) ? $validated['date_bapteme'] : null,
                'bapteme_lieu' => !empty($validated['lieu_bapteme']) ? $validated['lieu_bapteme'] : null,
                'premiere_communion' => (bool)($validated['premiere_communion'] ?? false),
                'premiere_communion_date' => !empty($validated['date_premiere_communion']) ? $validated['date_premiere_communion'] : null,
                'premiere_communion_lieu' => !empty($validated['lieu_premiere_communion']) ? $validated['lieu_premiere_communion'] : null,
                'marie_religieusement' => (bool)($validated['marie_religieusement'] ?? false),
                'mariage_religieux_date' => !empty($validated['date_mariage_religieux']) ? $validated['date_mariage_religieux'] : null,
                'mariage_religieux_lieu' => !empty($validated['lieu_mariage_religieux']) ? $validated['lieu_mariage_religieux'] : null,
                // Statut matrimonial civil (mappé depuis les champs du formulaire)
                'est_marie' => $validated['statut_marital'] === 'Marié(e)',
                'mariage_civil_date' => !empty($validated['date_mariage']) ? $validated['date_mariage'] : null,
                'mariage_civil_lieu' => !empty($validated['lieu_mariage']) ? $validated['lieu_mariage'] : null,
                'est_divorce' => $validated['statut_marital'] === 'Divorcé(e)',
                'est_veuf' => $validated['statut_marital'] === 'Veuf(ve)',
                'dot_effectue' => $validated['statut_marital'] === 'Dote',
            ]);
        }

        return redirect()
            ->route('responsable_famille.members.show', $id)
            ->with('success', 'Modifications sauvegardées avec succès');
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

    private function resolveFonctionIds(array $validated, ?int $fallbackFonctionId = null): array
    {
        $fonctionIds = [];

        if (array_key_exists('fonction_ids', $validated) && is_array($validated['fonction_ids'])) {
            $fonctionIds = $validated['fonction_ids'];
        } elseif (array_key_exists('fonction_id', $validated) && !empty($validated['fonction_id'])) {
            $fonctionIds = [$validated['fonction_id']];
        } elseif ($fallbackFonctionId) {
            $fonctionIds = [$fallbackFonctionId];
        }

        return collect($fonctionIds)
            ->filter(fn ($id) => !is_null($id) && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->take(10)
            ->all();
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

    public function destroy($id)
    {
        $auth = Auth::user();
        $member = User::findOrFail($id);

        if ($member->family_id !== $auth->family_id) {
            abort(403, 'Accès non autorisé');
        }

        if ($member->is_family_responsible || $member->id === $auth->id) {
            abort(403, 'Impossible de supprimer le responsable de famille');
        }

        $member->delete();

        return redirect()
            ->route('responsable_famille.inscriptions')
            ->with('success', 'Membre supprimé avec succès');
    }
}

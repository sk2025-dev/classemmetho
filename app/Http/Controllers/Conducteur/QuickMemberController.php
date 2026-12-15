<?php

namespace App\Http\Controllers\Conducteur;

use App\Http\Controllers\Controller;
use App\Models\Family;
use App\Models\User;
use App\Models\UserSacrement;
use App\Models\Fonction;
use App\Mail\SendCredentials;
use App\Traits\GeneratesIdentifier;
use App\Helpers\PhoneHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class QuickMemberController extends Controller
{
    use GeneratesIdentifier;

    /**
     * Ajouter rapidement un simple membre à la classe du conducteur
     * POST /conducteur/quick-member
     *
     * C'est un endpoint simplifié pour que le conducteur ajoute un membre sans créer une famille entière
     * Les données du membre vont directement dans la table users
     */
    public function store(Request $request)
    {
        try {
            // Valider les données du formulaire simplifié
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
                    'profession_detail' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                    'profession' => ['nullable', 'string', 'max:255', 'regex:/^[\p{L}\s\'-]+$/u'],
                    'fonction_id' => ['nullable', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                        if (Fonction::isForbidden($value)) {
                            $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                        }
                    }],
                    'fonction_ids' => ['nullable', 'array', 'max:10'],
                    'fonction_ids.*' => ['integer', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                        if (Fonction::isForbidden($value)) {
                            $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                        }
                    }],
                    'relation' => ['nullable', 'string', 'max:100'],
                    'family_id' => ['nullable', 'exists:families,id'],
                    'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif', 'max:5120'],
                    'profile_photo_url' => ['nullable', 'string', 'max:1000'],
                    'baptise' => ['nullable', 'in:true,false,1,0'],
                    'date_bapteme' => ['nullable', 'date', 'before_or_equal:today', 'required_if:baptise,1'],
                    'lieu_bapteme' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:baptise,1'],
                    'premiere_communion' => ['nullable', 'in:true,false,1,0'],
                    'date_premiere_communion' => ['nullable', 'date', 'before_or_equal:today', 'required_if:premiere_communion,1'],
                    'lieu_premiere_communion' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:premiere_communion,1'],
                    'marie_religieusement' => ['nullable', 'in:true,false,1,0'],
                    'date_mariage_religieux' => ['nullable', 'date', 'before_or_equal:today', 'required_if:marie_religieusement,1'],
                    'lieu_mariage_religieux' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:marie_religieusement,1'],
                ],
                [
                    'nom.required' => 'Le nom est obligatoire.',
                    'nom.min' => 'Le nom doit contenir au moins 2 caractères.',
                    'nom.max' => 'Le nom ne doit pas dépasser 50 caractères.',
                    'nom.regex' => 'Le nom ne peut contenir que des lettres, espaces, tirets et apostrophes.',
                    'prenom.required' => 'Le prénom est obligatoire.',
                    'prenom.min' => 'Le prénom doit contenir au moins 2 caractères.',
                    'prenom.max' => 'Le prénom ne doit pas dépasser 100 caractères.',
                    'prenom.regex' => 'Le prénom ne peut contenir que des lettres, espaces, tirets et apostrophes.',
                    'email.email' => 'L\'adresse email doit être valide.',
                    'email.unique' => 'Cette adresse email est déjà utilisée par un autre membre.',
                    'genre.required' => 'Le genre est obligatoire.',
                    'genre.in' => 'Le genre doit être M ou F.',
                    'date_naissance.date' => 'La date de naissance doit être valide.',
                    'date_naissance.before_or_equal' => 'La date de naissance ne peut pas être dans le futur.',
                    'lieu_naissance.regex' => 'Le lieu de naissance ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes.',
                    'date_mariage.date' => 'La date de mariage doit être valide.',
                    'date_mariage.before_or_equal' => 'La date de mariage ne peut pas être dans le futur.',
                    'lieu_mariage.regex' => 'Le lieu de mariage ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes.',
                    'telephone.regex' => 'Le téléphone doit contenir 8 à 15 chiffres (format: +225..., 00225... ou 07...).',
                    'telephone2.regex' => 'Le téléphone doit contenir 8 à 15 chiffres (format: +225..., 00225... ou 07...).',
                    'numero_cni.regex' => 'Le numéro CNI doit contenir 6 à 20 caractères (lettres, chiffres, espaces ou tirets).',
                    'profession.max' => 'La profession ne doit pas dépasser 100 caractères.',
                    'profession.regex' => 'La profession ne peut contenir que des lettres, espaces, tirets et apostrophes.',
                    'photo.image' => 'Le fichier doit être une image valide.',
                    'photo.mimes' => 'L\'image doit être au format JPEG, PNG ou JPG.',
                    'photo.max' => 'L\'image ne doit pas dépasser 5MB.',
                    'date_bapteme.required_if' => 'La date du baptême est obligatoire si vous avez coché le baptême.',
                    'date_bapteme.before_or_equal' => 'La date du baptême ne peut pas être dans le futur.',
                    'lieu_bapteme.regex' => 'Le lieu du baptême ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes.',
                    'date_premiere_communion.required_if' => 'La date de la première communion est obligatoire si vous avez coché.',
                    'date_premiere_communion.before_or_equal' => 'La date de la première communion ne peut pas être dans le futur.',
                    'lieu_premiere_communion.regex' => 'Le lieu de la première communion ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes.',
                    'date_mariage_religieux.required_if' => 'La date du mariage religieux est obligatoire si vous avez coché.',
                    'date_mariage_religieux.before_or_equal' => 'La date du mariage religieux ne peut pas être dans le futur.',
                    'lieu_mariage_religieux.regex' => 'Le lieu du mariage religieux ne peut contenir que des lettres, chiffres, espaces, tirets et apostrophes.',
                ]
            );

            // Validations métier supplémentaires
            $this->validateBusinessRules($validated);

            // Vérifier que le conducteur est connecté
            $conducteur = auth()->user();
            if (!$conducteur || !$conducteur->hasConducteurAccess()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès non autorisé. Seuls les conducteurs peuvent ajouter des membres.'
                ], 403);
            }

            // Récupérer la classe ID du conducteur
            $classeId = $conducteur->getManagedClasses()->first()?->id;
            if (!$classeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe assignée à votre compte conducteur.'
                ], 404);
            }

            // Famille de destination : soit une famille existante de la classe (choisie
            // explicitement, ex: depuis "Tous les Membres"), soit celle du conducteur par défaut.
            $familyId = $conducteur->family_id;
            if (!empty($validated['family_id'])) {
                $targetFamily = Family::query()->find($validated['family_id']);
                if (!$targetFamily || (int) $targetFamily->classe_id !== (int) $classeId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cette famille n\'appartient pas à votre classe.',
                    ], 403);
                }
                $familyId = $targetFamily->id;
            }

            DB::beginTransaction();

            // Traiter la photo si présente
            $photoPath = null;
            $profilePhotoUrl = null;
            if ($request->hasFile('photo')) {
                $photoFile = $request->file('photo');
                if ($photoFile && $photoFile->isValid()) {
                    $mime = $photoFile->getMimeType();
                    if ($mime && str_starts_with($mime, 'image/')) {
                        $photoPath = $photoFile->store('family_members', 'public');
                    }
                }
            } elseif (!empty($validated['profile_photo_url']) && is_string($validated['profile_photo_url'])) {
                $candidate = trim($validated['profile_photo_url']);
                // N'accepter que des chemins relatifs sûrs ou des URLs http(s)
                if (
                    str_starts_with($candidate, '/storage/') ||
                    str_starts_with($candidate, 'storage/') ||
                    str_starts_with($candidate, 'http://') ||
                    str_starts_with($candidate, 'https://')
                ) {
                    $profilePhotoUrl = str_starts_with($candidate, 'storage/')
                        ? '/' . $candidate
                        : $candidate;
                }
            }

            // Générer un identifiant unique via le trait
            $identifiant = self::generateIdentifier(
                $validated['nom'],
                $validated['prenom'],
                $validated['date_naissance'] ?? null
            );
            $password = '11111'; // Mot de passe fixe

            $resolvedFonctionIds = [];
            if (array_key_exists('fonction_ids', $validated) && is_array($validated['fonction_ids'])) {
                $resolvedFonctionIds = $validated['fonction_ids'];
            } elseif (!empty($validated['fonction_id'])) {
                $resolvedFonctionIds = [$validated['fonction_id']];
            }
            $resolvedFonctionIds = collect($resolvedFonctionIds)
                ->filter(fn ($id) => !is_null($id) && $id !== '')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->take(10)
                ->values()
                ->all();
            $professionDetail = $validated['profession_detail'] ?? $validated['profession'] ?? null;

            // Créer le nouvel utilisateur (membre)
            $newMember = User::create([
                'name' => trim($validated['prenom'] . ' ' . $validated['nom']),
                'nom' => $validated['nom'],
                'prenom' => $validated['prenom'],
                'email' => $validated['email'] ?? null,
                'password' => bcrypt($password),
                'identifier' => $identifiant,
                'role' => 'membre_famille',
                'telephone' => $validated['telephone'] ?? null,
                'telephone2' => $validated['telephone2'] ?? null,
                'photo_path' => $photoPath,
                'profile_photo_url' => $profilePhotoUrl,
                'genre' => $validated['genre'],
                'date_naissance' => $validated['date_naissance'] ?? null,
                'employment_status' => $validated['employment_status'] ?? null,
                'profession_detail' => $professionDetail,
                'profession' => $professionDetail,
                'classe_id' => $classeId,
                'family_id' => $familyId,
                'fonction_id' => $resolvedFonctionIds[0] ?? null,
                'statut' => 'actif',
                'must_change_password' => !empty($validated['email']),
                'email_verified_at' => !empty($validated['email']) ? now() : null,
            ]);

            $newMember->fonctions()->sync($resolvedFonctionIds);

            // Créer les données de sacrement si fournies
            UserSacrement::create([
                'user_id' => $newMember->id,
                'est_marie' => $this->stringToBoolean($validated['statut_marital'] === 'marie'),
                'mariage_civil_date' => $validated['date_mariage'] ?? null,
                'mariage_civil_lieu' => $validated['lieu_mariage'] ?? null,
                'baptise' => $this->stringToBoolean($validated['baptise'] ?? false),
                'bapteme_date' => $validated['date_bapteme'] ?? null,
                'bapteme_lieu' => $validated['lieu_bapteme'] ?? null,
                'premiere_communion' => $this->stringToBoolean($validated['premiere_communion'] ?? false),
                'premiere_communion_date' => $validated['date_premiere_communion'] ?? null,
                'premiere_communion_lieu' => $validated['lieu_premiere_communion'] ?? null,
                'marie_religieusement' => $this->stringToBoolean($validated['marie_religieusement'] ?? false),
                'mariage_religieux_date' => $validated['date_mariage_religieux'] ?? null,
                'mariage_religieux_lieu' => $validated['lieu_mariage_religieux'] ?? null,
            ]);

            // Envoyer email si l'utilisateur a fourni un email
            if (!empty($validated['email'])) {
                try {
                    Mail::to($newMember->email)->send(new SendCredentials($newMember, $identifiant, $password));
                    $newMember->credentials_sent_at = now();
                    $newMember->save();
                } catch (\Exception $emailError) {
                    Log::error('Erreur envoi email membre: ' . $emailError->getMessage());
                }
            }

            DB::commit();

            Log::info('Membre ajouté rapidement par conducteur', [
                'member_id' => $newMember->id,
                'conducteur_id' => $conducteur->id,
                'classe_id' => $classeId,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Membre ajouté avec succès à votre classe',
                'member' => [
                    'id' => $newMember->id,
                    'nom' => $newMember->nom,
                    'prenom' => $newMember->prenom,
                    'email' => $newMember->email,
                ]
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur ajout rapide membre: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l\'ajout du membre.',
                'error' => $e->getMessage(),
            ], 500);
        }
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

    /**
     * Vérifier si un email est déjà utilisé
     * GET /conducteur/check-email?email=...
     */
    public function checkEmail(Request $request)
    {
        $email = trim((string) $request->query('email', ''));

        if (empty($email)) {
            return response()->json(['taken' => false]);
        }

        $excludeId = (int) $request->query('exclude_id', 0);

        $query = User::where('email', $email);
        if ($excludeId > 0) {
            $query->where('id', '!=', $excludeId);
        }

        return response()->json(['taken' => $query->exists()]);
    }

    /**
     * Convertir une string 'true'/'false' ou booléen en entier 1/0
     */
    private function stringToBoolean($value)
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['true', '1', 'yes', 'on']) ? 1 : 0;
        }

        return (bool)$value ? 1 : 0;
    }
}

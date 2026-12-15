<?php

namespace App\Http\Controllers\Conducteur;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Family;
use App\Models\UserSacrement;
use App\Models\Classe;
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
use Inertia\Inertia;
use Illuminate\Validation\ValidationException;

class RegisterMemberController extends Controller
{
    use GeneratesIdentifier;

    /**
     * Afficher le formulaire de création de membre/responsable de famille
     * GET /conducteur/members/create
     */
    public function create()
    {
        $user = auth()->user();
        if (!$user->hasConducteurAccess()) {
            abort(403, 'Accès non autorisé');
        }

        $forbiddenFonctionIds = Fonction::forbiddenForAssignation()->pluck('id')->toArray();

        return Inertia::render('Conducteur/create_member', [
            'className' => $user->getManagedClasses()->first()?->nom ?? 'Classe non définie',
            'classe_id' => $user->classe_id,
            'auth' => $user,
            'forbiddenFonctionIds' => $forbiddenFonctionIds,
        ]);
    }

    /**
     * Créer un responsable de famille + membres directement dans la table users
     * POST /conducteur/members
     * Traite les données du formulaire create_member.jsx (formulaire famille complète)
     */
    public function store(Request $request)
    {
        try {
            // 1. VALIDER LES DONNÉES - Structure imbriquée famille/responsable/membres
            $validated = $request->validate([
                // Famille
                'famille.nom' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\'-]+$/u'],
                'famille.adresse' => ['nullable', 'string', 'max:1000'],
                'famille.quartier' => ['nullable', 'string', 'max:255'],
                'famille.ville' => ['nullable', 'string', 'max:255'],
                'famille.classe_id' => ['nullable', 'exists:classes,id'],
                'famille.telephone' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],

                // Responsable
                'responsable.nom' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\'-]+$/u'],
                'responsable.prenom' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\s\'-]+$/u'],
                'responsable.email' => ['required', 'email:rfc', 'unique:users,email'],
                'responsable.tel' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'responsable.telephone2' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'responsable.dateNaissance' => ['nullable', 'date', 'before_or_equal:today'],
                'responsable.genre' => ['required', 'in:M,F'],
                'responsable.lieuNaissance' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'responsable.numeroCni' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9\s-]{6,20}$/i'],
                'responsable.profession' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'responsable.employment_status' => ['nullable', 'in:TRAVAILLEUR,ETUDIANT,RETRAITE,SANS_EMPLOI'],
                'responsable.fonction_professionnelle' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'responsable.fonction_ids' => ['nullable', 'array', 'max:10'],
                'responsable.fonction_ids.*' => ['integer', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                    if (Fonction::isForbidden($value)) {
                        $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                    }
                }],
                'responsable.adresse' => ['nullable', 'string', 'max:1000'],
                'responsable.ville_id' => ['nullable', 'exists:villes,id'],
                'responsable.statutMarital' => ['nullable', 'string', 'max:50'],
                'responsable.dateMariage' => ['nullable', 'date', 'before_or_equal:today'],
                'responsable.lieuMariage' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'responsable.dateDivorce' => ['nullable', 'date', 'before_or_equal:today'],
                'responsable.lieuDivorce' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'responsable.dateDeces' => ['nullable', 'date', 'before_or_equal:today'],
                'responsable.lieuDeces' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'responsable.baptise' => ['nullable', 'in:true,false,1,0'],
                'responsable.dateBapteme' => ['nullable', 'date', 'before_or_equal:today', 'required_if:responsable.baptise,1'],
                'responsable.lieuBapteme' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:responsable.baptise,1'],
                'responsable.premiereCommunion' => ['nullable', 'in:true,false,1,0'],
                'responsable.datePremiereCommunion' => ['nullable', 'date', 'before_or_equal:today', 'required_if:responsable.premiereCommunion,1'],
                'responsable.lieuPremiereCommunion' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:responsable.premiereCommunion,1'],
                'responsable.marieReligieusement' => ['nullable', 'in:true,false,1,0'],
                'responsable.dateMariageReligieux' => ['nullable', 'date', 'before_or_equal:today', 'required_if:responsable.marieReligieusement,1'],
                'responsable.lieuMariageReligieux' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:responsable.marieReligieusement,1'],
                'responsable.photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],

                // Membres (tableau)
                'membres' => ['nullable', 'array'],
                'membres.*.nom' => ['required', 'string', 'min:2', 'max:50', 'regex:/^[\p{L}\s\'-]+$/u'],
                'membres.*.prenom' => ['required', 'string', 'min:2', 'max:100', 'regex:/^[\p{L}\s\'-]+$/u'],
                'membres.*.email' => ['nullable', 'email:rfc', 'unique:users,email'],
                'membres.*.telephone' => ['nullable', 'string', 'max:20', 'regex:/^(\+|00)?[0-9]{8,15}$/'],
                'membres.*.relation' => ['nullable', 'string', 'max:100'],
                'membres.*.genre' => ['required', 'in:M,F'],
                'membres.*.dateNaissance' => ['nullable', 'date', 'before_or_equal:today'],
                'membres.*.lieuNaissance' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'membres.*.numeroCni' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9\s-]{6,20}$/i'],
                'membres.*.statutMarital' => ['nullable', 'string', 'max:50'],
                'membres.*.dateMariage' => ['nullable', 'date', 'before_or_equal:today'],
                'membres.*.lieuMariage' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'membres.*.dateDivorce' => ['nullable', 'date', 'before_or_equal:today'],
                'membres.*.lieuDivorce' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'membres.*.dateDeces' => ['nullable', 'date', 'before_or_equal:today'],
                'membres.*.lieuDeces' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'membres.*.baptise' => ['nullable', 'in:true,false,1,0'],
                'membres.*.dateBapteme' => ['nullable', 'date', 'before_or_equal:today', 'required_if:membres.*.baptise,1'],
                'membres.*.lieuBapteme' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:membres.*.baptise,1'],
                'membres.*.premiereCommunion' => ['nullable', 'in:true,false,1,0'],
                'membres.*.datePremiereCommunion' => ['nullable', 'date', 'before_or_equal:today', 'required_if:membres.*.premiereCommunion,1'],
                'membres.*.lieuPremiereCommunion' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:membres.*.premiereCommunion,1'],
                'membres.*.marieReligieusement' => ['nullable', 'in:true,false,1,0'],
                'membres.*.dateMariageReligieux' => ['nullable', 'date', 'before_or_equal:today', 'required_if:membres.*.marieReligieusement,1'],
                'membres.*.lieuMariageReligieux' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u', 'required_if:membres.*.marieReligieusement,1'],
                'membres.*.fonction' => ['nullable', 'string', 'max:255'],
                'membres.*.fonction_ids' => ['nullable', 'array', 'max:10'],
                'membres.*.fonction_ids.*' => ['integer', 'exists:fonctions,id', function ($attribute, $value, $fail) {
                    if (Fonction::isForbidden($value)) {
                        $fail('Vous n\'êtes pas autorisé à accorder la fonction « ' . Fonction::getForbiddenName($value) . ' ».');
                    }
                }],
                'membres.*.profession' => ['nullable', 'string', 'max:100', 'regex:/^[\p{L}\p{N}\s\'-]+$/u'],
                'membres.*.employment_status' => ['nullable', 'in:TRAVAILLEUR,ETUDIANT,RETRAITE,SANS_EMPLOI'],
                'membres.*.photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:5120'],

                'type' => ['nullable', 'string'],
                'consentement' => ['nullable'],
            ]);

            // 2. VÉRIFIER QUE LE CONDUCTEUR EXISTE
            $conducteur = auth()->user();
            if (!$conducteur || !$conducteur->hasConducteurAccess()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Accès non autorisé. Seuls les conducteurs peuvent enregistrer des membres.'
                ], 403);
            }

            // 3. RÉCUPÉRER LA CLASSE ID DU CONDUCTEUR (toujours utiliser la classe du conducteur)
            $classeId = $conducteur->getManagedClasses()->first()?->id;
            if (!$classeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune classe assignée à votre compte conducteur. Contactez un administrateur.'
                ], 404);
            }

            DB::beginTransaction();

            // 4. CRÉER LE RESPONSABLE (User)
            $responsableData = $validated['responsable'];
            $responsableFonctionIds = $this->resolveFonctionIdsFromPayload(
                $responsableData['fonction_ids'] ?? null,
                $responsableData['fonction'] ?? null,
            );
            $identifiant = self::generateIdentifier(
                $responsableData['nom'],
                $responsableData['prenom'],
                $responsableData['dateNaissance'] ?? null
            );
            $motDePasse = '11111';

            // Gérer la photo du responsable
            $responsablePhotoPath = null;
            if ($request->hasFile('responsable.photo')) {
                $responsablePhotoPath = $request->file('responsable.photo')->store('photos/users', 'public');
            }

            $responsableUser = User::create([
                'name' => trim($responsableData['prenom'] . ' ' . $responsableData['nom']),
                'nom' => $responsableData['nom'],
                'prenom' => $responsableData['prenom'],
                'email' => $responsableData['email'],
                'password' => bcrypt($motDePasse),
                'identifier' => $identifiant,
                'role' => 'responsable_famille',
                'telephone' => $responsableData['tel'] ?? null,
                'telephone2' => $responsableData['telephone2'] ?? null,
                'photo_path' => $responsablePhotoPath,
                'classe_id' => $classeId,
                'genre' => $responsableData['genre'] ?? null,
                'date_naissance' => $responsableData['dateNaissance'] ?? null,
                'profession' => $responsableData['profession'] ?? $responsableData['fonction_professionnelle'] ?? null,
                'employment_status' => $responsableData['employment_status'] ?? null,
                'fonction_id' => $responsableFonctionIds[0] ?? null,
                'statut' => 'actif',
                'ville_id' => $responsableData['ville_id'] ?? null,
                'must_change_password' => true,
                'email_verified_at' => now(),
            ]);
            $responsableUser->fonctions()->sync($responsableFonctionIds);

            // Créer les sacrements pour le responsable
            UserSacrement::create([
                'user_id' => $responsableUser->id,
                'est_marie' => $this->stringToBoolean($responsableData['statutMarital'] === 'marie'),
                'mariage_civil_date' => $responsableData['dateMariage'] ?? null,
                'mariage_civil_lieu' => $responsableData['lieuMariage'] ?? null,
                'est_divorce' => $this->stringToBoolean($responsableData['statutMarital'] === 'divorce'),
                'divorce_date' => $responsableData['dateDivorce'] ?? null,
                'divorce_lieu' => $responsableData['lieuDivorce'] ?? null,
                'est_veuf' => $this->stringToBoolean($responsableData['statutMarital'] === 'veuf'),
                'deces_conjoint_date' => $responsableData['dateDeces'] ?? null,
                'deces_conjoint_lieu' => $responsableData['lieuDeces'] ?? null,
                'dot_effectue' => false,
                'dot_date' => null,
                'dot_lieu' => null,
                'baptise' => $this->stringToBoolean($responsableData['baptise']),
                'bapteme_date' => $responsableData['dateBapteme'] ?? null,
                'bapteme_lieu' => $responsableData['lieuBapteme'] ?? null,
                'premiere_communion' => $this->stringToBoolean($responsableData['premiereCommunion']),
                'premiere_communion_date' => $responsableData['datePremiereCommunion'] ?? null,
                'premiere_communion_lieu' => $responsableData['lieuPremiereCommunion'] ?? null,
                'marie_religieusement' => $this->stringToBoolean($responsableData['marieReligieusement']),
                'mariage_religieux_date' => $responsableData['dateMariageReligieux'] ?? null,
                'mariage_religieux_lieu' => $responsableData['lieuMariageReligieux'] ?? null,
            ]);

            // 5. CRÉER LA FAMILLE
            $familleData = $validated['famille'];
            $family = Family::create([
                'nom' => $familleData['nom'],
                'classe_id' => $classeId,
                'responsable_id' => $responsableUser->id,
                'adresse' => $familleData['adresse'] ?? null,
                'quartier' => $familleData['quartier'] ?? null,
                'email' => $responsableData['email'] ?? null,
                'telephone' => $familleData['telephone'] ?? null,
                'telephone2' => $responsableData['telephone2'] ?? null,
                'ville_id' => $familleData['ville'] ?? null,
            ]);

            // Mettre à jour le responsable avec family_id
            $responsableUser->update(['family_id' => $family->id]);

            // 6. CRÉER LES MEMBRES DE LA FAMILLE
            if (isset($validated['membres']) && is_array($validated['membres'])) {
                foreach ($validated['membres'] as $i => $membreData) {
                    $membreFonctionIds = $this->resolveFonctionIdsFromPayload(
                        $membreData['fonction_ids'] ?? null,
                        $membreData['fonction'] ?? null,
                    );
                    // Créer un User pour chaque membre (toujours, même sans email)
                    $membreIdentifiant = self::generateIdentifier(
                        $membreData['nom'],
                        $membreData['prenom'],
                        $membreData['dateNaissance'] ?? null
                    );
                    $membrePassword = '11111';

                    // Gérer la photo du membre
                    $membrePhotoPath = null;
                    if ($request->hasFile("membres.$i.photo")) {
                        $photoFile = $request->file("membres.$i.photo");
                        if ($photoFile && $photoFile->isValid()) {
                            $mime = $photoFile->getMimeType();
                            if ($mime && str_starts_with($mime, 'image/')) {
                                $membrePhotoPath = $photoFile->store('family_members/membres', 'public');
                            }
                        }
                    }

                    $membreEmail = !empty($membreData['email']) ? $membreData['email'] : null;

                    $membreUser = User::create([
                        'name' => trim($membreData['prenom'] . ' ' . $membreData['nom']),
                        'nom' => $membreData['nom'],
                        'prenom' => $membreData['prenom'],
                        'email' => $membreEmail,
                        'password' => bcrypt($membrePassword),
                        'identifier' => $membreIdentifiant,
                        'role' => 'membre_famille',
                        'telephone' => $membreData['telephone'] ?? null,
                        'photo_path' => $membrePhotoPath,
                        'classe_id' => $classeId,
                        'genre' => $membreData['genre'] ?? null,
                        'date_naissance' => $membreData['dateNaissance'] ?? null,
                        'profession' => $membreData['profession'] ?? null,
                        'employment_status' => $membreData['employment_status'] ?? null,
                        'fonction_id' => $membreFonctionIds[0] ?? null,
                        'relation' => $membreData['relation'] ?? null,
                        'family_id' => $family->id,
                        'statut' => 'actif',
                        'must_change_password' => true,
                        'email_verified_at' => now(),
                    ]);

                    // Créer les sacrements pour le membre
                    $membreUser->fonctions()->sync($membreFonctionIds);
                    UserSacrement::create([
                        'user_id' => $membreUser->id,
                        'est_marie' => $this->stringToBoolean($membreData['statutMarital'] === 'marie'),
                        'mariage_civil_date' => $membreData['dateMariage'] ?? null,
                        'mariage_civil_lieu' => $membreData['lieuMariage'] ?? null,
                        'est_divorce' => $this->stringToBoolean($membreData['statutMarital'] === 'divorce'),
                        'divorce_date' => $membreData['dateDivorce'] ?? null,
                        'divorce_lieu' => $membreData['lieuDivorce'] ?? null,
                        'est_veuf' => $this->stringToBoolean($membreData['statutMarital'] === 'veuf'),
                        'deces_conjoint_date' => $membreData['dateDeces'] ?? null,
                        'deces_conjoint_lieu' => $membreData['lieuDeces'] ?? null,
                        'dot_effectue' => false,
                        'dot_date' => null,
                        'dot_lieu' => null,
                        'baptise' => $this->stringToBoolean($membreData['baptise']),
                        'bapteme_date' => $membreData['dateBapteme'] ?? null,
                        'bapteme_lieu' => $membreData['lieuBapteme'] ?? null,
                        'premiere_communion' => $this->stringToBoolean($membreData['premiereCommunion']),
                        'premiere_communion_date' => $membreData['datePremiereCommunion'] ?? null,
                        'premiere_communion_lieu' => $membreData['lieuPremiereCommunion'] ?? null,
                        'marie_religieusement' => $this->stringToBoolean($membreData['marieReligieusement']),
                        'mariage_religieux_date' => $membreData['dateMariageReligieux'] ?? null,
                        'mariage_religieux_lieu' => $membreData['lieuMariageReligieux'] ?? null,
                    ]);
                }
            }

            // 7. ENVOYER EMAIL AU RESPONSABLE
            try {
                // Récupérer la classe pour l'email
                $classe = Classe::find($classeId);
                Mail::to($responsableUser->email)->send(new SendCredentials($responsableUser, $identifiant, $motDePasse, $classe));
                $responsableUser->credentials_sent_at = now();
                $responsableUser->save();
            } catch (\Exception $emailError) {
                Log::error('Erreur envoi email responsable: ' . $emailError->getMessage());
            }

            // Envoyer email aux membres qui ont un email
            if (isset($validated['membres']) && is_array($validated['membres'])) {
                foreach ($validated['membres'] as $i => $membreData) {
                    if (!empty($membreData['email'])) {
                        try {
                            $membreUser = User::where('email', $membreData['email'])->first();
                            if ($membreUser) {
                                $membreIdentifiant = $membreUser->identifier;
                                $membrePassword = '11111';
                                $membreUser->update(['password' => bcrypt($membrePassword)]);
                                Mail::to($membreUser->email)->send(new SendCredentials($membreUser, $membreIdentifiant, $membrePassword, $classe));
                                $membreUser->credentials_sent_at = now();
                                $membreUser->save();
                            }
                        } catch (\Exception $emailError) {
                            Log::error('Erreur envoi email membre: ' . $emailError->getMessage());
                        }
                    }
                }
            }

            DB::commit();

            Log::info('Famille créée directement par conducteur', [
                'family_id' => $family->id,
                'responsable_id' => $responsableUser->id,
                'membres_count' => count($validated['membres'] ?? []),
                'conducteur_id' => $conducteur->id,
            ]);

            return redirect()
                ->route('conducteur.inscriptions')
                ->with('success', 'Famille et membres enregistrés avec succès');
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur inscription directe: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Une erreur est survenue lors de l\'enregistrement.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Validations métier : cohérence genre/relation, dates sacrements
     * Appliqué aux données du responsable et de chaque membre
     */
    private function validateBusinessRules(array $validated): void
    {
        // Valider le responsable
        if (isset($validated['responsable'])) {
            $this->validatePersonRules($validated['responsable'], 'responsable');
        }

        // Valider chaque membre
        if (isset($validated['membres']) && is_array($validated['membres'])) {
            foreach ($validated['membres'] as $index => $membre) {
                try {
                    $this->validatePersonRules($membre, "membres.{$index}");
                } catch (ValidationException $e) {
                    // Re-throw with prefix
                    $prefixedErrors = [];
                    foreach ($e->errors() as $field => $messages) {
                        $prefixedErrors["membres.{$index}.{$field}"] = $messages;
                    }
                    throw ValidationException::withMessages($prefixedErrors);
                }
            }
        }
    }

    /**
     * Validations pour une personne (responsable ou membre)
     */
    private function validatePersonRules(array $data, string $prefix): void
    {
        $errors = [];

        // 1. Cohérence genre ↔ relation
        $genre = $data['genre'] ?? $data['responsable.genre'] ?? $data['genre'] ?? null;
        $relation = $data['relation'] ?? $data['responsable.relation'] ?? $data['relation'] ?? null;

        $masculineRelations = ['Père', 'Grand-père', 'Fils', 'Frère', 'Oncle', 'Cousin', 'Époux', 'Beau-père', 'Beau-fils', 'Tuteur', 'Neveu', 'Demi-frère', 'Petit-fils', 'Arrière-grand-père', 'Beau-frère', 'Gendre', 'Parrain'];
        $feminineRelations = ['Mère', 'Grand-mère', 'Fille', 'Sœur', 'Tante', 'Cousine', 'Épouse', 'Belle-mère', 'Belle-fille', 'Tutrice', 'Nièce', 'Demi-sœur', 'Petite-fille', 'Arrière-grand-mère', 'Belle-sœur', 'Marraine'];

        if ($genre === 'M' && $relation && in_array($relation, $feminineRelations, true)) {
            $errors[$prefix . '.relation'] = "La relation « {$relation} » est incompatible avec le genre Masculin.";
        } elseif ($genre === 'F' && $relation && in_array($relation, $masculineRelations, true)) {
            $errors[$prefix . '.relation'] = "La relation « {$relation} » est incompatible avec le genre Féminin.";
        }

        // 2. Cohérence dates sacrements : baptême <= première communion <= mariage religieux
        $dateBapteme = $data['dateBapteme'] ?? $data['date_bapteme'] ?? null;
        $datePremiereCommunion = $data['datePremiereCommunion'] ?? $data['date_premiere_communion'] ?? null;
        $dateMariageReligieux = $data['dateMariageReligieux'] ?? $data['date_mariage_religieux'] ?? null;

        if ($dateBapteme && $datePremiereCommunion && $dateBapteme > $datePremiereCommunion) {
            $errors[$prefix . '.datePremiereCommunion'] = 'La date de la première communion doit être postérieure ou égale à la date du baptême.';
        }

        // 3. Date baptême <= date naissance
        $dateNaissance = $data['dateNaissance'] ?? $data['date_naissance'] ?? null;
        if ($dateBapteme && $dateNaissance && $dateBapteme < $dateNaissance) {
            $errors[$prefix . '.dateBapteme'] = 'La date du baptême ne peut pas être antérieure à la date de naissance.';
        }

        if ($datePremiereCommunion && $dateNaissance && $datePremiereCommunion < $dateNaissance) {
            $errors[$prefix . '.datePremiereCommunion'] = 'La date de la première communion ne peut pas être antérieure à la date de naissance.';
        }

        if ($dateMariageReligieux && $dateNaissance && $dateMariageReligieux < $dateNaissance) {
            $errors[$prefix . '.dateMariageReligieux'] = 'La date du mariage religieux ne peut pas être antérieure à la date de naissance.';
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Convertir une string 'true'/'false' ou booléen en entier 1/0
     * Utilisé pour les colonnes boolean qui reçoivent des strings de FormData
     */
    private function stringToBoolean($value)
    {
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['true', '1', 'yes', 'on']) ? 1 : 0;
        }

        return (bool) $value ? 1 : 0;
    }

    private function resolveFonctionIdsFromPayload($fonctionIdsPayload, $fonctionLegacyPayload): array
    {
        $ids = [];

        if (is_array($fonctionIdsPayload)) {
            $ids = $fonctionIdsPayload;
        } elseif (is_string($fonctionLegacyPayload) && $fonctionLegacyPayload !== '') {
            $ids = array_map('trim', explode(',', $fonctionLegacyPayload));
        } elseif (!is_null($fonctionLegacyPayload) && $fonctionLegacyPayload !== '') {
            $ids = [$fonctionLegacyPayload];
        }

        return collect($ids)
            ->filter(fn ($id) => !is_null($id) && $id !== '')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->take(2)
            ->all();
    }
}







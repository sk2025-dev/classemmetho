<?php

namespace App\Http\Requests;

use App\Rules\CompatibleGenreLienParente;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class InscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['nullable', 'in:famille,conducteur'],

            // Responsable (champ obligatoires pour type=famille)
            'name' => ['required_if:type,famille', 'string', 'max:255'],
            'prenom' => ['required_if:type,famille', 'string', 'max:255'],
            'email' => ['required_if:type,famille', 'email', 'max:255', 'unique:users,email'],
            'password' => ['nullable', 'string', 'min:8'],
            'telephone' => ['required_if:type,famille', 'string', 'max:50'],
            'date_naissance' => ['required_if:type,famille', 'date', 'before_or_equal:today'],
            'genre' => ['required_if:type,famille', 'in:M,F'],
            'profession' => ['required_if:type,famille', 'string', 'max:255'],
            'statutMarital' => ['required_if:type,famille', 'string', 'max:50'],
            'relation' => ['nullable', 'string', 'max:100', new CompatibleGenreLienParente()],

            // Optional / meta
            'role' => ['nullable', 'string', 'max:50'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],

            // Famille and members
            'famille' => ['required_if:type,famille', 'array'],
            'famille.nom' => ['required_if:type,famille', 'string', 'max:255'],
            'famille.adresse' => ['nullable', 'string', 'max:500'],
            'famille.quartier' => ['required_if:type,famille', 'string', 'max:255'],
            'famille.ville' => ['required_if:type,famille', 'string', 'max:255'],
            'famille.telephone' => ['required_if:type,famille', 'string', 'max:50'],

            'membres' => ['nullable', 'array'],
            'membres.*.nom' => ['required_with:membres', 'string', 'max:255'],
            'membres.*.prenom' => ['required_with:membres', 'string', 'max:255'],
            'membres.*.genre' => ['required_with:membres', 'in:M,F'],
            'membres.*.relation' => ['required_with:membres', 'string', 'max:100', new CompatibleGenreLienParente()],

            'consentement' => ['required_if:type,famille', 'accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            // Famille
            'famille.nom.required_if' => 'Le nom de la famille est requis.',
            'famille.quartier.required_if' => 'Le quartier est requis.',
            'famille.ville.required_if' => 'La ville est requise.',
            'famille.telephone.required_if' => 'Le téléphone de la famille est requis.',

            // Responsable
            'name.required_if' => 'Le nom du responsable est requis.',
            'prenom.required_if' => 'Le prénom du responsable est requis.',
            'email.required_if' => 'L\'email est requis.',
            'email.unique' => 'Cet email est déjà utilisé.',
            'email.email' => 'Le format de l\'email est invalide.',
            'telephone.required_if' => 'Le téléphone du responsable est requis.',
            'date_naissance.required_if' => 'La date de naissance est requise.',
            'genre.required_if' => 'Le genre est requis.',
            'genre.in' => 'Le genre doit être M ou F.',
            'profession.required_if' => 'La profession est requise.',
            'statutMarital.required_if' => 'Le statut marital est requis.',
            'relation.compatible_genre_lien_parente' => 'Le lien de parenté n\'est pas compatible avec le genre sélectionné.',

            // Membres
            'membres.*.nom.required_with' => 'Le nom du membre est requis.',
            'membres.*.prenom.required_with' => 'Le prénom du membre est requis.',
            'membres.*.genre.required_with' => 'Le genre du membre est requis.',
            'membres.*.genre.in' => 'Le genre du membre doit être M ou F.',
            'membres.*.relation.required_with' => 'La relation / lien filial est requise pour chaque membre.',
            'membres.*.relation.compatible_genre_lien_parente' => 'Le lien de parenté n\'est pas compatible avec le genre du membre.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            // Validation responsable: genre <-> relation (vérification supplémentaire côté serveur)
            $genre = $this->input('genre');
            $relation = $this->input('relation');

            // Si pas de genre mais lien de parenté fourni -> erreur
            if (empty($genre) && !empty($relation)) {
                $validator->errors()->add('relation', 'Le lien de parenté ne peut pas être défini sans avoir sélectionné un genre.');
            }

            // Validation membres: genre <-> relation
            $membres = $this->input('membres', []);
            foreach ($membres as $index => $membre) {
                $mGenre = $membre['genre'] ?? null;
                $mRelation = $membre['relation'] ?? null;

                // Si pas de genre mais lien de parenté fourni -> erreur
                if (empty($mGenre) && !empty($mRelation)) {
                    $validator->errors()->add("membres.{$index}.relation", 'Le lien de parenté ne peut pas être défini sans avoir sélectionné un genre.');
                }

                // Vérifier compatibilité genre/relation
                if ($mGenre && $mRelation && !$this->isRelationCompatibleWithGender($mRelation, $mGenre)) {
                    $validator->errors()->add("membres.{$index}.relation", "La relation « {$mRelation} » n'est pas compatible avec le genre « {$mGenre} ».");
                }
            }
        });
    }

    /**
     * Vérifie si un lien de parenté est compatible avec un genre.
     * Liste exhaustive selon les exigences du projet.
     */
    private function isRelationCompatibleWithGender(string $relation, string $gender): bool
    {
        // Liens autorisés pour Masculin (M)
        $liensMasculin = [
            'Père', 'Fils', 'Frère', 'Époux', 'Mari',
            'Grand-père', 'Petit-fils', 'Oncle', 'Neveu',
            'Beau-père', 'Beau-frère', 'Gendre',
            'Enfant', 'Tuteur', 'Autre',
        ];

        // Liens autorisés pour Féminin (F)
        $liensFeminin = [
            'Mère', 'Fille', 'Sœur', 'Épouse', 'Femme',
            'Grand-mère', 'Petite-fille', 'Tante', 'Nièce',
            'Belle-mère', 'Belle-sœur', 'Bru',
            'Enfant', 'Tutrice', 'Autre',
        ];

        // Liens neutres (compatibles avec les deux genres)
        $liensNeutres = [
            'Conjoint(e)', 'Ami de la famille', 'Parrain', 'Marraine',
            'Responsable', 'Chef de famille', 'Cousin', 'Cousine',
            'Demi-frère', 'Demi-sœur', 'Arrière-grand-père', 'Arrière-grand-mère',
            'Beau-fils', 'Belle-fille',
        ];

        // Vérifier les liens neutres
        if (in_array($relation, $liensNeutres, true)) {
            return true;
        }

        if ($gender === 'M') {
            return in_array($relation, $liensMasculin, true);
        }

        if ($gender === 'F') {
            return in_array($relation, $liensFeminin, true);
        }

        return true;
    }
}

<?php

namespace App\Http\Requests\ActesLiturgiques;

use App\Services\ProgrammeObsequesService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class StoreActeLiturgiqueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Regex Unicode pour valider un nom/prénom : lettres uniquement (avec accents, tirets, apostrophes, espaces, points, virgules, esperluette)
     * Au moins DEUX lettres, pas de chiffres, pas de caractères spéciaux interdits
     */
    protected function nameRegex(): string
    {
        return '/^(?=(?:.*\p{L}){2,})[\p{L}\s\'\x{2019}\-\.,&]+$/u';
    }

    /**
     * Regex Unicode pour valider un lieu : au moins 2 lettres
     */
    protected function lieuRegex(): string
    {
        return '/^(?=(?:.*\p{L}){2,}).+$/u';
    }

    /**
     * Règle de validation pour un champ nom/prénom
     */
    protected function nameRule(): array
    {
        return ['required', 'string', 'min:2', 'max:100', 'regex:' . $this->nameRegex()];
    }

    /**
     * Normalise le programme d'obsèques (lignes structurées) avant validation,
     * pour que le service qui persiste `details` reçoive des lignes propres.
     */
    protected function prepareForValidation(): void
    {
        $details = $this->input('details');

        if (is_array($details) && isset($details['programme_evenements']) && is_array($details['programme_evenements'])) {
            $details['programme_evenements'] = app(ProgrammeObsequesService::class)
                ->normalize($details['programme_evenements']);
            $this->merge(['details' => $details]);
        }
    }

    /**
     * Les règles imbriquées `details.programme_evenements.*` amènent Laravel à
     * ne conserver, dans `validated()['details']`, que la clé `programme_evenements`
     * et à supprimer `nom_defunt`, `lien_familial`, `sexe_defunt`, etc.
     * On restitue donc le tableau `details` complet (déjà normalisé dans
     * prepareForValidation()) après validation.
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated();

        $fullDetails = (array) $this->input('details', []);
        if ($fullDetails !== []) {
            $data['details'] = array_merge($fullDetails, $data['details'] ?? []);
        }

        return data_get($data, $key, $default);
    }

    public function rules(): array
    {
        return array_merge(
            app(ProgrammeObsequesService::class)->rules('details.programme_evenements'),
            [
            'type_acte' => ['required', Rule::in([
                'bapteme',
                'premiere_communion',
                'bapteme_premiere_communion',
                'confirmation',
                'mariage',
                'naissance',
                'deces',
                'annonce',
            ])],
            'membre_id' => ['nullable', 'integer', 'exists:users,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'date_souhaitee' => ['nullable', 'date'],
            'details' => ['required', 'array'],
            'pieces_jointes' => ['nullable', 'array', 'max:5'],
            'pieces_jointes.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'note_conducteur' => ['nullable', 'string'],
            'note_pastorale' => ['nullable', 'string'],
            'note_admin' => ['nullable', 'string'],
            ]
        );
    }

    public function messages(): array
    {
        return app(ProgrammeObsequesService::class)->messages('details.programme_evenements');
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $details = (array) $this->input('details', []);
            $type = $this->input('type_acte');

            $requiredByType = [
                'bapteme' => [],
                'premiere_communion' => ['date', 'lieu'],
                'bapteme_premiere_communion' => ['date', 'lieu'],
                'confirmation' => ['confirmand', 'date', 'lieu'],
                'mariage' => [],
                'naissance' => ['nom_enfant', 'date_naissance'],
                'deces' => ['date_deces'],
                'annonce' => ['titre', 'contenu'],
            ];

            foreach (($requiredByType[$type] ?? []) as $field) {
                if (!array_key_exists($field, $details) || $details[$field] === null || $details[$field] === '') {
                    $validator->errors()->add("details.{$field}", "Le champ {$field} est obligatoire pour le type {$type}.");
                }
            }

            // Validation des dates : ne pas accepter de dates futures pour les événements passés
            if ($type === 'naissance' && !empty($details['date_naissance'])) {
                $dateNaissance = \Carbon\Carbon::parse($details['date_naissance']);
                if ($dateNaissance->gt(now())) {
                    $validator->errors()->add('details.date_naissance', 'La date de naissance ne peut pas être dans le futur.');
                }
            }

            if ($type === 'deces' && !empty($details['date_deces'])) {
                $dateDeces = \Carbon\Carbon::parse($details['date_deces']);
                if ($dateDeces->gt(now())) {
                    $validator->errors()->add('details.date_deces', 'La date de décès ne peut pas être dans le futur.');
                }
            }

            // Heure du culte : si le créneau « Autre » est choisi, l'heure libre
            // saisie est obligatoire et doit rester courte (colonne details JSON).
            $heureCulte = trim((string) ($details['heure_culte'] ?? ''));
            if ($heureCulte !== '' && mb_strtolower($heureCulte) === 'autre') {
                $heureLibre = trim((string) ($details['heure_culte_libre'] ?? ''));
                if ($heureLibre === '') {
                    $validator->errors()->add(
                        'details.heure_culte_libre',
                        "Précisez l'heure du culte lorsque « Autre » est sélectionné."
                    );
                } elseif (mb_strlen($heureLibre) > 10) {
                    $validator->errors()->add(
                        'details.heure_culte_libre',
                        "L'heure du culte saisie ne doit pas dépasser 10 caractères."
                    );
                } elseif (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $heureLibre)) {
                    // Format attendu : HH:MM (ex. 11:30), comme le renvoie <input type="time">.
                    $validator->errors()->add(
                        'details.heure_culte_libre',
                        "Saisissez une heure valide au format HH:MM (ex. 11:30)."
                    );
                }
            }

            // Décès : si la famille déclare disposer d'un programme d'obsèques,
            // au moins une étape doit être renseignée.
            if (
                $type === 'deces'
                && ($details['programme_obseques'] ?? null) === 'oui'
                && empty($details['programme_evenements'])
            ) {
                $validator->errors()->add(
                    'details.programme_evenements',
                    "Ajoutez au moins une étape au programme d'obsèques, ou indiquez que vous n'en disposez pas encore."
                );
            }

            if ($type === 'naissance') {
                $nomPere = trim((string) ($details['nom_pere'] ?? ''));
                $nomMere = trim((string) ($details['nom_mere'] ?? ''));
                $parents = trim((string) ($details['parents'] ?? ''));
                $lien = trim((string) ($details['lien_enfant'] ?? ''));

                if ($lien === 'Pere' && $nomMere === '') {
                    $validator->errors()->add(
                        'details.nom_mere',
                        'Le nom de la mere est obligatoire quand le lien avec l\'enfant est Pere.'
                    );
                    return;
                }

                if ($lien === 'Mere' && $nomPere === '') {
                    $validator->errors()->add(
                        'details.nom_pere',
                        'Le nom du pere est obligatoire quand le lien avec l\'enfant est Mere.'
                    );
                    return;
                }

                if ($nomPere === '' && $nomMere === '' && $parents === '') {
                    $validator->errors()->add(
                        'details.nom_pere',
                        'Renseignez au moins un parent (nom du pere ou nom de la mere).'
                    );
                }
            }

            // Validation pour les annonces
            if ($type === 'annonce') {
                // La date de publication ne doit pas être dans le passé (si fournie)
                if (!empty($details['date_publication'])) {
                    $datePub = \Carbon\Carbon::parse($details['date_publication']);
                    if ($datePub->lt(now()->startOfDay())) {
                        $validator->errors()->add('details.date_publication', 'La date de publication ne peut pas être dans le passé.');
                    }
                }

                // La date d'expiration doit être après la date de publication
                if (!empty($details['date_expiration']) && !empty($details['date_publication'])) {
                    $dateExp = \Carbon\Carbon::parse($details['date_expiration']);
                    $datePub = \Carbon\Carbon::parse($details['date_publication']);
                    if ($dateExp->lte($datePub)) {
                        $validator->errors()->add('details.date_expiration', 'La date d\'expiration doit être postérieure à la date de publication.');
                    }
                } elseif (!empty($details['date_expiration'])) {
                    $dateExp = \Carbon\Carbon::parse($details['date_expiration']);
                    if ($dateExp->lte(now())) {
                        $validator->errors()->add('details.date_expiration', 'La date d\'expiration doit être dans le futur.');
                    }
                }
            }
        });

        // Validation stricte des noms/prénoms pour tous les types d'actes
        $validator->after(function ($validator) {
            $details = (array) $this->input('details', []);
            $type = $this->input('type_acte');

            // Champs nom/prénom à valider selon le type d'acte
            $nameFieldsByType = [
                'bapteme' => ['nom_enfant', 'parents', 'parrain', 'marraine'],
                'premiere_communion' => ['nom_enfant', 'parents', 'parrain', 'marraine'],
                'bapteme_premiere_communion' => ['nom_enfant', 'parents', 'parrain', 'marraine'],
                'confirmation' => ['confirmand'],
                'mariage' => ['conjoint_1', 'conjoint_2', 'conjoint_nom', 'conjoint_prenom', 'temoin_homme', 'temoin_femme'],
                'naissance' => ['nom_enfant', 'nom_pere', 'nom_mere', 'parents', 'lien_enfant', 'declarant_nom', 'declarant_prenom', 'demandeur_nom', 'demandeur_prenom'],
                'deces' => ['nom_defunt', 'temoin_homme', 'temoin_femme'],
                'annonce' => [],
            ];

            $nameFields = $nameFieldsByType[$type] ?? [];

            foreach ($nameFields as $field) {
                if (isset($details[$field]) && $details[$field] !== null && $details[$field] !== '') {
                    $value = trim((string) $details[$field]);
                    if ($value !== '') {
                        if (!preg_match($this->nameRegex(), $value)) {
                            $validator->errors()->add(
                                "details.{$field}",
                                "Le champ {$field} doit contenir un nom valide (lettres, espaces, tirets, apostrophes, points, virgules, « et » ou « & » ; sans chiffres)."
                            );
                        }
                    }
                }
            }
        });

        // Validation stricte des lieux (bapteme_lieu, lieu) pour tous les types d'actes concernés
        $validator->after(function ($validator) {
            $details = (array) $this->input('details', []);
            $type = $this->input('type_acte');

            // Champs lieu à valider selon le type d'acte
            $lieuFieldsByType = [
                'bapteme' => ['bapteme_lieu'],
                'premiere_communion' => ['bapteme_lieu', 'lieu'],
                'bapteme_premiere_communion' => ['bapteme_lieu', 'lieu'],
                'confirmation' => ['lieu'],
                'mariage' => ['lieu'],
                'naissance' => ['lieu_naissance'],
                'deces' => ['lieu_deces'],
            ];

            $lieuFields = $lieuFieldsByType[$type] ?? [];

            foreach ($lieuFields as $field) {
                if (isset($details[$field]) && $details[$field] !== null && $details[$field] !== '') {
                    $value = trim((string) $details[$field]);
                    if ($value !== '') {
                        if (!preg_match($this->lieuRegex(), $value)) {
                            $validator->errors()->add(
                                "details.{$field}",
                                "Le champ {$field} doit contenir un lieu valide (au moins 2 lettres)."
                            );
                        }
                    }
                }
            }
        });
    }
}

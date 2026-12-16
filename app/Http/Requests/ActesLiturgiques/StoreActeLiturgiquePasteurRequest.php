<?php

namespace App\Http\Requests\ActesLiturgiques;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActeLiturgiquePasteurRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Regex Unicode pour valider un nom/prénom : lettres uniquement (avec accents, tirets, apostrophes, espaces, points)
     * Au moins une lettre, pas de chiffres, pas de caractères spéciaux interdits
     */
    protected function nameRegex(): string
    {
        return '/^(?=(?:.*\p{L}){2,})[\p{L}\s\'\-\.,&]+$/u';
    }

    public function rules(): array
    {
        return [
            'type_acte' => ['required', Rule::in([
                'bapteme',
                'premiere_communion',
                'bapteme_premiere_communion',
                'confirmation',
                'mariage',
                'naissance',
                'deces',
            ])],
            'membre_id' => ['required', 'integer', 'exists:users,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'date_souhaitee' => ['nullable', 'date'],
            'details' => ['nullable', 'array'],
            'pieces_jointes' => ['nullable', 'array', 'max:5'],
            'pieces_jointes.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $details = (array) $this->input('details', []);
            $type = $this->input('type_acte');

            // Validation des dates : ne pas accepter de dates futures pour les événements passés
            if ($type === 'naissance' && !empty($details['date_naissance'])) {
                $dateNaissance = Carbon::parse($details['date_naissance']);
                if ($dateNaissance->gt(now())) {
                    $validator->errors()->add('details.date_naissance', 'La date de naissance ne peut pas être dans le futur.');
                }
            }

            if ($type === 'deces' && !empty($details['date_deces'])) {
                $dateDeces = Carbon::parse($details['date_deces']);
                if ($dateDeces->gt(now())) {
                    $validator->errors()->add('details.date_deces', 'La date de décès ne peut pas être dans le futur.');
                }
            }

            // Validation stricte des noms/prénoms
            $nameFieldsByType = [
                'bapteme' => ['nom_enfant', 'parents', 'parrain', 'marraine'],
                'premiere_communion' => ['nom_enfant', 'parents', 'parrain', 'marraine'],
                'bapteme_premiere_communion' => ['nom_enfant', 'parents', 'parrain', 'marraine'],
                'confirmation' => ['confirmand'],
                'mariage' => ['conjoint_1', 'conjoint_2', 'conjoint_nom', 'conjoint_prenom', 'temoin_homme', 'temoin_femme'],
                'naissance' => ['nom_enfant', 'nom_pere', 'nom_mere', 'parents', 'lien_enfant', 'declarant_nom', 'declarant_prenom', 'demandeur_nom', 'demandeur_prenom'],
                'deces' => ['nom_defunt', 'temoin_homme', 'temoin_femme'],
            ];

            $nameFields = $nameFieldsByType[$type] ?? [];

            foreach ($nameFields as $field) {
                if (isset($details[$field]) && $details[$field] !== null && $details[$field] !== '') {
                    $value = trim((string) $details[$field]);
                    if ($value !== '') {
                        if (!preg_match('/^(?=.*\p{L})[\p{L}\s\'\-\.,\/]+$/u', $value)) {
                            $validator->errors()->add(
                                "details.{$field}",
                                "Le champ {$field} doit contenir un nom valide (lettres, espaces, tirets, apostrophes, points, virgules, « et » ou « & » ; sans chiffres)."
                            );
                        }
                    }
                }
            }
        });
    }
}

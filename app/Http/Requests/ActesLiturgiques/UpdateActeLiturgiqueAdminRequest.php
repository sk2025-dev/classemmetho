<?php

namespace App\Http\Requests\ActesLiturgiques;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateActeLiturgiqueAdminRequest extends FormRequest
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
            'type_acte' => ['sometimes', Rule::in([
                'bapteme',
                'premiere_communion',
                'bapteme_premiere_communion',
                'confirmation',
                'mariage',
                'naissance',
                'deces',
            ])],
            'membre_id' => ['nullable', 'integer', 'exists:users,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'date_souhaitee' => ['nullable', 'date'],
            'details' => ['sometimes', 'array'],
            'note_conducteur' => ['nullable', 'string'],
            'note_pastorale' => ['nullable', 'string'],
            'note_admin' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $details = (array) $this->input('details', []);
            $type = $this->input('type_acte');

            // Validation stricte des noms/prénoms si details est fourni
            if (!empty($details) && $type) {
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
                            if (!preg_match('/^(?=.*\p{L})[\p{L}\s\'\-\.,\/]+$/u', $value)) {
                                $validator->errors()->add(
                                    "details.{$field}",
                                    "Le champ {$field} doit contenir un nom valide (lettres, espaces, tirets, apostrophes, points, virgules, « et » ou « & » ; sans chiffres)."
                                );
                            }
                        }
                    }
                }
            }
        });
    }
}

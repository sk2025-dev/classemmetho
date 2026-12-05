<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateMembreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $userId = $this->route('id') ?? $this->route('user');

        return [
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:255'],
            'genre' => ['nullable', 'in:M,F'],
            'telephone' => ['nullable', 'string', 'max:20'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'date_naissance' => ['nullable', 'date', 'before_or_equal:today'],
            'role' => ['nullable', 'string', 'max:50'],
            'profession' => ['nullable', 'string', 'max:255'],
            'relation' => ['nullable', 'string', 'max:100'],
            'fonction_id' => ['nullable', 'integer', 'exists:fonctions,id'],
            'classe_id' => ['nullable', 'integer', 'exists:classes,id'],
            'ville_id' => ['nullable', 'integer', 'exists:villes,id'],
            'family_id' => ['nullable', 'integer', 'exists:families,id'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,jpg,png', 'max:5120'],
            'identifier' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('users', 'identifier')->ignore($userId),
            ],
            'is_president_conducteurs' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function ($validator) {
            $genre = $this->input('genre');
            $relation = $this->input('relation');

            if ($genre && $relation && !$this->isRelationCompatibleWithGender($relation, $genre)) {
                $validator->errors()->add('relation', "La relation « {$relation} » n'est pas compatible avec le genre « {$genre} ».");
            }
        });
    }

    private function isRelationCompatibleWithGender(string $relation, string $gender): bool
    {
        $relationsByGender = [
            'M' => [
                'Père', 'Grand-père', 'Fils', 'Frère', 'Oncle', 'Cousin',
                'Époux', 'Beau-père', 'Beau-fils', 'Tuteur', 'Neveu',
                'Demi-frère', 'Petit-fils', 'Arrière-grand-père', 'Beau-frère',
                'Gendre', 'Parrain', 'Responsable', 'Chef de famille'
            ],
            'F' => [
                'Mère', 'Grand-mère', 'Fille', 'Sœur', 'Tante', 'Cousine',
                'Épouse', 'Belle-mère', 'Belle-fille', 'Tutrice', 'Nièce',
                'Demi-sœur', 'Petite-fille', 'Arrière-grand-mère', 'Belle-sœur',
                'Marraine'
            ],
            'both' => [
                'Ami de la famille', 'Conjoint(e)', 'Autre'
            ],
        ];

        $maleRelations = $relationsByGender['M'];
        $femaleRelations = $relationsByGender['F'];
        $neutralRelations = $relationsByGender['both'];

        if ($gender === 'M') {
            return in_array($relation, $maleRelations) || in_array($relation, $neutralRelations);
        }

        if ($gender === 'F') {
            return in_array($relation, $femaleRelations) || in_array($relation, $neutralRelations);
        }

        return true;
    }
}

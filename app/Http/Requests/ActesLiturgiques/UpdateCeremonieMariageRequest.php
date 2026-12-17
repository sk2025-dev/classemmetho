<?php

namespace App\Http\Requests\ActesLiturgiques;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Contracts\Validation\Validator;

class UpdateCeremonieMariageRequest extends FormRequest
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

    public function rules(): array
    {
        return [
            'date_souhaitee' => ['required', 'date'],
            'ceremonie_creneau' => ['required', 'string', 'in:matin,apres_midi'],
            'lieu_ceremonie' => ['required', 'string', 'max:255', 'regex:' . $this->lieuRegex()],
            'temoin_homme' => ['sometimes', 'string', 'max:255', 'regex:' . $this->nameRegex()],
            'temoin_femme' => ['sometimes', 'string', 'max:255', 'regex:' . $this->nameRegex()],
            'temoins' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'temoin_homme.regex' => "Le nom du témoin homme doit contenir un nom valide (lettres, espaces, tirets, apostrophes, points, virgules, « et » ou « & » ; sans chiffres).",
            'temoin_femme.regex' => "Le nom du témoin femme doit contenir un nom valide (lettres, espaces, tirets, apostrophes, points, virgules, « et » ou « & » ; sans chiffres).",
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $temoinHomme = trim((string) $this->input('temoin_homme', ''));
            $temoinFemme = trim((string) $this->input('temoin_femme', ''));

            // Les deux témoins sont obligatoires
            if ($temoinHomme === '' && $temoinFemme === '') {
                $validator->errors()->add('temoin_homme', 'Renseignez la date, le créneau, le lieu de la cérémonie ainsi que les deux témoins.');
            } elseif ($temoinHomme === '') {
                $validator->errors()->add('temoin_homme', 'Le témoin homme est obligatoire.');
            } elseif ($temoinFemme === '') {
                $validator->errors()->add('temoin_femme', 'Le témoin femme est obligatoire.');
            }

            // La date de cérémonie ne doit pas être dans le passé
            $dateSouhaitee = $this->input('date_souhaitee');
            if ($dateSouhaitee) {
                $date = \Carbon\Carbon::parse($dateSouhaitee);
                if ($date->lt(now()->startOfDay())) {
                    $validator->errors()->add('date_souhaitee', 'La date de cérémonie ne peut pas être dans le passé.');
                }
            }
        });
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
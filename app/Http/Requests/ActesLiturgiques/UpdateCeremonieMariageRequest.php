<?php

namespace App\Http\Requests\ActesLiturgiques;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCeremonieMariageRequest extends FormRequest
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
        return '/^(?=.*\p{L})[\p{L}\s\'\-\.,\/]+$/u';
    }

    public function rules(): array
    {
        return [
            'date_souhaitee' => ['required', 'date'],
            'ceremonie_creneau' => ['required', 'string', 'in:matin,apres_midi'],
            'lieu_ceremonie' => ['required', 'string', 'max:255'],
            'temoin_homme' => ['required', 'string', 'max:255', 'regex:' . $this->nameRegex()],
            'temoin_femme' => ['required', 'string', 'max:255', 'regex:' . $this->nameRegex()],
            'temoins' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'temoin_homme.regex' => 'Le nom du témoin homme doit contenir un nom valide (lettres uniquement, sans chiffres).',
            'temoin_femme.regex' => 'Le nom du témoin femme doit contenir un nom valide (lettres uniquement, sans chiffres).',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $temoinHomme = trim((string) $this->input('temoin_homme', ''));
            $temoinFemme = trim((string) $this->input('temoin_femme', ''));

            if ($temoinHomme === '' || $temoinFemme === '') {
                $validator->errors()->add('temoin_homme', 'Veuillez renseigner le témoin femme et le témoin homme.');
            }
        });
    }
}
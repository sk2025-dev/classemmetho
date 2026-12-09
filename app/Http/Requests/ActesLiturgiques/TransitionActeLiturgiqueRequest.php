<?php

namespace App\Http\Requests\ActesLiturgiques;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class TransitionActeLiturgiqueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'statut' => ['required', Rule::in([
                'EN_ATTENTE_CONDUCTEUR',
                'TRANSMISE_AU_BUREAU_CONDUCTEUR',
                'REFUSEE_PAR_BUREAU_CONDUCTEUR',
                'TRANSMISE_AU_PASTEUR',
                'VALIDEE',
                'CELEBRE',
                'TERMINE',
                'REFUSEE_PAR_CONDUCTEUR',
                'REFUSEE_PAR_PASTEUR',
                'REFUSEE_PAR_ADMIN',
                'ARCHIVEE',
            ])],
            'commentaire' => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $status = $this->input('statut');
            $comment = trim((string) $this->input('commentaire', ''));

            $refusStatuts = [
                'REFUSEE_PAR_CONDUCTEUR',
                'REFUSEE_PAR_BUREAU_CONDUCTEUR',
                'REFUSEE_PAR_PASTEUR',
                'REFUSEE_PAR_ADMIN',
            ];

            if (in_array($status, $refusStatuts, true) && $comment === '') {
                $validator->errors()->add('commentaire', 'Le motif est obligatoire en cas de refus.');
            }

            // Bureau des conducteurs : motif obligatoire pour renvoyer au conducteur
            $retourConducteurStatuts = ['EN_ATTENTE_CONDUCTEUR', 'SOUMISE'];
            if (in_array($status, $retourConducteurStatuts, true) && $comment === '') {
                $validator->errors()->add('commentaire', 'Le motif est obligatoire pour renvoyer la demande au conducteur.');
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

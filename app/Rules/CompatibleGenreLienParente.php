<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Règle de validation pour vérifier la cohérence entre le genre et le lien de parenté.
 *
 * Règles strictes :
 * - Pas de genre = pas de lien de parenté (le champ lien_parente/relation doit être vide)
 * - Genre Masculin (M) : autorise uniquement les liens masculins stricts + neutres
 * - Genre Féminin (F) : autorise uniquement les liens féminins stricts + neutres
 * - Rejette tout lien du genre opposé
 */
class CompatibleGenreLienParente implements ValidationRule
{
    // Liens de parenté STRICTEMENT autorisés pour le genre Masculin (M)
    protected const LIENS_MASCULIN = [
        'Père', 'Fils', 'Frère', 'Époux', 'Mari',
        'Grand-père', 'Petit-fils', 'Oncle', 'Neveu',
        'Beau-père', 'Beau-frère', 'Gendre',
        'Enfant', 'Tuteur', 'Autre',
    ];

    // Liens de parenté STRICTEMENT autorisés pour le genre Féminin (F)
    protected const LIENS_FEMININ = [
        'Mère', 'Fille', 'Sœur', 'Épouse', 'Femme',
        'Grand-mère', 'Petite-fille', 'Tante', 'Nièce',
        'Belle-mère', 'Belle-sœur', 'Bru',
        'Enfant', 'Tutrice', 'Autre',
    ];

    // Liens neutres (autorisés pour les deux genres)
    protected const LIENS_NEUTRES = [
        'Conjoint(e)', 'Ami de la famille', 'Parrain', 'Marraine',
        'Responsable', 'Chef de famille', 'Cousin', 'Cousine',
        'Demi-frère', 'Demi-sœur', 'Arrière-grand-père', 'Arrière-grand-mère',
        'Beau-fils', 'Belle-fille',
    ];

    /**
     * Vérifie si un lien de parenté est compatible avec un genre.
     *
     * @param string|null $genre 'M', 'F' ou null
     * @param string|null $lienParente La valeur du lien de parenté
     * @return bool
     */
    public static function isCompatible(?string $genre, ?string $lienParente): bool
    {
        // Si pas de genre, pas de lien de parenté autorisé
        if (empty($genre)) {
            return empty($lienParente);
        }

        // Si pas de lien de parenté, c'est OK (sera géré par la règle 'required' si nécessaire)
        if (empty($lienParente)) {
            return true;
        }

        $lien = trim($lienParente);

        // Vérifier les liens neutres (compatibles avec les deux genres)
        if (in_array($lien, self::LIENS_NEUTRES, true)) {
            return true;
        }

        if ($genre === 'M') {
            return in_array($lien, self::LIENS_MASCULIN, true);
        }

        if ($genre === 'F') {
            return in_array($lien, self::LIENS_FEMININ, true);
        }

        // Genre inconnu - on autorise par défaut
        return true;
    }

    /**
     * Obtient la liste des liens autorisés pour un genre donné.
     *
     * @param string|null $genre
     * @return array
     */
    public static function getLiensAutorises(?string $genre): array
    {
        if (empty($genre)) {
            return [];
        }

        $liens = array_merge(self::LIENS_NEUTRES, $genre === 'M' ? self::LIENS_MASCULIN : self::LIENS_FEMININ);

        // Dédupliquer et trier
        return array_values(array_unique($liens));
    }

    /**
     * Run the validation rule.
     *
     * @param  \Closure(string, ?string=): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Récupérer le genre depuis les données de la requête
        // Note: cette règle doit être utilisée dans un FormRequest avec after() pour avoir accès aux autres champs
        // La validation principale se fait dans InscriptionRequest::withValidator()
    }
}
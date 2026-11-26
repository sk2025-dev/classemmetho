<?php

namespace App\Helpers;

/**
 * Utilitaires de formatage et validation des numéros de téléphone
 *
 * Formats supportés :
 * - International E.164 : +225701020304 (recommandé)
 * - International avec 00 : 00225701020304
 * - Local CI (existant) : 0701020304, 701020304, 225701020304
 *
 * Stockage recommandé : format E.164 sans le '+' initial (ex: 225701020304)
 * ou format national CI sans zéro (ex: 701020304)
 */
class PhoneHelper
{
    /**
     * Formater un numéro de téléphone vers le format de stockage
     *
     * Règles :
     * - Si format international détecté (+ ou 00) : retourne E.164 sans le '+' (ex: 225701020304)
     * - Si format local CI : retourne format national sans zéro initial (ex: 701020304)
     * - Nettoie tous les caractères non-numériques (espaces, tirets, parenthèses, etc.)
     */
    public static function formatPhone(?string $phone): string
    {
        if (!$phone) {
            return '';
        }

        $original = $phone;
        $cleaned = preg_replace('/\D/', '', $phone);

        // Détecter format international explicite (+ ou 00 au début)
        $isInternational = str_starts_with($phone, '+') || str_starts_with($phone, '00');

        if ($isInternational) {
            // Format international : garder le code pays + numéro national
            // Enlever le '+' ou '00' initial
            if (str_starts_with($cleaned, '00')) {
                $cleaned = substr($cleaned, 2);
            }
            // Si commence par le code pays CI (225) et qu'on est en mode international, on garde
            return $cleaned;
        }

        // Format local CI : logique existante (enlever 0 initial, puis 225)
        $changed = true;
        while ($changed) {
            $changed = false;

            // Enlever le zéro initial
            if (str_starts_with($cleaned, '0')) {
                $cleaned = substr($cleaned, 1);
                $changed = true;
                continue;
            }

            // Enlever le préfixe 225 au début (format local avec code pays)
            if (str_starts_with($cleaned, '225')) {
                $cleaned = substr($cleaned, 3);
                $changed = true;
                continue;
            }
        }

        return $cleaned;
    }

    /**
     * Formater un numéro vers le format E.164 complet (avec +)
     * Utile pour l'affichage ou l'envoi vers APIs externes (WhatsApp, SMS, etc.)
     */
    public static function formatPhoneE164(?string $phone): string
    {
        $formatted = self::formatPhone($phone);
        if (!$formatted) {
            return '';
        }

        // Si format international détecté à l'origine, formatPhone garde le code pays
        if (self::isInternationalFormat($phone)) {
            return '+' . $formatted;
        }

        // Format local CI détecté -> ajouter code pays CI
        // Format national CI : 9-10 chiffres sans 225 au début
        if ((strlen($formatted) === 9 || strlen($formatted) === 10) && !str_starts_with($formatted, '225')) {
            return '+225' . $formatted;
        }

        // Par défaut, ajouter +
        return '+' . $formatted;
    }

    /**
     * Valider un numéro de téléphone (tous formats)
     *
     * Formats acceptés :
     * - E.164 : +225701020304 (8-15 chiffres après +)
     * - International 00 : 00225701020304
     * - National CI sans zéro : 701020304 (9 chiffres) ou 7010203040 (10 chiffres)
     * - National CI avec zéro : 0701020304 (10 chiffres)
     * - Local avec code pays : 225701020304 (12-13 chiffres)
     */
    public static function isValidPhone(?string $phone): bool
    {
        if (!$phone) {
            return false;
        }

        $cleaned = preg_replace('/\D/', '', $phone);
        $hasPlusPrefix = str_starts_with(trim($phone), '+');
        $hasDoubleZeroPrefix = str_starts_with(trim($phone), '00');

        // Format E.164 explicite (+ au début)
        if ($hasPlusPrefix) {
            // + suivi de 8 à 15 chiffres (norme E.164 max 15 chiffres)
            return strlen($cleaned) >= 8 && strlen($cleaned) <= 15;
        }

        // Format international avec 00
        if ($hasDoubleZeroPrefix) {
            // 00 + 8 à 15 chiffres
            return strlen($cleaned) >= 10 && strlen($cleaned) <= 17; // 00 + 8-15
        }

        // Formats locaux CI (existant)
        // Format 1: 9-10 chiffres sans zéro initial (ex: 701020304 ou 7010203040)
        if ((strlen($cleaned) === 9 || strlen($cleaned) === 10) && !str_starts_with($cleaned, '0')) {
            return true;
        }

        // Format 2: 10 chiffres avec zéro initial (ex: 0701020304)
        if (strlen($cleaned) === 10 && str_starts_with($cleaned, '0')) {
            return true;
        }

        // Format 3: 11 chiffres avec zéro initial (ex: 07010203040 - rare mais possible)
        if (strlen($cleaned) === 11 && str_starts_with($cleaned, '0')) {
            return true;
        }

        // Format 4: 12-13 chiffres avec code pays 225 au début (ex: 225701020304)
        if ((strlen($cleaned) === 12 || strlen($cleaned) === 13) && str_starts_with($cleaned, '225')) {
            return true;
        }

        return false;
    }

    /**
     * Détecter si un numéro est au format international
     */
    public static function isInternationalFormat(?string $phone): bool
    {
        if (!$phone) {
            return false;
        }
        $trimmed = trim($phone);
        return str_starts_with($trimmed, '+') || str_starts_with($trimmed, '00');
    }

    /**
     * Obtenir le code pays d'un numéro (si détectable)
     * Retourne null si indéterminé
     */
    public static function getCountryCode(?string $phone): ?string
    {
        if (!$phone) {
            return null;
        }

        $cleaned = preg_replace('/\D/', '', $phone);

        // Format E.164 ou 00 : code pays au début
        if (self::isInternationalFormat($phone)) {
            // Pour 00, enlever le préfixe 00 avant d'analyser
            $analyzed = $cleaned;
            if (str_starts_with($cleaned, '00')) {
                $analyzed = substr($cleaned, 2);
            }

            // Codes pays courants (1-3 chiffres)
            // 225 = CI, 33 = FR, 1 = US/CA, etc.
            if (str_starts_with($analyzed, '225')) return '225';
            if (str_starts_with($analyzed, '33')) return '33';
            if (str_starts_with($analyzed, '1')) return '1';
            // Par défaut, prendre les 1-3 premiers chiffres
            return substr($analyzed, 0, 3);
        }

        // Format local avec 225 explicite
        if (str_starts_with($cleaned, '225')) {
            return '225';
        }

        return null;
    }

    /**
     * Normaliser un numéro CNI (Carte Nationale d'Identité)
     * - Convertit en majuscules
     * - Trim espaces début/fin
     * - Supprime espaces et tirets internes
     * Retourne la version brute alphanumérique
     */
    public static function formatCni(?string $cni): string
    {
        if (!$cni) {
            return '';
        }

        // Trim et majuscules
        $cleaned = mb_strtoupper(trim($cni));

        // Supprimer espaces et tirets internes
        $cleaned = str_replace([' ', '-'], '', $cleaned);

        return $cleaned;
    }

    /**
     * Valider un numéro CNI
     * Saisie brute tolérante : lettres majuscules, chiffres, espaces, tirets (6-20 caractères)
     * Après nettoyage : alphanumérique strict 6-20 caractères
     */
    public static function isValidCni(?string $cni): bool
    {
        if (!$cni) {
            return false;
        }

        // Vérification format brut (tolérant)
        if (!preg_match('/^[A-Z0-9\s-]{6,20}$/i', $cni)) {
            return false;
        }

        // Nettoyage et vérification format strict
        $cleaned = self::formatCni($cni);
        return preg_match('/^[A-Z0-9]{6,20}$/', $cleaned) === 1;
    }
}
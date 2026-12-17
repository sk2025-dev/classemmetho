<?php

namespace App\Support;

use App\Models\ActeLiturgique;
use App\Models\User;

final class SacrementAccess
{
    public static function responsable(User $user): bool
    {
        return (bool) $user->family_id && (in_array($user->role, ['responsable_famille', 'responsable'], true)
            || (bool) $user->is_family_responsible);
    }

    public static function canRegister(User $user): bool
    {
        return self::responsable($user) || (in_array($user->role, ['conducteur', 'bureau_conducteur'], true) && (bool) $user->classe_id);
    }

    public static function candidates(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()->where(function ($query) use ($user) {
            $query->whereRaw('1 = 0');
            if (self::responsable($user)) {
                $query->orWhere('family_id', $user->family_id);
            }
            if (in_array($user->role, ['conducteur', 'bureau_conducteur'], true) && $user->classe_id) {
                $query->orWhere('classe_id', $user->classe_id);
            }
        })->whereNotNull('family_id');
    }

    public static function bureau(User $user): bool
    {
        // La SEULE source de vérité est le booléen is_president_conducteurs
        return $user->isPresidentConducteurs();
    }

    public static function allowed(User $user): bool
    {
        return self::responsable($user) || self::bureau($user) || in_array($user->role, ['admin', 'pasteur', 'conducteur', 'bureau_conducteur'], true);
    }

    public static function owns(User $user, ActeLiturgique $acte): bool
    {
        return (self::responsable($user) && (int) $acte->family_id === (int) $user->family_id)
            || (in_array($user->role, ['conducteur', 'bureau_conducteur'], true) && $user->classe_id && (int) $acte->classe_id === (int) $user->classe_id && (int) $acte->created_by === (int) $user->id);
    }

    public static function reads(User $user, ActeLiturgique $acte): bool
    {
        if (($acte->suivi_sacrement['etape'] ?? null) === 'brouillon') {
            return $user->role === 'admin' || self::owns($user, $acte);
        }
        if (in_array($user->role, ['admin', 'pasteur'], true)) {
            return true;
        }
        // Le secretariat (booléen is_secretariat) est autorise a consulter
        // les dossiers et leurs pieces jointes, hors brouillons (garde au-dessus).
        if ((bool) $user->is_secretariat) {
            return true;
        }
        if (self::owns($user, $acte)) {
            return true;
        }
        if (in_array($user->role, ['conducteur', 'bureau_conducteur'], true) && $user->classe_id && (int) $user->classe_id === (int) $acte->classe_id) {
            return true;
        }
        // Bureau des conducteurs : accès à tout acte ayant atteint le stade bureau
        // (TRANSMISE_AU_BUREAU_CONDUCTEUR ou statut ultérieur), même sans liste_sacrement_id
        if (self::bureau($user)) {
            $statutsBureau = [
                ActeLiturgique::STATUT_TRANSMISE_AU_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_REFUSEE_PAR_BUREAU_CONDUCTEUR,
                ActeLiturgique::STATUT_TRANSMISE_AU_PASTEUR,
                ActeLiturgique::STATUT_VALIDEE,
                ActeLiturgique::STATUT_PUBLIEE,
                ActeLiturgique::STATUT_ARCHIVEE,
                ActeLiturgique::STATUT_CELEBRE,
                ActeLiturgique::STATUT_TERMINE,
            ];
            if (in_array($acte->statut, $statutsBureau, true)) {
                return true;
            }
        }

        return false;
    }
}

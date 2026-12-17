<?php

namespace App\Services;

use App\Models\ActeLiturgiqueHistorique;
use App\Models\User;

/**
 * Trace d'audit des telechargements / exports de documents.
 *
 * Chaque telechargement ou export (piece jointe, fiche PDF, certificat PDF)
 * est enregistre dans actes_liturgiques_historiques avec un statut synthetique
 * DOCUMENT_TELECHARGE, le nom du document dans le commentaire et l'acteur
 * a l'origine de l'action, afin que la trace apparaisse dans l'historique
 * de la fiche (modale de details).
 */
final class DocumentAuditService
{
    /** Statut synthetique utilise pour les lignes d'audit documentaire. */
    public const STATUT_AUDIT = 'DOCUMENT_TELECHARGE';

    /**
     * Enregistre une ligne d'audit pour un acte liturgique donne.
     *
     * @param  int|null  $acteId      Identifiant de l'acte concerne (null = pas d'acte rattache, ex. liste regroupee sans acte unique).
     * @param  string    $documentLibelle  Nom lisible du document (ex. « Fiche conducteur », « Certificat de bapteme »).
     * @param  string|null  $detail   Detail complementaire (ex. nom original d'une piece jointe, reference d'un certificat).
     * @param  string    $action      'telechargement', 'apercu' ou 'export'.
     */
    public static function record(
        ?int $acteId,
        string $documentLibelle,
        ?string $detail = null,
        string $action = 'telechargement',
        ?User $acteur = null,
    ): void {
        if (! $acteId) {
            return;
        }

        $libelleAction = match ($action) {
            'export' => 'Export de document',
            'apercu' => 'Aperçu du document',
            default => 'Telechargement de document',
        };
        $commentaire = $libelleAction.' : '.$documentLibelle;
        if ($detail) {
            $commentaire .= ' ('.$detail.')';
        }

        ActeLiturgiqueHistorique::create([
            'acte_id' => $acteId,
            'statut_precedent' => null,
            'statut_nouveau' => self::STATUT_AUDIT,
            'acteur_id' => $acteur?->id,
            'commentaire' => $commentaire,
        ]);
    }

    /**
     * Enregistre une ligne d'audit par acte pour un document couvrant
     * plusieurs actes (fiches regroupees, liste de sacrements).
     *
     * @param  iterable<int>  $acteIds
     */
    public static function recordForMany(iterable $acteIds, string $documentLibelle, ?string $detail = null, string $action = 'export', ?User $acteur = null): void
    {
        foreach ($acteIds as $acteId) {
            self::record((int) $acteId, $documentLibelle, $detail, $action, $acteur);
        }
    }
}
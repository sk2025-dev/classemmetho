/**
 * Constantes partagées pour les libellés, steppers et badges de statuts
 * Utilisé par tous les rôles : MembreFamille, ResponsableFamille, Conducteur,
 * PresidentConducteurs, Pasteur, Admin
 * Source unique de vérité pour l'affichage des workflows liturgiques
 */

// Icônes lucide partagées : aucune emoji en dur dans l'interface.
import { Bird, HandHeart, Heart, Megaphone, Star } from "lucide-react";

// ──────────────────────────────────────────────
// LIBELLÉS DES STATUTS (clé technique → libellé UI)
// ──────────────────────────────────────────────
export const STATUS_LABELS = {
    // Statuts principaux d'actes liturgiques
    SOUMISE: 'Soumise',
    EN_ATTENTE_CONDUCTEUR: 'En attente du conducteur',
    TRANSMISE_AU_BUREAU_CONDUCTEUR: 'Transmise au Bureau des Conducteurs',
    REFUSEE_PAR_BUREAU_CONDUCTEUR: 'Refusée par le Bureau des Conducteurs',
    TRANSMISE_AU_PASTEUR: 'Transmise au pasteur',
    VALIDEE: 'Validée',
    REFUSEE_PAR_CONDUCTEUR: 'Refusée par le conducteur',
    REFUSEE_PAR_PASTEUR: 'Refusée par le pasteur',
    REFUSEE_PAR_ADMIN: 'Refusée par l\'admin',
    ANNULEE: 'Annulée',
    CELEBRE: 'Célébré',
    TERMINE: 'Terminé',
    PUBLIEE: 'Publiée',
    ARCHIVEE: 'Archivée',

    // Statuts de cérémonie de mariage
    CEREMONIE_SOUMISE_AU_CONDUCTEUR: 'Date soumise au conducteur',
    CEREMONIE_TRANSMISE_AU_PASTEUR: 'Date transmise au pasteur',
    CEREMONIE_VALIDEE_PAR_PASTEUR: 'Date validée par le pasteur',
    CEREMONIE_REFUSEE_PAR_CONDUCTEUR: 'Date refusée par le conducteur',
    CEREMONIE_REFUSEE_PAR_PASTEUR: 'Date refusée par le pasteur',

    // Trace d'audit documentaire (DocumentAuditService backend)
    DOCUMENT_TELECHARGE: 'Téléchargement de document',
};

/**
 * Libellés des étapes (codes `suivi_sacrement.etape`, en minuscules).
 * Source partagée pour ne jamais afficher de code technique brut.
 */
export const ETAPE_LABELS = {
    brouillon: 'Brouillon',
    soumis: 'À vérifier',
    a_corriger: 'À corriger par la famille',
    controle: 'Validé par le conducteur',
    transmis: 'Liste transmise',
    admis: 'Admis par le pasteur',
    partiel: 'Célébration partielle',
    celebre: 'Célébré',
    refuse: 'Refusé / exclu',
    annule: 'Annulé',
    reporte: 'Reporté',
    archive: 'Archivé',
};

/**
 * Humanise un code technique inconnu : « TRANSMISE_AU_PASTEUR » → « Transmise au pasteur ».
 * Dernier recours pour garantir qu'aucun code brut n'apparaisse dans l'interface.
 */
export function humanizeStatus(statut) {
    const texte = String(statut ?? '')
        .trim()
        .replace(/_/g, ' ')
        .toLowerCase();
    if (!texte) return 'Non renseigné';
    return texte.charAt(0).toUpperCase() + texte.slice(1);
}

// ──────────────────────────────────────────────
// LIBELLÉS DES ÉTAPES DU WORKFLOW (stepper UI)
// ──────────────────────────────────────────────
export const STEP_LABELS = {
    // Workflow standard d'un acte liturgique
    SOUMISE: 'Soumise',
    EN_ATTENTE_CONDUCTEUR: 'Conducteur',
    TRANSMISE_AU_BUREAU_CONDUCTEUR: 'Bureau des Conducteurs',
    TRANSMISE_AU_PASTEUR: 'Pasteur',
    VALIDEE: 'Validée',

    // Workflow cérémonie de mariage
    CEREMONIE_SOUMISE_AU_CONDUCTEUR: 'Conducteur',
    CEREMONIE_TRANSMISE_AU_PASTEUR: 'Pasteur',
    CEREMONIE_VALIDEE_PAR_PASTEUR: 'Validée',
};

// ──────────────────────────────────────────────
// CLASSES CSS POUR BADGES DE STATUT (Tailwind / classes custom)
// ──────────────────────────────────────────────
export const STATUT_BADGE_CLASSES = {
    // En attente / En cours
    SOUMISE: 'bg-yellow-100 text-yellow-800 border-yellow-300',
    EN_ATTENTE_CONDUCTEUR: 'bg-yellow-100 text-yellow-800 border-yellow-300',
    TRANSMISE_AU_BUREAU_CONDUCTEUR: 'bg-yellow-100 text-yellow-800 border-yellow-300',
    TRANSMISE_AU_PASTEUR: 'bg-yellow-100 text-yellow-800 border-yellow-300',

    // Validé / Publié / Célébré / Terminé
    VALIDEE: 'bg-green-100 text-green-800 border-green-300',
    PUBLIEE: 'bg-green-100 text-green-800 border-green-300',
    CELEBRE: 'bg-green-100 text-green-800 border-green-300',
    TERMINE: 'bg-green-100 text-green-800 border-green-300',
    ARCHIVEE: 'bg-gray-100 text-gray-800 border-gray-300',

    // Annulée — rouge clair, texte rouge, bordure rouge
    ANNULEE: 'bg-red-50 text-red-700 border-red-200',

    // Refusé — rouge clair, texte rouge, bordure rouge
    REFUSEE_PAR_CONDUCTEUR: 'bg-red-50 text-red-700 border-red-200',
    REFUSEE_PAR_BUREAU_CONDUCTEUR: 'bg-red-50 text-red-700 border-red-200',
    REFUSEE_PAR_PASTEUR: 'bg-red-50 text-red-700 border-red-200',
    REFUSEE_PAR_ADMIN: 'bg-red-50 text-red-700 border-red-200',

    // Cérémonie mariage
    CEREMONIE_SOUMISE_AU_CONDUCTEUR: 'bg-yellow-100 text-yellow-800 border-yellow-300',
    CEREMONIE_TRANSMISE_AU_PASTEUR: 'bg-yellow-100 text-yellow-800 border-yellow-300',
    CEREMONIE_VALIDEE_PAR_PASTEUR: 'bg-green-100 text-green-800 border-green-300',
    CEREMONIE_REFUSEE_PAR_CONDUCTEUR: 'bg-red-50 text-red-700 border-red-200',
    CEREMONIE_REFUSEE_PAR_PASTEUR: 'bg-red-50 text-red-700 border-red-200',
};

// ──────────────────────────────────────────────
// HELPERS
// ──────────────────────────────────────────────

/**
 * Retourne le libellé UI pour un statut donné
 * @param {string} statut - Statut technique (ex: 'TRANSMISE_AU_BUREAU_CONDUCTEUR')
 * @returns {string} Libellé lisible
 */
export function getStatusLabel(statut) {
    if (!statut) return 'Non renseigné';
    if (STATUS_LABELS[statut]) return STATUS_LABELS[statut];
    const majuscule = String(statut).toUpperCase();
    if (STATUS_LABELS[majuscule]) return STATUS_LABELS[majuscule];
    const minuscule = String(statut).toLowerCase();
    if (ETAPE_LABELS[minuscule]) return ETAPE_LABELS[minuscule];
    return humanizeStatus(statut);
}

/**
 * Retourne le libellé d'étape pour un stepper
 * @param {string} step - Clé d'étape
 * @returns {string} Libellé lisible
 */
export function getStepLabel(step) {
    if (!step) return 'Non renseigné';
    if (STEP_LABELS[step]) return STEP_LABELS[step];
    const minuscule = String(step).toLowerCase();
    if (ETAPE_LABELS[minuscule]) return ETAPE_LABELS[minuscule];
    return humanizeStatus(step);
}

/**
 * Retourne la classe CSS pour un badge de statut
 * @param {string} statut - Statut technique
 * @returns {string} Classes CSS
 */
export function getBadgeClass(statut) {
    return STATUT_BADGE_CLASSES[statut] || 'bg-gray-100 text-gray-800 border-gray-300';
}

/**
 * Détermine si un statut est "en attente" (jaune)
 * @param {string} statut
 * @returns {boolean}
 */
export function isPendingStatus(statut) {
    const pending = [
        'SOUMISE',
        'EN_ATTENTE_CONDUCTEUR',
        'TRANSMISE_AU_BUREAU_CONDUCTEUR',
        'TRANSMISE_AU_PASTEUR',
        'CEREMONIE_SOUMISE_AU_CONDUCTEUR',
        'CEREMONIE_TRANSMISE_AU_PASTEUR',
    ];
    return pending.includes(statut);
}

/**
 * Détermine si un statut est "validé" (vert)
 * @param {string} statut
 * @returns {boolean}
 */
export function isValidatedStatus(statut) {
    const validated = [
        'VALIDEE',
        'PUBLIEE',
        'CELEBRE',
        'TERMINE',
        'ARCHIVEE',
        'CEREMONIE_VALIDEE_PAR_PASTEUR',
    ];
    return validated.includes(statut);
}

/**
 * Détermine si un statut est "refusé ou annulé" (rouge)
 * @param {string} statut
 * @returns {boolean}
 */
export function isRejectedStatus(statut) {
    return statut?.startsWith('REFUSEE') || statut?.startsWith('CEREMONIE_REFUSEE') || statut === 'ANNULEE';
}

// ──────────────────────────────────────────────
// ANNONCE_TYPES - Types d'annonces et prières
// Source unique de vérité pour l'affichage des types d'annonces
// ──────────────────────────────────────────────
export const ANNONCE_TYPES = [
    // Types de prières / actions de grâce (familiales)
    {
        value: "grace",
        label: "Prière d'action de grâce / remerciement",
        icon: HandHeart,
        color: "gold",
        category: "priere"
    },
    {
        value: "priere",
        label: "Prière d'intercession",
        icon: Heart,
        color: "violet",
        category: "priere"
    },
    {
        value: "generale",
        label: "Annonce libre / générale",
        icon: Megaphone,
        color: "blue",
        category: "annonce"
    },
    {
        value: "felicitations",
        label: "Félicitations",
        icon: Star,
        color: "pink",
        category: "annonce"
    },
    // Types d'annonces paroissiales (flash info)
    {
        value: "annonce",
        label: "Flash annonce",
        icon: Megaphone,
        color: "blue",
        category: "annonce"
    },
    {
        value: "annonce_liturgique",
        label: "Annonce liturgique",
        icon: Bird,
        color: "indigo",
        category: "annonce"
    },
];

// ──────────────────────────────────────────────
// KPIs « En cours / Succès / Échec »
// Calculés UNIQUEMENT sur le dernier statut de chaque acte.
// Miroir PHP : App\Models\ActeLiturgique::categorieStatut()
// ──────────────────────────────────────────────
export const KPI_CATEGORIES = {
    EN_COURS: 'en_cours',
    SUCCES: 'succes',
    ECHEC: 'echec',
};

export const KPI_LABELS = {
    en_cours: 'En cours',
    succes: 'Succès',
    echec: 'Échec',
};

const STATUTS_EN_COURS = new Set([
    'SOUMISE', 'EN_ATTENTE_CONDUCTEUR', 'TRANSMISE_AU_BUREAU_CONDUCTEUR', 'VALIDEE_CONDUCTEUR',
    'TRANSMISE_A_ADMIN', 'TRANSMISE_AU_PASTEUR',
    'CEREMONIE_SOUMISE_AU_CONDUCTEUR', 'CEREMONIE_TRANSMISE_AU_PASTEUR',
    // Étapes du circuit sacrements (suivi_sacrement.etape)
    'brouillon', 'soumis', 'controle', 'transmis', 'bureau', 'pasteur', 'a_corriger', 'partiel', 'reporte',
]);

const STATUTS_SUCCES = new Set([
    'VALIDEE', 'PUBLIEE', 'CELEBRE', 'TERMINE', 'ARCHIVEE', 'CEREMONIE_VALIDEE_PAR_PASTEUR',
    'admis', 'celebre', 'archive',
]);

const STATUTS_ECHEC = new Set([
    'ANNULEE', 'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR', 'REFUSEE_PAR_PASTEUR',
    'REFUSEE_PAR_ADMIN', 'CEREMONIE_REFUSEE_PAR_CONDUCTEUR', 'CEREMONIE_REFUSEE_PAR_PASTEUR',
    'refuse', 'annule',
]);

/**
 * Dernier statut significatif d'un acte.
 * - Sacrement : l'étape suivi_sacrement.etape ; si le dossier est archivé,
 *   son issue réelle (celebre, refuse, annule, reporte).
 * - Autres actes : le champ `statut`.
 * @param {Object} acte
 * @returns {string|null}
 */
export function getDernierStatut(acte) {
    const suivi = acte?.suivi_sacrement || acte?.details?.suivi_sacrement || null;
    const etape = suivi?.etape || null;

    if (etape === 'archive') {
        const issue = suivi?.issue || null;
        // Un dossier archivé « reporté » est clos sans célébration : c'est un échec.
        return issue === 'reporte' ? 'annule' : (issue || 'archive');
    }

    return etape || acte?.statut || null;
}

/**
 * Catégorie KPI d'un acte : 'en_cours' | 'succes' | 'echec' | null (statut inconnu).
 * @param {Object} acte
 * @returns {string|null}
 */
export function getKpiCategorie(acte) {
    const dernier = getDernierStatut(acte);
    if (!dernier) return null;
    if (STATUTS_ECHEC.has(dernier)) return KPI_CATEGORIES.ECHEC;
    if (STATUTS_SUCCES.has(dernier)) return KPI_CATEGORIES.SUCCES;
    if (STATUTS_EN_COURS.has(dernier)) return KPI_CATEGORIES.EN_COURS;
    return null;
}

/**
 * Compte une liste d'actes par catégorie KPI.
 * @param {Array<Object>} actes
 * @returns {{en_cours: number, succes: number, echec: number, total: number}}
 */
export function countActesParCategorie(actes = []) {
    const compteurs = { en_cours: 0, succes: 0, echec: 0, total: 0 };
    for (const acte of actes || []) {
        compteurs.total += 1;
        const categorie = getKpiCategorie(acte);
        if (categorie) compteurs[categorie] += 1;
    }
    return compteurs;
}

/**
 * Détermine si un statut est "terminal" (ne peut plus évoluer)
 * @param {string} statut
 * @returns {boolean}
 */
export function isTerminalStatus(statut) {
    const terminal = [
        'CELEBRE', 'TERMINE', 'ARCHIVEE', 'ANNULEE',
        'REFUSEE_PAR_CONDUCTEUR', 'REFUSEE_PAR_BUREAU_CONDUCTEUR',
        'REFUSEE_PAR_PASTEUR', 'REFUSEE_PAR_ADMIN',
        'CEREMONIE_VALIDEE_PAR_PASTEUR',
        'CEREMONIE_REFUSEE_PAR_CONDUCTEUR', 'CEREMONIE_REFUSEE_PAR_PASTEUR',
    ];
    return terminal.includes(statut);
}

/**
 * Détermine l'index d'étape pour le stepper en combinant etape (suivi_sacrement) et statut (business)
 * Utilisé pour les dossiers sacrements (baptême, première communion)
 *
 * @param {Object} dossier - Le dossier sacrement avec suivi_sacrement et statut
 * @returns {number} Index de l'étape actuelle (0-6 pour stepOrder: soumis, controle, transmis, bureau, pasteur, admis, celebre)
 */
export function getDossierStepIndex(dossier) {
    // Lire suivi_sacrement à la racine OU dans details (compatibilité)
    const suivi = dossier?.suivi_sacrement || dossier?.details?.suivi_sacrement || {};
    const etape = suivi?.etape || 'soumis';
    const statut = String(dossier?.statut || '').toUpperCase();

    // Mapper l'etape vers l'index dans stepOrder (7 étapes)
    const stepOrder = ['soumis', 'controle', 'transmis', 'bureau', 'pasteur', 'admis', 'celebre'];
    let baseIndex = stepOrder.indexOf(etape);

    // Si l'etape n'est pas dans stepOrder, on déduit depuis le statut business
    if (baseIndex === -1) {
        // Statuts business qui correspondent aux étapes
        if (statut === 'SOUMISE') baseIndex = 0;
        else if (statut === 'EN_ATTENTE_CONDUCTEUR') baseIndex = 1;
        else if (statut === 'TRANSMISE_AU_BUREAU_CONDUCTEUR') baseIndex = 2; // "Liste transmise"
        else if (statut === 'TRANSMISE_AU_PASTEUR') {
            // TRANSMISE_AU_PASTEUR peut signifier "transmis" (bureau actif) ou "bureau" (pasteur actif)
            // On utilise l'etape pour distinguer
            if (etape === 'transmis') baseIndex = 2; // Liste transmise, Bureau actif
            else if (etape === 'bureau') baseIndex = 3; // Bureau fait, Pasteur actif
            else if (etape === 'pasteur') baseIndex = 4; // Pasteur actif
            else baseIndex = 2; // Par défaut: Liste transmise
        } else if (statut === 'VALIDEE' || statut === 'PUBLIEE' || statut === 'ADMIS') baseIndex = 5;
        else if (statut === 'CELEBRE' || statut === 'TERMINE') baseIndex = 6;
        else if (statut === 'ARCHIVEE') baseIndex = 6;
        else baseIndex = 0;
    }

    // Gestion des cas de refus/annulation
    const refusedEtapes = ['refuse', 'annule', 'a_corriger'];
    if (refusedEtapes.includes(etape)) {
        // Pour les refus, on affiche l'étape où le refus s'est produit
        if (etape === 'a_corriger') return 1; // À corriger = étape controle
        if (etape === 'annule') return 0; // Annulé = étape soumis
        return 2; // Refusé par bureau = étape transmis
    }

    return Math.max(0, Math.min(baseIndex, stepOrder.length - 1));
}

/**
 * Retourne le libellé détaillé de l'étape pour un dossier sacrement
 * Combine etape + statut pour distinguer "Transmise au Bureau" vs "Transmise au Pasteur"
 *
 * @param {Object} dossier - Le dossier sacrement avec suivi_sacrement et statut
 * @returns {string} Libellé lisible de l'étape actuelle
 */
export function getDossierStageLabel(dossier) {
    // Lire suivi_sacrement à la racine OU dans details (compatibilité)
    const suivi = dossier?.suivi_sacrement || dossier?.details?.suivi_sacrement || {};
    const etape = suivi?.etape || 'soumis';
    const statut = String(dossier?.statut || '').toUpperCase();

    // Cas de refus/annulation
    if (etape === 'a_corriger') return 'À corriger par la famille — en attente de correction';
    if (etape === 'annule') return 'Annulée';
    if (etape === 'refuse') return 'Refusée / exclue';

    // Cas standards basés sur etape (7 étapes)
    switch (etape) {
        case 'soumis':
            return 'Soumis — en attente de vérification par le conducteur';
        case 'controle':
            return 'Validé par le conducteur — en attente de transmission au Bureau des conducteurs';
        case 'transmis':
            // TRANSMISE_AU_BUREAU_CONDUCTEUR = "Liste transmise", Bureau des conducteurs actif
            return 'Liste transmise — en attente du Bureau des conducteurs';
        case 'bureau':
            // Bureau fait, Pasteur actif
            return 'Transmise au pasteur — en attente de validation pastorale';
        case 'pasteur':
            // Pasteur actif
            return 'Transmise au pasteur — en attente de validation pastorale';
        case 'admis':
            return 'Admis par le pasteur — en attente de célébration';
        case 'partiel':
            return 'Célébration partielle enregistrée';
        case 'celebre':
            return 'Sacrement célébré — certificat disponible';
        case 'reporte':
            return 'Reportée';
        case 'archive':
            return 'Archivée';
        default:
            // Fallback sur le statut business si etape inconnue
            if (statut === 'TRANSMISE_AU_BUREAU_CONDUCTEUR') {
                return 'Liste transmise — en attente du Bureau des conducteurs';
            }
            if (statut === 'TRANSMISE_AU_PASTEUR') {
                // Sans etape précise, on assume bureau (pasteur actif)
                return 'Transmise au pasteur — en attente de validation pastorale';
            }
            if (statut === 'VALIDEE' || statut === 'PUBLIEE' || statut === 'ADMIS') {
                return 'Admis par le pasteur — en attente de célébration';
            }
            if (statut === 'CELEBRE' || statut === 'TERMINE') {
                return 'Sacrement célébré — certificat disponible';
            }
            if (statut === 'ARCHIVEE') {
                return 'Archivée';
            }
            return 'État non renseigné';
    }
}
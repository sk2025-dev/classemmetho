/**
 * Constantes partagées pour les libellés, steppers et badges de statuts
 * Utilisé par tous les rôles : MembreFamille, ResponsableFamille, Conducteur,
 * PresidentConducteurs, Pasteur, Admin
 * Source unique de vérité pour l'affichage des workflows liturgiques
 */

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
};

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
    return STATUS_LABELS[statut] || statut;
}

/**
 * Retourne le libellé d'étape pour un stepper
 * @param {string} step - Clé d'étape
 * @returns {string} Libellé lisible
 */
export function getStepLabel(step) {
    return STEP_LABELS[step] || step;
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
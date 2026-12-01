/**
 * Helpers partagés pour la classification stricte des actes liturgiques
 * Utiliser partout où on doit distinguer Annonces, Prières, Flash Info, etc.
 */

// Types d'actes liturgiques "classiques" (sacrements, état civil)
export const ACTE_CLASSIQUE_TYPES = [
    'bapteme',
    'premiere_communion',
    'bapteme_premiere_communion',
    'confirmation',
    'mariage',
    'naissance',
    'deces',
];

// Types d'annonces paroissiales (flash info, annonces liturgiques)
export const ANNOUNCE_PAROISSIALE_TYPES = [
    'annonce',
    'annonce_liturgique',
];

// Types de demandes de prière / actions de grâce / félicitations (familiales)
export const PRIERE_TYPES = [
    'priere',
    'grace',
    'generale',
    'felicitations',
];

// Tous les types d'annonces au sens large (paroissiales + prières)
export const ANNOUNCE_TYPES = [
    'annonce',
    'annonce_liturgique',
    'priere',
    'grace',
    'generale',
    'felicitations',
];

// Types gated (campagne annuelle)
export const TYPES_GATED = [
    'bapteme',
    'premiere_communion',
    'bapteme_premiere_communion',
];

/**
 * Vrai si c'est un acte liturgique classique (pas une annonce ni une prière)
 */
export function isActeClassique(type) {
    return ACTE_CLASSIQUE_TYPES.includes(type);
}

/**
 * Vrai si c'est une annonce paroissiale (flash info, annonce liturgique)
 * N'inclut PAS les demandes de prière/grâce familiales.
 */
export function isAnnonceParoissiale(type) {
    return ANNOUNCE_PAROISSIALE_TYPES.includes(type);
}

/**
 * Vrai si c'est une demande de prière / action de grâce / félicitations (familiale)
 * N'inclut PAS les annonces paroissiales.
 */
export function isPriere(type) {
    return PRIERE_TYPES.includes(type);
}

/**
 * Vrai si c'est une annonce au sens large (paroissiale + prières)
 */
export function isAnnonce(type) {
    return ANNOUNCE_TYPES.includes(type);
}

/**
 * Vrai si c'est une flash info paroissiale (annonce paroissiale + family_id === null)
 */
export function isFlashInfo(acte) {
    return isAnnonceParoissiale(acte?.type_acte) && acte?.family_id === null;
}

/**
 * Vrai si c'est une demande de prière familiale (prière + family_id !== null)
 */
export function isPriereFamiliale(acte) {
    return isPriere(acte?.type_acte) && acte?.family_id !== null;
}

/**
 * Vrai si le type est gated (campagne annuelle)
 */
export function isGatedType(type) {
    return TYPES_GATED.includes(type);
}

/**
 * Retourne le libellé lisible d'un type d'acte
 */
export function getTypeLabel(type) {
    const labels = {
        bapteme: 'Baptême',
        premiere_communion: 'Première Communion',
        bapteme_premiere_communion: 'Baptême + Première Communion',
        confirmation: 'Confirmation',
        mariage: 'Mariage',
        naissance: 'Naissance / Présentation',
        deces: 'Décès',
        annonce: 'Annonce paroissiale',
        annonce_liturgique: 'Annonce liturgique',
        priere: "Prière d'intercession",
        grace: "Action de grâce",
        generale: 'Demande de prière générale',
        felicitations: 'Félicitations',
    };
    return labels[type] || type;
}

/**
 * Vrai si c'est un type d'annonce (au sens large : paroissiale + prières)
 */
export function isAnnonceType(type) {
    return ANNOUNCE_TYPES.includes(type);
}

/**
 * Vrai si c'est un type d'annonce paroissiale
 */
export function isAnnonceParoissialeType(type) {
    return ANNOUNCE_PAROISSIALE_TYPES.includes(type);
}

/**
 * Vrai si c'est un type de prière/grâce
 */
export function isPriereType(type) {
    return PRIERE_TYPES.includes(type);
}

/**
 * Helper unifié pour récupérer les infos de refus d'un acte/annonce.
 * Retourne { isRefused, motif, refusePar } en vérifiant toutes les sources possibles
 * dans l'ordre de priorité (accordeurs unifiés du backend via model accessors).
 */
export function getRefusalInfo(item) {
    if (!item) return { isRefused: false, motif: null, refusePar: null };

    // Vérifier si l'acte est refusé (statut ou cérémonie)
    const statut = String(item?.statut || '').toUpperCase();
    const details = item?.details || {};
    const ceremonyStatut = String(details?.ceremonie_statut || '').toUpperCase();

    const isRefusedActe = statut.startsWith('REFUSEE');
    const isRefusedCeremony = ceremonyStatut.startsWith('CEREMONIE_REFUSEE');

    const isRefused = isRefusedActe || isRefusedCeremony;

    if (!isRefused) {
        return { isRefused: false, motif: null, refusePar: null };
    }

    // Utiliser les accesseurs unifiés du backend (motif_refus, refuse_par) si disponibles
    // Sinon fallback sur les champs locaux
    const motif = item?.motif_refus
        || item?.note_admin
        || item?.note_pastorale
        || item?.note_conducteur
        || item?.commentaire_refus
        || details?.motif_rejet
        || details?.motif_refus
        || details?.commentaire_refus
        || null;

    const refusePar = item?.refuse_par
        || (statut === 'REFUSEE_PAR_ADMIN' ? 'Administrateur' : null)
        || (statut === 'REFUSEE_PAR_BUREAU_CONDUCTEUR' ? 'Bureau des Conducteurs' : null)
        || (statut === 'REFUSEE_PAR_PASTEUR' ? 'Pasteur' : null)
        || (statut === 'REFUSEE_PAR_CONDUCTEUR' ? 'Conducteur' : null)
        || (ceremonyStatut === 'CEREMONIE_REFUSEE_PAR_CONDUCTEUR' ? 'Conducteur' : null)
        || (ceremonyStatut === 'CEREMONIE_REFUSEE_PAR_PASTEUR' ? 'Pasteur' : null)
        || (item?.historiques?.[0]?.acteur
            ? `${item.historiques[0].acteur.prenom} ${item.historiques[0].acteur.nom}`
            : null)
        || null;

    return { isRefused, motif, refusePar };
}
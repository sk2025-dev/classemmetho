/**
 * Helpers de formatage partagés par le flux unifié « Mes actes »
 * (cartes, stepline, modale de détails) de l'espace Responsable de famille.
 */

export const PRIERE_TYPES_KEYS = ["priere", "grace", "generale", "felicitations"];
export const SACREMENT_TYPES_KEYS = ["bapteme", "premiere_communion", "bapteme_premiere_communion"];

export const up = (v) => String(v ?? "").trim().toUpperCase();
export const low = (v) => String(v ?? "").trim().toLowerCase();

/** Date + heure au format obligatoire dd/mm/yyyy HH:mm (null si vide ou invalide). */
export function formatDateHeure(value) {
    if (!value) return null;
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return null;
    return d.toLocaleString("fr-FR", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });
}

/**
 * Date seule (dd/mm/yyyy) pour les champs « jour » (date souhaitée, date de naissance…).
 * On lit directement AAAA-MM-JJ pour éviter le décalage d'un jour dû au fuseau horaire
 * (Laravel sérialise une colonne `date` en « 2026-12-20T00:00:00Z »).
 */
export function formatJour(value) {
    if (!value) return null;
    const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (m) return `${m[3]}/${m[2]}/${m[1]}`;
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return String(value);
    return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric" });
}

/** Libellé lisible de l'heure de culte (07h30 / 09h30 / valeur libre). */
export function heureCulteLabel(value) {
    if (!value) return null;
    const v = low(value);
    if (/^0?7\s*[h:]\s*30/.test(v)) return "Culte de 07h30";
    if (/^0?9\s*[h:]\s*30/.test(v)) return "Culte de 09h30";
    // Valeur libre au format HH:MM (issue de <input type="time">) : « 11:30 » → « 11h30 »
    const libre = String(value).trim().match(/^(\d{1,2}):([0-5]\d)$/);
    if (libre) return `${libre[1].padStart(2, "0")}h${libre[2]}`;
    return String(value);
}

/** « Prénom Nom » d'un utilisateur sérialisé (null si absent). */
export function nomComplet(user) {
    if (!user) return null;
    const nom = `${user.prenom || ""} ${user.nom || ""}`.trim();
    return nom || null;
}

const ROLE_LABELS = {
    admin: "Administrateur",
    pasteur: "Pasteur",
    conducteur: "Conducteur",
    bureau_conducteur: "Bureau des conducteurs",
    president_conducteurs: "Bureau des conducteurs",
    responsable_famille: "Responsable de famille",
    membre_famille: "Membre de la famille",
    secretariat: "Secrétariat",
};

export function roleLabel(role) {
    return ROLE_LABELS[low(role)] || null;
}

const TYPE_LABELS = {
    bapteme: "Baptême",
    premiere_communion: "Première communion",
    bapteme_premiere_communion: "Baptême & Première communion",
    confirmation: "Confirmation",
    mariage: "Mariage",
    naissance: "Présentation d'enfant",
    deces: "Décès",
    priere: "Prière d'intercession",
    grace: "Action de grâce",
    generale: "Demande de prière générale",
    felicitations: "Félicitations",
};

export function typeLabel(type) {
    return TYPE_LABELS[low(type)] || (type ? String(type) : "Acte");
}

/** Famille fonctionnelle d'un acte : détermine les étapes de la stepline. */
export function familleActe(acte) {
    const type = low(acte?.type_acte);
    if (acte?.is_sacrement_dossier === true) return "sacrement";
    if (SACREMENT_TYPES_KEYS.includes(type) && acte?.campagne_id) return "sacrement";
    if (PRIERE_TYPES_KEYS.includes(type)) return "priere";
    return "acte";
}

/**
 * Ajoute le drapeau `can_choose_date` d'un mariage : le choix de la date de
 * cérémonie n'est ouvert qu'une fois la demande validée ou publiée, et tant
 * qu'aucune décision de cérémonie n'est en cours ou rendue.
 */
const CEREMONIE_BLOQUANTE = [
    "CEREMONIE_SOUMISE_AU_CONDUCTEUR",
    "CEREMONIE_TRANSMISE_AU_PASTEUR",
    "CEREMONIE_VALIDEE_PAR_PASTEUR",
    "CEREMONIE_VALIDE_PAR_PASTEUR",
];

export const normalizeActe = (acte) => {
    if (!acte) return acte;
    const statut = up(acte.statut);
    const ceremonie = up(acte.details?.ceremonie_statut);
    return {
        ...acte,
        can_choose_date:
            low(acte.type_acte) === "mariage" &&
            ["VALIDEE", "PUBLIEE"].includes(statut) &&
            !CEREMONIE_BLOQUANTE.includes(ceremonie),
    };
};

export const normalizeActes = (actes = []) =>
    Array.isArray(actes) ? actes.map(normalizeActe) : [];

/** Historiques triés du plus ancien au plus récent. */
export function historiquesTries(acte) {
    const hists = Array.isArray(acte?.historiques) ? [...acte.historiques] : [];
    return hists.sort((a, b) => {
        const diff = new Date(a.created_at) - new Date(b.created_at);
        return diff !== 0 ? diff : (a.id || 0) - (b.id || 0);
    });
}

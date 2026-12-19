/**
 * Moteur de la stepline unifiée (cartes + modale) du flux « Mes actes ».
 *
 * Une seule logique pour tous les types, avec des étapes propres à chaque famille :
 *  - acte liturgique  : Soumise → Conducteur → Bureau des conducteurs → Pasteur → étape finale
 *    (Célébration pour un mariage, Publication pour une prière, Célébrée / Finalisée ailleurs)
 *  - dossier sacrement : Soumis → Contrôle conducteur → Liste transmise → Bureau → Pasteur → Célébration
 *
 * Toute la chaîne d'acteurs est donc toujours représentée de bout en bout : chaque type
 * d'acte se termine par son étape finale, avec exécuteur + date quand elle est franchie
 * et libellé « En attente » explicite quand elle reste à venir.
 *
 * Chaque étape franchie affiche QUI l'a traitée et QUAND (dd/mm/yyyy HH:mm), à partir de
 * l'historique (statut_precedent → statut_nouveau). Une étape refusée affiche aussi le motif.
 */
import { getStatusLabel } from "../../../Liturgie/constants/workflowLabels";
import {
    familleActe,
    formatDateHeure,
    historiquesTries,
    low,
    nomComplet,
    roleLabel,
    up,
} from "./acteFormat";

/* ── Prédicats sur une ligne d'historique ── */
const est = (nouveaux) => (h) => nouveaux.includes(up(h.statut_nouveau));
// Transition depuis l'un des statuts « precedents » ; si l'historique ancien n'a pas
// de statut_precedent, on se contente du nouveau statut.
const transition = (precedents, nouveaux) => (h) =>
    nouveaux.includes(up(h.statut_nouveau)) &&
    (!h.statut_precedent || precedents.includes(up(h.statut_precedent)));

/** Dernière occurrence correspondant au premier prédicat qui trouve quelque chose. */
function dernierEvenement(hists, predicats = []) {
    for (const predicat of predicats) {
        for (let i = hists.length - 1; i >= 0; i -= 1) {
            if (predicat(hists[i])) return hists[i];
        }
    }
    return null;
}

const CHEZ_CONDUCTEUR = ["SOUMISE", "EN_ATTENTE_CONDUCTEUR"];
const REFUS = [
    "REFUSEE_PAR_CONDUCTEUR",
    "REFUSEE_PAR_BUREAU_CONDUCTEUR",
    "REFUSEE_PAR_PASTEUR",
    "REFUSEE_PAR_ADMIN",
    "ANNULEE",
];

/* ── Définition des étapes par famille ── */
function etapesActe(acte) {
    const etapes = [
        { key: "soumission", label: "Demande soumise" },
        {
            key: "conducteur",
            label: "Conducteur",
            evenements: [
                transition(CHEZ_CONDUCTEUR, ["TRANSMISE_AU_BUREAU_CONDUCTEUR"]),
                transition(CHEZ_CONDUCTEUR, ["TRANSMISE_AU_PASTEUR"]),
            ],
            repli: acte.conducteur,
        },
        {
            key: "bureau",
            label: "Bureau des conducteurs",
            // est(TBUREAU) d'abord : pour les données qui n'ont que l'arrivée au bureau
            // (pas encore de transmission au pasteur), l'étape affiche au moins le nom
            // de l'arrivée ; puis l'événement de transmission, si présent.
            evenements: [
                est(["TRANSMISE_AU_BUREAU_CONDUCTEUR"]),
                transition(["TRANSMISE_AU_BUREAU_CONDUCTEUR"], ["TRANSMISE_AU_PASTEUR"]),
            ],
            repli: acte.bureau_conducteur,
        },
        {
            key: "pasteur",
            label: "Pasteur",
            evenements: [
                transition(["TRANSMISE_AU_PASTEUR"], ["VALIDEE"]),
                transition(["TRANSMISE_AU_PASTEUR"], ["PUBLIEE"]),
            ],
            repli: acte.pasteur,
        },
    ];
    if (familleActe(acte) === "priere") {
        etapes.push({ key: "publication", label: "Publication", evenements: [est(["PUBLIEE"])] });
    } else if (low(acte.type_acte) === "mariage") {
        etapes.push({ key: "celebration", label: "Célébration" });
    } else {
        // Étape finale générique (naissance, décès, etc.) : sans elle la chaîne
        // s'arrêtait à « Pasteur » alors que CELEBRE / TERMINE existent dans le circuit.
        etapes.push({
            key: "finalisation",
            label: "Célébrée / Finalisée",
            evenements: [est(["CELEBRE"]), est(["TERMINE"]), est(["ARCHIVEE"])],
            repli: acte.pasteur,
        });
    }
    return etapes;
}

function etapesSacrement(acte) {
    return [
        { key: "soumission", label: "Dossier soumis" },
        {
            key: "controle",
            label: "Contrôle conducteur",
            evenements: [est(["EN_ATTENTE_CONDUCTEUR"])],
            repli: acte.conducteur,
        },
        {
            key: "transmis",
            label: "Liste transmise",
            evenements: [
                est(["TRANSMISE_AU_BUREAU_CONDUCTEUR"]),
                transition(CHEZ_CONDUCTEUR, ["TRANSMISE_AU_PASTEUR"]),
            ],
        },
        {
            key: "bureau",
            label: "Bureau des conducteurs",
            // Même double prédicat que pour un acte : arrivée au bureau d'abord,
            // puis transmission au pasteur si présente.
            evenements: [
                est(["TRANSMISE_AU_BUREAU_CONDUCTEUR"]),
                transition(["TRANSMISE_AU_BUREAU_CONDUCTEUR"], ["TRANSMISE_AU_PASTEUR"]),
            ],
            repli: acte.bureau_conducteur,
        },
        { key: "pasteur", label: "Pasteur", evenements: [est(["VALIDEE"])], repli: acte.pasteur },
        { key: "celebration", label: "Célébration", evenements: [est(["CELEBRE"])] },
    ];
}

/* ── Position dans le circuit ──
   Retourne { courante, blocage } : index de l'étape en cours (>= nombre d'étapes = tout est fait)
   et, si le dossier est arrêté, le type de blocage sur cette étape. */
const RANG_ACTE = {
    BROUILLON: 0,
    SOUMISE: 1,
    EN_ATTENTE_CONDUCTEUR: 1,
    TRANSMISE_AU_BUREAU_CONDUCTEUR: 2,
    TRANSMISE_AU_PASTEUR: 3,
    VALIDEE: 4,
    PUBLIEE: 4,
    CELEBRE: 99,
    TERMINE: 99,
    ARCHIVEE: 99,
};
const ETAPE_REFUS_ACTE = {
    REFUSEE_PAR_CONDUCTEUR: 1,
    REFUSEE_PAR_BUREAU_CONDUCTEUR: 2,
    REFUSEE_PAR_PASTEUR: 3,
};

function positionArret(statut, hists, rangs, repliParDefaut, nbEtapes) {
    // Étape à laquelle le dossier se trouvait au moment du refus / de l'annulation
    const evt = dernierEvenement(hists, [est([statut])]);
    const rangPrecedent = evt?.statut_precedent ? rangs[up(evt.statut_precedent)] : undefined;
    const index = rangPrecedent ?? repliParDefaut;
    return Math.max(1, Math.min(index, nbEtapes - 1));
}

function ceremonieMariage(acte) {
    const ceremonie = up(acte.details?.ceremonie_statut);
    if (ceremonie === "CEREMONIE_VALIDEE_PAR_PASTEUR" || ceremonie === "CEREMONIE_VALIDE_PAR_PASTEUR") {
        return { courante: 99 };
    }
    if (ceremonie.startsWith("CEREMONIE_REFUSEE")) {
        return { courante: 4, blocage: { etat: "refused", note: getStatusLabel(ceremonie) } };
    }
    if (ceremonie) return { courante: 4, note: getStatusLabel(ceremonie) };
    return { courante: 4, note: "Date de célébration à choisir" };
}

function positionActe(acte, hists, nbEtapes) {
    const statut = up(acte.statut);
    const priere = familleActe(acte) === "priere";

    if (statut === "ANNULEE" || statut === "REFUSEE_PAR_ADMIN") {
        return {
            courante: positionArret(statut, hists, RANG_ACTE, 1, nbEtapes),
            blocage: { etat: "refused", note: statut === "ANNULEE" ? "Annulée" : "Refusée par l'administration" },
        };
    }
    if (ETAPE_REFUS_ACTE[statut] !== undefined) {
        return { courante: ETAPE_REFUS_ACTE[statut], blocage: { etat: "refused", note: "Refusée" } };
    }

    const rang = RANG_ACTE[statut] ?? 1;
    if (rang === 4) {
        if (priere) return statut === "PUBLIEE" ? { courante: 99 } : { courante: 4, note: "Publication en cours" };
        if (low(acte.type_acte) === "mariage") return ceremonieMariage(acte);
        // Type générique (naissance, décès, etc.) : la décision pastorale est prise,
        // l'étape finale « Célébrée / Finalisée » reste à franchir. Les statuts terminaux
        // (CELEBRE / TERMINE / ARCHIVEE, rang 99) passent par le return ci-dessous et
        // donnent toutes les étapes « done », finale comprise.
        return { courante: 4, note: statut === "PUBLIEE" ? "Publication en cours" : "En attente de finalisation" };
    }
    return { courante: rang };
}

const RANG_SACREMENT = {
    SOUMISE: 1,
    EN_ATTENTE_CONDUCTEUR: 1,
    TRANSMISE_AU_BUREAU_CONDUCTEUR: 3,
    TRANSMISE_AU_PASTEUR: 4,
    VALIDEE: 5,
    CELEBRE: 99,
    TERMINE: 99,
};

function positionSacrement(acte, hists, nbEtapes) {
    const suivi = acte.suivi_sacrement || acte.details?.suivi_sacrement || {};
    const statut = up(acte.statut);
    let etape = low(suivi.etape) || "soumis";
    // Dossier archivé : on affiche son issue réelle
    if (etape === "archive") etape = low(suivi.issue) || "celebre";

    switch (etape) {
        case "brouillon":
            return { courante: 0, note: "Brouillon non soumis" };
        case "soumis":
            return { courante: 1 };
        case "a_corriger":
            return { courante: 1, blocage: { etat: "warning", note: "À corriger par la famille" } };
        case "controle":
            return { courante: 2, note: "Liste de classe à transmettre" };
        case "transmis":
            return { courante: statut === "TRANSMISE_AU_PASTEUR" ? 4 : 3 };
        case "bureau":
        case "pasteur":
            return { courante: 4 };
        case "admis":
            return { courante: 5, note: "Admis — en attente de célébration" };
        case "partiel":
            return { courante: 5, note: "Célébration partielle enregistrée" };
        case "celebre":
            return { courante: 99 };
        case "reporte":
            return { courante: 5, blocage: { etat: "refused", note: "Célébration reportée" } };
        case "refuse": {
            const parStatut = {
                REFUSEE_PAR_CONDUCTEUR: 1,
                REFUSEE_PAR_BUREAU_CONDUCTEUR: 3,
                REFUSEE_PAR_PASTEUR: 4,
            };
            return { courante: parStatut[statut] ?? 3, blocage: { etat: "refused", note: "Refusé" } };
        }
        case "annule":
            return {
                courante: positionArret("ANNULEE", hists, RANG_SACREMENT, 1, nbEtapes),
                blocage: { etat: "refused", note: "Annulé" },
            };
        default:
            return { courante: RANG_SACREMENT[statut] ?? 1 };
    }
}

/* ── Méta (qui / quand / commentaire) ── */
function metaEvenement(evt, repli = null) {
    if (evt) {
        return {
            qui: nomComplet(evt.acteur) || nomComplet(repli),
            role: roleLabel(evt.acteur?.role),
            date: formatDateHeure(evt.created_at),
            commentaire: evt.commentaire ? String(evt.commentaire).trim() : null,
        };
    }
    return { qui: nomComplet(repli), role: null, date: null, commentaire: null };
}

function metaCelebrationMariage(acte, etat) {
    const d = acte.details || {};
    const ceremonie = up(d.ceremonie_statut);
    if (etat === "done") {
        return {
            qui: nomComplet(acte.pasteur),
            role: "Pasteur",
            date: formatDateHeure(d.ceremonie_validee_pasteur_at || d.ceremonie_decision_pasteur_at),
            commentaire: d.ceremonie_commentaire_pasteur || null,
        };
    }
    if (ceremonie === "CEREMONIE_REFUSEE_PAR_PASTEUR") {
        return {
            qui: nomComplet(acte.pasteur),
            role: "Pasteur",
            date: formatDateHeure(d.ceremonie_decision_pasteur_at),
            commentaire: d.ceremonie_commentaire_pasteur || null,
        };
    }
    if (ceremonie === "CEREMONIE_REFUSEE_PAR_CONDUCTEUR") {
        return {
            qui: nomComplet(acte.conducteur),
            role: "Conducteur",
            date: formatDateHeure(d.ceremonie_decision_conducteur_at),
            commentaire: d.ceremonie_commentaire_conducteur || null,
        };
    }
    return { qui: null, role: null, date: formatDateHeure(d.ceremonie_soumise_at), commentaire: null };
}

/**
 * Construit la stepline d'un acte.
 * @returns {Array<{key, label, etat: 'done'|'active'|'refused'|'warning'|'wait', qui, role, date, commentaire, note}>}
 */
export function buildStepline(acte) {
    if (!acte) return [];
    const hists = historiquesTries(acte);
    const sacrement = familleActe(acte) === "sacrement";
    const etapes = sacrement ? etapesSacrement(acte) : etapesActe(acte);
    const { courante, blocage, note } = sacrement
        ? positionSacrement(acte, hists, etapes.length)
        : positionActe(acte, hists, etapes.length);
    const statut = up(acte.statut);
    const evtArret = REFUS.includes(statut) ? dernierEvenement(hists, [est([statut])]) : null;

    return etapes.map((etape, i) => {
        let etat = "wait";
        if (i < courante) etat = "done";
        else if (i === courante) etat = blocage ? blocage.etat : "active";

        let meta = { qui: null, role: null, date: null, commentaire: null };
        if (etape.key === "soumission" && etat === "done") {
            meta = {
                qui: nomComplet(acte.createur),
                role: roleLabel(acte.createur?.role),
                date: formatDateHeure(acte.created_at),
                commentaire: null,
            };
        } else if (etape.key === "celebration" && !sacrement) {
            if (etat !== "wait") meta = metaCelebrationMariage(acte, etat);
        } else if (etat === "done") {
            meta = metaEvenement(dernierEvenement(hists, etape.evenements), etape.repli);
        } else if (etat === "refused" || etat === "warning") {
            const evt = evtArret || (etat === "warning" ? dernierEvenement(hists, etape.evenements) : null);
            meta = metaEvenement(evt, etape.repli);
            if (!meta.qui && acte.refuse_par) meta.qui = acte.refuse_par;
            if (!meta.commentaire) {
                meta.commentaire = acte.motif_refus || acte.note_conducteur || acte.suivi_sacrement?.observation || null;
            }
        }

        return {
            key: etape.key,
            label: etape.label,
            etat,
            ...meta,
            note: i === courante ? (blocage?.note || note || null) : null,
        };
    });
}

/* ── Historique complet (modale) ── */
function libelleTransition(h) {
    const nouveau = up(h.statut_nouveau);
    const precedent = up(h.statut_precedent);
    // Lignes d'audit documentaire (DocumentAuditService) : pas de transition,
    // le libellé est porté par le commentaire (« Aperçu du document : … »,
    // « Export de document : … », sinon téléchargement).
    if (nouveau === "DOCUMENT_TELECHARGE") {
        const c = String(h.commentaire || "").trim().toLowerCase();
        if (c.startsWith("aperçu du document")) return "Aperçu du document";
        if (c.startsWith("export de document")) return "Export de document";
        return getStatusLabel("DOCUMENT_TELECHARGE");
    }
    // Ajout de pièces jointes d'archivage (Secrétariat) : statut synthétique,
    // sans transition d'état.
    if (nouveau === "DOCUMENT_AJOUTE") return "Ajout de pièces jointes";
    if (!precedent) return `Création — ${getStatusLabel(nouveau)}`;
    if (precedent === nouveau) return `Mise à jour — ${getStatusLabel(nouveau)}`;
    return getStatusLabel(nouveau);
}

/**
 * Journal chronologique complet : historiques du circuit + décisions de cérémonie
 * (mariage) et programme d'obsèques (décès), stockées dans `details`.
 * @returns {Array<{key, label, qui, role, date, commentaire, refus: boolean, ts: number}>}
 */
export function buildHistorique(acte) {
    if (!acte) return [];
    const d = acte.details || {};
    const evenements = historiquesTries(acte).map((h) => ({
        key: `h-${h.id}`,
        label: libelleTransition(h),
        qui: nomComplet(h.acteur),
        role: roleLabel(h.acteur?.role),
        date: formatDateHeure(h.created_at),
        commentaire: h.commentaire ? String(h.commentaire).trim() : null,
        refus: REFUS.includes(up(h.statut_nouveau)),
        ts: new Date(h.created_at).getTime() || 0,
    }));

    if (evenements.length === 0 && acte.created_at) {
        evenements.push({
            key: "creation",
            label: "Demande soumise",
            qui: nomComplet(acte.createur),
            role: roleLabel(acte.createur?.role),
            date: formatDateHeure(acte.created_at),
            commentaire: null,
            refus: false,
            ts: new Date(acte.created_at).getTime() || 0,
        });
    }

    const ajouter = (key, label, date, qui, role, commentaire = null, refus = false) => {
        if (!date) return;
        evenements.push({
            key,
            label,
            qui,
            role,
            date: formatDateHeure(date),
            commentaire: commentaire ? String(commentaire).trim() : null,
            refus,
            ts: new Date(date).getTime() || 0,
        });
    };

    if (low(acte.type_acte) === "mariage") {
        ajouter("c-soumise", "Date de cérémonie proposée", d.ceremonie_soumise_at, nomComplet(acte.createur), roleLabel(acte.createur?.role));
        const refusConducteur = up(d.ceremonie_statut) === "CEREMONIE_REFUSEE_PAR_CONDUCTEUR";
        ajouter(
            "c-conducteur",
            refusConducteur ? "Date refusée par le conducteur" : "Date transmise au pasteur",
            d.ceremonie_decision_conducteur_at || d.ceremonie_transmise_pasteur_at,
            nomComplet(acte.conducteur),
            "Conducteur",
            d.ceremonie_commentaire_conducteur,
            refusConducteur,
        );
        if (d.ceremonie_decision_pasteur_at) {
            const refusPasteur = up(d.ceremonie_statut) === "CEREMONIE_REFUSEE_PAR_PASTEUR";
            ajouter(
                "c-pasteur",
                refusPasteur ? "Date refusée par le pasteur" : "Date de célébration validée par le pasteur",
                d.ceremonie_decision_pasteur_at,
                nomComplet(acte.pasteur),
                "Pasteur",
                d.ceremonie_commentaire_pasteur,
                refusPasteur,
            );
        }
    }

    if (low(acte.type_acte) === "deces") {
        ajouter("p-maj", "Programme d'obsèques mis à jour", d.programme_maj_at, null, null);
        ajouter("p-clos", "Programme d'obsèques clôturé", d.programme_clos_at, d.programme_clos_par_nom || null, "Conducteur", d.programme_commentaire_conducteur);
        ajouter("p-reouvert", "Programme d'obsèques ré-ouvert", d.programme_reouvert_at, null, null);
    }

    return evenements.sort((a, b) => a.ts - b.ts);
}

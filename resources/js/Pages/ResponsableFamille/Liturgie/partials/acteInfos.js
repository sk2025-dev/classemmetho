/**
 * Mise en forme des informations d'un acte pour le flux unifié :
 *  - infosCles()      : 2 à 4 informations essentielles affichées sur la carte, selon le type ;
 *  - sectionsDetails(): sections de la modale « Voir le détail » (Général, Personnes, Spécifique, Autres).
 * Chaque champ de `details` n'est affiché qu'une seule fois, dans la section la plus pertinente.
 */
import { getDossierStageLabel, getStatusLabel } from "../../../Liturgie/constants/workflowLabels";
import { formatProgrammeRow, programmeStatutLabel } from "../../../Liturgie/forms/programmeObseques";
import {
    familleActe,
    formatDateHeure,
    formatJour,
    heureCulteLabel,
    low,
    nomComplet,
    typeLabel,
    up,
} from "./acteFormat";

export const DETAIL_LABELS = {
    titre: "Titre",
    contenu: "Message",
    motif: "Motif",
    motif_autre: "Précision du motif",
    temoignage_public: "Témoignage public",
    heure_culte: "Culte",
    heure: "Heure",
    declarant_nom: "Nom du déclarant",
    declarant_prenom: "Prénom du déclarant",
    declarant_tel: "Téléphone du déclarant",
    declarant_lien: "Lien du déclarant",
    demandeur_nom: "Nom du demandeur",
    demandeur_prenom: "Prénom du demandeur",
    demandeur_tel: "Téléphone du demandeur",
    demandeur_lien: "Lien du demandeur",
    telephone: "Téléphone",
    telephone2: "Téléphone secondaire",
    email: "Email",
    parents: "Parents",
    pere: "Père",
    mere: "Mère",
    parrain: "Parrain",
    marraine: "Marraine",
    bapteme_date: "Date de baptême",
    bapteme_lieu: "Lieu de baptême",
    personne: "Personne concernée",
    date: "Date de l'acte",
    lieu: "Lieu",
    lieu_ceremonie: "Lieu de la cérémonie",
    temoin_homme: "Témoin homme",
    temoin_femme: "Témoin femme",
    temoins: "Témoins",
    ceremonie_creneau: "Créneau de la cérémonie",
    ceremonie_statut: "Validation de la cérémonie",
    ceremonie_soumise_at: "Date de cérémonie proposée le",
    ceremonie_decision_conducteur_at: "Décision du conducteur (cérémonie) le",
    ceremonie_transmise_pasteur_at: "Transmission au pasteur (cérémonie) le",
    ceremonie_decision_pasteur_at: "Décision du pasteur (cérémonie) le",
    ceremonie_validee_pasteur_at: "Validation du pasteur (cérémonie) le",
    ceremonie_commentaire_conducteur: "Commentaire du conducteur (cérémonie)",
    ceremonie_commentaire_pasteur: "Commentaire du pasteur (cérémonie)",
    celebrant: "Célébrant",
    conjoint_1: "Conjoint 1",
    conjoint_2: "Conjoint 2",
    type_mariage: "Type de mariage",
    nom_defunt: "Nom du défunt",
    date_deces: "Date du décès",
    lien_familial: "Lien familial",
    programme_obseques: "Programme d'obsèques fourni",
    programme_statut: "Statut du programme d'obsèques",
    programme_maj_at: "Programme mis à jour le",
    programme_clos_at: "Programme clôturé le",
    programme_clos_par_nom: "Programme clôturé par",
    programme_reouvert_at: "Programme ré-ouvert le",
    programme_commentaire_conducteur: "Commentaire du conducteur (programme)",
    nom_enfant: "Nom de l'enfant",
    date_naissance: "Date de naissance",
    lieu_naissance: "Lieu de naissance",
    confirmand: "Confirmand",
    niveau_catechese: "Niveau de catéchèse",
    observations: "Observations",
};

const MOTIF_LABELS = {
    guerison: "Guérison",
    deuil: "Deuil",
    mariage: "Bénédiction de mariage",
    autres_bienfaits: "Autre(s) bienfait(s)",
    soutien_assistance: "Soutien et assistance",
    maladie: "Maladie",
    autre_probleme: "Autre(s) problème(s)",
};

// Clés techniques jamais affichées telles quelles
const CLES_TECHNIQUES = new Set([
    "programme_evenements",
    "programme_clos_par_id",
    "suivi_sacrement",
    "is_sacrement_dossier",
    "correction_url",
    "can_download_certificate",
    "can_download_fiche",
    "historiques",
    "details",
    "membre",
    "classe",
    "createur",
    "note_conducteur",
    "fiche_pasteur_envoyee",
]);

function prettifyKey(k) {
    return String(k).replace(/_/g, " ").replace(/\b\w/g, (c) => c.toUpperCase());
}

/** Valeur lisible d'un champ de details (null si rien à afficher). */
export function valeurLisible(key, v) {
    if (v === null || v === undefined || v === "" || v === false) return null;
    if (Array.isArray(v)) {
        if (!v.length) return null;
        return typeof v[0] === "object" ? v.map(formatProgrammeRow).join(" · ") : v.join(", ");
    }
    if (typeof v === "object") return null;
    if (v === true || v === "1") return "Oui";
    if (v === "0") return "Non";
    const s = String(v).trim();
    if (!s) return null;
    if (key === "motif") return MOTIF_LABELS[low(s)] || s;
    if (key === "heure_culte") return heureCulteLabel(s);
    if (key === "programme_statut") return programmeStatutLabel(s);
    if (s.startsWith("CEREMONIE_")) return getStatusLabel(s);
    if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(s)) return formatDateHeure(s);
    if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return formatJour(s);
    return s;
}

/** Lecteur de champs : chaque clé consommée n'est plus proposée dans « Autres informations ». */
function lecteur(details) {
    const consommees = new Set();
    const champ = (key, label = DETAIL_LABELS[key] || prettifyKey(key)) => {
        consommees.add(key);
        const value = valeurLisible(key, details[key]);
        return value ? { key, label, value } : null;
    };
    const restants = () =>
        Object.keys(details)
            .filter((k) => !consommees.has(k) && !CLES_TECHNIQUES.has(k))
            .map((k) => champ(k))
            .filter(Boolean);
    return { champ, consommer: (...keys) => keys.forEach((k) => consommees.add(k)), restants };
}

const ligne = (key, label, value) => (value ? { key, label, value } : null);
const compacter = (lignes) => lignes.filter(Boolean);

/**
 * Heure du culte finale : l'heure libre saisie quand le créneau « Autre » est
 * choisi, sinon le libellé lisible du créneau (07h30 / 09h30 / valeur legacy).
 */
function heureCulteFinale(d) {
    const brute = String(d?.heure_culte ?? "").trim();
    if (!brute) return null;
    if (brute.toLowerCase() === "autre") {
        // L'heure libre est stockée au format HH:MM (input type="time") :
        // heureCulteLabel la reformate au style local « 11h30 ».
        return heureCulteLabel(String(d.heure_culte_libre ?? "").trim()) || "Autre";
    }
    return heureCulteLabel(brute);
}

/** Heure associée à la date souhaitée (créneau de cérémonie, heure libre ou culte). */
export function heureSouhaitee(acte) {
    const d = acte?.details || {};
    return d.ceremonie_creneau || d.heure || heureCulteFinale(d) || null;
}

export function dateSouhaiteeComplete(acte) {
    const jour = formatJour(acte?.date_souhaitee);
    if (!jour) return null;
    const heure = heureSouhaitee(acte);
    return heure ? `${jour} · ${heure}` : jour;
}

function parentsDe(acte) {
    const d = acte?.details || {};
    if (d.parents) return String(d.parents);
    const m = acte?.membre || {};
    const p = [m.pere && `Père : ${m.pere}`, m.mere && `Mère : ${m.mere}`].filter(Boolean);
    return p.length ? p.join(" · ") : null;
}

function temoinsDe(d) {
    if (d.temoin_homme || d.temoin_femme) {
        return [d.temoin_homme && `${d.temoin_homme} (H)`, d.temoin_femme && `${d.temoin_femme} (F)`]
            .filter(Boolean)
            .join(" · ");
    }
    return d.temoins || null;
}

/** Titre principal de la carte : membre concerné, ou titre pour une prière sans membre. */
export function sujetActe(acte) {
    return nomComplet(acte?.membre) || acte?.details?.titre || acte?.details?.nom_defunt || null;
}

/** Badge de statut lisible (et classe CSS) — l'étape du circuit prime pour les sacrements. */
export function badgeActe(acte) {
    const categorie = acte?.categorie_kpi;
    const cls = categorie === "echec" ? "b-refuse" : categorie === "succes" ? "b-valid" : "b-cond";
    if (familleActe(acte) === "sacrement") {
        const suivi = acte.suivi_sacrement || {};
        const etape = low(suivi.etape === "archive" ? suivi.issue || "archive" : suivi.etape);
        const libelles = {
            brouillon: "Brouillon",
            soumis: "Soumis au conducteur",
            a_corriger: "À corriger",
            controle: "Validé par le conducteur",
            transmis: up(acte.statut) === "TRANSMISE_AU_PASTEUR" ? "Chez le pasteur" : "Chez le Bureau des conducteurs",
            admis: "Admis",
            partiel: "Célébration partielle",
            celebre: "Célébré",
            reporte: "Reporté",
            refuse: "Refusé",
            annule: "Annulé",
            archive: "Archivé",
        };
        return { label: libelles[etape] || getStatusLabel(acte.statut), cls: etape === "a_corriger" ? "b-warn" : cls };
    }
    return { label: getStatusLabel(acte?.statut) || "—", cls };
}

/** 2 à 4 informations clés affichées sur la carte, selon le type d'acte. */
export function infosCles(acte) {
    const d = acte?.details || {};
    const type = low(acte?.type_acte);
    const date = ligne("date", "Date souhaitée", dateSouhaiteeComplete(acte));

    if (familleActe(acte) === "priere") {
        const intention = String(d.titre ?? "").trim();
        const contenu = String(d.contenu ?? "").trim();
        // Dédoublonnage : quand l'intention et le message ont la même valeur
        // (après trim et normalisation), le bloc n'est affiché qu'une seule fois.
        const messageDoublon = intention !== "" && low(intention) === low(contenu);
        const message = contenu || intention;
        return compacter([
            ligne("titre", "Intention", intention && contenu && !messageDoublon ? intention : null),
            ligne("motif", "Motif", valeurLisible("motif", d.motif)),
            // Précision saisie quand le motif est « Autre(s) bienfait(s) » / « Autre(s) problème(s) »
            ligne("motif_autre", "Précision", valeurLisible("motif_autre", d.motif_autre)),
            ligne("culte", "Culte", heureCulteFinale(d)),
            ligne(
                "message",
                "Message",
                message && !messageDoublon ? (String(message).length > 140 ? `${String(message).slice(0, 140)}…` : String(message)) : null,
            ),
        ]);
    }
    if (["bapteme", "premiere_communion", "bapteme_premiere_communion", "confirmation"].includes(type)) {
        return compacter([
            ligne("parrain", "Parrain", d.parrain),
            ligne("marraine", "Marraine", d.marraine),
            ligne("parents", "Parents", parentsDe(acte)),
            ligne("niveau", "Niveau de catéchèse", d.niveau_catechese),
            date,
        ]).slice(0, 4);
    }
    if (type === "mariage") {
        const conjoints = [d.conjoint_1, d.conjoint_2].filter(Boolean).join(" & ");
        return compacter([
            ligne("conjoints", "Conjoints", conjoints),
            ligne("temoins", "Témoins", temoinsDe(d)),
            date,
            ligne("lieu", "Lieu", d.lieu_ceremonie || d.lieu),
        ]);
    }
    if (type === "naissance") {
        return compacter([
            ligne("enfant", "Enfant", d.nom_enfant || nomComplet(acte.membre)),
            ligne("naissance", "Né(e) le", valeurLisible("date_naissance", d.date_naissance)),
            ligne("parents", "Parents", parentsDe(acte)),
            date,
        ]);
    }
    if (type === "deces") {
        return compacter([
            ligne("defunt", "Défunt", d.nom_defunt || nomComplet(acte.membre)),
            ligne("date_deces", "Décès le", valeurLisible("date_deces", d.date_deces)),
            ligne("lien", "Lien familial", d.lien_familial),
            ligne("programme", "Programme", valeurLisible("programme_statut", d.programme_statut)),
        ]);
    }
    return compacter([date, ligne("lieu", "Lieu", d.lieu), ligne("observations", "Observations", d.observations)]);
}

/** Sections complètes de la modale de détails. */
export function sectionsDetails(acte) {
    const d = acte?.details || {};
    const { champ, consommer, restants } = lecteur(d);
    const sacrement = familleActe(acte) === "sacrement";
    const membre = acte?.membre || {};

    const general = compacter([
        ligne("reference", "Référence", acte.reference || `ACTE-${acte.id}`),
        ligne("type", "Type", typeLabel(acte.type_acte)),
        ligne("statut", "Statut", badgeActe(acte).label),
        sacrement ? ligne("etape", "Étape du circuit", getDossierStageLabel(acte)) : null,
        ligne("creee", "Créée le", formatDateHeure(acte.created_at)),
        ligne("maj", "Dernière mise à jour", formatDateHeure(acte.updated_at)),
        ligne("date_souhaitee", "Date souhaitée", dateSouhaiteeComplete(acte)),
        champ("lieu"),
        champ("lieu_ceremonie"),
        ligne("heure_culte", DETAIL_LABELS.heure_culte, heureCulteFinale(d)),
        acte.date_publication ? ligne("publication", "Publiée le", formatDateHeure(acte.date_publication)) : null,
    ]);
    consommer("heure", "ceremonie_creneau", "heure_culte_libre");

    const conjoints = [d.conjoint_1, d.conjoint_2].filter(Boolean).join(" & ");
    consommer("conjoint_1", "conjoint_2", "parents");
    const declarant = [d.declarant_prenom, d.declarant_nom].filter(Boolean).join(" ");
    const demandeur = [d.demandeur_prenom, d.demandeur_nom].filter(Boolean).join(" ");
    consommer("declarant_prenom", "declarant_nom", "demandeur_prenom", "demandeur_nom");

    const avecTel = (nom, tel) => (nom ? (tel ? `${nom} · ${tel}` : nom) : null);
    const personnes = compacter([
        ligne("membre", "Membre concerné", nomComplet(membre)),
        ligne("naissance_membre", "Né(e) le", formatJour(membre.date_naissance)),
        ligne("famille", "Famille", membre.family?.nom ? `Famille ${membre.family.nom}` : null),
        ligne("classe", "Classe", acte.classe?.nom || membre.classe?.nom),
        ligne("createur", "Demandé par", avecTel(nomComplet(acte.createur), acte.createur?.telephone)),
        ligne("parents", "Parents", parentsDe(acte)),
        champ("parrain"),
        champ("marraine"),
        ligne("conjoints", "Conjoints", conjoints),
        champ("temoin_homme"),
        champ("temoin_femme"),
        champ("temoins"),
        champ("celebrant"),
        champ("nom_enfant"),
        champ("confirmand"),
        champ("nom_defunt"),
        champ("lien_familial"),
        ligne("declarant", "Déclarant", avecTel(declarant, d.declarant_tel)),
        champ("declarant_lien"),
        ligne("demandeur", "Demandeur", avecTel(demandeur, d.demandeur_tel)),
        champ("demandeur_lien"),
        champ("telephone"),
        champ("telephone2"),
        champ("email"),
        ligne("conducteur", "Conducteur", avecTel(nomComplet(acte.conducteur), acte.conducteur?.telephone)),
        ligne("bureau", "Bureau des conducteurs", nomComplet(acte.bureau_conducteur)),
        ligne("pasteur", "Pasteur", nomComplet(acte.pasteur)),
    ]);
    consommer("declarant_tel", "demandeur_tel");

    // Dédoublonnage : message masqué quand il répète exactement l'intention/titre.
    const intentionBrute = String(d.titre ?? "").trim();
    const contenuBrut = String(d.contenu ?? "").trim();
    const contenuDoublon =
        intentionBrute !== "" && low(intentionBrute) === low(contenuBrut);

    const specifique = compacter([
        champ("titre", familleActe(acte) === "priere" ? "Intention" : "Titre"),
        contenuDoublon ? null : champ("contenu"),
        champ("motif"),
        champ("motif_autre"),
        champ("temoignage_public"),
        champ("type_mariage"),
        champ("date_naissance"),
        champ("lieu_naissance"),
        champ("date_deces"),
        champ("bapteme_date"),
        champ("bapteme_lieu"),
        champ("niveau_catechese"),
        champ("ceremonie_creneau"),
        champ("ceremonie_statut"),
        champ("ceremonie_commentaire_conducteur"),
        champ("ceremonie_commentaire_pasteur"),
        champ("programme_statut"),
        champ("programme_clos_par_nom"),
        champ("programme_commentaire_conducteur"),
        champ("observations"),
        acte.note_conducteur ? ligne("note_conducteur", "Note du conducteur", acte.note_conducteur) : null,
        acte.note_pastorale ? ligne("note_pastorale", "Note du pasteur", acte.note_pastorale) : null,
    ]);
    // Les horodatages de cérémonie / programme figurent déjà dans l'historique complet
    consommer(
        "ceremonie_soumise_at",
        "ceremonie_decision_conducteur_at",
        "ceremonie_transmise_pasteur_at",
        "ceremonie_decision_pasteur_at",
        "ceremonie_validee_pasteur_at",
        "programme_maj_at",
        "programme_clos_at",
        "programme_reouvert_at",
    );

    const programme = Array.isArray(d.programme_evenements)
        ? d.programme_evenements.map((ev, i) => ({ key: `prog-${i}`, label: `Étape ${i + 1}`, value: formatProgrammeRow(ev) }))
        : [];

    return { general, personnes, specifique, programme, autres: restants() };
}

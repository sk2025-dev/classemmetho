/**
 * Document téléchargeable d'un acte (fiche ou certificat) et sa disponibilité.
 */
import { withBasePath } from "../../../../Utils/urlHelper";
import { familleActe, low, up } from "./acteFormat";

// Une demande de prière dispose de sa fiche dès la validation du conducteur
const FICHE_PRIERE_DISPONIBLE = [
    "TRANSMISE_AU_BUREAU_CONDUCTEUR",
    "TRANSMISE_AU_PASTEUR",
    "VALIDEE",
    "PUBLIEE",
    "ARCHIVEE",
    "CELEBRE",
    "TERMINE",
];

export function urlFichePriere(acte) {
    return withBasePath("", `/responsable-famille/annonces/${acte.id}/fiche`);
}

export function documentActe(acte) {
    const famille = familleActe(acte);
    const statut = up(acte.statut);
    if (famille === "priere") {
        const ok = FICHE_PRIERE_DISPONIBLE.includes(statut);
        return { label: "Voir la fiche", disponible: ok, raison: ok ? null : "La fiche sera disponible après validation du conducteur.", priere: true };
    }
    const fiche = ["naissance", "deces"].includes(low(acte.type_acte));
    const ok = fiche ? acte.can_download_fiche === true : acte.can_download_certificate === true;
    return {
        label: fiche ? "Voir la fiche" : "Voir le certificat",
        disponible: ok,
        raison: ok
            ? null
            : acte.download_blocked_reason ||
              (fiche
                  ? "La fiche sera disponible après validation finale du pasteur."
                  : "Le certificat sera disponible après validation de la célébration."),
        priere: false,
    };
}

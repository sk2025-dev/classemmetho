import { useMemo } from "react";
import { AlertTriangle, Calendar, Download, Eye, Pencil } from "lucide-react";
import ActeStepline from "./ActeStepline";
import { buildStepline } from "./acteTimeline";
import { badgeActe, infosCles, sujetActe } from "./acteInfos";
import { familleActe, formatDateHeure, low, typeLabel, up } from "./acteFormat";
import { typeIcon, typeTone } from "./typeVisuals";
import { resolveMemberPhotoUrl } from "../../../../Helpers/PhotoHelper";
import { documentActe, urlFichePriere } from "./acteDocument";

const STATUTS_TERMINES = ["CELEBRE", "TERMINE"];

/**
 * Carte unique du flux « Mes actes », identique pour tous les types :
 * en-tête (type, membre, statut, date de création), stepline détaillée,
 * informations clés propres au type, puis actions.
 *
 * Les actions « Choisir une date » (mariage) et « Programme d'obsèques » ne
 * sont proposées que si le parent fournit les callbacks correspondants : une
 * page en lecture seule (ex. Membre Famille) peut les omettre.
 *
 * `renderActionsSupplementaires` (optionnel) permet à un appelant (ex. espace
 * Conducteur) d'ajouter ses propres boutons (Valider, Refuser, Gérer dans
 * Sacrements…) dans la zone d'actions, sans dupliquer cette carte.
 */
export default function UnifiedActeCard({ acte, onDetails, onPreview, onCeremony, onProgramme, renderActionsSupplementaires, ficheBase = "/responsable-famille" }) {
    const steps = useMemo(() => buildStepline(acte), [acte]);
    const infos = useMemo(() => infosCles(acte), [acte]);
    const badge = badgeActe(acte);
    const type = low(acte.type_acte);
    const statut = up(acte.statut);
    const sujet = sujetActe(acte);
    const doc = documentActe(acte);
    const termine = STATUTS_TERMINES.includes(statut);
    const aCorriger = familleActe(acte) === "sacrement" && low(acte.suivi_sacrement?.etape) === "a_corriger";
    const photo = resolveMemberPhotoUrl(acte.membre);
    const programmeClos = acte.programme_est_clos === true;
    const ceremonie = up(acte.details?.ceremonie_statut);

    const ouvrirDocument = () => {
        if (!doc.disponible) return;
        if (doc.priere) window.open(urlFichePriere(acte, ficheBase), "_blank", "noopener");
        else onPreview(acte);
    };

    return (
        <article className={`demande uf-card ${aCorriger ? "is-warning" : ""} ${badge.cls === "b-refuse" ? "is-refused" : ""}`}>
            <div className="d-top">
                <div className={`d-icon ${typeTone(type)}`}>
                    {photo ? <img src={photo} alt={sujet || ""} className="uf-photo" /> : typeIcon(type)}
                </div>
                <div className="d-content">
                    <div className="d-name">
                        {typeLabel(type)}
                        {sujet ? ` — ${sujet}` : ""}
                    </div>
                    <div className="d-meta">
                        <span className="uf-meta-item">
                            <Calendar size={12} /> Créée le {formatDateHeure(acte.created_at) || "—"}
                        </span>
                        <span>Réf. {acte.reference || `ACTE-${acte.id}`}</span>
                    </div>
                </div>
                <span className={`badge ${badge.cls}`}>
                    <span className="bdot" />
                    {badge.label}
                </span>
            </div>

            <ActeStepline steps={steps} />

            {infos.length > 0 && (
                <dl className="uf-keyinfo">
                    {infos.map((info) => (
                        <div key={info.key} className="uf-keyinfo-item">
                            <dt>{info.label}</dt>
                            <dd>{info.value}</dd>
                        </div>
                    ))}
                </dl>
            )}

            {aCorriger && (
                <div className="uf-alert uf-alert-warn">
                    <AlertTriangle size={14} />
                    <span>Dossier renvoyé pour correction : consultez le motif du conducteur ci-dessus.</span>
                    {acte.correction_url && (
                        <a href={acte.correction_url} className="uf-alert-cta">
                            <Pencil size={13} /> Corriger mon dossier
                        </a>
                    )}
                </div>
            )}

            <div className="d-actions">
                <button type="button" className="btn-see" onClick={() => onDetails(acte)}>
                    <Eye size={13} /> Voir le détail
                </button>
                {typeof renderActionsSupplementaires === "function" && renderActionsSupplementaires(acte)}
                {type === "deces" && !termine && typeof onProgramme === "function" && (
                    <button
                        type="button"
                        className={`btn-pdf ${acte.can_edit_programme ? "" : "btn-disabled"}`}
                        disabled={!acte.can_edit_programme}
                        title={
                            programmeClos
                                ? `Programme clôturé par ${acte.details?.programme_clos_par_nom || "le conducteur"}`
                                : "Renseigner / modifier le programme d'obsèques"
                        }
                        onClick={() => acte.can_edit_programme && onProgramme(acte)}
                    >
                        {programmeClos ? "Programme clôturé" : "Programme d'obsèques"}
                    </button>
                )}
                {type === "mariage" && !termine && typeof onCeremony === "function" && (
                    <button
                        type="button"
                        className={`btn-pdf ${acte.can_choose_date ? "" : "btn-disabled"}`}
                        disabled={!acte.can_choose_date}
                        title={
                            acte.can_choose_date
                                ? "Choisir une date"
                                : ceremonie
                                  ? "Une date est déjà en cours de validation ou validée"
                                  : "Disponible après validation pastorale"
                        }
                        onClick={() => acte.can_choose_date && onCeremony(acte)}
                    >
                        Choisir une date
                    </button>
                )}
                <button
                    type="button"
                    className={`btn-pdf ${doc.disponible ? "" : "btn-disabled"}`}
                    disabled={!doc.disponible}
                    title={doc.raison || doc.label}
                    onClick={ouvrirDocument}
                >
                    <Download size={13} /> {doc.label}
                </button>
            </div>
        </article>
    );
}

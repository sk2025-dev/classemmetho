import { useEffect, useMemo } from "react";
import { Download, FileText, History, Info, Paperclip, Users, XCircle } from "lucide-react";
import ActeStepline from "./ActeStepline";
import { buildHistorique, buildStepline } from "./acteTimeline";
import { badgeActe, sectionsDetails } from "./acteInfos";
import { formatDateHeure, typeLabel } from "./acteFormat";
import { documentActe, urlFichePriere } from "./acteDocument";
import { getRefusalInfo } from "../../../Liturgie/helpers/acteTypes";

function Section({ icon, titre, lignes }) {
    if (!lignes || lignes.length === 0) return null;
    return (
        <section className="uf-section">
            <h3 className="uf-section-title">
                {icon}
                {titre}
            </h3>
            <dl className="uf-grid">
                {lignes.map((l) => (
                    <div key={l.key} className="uf-row">
                        <dt>{l.label}</dt>
                        <dd>{l.value}</dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

function taille(octets) {
    const n = Number(octets);
    if (!n) return null;
    return n >= 1048576 ? `${(n / 1048576).toFixed(1)} Mo` : `${Math.max(1, Math.round(n / 1024))} Ko`;
}

/**
 * Modale « Voir le détail » : toutes les informations disponibles de l'acte
 * (général, personnes, spécifique au type, pièces jointes) et son historique complet
 * (exécutant + date/heure + motif pour chaque étape).
 *
 * `sectionExtra` (optionnel) permet à un appelant (ex. espace Conducteur) d'ajouter
 * un bloc spécifique sous les sections d'informations, sans dupliquer cette modale.
 *
 * `fichePriereUrl` (optionnel) remplace l'URL construite depuis `ficheBase` pour
 * les fiches de prière : utile aux espaces dont le routage diffère (ex. bureau
 * des conducteurs : /president-conducteurs/liturgie/{id}/fiche-priere).
 */
export default function ActeDetailsModal({ acte, onClose, onPreview, ficheBase = "/responsable-famille", sectionExtra = null, fichePriereUrl = null }) {
    const steps = useMemo(() => buildStepline(acte), [acte]);
    const historique = useMemo(() => buildHistorique(acte), [acte]);
    const sections = useMemo(() => sectionsDetails(acte), [acte]);
    const refus = getRefusalInfo(acte);
    const doc = documentActe(acte);
    const pieces = Array.isArray(acte.pieces_jointes) ? acte.pieces_jointes : [];

    useEffect(() => {
        const onKey = (e) => e.key === "Escape" && onClose();
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [onClose]);

    const ouvrirDocument = () => {
        if (!doc.disponible) return;
        if (doc.priere) window.open(fichePriereUrl || urlFichePriere(acte, ficheBase), "_blank", "noopener");
        else onPreview(acte);
    };

    // La classe « open » est sans effet sur les pages qui affichent .modal-overlay
    // par défaut (Responsable Famille, Membre Famille) mais est requise sur la
    // page Conducteur, dont le CSS ne montre l'overlay que via .modal-overlay.open.
    return (
        <div className="modal-overlay open" onClick={onClose}>
            <div
                className="modal uf-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="uf-modal-title"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="modal-head">
                    <div>
                        <div className="modal-title" id="uf-modal-title">
                            {typeLabel(acte.type_acte)}
                        </div>
                        <div className="modal-sub">
                            Réf. {acte.reference || `ACTE-${acte.id}`} · Créée le {formatDateHeure(acte.created_at) || "—"}
                        </div>
                    </div>
                    <div className="uf-modal-head-right">
                        <span className={`badge ${badgeActe(acte).cls}`}>
                            <span className="bdot" />
                            {badgeActe(acte).label}
                        </span>
                        <button type="button" className="modal-close" onClick={onClose} aria-label="Fermer">
                            ×
                        </button>
                    </div>
                </div>

                <div className="modal-body">
                    {refus.isRefused && (
                        <div className="uf-alert uf-alert-error">
                            <XCircle size={15} />
                            <span>
                                <strong>Demande refusée</strong>
                                {refus.refusePar ? ` par ${refus.refusePar}` : ""} : {refus.motif || "motif non précisé"}
                            </span>
                        </div>
                    )}

                    <Section icon={<Info size={14} />} titre="Informations générales" lignes={sections.general} />
                    <Section icon={<Users size={14} />} titre="Personnes" lignes={sections.personnes} />
                    <Section icon={<FileText size={14} />} titre="Détails de la demande" lignes={sections.specifique} />
                    <Section icon={<FileText size={14} />} titre="Programme d'obsèques" lignes={sections.programme} />
                    <Section icon={<FileText size={14} />} titre="Autres informations" lignes={sections.autres} />

                    {sectionExtra}

                    {pieces.length > 0 && (
                        <section className="uf-section">
                            <h3 className="uf-section-title">
                                <Paperclip size={14} /> Pièces jointes
                            </h3>
                            <ul className="uf-files">
                                {pieces.map((p) => (
                                    <li key={p.id}>
                                        <a href={p.url} target="_blank" rel="noopener noreferrer">
                                            <Paperclip size={13} /> {p.original_name || `Pièce ${p.id}`}
                                        </a>
                                        <span>
                                            {[taille(p.size), formatDateHeure(p.created_at)].filter(Boolean).join(" · ")}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section className="uf-section">
                        <h3 className="uf-section-title">
                            <History size={14} /> Avancement
                        </h3>
                        <ActeStepline steps={steps} variante="detail" />
                    </section>

                    <section className="uf-section">
                        <h3 className="uf-section-title">
                            <History size={14} /> Historique complet
                        </h3>
                        {historique.length === 0 ? (
                            <p className="rf-empty-details">Aucun événement enregistré.</p>
                        ) : (
                            <ol className="uf-journal">
                                {historique.map((evt) => (
                                    <li key={evt.key} className={evt.refus ? "is-refus" : ""}>
                                        <div className="uf-journal-head">
                                            <strong>{evt.label}</strong>
                                            <span>{evt.date || "—"}</span>
                                        </div>
                                        <div className="uf-journal-who">
                                            {evt.qui ? `${evt.qui}${evt.role ? ` · ${evt.role}` : ""}` : evt.role || "Exécutant non renseigné"}
                                        </div>
                                        {evt.commentaire && <div className="uf-journal-comment">« {evt.commentaire} »</div>}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </section>
                </div>

                <div className="modal-foot">
                    <button type="button" className="btn-mghost" onClick={onClose}>
                        Fermer
                    </button>
                    <button
                        type="button"
                        className="btn-msubmit"
                        disabled={!doc.disponible}
                        title={doc.raison || doc.label}
                        onClick={ouvrirDocument}
                    >
                        <Download size={14} /> {doc.label}
                    </button>
                </div>
            </div>
        </div>
    );
}

import { useEffect, useMemo, useRef, useState } from "react";
import { router as inertiaRouter } from "@inertiajs/react";
import { Download, Eye, FileText, History, Info, Paperclip, Users, XCircle } from "lucide-react";
import ActeStepline from "./ActeStepline";
import HistoriqueActeModal from "./HistoriqueActeModal";
import { buildHistorique, buildStepline } from "./acteTimeline";
import { badgeActe, sectionsDetails } from "./acteInfos";
import { formatDateHeure, typeLabel } from "./acteFormat";
import { documentActe, urlFichePriere } from "./acteDocument";
import { getRefusalInfo } from "../../../Liturgie/helpers/acteTypes";
import { withBasePath } from "../../../../Utils/urlHelper";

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
export default function ActeDetailsModal({ acte, onClose, onPreview, ficheBase = "/responsable-famille", sectionExtra = null, fichePriereUrl = null, canViewPieces = true, canViewHistorique = true }) {
    const steps = useMemo(() => buildStepline(acte), [acte]);
    const historique = useMemo(() => buildHistorique(acte), [acte]);
    const sections = useMemo(() => sectionsDetails(acte), [acte]);
    const refus = getRefusalInfo(acte);
    const doc = documentActe(acte);
    // Deux conventions de payload coexistent dans le projet :
    // - « pieces_jointes » (snake_case) : mapping explicite côté contrôleurs
    //   (SacrementController, DashboardController, LiturgieController Pasteur) ;
    // - « piecesJointes » (camelCase) : sérialisation directe de la relation
    //   Eloquent (flux Responsable Famille et Conducteur).
    // On lit les deux clés pour que la section documents apparaisse partout.
    const pieces = Array.isArray(acte.pieces_jointes)
        ? acte.pieces_jointes
        : (Array.isArray(acte.piecesJointes) ? acte.piecesJointes : []);

    // Modale « historique complet » empilée par-dessus celle-ci : tant qu'elle est
    // ouverte, Échap ne doit fermer que la modale du dessus (voir HistoriqueActeModal).
    const [historiqueCompletOuvert, setHistoriqueCompletOuvert] = useState(false);

    useEffect(() => {
        const onKey = (e) => {
            if (e.key !== "Escape") return;
            if (historiqueCompletOuvert) return;
            onClose();
        };
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [onClose, historiqueCompletOuvert]);

    // Après un aperçu ou un téléchargement, le serveur écrit la trace d'audit ;
    // on recharge donc la page un court instant plus tard pour que la modale
    // affiche le nouvel événement d'historique sans action manuelle.
    const rafraichissement = useRef(null);
    const programmerRafraichissement = () => {
        if (rafraichissement.current) window.clearTimeout(rafraichissement.current);
        rafraichissement.current = window.setTimeout(() => inertiaRouter.reload(), 2500);
    };
    useEffect(() => () => {
        if (rafraichissement.current) window.clearTimeout(rafraichissement.current);
    }, []);

    const ouvrirDocument = () => {
        if (!doc.disponible) return;
        programmerRafraichissement();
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

                    {/* Section masquée si l'utilisateur n'est pas autorisé : le serveur
                        omet alors les pièces du payload et/ou canViewPieces = false. */}
                    {pieces.length > 0 && canViewPieces && (
                        <section className="uf-section">
                            <h3 className="uf-section-title">
                                <Paperclip size={14} /> Documents et pièces jointes
                            </h3>
                            <ul className="uf-files">
                                {pieces.map((p) => {
                                    // URLs toujours résolues : le mapping serveur fournit
                                    // url/previewUrl, mais certains payloads (relation brute
                                    // Eloquent) n'exposent que l'id. On retombe alors sur la
                                    // route protégée sacrements/pieces/{id} (contrôle d'accès
                                    // et audit côté serveur).
                                    const telechargement = p.url
                                        || (p.id ? withBasePath("", `/sacrements/pieces/${p.id}`) : "");
                                    const apercu = p.previewUrl
                                        || (telechargement
                                            ? (telechargement.includes("?")
                                                ? `${telechargement}&inline=1`
                                                : `${telechargement}?inline=1`)
                                            : (p.id ? withBasePath("", `/sacrements/pieces/${p.id}?inline=1`) : ""));
                                    return (
                                        <li key={p.id}>
                                            <span style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                                                <Paperclip size={13} /> {p.original_name || p.nom || `Pièce ${p.id}`}
                                            </span>
                                            <span>
                                                {[taille(p.size ?? p.taille), formatDateHeure(p.created_at)].filter(Boolean).join(" · ")}
                                            </span>
                                            <span style={{ display: "inline-flex", alignItems: "center", gap: 10 }}>
                                                {apercu ? (
                                                    <a
                                                        href={apercu}
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        title="Aperçu du document"
                                                        className="uf-file-btn"
                                                        onClick={programmerRafraichissement}
                                                    >
                                                        <Eye size={13} /> Aperçu
                                                    </a>
                                                ) : (
                                                    <span className="uf-file-disabled" title="Document indisponible">
                                                        <Eye size={13} /> Aperçu
                                                    </span>
                                                )}
                                                {telechargement ? (
                                                    <a
                                                        href={telechargement}
                                                        download
                                                        title="Télécharger le document (téléchargement tracé dans l'historique)"
                                                        className="uf-file-btn"
                                                        onClick={programmerRafraichissement}
                                                    >
                                                        <Download size={13} /> Télécharger
                                                    </a>
                                                ) : (
                                                    <span className="uf-file-disabled" title="Document indisponible">
                                                        <Download size={13} /> Télécharger
                                                    </span>
                                                )}
                                            </span>
                                        </li>
                                    );
                                })}
                            </ul>
                            <p className="rf-empty-details" style={{ marginTop: 6 }}>
                                Chaque aperçu et chaque téléchargement de document sont tracés dans l'historique complet.
                            </p>
                        </section>
                    )}

                    <section className="uf-section">
                        <h3 className="uf-section-title">
                            <History size={14} /> Avancement
                        </h3>
                        <ActeStepline steps={steps} variante="detail" />
                    </section>

                    {/* Historique (y compris les entrées d'audit de consultation /
                        téléchargement) réservé aux personnes autorisées :
                        canViewHistorique = false masque toute la section.
                        Seules les 5 entrées les plus récentes sont affichées ici ;
                        au-delà, le bouton ouvre la modale dédiée (filtres + pagination). */}
                    {canViewHistorique && (
                        <section className="uf-section">
                            <h3 className="uf-section-title">
                                <History size={14} /> Historique
                            </h3>
                            {historique.length === 0 ? (
                                <p className="rf-empty-details">Aucun événement enregistré.</p>
                            ) : (
                                <ol className="uf-journal">
                                    {historique.slice(-5).map((evt) => (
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
                            {historique.length > 5 && (
                                <button
                                    type="button"
                                    className="btn-see"
                                    style={{ marginTop: 10 }}
                                    onClick={() => setHistoriqueCompletOuvert(true)}
                                >
                                    <History size={13} /> Voir plus (historique complet)
                                </button>
                            )}
                        </section>
                    )}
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

            {historiqueCompletOuvert && (
                <HistoriqueActeModal
                    acte={acte}
                    onClose={() => setHistoriqueCompletOuvert(false)}
                />
            )}
        </div>
    );
}

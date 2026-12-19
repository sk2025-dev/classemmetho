import { useEffect, useMemo, useState } from "react";
import { Search, X } from "lucide-react";
import { buildHistorique } from "./acteTimeline";
import { unifiedStyles } from "./unifiedStyles";

/**
 * Modale « Historique complet » d'un acte, ouverte par-dessus ActeDetailsModal.
 *
 * - journal du plus récent au plus ancien (dates dd/mm/yyyy HH:mm), 10 entrées par page ;
 * - barre de filtres toujours visible (catégorie, intervenant, recherche libre) avec
 *   « Réinitialiser », y compris quand aucun résultat ne correspond ;
 * - la touche Échap ne ferme que cette modale (la modale détail reste ouverte derrière).
 */

const PAR_PAGE = 10;

// Entrées d'audit documentaire (DocumentAuditService) : libellés produits par
// libelleTransition() dans acteTimeline.js.
const LIBELLES_DOCUMENT = [
    "Aperçu du document",
    "Export de document",
    "Téléchargement de document",
    "Ajout de pièces jointes",
];

function estDocument(evt) {
    return LIBELLES_DOCUMENT.some((l) => evt.label?.toLowerCase().startsWith(l.toLowerCase()));
}

const styles = `
.histo-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px 12px;margin-bottom:14px;border:1px solid #E8E4DC;border-radius:10px;background:#FBFAF8}
.histo-modal{max-width:760px}
.histo-modal-overlay{z-index:1200}
.histo-count{margin-left:auto;font-size:11.5px;color:#9C9484;font-weight:700;white-space:nowrap}
`;

export default function HistoriqueActeModal({ acte, onClose }) {
    const [categorie, setCategorie] = useState("");
    const [acteur, setActeur] = useState("");
    const [recherche, setRecherche] = useState("");
    const [page, setPage] = useState(1);

    // Du plus récent au plus ancien.
    const evenements = useMemo(
        () => [...buildHistorique(acte)].sort((a, b) => b.ts - a.ts),
        [acte],
    );

    const intervenants = useMemo(() => {
        const noms = new Set(evenements.map((e) => e.qui).filter(Boolean));
        return [...noms].sort((a, b) => a.localeCompare(b, "fr"));
    }, [evenements]);

    const filtres = useMemo(() => {
        const texte = recherche.trim().toLowerCase();
        return evenements.filter((evt) => {
            if (categorie === "documents" && !estDocument(evt)) return false;
            if (categorie === "parcours" && estDocument(evt)) return false;
            if (acteur && evt.qui !== acteur) return false;
            if (texte) {
                const haystack = `${evt.label || ""} ${evt.commentaire || ""}`.toLowerCase();
                if (!haystack.includes(texte)) return false;
            }
            return true;
        });
    }, [evenements, categorie, acteur, recherche]);

    const nbPages = Math.max(1, Math.ceil(filtres.length / PAR_PAGE));
    const pageCourante = Math.min(page, nbPages);
    const visible = filtres.slice((pageCourante - 1) * PAR_PAGE, pageCourante * PAR_PAGE);

    // Toute modification de filtre revient à la première page : remis à jour
    // dans les handlers (et non via un effet + setPage, qui provoque des
    // rendus en cascade).
    const changerCategorie = (v) => { setCategorie(v); setPage(1); };
    const changerActeur = (v) => { setActeur(v); setPage(1); };
    const changerRecherche = (v) => { setRecherche(v); setPage(1); };

    // Échap ferme cette modale sans refermer la modale détail derrière.
    useEffect(() => {
        const onKey = (e) => {
            if (e.key !== "Escape") return;
            e.stopImmediatePropagation();
            onClose();
        };
        window.addEventListener("keydown", onKey, true);
        return () => window.removeEventListener("keydown", onKey, true);
    }, [onClose]);

    const reinitialiser = () => {
        setCategorie("");
        setActeur("");
        setRecherche("");
        setPage(1);
    };

    const filtresActifs = categorie || acteur || recherche.trim();

    // stopPropagation sur l'overlay : celui-ci est imbriqué dans celui d'ActeDetailsModal ;
    // sans cela, un clic ici fermerait aussi la modale détail ouverte derrière.
    return (
        <div
            className="modal-overlay open histo-modal-overlay"
            onClick={(e) => {
                e.stopPropagation();
                onClose();
            }}
        >
            <style>{styles}{unifiedStyles}</style>
            <div
                className="modal uf-modal histo-modal"
                role="dialog"
                aria-modal="true"
                aria-labelledby="uf-histo-title"
                onClick={(e) => e.stopPropagation()}
            >
                <div className="modal-head">
                    <div>
                        <div className="modal-title" id="uf-histo-title">
                            Historique complet
                        </div>
                        <div className="modal-sub">
                            Réf. {acte.reference || `ACTE-${acte.id}`} · {filtres.length} événement{filtres.length > 1 ? "s" : ""}
                        </div>
                    </div>
                    <button type="button" className="modal-close" onClick={onClose} aria-label="Fermer l'historique">
                        <X size={16} />
                    </button>
                </div>

                <div className="modal-body">
                    {/* Barre de filtres : toujours visible, même sans résultat. */}
                    <div className="uf-filters histo-filters">
                        <select
                            className="uf-select"
                            value={categorie}
                            onChange={(e) => changerCategorie(e.target.value)}
                            aria-label="Filtrer par catégorie d'événement"
                        >
                            <option value="">Toutes les catégories</option>
                            <option value="parcours">Parcours du dossier</option>
                            <option value="documents">Fichiers & documents</option>
                        </select>
                        <select
                            className="uf-select"
                            value={acteur}
                            onChange={(e) => changerActeur(e.target.value)}
                            aria-label="Filtrer par intervenant"
                        >
                            <option value="">Tous les intervenants</option>
                            {intervenants.map((nom) => (
                                <option key={nom} value={nom}>{nom}</option>
                            ))}
                        </select>
                        <span className="uf-search">
                            <Search size={13} />
                            <input
                                type="text"
                                value={recherche}
                                onChange={(e) => changerRecherche(e.target.value)}
                                placeholder="Rechercher (action, commentaire, document)…"
                                maxLength={100}
                                aria-label="Rechercher dans l'historique"
                            />
                        </span>
                        {filtresActifs && (
                            <button type="button" className="uf-reset" onClick={reinitialiser}>
                                Réinitialiser
                            </button>
                        )}
                        <span className="histo-count">
                            {evenements.length} au total
                        </span>
                    </div>

                    {evenements.length === 0 ? (
                        <p className="rf-empty-details">Aucun événement enregistré.</p>
                    ) : filtres.length === 0 ? (
                        <p className="rf-empty-details">
                            Aucun événement ne correspond à ces filtres.
                        </p>
                    ) : (
                        <ol className="uf-journal">
                            {visible.map((evt) => (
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
                </div>

                {nbPages > 1 && (
                    <div className="pager uf-pager">
                        <button
                            type="button"
                            className="pager-btn"
                            disabled={pageCourante <= 1}
                            onClick={() => setPage(pageCourante - 1)}
                        >
                            Précédent
                        </button>
                        <div className="uf-pages">
                            {Array.from({ length: nbPages }, (_, i) => i + 1).map((n) => (
                                <button
                                    key={n}
                                    type="button"
                                    className={`pager-btn${n === pageCourante ? " is-active" : ""}`}
                                    onClick={() => setPage(n)}
                                    aria-current={n === pageCourante ? "page" : undefined}
                                >
                                    {n}
                                </button>
                            ))}
                        </div>
                        <button
                            type="button"
                            className="pager-btn"
                            disabled={pageCourante >= nbPages}
                            onClick={() => setPage(pageCourante + 1)}
                        >
                            Suivant
                        </button>
                    </div>
                )}

                <div className="modal-foot">
                    <button type="button" className="btn-mghost" onClick={onClose}>
                        Fermer
                    </button>
                </div>
            </div>
        </div>
    );
}
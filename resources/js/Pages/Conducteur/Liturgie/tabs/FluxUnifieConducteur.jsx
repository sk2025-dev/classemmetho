import { useEffect, useMemo, useState } from "react";
import { BookOpen, Check, ChevronLeft, ChevronRight, Loader2, Search, Sparkles, X } from "lucide-react";
import { Link, router } from "@inertiajs/react";
import UnifiedActeCard from "../../../ResponsableFamille/Liturgie/partials/UnifiedActeCard";
import ActeDetailsModal from "../../../ResponsableFamille/Liturgie/partials/ActeDetailsModal";
import { withBasePath } from "../../../../Utils/urlHelper";

/** Types de demandes de prière présents dans le flux unifié. */
const TYPES_PRIERE = ["priere", "grace", "generale", "felicitations"];
/** Dossiers sacrements : gérés dans le module Sacrements, hors validation groupée. */
const SACREMENT_TYPES = ["bapteme", "premiere_communion", "bapteme_premiere_communion"];

export const OPTIONS_TYPE = [
    {
        groupe: "Actes liturgiques",
        options: [
            ["bapteme", "Baptême"],
            ["premiere_communion", "Première communion"],
            ["bapteme_premiere_communion", "Baptême & Première communion"],
            ["mariage", "Mariage"],
            ["naissance", "Présentation d'enfant"],
            ["deces", "Décès"],
        ],
    },
    {
        groupe: "Demandes de prière",
        options: [
            ["priere", "Prière d'intercession"],
            ["grace", "Action de grâce"],
            ["generale", "Demande de prière générale"],
            ["felicitations", "Félicitations"],
        ],
    },
];

/** Statuts pertinents selon l'onglet (miroir des conditions serveur). */
export const OPTIONS_STATUT_PAR_PHASE = {
    soumise: [
        ["SOUMISE", "Soumise"],
        ["EN_ATTENTE_CONDUCTEUR", "En attente du conducteur"],
    ],
    transmise: [
        ["TRANSMISE_AU_BUREAU_CONDUCTEUR", "Au bureau des conducteurs"],
        ["TRANSMISE_AU_PASTEUR", "Au pasteur"],
    ],
    // « Mes demandes d'acte » traverse tout le cycle de vie (cf. STATUTS_FLUX_MES_DEMANDES côté serveur).
    "mes-demandes": [
        ["SOUMISE", "Soumise"],
        ["EN_ATTENTE_CONDUCTEUR", "En attente du conducteur"],
        ["TRANSMISE_AU_BUREAU_CONDUCTEUR", "Au bureau des conducteurs"],
        ["TRANSMISE_AU_PASTEUR", "Au pasteur"],
        ["VALIDEE", "Validée"],
        ["REFUSEE_PAR_CONDUCTEUR", "Refusée"],
        ["CELEBRE", "Célébrée"],
        ["TERMINE", "Terminée"],
    ],
};

const DELAI_RECHERCHE_MS = 400;

/** Libellé numérique d'un lien de pagination Laravel (« 1 », « 2 »). */
export const estLienNumerique = (lien) => /^\d+$/.test(String(lien.label).trim());

export const estPriere = (acte) => TYPES_PRIERE.includes(String(acte.type_acte || "").toLowerCase());
export const estSacrement = (acte) => SACREMENT_TYPES.includes(String(acte.type_acte || "").toLowerCase());

/**
 * Flux unifié « À valider » / « Transmises » du Conducteur : actes liturgiques
 * ET demandes de prière des familles (jamais les annonces / Flash Info), paginé
 * côté serveur (5 par page, paramètre de page dédié à chaque onglet).
 *
 * Chaque onglet possède sa propre barre de filtres (toujours affichée, même à
 * 0 résultat) et ses propres callbacks ; les cartes réutilisent exactement le
 * rendu du Responsable Famille (UnifiedActeCard + stepline + ActeDetailsModal).
 */
export default function FluxUnifieConducteur({
    phase,
    paginator,
    filters = {},
    members = [],
    processing = false,
    onFilter,
    onPage,
    onPreview,
    onValider,
    onRefuser,
    onBulkTransmettre,
}) {
    const actes = paginator?.data ?? [];
    const [recherche, setRecherche] = useState(filters.q || "");
    const [acteDetail, setActeDetail] = useState(null);
    // Sélection groupée « attachée » au paginateur courant : elle se réinitialise
    // d'elle-même quand le serveur renvoie de nouvelles données (filtre, page, action).
    const [selection, setSelection] = useState({ source: null, ids: new Set() });
    const [chargement, setChargement] = useState(false);

    const selectedIds = selection.source === paginator ? selection.ids : new Set();
    const majSelection = (maj) =>
        setSelection((prev) => ({
            source: paginator,
            ids: maj(prev.source === paginator ? prev.ids : new Set()),
        }));

    // Indicateur de chargement pendant les navigations Inertia (filtres, pages).
    // Avec Inertia v2, router.on() retourne directement la fonction de désabonnement
    // (il n'existe plus de router.off()).
    useEffect(() => {
        const debut = () => setChargement(true);
        const fin = () => setChargement(false);
        const offStart = router.on("start", debut);
        const offFinish = router.on("finish", fin);
        return () => {
            offStart();
            offFinish();
        };
    }, []);

    // La recherche serveur est déboucée : on n'interroge qu'après une pause de saisie
    useEffect(() => {
        if (recherche.trim() === (filters.q || "")) return undefined;
        const minuteur = setTimeout(() => onFilter({ q: recherche.trim() }), DELAI_RECHERCHE_MS);
        return () => clearTimeout(minuteur);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [recherche]);

    const filtresActifs = Boolean(filters.type || filters.statut || filters.membre || filters.q);
    const total = paginator?.total ?? 0;
    const dernierePage = paginator?.last_page ?? 1;
    const liensNumeriques = (paginator?.links || []).filter(estLienNumerique);

    // Seuls les actes (hors sacrements et hors prières) entrent dans la sélection
    // groupée ; les dossiers sacrements se gèrent dans le module Sacrements.
    const selectionItems = useMemo(
        () => (paginator?.data ?? []).filter((a) => !estSacrement(a) && !estPriere(a)),
        [paginator],
    );
    const toutSelectionne =
        selectionItems.length > 0 &&
        selectionItems.every((a) => selectedIds.has(a.id));

    const basculerTout = () =>
        majSelection((n) => {
            if (toutSelectionne) selectionItems.forEach((a) => n.delete(a.id));
            else selectionItems.forEach((a) => n.add(a.id));
            return n;
        });

    const reinitialiser = () => {
        setRecherche("");
        onFilter({ type: "", statut: "", membre: "", q: "" });
    };

    const actionsSupplementaires = (acte) => {
        if (phase !== "soumise") return null;
        if (estSacrement(acte)) {
            return (
                <Link
                    href={withBasePath("", "/sacrements")}
                    className="btn-pdf"
                    title="Ce dossier se gère dans le module Sacrements"
                >
                    Gérer dans Sacrements
                </Link>
            );
        }
        return (
            <>
                <button
                    type="button"
                    className="btn-approve"
                    disabled={processing || chargement}
                    onClick={() => onValider(acte)}
                >
                    <Check size={13} /> {estPriere(acte) ? "Transmettre" : "Valider"}
                </button>
                <button
                    type="button"
                    className="btn-refuse"
                    disabled={processing || chargement}
                    onClick={() => onRefuser(acte)}
                >
                    <X size={13} /> Refuser
                </button>
            </>
        );
    };

    return (
        <>
            {/* Panneau blanc opaque : le dégradé de la page Conducteur ne transparaît
                plus à travers les filtres, les cartes et la pagination (classe
                « flux-panel », styles de surcharge dans Index.jsx). */}
            <div className="panel flux-panel" style={{ width: "100%" }}>
            {/* Styles propres au flux Conducteur (ligne de carte avec case à cocher) */}
            <style>{`
                .uf-item{display:flex;align-items:flex-start;gap:10px}
                .uf-item>.demande{flex:1;min-width:0}
                .uf-item-check{margin-top:14px;width:16px;height:16px;accent-color:#16a34a;cursor:pointer;flex:0 0 auto}
                .flux-panel>.uf-list{padding:14px 18px}
                .flux-panel>.uf-list>.uf-item+.uf-item{margin-top:10px}
            `}</style>

            {/* En-tête de l'onglet « Mes demandes d'acte » : accès direct au module
                Sacrements, avec exactement le même bouton (style, icônes, libellé)
                que celui de l'en-tête de l'onglet « À valider » (SoumisesTab). */}
            {phase === "mes-demandes" && (
                <div
                    className="uf-filters"
                    aria-label="Actions du flux"
                    style={{ justifyContent: "space-between", alignItems: "center" }}
                >
                    <Link
                        href={withBasePath("", "/sacrements")}
                        className="btn-sacrements"
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            gap: 6,
                            padding: "8px 14px",
                            background: "linear-gradient(90deg, #7C3AED, #4F46E5)",
                            color: "#fff",
                            border: "none",
                            borderRadius: 8,
                            fontWeight: 700,
                            fontSize: 13,
                            textDecoration: "none",
                            boxShadow: "0 2px 8px rgba(124, 58, 237, 0.3)",
                        }}
                        title="Accéder au module Baptême & Première communion"
                    >
                        <BookOpen size={14} /> <Sparkles size={14} /> Baptême & Communion
                    </Link>
                </div>
            )}

            {/* Barre de filtres dédiée à l'onglet — TOUJOURS affichée, même à 0 résultat */}
            <div className="uf-filters" aria-label="Filtres du flux">
                <select
                    className="uf-select"
                    aria-label="Filtrer par type"
                    value={filters.type || ""}
                    onChange={(e) => onFilter({ type: e.target.value })}
                >
                    <option value="">Tous les types</option>
                    {OPTIONS_TYPE.map((g) => (
                        <optgroup key={g.groupe} label={g.groupe}>
                            {g.options.map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </optgroup>
                    ))}
                </select>
                <select
                    className="uf-select"
                    aria-label="Filtrer par statut"
                    value={filters.statut || ""}
                    onChange={(e) => onFilter({ statut: e.target.value })}
                >
                    <option value="">Tous les statuts</option>
                    {(OPTIONS_STATUT_PAR_PHASE[phase] || []).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
                {members.length > 0 && (
                    <select
                        className="uf-select"
                        aria-label="Filtrer par membre"
                        value={filters.membre ?? ""}
                        onChange={(e) => onFilter({ membre: e.target.value })}
                    >
                        <option value="">Tous les membres</option>
                        {members.map((m) => (
                            <option key={m.id} value={m.id}>
                                {`${m.prenom || ""} ${m.nom || ""}`.trim()}
                            </option>
                        ))}
                    </select>
                )}
                <label className="uf-search">
                    <Search size={14} />
                    <input
                        type="search"
                        placeholder="Référence, membre, intention…"
                        value={recherche}
                        maxLength={100}
                        onChange={(e) => setRecherche(e.target.value)}
                        aria-label="Rechercher une demande"
                    />
                </label>
                {filtresActifs && (
                    <button type="button" className="uf-reset" onClick={reinitialiser}>
                        Réinitialiser les filtres
                    </button>
                )}
            </div>

            {/* Sélection groupée (onglet « À valider » uniquement) */}
            {phase === "soumise" && selectionItems.length > 0 && (
                <div className="uf-filters" aria-label="Actions groupées">
                    <label className="uf-meta-item" style={{ display: "inline-flex", alignItems: "center", gap: 6 }}>
                        <input
                            type="checkbox"
                            checked={toutSelectionne}
                            onChange={basculerTout}
                            aria-label="Tout sélectionner sur la page"
                        />
                        Tout sélectionner
                    </label>
                    <button
                        type="button"
                        className="btn btn-approve"
                        disabled={selectedIds.size === 0 || processing || chargement}
                        onClick={() => onBulkTransmettre(Array.from(selectedIds))}
                    >
                        <Check size={13} /> Transmettre la sélection ({selectedIds.size})
                    </button>
                </div>
            )}

            <div className={`uf-list ${chargement ? "is-loading" : ""}`} aria-busy={chargement}>
                {chargement && (
                    <div className="uf-loading">
                        <Loader2 size={16} className="spin" /> Chargement…
                    </div>
                )}
                {!chargement && actes.length === 0 && (
                    <div className="empty">
                        {filtresActifs ? (
                            <>
                                Aucune demande ne correspond à ces filtres.{" "}
                                <button type="button" className="uf-reset" onClick={reinitialiser}>
                                    Réinitialiser les filtres
                                </button>
                            </>
                        ) : (
                            "Aucune demande pour le moment."
                        )}
                    </div>
                )}
                {!chargement &&
                    actes.map((acte) => (
                        <div key={acte.id} className="uf-item">
                            {phase === "soumise" && !estSacrement(acte) && (
                                <input
                                    type="checkbox"
                                    className="uf-item-check"
                                    checked={selectedIds.has(acte.id)}
                                    onChange={() =>
                                        majSelection((n) => {
                                            n.has(acte.id) ? n.delete(acte.id) : n.add(acte.id);
                                            return n;
                                        })
                                    }
                                    aria-label={`Sélectionner « ${acte.reference || acte.id} »`}
                                />
                            )}
                            <UnifiedActeCard
                                acte={acte}
                                onDetails={setActeDetail}
                                onPreview={onPreview}
                                renderActionsSupplementaires={actionsSupplementaires}
                                ficheBase="/conducteur"
                            />
                        </div>
                    ))}
            </div>

            {total > 0 && (
                <nav className="pager uf-pager" aria-label="Pagination du flux">
                    <span className="pager-info">
                        {paginator.from ?? 1}–{paginator.to ?? actes.length} sur {total} demande{total > 1 ? "s" : ""}
                    </span>
                    {dernierePage > 1 && (
                        <div className="uf-pages">
                            <button
                                type="button"
                                className="pager-btn"
                                disabled={!paginator.prev_page_url || chargement}
                                onClick={() => onPage(paginator.prev_page_url)}
                                aria-label="Page précédente"
                            >
                                <ChevronLeft size={14} /> Précédent
                            </button>
                            {liensNumeriques.map((lien, i) => (
                                <button
                                    key={`${lien.label}-${i}`}
                                    type="button"
                                    className={`pager-btn ${lien.active ? "is-active" : ""}`}
                                    aria-current={lien.active ? "page" : undefined}
                                    disabled={lien.active || chargement}
                                    onClick={() => onPage(lien.url)}
                                >
                                    {lien.label}
                                </button>
                            ))}
                            <button
                                type="button"
                                className="pager-btn"
                                disabled={!paginator.next_page_url || chargement}
                                onClick={() => onPage(paginator.next_page_url)}
                                aria-label="Page suivante"
                            >
                                Suivant <ChevronRight size={14} />
                            </button>
                        </div>
                    )}
                    <span className="pager-info">
                        Page {paginator.current_page ?? 1} / {dernierePage}
                    </span>
                </nav>
            )}

            </div>

            {/* Modale de détail partagée avec le Responsable Famille.
                Rendue HORS du panneau : le backdrop-filter/overflow:hidden du
                panneau créerait un bloc de contenu qui clipperait l'overlay fixed. */}
            {acteDetail && (
                <ActeDetailsModal
                    acte={acteDetail}
                    onClose={() => setActeDetail(null)}
                    onPreview={onPreview}
                    ficheBase="/conducteur"
                />
            )}
        </>
    );
}
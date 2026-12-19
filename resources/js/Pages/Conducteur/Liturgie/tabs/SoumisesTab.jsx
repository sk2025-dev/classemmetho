import { useEffect, useMemo, useState } from "react";
import { Link, router } from "@inertiajs/react";
import { withBasePath } from "../../../../Utils/urlHelper";
import {
    BookOpen,
    Sparkles,
    Droplet,
    Wheat,
    Church,
    Flame,
    Baby,
    Cross,
    HandHeart,
    Heart,
    FileText,
    ExternalLink,
    Check,
    X,
    Loader2,
    Eye,
    Search,
    ChevronLeft,
    ChevronRight,
} from "lucide-react";
import {
    OPTIONS_TYPE,
    OPTIONS_STATUT_PAR_PHASE,
    estLienNumerique,
    estPriere,
    estSacrement,
} from "./FluxUnifieConducteur";

const BADGE_CONFIG = {
    bapteme_premiere_communion: { label: 'Baptême + Première communion', icon: Droplet, bg: '#dbeafe', color: '#1d4ed8' },
    bapteme:            { label: 'Baptême',               icon: Droplet, bg: '#dbeafe', color: '#1d4ed8' },
    mariage:            { label: 'Mariage',               icon: Church, bg: '#fce7f3', color: '#be185d' },
    deces:              { label: 'Décès',                 icon: Flame, bg: '#f1f5f9', color: '#475569' },
    naissance:          { label: 'Naissance',             icon: Baby, bg: '#dcfce7', color: '#15803d' },
    premiere_communion: { label: '1re Communion',         icon: Wheat, bg: '#fef3c7', color: '#b45309' },
    confirmation:       { label: 'Confirmation',          icon: Cross, bg: '#ede9fe', color: '#6d28d9' },
    grace:              { label: 'Action de grâce',       icon: HandHeart, bg: '#fef3c7', color: '#d97706' },
    priere:             { label: "Prière d'intercession", icon: Heart, bg: '#ede9fe', color: '#7c3aed' },
    generale:           { label: 'Prière générale',       icon: Heart, bg: '#ede9fe', color: '#7c3aed' },
    felicitations:      { label: 'Félicitations',         icon: Heart, bg: '#fce7f3', color: '#be185d' },
};

/** Libellés lisibles des statuts affichés dans cet onglet. */
const STATUTS_LISIBLES = {
    SOUMISE: "Soumise",
    EN_ATTENTE_CONDUCTEUR: "En attente du conducteur",
};

const DELAI_RECHERCHE_MS = 400;

/**
 * Onglet « À valider » du Conducteur — flux serveur « soumisesFlux »
 * (actes liturgiques + demandes de prière des familles, hors annonces).
 *
 * Conserve le design historique (panneau compact, lien module Sacrements,
 * sélection groupée, lignes compactes avec photo/icône) mais est désormais
 * alimenté par la pagination serveur (5 par page, paramètre `soumises_page`)
 * et par sa propre barre de filtres dédiée (toujours visible, même à 0 résultat).
 */
export default function SoumisesTab({
    paginator,
    filters = {},
    members = [],
    processing = false,
    onFilter,
    onPage,
    onPreview,
    onDetail,
    onValider,
    onRefuser,
    onBulkApprouver,
    onBulkRefuser,
    prettyType,
    formatDate,
    tone,
    IconEmoji,
    normalizePhotoUrl,
}) {
    const actes = paginator?.data ?? [];
    const [recherche, setRecherche] = useState(filters.q || "");
    const [chargement, setChargement] = useState(false);
    // Sélection groupée « attachée » au paginateur courant : elle se réinitialise
    // d'elle-même quand le serveur renvoie de nouvelles données (filtre, page, action).
    const [selection, setSelection] = useState({ source: null, ids: new Set() });
    // Motif obligatoire en cas de refus groupé (contrainte serveur).
    const [refusArme, setRefusArme] = useState(false);
    const [motifRefus, setMotifRefus] = useState("");
    const [erreurMotif, setErreurMotif] = useState("");

    const selectedIds = selection.source === paginator ? selection.ids : new Set();
    const majSelection = (maj) =>
        setSelection((prev) => ({
            source: paginator,
            ids: maj(prev.source === paginator ? prev.ids : new Set()),
        }));

    // Indicateur de chargement pendant les navigations Inertia (filtres, pages).
    // Avec Inertia v2, router.on() retourne la fonction de désabonnement.
    useEffect(() => {
        const debut = () => setChargement(true);
        const fin = () => {
            setChargement(false);
            setRefusArme(false);
            setMotifRefus("");
            setErreurMotif("");
        };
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

    // Seuls les actes (hors sacrements et hors prières) et les prières entrent dans
    // la sélection groupée ; les dossiers sacrements se gèrent dans le module Sacrements.
    const selectionItems = useMemo(
        () => actes.filter((a) => !estSacrement(a)),
        [paginator], // eslint-disable-line react-hooks/exhaustive-deps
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

    const confirmerRefusGroupes = () => {
        if (!motifRefus.trim()) {
            setErreurMotif("Le motif du refus est obligatoire.");
            return;
        }
        setErreurMotif("");
        onBulkRefuser(Array.from(selectedIds), motifRefus.trim());
    };

    const rienSelectionne = selectedIds.size === 0;

    return (
        <div className="soumises-full" style={{ width: "100%" }}>
            {/* « flux-panel » : fond blanc opaque surchargé dans Index.jsx (scope
                .conductor-page) pour neutraliser le dégradé de la page. */}
            <div className="panel flux-panel" style={{ width: "100%" }}>
                {/* Barre de filtres dédiée à l'onglet — TOUJOURS affichée, même à 0 résultat */}
                <div className="uf-filters" aria-label="Filtres des demandes à valider">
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
                        {OPTIONS_STATUT_PAR_PHASE.soumise.map(([value, label]) => (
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

                <div className="panel-head">
                    <div>
                        <div className="panel-title">
                            <svg
                                width="16"
                                height="16"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth="2"
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2"
                                />
                            </svg>
                            À valider
                        </div>
                        <div className="panel-subtitle">
                            Demandes des familles et inscriptions aux sacrements en attente de votre validation
                        </div>
                    </div>
                    <div className="panel-actions">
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
                        <span className="panel-count-badge">{total}</span>
                        <button
                            type="button"
                            className="btn-bulk"
                            onClick={basculerTout}
                            disabled={selectionItems.length === 0 || chargement}
                        >
                            {toutSelectionne ? "Tout désélectionner" : "Tout sélectionner"}
                        </button>
                        <button
                            type="button"
                            className="btn-bulk"
                            disabled={rienSelectionne || processing || chargement}
                            onClick={() => onBulkApprouver(Array.from(selectedIds))}
                        >
                            Approuver
                        </button>
                        {!refusArme ? (
                            <button
                                type="button"
                                className="btn-bulk btn-bulk-refuse"
                                disabled={rienSelectionne || processing || chargement}
                                onClick={() => setRefusArme(true)}
                            >
                                Refuser
                            </button>
                        ) : (
                            <>
                                <input
                                    type="text"
                                    className="uf-select"
                                    style={{ maxWidth: 240 }}
                                    placeholder="Motif du refus (obligatoire)"
                                    value={motifRefus}
                                    maxLength={500}
                                    autoFocus
                                    aria-label="Motif du refus groupé"
                                    onChange={(e) => {
                                        setMotifRefus(e.target.value);
                                        setErreurMotif("");
                                    }}
                                />
                                <button
                                    type="button"
                                    className="btn-bulk btn-bulk-refuse"
                                    disabled={processing || chargement}
                                    onClick={confirmerRefusGroupes}
                                >
                                    Confirmer le refus ({selectedIds.size})
                                </button>
                                <button
                                    type="button"
                                    className="uf-reset"
                                    onClick={() => {
                                        setRefusArme(false);
                                        setMotifRefus("");
                                        setErreurMotif("");
                                    }}
                                >
                                    Annuler
                                </button>
                            </>
                        )}
                    </div>
                    {refusArme && erreurMotif && (
                        <div className="uf-alert uf-alert-error" style={{ width: "100%", margin: "8px 0 0" }}>
                            {erreurMotif}
                        </div>
                    )}
                </div>

                <div className={`panel-body uf-list ${chargement ? "is-loading" : ""}`} aria-busy={chargement}>
                    {chargement && (
                        <div className="uf-loading">
                            <Loader2 size={16} className="spin" /> Chargement…
                        </div>
                    )}
                    {!chargement && actes.length === 0 && (
                        <div className="empty-state">
                            <svg width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.2">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>
                                {filtresActifs
                                    ? "Aucune demande ne correspond à ces filtres."
                                    : "Aucune demande en attente"}
                            </span>
                            {filtresActifs && (
                                <button type="button" className="uf-reset" onClick={reinitialiser}>
                                    Réinitialiser les filtres
                                </button>
                            )}
                        </div>
                    )}
                    {actes.map((acte, i) => {
                        const b = BADGE_CONFIG[acte.type_acte] || { label: acte.type_acte, icon: FileText, bg: '#f3f4f6', color: '#374151' };
                        const Icon = b.icon || FileText;
                        const sacrement = estSacrement(acte);
                        const priere = estPriere(acte);
                        return (
                            <div
                                key={acte.id}
                                className={`demande-item ${i === 0 ? "urgent" : ""}`}
                            >
                                <span style={{ display: 'inline-flex', alignItems: 'center', gap: 4, padding: '2px 8px', borderRadius: 20, background: b.bg, color: b.color, fontSize: 11, fontWeight: 700, marginBottom: 6 }}>
                                    <Icon size={12} /> {b.label}
                                </span>
                                {!sacrement && (
                                    <label
                                        className="bulk-check"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={selectedIds.has(acte.id)}
                                            onChange={() =>
                                                majSelection((n) => {
                                                    n.has(acte.id) ? n.delete(acte.id) : n.add(acte.id);
                                                    return n;
                                                })
                                            }
                                            aria-label={`Sélectionner « ${acte.reference || acte.id} »`}
                                        />
                                    </label>
                                )}
                                <div className={`demande-acte-icon ${tone(acte.type_acte)}`}>
                                    {normalizePhotoUrl(acte.membre?.profile_photo_url) ? (
                                        <img
                                            src={normalizePhotoUrl(acte.membre?.profile_photo_url)}
                                            alt={`${acte.membre?.prenom ?? ""} ${acte.membre?.nom ?? ""}`}
                                            style={{ width: "100%", height: "100%", objectFit: "cover", borderRadius: "50%" }}
                                        />
                                    ) : (
                                        <IconEmoji type={acte.type_acte} size={20} />
                                    )}
                                </div>
                                <div
                                    className="demande-info"
                                    onClick={() => onDetail(acte)}
                                >
                                    <div
                                        className="demande-name"
                                        style={{ display: "flex", alignItems: "center", gap: 8 }}
                                    >
                                        {acte.membre?.prenom} {acte.membre?.nom}
                                        {/* Le bouton n'apparaît que si la fiche PDF
                                            est réellement disponible pour cet acte
                                            (can_download_fiche calculé côté serveur) ;
                                            sinon il est masqué complètement. */}
                                        {acte.can_download_fiche === true && (
                                            <button
                                                className="btn-small btn-fiche"
                                                title="Voir la fiche de cette demande"
                                                style={{
                                                    marginLeft: 8,
                                                    background: "#e0e7ff",
                                                    color: "#3730a3",
                                                    border: "1px solid #a5b4fc",
                                                    borderRadius: 4,
                                                    padding: "2px 8px",
                                                    fontSize: 12,
                                                }}
                                                onClick={(e) => {
                                                    e.stopPropagation();
                                                    onPreview(acte);
                                                }}
                                            >
                                                <FileText size={12} /> voir la fiche
                                            </button>
                                        )}
                                    </div>
                                    <div className="demande-type">
                                        {prettyType(acte.type_acte)} · Soumis le{" "}
                                        {formatDate(acte.created_at || acte.date_souhaitee)}
                                    </div>
                                </div>
                                <div className="demande-meta">
                                    <span className="badge badge-soumise">
                                        <span className="badge-dot" />
                                        {STATUTS_LISIBLES[acte.statut] || "Soumise"}
                                    </span>
                                    <div className="item-actions" onClick={(e) => e.stopPropagation()}>
                                        {sacrement ? (
                                            <>
                                                {/* Le sacrement garde son lien de gestion,
                                                    mais doit aussi pouvoir s'ouvrir dans la
                                                    modale de détails complète (ActeDetailsModal) */}
                                                <button
                                                    type="button"
                                                    className="btn-small btn-view"
                                                    disabled={processing || chargement}
                                                    onClick={() => onDetail(acte)}
                                                    aria-label={`Voir les détails de la demande de ${acte.membre?.prenom ?? ""} ${acte.membre?.nom ?? ""}`}
                                                >
                                                    <Eye size={11} /> Voir détails
                                                </button>
                                            <Link
                                                href={withBasePath("", "/sacrements")}
                                                className="btn-small btn-sacrements-link"
                                                style={{
                                                    display: "inline-flex",
                                                    alignItems: "center",
                                                    gap: 6,
                                                    padding: "6px 12px",
                                                    background: "linear-gradient(90deg, #7C3AED, #4F46E5)",
                                                    color: "#fff",
                                                    border: "none",
                                                    borderRadius: 6,
                                                    fontWeight: 700,
                                                    fontSize: 12,
                                                    textDecoration: "none",
                                                    boxShadow: "0 2px 8px rgba(124, 58, 237, 0.3)",
                                                }}
                                                title="Gérer cet acte dans le module Sacrements"
                                            >
                                                <ExternalLink size={12} /> <BookOpen size={12} /> Gérer dans Sacrements
                                            </Link>
                                            </>
                                        ) : (
                                            <>
                                                {/* Bouton explicite : ouvre la modale
                                                    complète de détails (ActeDetailsModal) */}
                                                <button
                                                    type="button"
                                                    className="btn-small btn-view"
                                                    disabled={processing || chargement}
                                                    onClick={() => onDetail(acte)}
                                                    aria-label={`Voir les détails de la demande de ${acte.membre?.prenom ?? ""} ${acte.membre?.nom ?? ""}`}
                                                >
                                                    <Eye size={11} /> Voir détails
                                                </button>
                                                <button
                                                    className="btn-small btn-approve"
                                                    disabled={processing || chargement}
                                                    onClick={() => onValider(acte)}
                                                >
                                                    <Check size={11} /> {priere ? "Transmettre" : "Valider"}
                                                </button>
                                                <button
                                                    className="btn-small btn-refuse"
                                                    disabled={processing || chargement}
                                                    onClick={() => onRefuser(acte)}
                                                >
                                                    <X size={11} /> Refuser
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>

                {total > 0 && (
                    <nav className="pager" aria-label="Pagination des demandes à valider">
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
        </div>
    );
}
import { useEffect, useState } from "react";
import { router } from "@inertiajs/react";
import {
    Megaphone,
    BookOpen,
    FileText,
    Plus,
    Loader2,
    Eye,
    Search,
    ChevronLeft,
    ChevronRight,
} from "lucide-react";
import { estLienNumerique } from "./FluxUnifieConducteur";
import {
    annGroupeStatut,
    ANN_GROUPES,
} from "../../../Liturgie/components/AnnonceDetailsModal";

const DELAI_RECHERCHE_MS = 400;

/** Libellés + icônes des trois types d'annonces paroissiales du flux. */
const TYPES_ANNONCE = [
    {
        value: "annonce",
        label: "Flash Info",
        icon: Megaphone,
        bg: "#fef3c7",
        color: "#b45309",
    },
    {
        value: "generale",
        label: "Annonce générale",
        icon: FileText,
        bg: "#e0e7ff",
        color: "#3730a3",
    },
    {
        value: "annonce_liturgique",
        label: "Annonce liturgique",
        icon: BookOpen,
        bg: "#dcfce7",
        color: "#15803d",
    },
];

const typeInfo = (type) =>
    TYPES_ANNONCE.find((t) => t.value === type) || {
        label: type || "Annonce",
        icon: Megaphone,
        bg: "#f3f4f6",
        color: "#374151",
    };

/** Formate une date ISO en dd/mm/yyyy, ou « — » si absente. */
const formatDateCourte = (valeur) => {
    if (!valeur) return "—";
    const d = new Date(valeur);
    if (Number.isNaN(d.getTime())) return "—";
    return d.toLocaleDateString("fr-FR", {
        day: "2-digit",
        month: "2-digit",
        year: "numeric",
    });
};

/**
 * Onglet « Annonces » du Conducteur — fusion des anciens onglets
 * « Prières & annonces » et « Flash Info ».
 *
 * Flux serveur « annoncesFlux » : annonces paroissiales strictes
 * (Flash Info, annonce générale, annonce liturgique — hors prières),
 * paginées côté serveur (5 par page, paramètre `annonces_page`), triées
 * de la plus récente à la plus ancienne. Sa barre de filtres dédiée est
 * TOUJOURS affichée, même à 0 résultat.
 */
export default function AnnoncesTab({
    paginator,
    filters = {},
    processing = false,
    onFilter,
    onPage,
    onCreate,
    onDetail,
}) {
    const annonces = paginator?.data ?? [];
    const [recherche, setRecherche] = useState(filters.q || "");
    const [chargement, setChargement] = useState(false);

    // Indicateur de chargement pendant les navigations Inertia (filtres, pages).
    // Avec Inertia v2, router.on() retourne la fonction de désabonnement.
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

    // La recherche serveur est déboucée : on n'interroge qu'après une pause de saisie.
    useEffect(() => {
        if (recherche.trim() === (filters.q || "")) return undefined;
        const minuteur = setTimeout(
            () => onFilter({ q: recherche.trim() }),
            DELAI_RECHERCHE_MS,
        );
        return () => clearTimeout(minuteur);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [recherche]);

    const filtresActifs = Boolean(
        filters.type || filters.statut || filters.q || filters.debut || filters.fin,
    );
    const total = paginator?.total ?? 0;
    const dernierePage = paginator?.last_page ?? 1;
    const liensNumeriques = (paginator?.links || []).filter(estLienNumerique);

    const reinitialiser = () => {
        setRecherche("");
        onFilter({ type: "", statut: "", q: "", debut: "", fin: "" });
    };

    return (
        <div className="soumises-full" style={{ width: "100%" }}>
            <div className="panel flux-panel" style={{ width: "100%" }}>
                {/* Barre de filtres dédiée à l'onglet — TOUJOURS affichée, même à 0 résultat */}
                <div className="uf-filters" aria-label="Filtres des annonces">
                    <select
                        className="uf-select"
                        aria-label="Filtrer par type d'annonce"
                        value={filters.type || ""}
                        onChange={(e) => onFilter({ type: e.target.value })}
                    >
                        <option value="">Tous les types</option>
                        {TYPES_ANNONCE.map((t) => (
                            <option key={t.value} value={t.value}>
                                {t.label}
                            </option>
                        ))}
                    </select>
                    <select
                        className="uf-select"
                        aria-label="Filtrer par statut"
                        value={filters.statut || ""}
                        onChange={(e) => onFilter({ statut: e.target.value })}
                    >
                        <option value="">Tous les statuts</option>
                        {Object.entries(ANN_GROUPES).map(([groupe, config]) => (
                            <option key={groupe} value={groupe}>
                                {config.label}
                            </option>
                        ))}
                    </select>
                    <label className="uf-search">
                        <Search size={14} />
                        <input
                            type="search"
                            placeholder="Référence, titre, contenu…"
                            value={recherche}
                            maxLength={100}
                            onChange={(e) => setRecherche(e.target.value)}
                            aria-label="Rechercher une annonce"
                        />
                    </label>
                    <input
                        type="date"
                        className="uf-select"
                        aria-label="Annonces à partir du"
                        value={filters.debut || ""}
                        onChange={(e) => onFilter({ debut: e.target.value })}
                    />
                    <input
                        type="date"
                        className="uf-select"
                        aria-label="Annonces jusqu'au"
                        value={filters.fin || ""}
                        onChange={(e) => onFilter({ fin: e.target.value })}
                    />
                    {filtresActifs && (
                        <button
                            type="button"
                            className="uf-reset"
                            onClick={reinitialiser}
                        >
                            Réinitialiser les filtres
                        </button>
                    )}
                </div>

                <div className="panel-head">
                    <div>
                        <div className="panel-title">
                            <Megaphone size={16} /> Annonces
                        </div>
                        <div className="panel-subtitle">
                            Flash Info et annonces paroissiales de votre classe —
                            publiées après validation par l'administrateur
                        </div>
                    </div>
                    <div className="panel-actions">
                        <span className="panel-count-badge">{total}</span>
                        {/* Bouton d'action principal de l'onglet : style primaire
                            contrasté (dégradé) pour ne plus passer inaperçu. */}
                        <button
                            type="button"
                            className="btn-annonce-create"
                            onClick={onCreate}
                            disabled={chargement}
                            style={{
                                display: "inline-flex",
                                alignItems: "center",
                                gap: 6,
                                padding: "8px 16px",
                                background: "linear-gradient(90deg, #1E40AF, #5B3FAF)",
                                color: "#fff",
                                border: "none",
                                borderRadius: 8,
                                fontWeight: 700,
                                fontSize: 12.5,
                                cursor: chargement ? "not-allowed" : "pointer",
                                opacity: chargement ? 0.6 : 1,
                                boxShadow: "0 2px 10px rgba(30, 64, 175, 0.35)",
                            }}
                        >
                            <Plus size={13} /> Nouvelle annonce
                        </button>
                    </div>
                </div>

                <div
                    className={`panel-body uf-list ${chargement ? "is-loading" : ""}`}
                    aria-busy={chargement}
                >
                    {chargement && (
                        <div className="uf-loading">
                            <Loader2 size={16} className="spin" /> Chargement…
                        </div>
                    )}
                    {!chargement && annonces.length === 0 && (
                        <div className="empty-state">
                            <Megaphone size={32} />
                            <span>
                                {filtresActifs
                                    ? "Aucune annonce ne correspond à ces filtres."
                                    : "Aucune annonce pour le moment"}
                            </span>
                            {filtresActifs ? (
                                <button
                                    type="button"
                                    className="uf-reset"
                                    onClick={reinitialiser}
                                >
                                    Réinitialiser les filtres
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    className="btn-bulk"
                                    onClick={onCreate}
                                >
                                    <Plus size={12} /> Créer ma première annonce
                                </button>
                            )}
                        </div>
                    )}
                    {annonces.map((acte) => {
                        const t = typeInfo(acte.type_acte);
                        const Icon = t.icon;
                        const groupe = annGroupeStatut(acte.statut || "SOUMISE");
                        const config = ANN_GROUPES[groupe] || ANN_GROUPES.attente;
                        const titre = acte.details?.titre || "(Sans titre)";
                        const contenu = String(acte.details?.contenu || "");
                        const extrait =
                            contenu.length > 160
                                ? `${contenu.slice(0, 160)}…`
                                : contenu;
                        return (
                            <div
                                key={acte.id}
                                className="demande-item"
                                style={{ cursor: "pointer" }}
                                onClick={() => onDetail(acte)}
                            >
                                <span
                                    style={{
                                        display: "inline-flex",
                                        alignItems: "center",
                                        gap: 4,
                                        padding: "2px 8px",
                                        borderRadius: 20,
                                        background: t.bg,
                                        color: t.color,
                                        fontSize: 11,
                                        fontWeight: 700,
                                        marginBottom: 6,
                                    }}
                                >
                                    <Icon size={12} /> {t.label}
                                </span>
                                <div className="demande-info">
                                    <div
                                        className="demande-name"
                                        style={{
                                            display: "flex",
                                            alignItems: "center",
                                            gap: 8,
                                        }}
                                    >
                                        {titre}
                                        <span
                                            style={{
                                                display: "inline-flex",
                                                alignItems: "center",
                                                padding: "2px 8px",
                                                borderRadius: 20,
                                                fontSize: 11,
                                                fontWeight: 700,
                                                background: config.bg,
                                                color: config.color,
                                                border: `1px solid ${config.border || "transparent"}`,
                                            }}
                                        >
                                            {config.label}
                                        </span>
                                    </div>
                                    {extrait && (
                                        <div className="demande-type" style={{ marginTop: 2 }}>
                                            {extrait}
                                        </div>
                                    )}
                                    <div className="demande-type">
                                        Soumis le {formatDateCourte(acte.created_at)}
                                        {acte.membre?.prenom
                                            ? ` · Membre : ${acte.membre.prenom} ${acte.membre.nom}`
                                            : ""}
                                        {acte.date_publication
                                            ? ` · Publié le ${formatDateCourte(acte.date_publication)}`
                                            : ""}
                                        {acte.date_expiration
                                            ? ` · Expire le ${formatDateCourte(acte.date_expiration)}`
                                            : ""}
                                    </div>
                                </div>
                                <div className="demande-meta">
                                    <div
                                        className="item-actions"
                                        onClick={(e) => e.stopPropagation()}
                                    >
                                        {/* Bouton explicite : ouvre la modale
                                            partagée de détails (sans stepline) */}
                                        <button
                                            type="button"
                                            className="btn-small btn-view"
                                            disabled={processing || chargement}
                                            onClick={() => onDetail(acte)}
                                            aria-label={`Voir les détails de « ${titre} »`}
                                        >
                                            <Eye size={11} /> Voir détails
                                        </button>
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>

                {total > 0 && (
                    <nav className="pager" aria-label="Pagination des annonces">
                        <span className="pager-info">
                            {paginator.from ?? 1}–{paginator.to ?? annonces.length} sur{" "}
                            {total} annonce{total > 1 ? "s" : ""}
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
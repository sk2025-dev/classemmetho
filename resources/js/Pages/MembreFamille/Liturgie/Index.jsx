import { useEffect, useState } from "react";
import { Link, router } from "@inertiajs/react";
import { ArrowLeft, Download, Megaphone } from "lucide-react";
import { withBasePath } from "../../../Utils/urlHelper";
import { getRefusalInfo } from "../../Liturgie/helpers/acteTypes";
// Modale de détail d'annonce partagée (Membre Famille & Responsable Famille) :
// 4 statuts réels (En attente / Publiée / Refusée / Archivée), sans stepline.
import AnnonceDetailsModal, { annGroupeStatut, ANN_GROUPES } from "../../Liturgie/components/AnnonceDetailsModal";
// Partials partagés avec la page Liturgie du Responsable Famille (mêmes composants,
// mêmes styles) — seule la base des URLs de fiche change via « ficheBase ».
import UnifiedActesList from "../../ResponsableFamille/Liturgie/partials/UnifiedActesList";
import ActeDetailsModal from "../../ResponsableFamille/Liturgie/partials/ActeDetailsModal";
import { normalizeActes } from "../../ResponsableFamille/Liturgie/partials/acteFormat";
import { unifiedStyles } from "../../ResponsableFamille/Liturgie/partials/unifiedStyles";

/* eslint-disable react-hooks/set-state-in-effect */

/* ── CONSTANTES ── */

// Statuts « aboutis » pour lesquels la fiche PDF est téléchargeable
const VALID = ["VALIDEE", "PUBLIEE", "ARCHIVEE", "CELEBRE", "TERMINE"];

// Types proposes au filtre « Mes actes » : alignés sur TYPES_FILTRABLES du backend
// (les demandes « generale » et « felicitations » ne concernent pas le membre).
const TYPE_OPTIONS_MEMBRE = [
    {
        groupe: "Actes liturgiques",
        options: [
            ["bapteme", "Baptême"],
            ["premiere_communion", "Première communion"],
            ["bapteme_premiere_communion", "Baptême & Première communion"],
            ["confirmation", "Confirmation"],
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
        ],
    },
];

/* ════════ SOUS-COMPOSANTS ════════ */

function Kpi({ tone, tag, value, label, clickable, onClick }) {
    return (
        <div
            className="kpi"
            style={clickable ? { cursor: "pointer" } : {}}
            onClick={clickable ? onClick : undefined}
        >
            <div className={`kpi-bar ${tone}`} />
            <div className="kpi-inner">
                <div className="kpi-top">
                    <span className={`kpi-tag ${tone}`}>{tag}</span>
                </div>
                <div className="kpi-n">{value}</div>
                <div className="kpi-l">{label}</div>
            </div>
        </div>
    );
}

/* ════════ HELPERS ════════ */

function getConducteursList(c, id) {
    if (!id) return [];
    const k = String(id);
    return c?.[k] || c?.[id] || [];
}

function contactConducteur(c) {
    const t = String(c.telephone || "").replace(/\D/g, "");
    if (t) {
        window.location.href = `tel:${t}`;
        return;
    }
    if (c.email) window.location.href = `mailto:${c.email}`;
}

/* ════════════════════════════════════════
   COMPOSANT PRINCIPAL — page en LECTURE SEULE.
   Le membre suit ses actes et ses annonces ; toutes les créations sont
   portées par le Responsable Famille et les Conducteurs.
════════════════════════════════════════ */
export default function Index({
    unifiedActes,
    actesStats = {},
    filters = {},
    mesAnnonces = {},
    annoncesFilters = {},
    familyMembers = [],
    conducteurs = {},
}) {
    /* ── Flux unifié « Mes actes » : page paginée (5/page), filtres serveur ── */
    const actes = unifiedActes?.data ?? [];
    const [localActes, setLocalActes] = useState(() => normalizeActes(actes));
    useEffect(() => {
        setLocalActes(normalizeActes(actes));
        // « actes » dérive de « unifiedActes » : la dépendance suffisante est unifiedActes
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [unifiedActes]);

    /* ── état actes ── */
    const [selectedActe, setSelectedActe] = useState(null);
    const [previewActe, setPreviewActe] = useState(null);

    /* ── état annonces ── */
    // « Mes annonces » : pagination et filtres pilotés par le serveur.
    // mesAnnonces est un paginator Laravel (5/page) et annoncesFilters reflète
    // la query string (ann_q / ann_statut), indépendamment du flux « Mes actes ».
    const annonces = mesAnnonces?.data ?? [];
    const annoncesTotal = mesAnnonces?.total ?? 0;
    const [selectedAnnonce, setSelectedAnnonce] = useState(null);
    const [annSearch, setAnnSearch] = useState(annoncesFilters.ann_q ?? "");
    const annStatut = annoncesFilters.ann_statut ?? "";
    const annFiltresActifs = Boolean(annoncesFilters.ann_q || annStatut);

    /* ── onglet actif ── */
    const [activeTab, setActiveTab] = useState("actes");

    /* ── modale contact conducteurs ── */
    const [contactConducteurs, setContact] = useState(null);

    /* ── toast ── */
    const [toast, setToast] = useState(null);

    /* ── Filtres serveur du flux unifié : la query string pilote le rechargement ──
          Inertia. NB : Ziggy n'est pas amorcé dans le layout Blade (aucune directive
          @routes), donc window.route n'existe pas — on construit l'URL directement. ── */
    const APPLY_FILTER = { preserveScroll: true, preserveState: true };
    const applyServerFilter = (patch = {}) => {
        // UnifiedActesList envoie la clé « type » ; la query string attend « filtre_type »
        const { type, ...reste } = patch;
        const next = {
            filtre_type: filters.type || "",
            statut: filters.statut || "",
            q: filters.q || "",
            ...(type !== undefined ? { filtre_type: type } : {}),
            ...reste,
        };
        const query = {};
        if (next.filtre_type) query.filtre_type = next.filtre_type;
        if (next.statut) query.statut = next.statut;
        if (next.q) query.q = next.q;
        router.get(withBasePath("", "/membre-famille/liturgie"), query, APPLY_FILTER);
    };

    /* ── Filtres dédiés à l'onglet « Mes annonces » : ann_q / ann_statut via la
          query string. Les filtres du flux « Mes actes » sont préservés. ── */
    const goToAnnonce = (page, annQ = annoncesFilters.ann_q ?? "", annStat = annStatut) => {
        const query = {
            ...(filters.type ? { filtre_type: filters.type } : {}),
            ...(filters.statut ? { statut: filters.statut } : {}),
            ...(filters.q ? { q: filters.q } : {}),
            ...(annQ ? { ann_q: annQ } : {}),
            ...(annStat ? { ann_statut: annStat } : {}),
        };
        // Sans page explicite, « annonces_page » est omis : retour à la page 1
        if (page) query.annonces_page = page;
        router.get(withBasePath("", "/membre-famille/liturgie"), query, APPLY_FILTER);
    };

    // Recherche texte : debounce 400 ms pour ne pas spammer le serveur à chaque frappe
    useEffect(() => {
        if ((annoncesFilters.ann_q ?? "") === annSearch) return;
        const timer = setTimeout(() => goToAnnonce(null, annSearch), 400);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [annSearch]);

    // Bascule d'un filtre statut via les cartes KPI (re-clic = retrait du filtre)
    const toggleStatutFilter = (categorie) =>
        applyServerFilter({ statut: filters.statut === categorie ? "" : categorie });

    /* ── computed ── */
    const member = Array.isArray(familyMembers) ? familyMembers[0] : null;
    const memberName = member ? `${member.prenom ?? ""} ${member.nom ?? ""}`.trim() : "";
    const classeName = member?.classe?.nom || null;

    // KPIs calculés côté serveur (compterParCategorie sur les actes du membre)
    const kpisActes = {
        en_cours: actesStats.en_cours ?? 0,
        succes: actesStats.succes ?? 0,
        echec: actesStats.echec ?? 0,
        total: actesStats.total ?? 0,
    };

    // Navigation vers une page de la pagination Laravel du flux « Mes actes »
    const goToActePage = (url) => url && router.get(url, APPLY_FILTER);

    const notify = (msg, type = "success") => {
        setToast({ msg, type });
        setTimeout(() => setToast(null), 3500);
    };

    // Ouvre la modale de contact des conducteurs de la classe du membre
    const openContact = () => {
        const classeId = member?.classe_id || member?.classe?.id || null;
        const list = getConducteursList(conducteurs, classeId) || [];
        if (!list.length) {
            notify("Aucun conducteur trouvé pour votre classe.", "error");
            return;
        }
        setContact(list);
    };

    /* ════════════════════════ RENDER ════════════════════════ */
    return (
        <div className="rf-page">
            <style>{styles}{unifiedStyles}</style>
            <div className="rf-wrap">
                {/* ── BARRE ACTIONS ── */}
                <div className="rf-actions">
                    <Link href={withBasePath("", "/membre-famille/dashboard")} className="btn-ghost">
                        <ArrowLeft size={16} /> Retour
                    </Link>
                    <button type="button" className="btn-terra" onClick={openContact}>
                        Contacter conducteurs
                    </button>
                </div>

                {/* ── WELCOME ── */}
                <div className="welcome">
                    <div className="welcome-text">
                        <div className="welcome-title">
                            Bonjour, <span>{memberName || "bienvenue"}</span>
                        </div>
                        <div className="welcome-sub">
                            Suivi de vos actes liturgiques et de vos annonces —
                            {" "}{kpisActes.en_cours} demande(s) en cours · {kpisActes.succes} acte(s) abouti(s)
                            · Certificats disponibles au téléchargement
                        </div>
                    </div>
                    <div className="chips">
                        <span className="chip chip-terra">{kpisActes.en_cours} en cours</span>
                        <span className="chip chip-sage">{kpisActes.succes} succès</span>
                        {classeName && <span className="chip chip-amber">{classeName}</span>}
                    </div>
                </div>

                {/* ── KPI ── */}
                <div className="kpi-row">
                    <Kpi
                        tone="amber"
                        tag="En cours"
                        value={kpisActes.en_cours}
                        label={`Dossiers en traitement · sur ${kpisActes.total} demandes`}
                        clickable
                        onClick={() => { setActiveTab("actes"); toggleStatutFilter("en_cours"); }}
                    />
                    <Kpi
                        tone="sage"
                        tag="Succès"
                        value={kpisActes.succes}
                        label={`Validés, publiés ou célébrés · sur ${kpisActes.total}`}
                        clickable
                        onClick={() => { setActiveTab("actes"); toggleStatutFilter("succes"); }}
                    />
                    <Kpi
                        tone="red"
                        tag="Échec"
                        value={kpisActes.echec}
                        label={`Refusés ou annulés · sur ${kpisActes.total}`}
                        clickable
                        onClick={() => { setActiveTab("actes"); toggleStatutFilter("echec"); }}
                    />
                    <Kpi
                        tone="violet"
                        tag="Mes annonces"
                        value={annonces.length}
                        label="Annonces qui vous concernent"
                        clickable
                        onClick={() => setActiveTab("annonces")}
                    />
                </div>

                {/* ── ONGLETS PRINCIPAUX ── */}
                <div className="tabs-tools">
                    <div className="main-tabs">
                        <button
                            className={`mtab ${activeTab === "actes" ? "active" : ""}`}
                            onClick={() => setActiveTab("actes")}
                        >
                            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            Mes actes
                            {kpisActes.en_cours > 0 && (
                                <span className="tbadge tbadge-terra">{kpisActes.en_cours}</span>
                            )}
                        </button>
                        <button
                            className={`mtab mtab-ann ${activeTab === "annonces" ? "active" : ""}`}
                            onClick={() => setActiveTab("annonces")}
                        >
                            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                <path strokeLinecap="round" strokeLinejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                            </svg>
                            Mes annonces
                            {annonces.length > 0 && (
                                <span className="tbadge tbadge-violet">{annonces.length}</span>
                            )}
                        </button>
                    </div>
                </div>

                {/* ══════════ ONGLET MES ACTES ══════════ */}
                {activeTab === "actes" && (
                    <div className="grid-main">
                        <div>
                            <section className="panel">
                                <div className="panel-head">
                                    <div>
                                        <div className="ph-title">Mes demandes d'actes</div>
                                        <div className="ph-sub">
                                            Suivi en temps réel de chaque étape — les demandes sont
                                            soumises par votre Responsable Famille ou votre conducteur
                                        </div>
                                    </div>
                                </div>

                                {/* Flux unifié : filtres serveur + cartes + pagination Laravel (5/page) */}
                                <UnifiedActesList
                                    paginator={unifiedActes}
                                    actes={localActes}
                                    filters={filters}
                                    familyMembers={familyMembers}
                                    chargement={false}
                                    onFilter={applyServerFilter}
                                    onPage={goToActePage}
                                    onDetails={setSelectedActe}
                                    onPreview={setPreviewActe}
                                    typeOptions={TYPE_OPTIONS_MEMBRE}
                                    ficheBase="/membre-famille"
                                />
                            </section>
                        </div>

                        {/* COLONNE DROITE — guide de lecture seule (aucune création côté membre) */}
                        <aside className="right-col">
                            <section className="guide-card">
                                <div className="guide-title">Comment ça marche ?</div>
                                {[
                                    {
                                        n: "g-n1",
                                        t: "Une demande est soumise",
                                        s: "Votre Responsable Famille ou votre conducteur enregistre la demande d'acte.",
                                    },
                                    {
                                        n: "g-n2",
                                        t: "Le conducteur analyse",
                                        s: "Le conducteur vérifie le dossier puis le transmet.",
                                    },
                                    {
                                        n: "g-n3",
                                        t: "Le pasteur valide",
                                        s: "Validation pastorale finale ou refus motivé.",
                                    },
                                    {
                                        n: "g-n4",
                                        t: "Document PDF disponible",
                                        s: "Certificat pour baptême/mariage, fiche pour naissance/décès.",
                                    },
                                ].map((s, i) => (
                                    <div key={i} className="g-step">
                                        <span className={`g-num ${s.n}`}>{i + 1}</span>
                                        <div>
                                            <div className="g-step-title">{s.t}</div>
                                            <div className="g-step-sub">{s.s}</div>
                                        </div>
                                    </div>
                                ))}
                            </section>

                            <section className="panel">
                                <div className="panel-head">
                                    <div>
                                        <div className="ph-title">Vos conducteurs</div>
                                        <div className="ph-sub">
                                            {classeName ? `Classe ${classeName}` : "Conducteurs de votre classe"}
                                        </div>
                                    </div>
                                </div>
                                {(() => {
                                    const classeId = member?.classe_id || member?.classe?.id || null;
                                    const list = getConducteursList(conducteurs, classeId) || [];
                                    if (!list.length) {
                                        return <div className="empty">Aucun conducteur assigné à votre classe.</div>;
                                    }
                                    return list.map((c) => (
                                        <div key={c.id} className="mbr">
                                            <div className="mbr-av">
                                                {`${c.prenom ?? ""}`.charAt(0)}{`${c.nom ?? ""}`.charAt(0)}
                                            </div>
                                            <div>
                                                <div className="mbr-name">{c.prenom} {c.nom}</div>
                                                <div className="mbr-role">Conducteur · Classe</div>
                                            </div>
                                            <button
                                                type="button"
                                                className="btn-contact-mini"
                                                onClick={() => contactConducteur(c)}
                                            >
                                                Contacter
                                            </button>
                                        </div>
                                    ));
                                })()}
                            </section>
                        </aside>
                    </div>
                )}

                {/* ══════════ ONGLET MES ANNONCES ══════════ */}
                {activeTab === "annonces" && (
                    <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
                        {/* Header */}
                        <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", flexWrap: "wrap", gap: 12 }}>
                            <div style={{ display: "flex", alignItems: "center", gap: 8 }}>
                                <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="#f59e0b" strokeWidth="2.5"><path strokeLinecap="round" strokeLinejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                <span style={{ fontSize: 16, fontWeight: 800, color: "#fff" }}>Mes annonces</span>
                                <span style={{ fontSize: 13, color: "rgba(255,255,255,0.6)", fontWeight: 500 }}>({annoncesTotal})</span>
                            </div>
                        </div>

                        {/* Barre de filtres exclusivement dédiée à « Mes annonces » :
                            recherche (debounce 400 ms) et statut envoyés au serveur
                            via la query string (ann_q / ann_statut).
                            TOUJOURS affichée tant que l'onglet est actif — même quand
                            0 résultat ne correspond au filtre, pour pouvoir en repartir. */}
                        <div style={{ display: "flex", alignItems: "center", flexWrap: "wrap", gap: 10 }}>
                                <input
                                    type="text"
                                    value={annSearch}
                                    onChange={(e) => setAnnSearch(e.target.value)}
                                    placeholder="Rechercher une annonce (titre, contenu, référence)…"
                                    maxLength={100}
                                    aria-label="Rechercher dans mes annonces"
                                    style={{ flex: "1 1 240px", padding: "8px 12px", borderRadius: 8, border: "1px solid #e5e7eb", fontSize: 13, color: "#111827", background: "#fff", outline: "none" }}
                                />
                                <select
                                    value={annStatut}
                                    onChange={(e) => goToAnnonce(null, annSearch, e.target.value)}
                                    aria-label="Filtrer mes annonces par statut"
                                    style={{ padding: "8px 12px", borderRadius: 8, border: "1px solid #e5e7eb", fontSize: 13, fontWeight: 600, color: "#374151", background: "#fff", cursor: "pointer" }}
                                >
                                    <option value="">Tous les statuts</option>
                                    <option value="attente">En attente</option>
                                    <option value="publiee">Publiée</option>
                                    <option value="refusee">Refusée</option>
                                    <option value="archivee">Archivée</option>
                                </select>
                                {annFiltresActifs && (
                                    <button
                                        type="button"
                                        onClick={() => { setAnnSearch(""); goToAnnonce(null, "", ""); }}
                                        style={{ padding: "8px 12px", borderRadius: 8, border: "1px solid #e5e7eb", background: "#fff", fontSize: 12, fontWeight: 600, color: "#6b7280", cursor: "pointer" }}
                                    >Réinitialiser</button>
                                )}
                            {annoncesTotal > annonces.length && (
                                <span style={{ fontSize: 12, color: "#9ca3af" }}>
                                    Page {mesAnnonces?.current_page ?? 1} / {mesAnnonces?.last_page ?? 1} · {annoncesTotal} annonce(s)
                                </span>
                            )}
                        </div>

                        {/* Liste */}
                        {annonces.length === 0 ? (
                            <div style={{ textAlign: "center", padding: "48px 24px", background: "#fff", borderRadius: 12, border: "1px solid #e5e7eb", boxShadow: "0 1px 4px rgba(15,23,42,0.06)" }}>
                                <div style={{ marginBottom: 12, display: "flex", justifyContent: "center" }}>
                                    <Megaphone size={36} color="#3b82f6" />
                                </div>
                                {!annFiltresActifs ? (
                                    <>
                                        <div style={{ fontSize: 15, fontWeight: 700, color: "#111827", marginBottom: 6 }}>Aucune annonce ne vous concerne</div>
                                        <div style={{ fontSize: 13, color: "#6b7280" }}>
                                            Les annonces soumises en votre nom ou vous concernant apparaîtront ici avec leur avancement.
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <div style={{ fontSize: 15, fontWeight: 700, color: "#111827", marginBottom: 6 }}>Aucune annonce ne correspond à vos filtres</div>
                                        <div style={{ fontSize: 13, color: "#6b7280", marginBottom: 14 }}>Modifiez la recherche ou le statut, ou réinitialisez les filtres.</div>
                                        <button
                                            type="button"
                                            onClick={() => { setAnnSearch(""); goToAnnonce(null, "", ""); }}
                                            style={{ padding: "8px 16px", borderRadius: 8, border: "1px solid #e5e7eb", background: "#fff", fontSize: 13, fontWeight: 600, color: "#374151", cursor: "pointer" }}
                                        >Réinitialiser les filtres</button>
                                    </>
                                )}
                            </div>
                        ) : (() => {
                            const currentAnnPage = mesAnnonces?.current_page ?? 1;
                            const lastAnnPage = mesAnnonces?.last_page ?? 1;
                            return (
                                <div style={{ display: "flex", flexDirection: "column", gap: 10 }}>
                                    {annonces.map((ann) => {
                                        const titre = ann.details?.titre || "(Sans titre)";
                                        const contenu = ann.details?.contenu || "";
                                        const statut = ann.statut || "SOUMISE";
                                        const isExpired = ann.date_expiration && new Date(ann.date_expiration) < new Date();

                                        const fmtDate = (val) => {
                                            if (!val) return null;
                                            const d = new Date(val);
                                            return isNaN(d.getTime())
                                                ? null
                                                : d.toLocaleDateString("fr-FR", { day: "numeric", month: "short", year: "numeric" }) +
                                                  " à " +
                                                  d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });
                                        };

                                        // Statut réel résolu via le regroupement : plus jamais de
                                        // valeur brute affichée telle quelle (ex. « TRANSMISE_AU_PASTEUR »)
                                        const groupeStatut = annGroupeStatut(statut);
                                        const cfg = ANN_GROUPES[groupeStatut];

                                        return (
                                            <div
                                                key={ann.id}
                                                onClick={() => setSelectedAnnonce(ann)}
                                                role="button"
                                                tabIndex={0}
                                                onKeyDown={(e) => { if (e.key === "Enter" || e.key === " ") setSelectedAnnonce(ann); }}
                                                style={{
                                                    background: "#fff",
                                                    borderRadius: 12,
                                                    border: `1px solid ${groupeStatut === "publiee" ? "#bbf7d0" : "#e5e7eb"}`,
                                                    boxShadow: "0 1px 4px rgba(15,23,42,0.07)",
                                                    padding: "16px 20px",
                                                    display: "flex",
                                                    flexDirection: "column",
                                                    gap: 8,
                                                    opacity: isExpired ? 0.6 : 1,
                                                    cursor: "pointer",
                                                }}
                                            >
                                                {/* Titre + statut */}
                                                <div style={{ display: "flex", alignItems: "flex-start", justifyContent: "space-between", gap: 12 }}>
                                                    <div style={{ display: "flex", alignItems: "center", gap: 8, minWidth: 0 }}>
                                                        <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="#3b82f6" strokeWidth="2.5" style={{ flexShrink: 0 }}><path strokeLinecap="round" strokeLinejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                                        <span style={{ fontWeight: 700, fontSize: 14, color: "#111827", overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" }}>{titre}</span>
                                                        {isExpired && <span style={{ fontSize: 10, fontWeight: 700, padding: "2px 7px", borderRadius: 20, background: "#fff7ed", color: "#c2410c", border: "1px solid #fed7aa", flexShrink: 0 }}>Expiré</span>}
                                                    </div>
                                                    <span style={{ flexShrink: 0, padding: "3px 10px", borderRadius: 20, fontSize: 11, fontWeight: 700, background: cfg.bg, color: cfg.color, border: `1px solid ${cfg.border}` }}>
                                                        {cfg.label}
                                                    </span>
                                                </div>

                                                {/* Contenu */}
                                                {contenu && (
                                                    <p style={{ fontSize: 13, color: "#374151", lineHeight: 1.6, margin: 0, overflow: "hidden", display: "-webkit-box", WebkitLineClamp: 2, WebkitBoxOrient: "vertical" }}>
                                                        {contenu}
                                                    </p>
                                                )}

                                                {/* Motif de refus pour toute annonce refusée
                                                    (conducteur, bureau, pasteur ou admin) */}
                                                {groupeStatut === "refusee" && (
                                                    <div style={{ background: "#fef2f2", border: "1px solid #fecaca", borderRadius: 8, padding: "8px 12px", marginTop: 8, fontSize: 12, color: "#991b1b", display: "flex", alignItems: "flex-start", gap: 8 }}>
                                                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="#dc2626" strokeWidth="2" style={{ flexShrink: 0, marginTop: 1 }}>
                                                            <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        </svg>
                                                        <div style={{ flex: 1 }}>
                                                            <span style={{ fontWeight: 700, color: "#dc2626" }}>Annonce refusée</span>{" "}
                                                            <span style={{ color: "#991b1b" }}>
                                                                {(() => {
                                                                    const refusalInfo = getRefusalInfo(ann);
                                                                    if (!refusalInfo.isRefused) return "";
                                                                    return `Par ${refusalInfo.refusePar || "inconnu"} : ${refusalInfo.motif || "—"}`;
                                                                })()}
                                                            </span>
                                                        </div>
                                                    </div>
                                                )}

                                                {/* Footer méta */}
                                                <div style={{ display: "flex", flexWrap: "wrap", alignItems: "center", gap: "6px 16px", fontSize: 12, color: "#9ca3af", borderTop: "1px solid #f3f4f6", paddingTop: 8, marginTop: 2 }}>
                                                    {fmtDate(groupeStatut === "publiee" ? ann.date_publication : ann.created_at) && (
                                                        <span style={{ display: "flex", alignItems: "center", gap: 4 }}>
                                                            <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2"><rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" /></svg>
                                                            {groupeStatut === "publiee" ? "Publiée le " : "Soumise le "}{fmtDate(groupeStatut === "publiee" ? ann.date_publication : ann.created_at)}
                                                        </span>
                                                    )}
                                                    {ann.date_expiration && (
                                                        <span style={{ display: "flex", alignItems: "center", gap: 4, color: isExpired ? "#f97316" : "#9ca3af" }}>
                                                            <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2"><circle cx="12" cy="12" r="10" /><path d="M12 6v6l4 2" /></svg>
                                                            Expire le {new Date(ann.date_expiration).toLocaleDateString("fr-FR", { day: "numeric", month: "short", year: "numeric" })}
                                                        </span>
                                                    )}
                                                    {ann.reference && (
                                                        <span style={{ color: "#d1d5db" }}>Réf. {ann.reference}</span>
                                                    )}
                                                    <span style={{ marginLeft: "auto", fontSize: 11, fontWeight: 700, color: "#5B3FAF" }}>Voir le détail →</span>
                                                </div>
                                            </div>
                                        );
                                    })}
                                    {lastAnnPage > 1 && (
                                        <div style={{ display: "flex", alignItems: "center", justifyContent: "center", gap: 6, paddingTop: 8 }}>
                                            <button
                                                type="button"
                                                onClick={() => goToAnnonce(currentAnnPage - 1)}
                                                disabled={currentAnnPage <= 1}
                                                style={{ padding: "6px 14px", borderRadius: 8, background: "#fff", border: "1px solid #e5e7eb", fontSize: 13, fontWeight: 600, color: "#374151", cursor: currentAnnPage <= 1 ? "not-allowed" : "pointer", opacity: currentAnnPage <= 1 ? 0.4 : 1 }}
                                            >← Précédent</button>
                                            {Array.from({ length: lastAnnPage }, (_, i) => i + 1).map((n) => (
                                                <button
                                                    key={n}
                                                    type="button"
                                                    onClick={() => goToAnnonce(n)}
                                                    style={{ padding: "6px 12px", borderRadius: 8, fontSize: 13, fontWeight: 700, border: "1px solid", background: currentAnnPage === n ? "#2563eb" : "#fff", color: currentAnnPage === n ? "#fff" : "#374151", borderColor: currentAnnPage === n ? "#2563eb" : "#e5e7eb", cursor: "pointer" }}
                                                >{n}</button>
                                            ))}
                                            <button
                                                type="button"
                                                onClick={() => goToAnnonce(currentAnnPage + 1)}
                                                disabled={currentAnnPage >= lastAnnPage}
                                                style={{ padding: "6px 14px", borderRadius: 8, background: "#fff", border: "1px solid #e5e7eb", fontSize: 13, fontWeight: 600, color: "#374151", cursor: currentAnnPage >= lastAnnPage ? "not-allowed" : "pointer", opacity: currentAnnPage >= lastAnnPage ? 0.4 : 1 }}
                                            >Suivant →</button>
                                        </div>
                                    )}
                                </div>
                            );
                        })()}
                    </div>
                )}

                {/* ── MODAL DÉTAIL ACTE (flux unifié) ── */}
                {selectedActe && (
                    <ActeDetailsModal
                        acte={selectedActe}
                        onClose={() => setSelectedActe(null)}
                        onPreview={setPreviewActe}
                        ficheBase="/membre-famille"
                        // Les pièces jointes ne sont transmises que si le
                        // contrôleur les autorise (SacrementAccess::reads côté
                        // serveur) : l'affichage est donc sécurisé en amont.
                        canViewPieces={true}
                        canViewHistorique={false}
                    />
                )}

                {/* ── APERÇU DOCUMENT (PDF) ── */}
                {previewActe && (
                    <div className="modal-overlay" onClick={() => setPreviewActe(null)}>
                        <div className="modal modal-pdf-preview" onClick={(e) => e.stopPropagation()}>
                            <div className="modal-head">
                                <div>
                                    <div className="modal-title">Aperçu du document</div>
                                    <div className="modal-sub">
                                        {previewActe.membre?.prenom} {previewActe.membre?.nom}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    className="modal-close"
                                    onClick={() => setPreviewActe(null)}
                                    aria-label="Fermer"
                                >
                                    ×
                                </button>
                            </div>
                            <div className="modal-body" style={{ padding: 0 }}>
                                <iframe
                                    title="Aperçu du document"
                                    src={withBasePath("", `/membre-famille/liturgie/${previewActe.id}/certificat?preview=1`)}
                                    style={{ width: "100%", height: "70vh", border: "none" }}
                                />
                            </div>
                            <div className="modal-foot">
                                <button type="button" className="btn-mghost" onClick={() => setPreviewActe(null)}>
                                    Fermer
                                </button>
                                <button
                                    type="button"
                                    className="btn-msubmit"
                                    onClick={() =>
                                        window.open(
                                            withBasePath("", `/membre-famille/liturgie/${previewActe.id}/certificat`),
                                            "_blank",
                                        )
                                    }
                                >
                                    <Download size={14} /> Télécharger
                                </button>
                            </div>
                        </div>
                    </div>
                )}

                {/* ── MODAL DÉTAIL ANNONCE (composant partagé, sans stepline) ── */}
                {selectedAnnonce && (
                    <AnnonceDetailsModal
                        annonce={selectedAnnonce}
                        onClose={() => setSelectedAnnonce(null)}
                        ficheUrl={
                            VALID.includes(selectedAnnonce.statut)
                                ? withBasePath("", `/membre-famille/annonces/${selectedAnnonce.id}/fiche`)
                                : null
                        }
                    />
                )}

                {/* ── MODAL CONTACT CONDUCTEUR ── */}
                {contactConducteurs && (
                    <div className="modal-overlay" onClick={() => setContact(null)}>
                        <div className="modal rf-contact-modal" onClick={(e) => e.stopPropagation()}>
                            <div className="modal-head">
                                <div>
                                    <div className="modal-title">Contacter le(s) conducteur(s)</div>
                                    <div className="modal-sub">Classe concernée</div>
                                </div>
                                <button
                                    type="button"
                                    className="modal-close"
                                    onClick={() => setContact(null)}
                                >
                                    ×
                                </button>
                            </div>
                            <div className="modal-body">
                                {contactConducteurs.map((c) => (
                                    <div key={c.id} className="contact-row">
                                        <div>
                                            <div className="contact-name">
                                                {c.prenom} {c.nom}
                                            </div>
                                            <div className="contact-sub">
                                                {c.telephone || "Tél. non renseigné"} · {c.email || "Email non renseigné"}
                                            </div>
                                        </div>
                                        <div className="contact-actions">
                                            {c.telephone && (
                                                <button
                                                    type="button"
                                                    className="btn-contact-mini"
                                                    onClick={() => contactConducteur(c)}
                                                >
                                                    Appeler
                                                </button>
                                            )}
                                            {c.email && (
                                                <button
                                                    type="button"
                                                    className="btn-contact-mini"
                                                    onClick={() => contactConducteur({ email: c.email })}
                                                >
                                                    Email
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                )}

                {/* ── TOAST ── */}
                {toast && (
                    <div className={`rf-toast ${toast.type === "error" ? "rf-toast-err" : ""}`}>
                        {toast.msg}
                    </div>
                )}
            </div>
        </div>
    );
}

/* ════════ STYLES ════════ */
const styles = `
*{box-sizing:border-box}
.rf-page{min-height:100vh;background:linear-gradient(135deg,#6B46C1 0%,#1E40AF 52%,#B6C01A 100%);color:#1E1B16}
.rf-page::before{content:"";position:fixed;inset:0;background-image:radial-gradient(circle,rgba(255,255,255,.14) 1px,transparent 1px);background-size:28px 28px;pointer-events:none}
.rf-wrap{position:relative;z-index:1;margin:0 auto;padding:26px}

/* ── actions ── */
.rf-actions{display:flex;justify-content:space-between;gap:10px;margin-bottom:18px;align-items:center}
.btn-ghost,.btn-terra{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:9px;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer;border:none}
.btn-ghost{background:rgba(255,255,255,.9);color:#334155;border:1px solid rgba(255,255,255,.7)}
.btn-terra{background:#C06040;color:#fff}

/* ── welcome ── */
.welcome{display:flex;align-items:center;gap:20px;background:rgba(255,255,255,.95);border:1px solid rgba(255,255,255,.72);border-radius:14px;padding:22px 26px;margin-bottom:26px;box-shadow:0 12px 30px rgba(15,23,42,.18);backdrop-filter:blur(8px)}
.welcome-text{flex:1}.welcome-title{font-size:22px;font-weight:700}.welcome-title span{color:#C06040}
.welcome-sub{font-size:13px;color:#9C9484;margin-top:4px}
.chips{display:flex;gap:8px;flex-wrap:wrap}
.chip{display:inline-flex;align-items:center;padding:6px 12px;border-radius:20px;font-size:11px;font-weight:700;transition:all .2s}
.chip-terra{background:rgba(192,96,64,.08);color:#C06040;border:1px solid rgba(192,96,64,.2)}
.chip-sage{background:rgba(74,124,94,.08);color:#4A7C5E;border:1px solid rgba(74,124,94,.2)}
.chip-amber{background:rgba(184,122,32,.08);color:#B87A20;border:1px solid rgba(184,122,32,.22)}
.chip-violet{background:rgba(91,63,175,.08);color:#5B3FAF;border:1px solid rgba(91,63,175,.2)}

/* ── kpi ── */
.kpi-row{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px}
.kpi{background:rgba(255,255,255,.92);border:1px solid rgba(255,255,255,.7);border-radius:12px;padding:18px;position:relative;overflow:hidden;box-shadow:0 10px 25px rgba(15,23,42,.16);backdrop-filter:blur(8px);transition:transform .2s,box-shadow .2s}
.kpi:hover{transform:translateY(-2px)}
.kpi-bar{position:absolute;left:0;top:0;bottom:0;width:4px}
.kpi-bar.terra{background:#C06040}.kpi-bar.amber{background:#B87A20}.kpi-bar.sage{background:#4A7C5E}.kpi-bar.sky{background:#3A7CA8}.kpi-bar.violet{background:#5B3FAF}.kpi-bar.red{background:#B03A2E}
.kpi-inner{padding-left:12px}.kpi-top{display:flex;justify-content:flex-end;margin-bottom:8px}
.kpi-tag{font-size:10px;font-weight:700;padding:2px 8px;border-radius:4px}
.kpi-tag.terra{background:rgba(192,96,64,.08);color:#C06040}.kpi-tag.amber{background:rgba(184,122,32,.08);color:#B87A20}.kpi-tag.sage{background:rgba(74,124,94,.08);color:#4A7C5E}.kpi-tag.sky{background:rgba(58,124,168,.08);color:#3A7CA8}.kpi-tag.violet{background:rgba(91,63,175,.08);color:#5B3FAF}.kpi-tag.red{background:rgba(176,58,46,.08);color:#B03A2E}
.kpi-n{font-size:36px;font-weight:800;line-height:1}.kpi-l{font-size:12px;color:#9C9484;margin-top:4px}

/* ── tabs ── */
.tabs-tools{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap;margin-bottom:20px}
.main-tabs{display:flex;gap:3px;background:rgba(255,255,255,.85);border:1px solid rgba(255,255,255,.7);border-radius:11px;padding:4px;width:fit-content;backdrop-filter:blur(10px)}
.mtab{display:inline-flex;align-items:center;gap:7px;padding:9px 22px;border-radius:8px;font-size:13px;font-weight:600;color:#5C5748;background:none;border:none;cursor:pointer;transition:all .2s;white-space:nowrap}
.mtab:hover{background:rgba(255,255,255,.6);color:#1E1B16}.mtab.active{background:#fff;color:#1E1B16;box-shadow:0 1px 6px rgba(0,0,0,.1)}
.mtab-ann.active{color:#5B3FAF}
.tbadge{font-size:10px;padding:2px 7px;border-radius:10px;font-weight:800}
.tbadge-terra{background:rgba(192,96,64,.12);color:#C06040}.tbadge-violet{background:rgba(91,63,175,.1);color:#5B3FAF}.tbadge-sage{background:rgba(74,124,94,.1);color:#4A7C5E}

/* ── grids ── */
.grid-main{display:grid;grid-template-columns:1fr 308px;gap:20px}
.right-col{display:flex;flex-direction:column;gap:16px}

/* ── panels ── */
.panel{background:rgba(255,255,255,.95);border:1px solid rgba(255,255,255,.74);border-radius:14px;overflow:hidden;box-shadow:0 12px 28px rgba(15,23,42,.16);margin-bottom:18px;backdrop-filter:blur(8px)}
.panel-head{padding:17px 22px;border-bottom:1px solid #E8E4DC;display:flex;justify-content:space-between;align-items:center}
.ph-title{font-size:16px;font-weight:700;display:flex;align-items:center}.ph-sub{font-size:11px;color:#9C9484}
.empty{padding:22px;color:#9C9484;font-size:13px}

/* ── membres / conducteurs ── */
.mbr{display:flex;align-items:center;gap:12px;padding:12px 22px;border-bottom:1px solid #E8E4DC}.mbr:last-child{border-bottom:none}
.mbr-av{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;color:#fff;background:#C06040}
.mbr-name{font-size:13px;font-weight:700}.mbr-role{font-size:10.5px;color:#9C9484;margin-top:2px}

/* ── guide ── */
.guide-card{background:rgba(255,255,255,.95);border:1px solid rgba(255,255,255,.74);border-radius:14px;padding:18px 22px;box-shadow:0 12px 28px rgba(15,23,42,.16);backdrop-filter:blur(8px)}
.guide-title{font-size:14px;font-weight:700;margin-bottom:14px}
.g-step{display:flex;gap:11px;align-items:flex-start;margin-bottom:12px}.g-step:last-child{margin-bottom:0}
.g-num{width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;flex-shrink:0;margin-top:1px}
.g-n1{background:rgba(184,122,32,.08);color:#B87A20;border:1px solid rgba(184,122,32,.22)}.g-n2{background:rgba(58,124,168,.08);color:#3A7CA8;border:1px solid rgba(58,124,168,.2)}.g-n3{background:rgba(124,111,205,.08);color:#7C6FCD;border:1px solid rgba(124,111,205,.22)}.g-n4{background:rgba(74,124,94,.08);color:#4A7C5E;border:1px solid rgba(74,124,94,.2)}
.g-step-title{font-size:12px;font-weight:700}.g-step-sub{font-size:11px;color:#9C9484;line-height:1.5}

/* ── actions actes ── */
.d-actions{display:flex;gap:8px;margin-top:11px;flex-wrap:wrap}
.btn-see,.btn-pdf{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-size:11.5px;font-weight:700;cursor:pointer}
.btn-see{background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748}.btn-pdf{background:#C06040;border:none;color:#fff}
.btn-pdf:disabled,.btn-disabled{opacity:.55;cursor:not-allowed;filter:grayscale(.15)}

/* MODAL DÉTAIL ANNONCE (classes utilisées par la modale partagée AnnonceDetailsModal) */
.ann-detail-modal{max-width:520px}
.ann-detail-preview{background:rgba(91,63,175,.04);border:1px solid rgba(91,63,175,.12);border-radius:10px;padding:12px 16px;margin-bottom:4px}
.ann-detail-msg{background:#F5F4F0;border:1px solid #E8E4DC;border-left:3px solid #5B3FAF;border-radius:8px;padding:14px;font-size:13.5px;color:#1E1B16;line-height:1.7}
.ann-detail-refus{display:flex;align-items:flex-start;gap:8px;margin-top:12px;padding:10px 14px;background:rgba(192,96,64,.05);border:1px solid rgba(192,96,64,.18);border-left:3px solid #C06040;border-radius:8px;font-size:12.5px;color:#C06040;font-weight:600;line-height:1.5}

/* ── MODAL SHARED ── */
.modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:18px;z-index:120;backdrop-filter:blur(6px)}
.modal{width:100%;max-width:760px;max-height:90vh;overflow:auto;background:#fff;border:1px solid #E8E4DC;border-radius:14px;box-shadow:0 20px 50px rgba(15,23,42,.3);animation:mIn .28s cubic-bezier(.34,1.56,.64,1) both}
.modal-pdf-preview{max-width:1020px}
@keyframes mIn{from{opacity:0;transform:scale(.97) translateY(8px)}to{opacity:1;transform:scale(1) translateY(0)}}
.modal-head{display:flex;align-items:flex-start;justify-content:space-between;padding:18px 22px;border-bottom:1px solid #E8E4DC}
.modal-title{font-size:18px;font-weight:800;color:#1E1B16}.modal-sub{font-size:12px;color:#9C9484;margin-top:3px}
.modal-close{width:30px;height:30px;border-radius:7px;border:1px solid #D6D1C7;background:#F5F4F0;color:#5C5748;cursor:pointer;font-size:18px;line-height:1}
.modal-body{padding:18px 22px}.modal-foot{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid #E8E4DC;background:#FBFAF8}
.btn-mghost{padding:9px 18px;border-radius:8px;background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.btn-msubmit{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;border-radius:8px;background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;box-shadow:0 4px 14px rgba(124,58,237,.3);transition:all .2s}
.btn-msubmit:disabled{opacity:.5;cursor:not-allowed}.btn-msubmit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 20px rgba(124,58,237,.35)}
.rf-info-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px dashed #ECE8E2}
.rf-info-label{font-size:12px;color:#9C9484;font-weight:600}.rf-info-value{font-size:12.5px;color:#1E1B16;font-weight:700;text-align:right}
.rf-details-title{margin-top:14px;margin-bottom:6px;font-size:13px;font-weight:800;color:#5C5748}
.rf-contact-modal{max-width:520px}
.contact-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:12px 0;border-bottom:1px dashed #ECE8E2}.contact-row:last-child{border-bottom:none}
.contact-name{font-size:13px;font-weight:800}.contact-sub{font-size:11.5px;color:#9C9484;margin-top:2px}
.contact-actions{display:flex;gap:8px}
.btn-contact-mini{background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748;border-radius:7px;padding:6px 10px;font-size:11px;font-weight:700;cursor:pointer}

/* ── TOAST ── */
.rf-toast{position:fixed;right:22px;bottom:22px;background:#fff;border:1px solid #E8E4DC;border-left:4px solid #4A7C5E;color:#1E1B16;padding:13px 18px;border-radius:11px;z-index:220;font-size:13px;font-weight:600;box-shadow:0 8px 28px rgba(15,23,42,.18);animation:tIn .3s cubic-bezier(.34,1.56,.64,1) both}
.rf-toast-err{border-left-color:#C06040}
@keyframes tIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}

@media(max-width:1100px){.kpi-row{grid-template-columns:repeat(2,1fr)}.grid-main{grid-template-columns:1fr}}
@media(max-width:768px){.rf-wrap{padding:16px}.welcome{flex-direction:column;align-items:flex-start}.rf-actions{flex-wrap:wrap}.kpi-row{grid-template-columns:1fr 1fr}.tabs-tools{align-items:stretch}.main-tabs{width:100%;overflow-x:auto}}
@media(max-width:480px){.kpi-row{grid-template-columns:1fr}}
`;
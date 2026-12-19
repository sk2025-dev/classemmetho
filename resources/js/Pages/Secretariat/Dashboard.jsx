import { useState, useMemo, useRef } from "react";
import { Head, Link, usePage } from "@inertiajs/react";
import axios from "axios";
import {
    ArrowLeft, Archive, Printer, Inbox, CheckCircle2, Search, X, Eye,
    HandHeart, Heart, Cross, Baby, Church, Droplets, PartyPopper, Megaphone,
    Paperclip,
} from "lucide-react";
import DashboardIntro from "@/Components/DashboardIntro";
import ActeDetailsModal from "../ResponsableFamille/Liturgie/partials/ActeDetailsModal";
import { unifiedStyles } from "../ResponsableFamille/Liturgie/partials/unifiedStyles";
import AnnonceDetailsModal from "../Liturgie/components/AnnonceDetailsModal";
import { withBasePath } from "../../Utils/urlHelper";

// Demandes de prière (au sens « famille prière » d'ActeDetailsModal) :
// détail complet via la modale partagée ; les autres types du scope
// annonces() passent par la modale « Détail de l'annonce ».
const PRIERE_LITURGIQUE_TYPES = ["priere", "grace", "generale", "felicitations"];

// Icônes lucide partagées : aucune emoji en dur dans l'interface.
const ANNONCE_LABELS = {
    grace: { label: "Action de grâce", icon: HandHeart },
    priere: { label: "Prière d'intercession", icon: Heart },
    deces: { label: "Décès", icon: Cross },
    naissance: { label: "Naissance", icon: Baby },
    mariage: { label: "Mariage", icon: Church },
    bapteme: { label: "Baptême", icon: Droplets },
    felicitations: { label: "Félicitations", icon: PartyPopper },
    autre: { label: "Autre", icon: Megaphone },
};

function formatDateTime(value) {
    if (!value) return "—";
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleDateString("fr-FR") + " à " + d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });
}

// Règles d'upload des pièces jointes d'archivage (miroir des validations
// serveur : max 5 fichiers par envoi, jpg/jpeg/png/pdf, 5 Mo par fichier).
const PJ_MAX_FICHIERS = 5;
const PJ_TAILLE_MAX = 5 * 1024 * 1024;
const PJ_EXTENSIONS = ["pdf", "jpg", "jpeg", "png"];

function AnnonceCard({ item, onArchive, onViewDetail, archiving, onUploadPieces, onNotify, uploading }) {
    const type = ANNONCE_LABELS[item.type_acte] || { label: item.type_acte, icon: Megaphone };
    const membre = item.membre ? `${item.membre.prenom} ${item.membre.nom}` : "—";
    const isArchivee = item.statut === "ARCHIVEE";
    const inputPjRef = useRef(null);
    const nbPieces = Array.isArray(item.pieces_jointes) ? item.pieces_jointes.length : 0;

    const handlePjChange = (event) => {
        const fichiers = Array.from(event.target.files || []);
        event.target.value = ""; // permet de re-sélectionner le même fichier
        if (fichiers.length === 0) return;

        if (fichiers.length > PJ_MAX_FICHIERS) {
            onNotify(`Maximum ${PJ_MAX_FICHIERS} fichiers par envoi.`, "error");
            return;
        }
        const invalide = fichiers.find((f) => {
            const ext = (f.name.split(".").pop() || "").toLowerCase();
            return !PJ_EXTENSIONS.includes(ext) || f.size > PJ_TAILLE_MAX;
        });
        if (invalide) {
            onNotify(
                `« ${invalide.name} » refusé : formats acceptés jpg, jpeg, png et pdf, 5 Mo maximum par fichier.`,
                "error",
            );
            return;
        }
        onUploadPieces(item.id, fichiers);
    };

    return (
        <div className="sec-card">
            <div className="sec-card-top">
                <span className="sec-badge" style={{ display: "inline-flex", alignItems: "center", gap: 4 }}>
                    {type.icon ? <type.icon size={12} /> : null} {type.label}
                </span>
                <span className={`sec-statut sec-statut-${isArchivee ? "archived" : "pending"}`}>
                    {isArchivee ? "Archivée" : "Prête à archiver"}
                </span>
            </div>
            <div className="sec-card-name">{membre}</div>
            <div className="sec-card-meta">
                <span>{item.classe?.nom || "—"}</span>
                <span>{item.reference}</span>
                <span>Publiée le {formatDateTime(item.date_publication || item.updated_at)}</span>
            </div>
            {(item.details?.contenu || item.message) && (
                <div className="sec-card-msg">
                    {(item.details?.contenu || item.message || "").slice(0, 140)}
                    {(item.details?.contenu || item.message || "").length > 140 ? "…" : ""}
                </div>
            )}
            <div className="sec-card-actions">
                <button
                    type="button"
                    className="sec-btn sec-btn-primary"
                    onClick={() => onViewDetail(item)}
                >
                    <Eye size={14} /> Voir détails
                </button>
                <a
                    className="sec-btn sec-btn-ghost"
                    href={withBasePath("", `/secretariat/annonces/${item.id}/fiche`)}
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <Printer size={14} /> Imprimer
                </a>
                {!isArchivee && (
                    <button
                        className="sec-btn sec-btn-gold"
                        disabled={archiving}
                        onClick={() => onArchive(item.id)}
                    >
                        <Archive size={14} /> {archiving ? "Archivage..." : "Archiver"}
                    </button>
                )}
                <button
                    type="button"
                    className="sec-btn sec-btn-upload"
                    disabled={uploading}
                    title="Ajouter des pièces jointes d'archivage (jpg, jpeg, png, pdf — 5 Mo max par fichier, 5 fichiers max par envoi)"
                    onClick={() => inputPjRef.current?.click()}
                >
                    <Paperclip size={14} />
                    {uploading ? "Envoi..." : nbPieces > 0 ? `Pièces jointes (${nbPieces})` : "Ajouter des pièces jointes"}
                </button>
                <input
                    ref={inputPjRef}
                    type="file"
                    multiple
                    accept=".pdf,.jpg,.jpeg,.png"
                    style={{ display: "none" }}
                    onChange={handlePjChange}
                    aria-label="Ajouter des pièces jointes d'archivage"
                />
            </div>
        </div>
    );
}

export default function SecretariatDashboard({ enAttente = [], archivees = [] }) {
    const [tab, setTab] = useState("attente");
    const [localEnAttente, setLocalEnAttente] = useState(enAttente);
    const [localArchivees, setLocalArchivees] = useState(archivees);
    const [archivingId, setArchivingId] = useState(null);
    const [uploadingId, setUploadingId] = useState(null);
    const [toast, setToast] = useState(null);
    const [searchTerm, setSearchTerm] = useState("");
    const [detailItem, setDetailItem] = useState(null);

    const { auth } = usePage().props;

    // La fiche PDF du secrétariat sert aussi bien les prières que les annonces.
    const detailFicheUrl = detailItem
        ? withBasePath("", `/secretariat/annonces/${detailItem.id}/fiche`)
        : null;

    // Déterminer l'URL de retour selon le rôle de l'utilisateur
    const getBackUrl = () => {
        if (!auth?.user) return withBasePath("", "/dashboard");
        const role = auth.user.role;
        switch (role) {
            case "responsable_famille":
                return withBasePath("", "/responsable-famille/dashboard");
            case "membre_famille":
                return withBasePath("", "/membre-famille/dashboard");
            case "conducteur":
                return withBasePath("", "/conducteur/dashboard");
            case "pasteur":
                return withBasePath("", "/pasteur/dashboard");
            default:
                return withBasePath("", "/dashboard");
        }
    };

    const notify = (msg, type = "success") => {
        setToast({ msg, type });
        setTimeout(() => setToast(null), 3500);
    };

    const handleArchive = async (id) => {
        try {
            setArchivingId(id);
            await axios.post(withBasePath("", `/secretariat/annonces/${id}/archiver`));
            const archived = localEnAttente.find((a) => a.id === id);
            setLocalEnAttente((prev) => prev.filter((a) => a.id !== id));
            if (archived) {
                setLocalArchivees((prev) => [{ ...archived, statut: "ARCHIVEE" }, ...prev]);
            }
            notify("Demande archivée avec succès.");
        } catch (e) {
            notify(e?.response?.data?.message || "Une erreur est survenue.", "error");
        } finally {
            setArchivingId(null);
        }
    };

    // Ajout de pièces jointes d'archivage : jusqu'à 5 fichiers par envoi,
    // indépendamment de ceux déjà présents sur le dossier.
    const handleUploadPieces = async (id, fichiers) => {
        try {
            setUploadingId(id);
            const formulaire = new FormData();
            fichiers.forEach((fichier) => formulaire.append("pieces_jointes[]", fichier));
            const { data } = await axios.post(
                withBasePath("", `/secretariat/annonces/${id}/pieces`),
                formulaire,
                { headers: { "Content-Type": "multipart/form-data" } },
            );
            const fusionner = (list) => list.map((item) => (
                item.id === id
                    ? { ...item, pieces_jointes: [...(item.pieces_jointes || []), ...(data.pieces_jointes || [])] }
                    : item
            ));
            setLocalEnAttente(fusionner);
            setLocalArchivees(fusionner);
            notify(data?.message || "Pièces jointes ajoutées.");
        } catch (e) {
            const premierErreur = e?.response?.data?.errors
                ? Object.values(e.response.data.errors).flat()[0]
                : null;
            notify(premierErreur || e?.response?.data?.message || "Une erreur est survenue lors de l'ajout.", "error");
        } finally {
            setUploadingId(null);
        }
    };

    // Filtrer la liste selon le terme de recherche
    const filteredList = useMemo(() => {
        const list = tab === "attente" ? localEnAttente : localArchivees;
        if (!searchTerm.trim()) return list;
        const term = searchTerm.toLowerCase();
        return list.filter((item) => {
            const membre = item.membre ? `${item.membre.prenom} ${item.membre.nom}` : "";
            return (
                membre.toLowerCase().includes(term) ||
                (item.reference || "").toLowerCase().includes(term) ||
                (item.classe?.nom || "").toLowerCase().includes(term)
            );
        });
    }, [tab, localEnAttente, localArchivees, searchTerm]);

    return (
        <div className="sec-page">
            <Head title="Secrétariat" />
            <style>{unifiedStyles + styles}</style>

            {toast && (
                <div className={`sec-toast sec-toast-${toast.type}`}>{toast.msg}</div>
            )}

            <div className="sec-container">
                <Link href={getBackUrl()} className="sec-back">
                    <ArrowLeft size={16} /> Retour
                </Link>

                <DashboardIntro title="ESPACE SECRÉTARIAT" />

                <div className="sec-tabs">
                    <button
                        className={`sec-tab ${tab === "attente" ? "active" : ""}`}
                        onClick={() => setTab("attente")}
                    >
                        <Inbox size={14} /> En attente
                        {localEnAttente.length > 0 && (
                            <span className="sec-tab-count">{localEnAttente.length}</span>
                        )}
                    </button>
                    <button
                        className={`sec-tab ${tab === "archivees" ? "active" : ""}`}
                        onClick={() => setTab("archivees")}
                    >
                        <CheckCircle2 size={14} /> Archivées
                    </button>
                </div>

                {/* Barre de recherche */}
                <div className="sec-search">
                    <div className="sec-search-input">
                        <Search size={16} />
                        <input
                            type="text"
                            placeholder="Rechercher (membre, référence, classe)..."
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                        />
                        {searchTerm && (
                            <button
                                type="button"
                                onClick={() => setSearchTerm("")}
                                className="sec-search-clear"
                                aria-label="Effacer la recherche"
                            >
                                <X size={14} />
                            </button>
                        )}
                    </div>
                </div>

                {filteredList.length === 0 ? (
                    <div className="sec-empty">
                        {tab === "attente"
                            ? (searchTerm
                                ? "Aucune demande ne correspond à votre recherche."
                                : "Aucune demande en attente d'archivage pour le moment.")
                            : (searchTerm
                                ? "Aucune demande ne correspond à votre recherche."
                                : "Aucune demande archivée pour le moment.")}
                    </div>
                ) : (
                    <div className="sec-grid">
                        {filteredList.map((item) => (
                            <AnnonceCard
                                key={item.id}
                                item={item}
                                onArchive={handleArchive}
                                onViewDetail={setDetailItem}
                                archiving={archivingId === item.id}
                                onUploadPieces={handleUploadPieces}
                                onNotify={notify}
                                uploading={uploadingId === item.id}
                            />
                        ))}
                    </div>
                )}
            </div>

            {/* Modale de détails complète : le secrétariat est autorisé par
                SacrementAccess::reads à consulter les dossiers et leurs pièces
                jointes (hors brouillons, filtré côté serveur), et accède à
                l'historique complet paginé/filtré de ses dossiers. */}
            {detailItem && (
                PRIERE_LITURGIQUE_TYPES.includes(detailItem.type_acte) ? (
                    <ActeDetailsModal
                        acte={detailItem}
                        onClose={() => setDetailItem(null)}
                        ficheBase="/secretariat"
                        canViewPieces={true}
                        canViewHistorique={true}
                    />
                ) : (
                    <AnnonceDetailsModal
                        annonce={detailItem}
                        onClose={() => setDetailItem(null)}
                        ficheUrl={detailFicheUrl}
                    />
                )
            )}
        </div>
    );
}

const styles = `
.sec-page{min-height:100vh;background:linear-gradient(135deg,#1E3A8A 0%,#2563EB 55%,#0F3D24 100%);padding:32px 16px;font-family:inherit}
.sec-container{max-width:960px;margin:0 auto}
.sec-back{display:inline-flex;align-items:center;gap:8px;color:#fff;background:rgba(255,255,255,.12);padding:8px 16px;border-radius:8px;font-weight:600;font-size:13px;text-decoration:none;margin-bottom:8px}
.sec-back:hover{background:rgba(255,255,255,.2)}
.sec-tabs{display:flex;gap:8px;background:#fff;padding:6px;border-radius:10px;box-shadow:0 4px 14px rgba(0,0,0,.12);margin-bottom:20px;width:fit-content}
.sec-tab{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:none;background:transparent;color:#374151;font-weight:600;font-size:13px;cursor:pointer}
.sec-tab.active{background:#1d4ed8;color:#fff}
.sec-tab-count{background:rgba(255,255,255,.9);color:#1d4ed8;border-radius:20px;padding:1px 7px;font-size:11px;font-weight:800}
.sec-tab:not(.active) .sec-tab-count{background:#fee2e2;color:#dc2626}
.sec-search{margin-bottom:20px}
.sec-search-input{position:relative;display:flex;align-items:center;background:#fff;border-radius:10px;box-shadow:0 4px 14px rgba(0,0,0,.12);padding:0 14px}
.sec-search-input input{width:100%;border:none;outline:none;padding:10px 0;font-size:14px;color:#111827;background:transparent}
.sec-search-input input::placeholder{color:#9ca3af}
.sec-search-input svg{color:#9ca3af;flex-shrink:0}
.sec-search-clear{background:none;border:none;color:#9ca3af;padding:4px;cursor:pointer;border-radius:4px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.sec-search-clear:hover{color:#374151;background:#f3f4f6}
.sec-empty{background:rgba(255,255,255,.95);border-radius:12px;padding:40px;text-align:center;color:#6b7280;font-weight:600}
.sec-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px}
.sec-card{background:#fff;border-radius:12px;padding:16px;box-shadow:0 4px 14px rgba(0,0,0,.1);display:flex;flex-direction:column;gap:8px;min-width:0}
.sec-card-top{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.sec-badge{font-size:11px;font-weight:700;color:#7c3aed;background:#ede9fe;padding:3px 10px;border-radius:20px}
.sec-statut{font-size:10px;font-weight:700;padding:3px 10px;border-radius:20px}
.sec-statut-pending{background:#fef3c7;color:#d97706}
.sec-statut-archived{background:#dcfce7;color:#16a34a}
.sec-card-name{font-size:15px;font-weight:800;color:#111827}
.sec-card-meta{display:flex;flex-wrap:wrap;gap:10px;font-size:11.5px;color:#6b7280;font-weight:600}
.sec-card-msg{font-size:12.5px;color:#374151;background:#f9fafb;border-radius:8px;padding:8px 10px;line-height:1.5}
/* Barre d'actions : les boutons passent à la ligne dans les cartes étroites
   (colonne de grille à partir de 280px) au lieu de déborder de la carte. */
.sec-card-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:4px;min-width:0}
.sec-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;font-size:12.5px;font-weight:700;border:none;cursor:pointer;text-decoration:none;max-width:100%}
.sec-btn-ghost{background:#f3f4f6;color:#374151}
.sec-btn-ghost:hover{background:#e5e7eb}
.sec-btn-primary{background:#1d4ed8;color:#fff}
.sec-btn-primary:hover{background:#1e40af}
.sec-btn-gold{background:linear-gradient(90deg,#d97706,#b45309);color:#fff}
.sec-btn-gold:disabled{opacity:.6;cursor:not-allowed}
.sec-btn-upload{background:#fff;color:#1d4ed8;border:1px solid #bfdbfe}
.sec-btn-upload:hover:not(:disabled){background:#eff6ff;border-color:#93c5fd}
.sec-btn-upload:disabled{opacity:.6;cursor:not-allowed}

/* ── Socle des modales partagées (ActeDetailsModal + AnnonceDetailsModal) :
   l'overlay et la coquille .modal doivent exister sur cette page ; les styles
   internes uf-* viennent de unifiedStyles et ceux de .ann-detail-modal sont
   embarqués dans la modale elle-même. ── */
.modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:18px;z-index:200;backdrop-filter:blur(6px)}
.modal{width:100%;max-width:760px;max-height:90vh;overflow:auto;background:#fff;border:1px solid #E8E4DC;border-radius:14px;box-shadow:0 20px 50px rgba(15,23,42,.3);animation:secModalIn .28s cubic-bezier(.34,1.56,.64,1) both}
@keyframes secModalIn{from{opacity:0;transform:scale(.97) translateY(8px)}to{opacity:1;transform:scale(1)}}
.modal-head{display:flex;align-items:flex-start;justify-content:space-between;padding:18px 22px;border-bottom:1px solid #E8E4DC}
.modal-title{font-size:18px;font-weight:800;color:#1E1B16}
.modal-sub{font-size:12px;color:#9C9484;margin-top:3px}
.modal-close{width:30px;height:30px;border-radius:7px;border:1px solid #D6D1C7;background:#F5F4F0;color:#5C5748;cursor:pointer;font-size:18px;line-height:1}
.modal-body{padding:18px 22px}
.modal-foot{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid #E8E4DC;background:#FBFAF8}
.btn-mghost{padding:9px 18px;border-radius:8px;background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.btn-msubmit{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;border-radius:8px;background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;box-shadow:0 4px 14px rgba(124,58,237,.3);transition:all .2s}
.btn-msubmit:disabled{opacity:.5;cursor:not-allowed}
.btn-msubmit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 20px rgba(124,58,237,.35)}
.sec-toast{position:fixed;bottom:24px;right:24px;z-index:200;background:#16a34a;color:#fff;padding:12px 20px;border-radius:10px;font-size:13px;font-weight:700;box-shadow:0 8px 24px rgba(0,0,0,.2);max-width:360px}
.sec-toast-error{background:#dc2626}
`;

/**
 * Modale partagée « Détail de l'annonce » (Membre Famille & Responsable Famille).
 *
 * Contraintes produit (circuit direct Envoyeur ↔ Admin) :
 *  - AUCUNE stepline : uniquement les informations utiles ;
 *  - Statut limité aux 4 états réels : En attente / Publiée / Archivée / Refusée
 *    (regroupement via annGroupeStatut, jamais de statut brut affiché) ;
 *  - Libellés en français lisibles (getTypeLabel pour le type) ;
 *  - Icônes lucide-react uniquement (aucun emoji en dur) ;
 *  - Dates avec l'heure au format dd/mm/yyyy HH:mm ;
 *  - Motif de refus lisible pour toute annonce refusée.
 */
import {
    Megaphone,
    Church,
    Users,
    Heart,
    PartyPopper,
    Clock,
    CheckCircle2,
    XCircle,
    Archive,
    FileText,
    MessageSquare,
    AlertTriangle,
    Eye,
} from "lucide-react";
import { getTypeLabel, getRefusalInfo } from "../helpers/acteTypes";

/* ── Regroupement des statuts bruts d'annonces vers les 4 libellés réels
      (circuit direct Envoyeur ↔ Admin) : En attente / Publiée / Refusée / Archivée. ── */
export function annGroupeStatut(s) {
    const statut = String(s || "SOUMISE").trim().toUpperCase();
    if (statut.startsWith("REFUSEE")) return "refusee";
    if (statut === "PUBLIEE" || statut === "CELEBRE") return "publiee";
    if (["ARCHIVEE", "TERMINE", "ANNULEE"].includes(statut)) return "archivee";
    // SOUMISE, EN_ATTENTE_CONDUCTEUR, TRANSMISE_AU_BUREAU_CONDUCTEUR,
    // TRANSMISE_AU_PASTEUR, VALIDEE… : encore en cours de circuit
    return "attente";
}

export const ANN_GROUPES = {
    attente: { label: "En attente", bg: "#fef9c3", color: "#92400e", border: "#fde68a", icon: Clock },
    publiee: { label: "Publiée", bg: "#dcfce7", color: "#166534", border: "#bbf7d0", icon: CheckCircle2 },
    refusee: { label: "Refusée", bg: "#fee2e2", color: "#991b1b", border: "#fca5a5", icon: XCircle },
    archivee: { label: "Archivée", bg: "#f3f4f6", color: "#6b7280", border: "#d1d5db", icon: Archive },
};

/* ── Icônes lucide des types d'annonces (aucun emoji en dur) ── */
const TYPE_ICONS = {
    annonce: Megaphone,
    annonce_liturgique: Church,
    priere: Users,
    grace: Heart,
    generale: Users,
    felicitations: PartyPopper,
};

/* ── Styles propres à la modale, portés par le composant lui-même ──────────
   Les règles vivo dans les blocs <style> des pages Responsable/Membre Famille
   (classes .ann-detail-*, .rf-info-*, internes .modal-*). La page Conducteur
   définit sa propre famille .modal concurrente (display:flex, overflow:hidden,
   max-width:500px…) qui cassait le rendu de cette modale partagée.

   Deux garde-fous :
   1. sélecteurs élevés en spécificité (`.modal-overlay .ann-detail-modal …`) :
      ils l'emportent sur les règles simples `.modal …` de n'importe quelle
      page hôte, quel que soit l'ordre des <style> dans le DOM ;
   2. valeurs copiées telles quelles du Responsable Famille : le rendu y
      reste strictement inchangé, et le Conducteur obtient exactement le même. */
const MODAL_CSS = `
@keyframes annDetailIn{from{opacity:0;transform:scale(.97) translateY(8px)}to{opacity:1;transform:scale(1) translateY(0)}}
.modal-overlay .ann-detail-modal{display:block;width:100%;max-width:520px;max-height:90vh;overflow:auto;background:#fff;border:1px solid #E8E4DC;border-radius:14px;box-shadow:0 20px 50px rgba(15,23,42,.3);animation:annDetailIn .28s cubic-bezier(.34,1.56,.64,1) both}
.modal-overlay .ann-detail-modal .modal-head{display:flex;align-items:flex-start;justify-content:space-between;padding:18px 22px;border-bottom:1px solid #E8E4DC}
.modal-overlay .ann-detail-modal .modal-title{font-size:18px;font-weight:800;color:#1E1B16}
.modal-overlay .ann-detail-modal .modal-sub{font-size:12px;color:#9C9484;margin-top:3px}
.modal-overlay .ann-detail-modal .modal-close{width:30px;height:30px;border-radius:7px;border:1px solid #D6D1C7;background:#F5F4F0;color:#5C5748;cursor:pointer;font-size:18px;line-height:1}
.modal-overlay .ann-detail-modal .modal-body{display:block;flex:none;overflow:visible;padding:18px 22px}
.modal-overlay .ann-detail-modal .modal-foot{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid #E8E4DC;background:#FBFAF8}
.modal-overlay .ann-detail-modal .btn-mghost{padding:9px 18px;border-radius:8px;background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.modal-overlay .ann-detail-modal .btn-pdf{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-size:11.5px;font-weight:700;cursor:pointer;background:#C06040;border:none;color:#fff}
.modal-overlay .ann-detail-modal .ann-detail-preview{background:rgba(91,63,175,.04);border:1px solid rgba(91,63,175,.12);border-radius:10px;padding:12px 16px;margin-bottom:4px}
.modal-overlay .ann-detail-modal .ann-detail-msg{background:#F5F4F0;border:1px solid #E8E4DC;border-left:3px solid #5B3FAF;border-radius:8px;padding:14px;font-size:13.5px;color:#1E1B16;line-height:1.7}
.modal-overlay .ann-detail-modal .ann-detail-refus{display:flex;align-items:flex-start;gap:8px;margin-top:12px;padding:10px 14px;background:rgba(192,96,64,.05);border:1px solid rgba(192,96,64,.18);border-left:3px solid #C06040;border-radius:8px;font-size:12.5px;color:#C06040;font-weight:600;line-height:1.5}
.modal-overlay .ann-detail-modal .rf-info-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;border-bottom:1px dashed #ECE8E2}
.modal-overlay .ann-detail-modal .rf-info-label{font-size:12px;color:#9C9484;font-weight:600}
.modal-overlay .ann-detail-modal .rf-info-value{font-size:12.5px;color:#1E1B16;font-weight:700;text-align:right}
.modal-overlay .ann-detail-modal .rf-details-title{margin-top:14px;margin-bottom:6px;font-size:13px;font-weight:800;color:#5C5748}
`;

/** Date + heure au format dd/mm/yyyy HH:mm (null si absente/invalide). */
function fmtDateTime(val) {
    if (!val) return null;
    const d = new Date(val);
    if (isNaN(d.getTime())) return null;
    return (
        d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric" }) +
        " " +
        d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" })
    );
}

function InfoRow({ label, children }) {
    return (
        <div className="rf-info-row">
            <span className="rf-info-label">{label}</span>
            <span className="rf-info-value">{children ?? "—"}</span>
        </div>
    );
}

/**
 * @param {object|null} annonce L'annonce sélectionnée (props Inertia complètes).
 * @param {Function}    onClose Fermeture de la modale.
 * @param {string|null} ficheUrl URL de la fiche PDF (affichée si fournie).
 * @param {React.ReactNode|null} extraFooter Actions supplémentaires dans le pied
 *        de modale (ex. boutons Refuser/Valider côté Pasteur), rendues après « Fermer ».
 */
export default function AnnonceDetailsModal({ annonce, onClose, ficheUrl = null, extraFooter = null }) {
    if (!annonce) return null;

    const details = annonce.details || {};
    const statut = annonce.statut || "SOUMISE";
    const groupe = annGroupeStatut(statut);
    const cfg = ANN_GROUPES[groupe];
    const StatutIcon = cfg.icon;

    const type = annonce.type_annonce || annonce.type_acte || "";
    const TypeIcon = TYPE_ICONS[type] || Megaphone;
    const typeLabel = type ? getTypeLabel(type) : "Annonce";

    const auteur = annonce.createur
        ? `${annonce.createur.prenom ?? ""} ${annonce.createur.nom ?? ""}`.trim() || null
        : null;
    const cible = annonce.membre
        ? `${annonce.membre.prenom ?? ""} ${annonce.membre.nom ?? ""}`.trim()
        : annonce.family_id
          ? "Famille"
          : "Paroisse (tous)";

    // Motif de refus lisible : fallback « Autre » sur le motif libre saisi
    const refusal = getRefusalInfo(annonce);
    let motifRefus = refusal.motif;
    if (motifRefus && String(motifRefus).trim().toUpperCase() === "AUTRE") {
        motifRefus = details.motif_autre || details.motif || motifRefus;
    }

    // La classe « open » est indispensable sur la page Conducteur, dont le CSS
    // ne montre l'overlay que via `.modal-overlay.open` ; elle est sans effet
    // ailleurs (les pages Membre/Responsable Famille affichent l'overlay en
    // display:flex par défaut). Même convention que ActeDetailsModal (partials).
    return (
        <div className="modal-overlay open" onClick={onClose}>
            <style>{MODAL_CSS}</style>
            <div className="modal ann-detail-modal" onClick={(e) => e.stopPropagation()}>
                <div className="modal-head">
                    <div>
                        <div className="modal-title" style={{ display: "flex", alignItems: "center", gap: 8 }}>
                            <TypeIcon size={18} color="#3b82f6" />
                            Détail de l'annonce
                        </div>
                        <div className="modal-sub">{typeLabel}</div>
                    </div>
                    <button type="button" className="modal-close" onClick={onClose} aria-label="Fermer">
                        ×
                    </button>
                </div>

                <div className="modal-body">
                    {/* Informations utiles (sans stepline) */}
                    <div className="ann-detail-preview">
                        <InfoRow label="Référence">{annonce.reference || "—"}</InfoRow>
                        <InfoRow label="Type">{typeLabel}</InfoRow>
                        <InfoRow label="Statut">
                            <span
                                style={{
                                    display: "inline-flex",
                                    alignItems: "center",
                                    gap: 5,
                                    padding: "3px 10px",
                                    borderRadius: 20,
                                    fontSize: 11,
                                    fontWeight: 700,
                                    background: cfg.bg,
                                    color: cfg.color,
                                    border: `1px solid ${cfg.border}`,
                                }}
                            >
                                <StatutIcon size={12} />
                                {cfg.label}
                            </span>
                        </InfoRow>
                        <InfoRow label="Auteur">{auteur || "—"}</InfoRow>
                        <InfoRow label="Cible">{cible}</InfoRow>
                        <InfoRow label="Soumise le">{fmtDateTime(annonce.created_at) || "—"}</InfoRow>
                        {fmtDateTime(annonce.date_publication) && (
                            <InfoRow label="Publiée le">{fmtDateTime(annonce.date_publication)}</InfoRow>
                        )}
                        {fmtDateTime(annonce.date_expiration) && (
                            <InfoRow label="Expire le">{fmtDateTime(annonce.date_expiration)}</InfoRow>
                        )}
                        {fmtDateTime(annonce.date_annonce) && (
                            <InfoRow label="Date événement">{fmtDateTime(annonce.date_annonce)}</InfoRow>
                        )}
                    </div>

                    {/* Titre */}
                    <div className="rf-details-title" style={{ display: "flex", alignItems: "center", gap: 6 }}>
                        <FileText size={13} /> Titre
                    </div>
                    <div style={{ fontSize: 13.5, fontWeight: 700, color: "#1E1B16" }}>
                        {details.titre || "(Sans titre)"}
                    </div>

                    {/* Message */}
                    <div className="rf-details-title" style={{ display: "flex", alignItems: "center", gap: 6 }}>
                        <MessageSquare size={13} /> Message
                    </div>
                    <div className="ann-detail-msg">
                        {details.contenu || details.titre || annonce.message || "(Sans message)"}
                    </div>

                    {/* Motif de refus lisible (avec l'auteur du refus) */}
                    {groupe === "refusee" && (
                        <div className="ann-detail-refus">
                            <AlertTriangle size={13} style={{ flexShrink: 0, marginTop: 1 }} />
                            <span>
                                <strong>
                                    Annonce refusée{refusal.refusePar ? ` par ${refusal.refusePar}` : ""} :
                                </strong>{" "}
                                {motifRefus || "motif non renseigné"}
                            </span>
                        </div>
                    )}

                    {/* Fiche PDF si disponible */}
                    {ficheUrl && (
                        <button
                            type="button"
                            className="btn-pdf"
                            style={{ marginTop: 16, width: "100%", justifyContent: "center" }}
                            onClick={() => window.open(ficheUrl, "_blank")}
                        >
                            <Eye size={13} /> Voir la fiche PDF
                        </button>
                    )}
                </div>

                <div className="modal-foot">
                    <button type="button" className="btn-mghost" onClick={onClose}>
                        Fermer
                    </button>
                    {extraFooter}
                </div>
            </div>
        </div>
    );
}
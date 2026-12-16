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
 */
export default function AnnonceDetailsModal({ annonce, onClose, ficheUrl = null }) {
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

    return (
        <div className="modal-overlay" onClick={onClose}>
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
                </div>
            </div>
        </div>
    );
}
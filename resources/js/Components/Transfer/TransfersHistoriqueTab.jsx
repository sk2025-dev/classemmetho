import { History, ArrowRight } from "lucide-react";
import StatusPill from "./StatusPill";

// Helper pour calculer la destination cible selon le type de transfert
function computeTarget(t) {
    const safeText = (val, fallback = "Non spécifié") => {
        if (val === null || val === undefined) return fallback;
        if (typeof val === "string") return val.trim() || fallback;
        if (typeof val === "number") return String(val);
        if (typeof val === "object") {
            if (val.nom && val.prenom) return `${val.prenom} ${val.nom}`;
            if (val.name) return val.name;
            if (val.nom) return val.nom;
            if (val.label) return val.label;
            if (val.title) return val.title;
            const firstStr = Object.values(val).find(v => typeof v === "string" && v?.trim());
            if (firstStr) return firstStr;
            return fallback;
        }
        return fallback;
    };

    // Check raw value first - safeText would return fallback for null/undefined
    if (t.external_destination) return safeText(t.external_destination);
    if (t.type === "member_emancipation") {
        return t.new_family_name || (t.member?.nom ? `Famille ${t.member.nom.toUpperCase()}` : "Nouvelle famille");
    }
    if (t.type === "member_attach") {
        return safeText(t.famille_cible?.nom || t.target_family?.nom, "Famille cible");
    }
    // For family/internal transfers: classe_cible → famille_cible → famille_source.classe → "Non spécifié"
    return safeText(t.classe_cible?.nom || t.famille_cible?.nom, "Non spécifié");
}

export default function TransfersHistoriqueTab({ closedTransfers = [] }) {
    if (closedTransfers.length === 0) {
        return (
            <div style={{ padding: 40, color: "#64748b", textAlign: "center" }}>
                Aucun transfert cloturé pour le moment.
            </div>
        );
    }

    return (
        <div className="card" style={{ overflow: "hidden" }}>
            <div style={{ padding: "18px 20px", borderBottom: "1px solid #e2e8f0", display: "flex", alignItems: "center", justifyContent: "space-between", gap: 12 }}>
                <div style={{ display: "flex", alignItems: "center", gap: 10, fontWeight: 800, color: "#0f172a" }}>
                    <History size={18} />Historique des transferts
                </div>
                <div style={{ fontSize: 12, fontWeight: 700, color: "#64748b" }}>{closedTransfers.length} entrée(s)</div>
            </div>
            <div style={{ overflowX: "auto" }}>
                <table style={{ width: "100%", borderCollapse: "collapse" }}>
                    <thead>
                        <tr style={{ background: "#f8fafc" }}>
                            <th style={{ textAlign: "left", padding: "12px 18px", fontSize: 11, fontWeight: 700, letterSpacing: ".08em", textTransform: "uppercase", color: "#64748b" }}>Bénéficiaire</th>
                            <th style={{ textAlign: "left", padding: "12px 18px", fontSize: 11, fontWeight: 700, letterSpacing: ".08em", textTransform: "uppercase", color: "#64748b" }}>Trajet</th>
                            <th style={{ textAlign: "left", padding: "12px 18px", fontSize: 11, fontWeight: 700, letterSpacing: ".08em", textTransform: "uppercase", color: "#64748b" }}>Date</th>
                            <th style={{ textAlign: "right", padding: "12px 18px", fontSize: 11, fontWeight: 700, letterSpacing: ".08em", textTransform: "uppercase", color: "#64748b" }}>Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        {closedTransfers.map(t => (
                            <tr key={t.id} style={{ borderTop: "1px solid #e2e8f0" }}>
                                <td style={{ padding: "14px 18px", fontSize: 14, color: "#334155" }}>
                                    <div style={{ fontWeight: 700, color: "#0f172a" }}>{t.member?.name || t.family?.name || "-"}</div>
                                    <div className="mono" style={{ fontSize: 11, color: "#64748b" }}>{t.reference}</div>
                                </td>
                                <td style={{ padding: "14px 18px", fontSize: 14, color: "#334155" }}>
                                    <div style={{ display: "flex", gap: 8, alignItems: "center", minWidth: 220 }}>
                                        <span>{t.classe_source?.nom || "Non spécifié"}</span>
                                        <ArrowRight size={14} style={{ color: "#94a3b8" }} />
                                        <strong style={{ color: "#0f172a" }}>{computeTarget(t)}</strong>
                                    </div>
                                </td>
                                <td style={{ padding: "14px 18px", fontSize: 14, color: "#334155" }}>{t.created_at || "-"}</td>
                                <td style={{ padding: "14px 18px", fontSize: 14, color: "#334155", textAlign: "right" }}><StatusPill status={t.status} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}
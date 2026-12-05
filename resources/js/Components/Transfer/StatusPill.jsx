
export default function StatusPill({ status }) {
    const configs = {
        EN_ATTENTE_SOURCE:  { label: "Attente source",  bg: "#fff7ed", color: "#c2410c", dot: "#f97316" },
        EN_ATTENTE_ACCUEIL: { label: "Attente accueil", bg: "#ecfeff", color: "#155e75", dot: "#06b6d4" },
        EN_ATTENTE_PASTEUR: { label: "Attente pasteur", bg: "#f5f3ff", color: "#6d28d9", dot: "#7c3aed" },
        TERMINEE:           { label: "Terminée",        bg: "#f0fdf4", color: "#166534", dot: "#22c55e" },
        REFUSEE:            { label: "Refusée",         bg: "#fff1f2", color: "#9f1239", dot: "#f43f5e" },
    };
    const cfg = configs[status] || { label: status || "Inconnu", bg: "#f8fafc", color: "#475569", dot: "#94a3b8" };
    return (
        <span className="pill" style={{ background: cfg.bg, color: cfg.color }}>
            <span style={{ width: 7, height: 7, borderRadius: "50%", background: cfg.dot, display: "inline-block", marginRight: 6 }} />
            {cfg.label}
        </span>
    );
}
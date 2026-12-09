import { useMemo } from "react";

export default function StatsTab({ stats, localActes, prettyType, tone, IconEmoji }) {
    // Types d'actes présents dynamiquement dans localActes
    const allTypes = useMemo(() => {
        const types = new Set(localActes.map((a) => a.type_acte).filter(Boolean));
        return Array.from(types).sort();
    }, [localActes]);

    // Calculer les compteurs pour refusées et annulées si pas dans stats
    const refuseesCount = useMemo(() =>
        localActes.filter((a) => String(a.statut || "").startsWith("REFUSEE")).length,
    [localActes]);

    const annuleesCount = useMemo(() =>
        localActes.filter((a) => String(a.statut || "") === "ANNULEE" || String(a.suivi_sacrement?.etape || "") === "annule").length,
    [localActes]);

    const statusRows = [
        { key: "valides", label: "Validées", color: "green", count: stats.valides || 0 },
        { key: "transmises", label: "Transmises au Bureau / Pasteur", color: "gold", count: stats.transmises || 0 },
        { key: "soumises", label: "En attente", color: "orange", count: stats.soumises || 0 },
        { key: "refusees", label: "Refusées", color: "red", count: refuseesCount },
        { key: "annulees", label: "Annulées", color: "red", count: annuleesCount },
    ];

    const totalStatusCount = statusRows.reduce((sum, row) => sum + row.count, 0);

    return (
        <div className="grid-2">
            <div className="panel">
                <div className="panel-head">
                    <div className="panel-title">
                        <svg
                            width="16"
                            height="16"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            strokeWidth="2"
                        >
                            <circle cx="12" cy="12" r="10" />
                            <path
                                strokeLinecap="round"
                                d="M12 12l-4-4"
                            />
                        </svg>
                        Répartition par type
                    </div>
                </div>
                <div className="stats-types">
                    {allTypes.map((type) => {
                        const count = localActes.filter(
                            (a) => a.type_acte === type,
                        ).length;
                        const pct = stats.total
                            ? Math.round(
                                  (count / stats.total) * 100,
                              )
                            : 0;
                        return (
                            <div
                                key={type}
                                className="stat-type-row"
                            >
                                <div
                                    className={`stat-type-icon ${tone(type)}`}
                                >
                                    <IconEmoji type={type} size={20} />
                                </div>
                                <div className="stat-type-info">
                                    <div className="stat-type-name">
                                        {prettyType(type)}
                                    </div>
                                    <div className="stat-type-bar-wrap">
                                        <div className="stat-type-bar">
                                            <div
                                                className={`stat-type-bar-fill ${tone(type)}`}
                                                style={{
                                                    width: `${pct}%`,
                                                }}
                                            />
                                        </div>
                                        <span className="stat-type-pct">
                                            {pct}%
                                        </span>
                                    </div>
                                </div>
                                <div className="stat-type-count">
                                    {count}
                                </div>
                            </div>
                        );
                    })}
                </div>
                {allTypes.length === 0 && (
                    <div className="empty-state" style={{padding: 20, textAlign: "center"}}>
                        <span>Aucun acte pour le moment</span>
                    </div>
                )}
            </div>
            <div className="panel">
                <div className="panel-head">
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
                                d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"
                            />
                        </svg>
                        Taux de traitement
                    </div>
                </div>
                <div className="stats-rates">
                    <div className="rate-big">
                        <div className="rate-circle">
                            <svg
                                viewBox="0 0 36 36"
                                className="rate-svg"
                            >
                                <path
                                    d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                                    fill="none"
                                    stroke="rgba(255,255,255,0.1)"
                                    strokeWidth="3"
                                />
                                <path
                                    d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831"
                                    fill="none"
                                    stroke="#B6C01A"
                                    strokeWidth="3"
                                    strokeDasharray={`${stats.total ? Math.round((stats.valides / stats.total) * 100) : 0}, 100`}
                                    strokeLinecap="round"
                                />
                            </svg>
                            <div className="rate-center">
                                <div className="rate-pct">
                                    {stats.total
                                        ? Math.round(
                                              (stats.valides /
                                                  stats.total) *
                                                  100,
                                          )
                                        : 0}
                                    %
                                </div>
                                <div className="rate-lbl">
                                    Validés
                                </div>
                            </div>
                        </div>
                    </div>
                    <div className="rate-rows">
                        {statusRows.map((row) => (
                            <div key={row.key} className={`rate-row ${row.key === "annulees" ? "total-row" : ""}`}>
                                <span className={`rate-dot ${row.color}`} />
                                <span className="rate-name">
                                    {row.label}
                                </span>
                                <span className="rate-val">
                                    {row.count}
                                </span>
                            </div>
                        ))}
                        <div className="rate-row total-row">
                            <span className="rate-dot blue" />
                            <span className="rate-name">
                                Total des statuts traités / suivis
                            </span>
                            <span className="rate-val">
                                {totalStatusCount}
                            </span>
                        </div>
                        <div className="rate-row total-row" style={{borderTop: "2px solid var(--border)", marginTop: 8, paddingTop: 12}}>
                            <span className="rate-dot blue" />
                            <span className="rate-name" style={{fontWeight: 700}}>
                                Total général des demandes
                            </span>
                            <span className="rate-val" style={{fontWeight: 700}}>
                                {stats.total}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

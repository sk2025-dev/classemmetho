import { useMemo, useState } from "react";
import {
    countActesParCategorie,
    getKpiCategorie,
} from "../../../Liturgie/constants/workflowLabels";

// Barre de filtres des statistiques : style inline cohérent avec les
// autres onglets (filtre bar des cartes), sans dépendre de classes CSS
// spécifiques à StatsTab.
const filterInputStyle = {
    padding: "7px 10px",
    border: "1px solid var(--border, #d9d9e3)",
    borderRadius: 8,
    fontSize: 12.5,
    background: "#fff",
    color: "inherit",
};

const resetButtonStyle = {
    padding: "7px 14px",
    border: "1px solid var(--border, #d9d9e3)",
    borderRadius: 8,
    fontSize: 12.5,
    fontWeight: 600,
    background: "#fff",
    cursor: "pointer",
};

export default function StatsTab({ stats, localActes, prettyType, tone, IconEmoji }) {
    // Filtres dédiés : période (du / au sur la date de dépôt), type
    // d'acte ou d'annonce, et statut regroupé (catégorie KPI).
    const [filtreDebut, setFiltreDebut] = useState("");
    const [filtreFin, setFiltreFin] = useState("");
    const [filtreType, setFiltreType] = useState("");
    const [filtreStatut, setFiltreStatut] = useState("");

    // Types d'actes présents dynamiquement dans localActes
    const allTypes = useMemo(() => {
        const types = new Set(localActes.map((a) => a.type_acte).filter(Boolean));
        return Array.from(types).sort();
    }, [localActes]);

    // Liste filtrée côté client : les KPIs sont ensuite recalculés sur
    // cette liste pour que les filtres pilotent tout le panneau.
    const filtrees = useMemo(() => {
        return localActes.filter((a) => {
            if (filtreType && a.type_acte !== filtreType) return false;
            if (filtreStatut && getKpiCategorie(a) !== filtreStatut)
                return false;
            if (filtreDebut || filtreFin) {
                const jour = (a.created_at || "").slice(0, 10);
                if (!jour) return false;
                if (filtreDebut && jour < filtreDebut) return false;
                if (filtreFin && jour > filtreFin) return false;
            }
            return true;
        });
    }, [localActes, filtreDebut, filtreFin, filtreType, filtreStatut]);

    // KPIs recalculés sur la liste filtrée (mêmes règles que statsConsolidees).
    const kpis = useMemo(() => countActesParCategorie(filtrees), [filtrees]);

    const hasFilters = Boolean(
        filtreDebut || filtreFin || filtreType || filtreStatut,
    );

    const reinitialiserFiltres = () => {
        setFiltreDebut("");
        setFiltreFin("");
        setFiltreType("");
        setFiltreStatut("");
    };

    // Répartition sur le DERNIER statut de chaque acte (mêmes règles que les KPIs).
    const statusRows = [
        { key: "en_cours", label: "En cours", color: "orange", count: kpis.en_cours || 0 },
        { key: "succes", label: "Succès", color: "green", count: kpis.succes || 0 },
        { key: "echec", label: "Échec", color: "red", count: kpis.echec || 0 },
    ];

    const totalStatusCount = statusRows.reduce((sum, row) => sum + row.count, 0);

    return (
        <div>
            {/* Barre de filtres dédiée : chaque changement recalcule
                dynamiquement les KPIs, l'anneau et la répartition. */}
            <div
                className="panel"
                style={{
                    marginBottom: 16,
                    padding: "14px 16px",
                    display: "flex",
                    flexWrap: "wrap",
                    alignItems: "flex-end",
                    gap: 12,
                }}
            >
                <div style={{ display: "flex", flexDirection: "column", gap: 4 }}>
                    <label htmlFor="stats-filtre-debut" style={{ fontSize: 11, fontWeight: 700, opacity: 0.7 }}>
                        Du
                    </label>
                    <input
                        id="stats-filtre-debut"
                        type="date"
                        value={filtreDebut}
                        max={filtreFin || undefined}
                        onChange={(e) => setFiltreDebut(e.target.value)}
                        style={filterInputStyle}
                    />
                </div>
                <div style={{ display: "flex", flexDirection: "column", gap: 4 }}>
                    <label htmlFor="stats-filtre-fin" style={{ fontSize: 11, fontWeight: 700, opacity: 0.7 }}>
                        Au
                    </label>
                    <input
                        id="stats-filtre-fin"
                        type="date"
                        value={filtreFin}
                        min={filtreDebut || undefined}
                        onChange={(e) => setFiltreFin(e.target.value)}
                        style={filterInputStyle}
                    />
                </div>
                <div style={{ display: "flex", flexDirection: "column", gap: 4 }}>
                    <label htmlFor="stats-filtre-type" style={{ fontSize: 11, fontWeight: 700, opacity: 0.7 }}>
                        Type d'acte / annonce
                    </label>
                    <select
                        id="stats-filtre-type"
                        value={filtreType}
                        onChange={(e) => setFiltreType(e.target.value)}
                        style={filterInputStyle}
                    >
                        <option value="">Tous les types</option>
                        {allTypes.map((type) => (
                            <option key={type} value={type}>
                                {prettyType(type)}
                            </option>
                        ))}
                    </select>
                </div>
                <div style={{ display: "flex", flexDirection: "column", gap: 4 }}>
                    <label htmlFor="stats-filtre-statut" style={{ fontSize: 11, fontWeight: 700, opacity: 0.7 }}>
                        Statut
                    </label>
                    <select
                        id="stats-filtre-statut"
                        value={filtreStatut}
                        onChange={(e) => setFiltreStatut(e.target.value)}
                        style={filterInputStyle}
                    >
                        <option value="">Tous les statuts</option>
                        <option value="en_cours">En cours</option>
                        <option value="succes">Succès</option>
                        <option value="echec">Échec</option>
                    </select>
                </div>
                {hasFilters && (
                    <button
                        type="button"
                        onClick={reinitialiserFiltres}
                        style={resetButtonStyle}
                    >
                        Réinitialiser
                    </button>
                )}
                <div style={{ marginLeft: "auto", fontSize: 12, opacity: 0.75 }}>
                    <strong style={{ fontWeight: 700 }}>{kpis.total}</strong>{" "}
                    demande{kpis.total > 1 ? "s" : ""} correspondante
                    {kpis.total > 1 ? "s" : ""} aux filtres
                    {hasFilters && ` (sur ${stats.total} au total)`}
                </div>
            </div>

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
                        const count = filtrees.filter(
                            (a) => a.type_acte === type,
                        ).length;
                        const pct = kpis.total
                            ? Math.round(
                                  (count / kpis.total) * 100,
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
                                    strokeDasharray={`${kpis.total ? Math.round((kpis.succes / kpis.total) * 100) : 0}, 100`}
                                    strokeLinecap="round"
                                />
                            </svg>
                            <div className="rate-center">
                                <div className="rate-pct">
                                    {kpis.total
                                        ? Math.round(
                                              (kpis.succes /
                                                  kpis.total) *
                                                  100,
                                          )
                                        : 0}
                                    %
                                </div>
                                <div className="rate-lbl">
                                    Succès
                                </div>
                            </div>
                        </div>
                    </div>
                    <div className="rate-rows">
                        {statusRows.map((row) => (
                            <div key={row.key} className="rate-row">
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
                                Total classé (en cours + succès + échec)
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
                                {kpis.total}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </div>
    );
}
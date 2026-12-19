import { useMemo, useState } from "react";

// Créneau de cérémonie : libellés lisibles plutôt que les codes bruts
// stockés dans details.ceremonie_creneau (« matin », « apres_midi »).
function ceremonyCreneauLabel(value) {
    if (value === "matin") return "Matin (09h – 10h)";
    if (value === "apres_midi") return "Après-midi (15h – 16h)";
    return value || "—";
}

// Nom du conjoint(e) du futur époux, quel que soit le jeu de champs rempli
// dans details (conjoint_prenom/nom, epoux_prenom/nom, conjoint_1/2).
function ceremonyConjointName(acte) {
    const d = acte?.details || {};
    return (
        [d.conjoint_prenom, d.conjoint_nom].filter(Boolean).join(" ") ||
        [d.epoux_prenom, d.epoux_nom].filter(Boolean).join(" ") ||
        [d.conjoint_1, d.conjoint_2].filter(Boolean).join(" ") ||
        ""
    );
}

export default function DatesTab({
    ceremonyActs,
    ceremonyHistoryRows,
    selectedCeremonyIds,
    allCeremonySelected,
    processing,
    toggleSelectAllCeremony,
    clearCeremonySelection,
    approveSelectedCeremony,
    toggleCeremonySelect,
    openModal,
    onDetail,
    formatDate,
    formatDateTime,
    ceremonyStatusLabel,
}) {
    const ROWS_PER_PAGE = 10;
    const [page, setPage]               = useState(1);
    const [search, setSearch]           = useState("");
    const [filterClasse, setFilterClasse] = useState("");
    const [filterStatut, setFilterStatut] = useState("");
    // Filtre de période (du / au) appliqué à la date choisie pour la cérémonie.
    const [filterDebut, setFilterDebut] = useState("");
    const [filterFin, setFilterFin]     = useState("");

    // Valeurs uniques pour les filtres
    const uniqueClasses = useMemo(() => (
        [...new Set(ceremonyHistoryRows.map((r) => r.classeName).filter(Boolean))].sort()
    ), [ceremonyHistoryRows]);

    const uniqueStatuts = useMemo(() => (
        [...new Set(ceremonyHistoryRows.map((r) => r.ceremonyStatut).filter(Boolean))].sort()
    ), [ceremonyHistoryRows]);

    // Filtrage
    const filteredRows = useMemo(() => {
        const q = search.trim().toLowerCase();
        return ceremonyHistoryRows.filter((row) => {
            const bySearch = !q || [
                row.memberName, row.reference, row.fianceName, row.witnesses,
            ].some((v) => String(v ?? "").toLowerCase().includes(q));
            const byClasse = !filterClasse || row.classeName === filterClasse;
            const byStatut = !filterStatut || row.ceremonyStatut === filterStatut;
            // Période du/au comparée sur la date choisie (AAAA-MM-JJ).
            const dateChoisie = String(row.dateChosen ?? "").slice(0, 10);
            const byDebut = !filterDebut || !dateChoisie || dateChoisie >= filterDebut;
            const byFin   = !filterFin   || !dateChoisie || dateChoisie <= filterFin;
            return bySearch && byClasse && byStatut && byDebut && byFin;
        });
    }, [ceremonyHistoryRows, search, filterClasse, filterStatut, filterDebut, filterFin]);

    const totalPages = Math.max(1, Math.ceil(filteredRows.length / ROWS_PER_PAGE));
    const safePage   = Math.min(page, totalPages);
    const pagedRows  = filteredRows.slice((safePage - 1) * ROWS_PER_PAGE, safePage * ROWS_PER_PAGE);

    const resetPage = () => setPage(1);

    const inputStyle = {
        height: 34,
        border: "1px solid #e0e0ec",
        borderRadius: 7,
        padding: "0 10px",
        fontSize: 12,
        outline: "none",
        background: "#fafafa",
        color: "#1a1a2e",
    };

    return (
        <div className="date-tab-root">
            <section className="date-section-panel">
                <div className="date-shell">
                    <div className="date-shell-head">
                        <div>
                            <div className="date-shell-title">
                                Dates proposées en attente
                                conducteur
                            </div>
                            <div className="date-shell-sub">
                                Vérifiez les dates soumises par
                                les responsables avant
                                transmission au pasteur.
                            </div>
                        </div>
                        <div className="date-shell-tools">
                            <button
                                type="button"
                                className="btn-bulk"
                                onClick={
                                    toggleSelectAllCeremony
                                }
                                disabled={
                                    ceremonyActs.length === 0
                                }
                            >
                                {allCeremonySelected
                                    ? "Désélectionner"
                                    : "Tout sélectionner"}
                            </button>
                            <button
                                type="button"
                                className="btn-bulk"
                                onClick={clearCeremonySelection}
                                disabled={
                                    selectedCeremonyIds.size ===
                                    0
                                }
                            >
                                Effacer
                            </button>
                            <button
                                type="button"
                                className="btn-bulk btn-bulk-violet"
                                onClick={
                                    approveSelectedCeremony
                                }
                                disabled={
                                    selectedCeremonyIds.size ===
                                        0 || processing
                                }
                            >
                                Valider la sélection
                            </button>
                            <div className="date-shell-count">
                                {ceremonyActs.length} dossier
                                {ceremonyActs.length > 1
                                    ? "s"
                                    : ""}
                            </div>
                        </div>
                    </div>
                    {ceremonyActs.length === 0 ? (
                        <div className="empty-state">
                            <svg
                                width="32"
                                height="32"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth="1.2"
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M6 2h12a2 2 0 012 2v16a2 2 0 01-2 2H6a2 2 0 01-2-2V4a2 2 0 012-2z"
                                />
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M6 10h12"
                                />
                            </svg>
                            <div className="empty-title">
                                Aucune date de mariage choisie
                            </div>
                            <div className="empty-sub">
                                Les responsables pourront
                                proposer une date une fois leur
                                dossier validé.
                            </div>
                        </div>
                    ) : (
                        <div className="date-grid">
                            {ceremonyActs.map((acte) => {
                                const statut =
                                    acte.details
                                        ?.ceremonie_statut;
                                return (
                                    <article
                                        className="date-card"
                                        key={acte.id}
                                    >
                                        <label className="date-card-check">
                                            <input
                                                type="checkbox"
                                                checked={selectedCeremonyIds.has(
                                                    acte.id,
                                                )}
                                                onChange={() =>
                                                    toggleCeremonySelect(
                                                        acte.id,
                                                    )
                                                }
                                            />
                                            <span>
                                                Sélectionner
                                            </span>
                                        </label>
                                        <div className="date-card-main">
                                            <div className="date-card-heading">
                                                <div className="date-card-title">
                                                    {/* Membre concerné */}
                                                    {acte.membre?.prenom} {acte.membre?.nom}
                                                </div>
                                                <div className="date-card-ref">
                                                    {acte.reference || "Référence indisponible"}
                                                </div>
                                            </div>
                                            <span
                                                className={`badge ${
                                                    statut &&
                                                    statut.includes("REFUSEE")
                                                        ? "badge-refuse"
                                                        : "badge-valide"
                                                }`}
                                            >
                                                <span className="badge-dot" />
                                                {ceremonyStatusLabel(statut)}
                                            </span>
                                        </div>
                                        {/* Date + créneau en pastille lisible,
                                            créneau traduit en libellé clair. */}
                                        <div className="date-card-meta">
                                            {formatDate(
                                                acte.date_souhaitee,
                                            )}
                                            <span className="date-card-sep">
                                                •
                                            </span>
                                            {ceremonyCreneauLabel(
                                                acte.details
                                                    ?.ceremonie_creneau,
                                            )}
                                        </div>
                                        <div className="date-card-body">
                                            <div className="date-card-field">
                                                <span className="date-card-label">
                                                    Classe
                                                </span>
                                                <span className="date-card-value">
                                                    {acte.classe?.nom || "—"}
                                                </span>
                                            </div>
                                            {/* Conjoint(e) mis en avant : le couple
                                                concerné est l'information clé. */}
                                            <div className="date-card-field">
                                                <span className="date-card-label">
                                                    Conjoint(e)
                                                </span>
                                                <span
                                                    className={
                                                        ceremonyConjointName(
                                                            acte,
                                                        )
                                                            ? "date-card-value date-card-couple"
                                                            : "date-card-value"
                                                    }
                                                >
                                                    {ceremonyConjointName(
                                                        acte,
                                                    ) || "—"}
                                                </span>
                                            </div>
                                            <div className="date-card-field">
                                                <span className="date-card-label">
                                                    Lieu
                                                </span>
                                                <span className="date-card-value">
                                                    {acte
                                                        .details
                                                        ?.lieu_ceremonie ||
                                                        acte.details?.lieu ||
                                                        "—"}
                                                </span>
                                            </div>
                                            <div className="date-card-field">
                                                <span className="date-card-label">
                                                    Témoins
                                                </span>
                                                <span className="date-card-value">
                                                    {acte
                                                        .details
                                                        ?.temoins ||
                                                        [
                                                            acte
                                                                .details
                                                                ?.temoin_femme,
                                                            acte
                                                                .details
                                                                ?.temoin_homme,
                                                        ]
                                                            .filter(
                                                                Boolean,
                                                            )
                                                            .join(
                                                                " / ",
                                                            ) ||
                                                        "—"}
                                                </span>
                                            </div>
                                        </div>
                                        <div className="date-card-actions">
                                            {/* Ouvre la modale de détails complète
                                                (ActeDetailsModal : conjoint(e), témoins,
                                                créneau, lieu, dates avec heure, historique) */}
                                            {onDetail && (
                                                <button
                                                    className="btn-see date-card-button"
                                                    type="button"
                                                    onClick={() => onDetail(acte.id)}
                                                >
                                                    Voir détails
                                                </button>
                                            )}
                                            {/* Action principale de la carte :
                                                style dégradé violet, bord à bord. */}
                                            <button
                                                className="btn-see date-card-button date-card-button-primary"
                                                type="button"
                                                onClick={() =>
                                                    openModal(
                                                        "ceremony",
                                                        acte,
                                                    )
                                                }
                                            >
                                                Voir la date
                                                choisie
                                            </button>
                                        </div>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </div>
            </section>

            <section className="date-section-panel date-section-history">
                <div className="date-history-shell">
                    <div className="date-history-head">
                        <div>
                            <div className="date-history-title">
                                Historique des dates validées
                                par le conducteur
                            </div>
                            <div className="date-history-sub">
                                Uniquement les membres de votre
                                classe dont la date a été
                                validée et transmise par vous.
                            </div>
                        </div>
                        <div className="date-history-count">
                            {ceremonyHistoryRows.length} date
                            {ceremonyHistoryRows.length > 1
                                ? "s"
                                : ""}
                        </div>
                    </div>

                    {/* Recherche + Filtres — TOUJOURS affichés, même à 0 résultat */}
                    <div style={{ display: "flex", gap: 8, flexWrap: "wrap", margin: "12px 0 10px" }}>
                            {/* Recherche */}
                            <div style={{ position: "relative", flex: "1 1 180px", minWidth: 160 }}>
                                <svg
                                    width="13" height="13" fill="none" viewBox="0 0 24 24"
                                    stroke="#aaa" strokeWidth="2"
                                    style={{ position: "absolute", left: 8, top: "50%", transform: "translateY(-50%)" }}
                                >
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 105 11a6 6 0 0012 0z" />
                                </svg>
                                <input
                                    type="text"
                                    placeholder="Rechercher (nom, référence, fiancé…)"
                                    value={search}
                                    onChange={(e) => { setSearch(e.target.value); resetPage(); }}
                                    style={{ ...inputStyle, paddingLeft: 26, width: "100%", boxSizing: "border-box" }}
                                />
                            </div>

                            {/* Filtre classe */}
                            <select
                                value={filterClasse}
                                onChange={(e) => { setFilterClasse(e.target.value); resetPage(); }}
                                style={{ ...inputStyle, flex: "0 1 150px", cursor: "pointer" }}
                            >
                                <option value="">Toutes les classes</option>
                                {uniqueClasses.map((c) => (
                                    <option key={c} value={c}>{c}</option>
                                ))}
                            </select>

                            {/* Filtre statut */}
                            <select
                                value={filterStatut}
                                onChange={(e) => { setFilterStatut(e.target.value); resetPage(); }}
                                style={{ ...inputStyle, flex: "0 1 150px", cursor: "pointer" }}
                            >
                                <option value="">Tous les statuts</option>
                                {uniqueStatuts.map((s) => (
                                    <option key={s} value={s}>{ceremonyStatusLabel(s)}</option>
                                ))}
                            </select>

                            {/* Filtre de période : du */}
                            <input
                                type="date"
                                aria-label="Dates à partir du"
                                value={filterDebut}
                                onChange={(e) => { setFilterDebut(e.target.value); resetPage(); }}
                                style={{ ...inputStyle, flex: "0 1 140px", cursor: "pointer" }}
                            />
                            {/* Filtre de période : au */}
                            <input
                                type="date"
                                aria-label="Dates jusqu'au"
                                value={filterFin}
                                onChange={(e) => { setFilterFin(e.target.value); resetPage(); }}
                                style={{ ...inputStyle, flex: "0 1 140px", cursor: "pointer" }}
                            />

                            {/* Réinitialiser */}
                            {(search || filterClasse || filterStatut || filterDebut || filterFin) && (
                                <button
                                    type="button"
                                    onClick={() => { setSearch(""); setFilterClasse(""); setFilterStatut(""); setFilterDebut(""); setFilterFin(""); resetPage(); }}
                                    style={{
                                        height: 34,
                                        border: "1px solid #e0e0ec",
                                        borderRadius: 7,
                                        padding: "0 10px",
                                        fontSize: 11,
                                        background: "#fff",
                                        color: "#e24b4a",
                                        cursor: "pointer",
                                        fontWeight: 600,
                                        whiteSpace: "nowrap",
                                    }}
                                >
                                    Réinitialiser
                                </button>
                            )}

                            <span style={{ fontSize: 11, color: "#aaa", alignSelf: "center", whiteSpace: "nowrap" }}>
                                {filteredRows.length} résultat{filteredRows.length !== 1 ? "s" : ""}
                            </span>
                        </div>

                    {ceremonyHistoryRows.length === 0 ? (
                        <div className="empty empty-history">
                            Aucune date validée par le
                            conducteur.
                        </div>
                    ) : filteredRows.length === 0 ? (
                        <div className="empty empty-history">
                            Aucun résultat pour cette recherche.
                        </div>
                    ) : (
                        <>
                            <div className="table-scroll date-history-table-scroll">
                                <table className="history-table">
                                    <thead>
                                        <tr>
                                            <th>N</th>
                                            <th>Référence</th>
                                            <th>Membre concerné</th>
                                            <th>Classe</th>
                                            <th>Fiancé / fiancée</th>
                                            <th>Témoin(s)</th>
                                            <th>Date choisie</th>
                                            <th>Transmise le</th>
                                            <th>Statut</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {pagedRows.map((row, idx) => (
                                            <tr
                                                key={row.rowKey}
                                                /* Clic sur la ligne → modale de détails
                                                   complète du dossier (ActeDetailsModal). */
                                                onClick={
                                                    onDetail && row.id
                                                        ? () => onDetail(row.id)
                                                        : undefined
                                                }
                                                style={{
                                                    cursor:
                                                        onDetail && row.id
                                                            ? "pointer"
                                                            : "default",
                                                }}
                                                title={
                                                    onDetail && row.id
                                                        ? "Voir les détails du dossier"
                                                        : undefined
                                                }
                                            >
                                                <td>{(safePage - 1) * ROWS_PER_PAGE + idx + 1}</td>
                                                <td>{row.reference}</td>
                                                <td>{row.memberName}</td>
                                                <td>{row.classeName}</td>
                                                <td>{row.fianceName}</td>
                                                <td>{row.witnesses}</td>
                                                <td>{formatDate(row.dateChosen)}</td>
                                                <td>{formatDateTime(row.conducteurValidatedAt)}</td>
                                                <td>{ceremonyStatusLabel(row.ceremonyStatut)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            {/* Pagination */}
                            {totalPages > 1 && (
                                <div style={{ display: "flex", justifyContent: "center", alignItems: "center", gap: 12, marginTop: 16 }}>
                                    <button
                                        type="button"
                                        className="pager-btn"
                                        onClick={() => setPage((p) => Math.max(1, p - 1))}
                                        disabled={safePage === 1}
                                    >
                                        Précédent
                                    </button>
                                    <span style={{ fontWeight: 500 }}>
                                        Page {safePage} / {totalPages}
                                    </span>
                                    <button
                                        type="button"
                                        className="pager-btn"
                                        onClick={() => setPage((p) => Math.min(totalPages, p + 1))}
                                        disabled={safePage === totalPages}
                                    >
                                        Suivant
                                    </button>
                                </div>
                            )}
                        </>
                    )}
                </div>
            </section>
        </div>
    );
}

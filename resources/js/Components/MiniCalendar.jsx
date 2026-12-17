import { useEffect, useMemo, useState } from "react";
import { ArrowRight, ChevronLeft, ChevronRight } from "lucide-react";

const DAY_NAMES = ["Dim", "Lun", "Mar", "Mer", "Jeu", "Ven", "Sam"];

const parseDate = (value) => {
    if (!value) {
        return null;
    }
    if (value instanceof Date) {
        return value;
    }
    const parsed = new Date(value);
    return Number.isNaN(parsed.valueOf()) ? null : parsed;
};

const formatKey = (value) => {
    const date = parseDate(value);
    if (!date) {
        return null;
    }
    return date.toISOString().slice(0, 10);
};

const formatLabel = (value) => {
    const date = parseDate(value);
    if (!date) {
        return "";
    }
    return date.toLocaleDateString("fr-FR", {
        weekday: "long",
        day: "numeric",
        month: "long",
    });
};

const STATUT_LABELS = {
    SOUMISE: "Soumise",
    EN_ATTENTE_CONDUCTEUR: "En attente conducteur",
    TRANSMISE_AU_PASTEUR: "Transmise au pasteur",
    VALIDEE: "Validée",
    PUBLIEE: "Publiée",
    ARCHIVEE: "Archivée",
    CELEBRE: "Célébré",
    TERMINE: "Terminé",
    REFUSEE_PAR_CONDUCTEUR: "Refusée (conducteur)",
    REFUSEE_PAR_PASTEUR: "Refusée (pasteur)",
};

const formatStatus = (statut) => {
    if (!statut) return "";
    return STATUT_LABELS[statut] ?? statut
        .toLowerCase()
        .split("_")
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(" ");
};

const STYLES = {
    container: {
        border: "1px solid #e5e7eb",
        borderRadius: 14,
        padding: 16,
        background: "#ffffff",
        boxShadow: "0 18px 45px rgba(15, 23, 42, 0.08)",
    },
    header: {
        display: "flex",
        justifyContent: "space-between",
        alignItems: "center",
        marginBottom: 10,
    },
    title: {
        fontSize: 16,
        fontWeight: 700,
        color: "#1f2937",
    },
    subtitle: {
        fontSize: 13,
        color: "#6b7280",
        marginTop: 2,
    },
    nav: {
        display: "flex",
        gap: 6,
    },
    navButton: {
        border: "1px solid #d1d5db",
        background: "#f9fafb",
        borderRadius: 8,
        padding: "4px 10px",
        fontSize: 13,
        fontWeight: 700,
        cursor: "pointer",
        color: "#1f2937",
    },
    grid: {
        display: "grid",
        gridTemplateColumns: "repeat(7, minmax(0, 1fr))",
        gap: 6,
        marginBottom: 10,
    },
    dayLabel: {
        textAlign: "center",
        fontSize: 11,
        fontWeight: 700,
        color: "#9ca3af",
    },
    cell: {
        minHeight: 38,
        borderRadius: 10,
        border: "1px solid transparent",
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        fontWeight: 700,
        fontSize: 14,
        cursor: "pointer",
        position: "relative",
        background: "#f8fafc",
        color: "#111827",
        transition: "background .15s, border .15s",
    },
    cellInactive: {
        background: "transparent",
        color: "#d1d5db",
        cursor: "default",
    },
    cellSelected: {
        background: "#5b3faf",
        color: "#ffffff",
        border: "1px solid #5b3faf",
    },
    dot: {
        width: 6,
        height: 6,
        borderRadius: "50%",
        background: "#16a34a",
        position: "absolute",
        right: 8,
        bottom: 6,
    },
    detail: {
        borderTop: "1px solid #e5e7eb",
        paddingTop: 12,
    },
    detailTitle: {
        fontSize: 13,
        fontWeight: 700,
        color: "#1f2937",
        marginBottom: 6,
    },
    emptyState: {
        fontSize: 12,
        color: "#6b7280",
    },
    eventList: {
        display: "flex",
        flexDirection: "column",
        gap: 8,
        maxHeight: 200,
        overflowY: "auto",
        paddingRight: 4,
    },
    eventItem: {
        borderRadius: 10,
        border: "1px solid #e5e7eb",
        padding: "10px 12px",
        background: "#f8fafc",
    },
    eventLabel: {
        fontSize: 13,
        fontWeight: 700,
        color: "#111827",
        marginBottom: 2,
    },
    eventMeta: {
        fontSize: 12,
        color: "#475569",
    },
};

/**
 * Mini-calendrier mensuel avec liste des événements du jour sélectionné.
 *
 * Deux modes d'affichage du mois :
 *  - libre (défaut) : le composant gère son propre mois via ses boutons ← / →
 *    (et se cale sur highlightId s'il est fourni) ;
 *  - contrôlé (`month` fourni) : le mois affiché vient du parent, les boutons
 *    internes sont masqués pour éviter une double navigation, et chaque clic
 *    sur les flèches du parent doit passer par `onMonthChange`.
 */
export default function MiniCalendar({
    events = [],
    highlightId = null,
    title = "Calendrier",
    onEventClick = null,
    month = null,
    onMonthChange = null,
}) {
    const moisControle = month instanceof Date && !Number.isNaN(month.valueOf());
    const eventsByDate = useMemo(() => {
        const grouped = {};
        events.forEach((event) => {
            const key = formatKey(event.date);
            if (!key) return;
            if (!grouped[key]) {
                grouped[key] = [];
            }
            grouped[key].push(event);
        });
        return grouped;
    }, [events]);

    const eventsById = useMemo(() => {
        const map = {};
        events.forEach((event) => {
            if (!event?.id) return;
            const dateValue = parseDate(event.date);
            const key = formatKey(event.date);
            if (!key || !dateValue) return;
            map[event.id] = { dateKey: key, dateValue };
        });
        return map;
    }, [events]);

    const sortedKeys = useMemo(() => {
        return Object.keys(eventsByDate).sort();
    }, [eventsByDate]);

    const defaultKey = sortedKeys[0] || null;
    const todayKey = formatKey(new Date());

    const computeInitialState = () => {
        // Si highlightId est fourni, l'utiliser
        if (highlightId && eventsById[highlightId]) {
            const { dateKey, dateValue } = eventsById[highlightId];
            return {
                selectedDate: dateKey,
                currentMonth: new Date(dateValue.getFullYear(), dateValue.getMonth(), 1),
            };
        }

        // Sinon calculer le fallback
        if (sortedKeys.length === 0) {
            return { selectedDate: null, currentMonth: new Date() };
        }

        // Compute fallback date
        const computedFallback = (() => {
            if (todayKey && eventsByDate[todayKey]?.length) {
                return todayKey;
            }
            if (todayKey) {
                return (
                    sortedKeys.find((key) => key >= todayKey) ||
                    sortedKeys[sortedKeys.length - 1]
                );
            }
            return sortedKeys[sortedKeys.length - 1];
        })();

        const fallback = computedFallback || defaultKey;

        if (fallback) {
            const parsed = parseDate(fallback);
            return {
                selectedDate: fallback,
                currentMonth: parsed
                    ? new Date(parsed.getFullYear(), parsed.getMonth(), 1)
                    : new Date(),
            };
        }

        return { selectedDate: null, currentMonth: new Date() };
    };

    const [moisInterne, setMoisInterne] = useState(() => computeInitialState().currentMonth);
    const [selectedDate, setSelectedDate] = useState(() => computeInitialState().selectedDate);

    // Mode contrôlé : le mois affiché vient du parent (CalendarTab synchronisé).
    // Mémoïsé pour que la grille du mois ne reconstruise pas ses cellules à chaque rendu.
    const currentMonth = useMemo(
        () => (moisControle ? new Date(month.getFullYear(), month.getMonth(), 1) : moisInterne),
        [moisControle, month, moisInterne],
    );

    // Synchroniser avec highlightId quand il change (mode libre uniquement)
    useEffect(() => {
        if (moisControle) return;
        if (highlightId && eventsById[highlightId]) {
            const { dateKey, dateValue } = eventsById[highlightId];
            // eslint-disable-next-line react-hooks/set-state-in-effect
            setSelectedDate(dateKey);

            setMoisInterne(
                new Date(dateValue.getFullYear(), dateValue.getMonth(), 1),
            );
        }
    }, [moisControle, month, highlightId, eventsById]);

    const selectedEvents = selectedDate ? eventsByDate[selectedDate] || [] : [];

    const handleMonthChange = (delta) => {
        if (moisControle) {
            // Mode contrôlé : c'est le parent qui change de mois (et applique
            // éventuellement son filtre serveur) — aucun état local modifié.
            if (onMonthChange) {
                onMonthChange(
                    new Date(currentMonth.getFullYear(), currentMonth.getMonth() + delta, 1),
                );
            }
            return;
        }
        setMoisInterne((prev) => new Date(prev.getFullYear(), prev.getMonth() + delta, 1));
    };

    const getMonthCells = useMemo(() => {
        const month = currentMonth.getMonth();
        const year = currentMonth.getFullYear();
        const firstDay = new Date(year, month, 1);
        const offset = firstDay.getDay();
        const daysInMonth = new Date(year, month + 1, 0).getDate();
        const totalCells = 42;

        return Array.from({ length: totalCells }, (_, index) => {
            const day = index - offset + 1;
            if (day < 1 || day > daysInMonth) {
                return { key: null, label: "", hasEvents: false };
            }
            const dateValue = new Date(year, month, day);
            const key = formatKey(dateValue);
            return {
                key,
                label: day,
                dateValue,
                hasEvents: Boolean(eventsByDate[key]?.length),
            };
        });
    }, [currentMonth, eventsByDate]);

    const monthLabel = currentMonth.toLocaleDateString("fr-FR", {
        month: "long",
        year: "numeric",
    });

    return (
        <div style={STYLES.container}>
            <div style={STYLES.header}>
                <div>
                    <div style={STYLES.title}>{title}</div>
                    <div style={STYLES.subtitle}>{monthLabel}</div>
                </div>
                {!moisControle && (
                    <div style={STYLES.nav}>
                        <button
                            type="button"
                            style={STYLES.navButton}
                            onClick={() => handleMonthChange(-1)}
                        >
                            <ChevronLeft size={16} />
                        </button>
                        <button
                            type="button"
                            style={STYLES.navButton}
                            onClick={() => handleMonthChange(1)}
                        >
                            <ChevronRight size={16} />
                        </button>
                    </div>
                )}
            </div>
            <div style={STYLES.grid}>
                {DAY_NAMES.map((dow) => (
                    <div key={dow} style={STYLES.dayLabel}>
                        {dow}
                    </div>
                ))}
                {getMonthCells.map((cell, index) => {
                    const isSelected = cell.key && cell.key === selectedDate;
                    const baseStyle = { ...STYLES.cell };
                    if (!cell.key) {
                        return (
                            <div
                                key={`empty-${index}`}
                                style={{ ...baseStyle, ...STYLES.cellInactive }}
                            >
                                &nbsp;
                            </div>
                        );
                    }
                    // Correction du warning : ne pas mélanger border et borderColor
                    let style = { ...baseStyle };
                    if (cell.hasEvents) {
                        // On remplace border par borderColor
                        style = {
                            ...style,
                            border: undefined, // retire le raccourci
                            borderColor: "#cbd5f5",
                            borderStyle: "solid",
                            borderWidth: 1,
                        };
                    }
                    if (isSelected) {
                        // On applique le style sélectionné sans borderColor
                        style = {
                            ...style,
                            ...STYLES.cellSelected,
                            borderColor: STYLES.cellSelected.border?.split(" ")[2] || "#5b3faf",
                            borderStyle: "solid",
                            borderWidth: 1,
                        };
                    }
                    return (
                        <button
                            key={`${cell.key}-${index}`}
                            type="button"
                            style={style}
                            onClick={() => setSelectedDate(cell.key)}
                        >
                            {cell.label}
                            {cell.hasEvents && <span style={STYLES.dot} />}
                        </button>
                    );
                })}
            </div>
            <div style={STYLES.detail}>
                <div style={STYLES.detailTitle}>
                    {selectedDate
                        ? `Événements du ${formatLabel(selectedDate)}`
                        : "Sélectionnez une date"}
                </div>
                {selectedEvents.length === 0 ? (
                    <div style={STYLES.emptyState}>
                        Aucun événement enregistré pour cette date.
                    </div>
                ) : (
                    <div style={STYLES.eventList}>
                        {selectedEvents.map((event) => {
                            const conjoint =
                                [event.details?.conjoint_prenom, event.details?.conjoint_nom].filter(Boolean).join(" ") ||
                                [event.details?.epoux_prenom, event.details?.epoux_nom].filter(Boolean).join(" ") ||
                                [event.details?.conjoint_1, event.details?.conjoint_2].filter(Boolean).join(" ") ||
                                "—";
                            const lieu = event.details?.lieu_ceremonie || event.details?.lieu || "—";
                            return (
                            <div
                                key={event.id}
                                style={{
                                    ...STYLES.eventItem,
                                    cursor: onEventClick ? "pointer" : "default",
                                }}
                                onClick={onEventClick ? () => onEventClick(event) : undefined}
                                role={onEventClick ? "button" : undefined}
                                tabIndex={onEventClick ? 0 : undefined}
                                onKeyDown={
                                    onEventClick
                                        ? (e) => {
                                              if (e.key === "Enter" || e.key === " ") {
                                                  e.preventDefault();
                                                  onEventClick(event);
                                              }
                                          }
                                        : undefined
                                }
                                title={onEventClick ? "Voir les détails de la cérémonie" : undefined}
                            >
                                {/* Nom du membre */}
                                <div style={{ fontSize: 13, fontWeight: 700, color: "#111827", marginBottom: 6 }}>
                                    {[event.membre?.prenom, event.membre?.nom].filter(Boolean).join(" ") || "—"}
                                </div>
                                <div style={{ display: "flex", flexDirection: "column", gap: 4, fontSize: 12, color: "#475569" }}>
                                    {/* Classe */}
                                    <div style={{ display: "flex", gap: 6 }}>
                                        <span style={{ color: "#9ca3af", minWidth: 70 }}>Classe</span>
                                        <span style={{ fontWeight: 600, color: "#374151" }}>
                                            {event.classe?.nom || "—"}
                                        </span>
                                    </div>
                                    {/* Conjoint */}
                                    <div style={{ display: "flex", gap: 6 }}>
                                        <span style={{ color: "#9ca3af", minWidth: 70 }}>Conjoint(e)</span>
                                        <span style={{ fontWeight: 600, color: "#374151" }}>
                                            {conjoint}
                                        </span>
                                    </div>
                                    {/* Lieu */}
                                    <div style={{ display: "flex", gap: 6 }}>
                                        <span style={{ color: "#9ca3af", minWidth: 70 }}>Lieu</span>
                                        <span style={{ fontWeight: 600, color: "#374151" }}>
                                            {lieu}
                                        </span>
                                    </div>
                                    {/* Statut */}
                                    <div style={{ marginTop: 4 }}>
                                        <span style={{
                                            display: "inline-flex",
                                            alignItems: "center",
                                            gap: 4,
                                            padding: "2px 10px",
                                            borderRadius: 999,
                                            fontSize: 11,
                                            fontWeight: 600,
                                            background: ["CELEBRE", "TERMINE"].includes(event.statut) ? "#dcfce7" : "#f1f5f9",
                                            color: ["CELEBRE", "TERMINE"].includes(event.statut) ? "#15803d" : "#475569",
                                        }}>
                                            {["CELEBRE", "TERMINE"].includes(event.statut) ? "Terminé" : "En attente"}{" "}
                                            {formatStatus(event.statut)}
                                        </span>
                                    </div>
                                    {onEventClick && (
                                        <div style={{ marginTop: 6, fontSize: 11, fontWeight: 700, color: "#5B3FAF" }}>
                                            Voir les détails <ArrowRight size={14} style={{ display: 'inline', verticalAlign: '-2px' }} />
                                        </div>
                                    )}
                                </div>
                            </div>
                            );
                        })}
                    </div>
                )}
            </div>
        </div>
    );
}

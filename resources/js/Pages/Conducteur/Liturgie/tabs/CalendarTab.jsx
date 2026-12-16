import { useEffect, useState } from "react";
import MiniCalendar from "../../../../Components/MiniCalendar";

const DELAI_RECHERCHE_MS = 400;

// Libellés des statuts de cérémonie (détails.ceremonie_statut) pour le filtre.
const LIBELLES_CEREMONIE = {
    CEREMONIE_SOUMISE_AU_CONDUCTEUR: "Soumise au conducteur",
    CEREMONIE_TRANSMISE_AU_PASTEUR: "Transmise au pasteur",
    CEREMONIE_VALIDEE_PAR_PASTEUR: "Validée par le pasteur",
    CEREMONIE_VALIDE_PAR_PASTEUR: "Validée par le pasteur",
    CEREMONIE_REFUSEE_PAR_PASTEUR: "Refusée par le pasteur",
    CEREMONIE_REFUSEE_PAR_CONDUCTEUR: "Refusée par le conducteur",
};

export default function CalendarTab({
    calendarEvents,
    onFilter,
    onReset,
    onDetail,
    filters = {},
    hasFilters = false,
    total = 0,
}) {
    // Sélecteur « mois » : la période affichée (et donc filtrée côté serveur).
    const [month, setMonth] = useState(() => new Date());

    // Filtre « statut de cérémonie » : appliqué localement aux événements
    // déjà renvoyés par le serveur (la recherche et la période restent serveur).
    const [filterStatut, setFilterStatut] = useState("");
    const statutsUniques = [
        ...new Set(
            calendarEvents
                .map((e) => e.ceremonie_statut)
                .filter(Boolean),
        ),
    ].sort();
    const evenementsFiltres = filterStatut
        ? calendarEvents.filter(
              (e) => (e.ceremonie_statut || "") === filterStatut,
          )
        : calendarEvents;

    // Recherche serveur déboucée : on n'interroge qu'après une pause de saisie.
    const [recherche, setRecherche] = useState(filters.q || "");
    useEffect(() => {
        if (recherche.trim() === (filters.q || "")) return undefined;
        const minuteur = setTimeout(
            () => onFilter?.({ q: recherche.trim() }),
            DELAI_RECHERCHE_MS,
        );
        return () => clearTimeout(minuteur);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [recherche]);
    // Si le filtre est remis à zéro depuis le parent (bouton Réinitialiser),
    // la saisie locale suit la valeur serveur — ajustement pendant le rendu
    // (pattern officiel React « ajuster l'état quand des props changent »),
    // sans effet ni setState en cascade.
    const [qServeur, setQServeur] = useState(filters.q || "");
    if ((filters.q || "") !== qServeur) {
        setQServeur(filters.q || "");
        setRecherche(filters.q || "");
    }

    // Applique une période (début/fin) au filtre serveur. Source unique pour
    // Précédent / Suivant / Mois courant : le MiniCalendar est ensuite piloté
    // par cet état `month` (mode contrôlé), donc tout reste synchronisé.
    const appliquerPeriode = (cible) => {
        setMonth(cible);
        const y = cible.getFullYear();
        const m = String(cible.getMonth() + 1).padStart(2, "0");
        const dernierJour = new Date(y, cible.getMonth() + 1, 0).getDate();
        onFilter?.({ debut: `${y}-${m}-01`, fin: `${y}-${m}-${String(dernierJour).padStart(2, "0")}` });
    };

    const changerMois = (delta) =>
        appliquerPeriode(new Date(month.getFullYear(), month.getMonth() + delta, 1));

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
        <div className="calendar-tab-root">
            {/* Filtres dédiés du calendrier : recherche conjoint/membre + mois affiché */}
            <div
                className="panel"
                style={{ padding: "12px 14px", marginBottom: 16, display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }}
            >
                <div style={{ position: "relative", flex: "1 1 200px", minWidth: 180 }}>
                    <svg
                        width="13" height="13" fill="none" viewBox="0 0 24 24"
                        stroke="#aaa" strokeWidth="2"
                        style={{ position: "absolute", left: 8, top: "50%", transform: "translateY(-50%)" }}
                    >
                        <path strokeLinecap="round" strokeLinejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 105 11a6 6 0 0012 0z" />
                    </svg>
                    <input
                        type="text"
                        placeholder="Rechercher un conjoint ou un membre…"
                        maxLength={100}
                        value={recherche}
                        onChange={(e) => setRecherche(e.target.value)}
                        aria-label="Rechercher un conjoint ou un membre"
                        style={{ ...inputStyle, paddingLeft: 26, width: "100%", boxSizing: "border-box" }}
                    />
                </div>
                {/* Filtre statut de cérémonie (local) */}
                <select
                    value={filterStatut}
                    onChange={(e) => setFilterStatut(e.target.value)}
                    aria-label="Filtrer par statut de cérémonie"
                    style={{ ...inputStyle, flex: "0 1 170px", cursor: "pointer" }}
                >
                    <option value="">Tous les statuts</option>
                    {statutsUniques.map((s) => (
                        <option key={s} value={s}>
                            {LIBELLES_CEREMONIE[s] || s}
                        </option>
                    ))}
                </select>
                <button
                    type="button"
                    className="pager-btn"
                    onClick={() => changerMois(-1)}
                    aria-label="Mois précédent"
                >
                    ← Précédent
                </button>
                <span style={{ fontWeight: 700, color: "#1f2937", textTransform: "capitalize", minWidth: 130, textAlign: "center" }}>
                    {month.toLocaleDateString("fr-FR", { month: "long", year: "numeric" })}
                </span>
                <button
                    type="button"
                    className="pager-btn"
                    onClick={() => changerMois(1)}
                    aria-label="Mois suivant"
                >
                    Suivant →
                </button>
                <button
                    type="button"
                    className="pager-btn"
                    onClick={() => appliquerPeriode(new Date())}
                >
                    Mois courant
                </button>
                {(hasFilters || filterStatut) && (
                    <button
                        type="button"
                        onClick={() => {
                            setFilterStatut("");
                            onReset?.();
                        }}
                        style={{ ...inputStyle, border: "1px solid #e0e0ec", background: "#fff", color: "#e24b4a", cursor: "pointer", fontWeight: 600 }}
                    >
                        Réinitialiser
                    </button>
                )}
                <span style={{ fontSize: 11, color: "#aaa", marginLeft: "auto", whiteSpace: "nowrap" }}>
                    {evenementsFiltres.length} événement{evenementsFiltres.length > 1 ? "s" : ""}
                    {total !== evenementsFiltres.length ? ` sur ${total}` : ""} sur la période
                </span>
            </div>
            {/* MiniCalendar piloté par l'état `month` ci-dessus (mode contrôlé) :
                Précédent / Suivant / Mois courant changent immédiatement le mois
                affiché ET la période serveur, sans double navigation. Le compteur
                reflète les événements du mois affiché (filtre statut local inclus).
                Un clic sur un événement ouvre la modale de détails complète
                (ActeDetailsModal via Index). */}
            <MiniCalendar
                events={evenementsFiltres}
                title="Calendrier des mariages"
                /* MiniCalendar passe l'objet événement complet (forme allégée du
                   calendrier serveur) alors qu'`onDetail` (ouvrirDetailParId) attend
                   l'identifiant pour retrouver le dossier complet dans `localActes` :
                   on normalise ici pour que le clic « Voir détails » ouvre bien la
                   modale ActeDetailsModal. */
                onEventClick={onDetail ? (event) => onDetail(event?.id ?? event) : undefined}
                month={month}
                onMonthChange={appliquerPeriode}
            />
        </div>
    );
}

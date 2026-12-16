import { useEffect, useState } from "react";
import { ChevronLeft, ChevronRight, Loader2, Search } from "lucide-react";
import UnifiedActeCard from "./UnifiedActeCard";

const OPTIONS_TYPE = [
    {
        groupe: "Actes liturgiques",
        options: [
            ["bapteme", "Baptême"],
            ["premiere_communion", "Première communion"],
            ["bapteme_premiere_communion", "Baptême & Première communion"],
            ["confirmation", "Confirmation"],
            ["mariage", "Mariage"],
            ["naissance", "Présentation d'enfant"],
            ["deces", "Décès"],
        ],
    },
    {
        groupe: "Demandes de prière",
        options: [
            ["priere", "Prière d'intercession"],
            ["grace", "Action de grâce"],
            ["generale", "Demande de prière générale"],
            ["felicitations", "Félicitations"],
        ],
    },
];

const OPTIONS_STATUT = [
    ["en_cours", "En cours"],
    ["succes", "Abouties (validées, publiées, célébrées)"],
    ["echec", "Refusées ou annulées"],
];

const DELAI_RECHERCHE_MS = 400;

/** Libellé numérique d'un lien de pagination Laravel (« 1 », « 2 »). */
const estLienNumerique = (lien) => /^\d+$/.test(String(lien.label).trim());

/**
 * Flux unifié « Mes actes » : filtres appliqués côté serveur, cartes uniformes,
 * pagination Laravel (5 par page, plus récents en premier).
 *
 * `typeOptions` permet à un autre flux (ex. Membre Famille) de proposer un
 * sous-ensemble des types ; le filtre « membre » n'est affiché que s'il y a
 * plusieurs membres dans la famille.
 */
export default function UnifiedActesList({
    paginator,
    actes,
    filters,
    familyMembers,
    chargement,
    onFilter,
    onPage,
    onDetails,
    onPreview,
    onCeremony,
    onProgramme,
    typeOptions = OPTIONS_TYPE,
    ficheBase = "/responsable-famille",
}) {
    const [recherche, setRecherche] = useState(filters.q || "");

    // Recherche différée : on n'interroge le serveur qu'après une pause de saisie
    useEffect(() => {
        if (recherche.trim() === (filters.q || "")) return undefined;
        const minuteur = setTimeout(() => onFilter({ q: recherche.trim() }), DELAI_RECHERCHE_MS);
        return () => clearTimeout(minuteur);
    }, [recherche, filters.q, onFilter]);

    const filtresActifs = Boolean(filters.type || filters.statut || filters.membre || filters.q);
    const total = paginator?.total ?? actes.length;
    const pageCourante = paginator?.current_page ?? 1;
    const dernierePage = paginator?.last_page ?? 1;
    const liensNumeriques = (paginator?.links || []).filter(estLienNumerique);

    return (
        <>
            <div className="uf-filters" aria-label="Filtres des actes">
                <select
                    className="uf-select"
                    aria-label="Filtrer par type"
                    value={filters.type || ""}
                    onChange={(e) => onFilter({ type: e.target.value })}
                >
                    <option value="">Tous les types</option>
                    {typeOptions.map((g) => (
                        <optgroup key={g.groupe} label={g.groupe}>
                            {g.options.map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </optgroup>
                    ))}
                </select>
                <select
                    className="uf-select"
                    aria-label="Filtrer par statut"
                    value={filters.statut || ""}
                    onChange={(e) => onFilter({ statut: e.target.value })}
                >
                    <option value="">Tous les statuts</option>
                    {OPTIONS_STATUT.map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
                {(familyMembers?.length ?? 0) > 1 && (
                    <select
                        className="uf-select"
                        aria-label="Filtrer par membre"
                        value={filters.membre ?? ""}
                        onChange={(e) => onFilter({ membre: e.target.value })}
                    >
                        <option value="">Tous les membres</option>
                        {familyMembers.map((m) => (
                            <option key={m.id} value={m.id}>
                                {`${m.prenom || ""} ${m.nom || ""}`.trim()}
                            </option>
                        ))}
                    </select>
                )}
                <label className="uf-search">
                    <Search size={14} />
                    <input
                        type="search"
                        placeholder="Référence, membre, intention…"
                        value={recherche}
                        maxLength={100}
                        onChange={(e) => setRecherche(e.target.value)}
                        aria-label="Rechercher une demande"
                    />
                </label>
                {filtresActifs && (
                    <button
                        type="button"
                        className="uf-reset"
                        onClick={() => {
                            setRecherche("");
                            onFilter({ type: "", statut: "", membre: "", q: "" });
                        }}
                    >
                        Réinitialiser
                    </button>
                )}
            </div>

            <div className={`uf-list ${chargement ? "is-loading" : ""}`} aria-busy={chargement}>
                {chargement && (
                    <div className="uf-loading">
                        <Loader2 size={16} className="spin" /> Chargement…
                    </div>
                )}
                {actes.length === 0 && !chargement && (
                    <div className="empty">
                        {filtresActifs ? "Aucune demande ne correspond à ces filtres." : "Aucune demande pour le moment."}
                    </div>
                )}
                {actes.map((acte) => (
                    <UnifiedActeCard
                        key={acte.id}
                        acte={acte}
                        onDetails={onDetails}
                        onPreview={onPreview}
                        onCeremony={onCeremony}
                        onProgramme={onProgramme}
                        ficheBase={ficheBase}
                    />
                ))}
            </div>

            {total > 0 && (
                <nav className="pager uf-pager" aria-label="Pagination des actes">
                    <span className="pager-info">
                        {paginator?.from ?? 1}–{paginator?.to ?? actes.length} sur {total} demande{total > 1 ? "s" : ""}
                    </span>
                    {dernierePage > 1 && (
                        <div className="uf-pages">
                            <button
                                type="button"
                                className="pager-btn"
                                disabled={!paginator.prev_page_url || chargement}
                                onClick={() => onPage(paginator.prev_page_url)}
                                aria-label="Page précédente"
                            >
                                <ChevronLeft size={14} /> Précédent
                            </button>
                            {liensNumeriques.map((lien, i) => (
                                <button
                                    key={`${lien.label}-${i}`}
                                    type="button"
                                    className={`pager-btn ${lien.active ? "is-active" : ""}`}
                                    aria-current={lien.active ? "page" : undefined}
                                    disabled={lien.active || chargement}
                                    onClick={() => onPage(lien.url)}
                                >
                                    {lien.label}
                                </button>
                            ))}
                            <button
                                type="button"
                                className="pager-btn"
                                disabled={!paginator.next_page_url || chargement}
                                onClick={() => onPage(paginator.next_page_url)}
                                aria-label="Page suivante"
                            >
                                Suivant <ChevronRight size={14} />
                            </button>
                        </div>
                    )}
                    <span className="pager-info">
                        Page {pageCourante} / {dernierePage}
                    </span>
                </nav>
            )}
        </>
    );
}

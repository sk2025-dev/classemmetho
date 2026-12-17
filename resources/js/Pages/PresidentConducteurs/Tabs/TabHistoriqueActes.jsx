import React, { useState, useEffect } from "react";
import axios from "axios";
import { withBasePath } from "../../../Utils/urlHelper";
import {
    FileText, Loader2, Eye, Search, ChevronLeft, ChevronRight,
} from "lucide-react";

const HISTORIQUE_URL = withBasePath("", "/president-conducteurs/liturgie/historique");

export const TYPE_OPTIONS = [
    { value: "", label: "Tous les types" },
    { value: "bapteme_premiere_communion", label: "Baptême + Première communion" },
    { value: "naissance", label: "Présentation d'enfant" },
    { value: "deces", label: "Décès" },
    { value: "priere", label: "Prière d'intercession" },
    { value: "grace", label: "Action de grâce" },
    { value: "bapteme", label: "Baptême" },
    { value: "mariage", label: "Mariage" },
    { value: "premiere_communion", label: "Première communion" },
];

const STATUT_OPTIONS = [
    { value: "", label: "Tous les statuts" },
    { value: "TRANSMISE_AU_BUREAU_CONDUCTEUR", label: "En attente du Bureau des conducteurs" },
    { value: "TRANSMISE_AU_PASTEUR", label: "Transmise au pasteur" },
    { value: "VALIDEE", label: "Validée" },
    { value: "PUBLIEE", label: "Publiée" },
    { value: "CELEBRE", label: "Célébré" },
    { value: "TERMINE", label: "Terminé" },
    { value: "ARCHIVEE", label: "Archivée" },
    { value: "ANNULEE", label: "Annulée" },
    { value: "REFUSEE_PAR_CONDUCTEUR", label: "Refusée par le conducteur" },
    { value: "REFUSEE_PAR_BUREAU_CONDUCTEUR", label: "Refusée par le Bureau des conducteurs" },
    { value: "REFUSEE_PAR_PASTEUR", label: "Refusée par le pasteur" },
];

function statutBadgeClass(statut) {
    const s = String(statut || "");
    if (s.startsWith("REFUSEE") || s === "ANNULEE") return "bg-red-50 text-red-700 border-red-200";
    if (["PUBLIEE", "VALIDEE", "CELEBRE", "TERMINE"].includes(s)) return "bg-green-50 text-green-700 border-green-200";
    if (s === "ARCHIVEE") return "bg-gray-100 text-gray-500 border-gray-200";
    return "bg-amber-50 text-amber-700 border-amber-200";
}

function prettyDate(val) {
    if (!val) return "—";
    const d = new Date(val);
    if (isNaN(d)) return "—";
    return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "long", year: "numeric", hour: "2-digit", minute: "2-digit" });
}

/* Règle transverse : dates affichées avec l'heure, format jj/mm/aaaa HH:mm. */
function formatDateHeure(val) {
    if (!val) return "—";
    const d = new Date(val);
    if (isNaN(d)) return "—";
    const pad = (n) => String(n).padStart(2, "0");
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function formatPerson(p) {
    if (!p) return "—";
    if (typeof p === "string") return p;
    if (typeof p === "object") {
        return `${p.prenom || ""} ${p.nom || ""}`.trim() || p.nom || "—";
    }
    return "—";
}

function Pagination({ paginator, onPage }) {
    if (!paginator?.last_page || paginator.last_page <= 1) return null;
    return (
        <div className="flex flex-wrap items-center justify-center gap-2 mt-4">
            <button
                disabled={!paginator.prev_page_url}
                onClick={() => onPage(paginator.current_page - 1)}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
            >
                <ChevronLeft size={14} /> Précédent
            </button>
            <span className="text-xs text-gray-500 font-medium flex items-center">
                Page {paginator.current_page} / {paginator.last_page}
            </span>
            <button
                disabled={!paginator.next_page_url}
                onClick={() => onPage(paginator.current_page + 1)}
                className="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
            >
                Suivant <ChevronRight size={14} />
            </button>
        </div>
    );
}

const STEP_DEFS = [
    { key: "soumise", label: "Soumise", role: null, fallback: "conducteur_nom" },
    { key: "conducteur", label: "Validation du conducteur", role: "Conducteur de classe", fallback: "conducteur_nom" },
    { key: "bureau", label: "Bureau des Conducteurs", role: "Bureau des conducteurs", fallback: "bureau_conducteur_nom" },
    { key: "pasteur", label: "Validation du pasteur", role: "Pasteur", fallback: "pasteur_nom" },
    { key: "celebre", label: "Célébré / Publié", role: "Pasteur", fallback: "pasteur_nom" },
];

const REFUSED_STEP_BY_STATUT = {
    REFUSEE_PAR_CONDUCTEUR: "conducteur",
    REFUSEE_PAR_BUREAU_CONDUCTEUR: "bureau",
    REFUSEE_PAR_PASTEUR: "pasteur",
};

const ACTIVE_STEP_BY_STATUT = {
    Soumise: "conducteur",
    EN_ATTENTE_CONDUCTEUR: "conducteur",
    TRANSMISE_AU_BUREAU_CONDUCTEUR: "bureau",
    TRANSMISE_AU_PASTEUR: "pasteur",
    VALIDEE: "celebre",
};

const FINAL_STATUTS = ["VALIDEE", "PUBLIEE", "CELEBRE", "TERMINE", "ARCHIVEE"];

const ANNULEE_STATUTS = ["ANNULEE"];

function buildSteps(acte) {
    const chronologie = acte.chronologie || [];
    const refusedStepKey = REFUSED_STEP_BY_STATUT[acte.statut];
    const activeStepKey = ACTIVE_STEP_BY_STATUT[acte.statut];
    const isFinal = FINAL_STATUTS.includes(acte.statut);
    const isAnnulee = ANNULEE_STATUTS.includes(acte.statut);
    const refusedIndex = refusedStepKey ? STEP_DEFS.findIndex((s) => s.key === refusedStepKey) : -1;

    // Pour ANNULEE : trouver l'entrée d'annulation dans la chronologie
    const annulationEntry = isAnnulee
        ? chronologie.find((c) => c.statut === "ANNULEE" || (c.commentaire && c.commentaire.toLowerCase().includes("annul")))
        : null;

    return STEP_DEFS.map((def, idx) => {
        // Pour ANNULEE : on ne prend que l'entrée d'annulation pour l'étape "soumise", les autres n'ont pas d'entrée
        let entry = null;
        if (isAnnulee) {
            if (def.key === "soumise") {
                entry = annulationEntry;
            }
        } else {
            entry = def.role ? chronologie.find((c) => c.role === def.role) : chronologie[0];
        }

        const isRefused = refusedIndex === idx || (isAnnulee && idx === 0); // "soumise" devient refusée pour ANNULEE
        const beforeRefused = refusedIndex === -1 || idx < refusedIndex;
        const active = !isRefused && activeStepKey === def.key && !isAnnulee;
        const done = !isRefused && !active && beforeRefused && (idx === 0 || !!entry || isFinal) && !isAnnulee;

        // Label spécial pour l'étape d'annulation
        const label = isAnnulee && idx === 0 ? "Annulée" : def.label;

        return {
            label,
            done,
            active,
            refused: isRefused,
            date: entry?.date,
            acteur: entry?.acteur || (isAnnulee && idx === 0 ? (annulationEntry?.acteur || acte[def.fallback]) : acte[def.fallback]) || null,
            motif: isRefused ? (entry?.commentaire || (isAnnulee && idx === 0 ? "Annulée" : null)) : null,
        };
    });
}

function StepDot({ step }) {
    let dotClass = "border-gray-300 text-gray-300";
    let content = "";
    if (step.done) {
        dotClass = "bg-[#4A7C5E] border-[#4A7C5E] text-white";
        content = "✓";
    } else if (step.refused) {
        dotClass = "bg-red-500 border-red-500 text-white";
        content = "✕";
    } else if (step.active) {
        dotClass = "border-amber-500 text-amber-500";
        content = <Loader2 size={14} className="animate-spin" />;
    }

    return (
        <div className="flex flex-col items-center text-center min-w-[110px]">
            <div className={`flex h-8 w-8 items-center justify-center rounded-full border-2 text-sm font-bold ${dotClass}`}>
                {content}
            </div>
            <span className={`mt-1.5 text-xs font-semibold ${step.refused ? "text-red-600" : step.active ? "text-amber-600" : step.done ? "text-[#4A7C5E]" : "text-gray-400"}`}>
                {step.label}
            </span>
            <span className="text-[11px] text-gray-400 mt-0.5">
                {step.refused ? "Refusée" : step.active ? "En cours" : step.done ? prettyDate(step.date) : "En attente"}
            </span>
            {step.acteur && (step.done || step.refused) && (
                <span className="text-[11px] font-medium text-gray-600 mt-0.5 max-w-[120px]">
                    {formatPerson(step.acteur)}
                </span>
            )}
            {step.motif && (
                <span className="text-[11px] text-red-500 italic mt-0.5 max-w-[120px]">"{step.motif}"</span>
            )}
        </div>
    );
}

function StatusStepper({ acte }) {
    const steps = buildSteps(acte);
    return (
        <div className="flex items-start overflow-x-auto py-2">
            {steps.map((step, idx) => (
                <React.Fragment key={idx}>
                    <StepDot step={step} />
                    {idx < steps.length - 1 && (
                        <div className={`mt-3 px-1 shrink-0 ${steps[idx + 1].refused ? "text-red-300" : "text-gray-300"}`}>→</div>
                    )}
                </React.Fragment>
            ))}
        </div>
    );
}

export default function TabHistoriqueActes() {
    const [actes, setActes] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);

    const [type, setType] = useState("");
    const [classeId, setClasseId] = useState("");
    const [statut, setStatut] = useState("");
    const [search, setSearch] = useState("");
    const [searchInput, setSearchInput] = useState("");
    const [page, setPage] = useState(1);

    useEffect(() => {
        const handle = setTimeout(() => {
            setSearch(searchInput.trim());
            setPage(1);
        }, 400);

        return () => clearTimeout(handle);
    }, [searchInput]);

    useEffect(() => {
        let cancelled = false;
        async function fetchData() {
            setLoading(true);
            setError(null);
            try {
                const res = await axios.get(HISTORIQUE_URL, { params: { filtre_type: type, statut, search, page, classe_id: classeId } });
                if (!cancelled) setActes(res.data);
            } catch {
                if (!cancelled) setError("Impossible de charger le suivi des actes.");
            } finally {
                if (!cancelled) setLoading(false);
            }
        }
        fetchData();
        return () => {
            cancelled = true;
        };
    }, [type, statut, search, page, classeId]);

    const items = Array.isArray(actes?.data) ? actes.data : Array.isArray(actes) ? actes : [];
    const classes = Array.isArray(actes?.classes) ? actes.classes : [];

    return (
        <div className="space-y-4">
            <div className="bg-white rounded-xl shadow-sm border p-3 flex flex-wrap items-end gap-3">
                <div className="flex flex-col gap-1 flex-1 min-w-[200px]">
                    <label className="text-xs font-semibold text-gray-500">Recherche</label>
                    <div className="relative">
                        <Search size={14} className="absolute left-2 top-1/2 -translate-y-1/2 text-gray-400" />
                        <input
                            type="text"
                            value={searchInput}
                            onChange={(e) => setSearchInput(e.target.value)}
                            placeholder="Nom du membre, référence..."
                            className="border rounded-md pl-7 pr-2 py-1 text-xs text-gray-700 w-full sm:w-56"
                        />
                    </div>
                </div>

                <div className="flex flex-col gap-1 min-w-[150px]">
                    <label className="text-xs font-semibold text-gray-500">Type d'acte</label>
                    <select
                        value={type}
                        onChange={(e) => { setType(e.target.value); setPage(1); }}
                        className="border rounded-md px-2 py-1 text-xs text-gray-700 w-full bg-white"
                    >
                        {TYPE_OPTIONS.map((o) => (
                            <option key={o.value} value={o.value}>{o.label}</option>
                        ))}
                    </select>
                </div>

                <div className="flex flex-col gap-1 min-w-[150px]">
                    <label className="text-xs font-semibold text-gray-500">Statut</label>
                    <select
                        value={statut}
                        onChange={(e) => { setStatut(e.target.value); setPage(1); }}
                        className="border rounded-md px-2 py-1 text-xs text-gray-700 w-full bg-white"
                    >
                        {STATUT_OPTIONS.map((o) => (
                            <option key={o.value} value={o.value}>{o.label}</option>
                        ))}
                    </select>
                </div>

                <label className="flex flex-col gap-1 text-xs font-semibold text-gray-500 min-w-[150px]">
                    Classe
                    <select value={classeId} onChange={e => { setClasseId(e.target.value); setPage(1); }} className="w-full border rounded-md px-2 py-1 text-xs text-gray-700 bg-white">
                        <option value="">Toutes les classes</option>
                        {classes.map(classe => <option key={classe.id} value={classe.id}>{classe.nom}</option>)}
                    </select>
                </label>
                <button type="button" className="rounded-lg border px-3 py-2 text-sm text-slate-700 whitespace-nowrap" onClick={() => { setType(""); setStatut(""); setClasseId(""); setSearchInput(""); setSearch(""); setPage(1); }}>Réinitialiser</button>
                {loading && (
                    <div className="flex items-center gap-1 text-xs text-gray-400">
                        <Loader2 size={14} className="animate-spin" /> Chargement...
                    </div>
                )}
                {error && <div className="text-xs text-red-500">{error}</div>}
            </div>

            <div className="bg-white rounded-xl shadow-sm border p-4">
                <h4 className="text-sm font-bold text-gray-900 mb-3 flex items-center gap-2">
                    <FileText size={16} />
                    Suivi des actes (naissance, décès, prière d'intercession, action de grâce, baptême, mariage, première communion)
                </h4>

                {!actes ? (
                    <div className="text-center text-sm text-gray-400 py-8">Chargement...</div>
                ) : items.length === 0 ? (
                    <p className="text-sm text-gray-500 text-center py-8">Aucun acte trouvé pour ces filtres.</p>
                ) : (
                    <div className="space-y-2">
                        {items.map((acte) => (
                            <div key={acte.id} className="border rounded-lg overflow-hidden">
                                <div className="w-full flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                    <div className="flex flex-wrap items-center gap-2 min-w-0">
                                        <span className="font-semibold text-gray-900 text-sm truncate">{formatPerson(acte.membre)}</span>
                                        <span className="text-xs text-gray-400 font-mono">{acte.reference}</span>
                                        <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 whitespace-nowrap">
                                            {acte.type_label}
                                        </span>
                                        {acte.classe?.nom && (
                                            <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 whitespace-nowrap">
                                                {acte.classe.nom}
                                            </span>
                                        )}
                                        {acte.famille?.nom && (
                                            <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 whitespace-nowrap">
                                                {acte.famille.nom}
                                            </span>
                                        )}
                                        {formatPerson(acte.conducteur) !== "—" && (
                                            <span className="text-xs font-semibold px-2 py-0.5 rounded-full bg-purple-50 text-purple-700 whitespace-nowrap">
                                                Cond: {formatPerson(acte.conducteur)}
                                            </span>
                                        )}
                                    </div>
                                    <span className={`text-xs font-semibold px-2 py-0.5 rounded-full ${statutBadgeClass(acte.statut)} whitespace-nowrap`}>
                                        {acte.statut_label}
                                    </span>
                                </div>

                                {/* Détails complets */}
                                <div className="border-t px-3 py-3 bg-gray-50 space-y-2 text-xs">
                                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                        <div>
                                            <span className="text-gray-400">Famille:</span>
                                            <span className="font-medium text-gray-900 ml-1">{formatPerson(acte.famille)}</span>
                                        </div>
                                        {formatPerson(acte.conducteur) !== "—" && (
                                            <div>
                                                <span className="text-gray-400">Conducteur:</span>
                                                <span className="font-medium text-gray-900 ml-1">{formatPerson(acte.conducteur)}</span>
                                            </div>
                                        )}
                                        {/* Masquée tant qu'il n'y a pas de motif de refus réel (null, vide ou « — »). */}
                                        {acte.motif_refus && acte.motif_refus.trim() && acte.motif_refus.trim() !== "—" && (
                                            <div>
                                                <span className="text-gray-400">Motif refus:</span>
                                                <span className="font-medium text-red-600 ml-1 whitespace-pre-wrap">{acte.motif_refus.trim()}</span>
                                            </div>
                                        )}
                                        <div>
                                            <span className="text-gray-400">Dates:</span>
                                            <span className="font-medium text-gray-900 ml-1">{formatDateHeure(acte.created_at)}</span>
                                        </div>
                                    </div>

                                    <StatusStepper acte={acte} />
                                </div>

                                <div className="border-t px-3 py-3 flex flex-wrap gap-2">
                                    {acte.fiche_url && (
                                        <a
                                            href={acte.fiche_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#4A7C5E] text-white text-xs font-semibold hover:bg-[#3d6a4f] transition-colors"
                                        >
                                            <Eye size={14} />
                                            Voir la fiche PDF
                                        </a>
                                    )}
                                    {acte.dossier_url && (
                                        <a
                                            href={acte.dossier_url}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-purple-700 text-white text-xs font-semibold hover:bg-purple-800 transition-colors"
                                        >
                                            <FileText size={14} />
                                            Voir le dossier
                                        </a>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                <Pagination paginator={actes} onPage={setPage} />
            </div>
        </div>
    );
}
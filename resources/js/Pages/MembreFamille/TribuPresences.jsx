import { useMemo, useState } from "react";
import { Link, Head, router } from "@inertiajs/react";
import { withBasePath } from "../../Utils/urlHelper";
import { formatDateFr } from "../../Utils/dateFormat";
import {
    ArrowLeft,
    CalendarCheck,
    Users,
    TrendingUp,
    Search,
    MapPin,
    Check,
    X as XIcon,
    Clock,
    ClipboardList,
    Calendar,
    BarChart3,
    AlertTriangle,
    History,
    Trophy,
    ShieldCheck,
    Layers,
} from "lucide-react";
import Select2Single from "../../Components/Select2Single";
import useToast from "../../Hooks/useToast";
import ToastContainer from "../../Components/ToastContainer";

const MOIS_FR = [
    "janvier", "février", "mars", "avril", "mai", "juin",
    "juillet", "août", "septembre", "octobre", "novembre", "décembre",
];

// Les dates arrivent formatées "d/m/Y" depuis le backend.
const parseDateFr = (dateStr) => {
    if (!dateStr) return null;
    const [d, m, y] = dateStr.split("/").map((v) => parseInt(v, 10));
    if (!d || !m || !y) return null;
    return { day: d, month: m, year: y };
};

const formatDateLong = (dateStr) => {
    const parsed = parseDateFr(dateStr);
    if (!parsed) return dateStr || "-";
    return `${parsed.day} ${MOIS_FR[parsed.month - 1]}`;
};

const isCurrentMonth = (dateStr) => {
    const parsed = parseDateFr(dateStr);
    if (!parsed) return false;
    const now = new Date();
    return parsed.month === now.getMonth() + 1 && parsed.year === now.getFullYear();
};

const PointageBadge = ({ statut, justifiee }) => {
    if (statut === "present") {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-green-100 text-green-700">
                <Check className="w-3.5 h-3.5" strokeWidth={3} />
                Présent
            </span>
        );
    }
    if (statut === "absent") {
        if (justifiee) {
            return (
                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700">
                    <ShieldCheck className="w-3.5 h-3.5" />
                    Absent · Justifiée
                </span>
            );
        }
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700">
                <XIcon className="w-3.5 h-3.5" strokeWidth={3} />
                Absent
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-500">
            <Clock className="w-3.5 h-3.5" />
            Aucun pointage
        </span>
    );
};

const StatutActiviteBadge = ({ estCloture }) =>
    estCloture ? (
        <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-violet-100 text-violet-700">
            Terminée
        </span>
    ) : (
        <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-green-100 text-green-700">
            En cours
        </span>
    );

const FORM_STYLES = `
    :root {
        --primary: #4f46e5; --primary-hover: #4338ca;
    }
    .input-control { width: 100%; padding: 0.625rem 1rem; border-radius: 0.75rem; border: 1.5px solid #d1d5db; background-color: #ffffff; font-size: 0.9rem; color: #111827; transition: all 0.2s; }
    .input-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15); outline: none; }
    .pagination { display: flex; justify-content: center; align-items: center; gap: 0.5rem; padding: 1rem 0; flex-wrap: wrap; }
    .pagination-info { margin-right: 1rem; color: #4b5563; font-size: 0.875rem; font-weight: 600; }
    .pagination-btn { padding: 0.5rem 0.75rem; border-radius: 0.5rem; background: white; border: 1px solid #d1d5db; color: #374151; font-size: 0.875rem; font-weight: 600; transition: all 0.2s; }
    .pagination-btn:hover:not(:disabled) { background: #f3f4f6; border-color: #9ca3af; }
    .pagination-btn.active { background: var(--primary); color: white; border-color: var(--primary); }
    .pagination-btn:disabled { opacity: 0.5; cursor: not-allowed; }
`;

const StatCard = ({
    icon: IconComp,
    label,
    value,
    badge,
    badgeClass,
    iconBg,
    iconColor,
    barColor,
    barPercent,
}) => (
    <div className="bg-white rounded-2xl shadow-lg p-5 border border-gray-100">
        <div className="flex items-center justify-between mb-4">
            <div
                className={`w-10 h-10 rounded-xl flex items-center justify-center ${iconBg}`}
            >
                <IconComp className={`w-5 h-5 ${iconColor}`} strokeWidth={2.5} />
            </div>
            {badge && (
                <span
                    className={`px-2.5 py-1 rounded-full text-xs font-bold ${badgeClass}`}
                >
                    {badge}
                </span>
            )}
        </div>
        <div className="text-3xl font-extrabold text-gray-900 leading-tight">
            {value}
        </div>
        <div className="text-sm text-gray-500 mt-1">{label}</div>
        <div className="mt-3 h-1.5 rounded-full bg-gray-100 overflow-hidden">
            <div
                className={`h-full rounded-full ${barColor}`}
                style={{ width: `${barPercent}%` }}
            />
        </div>
    </div>
);

const Pagination = ({ currentPage, totalPages, paginate }) => {
    const pageNumbers = [];
    for (let i = 1; i <= totalPages; i++) {
        pageNumbers.push(i);
    }

    return (
        <div className="pagination">
            <span className="pagination-info">
                Page {currentPage} sur {totalPages}
            </span>
            <button
                className="pagination-btn"
                onClick={() => paginate(currentPage - 1)}
                disabled={currentPage === 1}
            >
                Précédent
            </button>
            {pageNumbers.map((number) => (
                <button
                    key={number}
                    className={`pagination-btn ${currentPage === number ? "active" : ""}`}
                    onClick={() => paginate(number)}
                >
                    {number}
                </button>
            ))}
            <button
                className="pagination-btn"
                onClick={() => paginate(currentPage + 1)}
                disabled={currentPage === totalPages}
            >
                Suivant
            </button>
        </div>
    );
};

const TABS = [
    { key: "marquer", label: "Marquer", icon: ClipboardList },
    { key: "activites", label: "Activités", icon: Calendar },
    { key: "statistiques", label: "Statistiques", icon: BarChart3 },
    { key: "absences", label: "Absences", icon: AlertTriangle },
    { key: "membres", label: "Activité des membres", icon: Users },
    { key: "historique", label: "Historique", icon: History },
];

const MOTIF_OPTIONS = [
    { value: "maladie", label: "Maladie" },
    {
        value: "empechement_professionnel",
        label: "Empêchement professionnel",
    },
    {
        value: "evenement_familial",
        label: "Date coïncide avec un événement familial",
    },
    { value: "deces_proche", label: "Décès d'un proche" },
    { value: "autre", label: "Autre" },
];

export default function TribuPresences({
    basePath = "/membre-famille",
    tribu,
    activites = [],
    membres = [],
    pointages = [],
}) {
    const toast = useToast();
    const [activeTab, setActiveTab] = useState("activites");
    const [selectedActiviteId, setSelectedActiviteId] = useState(
        activites[0]?.id ?? null,
    );
    const [showAllPills, setShowAllPills] = useState(false);
    const [absencesPage, setAbsencesPage] = useState(1);
    const [voirMembre, setVoirMembre] = useState(null);
    const [detailMembreActivite, setDetailMembreActivite] = useState(null);
    const [search, setSearch] = useState("");
    const [currentPage, setCurrentPage] = useState(1);
    const itemsPerPage = 10;
    const absencesPerPage = 10;

    // --- Tab: Activité des membres ---
    const [draftSearchMembres, setDraftSearchMembres] = useState("");
    const [searchMembresActivite, setSearchMembresActivite] = useState("");
    const [membresActivitePage, setMembresActivitePage] = useState(1);
    const membresActivitePerPage = 10;

    const membresAvecCompteurs = useMemo(
        () =>
            membres.map((m) => ({
                ...m,
                nbPresences: m.presences.filter(
                    (p) => p.statut === "present",
                ).length,
                nbAbsences: m.presences.filter((p) => p.statut === "absent")
                    .length,
            })),
        [membres],
    );

    const filteredMembresActivite = useMemo(() => {
        const term = searchMembresActivite.trim().toLowerCase();
        if (!term) return membresAvecCompteurs;
        return membresAvecCompteurs.filter((m) =>
            m.nom.toLowerCase().includes(term),
        );
    }, [membresAvecCompteurs, searchMembresActivite]);

    const membresActiviteTotalPages = Math.max(
        1,
        Math.ceil(filteredMembresActivite.length / membresActivitePerPage),
    );
    const paginatedMembresActivite = filteredMembresActivite.slice(
        (membresActivitePage - 1) * membresActivitePerPage,
        membresActivitePage * membresActivitePerPage,
    );
    const applySearchMembresActivite = () => {
        setSearchMembresActivite(draftSearchMembres);
        setMembresActivitePage(1);
    };

        // Clampage de la page pendant le rendu quand le total diminue
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevmembresActiviteTotalPagesClamp1, setprevmembresActiviteTotalPagesClamp1] = useState(membresActiviteTotalPages);
    if (membresActiviteTotalPages !== prevmembresActiviteTotalPagesClamp1) {
        setprevmembresActiviteTotalPagesClamp1(membresActiviteTotalPages);
        if (membresActivitePage > membresActiviteTotalPages) setMembresActivitePage(membresActiviteTotalPages);
    }

    // --- Justifier une absence ---
    const [justifyMembre, setJustifyMembre] = useState(null);
    const [justifyStep, setJustifyStep] = useState("confirm");
    const [justifyMotif, setJustifyMotif] = useState("");
    const [justifyDetail, setJustifyDetail] = useState("");
    const [sendingJustify, setSendingJustify] = useState(false);

    const openJustifyModal = (m) => {
        setJustifyMembre(m);
        setJustifyStep("confirm");
        setJustifyMotif("");
        setJustifyDetail("");
    };

    const envoyerJustification = () => {
        if (!justifyMembre || !selectedActiviteId || !justifyMotif) return;
        setSendingJustify(true);
        router.post(
            withBasePath(
                "",
                `${basePath}/tribu/presences/${selectedActiviteId}/membres/${justifyMembre.id}/justifier`,
            ),
            { motif: justifyMotif, detail: justifyDetail },
            {
                preserveScroll: true,
                onSuccess: () => setJustifyMembre(null),
                onError: (errors) =>
                    toast.error(
                        errors?.error ||
                            "Erreur lors de la justification de l'absence.",
                    ),
                onFinish: () => setSendingJustify(false),
            },
        );
    };

    const tauxMoyenNumerique = useMemo(() => {
        const avecTaux = membres.filter((m) => m.taux !== null);
        if (avecTaux.length === 0) return null;
        const moyenne =
            avecTaux.reduce((sum, m) => sum + m.taux, 0) / avecTaux.length;
        return Math.round(moyenne);
    }, [membres]);

    const tauxMoyen =
        tauxMoyenNumerique !== null ? `${tauxMoyenNumerique}%` : "-";

    // --- Top activités du mois ---
    const activitesMoisCourant = useMemo(
        () => activites.filter((a) => isCurrentMonth(a.date)),
        [activites],
    );
    const topActivites = useMemo(
        () =>
            [...activitesMoisCourant]
                .sort((a, b) => b.presents - a.presents)
                .slice(0, 3),
        [activitesMoisCourant],
    );
    const maxPresentsTop = topActivites[0]?.presents || 1;
    const MEDALS = ["1er", "2e", "3e"];
    const MEDAL_BAR_COLORS = ["bg-amber-500", "bg-gray-400", "bg-amber-700"];

    // --- Sélection (pills + dropdown) ---
    const pillsActivites = showAllPills
        ? activitesMoisCourant
        : activitesMoisCourant.slice(0, 3);
    const activiteSelectionnee = activites.find(
        (a) => a.id === selectedActiviteId,
    );

    const selectionnerEtVoir = (id) => {
        setSelectedActiviteId(id);
        setActiveTab("marquer");
    };

    // --- Tab: Marquer (détail de l'activité sélectionnée) ---
    const [marquerPage, setMarquerPage] = useState(1);
    const marquerPerPage = 10;

    const pointagesActivite = useMemo(() => {
        if (selectedActiviteId === "all") return pointages;
        return selectedActiviteId
            ? pointages.filter((p) => p.activite_id === selectedActiviteId)
            : [];
    }, [pointages, selectedActiviteId]);

    const marquerTotalPages = Math.max(
        1,
        Math.ceil(pointagesActivite.length / marquerPerPage),
    );
    const paginatedPointagesActivite = pointagesActivite.slice(
        (marquerPage - 1) * marquerPerPage,
        marquerPage * marquerPerPage,
    );

        // Réinitialisation pendant le rendu quand les dépendances changent
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevResetDeps1, setprevResetDeps1] = useState(null);
    if (
        prevResetDeps1 === null ||
        prevResetDeps1.length !== [selectedActiviteId].length ||
        [selectedActiviteId].some((d, i) => d !== prevResetDeps1[i])
    ) {
        setprevResetDeps1([selectedActiviteId]);
        setMarquerPage(1);
    }

        // Clampage de la page pendant le rendu quand le total diminue
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevmarquerTotalPagesClamp1, setprevmarquerTotalPagesClamp1] = useState(marquerTotalPages);
    if (marquerTotalPages !== prevmarquerTotalPagesClamp1) {
        setprevmarquerTotalPagesClamp1(marquerTotalPages);
        if (marquerPage > marquerTotalPages) setMarquerPage(marquerTotalPages);
    }

    // --- Tab: Statistiques ---
    const statsActivites = activites.slice(0, 8);

    // --- Tab: Absences (à l'activité sélectionnée) ---
    const absentsActiviteSelectionnee = useMemo(() => {
        if (!selectedActiviteId || selectedActiviteId === "all") return [];
        return membres
            .map((m) => ({
                ...m,
                presenceActivite: m.presences.find(
                    (p) => p.activite_id === selectedActiviteId,
                ),
            }))
            .filter((m) => m.presenceActivite?.statut === "absent");
    }, [membres, selectedActiviteId]);

    // Quand "Toutes les activités" est sélectionné, on retrouve le cumul
    // historique : les membres avec 3 absences ou plus, toutes activités
    // confondues (la justification n'a alors pas de sens, elle est propre à
    // une activité précise).
    const absencesRepeteesTouteActivites = useMemo(() => {
        return membres
            .map((m) => ({
                ...m,
                nbAbsences: m.presences.filter((p) => p.statut === "absent")
                    .length,
            }))
            .filter((m) => m.nbAbsences >= 3)
            .sort((a, b) => b.nbAbsences - a.nbAbsences);
    }, [membres]);

    const isToutesActivites = selectedActiviteId === "all";
    const absencesAffichees = isToutesActivites
        ? absencesRepeteesTouteActivites
        : absentsActiviteSelectionnee;

    const absencesTotalPages = Math.max(
        1,
        Math.ceil(absencesAffichees.length / absencesPerPage),
    );
    const paginatedAbsences = absencesAffichees.slice(
        (absencesPage - 1) * absencesPerPage,
        absencesPage * absencesPerPage,
    );

        // Réinitialisation pendant le rendu quand les dépendances changent
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevResetDeps2, setprevResetDeps2] = useState(null);
    if (
        prevResetDeps2 === null ||
        prevResetDeps2.length !== [selectedActiviteId].length ||
        [selectedActiviteId].some((d, i) => d !== prevResetDeps2[i])
    ) {
        setprevResetDeps2([selectedActiviteId]);
        setAbsencesPage(1);
    }

        // Clampage de la page pendant le rendu quand le total diminue
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevabsencesTotalPagesClamp2, setprevabsencesTotalPagesClamp2] = useState(absencesTotalPages);
    if (absencesTotalPages !== prevabsencesTotalPagesClamp2) {
        setprevabsencesTotalPagesClamp2(absencesTotalPages);
        if (absencesPage > absencesTotalPages) setAbsencesPage(absencesTotalPages);
    }

    const membreActivitesAbsentes = (membre) =>
        membre.presences
            .filter((p) => p.statut === "absent")
            .map((p) => {
                const activite = activites.find(
                    (a) => a.id === p.activite_id,
                );
                return activite
                    ? {
                          ...activite,
                          justifiee: p.justifiee,
                          motifJustification: p.motifJustification,
                      }
                    : null;
            })
            .filter(Boolean);

    // --- Tab: Historique (journal de pointage) ---
    const filteredPointages = useMemo(() => {
        const term = search.trim().toLowerCase();
        if (!term) return pointages;
        return pointages.filter(
            (p) =>
                p.membre_nom.toLowerCase().includes(term) ||
                p.activite_titre.toLowerCase().includes(term),
        );
    }, [pointages, search]);

    const totalPages = Math.max(
        1,
        Math.ceil(filteredPointages.length / itemsPerPage),
    );
    const paginatedPointages = filteredPointages.slice(
        (currentPage - 1) * itemsPerPage,
        currentPage * itemsPerPage,
    );
    const goToPage = (page) => {
        if (page < 1 || page > totalPages) return;
        setCurrentPage(page);
    };

        // Réinitialisation pendant le rendu quand les dépendances changent
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevResetDeps3, setprevResetDeps3] = useState(null);
    if (
        prevResetDeps3 === null ||
        prevResetDeps3.length !== [search].length ||
        [search].some((d, i) => d !== prevResetDeps3[i])
    ) {
        setprevResetDeps3([search]);
        setCurrentPage(1);
    }

        // Clampage de la page pendant le rendu quand le total diminue
    // (react-hooks/set-state-in-effect interdit un setState dans un effet).
    const [prevtotalPagesClamp3, setprevtotalPagesClamp3] = useState(totalPages);
    if (totalPages !== prevtotalPagesClamp3) {
        setprevtotalPagesClamp3(totalPages);
        if (currentPage > totalPages) setCurrentPage(totalPages);
    }

    return (
        <>
            <Head title={`Présences - ${tribu.nom}`} />
            <style>{FORM_STYLES}</style>
            <ToastContainer toasts={toast.toasts} removeToast={toast.removeToast} />

            <div
                className="min-h-screen px-4 sm:px-6 lg:px-8 pb-16 font-sans"
                style={{
                    background:
                        "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)",
                }}
            >
                <div className="w-full max-w-6xl mx-auto py-8">
                    <div className="flex items-center gap-4 text-white mb-8">
                        <Link
                            href={withBasePath("", `${basePath}/tribu`)}
                            className="hover:text-blue-200 transition p-2 bg-white/10 rounded-full"
                        >
                            <ArrowLeft className="w-6 h-6" />
                        </Link>
                        <div>
                            <h1 className="text-3xl font-bold text-white tracking-tight">
                                Suivi des présences
                            </h1>
                            <p className="text-blue-100 opacity-90">
                                Tribu :{" "}
                                <span className="font-semibold text-yellow-300">
                                    {tribu.nom}
                                </span>
                            </p>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                        <StatCard
                            icon={Users}
                            label="Membres de la tribu"
                            value={membres.length}
                            badge="Total"
                            badgeClass="bg-indigo-50 text-indigo-700"
                            iconBg="bg-indigo-50"
                            iconColor="text-indigo-600"
                            barColor="bg-indigo-600"
                            barPercent={100}
                        />
                        <StatCard
                            icon={CalendarCheck}
                            label="Activités suivies"
                            value={activites.length}
                            badge="Suivies"
                            badgeClass="bg-sky-50 text-sky-700"
                            iconBg="bg-sky-50"
                            iconColor="text-sky-600"
                            barColor="bg-sky-500"
                            barPercent={100}
                        />
                        <StatCard
                            icon={TrendingUp}
                            label="Taux moyen de présence"
                            value={tauxMoyen}
                            badge={tauxMoyen}
                            badgeClass={
                                tauxMoyenNumerique === null
                                    ? "bg-gray-100 text-gray-500"
                                    : tauxMoyenNumerique >= 75
                                      ? "bg-green-100 text-green-700"
                                      : tauxMoyenNumerique >= 40
                                        ? "bg-amber-100 text-amber-700"
                                        : "bg-red-100 text-red-700"
                            }
                            iconBg="bg-green-50"
                            iconColor="text-green-600"
                            barColor={
                                tauxMoyenNumerique === null
                                    ? "bg-gray-300"
                                    : tauxMoyenNumerique >= 75
                                      ? "bg-green-500"
                                      : tauxMoyenNumerique >= 40
                                        ? "bg-amber-500"
                                        : "bg-red-500"
                            }
                            barPercent={tauxMoyenNumerique ?? 0}
                        />
                    </div>

                    {/* TOP ACTIVITÉS DU MOIS */}
                    {topActivites.length > 0 && (
                        <div className="bg-white rounded-2xl shadow-xl p-6 mb-6">
                            <h2 className="text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                                <Trophy className="w-5 h-5 text-amber-500" />
                                Top activités du mois
                            </h2>
                            <div className="space-y-3">
                                {topActivites.map((a, idx) => {
                                    const taux =
                                        membres.length > 0
                                            ? Math.round(
                                                  (a.presents / membres.length) *
                                                      100,
                                              )
                                            : 0;
                                    const barPct = Math.round(
                                        (a.presents / maxPresentsTop) * 100,
                                    );
                                    return (
                                        <button
                                            key={a.id}
                                            onClick={() =>
                                                selectionnerEtVoir(a.id)
                                            }
                                            className="w-full text-left"
                                        >
                                            <div className="flex items-center justify-between mb-1.5">
                                                <span className="text-sm font-bold text-gray-800 flex items-center gap-2">
                                                    <span className="text-lg">
                                                        {MEDALS[idx]}
                                                    </span>
                                                    {a.titre}
                                                    <span className="text-xs font-normal text-gray-400">
                                                        {formatDateLong(a.date)}
                                                    </span>
                                                </span>
                                                <span className="text-sm font-bold text-gray-700 shrink-0">
                                                    {a.presents} présents ·{" "}
                                                    {taux}%
                                                </span>
                                            </div>
                                            <div className="h-2 rounded-full bg-gray-100 overflow-hidden">
                                                <div
                                                    className={`h-full rounded-full ${MEDAL_BAR_COLORS[idx]}`}
                                                    style={{
                                                        width: `${barPct}%`,
                                                    }}
                                                />
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* SÉLECTION */}
                    {activites.length > 0 && (
                        <div className="bg-white rounded-2xl shadow-xl p-4 mb-6 flex flex-wrap items-center gap-3">
                            <span className="text-sm font-bold text-gray-600 shrink-0">
                                Sélection :
                            </span>
                            <select
                                value={selectedActiviteId ?? ""}
                                onChange={(e) => {
                                    const val = e.target.value;
                                    setSelectedActiviteId(
                                        val === "all"
                                            ? "all"
                                            : Number(val) || null,
                                    );
                                }}
                                className="input-control max-w-xs"
                            >
                                <option value="all">
                                    Toutes les activités
                                </option>
                                {activites.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.titre} · {formatDateFr(a.date) ?? a.date}
                                    </option>
                                ))}
                            </select>
                            <div className="flex flex-wrap gap-2">
                                <button
                                    onClick={() =>
                                        setSelectedActiviteId("all")
                                    }
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold border ${
                                        selectedActiviteId === "all"
                                            ? "bg-indigo-600 border-indigo-600 text-white"
                                            : "bg-white border-gray-200 text-gray-600 hover:border-indigo-300"
                                    }`}
                                >
                                    <Layers className="w-3.5 h-3.5" />
                                    Toutes les activités
                                </button>
                                {pillsActivites.map((a) => (
                                    <button
                                        key={a.id}
                                        onClick={() =>
                                            setSelectedActiviteId(a.id)
                                        }
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold border ${
                                            selectedActiviteId === a.id
                                                ? "bg-indigo-600 border-indigo-600 text-white"
                                                : "bg-white border-gray-200 text-gray-600 hover:border-indigo-300"
                                        }`}
                                    >
                                        <Calendar className="w-3.5 h-3.5" />
                                        {a.titre}
                                        <span className="opacity-70">
                                            {formatDateLong(a.date)}
                                        </span>
                                    </button>
                                ))}
                                {activitesMoisCourant.length > 3 && (
                                    <button
                                        onClick={() =>
                                            setShowAllPills((v) => !v)
                                        }
                                        className="text-xs font-bold text-indigo-600 hover:underline px-2"
                                    >
                                        {showAllPills
                                            ? "Voir moins"
                                            : "Voir plus"}
                                    </button>
                                )}
                            </div>
                        </div>
                    )}

                    {/* ONGLETS */}
                    <div className="bg-white rounded-2xl shadow-xl p-2 mb-6 flex flex-wrap gap-1">
                        {TABS.map((t) => {
                            const TabIcon = t.icon;
                            return (
                                <button
                                    key={t.key}
                                    onClick={() => setActiveTab(t.key)}
                                    className={`inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-sm font-bold transition ${
                                        activeTab === t.key
                                            ? "bg-indigo-600 text-white shadow"
                                            : "text-gray-500 hover:bg-gray-50"
                                    }`}
                                >
                                    <TabIcon className="w-4 h-4" />
                                    {t.label}
                                </button>
                            );
                        })}
                    </div>

                    {/* TAB: MARQUER (détail de l'activité sélectionnée) */}
                    {activeTab === "marquer" && (
                        <div className="bg-white rounded-2xl shadow-xl p-6">
                            {selectedActiviteId === "all" ? (
                                <>
                                    <div className="flex items-center justify-between gap-4 flex-wrap mb-4">
                                        <div>
                                            <h2 className="text-lg font-bold text-gray-900">
                                                Toutes les activités
                                            </h2>
                                            <p className="text-sm text-gray-500">
                                                {pointagesActivite.length}{" "}
                                                pointages, toutes activités
                                                confondues
                                            </p>
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-3 gap-3 mb-5">
                                        <div className="rounded-xl bg-green-50 p-3 text-center">
                                            <div className="text-2xl font-extrabold text-green-700">
                                                {
                                                    pointagesActivite.filter(
                                                        (p) =>
                                                            p.statut ===
                                                            "present",
                                                    ).length
                                                }
                                            </div>
                                            <div className="text-xs font-bold text-green-600 uppercase tracking-wide">
                                                Présents
                                            </div>
                                        </div>
                                        <div className="rounded-xl bg-red-50 p-3 text-center">
                                            <div className="text-2xl font-extrabold text-red-700">
                                                {
                                                    pointagesActivite.filter(
                                                        (p) =>
                                                            p.statut ===
                                                            "absent",
                                                    ).length
                                                }
                                            </div>
                                            <div className="text-xs font-bold text-red-600 uppercase tracking-wide">
                                                Absents
                                            </div>
                                        </div>
                                        <div className="rounded-xl bg-gray-50 p-3 text-center">
                                            <div className="text-2xl font-extrabold text-gray-600">
                                                {
                                                    pointagesActivite.filter(
                                                        (p) =>
                                                            p.statut !==
                                                                "present" &&
                                                            p.statut !==
                                                                "absent",
                                                    ).length
                                                }
                                            </div>
                                            <div className="text-xs font-bold text-gray-500 uppercase tracking-wide">
                                                Aucun pointage
                                            </div>
                                        </div>
                                    </div>

                                    {pointagesActivite.length === 0 ? (
                                        <p className="text-sm text-gray-400">
                                            Aucun pointage à afficher.
                                        </p>
                                    ) : (
                                        <div className="overflow-x-auto rounded-xl border border-gray-100">
                                            <table className="w-full text-sm">
                                                <thead className="bg-gray-50">
                                                    <tr>
                                                        <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                            Membre
                                                        </th>
                                                        <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                            Activité
                                                        </th>
                                                        <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                            Pointage
                                                        </th>
                                                        <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                            Pointé le
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-gray-100">
                                                    {paginatedPointagesActivite.map(
                                                        (p) => (
                                                            <tr
                                                                key={`${p.membre_id}-${p.activite_id}`}
                                                            >
                                                                <td className="px-4 py-2 font-medium text-gray-800">
                                                                    {
                                                                        p.membre_nom
                                                                    }
                                                                </td>
                                                                <td className="px-4 py-2 text-gray-700">
                                                                    {
                                                                        p.activite_titre
                                                                    }
                                                                </td>
                                                                <td className="px-4 py-2 text-center">
                                                                    <PointageBadge
                                                                        statut={
                                                                            p.statut
                                                                        }
                                                                        justifiee={
                                                                            p.justifiee
                                                                        }
                                                                    />
                                                                </td>
                                                                <td className="px-4 py-2 text-gray-500">
                                                                    {p.pointe_le ||
                                                                        "-"}
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}

                                    {marquerTotalPages > 1 && (
                                        <Pagination
                                            currentPage={marquerPage}
                                            totalPages={marquerTotalPages}
                                            paginate={setMarquerPage}
                                        />
                                    )}
                                </>
                            ) : !activiteSelectionnee ? (
                                <p className="text-sm text-gray-400">
                                    Aucune activité à afficher pour le moment.
                                </p>
                            ) : (
                                <>
                                    <div className="flex items-center justify-between gap-4 flex-wrap mb-4">
                                        <div>
                                            <h2 className="text-lg font-bold text-gray-900">
                                                {activiteSelectionnee.titre}
                                            </h2>
                                            <p className="text-sm text-gray-500">
                                                {formatDateLong(
                                                    activiteSelectionnee.date,
                                                )}{" "}
                                                ·{" "}
                                                {activiteSelectionnee.lieu ||
                                                    "Lieu non renseigné"}
                                            </p>
                                        </div>
                                        <StatutActiviteBadge
                                            estCloture={
                                                activiteSelectionnee.estCloture
                                            }
                                        />
                                    </div>

                                    <div className="grid grid-cols-3 gap-3 mb-5">
                                        <div className="rounded-xl bg-green-50 p-3 text-center">
                                            <div className="text-2xl font-extrabold text-green-700">
                                                {activiteSelectionnee.presents}
                                            </div>
                                            <div className="text-xs font-bold text-green-600 uppercase tracking-wide">
                                                Présents
                                            </div>
                                        </div>
                                        <div className="rounded-xl bg-red-50 p-3 text-center">
                                            <div className="text-2xl font-extrabold text-red-700">
                                                {activiteSelectionnee.absents}
                                            </div>
                                            <div className="text-xs font-bold text-red-600 uppercase tracking-wide">
                                                Absents
                                            </div>
                                        </div>
                                        <div className="rounded-xl bg-gray-50 p-3 text-center">
                                            <div className="text-2xl font-extrabold text-gray-600">
                                                {
                                                    activiteSelectionnee.enAttente
                                                }
                                            </div>
                                            <div className="text-xs font-bold text-gray-500 uppercase tracking-wide">
                                                Aucun pointage
                                            </div>
                                        </div>
                                    </div>

                                    {pointagesActivite.length === 0 ? (
                                        <p className="text-sm text-gray-400">
                                            Aucun membre à afficher pour cette
                                            activité.
                                        </p>
                                    ) : (
                                        <div className="overflow-x-auto rounded-xl border border-gray-100">
                                            <table className="w-full text-sm">
                                                <thead className="bg-gray-50">
                                                    <tr>
                                                        <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                            Membre
                                                        </th>
                                                        <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                            Pointage
                                                        </th>
                                                        <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                            Pointé le
                                                        </th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-gray-100">
                                                    {paginatedPointagesActivite.map(
                                                        (p) => (
                                                            <tr
                                                                key={p.membre_id}
                                                            >
                                                                <td className="px-4 py-2 font-medium text-gray-800">
                                                                    {
                                                                        p.membre_nom
                                                                    }
                                                                </td>
                                                                <td className="px-4 py-2 text-center">
                                                                    <PointageBadge
                                                                        statut={
                                                                            p.statut
                                                                        }
                                                                        justifiee={
                                                                            p.justifiee
                                                                        }
                                                                    />
                                                                </td>
                                                                <td className="px-4 py-2 text-gray-500">
                                                                    {p.pointe_le ||
                                                                        "-"}
                                                                </td>
                                                            </tr>
                                                        ),
                                                    )}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}

                                    {marquerTotalPages > 1 && (
                                        <Pagination
                                            currentPage={marquerPage}
                                            totalPages={marquerTotalPages}
                                            paginate={setMarquerPage}
                                        />
                                    )}

                                    <p className="text-xs text-gray-400 mt-4 text-center">
                                        Marquage 100% automatique par QR code.
                                        Aucun pointage manuel autorisé.
                                    </p>
                                </>
                            )}
                        </div>
                    )}

                    {/* TAB: ACTIVITÉS */}
                    {activeTab === "activites" && (
                        <div className="bg-white rounded-2xl shadow-xl p-6">
                            <h2 className="text-lg font-bold text-gray-900 mb-4">
                                Activités de la classe
                            </h2>

                            {activites.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucune activité enregistrée pour cette
                                    classe pour le moment.
                                </p>
                            ) : (
                                <div className="overflow-x-auto rounded-xl border border-gray-100">
                                    <table className="w-full text-sm">
                                        <thead className="bg-gray-50">
                                            <tr>
                                                <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                    Activité
                                                </th>
                                                <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                    Date
                                                </th>
                                                <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                    Lieu
                                                </th>
                                                <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                    Statut
                                                </th>
                                                <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                    Présents
                                                </th>
                                                <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                    Absents
                                                </th>
                                                <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                    En attente
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {activites.map((a) => (
                                                <tr
                                                    key={a.id}
                                                    onClick={() =>
                                                        selectionnerEtVoir(
                                                            a.id,
                                                        )
                                                    }
                                                    className="cursor-pointer hover:bg-gray-50"
                                                >
                                                    <td className="px-4 py-2 font-medium text-gray-800">
                                                        {a.titre}
                                                    </td>
                                                    <td className="px-4 py-2 text-gray-500 whitespace-nowrap">
                                                        <div>
                                                            {formatDateFr(a.date) ?? "-"}
                                                            {a.dateFin &&
                                                                ` → ${formatDateFr(a.dateFin) ?? a.dateFin}`}
                                                        </div>
                                                        {a.heure && (
                                                            <div className="text-xs text-gray-400">
                                                                {a.heure}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-2 text-gray-500">
                                                        <div className="flex items-center gap-1.5">
                                                            <MapPin className="w-3.5 h-3.5 text-gray-400" />
                                                            {a.lieu ||
                                                                "Non renseigné"}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2 text-center">
                                                        <StatutActiviteBadge
                                                            estCloture={
                                                                a.estCloture
                                                            }
                                                        />
                                                    </td>
                                                    <td className="px-4 py-2 text-center">
                                                        <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                                                            {a.presents}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-2 text-center">
                                                        <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                                            {a.absents}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-2 text-center">
                                                        <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-500">
                                                            {a.enAttente}
                                                        </span>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </div>
                    )}

                    {/* TAB: STATISTIQUES */}
                    {activeTab === "statistiques" && (
                        <div className="bg-white rounded-2xl shadow-xl p-6">
                            <h2 className="text-lg font-bold text-gray-900 mb-1">
                                Statistiques de participation
                            </h2>
                            <p className="text-sm text-gray-400 mb-5">
                                {tribu.nom}
                            </p>

                            {statsActivites.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucune activité à analyser pour le moment.
                                </p>
                            ) : (
                                <div className="space-y-4">
                                    {statsActivites.map((a) => {
                                        const pct =
                                            membres.length > 0
                                                ? Math.round(
                                                      (a.presents /
                                                          membres.length) *
                                                          100,
                                                  )
                                                : 0;
                                        return (
                                            <div key={a.id}>
                                                <div className="flex items-center justify-between mb-1.5 text-sm">
                                                    <span className="font-semibold text-gray-700">
                                                        {a.titre}{" "}
                                                        <span className="text-gray-400 font-normal">
                                                            {formatDateFr(a.date) ?? a.date}
                                                        </span>
                                                    </span>
                                                    <span className="font-bold text-gray-700">
                                                        {pct}%{" "}
                                                        <span className="text-gray-400 font-normal">
                                                            ({a.presents}/
                                                            {membres.length})
                                                        </span>
                                                    </span>
                                                </div>
                                                <div className="h-2.5 rounded-full bg-gray-100 overflow-hidden">
                                                    <div
                                                        className={`h-full rounded-full ${
                                                            pct >= 75
                                                                ? "bg-green-500"
                                                                : pct >= 40
                                                                  ? "bg-amber-500"
                                                                  : "bg-red-500"
                                                        }`}
                                                        style={{
                                                            width: `${pct}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    )}

                    {/* TAB: ABSENCES */}
                    {activeTab === "absences" && (
                        <div className="bg-white rounded-2xl shadow-xl p-6">
                            <h2 className="text-lg font-bold text-gray-900 mb-1">
                                {isToutesActivites
                                    ? "Absences répétées"
                                    : "Absents"}
                                {!isToutesActivites && activiteSelectionnee
                                    ? ` à ${activiteSelectionnee.titre}`
                                    : ""}
                            </h2>
                            {isToutesActivites ? (
                                <p className="text-sm text-gray-400 mb-4">
                                    Membres avec 3 absences ou plus, toutes
                                    activités confondues
                                </p>
                            ) : (
                                activiteSelectionnee && (
                                    <p className="text-sm text-gray-400 mb-4">
                                        {formatDateLong(
                                            activiteSelectionnee.date,
                                        )}{" "}
                                        ·{" "}
                                        {absentsActiviteSelectionnee.length}{" "}
                                        absent
                                        {absentsActiviteSelectionnee.length >
                                        1
                                            ? "s"
                                            : ""}
                                    </p>
                                )
                            )}

                            {!isToutesActivites && !activiteSelectionnee ? (
                                <p className="text-sm text-gray-400">
                                    Sélectionnez une activité pour voir ses
                                    absents.
                                </p>
                            ) : absencesAffichees.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    {isToutesActivites
                                        ? "Aucun membre n'a 3 absences ou plus pour le moment."
                                        : "Aucune absence pour cette activité."}
                                </p>
                            ) : (
                                <>
                                    <div className="space-y-2">
                                        {isToutesActivites
                                            ? paginatedAbsences.map((m) => (
                                                  <div
                                                      key={m.id}
                                                      className="flex items-center justify-between gap-4 flex-wrap p-3 rounded-xl bg-red-50/50 border border-red-100"
                                                  >
                                                      <span className="font-bold text-gray-800 text-sm">
                                                          {m.nom}
                                                      </span>
                                                      <div className="flex items-center gap-3 shrink-0">
                                                          <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700">
                                                              {m.nbAbsences}{" "}
                                                              absences
                                                          </span>
                                                          <button
                                                              onClick={() =>
                                                                  setVoirMembre(
                                                                      m,
                                                                  )
                                                              }
                                                              className="text-xs font-bold text-indigo-600 hover:underline"
                                                          >
                                                              Voir
                                                          </button>
                                                      </div>
                                                  </div>
                                              ))
                                            : paginatedAbsences.map((m) => {
                                            const justifiee =
                                                m.presenceActivite?.justifiee;
                                            const motifLabel =
                                                MOTIF_OPTIONS.find(
                                                    (o) =>
                                                        o.value ===
                                                        m.presenceActivite
                                                            ?.motifJustification,
                                                )?.label;
                                            return (
                                                <div
                                                    key={m.id}
                                                    className={`flex items-center justify-between gap-4 flex-wrap p-3 rounded-xl border ${
                                                        justifiee
                                                            ? "bg-green-50/50 border-green-100"
                                                            : "bg-red-50/50 border-red-100"
                                                    }`}
                                                >
                                                    <div>
                                                        <span className="font-bold text-gray-800 text-sm">
                                                            {m.nom}
                                                        </span>
                                                        {justifiee &&
                                                            motifLabel && (
                                                                <span className="text-xs text-gray-400 ml-2">
                                                                    {
                                                                        motifLabel
                                                                    }
                                                                </span>
                                                            )}
                                                    </div>
                                                    <div className="flex items-center gap-3 shrink-0">
                                                        {justifiee ? (
                                                            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-green-100 text-green-700">
                                                                <ShieldCheck className="w-3.5 h-3.5" />
                                                                Justifiée
                                                            </span>
                                                        ) : (
                                                            <>
                                                                <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-red-100 text-red-700">
                                                                    Absent
                                                                </span>
                                                                <button
                                                                    onClick={() =>
                                                                        openJustifyModal(
                                                                            m,
                                                                        )
                                                                    }
                                                                    className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 text-xs font-bold shadow-sm"
                                                                >
                                                                    <ShieldCheck className="w-3.5 h-3.5" />
                                                                    Justifier
                                                                </button>
                                                            </>
                                                        )}
                                                        <button
                                                            onClick={() =>
                                                                setVoirMembre(
                                                                    m,
                                                                )
                                                            }
                                                            className="text-xs font-bold text-indigo-600 hover:underline"
                                                        >
                                                            Voir
                                                        </button>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>

                                    {absencesTotalPages > 1 && (
                                        <Pagination
                                            currentPage={absencesPage}
                                            totalPages={absencesTotalPages}
                                            paginate={setAbsencesPage}
                                        />
                                    )}
                                </>
                            )}
                        </div>
                    )}

                    {/* TAB: ACTIVITÉ DES MEMBRES */}
                    {activeTab === "membres" && (
                        <div className="bg-white rounded-2xl shadow-xl p-6">
                            <div className="flex items-center justify-between mb-4 gap-4 flex-wrap">
                                <h2 className="text-lg font-bold text-gray-900">
                                    Activité des membres ({membres.length})
                                </h2>
                                {membres.length > 0 && (
                                    <div className="flex items-center gap-2">
                                        <div className="relative max-w-xs">
                                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" />
                                            <input
                                                type="text"
                                                value={draftSearchMembres}
                                                onChange={(e) =>
                                                    setDraftSearchMembres(
                                                        e.target.value,
                                                    )
                                                }
                                                onKeyDown={(e) =>
                                                    e.key === "Enter" &&
                                                    applySearchMembresActivite()
                                                }
                                                placeholder="Rechercher un membre..."
                                                className="input-control pl-9"
                                            />
                                        </div>
                                        <button
                                            onClick={
                                                applySearchMembresActivite
                                            }
                                            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold shrink-0"
                                        >
                                            <Search className="w-4 h-4" />
                                            Rechercher
                                        </button>
                                    </div>
                                )}
                            </div>

                            {membres.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucun membre affecté à cette tribu.
                                </p>
                            ) : filteredMembresActivite.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucun membre ne correspond à "
                                    {searchMembresActivite}".
                                </p>
                            ) : (
                                <>
                                    <div className="overflow-x-auto rounded-xl border border-gray-100">
                                        <table className="w-full text-sm">
                                            <thead className="bg-gray-50">
                                                <tr>
                                                    <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                        Membre
                                                    </th>
                                                    <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                        Présences
                                                    </th>
                                                    <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                        Absences
                                                    </th>
                                                    <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                        Taux
                                                    </th>
                                                    <th className="text-right px-4 py-2 font-semibold text-gray-600">
                                                        Actions
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-gray-100">
                                                {paginatedMembresActivite.map(
                                                    (m) => (
                                                        <tr key={m.id}>
                                                            <td className="px-4 py-2 font-medium text-gray-800">
                                                                {m.nom}
                                                            </td>
                                                            <td className="px-4 py-2 text-center">
                                                                <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-green-100 text-green-700">
                                                                    {
                                                                        m.nbPresences
                                                                    }
                                                                </span>
                                                            </td>
                                                            <td className="px-4 py-2 text-center">
                                                                <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                                                    {
                                                                        m.nbAbsences
                                                                    }
                                                                </span>
                                                            </td>
                                                            <td className="px-4 py-2 text-center text-gray-600">
                                                                {m.taux !==
                                                                null
                                                                    ? `${m.taux}%`
                                                                    : "-"}
                                                            </td>
                                                            <td className="px-4 py-2 text-right">
                                                                <button
                                                                    onClick={() =>
                                                                        setDetailMembreActivite(
                                                                            m,
                                                                        )
                                                                    }
                                                                    className="text-xs font-bold text-indigo-600 hover:underline"
                                                                >
                                                                    Voir
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>

                                    {membresActiviteTotalPages > 1 && (
                                        <Pagination
                                            currentPage={
                                                membresActivitePage
                                            }
                                            totalPages={
                                                membresActiviteTotalPages
                                            }
                                            paginate={
                                                setMembresActivitePage
                                            }
                                        />
                                    )}
                                </>
                            )}
                        </div>
                    )}

                    {/* TAB: HISTORIQUE (journal de pointage) */}
                    {activeTab === "historique" && (
                        <div className="bg-white rounded-2xl shadow-xl p-6">
                            <div className="flex items-center justify-between mb-4 gap-4 flex-wrap">
                                <h2 className="text-lg font-bold text-gray-900">
                                    Historique complet des présences (
                                    {pointages.length})
                                </h2>
                                {pointages.length > 0 && (
                                    <div className="relative max-w-xs">
                                        <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none" />
                                        <input
                                            type="text"
                                            value={search}
                                            onChange={(e) =>
                                                setSearch(e.target.value)
                                            }
                                            placeholder="Rechercher..."
                                            className="input-control pl-9"
                                        />
                                    </div>
                                )}
                            </div>

                            {membres.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucun membre affecté à cette tribu.
                                </p>
                            ) : activites.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucune activité enregistrée pour le moment
                                    — rien à afficher pour les membres.
                                </p>
                            ) : filteredPointages.length === 0 ? (
                                <p className="text-sm text-gray-400">
                                    Aucun pointage ne correspond à "{search}".
                                </p>
                            ) : (
                                <>
                                    <div className="overflow-x-auto rounded-xl border border-gray-100">
                                        <table className="w-full text-sm">
                                            <thead className="bg-gray-50">
                                                <tr>
                                                    <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                        Membre
                                                    </th>
                                                    <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                        Activité
                                                    </th>
                                                    <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                        Date de l'activité
                                                    </th>
                                                    <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                        Pointage
                                                    </th>
                                                    <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                        Pointé le
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-gray-100">
                                                {paginatedPointages.map(
                                                    (p) => (
                                                        <tr
                                                            key={`${p.membre_id}-${p.activite_id}`}
                                                        >
                                                            <td className="px-4 py-2 font-medium text-gray-800 whitespace-nowrap">
                                                                {p.membre_nom}
                                                            </td>
                                                            <td className="px-4 py-2 text-gray-700 whitespace-nowrap">
                                                                {
                                                                    p.activite_titre
                                                                }
                                                            </td>
                                                            <td className="px-4 py-2 text-gray-500 whitespace-nowrap">
                                                                <div>
                                                                    {(formatDateFr(p.activite_date) ?? p.activite_date) ||
                                                                        "-"}
                                                                </div>
                                                                {p.activite_heure && (
                                                                    <div className="text-xs text-gray-400">
                                                                        {
                                                                            p.activite_heure
                                                                        }
                                                                    </div>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-2 text-center">
                                                                <PointageBadge
                                                                    statut={
                                                                        p.statut
                                                                    }
                                                                    justifiee={
                                                                        p.justifiee
                                                                    }
                                                                />
                                                            </td>
                                                            <td className="px-4 py-2 text-gray-500 whitespace-nowrap">
                                                                {p.pointe_le ||
                                                                    "-"}
                                                            </td>
                                                        </tr>
                                                    ),
                                                )}
                                            </tbody>
                                        </table>
                                    </div>

                                    {totalPages > 1 && (
                                        <Pagination
                                            currentPage={currentPage}
                                            totalPages={totalPages}
                                            paginate={goToPage}
                                        />
                                    )}
                                </>
                            )}
                        </div>
                    )}
                </div>
            </div>

            {/* MODAL: activités absentes d'un membre */}
            {voirMembre && (
                <div className="fixed inset-0 z-[95] flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
                    <div className="bg-white w-full max-w-md rounded-3xl shadow-2xl overflow-hidden border border-gray-100">
                        <div className="px-6 py-4 border-b border-gray-100 bg-gray-50/50 flex justify-between items-center">
                            <h2 className="text-lg font-bold text-gray-900">
                                Absences de {voirMembre.nom}
                            </h2>
                            <button
                                onClick={() => setVoirMembre(null)}
                                className="p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg"
                            >
                                <XIcon className="w-5 h-5" />
                            </button>
                        </div>
                        <div className="p-6">
                            <ul className="divide-y divide-gray-100">
                                {membreActivitesAbsentes(voirMembre).map(
                                    (a) => (
                                        <li
                                            key={a.id}
                                            className="py-2.5 flex items-center justify-between text-sm"
                                        >
                                            <div>
                                                <span className="font-medium text-gray-800">
                                                    {a.titre}
                                                </span>
                                                <span className="text-gray-400 ml-2">
                                                    {formatDateFr(a.date) ?? a.date}
                                                </span>
                                            </div>
                                            {a.justifiee ? (
                                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-700 shrink-0">
                                                    <ShieldCheck className="w-3 h-3" />
                                                    Justifiée
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-red-100 text-red-700 shrink-0">
                                                    Non justifiée
                                                </span>
                                            )}
                                        </li>
                                    ),
                                )}
                            </ul>
                        </div>
                    </div>
                </div>
            )}

            {/* MODAL: justifier une absence */}
            {justifyMembre && (
                <div className="fixed inset-0 z-[96] flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
                    <div className="bg-white w-full max-w-md rounded-3xl shadow-2xl overflow-hidden border border-gray-100">
                        <div className="px-6 py-4 border-b border-gray-100 bg-gray-50/50 flex justify-between items-center">
                            <h2 className="text-lg font-bold text-gray-900">
                                Justifier l'absence
                            </h2>
                            <button
                                onClick={() => setJustifyMembre(null)}
                                className="p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg"
                            >
                                <XIcon className="w-5 h-5" />
                            </button>
                        </div>

                        {justifyStep === "confirm" ? (
                            <div className="p-6 space-y-5">
                                <p className="text-sm text-gray-600">
                                    <span className="font-bold text-gray-900">
                                        {justifyMembre.nom}
                                    </span>{" "}
                                    a peut-être eu un empêchement. Voulez-vous
                                    justifier son absence à{" "}
                                    <span className="font-bold">
                                        {activiteSelectionnee?.titre}
                                    </span>{" "}
                                    ?
                                </p>
                                <div className="flex justify-end gap-2">
                                    <button
                                        onClick={() =>
                                            setJustifyMembre(null)
                                        }
                                        className="px-5 py-2.5 rounded-xl text-sm font-bold bg-white border border-gray-300 text-gray-800 hover:bg-gray-50"
                                    >
                                        Non
                                    </button>
                                    <button
                                        onClick={() =>
                                            setJustifyStep("form")
                                        }
                                        className="px-5 py-2.5 rounded-xl text-sm font-bold bg-indigo-600 hover:bg-indigo-700 text-white"
                                    >
                                        Oui
                                    </button>
                                </div>
                            </div>
                        ) : (
                            <div className="p-6 space-y-4">
                                <div>
                                    <label className="text-xs font-bold text-gray-700 mb-1.5 block">
                                        Motif de l'absence
                                    </label>
                                    <Select2Single
                                        name="justify_motif"
                                        value={justifyMotif}
                                        onChange={(e) =>
                                            setJustifyMotif(e.target.value)
                                        }
                                        options={MOTIF_OPTIONS}
                                        placeholder="Choisir un motif..."
                                    />
                                </div>
                                <div>
                                    <label className="text-xs font-bold text-gray-700 mb-1.5 block">
                                        Précisions (facultatif)
                                    </label>
                                    <textarea
                                        value={justifyDetail}
                                        onChange={(e) =>
                                            setJustifyDetail(e.target.value)
                                        }
                                        rows={3}
                                        placeholder="Détails sur l'absence..."
                                        className="input-control"
                                    />
                                </div>
                                <div className="flex justify-end gap-2 pt-2">
                                    <button
                                        onClick={() =>
                                            setJustifyStep("confirm")
                                        }
                                        className="px-5 py-2.5 rounded-xl text-sm font-bold bg-white border border-gray-300 text-gray-800 hover:bg-gray-50"
                                    >
                                        Retour
                                    </button>
                                    <button
                                        onClick={envoyerJustification}
                                        disabled={
                                            !justifyMotif || sendingJustify
                                        }
                                        className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-bold bg-indigo-600 hover:bg-indigo-700 text-white disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        <ShieldCheck className="w-4 h-4" />
                                        {sendingJustify
                                            ? "Envoi..."
                                            : "Confirmer"}
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            )}

            {/* MODAL: détail présent/absent à chaque activité pour un membre */}
            {detailMembreActivite && (
                <div className="fixed inset-0 z-[96] flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm">
                    <div className="bg-white w-full max-w-lg max-h-[85vh] rounded-3xl shadow-2xl overflow-hidden border border-gray-100 flex flex-col">
                        <div className="px-6 py-4 border-b border-gray-100 bg-gray-50/50 flex justify-between items-center shrink-0">
                            <div>
                                <h2 className="text-lg font-bold text-gray-900">
                                    {detailMembreActivite.nom}
                                </h2>
                                <p className="text-xs text-gray-500 mt-0.5">
                                    {detailMembreActivite.nbPresences}{" "}
                                    présence
                                    {detailMembreActivite.nbPresences > 1
                                        ? "s"
                                        : ""}{" "}
                                    ·{" "}
                                    {detailMembreActivite.nbAbsences} absence
                                    {detailMembreActivite.nbAbsences > 1
                                        ? "s"
                                        : ""}
                                </p>
                            </div>
                            <button
                                onClick={() =>
                                    setDetailMembreActivite(null)
                                }
                                className="p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg"
                            >
                                <XIcon className="w-5 h-5" />
                            </button>
                        </div>
                        <div className="p-6 overflow-y-auto">
                            <div className="overflow-x-auto rounded-xl border border-gray-100">
                                <table className="w-full text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                Activité
                                            </th>
                                            <th className="text-left px-4 py-2 font-semibold text-gray-600">
                                                Date
                                            </th>
                                            <th className="text-center px-4 py-2 font-semibold text-gray-600">
                                                Statut
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {activites.map((a) => {
                                            const p =
                                                detailMembreActivite.presences.find(
                                                    (p) =>
                                                        p.activite_id ===
                                                        a.id,
                                                );
                                            return (
                                                <tr key={a.id}>
                                                    <td className="px-4 py-2 font-medium text-gray-800">
                                                        {a.titre}
                                                    </td>
                                                    <td className="px-4 py-2 text-gray-500">
                                                        {formatDateFr(a.date) ?? "-"}
                                                    </td>
                                                    <td className="px-4 py-2 text-center">
                                                        <PointageBadge
                                                            statut={
                                                                p?.statut
                                                            }
                                                            justifiee={
                                                                p?.justifiee
                                                            }
                                                        />
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

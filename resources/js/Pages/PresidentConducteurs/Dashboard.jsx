import { useState } from "react";
import { Link, router, usePage } from "@inertiajs/react";
import { ArrowLeft, RotateCcw } from "lucide-react";
import DashboardIntro from "@/Components/DashboardIntro";
import PriereRequestButton from "@/Components/PriereRequestButton";
import { withBasePath } from "../../Utils/urlHelper";
import TabValidationActes from "./Tabs/TabValidationActes";
import TabPresences from "./Tabs/TabPresences";
import TabProgrammes from "./Tabs/TabProgrammes";
import TabAnnuaire from "./Tabs/TabAnnuaire";
import TabTresorerie from "./Tabs/TabTresorerie";
import TabFlashInfo from "./Tabs/TabFlashInfo";
import TabSondages from "./Tabs/TabSondages";

import TabFichesConducteurs from "./Tabs/TabFichesConducteurs";

// Options de la barre de filtres de l'onglet « Statistiques »
// (les valeurs sont envoyées au serveur : stats_du, stats_au, stats_type, stats_classe_id, stats_statut).
const STATS_TYPE_OPTIONS = [
    ["", "Tous les types"],
    ["bapteme", "Baptême"],
    ["premiere_communion", "Première communion"],
    ["mariage", "Mariage"],
    ["naissance", "Naissance"],
    ["deces", "Décès"],
    ["grace", "Action de grâce"],
    ["priere", "Prière d'intercession"],
];

const STATS_STATUT_OPTIONS = [
    ["", "Tous les statuts"],
    ["SOUMISE", "Soumise"],
    ["EN_ATTENTE_CONDUCTEUR", "En attente du conducteur"],
    ["TRANSMISE_AU_BUREAU_CONDUCTEUR", "Transmise au Bureau des Conducteurs"],
    ["TRANSMISE_AU_PASTEUR", "Transmise au Pasteur"],
    ["VALIDEE", "Validée"],
    ["REFUSEE_PAR_CONDUCTEUR", "Refusée par le conducteur"],
    ["REFUSEE_PAR_BUREAU_CONDUCTEUR", "Refusée par le Bureau des Conducteurs"],
    ["REFUSEE_PAR_PASTEUR", "Refusée par le Pasteur"],
    ["CELEBRE", "Célébré"],
    ["TERMINE", "Terminé"],
    ["PUBLIEE", "Publiée"],
    ["ARCHIVEE", "Archivée"],
    ["ANNULEE", "Annulée"],
];

const TABS = [
    { id: "fiches_conducteurs", label: "Fiche baptême / communion" },
    { id: "actes", label: "Validation des actes" },
    { id: "presences", label: "Présences" },
    { id: "programmes", label: "Programmes d'activité" },
    { id: "annuaire", label: "Annuaire" },
    { id: "tresorerie", label: "Trésorerie" },
    { id: "flash_info", label: "Flash info" },
    { id: "sondages", label: "Sondages" },
    { id: "statistiques", label: "Statistiques" },
];

export default function Dashboard({
    actes,
    historique,
    historiqueClasses = [],
    pendingCount,
    validatedCount,
    refusedCount,
    listesSacrements = [],
    classesPresence,
    classesProgrammes,
    members,
    families,
    classes,
    view,
    cotisations,
    annuaireUser,
    filters,
    filterOptions,
    globalStats,
    tresorerieClasses,
    cotisationsParClasse,
    encouragements,
    flashInfos,
    sondages,
    seenSurveyIds,
    allMembers = [],
    statsActes = {},
}) {
    const { auth } = usePage().props;
    const [activeTab, setActiveTab] = useState("actes");

    // Filtres de l'onglet « Statistiques » : initialisés depuis l'URL (les filtres
    // appliqués sont renvoyés par le serveur dans statsActes.filtres et reflétés
    // dans l'URL grâce à replace:true). Chaque changement déclenche un rechargement
    // partiel de la prop statsActes → KPI et répartitions recalculés côté serveur.
    const [statsFiltres, setStatsFiltres] = useState(() => {
        const p = new URLSearchParams(window.location.search);
        return {
            stats_du: p.get("stats_du") || "",
            stats_au: p.get("stats_au") || "",
            stats_type: p.get("stats_type") || "",
            stats_classe_id: p.get("stats_classe_id") || "",
            stats_statut: p.get("stats_statut") || "",
        };
    });

    const applyStatsFiltres = (next) => {
        setStatsFiltres(next);
        router.get(
            window.location.pathname,
            { ...Object.fromEntries(new URLSearchParams(window.location.search)), ...next },
            { preserveState: true, preserveScroll: true, replace: true, only: ["statsActes"] }
        );
    };

    const resetStatsFiltres = () => {
        const empty = { stats_du: "", stats_au: "", stats_type: "", stats_classe_id: "", stats_statut: "" };
        applyStatsFiltres(empty);
    };

    // KPIs calculés côté serveur sur le dernier statut de chaque acte.
    // Repli sur les anciens compteurs si la prop n'est pas fournie.
    const kpisActes = statsActes?.kpis ?? {
        en_cours: pendingCount,
        succes: validatedCount,
        echec: refusedCount,
        total: pendingCount + validatedCount + refusedCount,
    };

    // Lien de retour dynamique selon le rôle réel de l'utilisateur
    const backRoute = ['conducteur', 'bureau_conducteur'].includes(auth?.user?.role)
        ? '/conducteur/dashboard'
        : '/dashboard';

    return (
        <div
            className="min-h-screen admin-page px-4 sm:px-6 lg:px-8"
            style={{
                background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)",
                minHeight: "100vh",
                position: "relative",
                overflowX: "hidden",
            }}
        >
            <div className="mx-auto py-12 px-4 sm:px-6 lg:px-8">
                <Link
                    href={withBasePath("", backRoute)}
                    className="inline-flex items-center gap-2 px-4 py-2 mb-6 rounded-lg bg-white text-slate-700 border border-slate-200 shadow-sm font-semibold hover:bg-slate-50 transition-colors"
                >
                    <ArrowLeft size={16} />
                    Retour au tableau de bord
                </Link>

                <DashboardIntro title="MON ESPACE PRÉSIDENT DES CONDUCTEURS" />

                <div className="flex justify-end mb-4">
                    <PriereRequestButton
                        submitUrl="/president-conducteurs/annonces"
                        familyMembers={allMembers}
                        circuitLabel="Pasteur → Publication"
                    />
                </div>

                <nav className="bg-white p-1 rounded-lg shadow-md border flex flex-wrap justify-center gap-1 mb-6">
                    {TABS.map((tab) => (
                        <button
                            key={tab.id}
                            onClick={() => setActiveTab(tab.id)}
                            className={`relative px-4 py-2 rounded-md text-sm font-semibold transition-colors ${
                                activeTab === tab.id
                                    ? "bg-blue-500 text-white shadow-sm"
                                    : "text-gray-600 hover:text-gray-900 hover:bg-gray-100"
                            }`}
                        >
                            {tab.label}
                            {tab.id === "actes" && pendingCount > 0 && (
                                <span className="absolute -top-2 -right-2 inline-flex items-center justify-center min-w-[20px] h-[20px] px-1 rounded-full bg-red-500 text-white text-[11px] font-bold shadow animate-pulse">
                                    {pendingCount > 99 ? "99+" : pendingCount}
                                </span>
                            )}
                        </button>
                    ))}
                </nav>

                {activeTab === "fiches_conducteurs" && <TabFichesConducteurs />}
                {activeTab === "actes" && (
                    <TabValidationActes
                        actes={actes}
                        historique={historique}
                        historiqueClasses={historiqueClasses}
                        pendingCount={pendingCount}
                        validatedCount={validatedCount}
                        refusedCount={refusedCount}
                        kpisActes={statsActes?.kpis ?? null}
                        listesSacrements={listesSacrements}
                    />
                )}
                {activeTab === "presences" && (
                    <TabPresences classesPresence={classesPresence} />
                )}
                {activeTab === "programmes" && (
                    <TabProgrammes classesProgrammes={classesProgrammes} />
                )}
                {activeTab === "annuaire" && (
                    <TabAnnuaire
                        members={members}
                        families={families}
                        classes={classes}
                        view={view}
                        cotisations={cotisations}
                        annuaireUser={annuaireUser}
                        filters={filters}
                        filterOptions={filterOptions}
                    />
                )}
                {activeTab === "tresorerie" && (
                    <TabTresorerie
                        globalStats={globalStats}
                        tresorerieClasses={tresorerieClasses}
                        cotisationsParClasse={cotisationsParClasse}
                        encouragements={encouragements}
                    />
                )}
                {activeTab === "flash_info" && (
                    <TabFlashInfo flashInfos={flashInfos} />
                )}
                {activeTab === "sondages" && (
                    <TabSondages
                        sondages={sondages}
                        seenSurveyIds={seenSurveyIds}
                    />
                )}
                {activeTab === "statistiques" && (
                    <div className="bg-white rounded-xl shadow-sm border p-6">
                        <h3 className="text-xl font-bold text-gray-900 mb-4">Statistiques des actes liturgiques</h3>

                        {/* Barre de filtres : période, type, classe, statut.
                            Recalcule côté serveur les KPI et les répartitions ci-dessous. */}
                        <div className="flex flex-wrap items-end gap-2 mb-6 p-3 bg-gray-50 border border-gray-200 rounded-xl">
                            <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-500">
                                Du
                                <input
                                    type="date"
                                    aria-label="Statistiques : à partir du"
                                    value={statsFiltres.stats_du}
                                    onChange={(e) => applyStatsFiltres({ ...statsFiltres, stats_du: e.target.value })}
                                    className="border rounded-lg px-2.5 py-2 text-sm font-normal text-gray-700 bg-white"
                                />
                            </label>
                            <label className="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-500">
                                Au
                                <input
                                    type="date"
                                    aria-label="Statistiques : jusqu'au"
                                    value={statsFiltres.stats_au}
                                    onChange={(e) => applyStatsFiltres({ ...statsFiltres, stats_au: e.target.value })}
                                    className="border rounded-lg px-2.5 py-2 text-sm font-normal text-gray-700 bg-white"
                                />
                            </label>
                            <select
                                aria-label="Statistiques : type d'acte"
                                value={statsFiltres.stats_type}
                                onChange={(e) => applyStatsFiltres({ ...statsFiltres, stats_type: e.target.value })}
                                className="border rounded-lg px-3 py-2 text-sm text-gray-700 bg-white"
                            >
                                {STATS_TYPE_OPTIONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                            </select>
                            <select
                                aria-label="Statistiques : classe"
                                value={statsFiltres.stats_classe_id}
                                onChange={(e) => applyStatsFiltres({ ...statsFiltres, stats_classe_id: e.target.value })}
                                className="border rounded-lg px-3 py-2 text-sm text-gray-700 bg-white"
                            >
                                <option value="">Toutes les classes</option>
                                {historiqueClasses.map((c) => <option key={c.id} value={String(c.id)}>{c.nom}</option>)}
                            </select>
                            <select
                                aria-label="Statistiques : statut"
                                value={statsFiltres.stats_statut}
                                onChange={(e) => applyStatsFiltres({ ...statsFiltres, stats_statut: e.target.value })}
                                className="border rounded-lg px-3 py-2 text-sm text-gray-700 bg-white"
                            >
                                {STATS_STATUT_OPTIONS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                            </select>
                            <button
                                type="button"
                                onClick={resetStatsFiltres}
                                className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold border border-gray-300 text-gray-600 rounded-lg hover:bg-white transition-colors"
                            >
                                <RotateCcw size={12} /> Réinitialiser
                            </button>
                        </div>

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
                            <div className="bg-amber-50 border border-amber-200 rounded-xl p-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-10 h-10 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center">
                                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                            <path strokeLinecap="round" strokeLinejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <p className="text-2xl font-black text-gray-900">{kpisActes.en_cours}</p>
                                        <p className="text-xs text-gray-500 font-medium">En cours</p>
                                    </div>
                                </div>
                            </div>
                            <div className="bg-green-50 border border-green-200 rounded-xl p-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-10 h-10 rounded-lg bg-green-100 text-green-700 flex items-center justify-center">
                                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                            <path strokeLinecap="round" strokeLinejoin="round" d="M5 13l4 4L19 7" />
                                        </svg>
                                    </div>
                                    <div>
                                        <p className="text-2xl font-black text-gray-900">{kpisActes.succes}</p>
                                        <p className="text-xs text-gray-500 font-medium">Succès</p>
                                    </div>
                                </div>
                            </div>
                            <div className="bg-red-50 border border-red-200 rounded-xl p-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-10 h-10 rounded-lg bg-red-100 text-red-700 flex items-center justify-center">
                                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                            <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </div>
                                    <div>
                                        <p className="text-2xl font-black text-gray-900">{kpisActes.echec}</p>
                                        <p className="text-xs text-gray-500 font-medium">Échec</p>
                                    </div>
                                </div>
                            </div>
                            <div className="bg-gray-50 border border-gray-200 rounded-xl p-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-10 h-10 rounded-lg bg-gray-100 text-gray-700 flex items-center justify-center">
                                        <svg width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                            <path strokeLinecap="round" strokeLinejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                    </div>
                                    <div>
                                        <p className="text-2xl font-black text-gray-900">{kpisActes.total}</p>
                                        <p className="text-xs text-gray-500 font-medium">Total</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <div className="bg-white border border-gray-200 rounded-xl p-4">
                                <h4 className="font-semibold text-gray-900 mb-4">Répartition par type d'acte</h4>
                                <div className="space-y-2">
                                    {(() => {
                                        // Utilise statsActes.par_type (données complètes backend) ou fallback sur agrégation actes/historique/listesSacrements
                                        const statsType = statsActes?.par_type || {};

                                        // Si statsActes est vide, agréger depuis actes.data, historique.data et listesSacrements
                                        if (Object.keys(statsType).length === 0) {
                                            const aggregated = {};
                                            [...(actes?.data || []), ...(historique?.data || [])].forEach(a => {
                                                const t = a.type_acte || 'inconnu';
                                                aggregated[t] = (aggregated[t] || 0) + 1;
                                            });
                                            listesSacrements.forEach(liste => {
                                                liste.candidats?.forEach(c => {
                                                    const t = c.type || c.type_acte || 'inconnu';
                                                    aggregated[t] = (aggregated[t] || 0) + 1;
                                                });
                                            });
                                            return Object.entries(aggregated);
                                        }
                                        return Object.entries(statsType);
                                    })().map(([type, count]) => {
                                        // Libellés français propres
                                        const typeLabels = {
                                            'bapteme': 'Baptême',
                                            'premiere_communion': 'Première communion',
                                            'bapteme_premiere_communion': 'Baptême + Première communion',
                                            'mariage': 'Mariage',
                                            'naissance': 'Présentation d\'enfant',
                                            'deces': 'Décès',
                                            'priere': 'Prière d\'intercession',
                                            'grace': 'Action de grâce',
                                            'generale': 'Annonce générale',
                                            'annonce': 'Annonce',
                                            'annonce_liturgique': 'Annonce liturgique',
                                            'felicitations': 'Félicitations',
                                        };
                                        const label = typeLabels[type] || type.replace(/_/g, ' ');
                                        return (
                                            <div key={type} className="flex items-center justify-between">
                                                <span className="text-sm text-gray-700">{label}</span>
                                                <span className="font-semibold text-gray-900">{count}</span>
                                            </div>
                                        );
                                    })}
                                    {(() => {
                                        const statsType = statsActes?.par_type || {};
                                        const hasData = Object.keys(statsType).length > 0 ||
                                            (actes?.data?.length > 0) ||
                                            (historique?.data?.length > 0) ||
                                            (listesSacrements?.some(l => l.candidats?.length > 0));
                                        if (!hasData) {
                                            return (
                                                <div className="text-center py-4 text-gray-500 text-sm">
                                                    Aucun acte liturgique enregistré pour le moment.
                                                </div>
                                            );
                                        }
                                        return null;
                                    })()}
                                </div>
                            </div>
                            <div className="bg-white border border-gray-200 rounded-xl p-4">
                                <h4 className="font-semibold text-gray-900 mb-4">Répartition par classe</h4>
                                <div className="space-y-2">
                                    {(() => {
                                        // Utilise statsActes.par_classe (données complètes backend)
                                        const statsClasse = statsActes?.par_classe || {};

                                        // Si statsActes est vide, agréger depuis actes.data, historique.data
                                        if (Object.keys(statsClasse).length === 0) {
                                            const aggregated = {};
                                            [...(actes?.data || []), ...(historique?.data || [])].forEach(a => {
                                                const c = a.classe?.nom || 'Sans classe';
                                                aggregated[c] = (aggregated[c] || 0) + 1;
                                            });
                                            return Object.entries(aggregated);
                                        }
                                        return Object.entries(statsClasse);
                                    })().map(([classe, count]) => (
                                        <div key={classe} className="flex items-center justify-between">
                                            <span className="text-sm text-gray-700">{classe}</span>
                                            <span className="font-semibold text-gray-900">{count}</span>
                                        </div>
                                    ))}
                                    {(() => {
                                        const statsClasse = statsActes?.par_classe || {};
                                        const hasData = Object.keys(statsClasse).length > 0 ||
                                            (actes?.data?.length > 0) ||
                                            (historique?.data?.length > 0);
                                        if (!hasData) {
                                            return (
                                                <div className="text-center py-4 text-gray-500 text-sm">
                                                    Aucun acte liturgique enregistré pour le moment.
                                                </div>
                                            );
                                        }
                                        return null;
                                    })()}
                                </div>
                            </div>
                            <div className="bg-white border border-gray-200 rounded-xl p-4">
                                <h4 className="font-semibold text-gray-900 mb-4">Répartition par statut</h4>
                                <div className="space-y-2">
                                    {(() => {
                                        // Données consolidées serveur (statsActes.par_statut, filtrées par la barre ci-dessus) ;
                                        // repli sur l'agrégation locale si la prop est absente.
                                        const statsStatutSrv = statsActes?.par_statut || {};
                                        if (Object.keys(statsStatutSrv).length > 0) {
                                            return Object.entries(statsStatutSrv);
                                        }
                                        const aggregated = {};
                                        [...(actes?.data || []), ...(historique?.data || [])].forEach(a => {
                                            const s = a.statut || 'inconnu';
                                            aggregated[s] = (aggregated[s] || 0) + 1;
                                        });
                                        listesSacrements.forEach(liste => {
                                            liste.candidats?.forEach(c => {
                                                const s = c.suivi_sacrement?.etape || c.statut || 'soumis';
                                                aggregated[s] = (aggregated[s] || 0) + 1;
                                            });
                                        });
                                        return Object.entries(aggregated);
                                    })().map(([statut, count]) => {
                                        // Libellés français propres pour statuts
                                        const statutLabels = {
                                            'EN_ATTENTE_CONDUCTEUR': 'En attente du conducteur',
                                            'TRANSMISE_AU_BUREAU_CONDUCTEUR': 'Transmise au Bureau',
                                            'TRANSMISE_AU_PASTEUR': 'Transmise au Pasteur',
                                            'VALIDEE': 'Validée',
                                            'PUBLIEE': 'Publiée',
                                            'CELEBRE': 'Célébré',
                                            'TERMINE': 'Terminé',
                                            'ARCHIVEE': 'Archivée',
                                            'REFUSEE_PAR_CONDUCTEUR': 'Refusée par le conducteur',
                                            'REFUSEE_PAR_BUREAU_CONDUCTEUR': 'Refusée par le Bureau',
                                            'REFUSEE_PAR_PASTEUR': 'Refusée par le Pasteur',
                                            'ANNULEE': 'Annulée',
                                            'soumis': 'Soumis',
                                            'transmis': 'Transmis au Bureau',
                                            'bureau': 'Au Bureau',
                                            'admis': 'Admis',
                                            'refuse': 'Refusé',
                                            'a_corriger': 'À corriger',
                                        };
                                        const label = statutLabels[statut] || statut.replace(/_/g, ' ');
                                        return (
                                            <div key={statut} className="flex items-center justify-between">
                                                <span className="text-sm text-gray-700">{label}</span>
                                                <span className="font-semibold text-gray-900">{count}</span>
                                            </div>
                                        );
                                    })}
                                    {(() => {
                                        const statsStatutSrv = statsActes?.par_statut || {};
                                        if (Object.keys(statsStatutSrv).length > 0) return null;
                                        const aggregated = {};
                                        [...(actes?.data || []), ...(historique?.data || [])].forEach(a => {
                                            const s = a.statut || 'inconnu';
                                            aggregated[s] = (aggregated[s] || 0) + 1;
                                        });
                                        listesSacrements.forEach(liste => {
                                            liste.candidats?.forEach(c => {
                                                const s = c.suivi_sacrement?.etape || c.statut || 'soumis';
                                                aggregated[s] = (aggregated[s] || 0) + 1;
                                            });
                                        });
                                        if (Object.keys(aggregated).length === 0) {
                                            return (
                                                <div className="text-center py-4 text-gray-500 text-sm">
                                                    Aucun acte liturgique enregistré pour le moment.
                                                </div>
                                            );
                                        }
                                        return null;
                                    })()}
                                </div>
                            </div>
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

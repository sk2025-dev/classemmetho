import { Link } from "@inertiajs/react";
import DashboardIntro from "@/Components/DashboardIntro";
import { withBasePath } from "../../Utils/urlHelper";

// --- COMPOSANT ICÔNE ---
const Icon = ({ name, className }) => {
    const icons = {
        inscription: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 019.374 21c-2.331 0-4.512-.645-6.374-1.766z"
            />
        ),
        presence: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5"
            />
        ),
        tresorerie: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
            />
        ),
        liturgique: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M12 21a9.004 9.004 0 008.716-6.747M12 21a9.004 9.004 0 01-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 017.843 4.582M12 3a8.997 8.997 0 00-7.843 4.582m15.686 0A11.953 11.953 0 0112 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0121 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0112 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 013 12c0-1.605.42-3.113 1.157-4.418"
            />
        ),
        sondage: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25zM6.75 12h.008v.008H6.75V12zm0 3h.008v.008H6.75V15zm0 3h.008v.008H6.75V18z"
            />
        ),
        priere: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25"
            />
        ),
        programme: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5m-9-6h.008v.008H12v-.008zM12 15h.008v.008H12V15zm0 2.25h.008v.008H12v-.008zM9.75 15h.008v.008H9.75V15zm0 2.25h.008v.008H9.75v-.008zM7.5 15h.008v.008H7.5V15zm0 2.25h.008v.008H7.5v-.008zm6.75-4.5h.008v.008h-.008v-.008zm0 2.25h.008v.008h-.008V15zm0 2.25h.008v.008h-.008v-.008zm2.25-4.5h.008v.008H16.5v-.008zm0 2.25h.008v.008H16.5V15z"
            />
        ),
        annuaire: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"
            />
        ),
        logout: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"
            />
        ),
        transfert: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M7.5 21L3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"
            />
        ),
        tribu: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M18 18.72a9.094 9.094 0 003.741-.479 3 3 0 00-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0112 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 016 18.719m12 0a5.971 5.971 0 00-.941-3.197m0 0A5.995 5.995 0 0012 12.75a5.995 5.995 0 00-5.058 2.772m0 0a3 3 0 00-4.681 2.72 8.986 8.986 0 003.74.477m.94-3.197a5.971 5.971 0 00-.94 3.197M15 6.75a3 3 0 11-6 0 3 3 0 016 0zm6 3a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0zm-13.5 0a2.25 2.25 0 11-4.5 0 2.25 2.25 0 014.5 0z"
            />
        ),
        secretariat: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5C21.75 4.254 21.246 3.75 20.625 3.75H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"
            />
        ),
        fimeco: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M3 10h18M5 10V8l7-4 7 4v2M6 10v8m4-8v8m4-8v8m4-8v8M4 18h16v2H4z"
            />
        ),
        // Icône carte bancaire : même icône que la carte « Ma carte virtuelle »
        // de l'espace Membre de famille.
        carte: (
            <path
                strokeLinecap="round"
                strokeLinejoin="round"
                d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0018.75 4.5H5.25A2.25 2.25 0 003 6.75v10.5A2.25 2.25 0 005.25 19.5z"
            />
        ),
    };
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            fill="none"
            viewBox="0 0 24 24"
            strokeWidth={1.5}
            stroke="currentColor"
            className={className}
        >
            {icons[name] || icons.inscription}
        </svg>
    );
};

const NotificationBadge = ({ count }) => (
    <span className="absolute top-4 right-4 inline-flex animate-pulse items-center gap-1 rounded-full bg-red-600 px-2 py-1 text-[10px] font-bold text-white shadow-[0_10px_24px_rgba(220,38,38,0.28)]">
        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            className="h-3.5 w-3.5"
        >
            <path d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5" />
            <path d="M9 17a3 3 0 006 0" />
        </svg>
        <span>{count > 99 ? "99+" : count}</span>
    </span>
);

export default function Dashboard({
    pendingInscriptions,
    auth,
    familyStats,
    familyData,
    validatedActesCount = 0,
    flashInfoBadgeCount = 0,
    surveyBadgeCount = 0,
    prayerBadgeCount = 0,
    isClassTresorier = false,
    isClassPresenceMarker = false,
    pendingTransfers = 0,
    secretariatPendingCount = 0,
    sacrementsACorrigerCount = 0,
    carteVirtuelleActive = false,
}) {
    const menuItems = [
        {
            title: "Inscriptions",
            desc: "Mes membres de famille",
            icon: "inscription",
            href: "/responsable-famille/inscriptions",
            color: "text-blue-600",
            bg: "bg-blue-100",
        },
        {
            title: "Transferts",
            desc: "Sorties et changements de classe",
            icon: "transfert",
            href: "/responsable-famille/transferts",
            color: "text-violet-600",
            bg: "bg-violet-100",
        },
        ...(auth?.user?.classe?.has_tribus
            ? [
                  {
                      title: "Tribu",
                      desc: "Votre tribu et son suivi",
                      icon: "tribu",
                      href: "/responsable-famille/tribu",
                      color: "text-orange-600",
                      bg: "bg-orange-100",
                  },
              ]
            : []),
        {
            title: "Présences",
            desc: "Gestion des présences",
            icon: "presence",
            href: "/responsable-famille/presences",
            color: "text-green-600",
            bg: "bg-green-100",
        },
        {
            title: "Trésorerie",
            desc: "FIMECO, Autres cotisations",
            icon: "tresorerie",
            href: "/responsable-famille/tresorerie",
            color: "text-yellow-600",
            bg: "bg-yellow-100",
        },
        ...(isClassTresorier
            ? [
                  {
                      title: "Trésorerie de classe",
                      desc: "Gestion financière de votre classe",
                      icon: "tresorerie",
                      href: "/tresorier/tresorerie",
                      color: "text-emerald-700",
                      bg: "bg-emerald-100",
                  },
              ]
            : []),
        ...(isClassPresenceMarker
            ? [
                  {
                      title: "Marquage présences classe",
                      desc: "Vérification finale des présences",
                      icon: "presence",
                      href: "/membre-famille/presences/marquage",
                      color: "text-cyan-700",
                      bg: "bg-cyan-100",
                  },
              ]
            : []),
        {
            title: "Actes Liturgiques",
            desc: "Mariage, Baptême, etc.",
            icon: "liturgique",
            href: "/responsable-famille/liturgie",
            color: "text-purple-600",
            bg: "bg-purple-100",
        },
        {
            title: "Sondage",
            desc: "Participez aux sondages",
            icon: "sondage",
            href: "/responsable-famille/sondages",
            color: "text-pink-600",
            bg: "bg-pink-100",
        },
        {
            title: "Sujets de Prières",
            desc: "Partagez vos intentions",
            icon: "priere",
            href: "/responsable-famille/prieres",
            color: "text-indigo-600",
            bg: "bg-indigo-100",
        },
        {
            title: "Programme d'Activité",
            desc: "Calendrier des événements",
            icon: "programme",
            href: "/responsable-famille/programmes",
            color: "text-red-600",
            bg: "bg-red-100",
        },
        {
            title: "Annuaire",
            desc: "Annuaire de la communauté",
            icon: "annuaire",
            href: "/responsable-famille/annuaire",
            color: "text-teal-600",
            bg: "bg-teal-100",
        },
        ...(auth?.user?.can_manage_fimeco
            ? [
                  {
                      title: "Gestion FIMECO",
                      desc: "Suivi global, toutes classes",
                      icon: "fimeco",
                      href: "/fimeco",
                      color: "text-indigo-600",
                      bg: "bg-indigo-100",
                  },
              ]
            : []),
        ...(auth?.user?.can_manage_fimeco_classe
            ? [
                  {
                      title: "Point Focal FIMECO",
                      desc: "Suivi FIMECO de ma classe",
                      icon: "fimeco",
                      href: "/fimeco/classe",
                      color: "text-purple-600",
                      bg: "bg-purple-100",
                  },
              ]
            : []),
        ...(auth?.user?.is_secretariat
            ? [
                  {
                      title: "Secrétariat",
                      desc: "Archivage des demandes de prières",
                      icon: "secretariat",
                      href: "/secretariat/dashboard",
                      color: "text-slate-700",
                      bg: "bg-slate-100",
                  },
              ]
            : []),
        {
            // Accès direct à la carte virtuelle du membre connecté, comme dans
            // l'espace Membre de famille (même carte, même destination).
            title: "Ma carte virtuelle",
            desc: carteVirtuelleActive
                ? "Votre carte de membre avec QR code"
                : "Activation en attente pour votre classe",
            icon: "carte",
            href: "/ma-carte-virtuelle",
            color: "text-amber-600",
            bg: "bg-amber-100",
        },
    ];

    // Utilise uniquement le layout MainLayout qui fournit déjà le header
    return (
        <div
            className="min-h-screen admin-page px-4 sm:px-6 lg:px-8"
            style={{
                background:
                    "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)",
                minHeight: "100vh",
                position: "relative",
                overflowX: "hidden",
            }}
        >
            {/* MAIN CONTENT */}
            <div className="max-w-7xl mx-auto py-12 px-4 sm:px-6 lg:px-8">
                <DashboardIntro
                    title="ESPACE RESPONSABLE DE FAMILLE"
                    familyName={familyStats?.familyName ?? null}
                    classeLabel={
                        familyData?.classe_name ||
                        familyStats?.className ||
                        null
                    }
                />

                {/* STATISTIQUES DE FAMILLE - SUPPRIMÉES */}

                {/* GRID DASHBOARD - Cartes blanches sur fond violet */}
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    {menuItems.map((item, index) => (
                        <Link
                            key={index}
                            href={withBasePath("", item.href)}
                            className="group block relative"
                        >
                            {/* Filigrane logo supprimé */}
                            <div className="bg-white text-gray-800 rounded-xl shadow-xl hover:shadow-2xl hover:scale-105 transition-all duration-300 p-6 h-full border-2 border-yellow-400 group-hover:border-t-4 group-hover:border-blue-500 relative overflow-hidden z-10">
                                <div className="absolute top-0 right-0 p-4 opacity-5 group-hover:opacity-10 transition-opacity">
                                    <Icon
                                        name={item.icon}
                                        className="w-24 h-24"
                                    />
                                </div>
                                <div className="relative z-10">
                                    <div
                                        className={`w-12 h-12 ${item.bg} ${item.color} rounded-lg flex items-center justify-center mb-4 group-hover:bg-blue-600 group-hover:text-white transition-colors`}
                                    >
                                        <Icon
                                            name={item.icon}
                                            className="w-6 h-6"
                                        />
                                    </div>
                                    <h3 className="text-lg font-bold text-gray-900 mb-1 group-hover:text-blue-700 transition-colors">
                                        {item.title}
                                    </h3>
                                    <p className="text-sm text-gray-500 leading-snug">
                                        {item.desc}
                                    </p>
                                </div>
                                {/* Badge pour Inscription si pending */}
                                {item.icon === "inscription" &&
                                    pendingInscriptions > 0 && (
                                        <span className="absolute top-4 right-4 flex h-3 w-3">
                                            <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75"></span>
                                            <span className="relative inline-flex rounded-full h-3 w-3 bg-red-500"></span>
                                        </span>
                                    )}
                                {item.icon === "liturgique" &&
                                    ((validatedActesCount + flashInfoBadgeCount) > 0 || sacrementsACorrigerCount > 0) && (
                                        <span className="absolute top-4 right-4 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold shadow animate-pulse">
                                            {(validatedActesCount + flashInfoBadgeCount + sacrementsACorrigerCount) > 99 ? "99+" : (validatedActesCount + flashInfoBadgeCount + sacrementsACorrigerCount)}
                                        </span>
                                    )}
                                {item.icon === "liturgique" && sacrementsACorrigerCount > 0 && (
                                        <NotificationBadge count={sacrementsACorrigerCount} />
                                    )}
                                {item.icon === "sondage" &&
                                    surveyBadgeCount > 0 && (
                                        <NotificationBadge
                                            count={surveyBadgeCount}
                                        />
                                    )}
                                {item.icon === "priere" &&
                                    prayerBadgeCount > 0 && (
                                        <NotificationBadge
                                            count={prayerBadgeCount}
                                        />
                                    )}
                                {item.icon === "transfert" &&
                                    pendingTransfers > 0 && (
                                        <span className="absolute top-4 right-4 inline-flex items-center gap-1 bg-violet-600 text-white text-[10px] font-bold px-2 py-0.5 rounded-full shadow animate-pulse">
                                            <span>⇄</span>
                                            {pendingTransfers > 99 ? "99+" : pendingTransfers}
                                        </span>
                                    )}
                                {item.icon === "secretariat" &&
                                    secretariatPendingCount > 0 && (
                                        <NotificationBadge count={secretariatPendingCount} />
                                    )}
                            </div>
                        </Link>
                    ))}
                </div>
            </div>
        </div>
    );
}

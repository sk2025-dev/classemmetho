import React from "react";
import { Link } from "@inertiajs/react";
import {
    AlertCircle,
    Lock,
    User,
    Search,
    RefreshCw,
    Clock,
    Server,
    WifiOff,
    Home,
    ArrowLeft,
} from "lucide-react";

const ERROR_CONFIG = {
    400: {
        title: "Requête invalide",
        description: "La demande envoyée n'a pas pu être comprise. Vérifiez les informations saisies et réessayez.",
        icon: AlertCircle,
        iconColor: "text-orange-500",
        iconBg: "bg-orange-100",
        accentColor: "text-orange-700",
        accentBg: "bg-orange-50 border-orange-100",
    },
    401: {
        title: "Authentification requise",
        description: "Votre session a expiré ou vous devez être connecté pour accéder à cette page.",
        icon: Lock,
        iconColor: "text-blue-500",
        iconBg: "bg-blue-100",
        accentColor: "text-blue-700",
        accentBg: "bg-blue-50 border-blue-100",
        showLoginButton: true,
    },
    403: {
        title: "Accès refusé",
        description: "Vous n'avez pas les autorisations nécessaires pour accéder à cette ressource.",
        icon: User,
        iconColor: "text-red-500",
        iconBg: "bg-red-100",
        accentColor: "text-red-700",
        accentBg: "bg-red-50 border-red-100",
    },
    404: {
        title: "Page introuvable",
        description: "La page ou le document que vous recherchez n'existe pas ou a été déplacé.",
        icon: Search,
        iconColor: "text-gray-500",
        iconBg: "bg-gray-100",
        accentColor: "text-gray-700",
        accentBg: "bg-gray-50 border-gray-100",
    },
    419: {
        title: "Session expirée",
        description: "Votre session a expiré par mesure de sécurité. Veuillez actualiser la page et réessayer.",
        icon: RefreshCw,
        iconColor: "text-purple-500",
        iconBg: "bg-purple-100",
        accentColor: "text-purple-700",
        accentBg: "bg-purple-50 border-purple-100",
        showRefreshButton: true,
    },
    422: {
        title: "Données invalides",
        description: "Les informations fournies ne sont pas valides. Veuillez corriger les erreurs et réessayer.",
        icon: AlertCircle,
        iconColor: "text-orange-500",
        iconBg: "bg-orange-100",
        accentColor: "text-orange-700",
        accentBg: "bg-orange-50 border-orange-100",
    },
    429: {
        title: "Trop de tentatives",
        description: "Vous avez effectué trop de requêtes en peu de temps. Veuillez patienter quelques instants avant de réessayer.",
        icon: Clock,
        iconColor: "text-yellow-500",
        iconBg: "bg-yellow-100",
        accentColor: "text-yellow-700",
        accentBg: "bg-yellow-50 border-yellow-100",
    },
    500: {
        title: "Erreur interne du serveur",
        description: "Une erreur technique inattendue s'est produite. Notre équipe en a été informée.",
        icon: Server,
        iconColor: "text-red-500",
        iconBg: "bg-red-100",
        accentColor: "text-red-700",
        accentBg: "bg-red-50 border-red-100",
    },
    502: {
        title: "Service indisponible",
        description: "L'application est actuellement en maintenance ou temporairement surchargée. Merci de réessayer dans quelques minutes.",
        icon: WifiOff,
        iconColor: "text-indigo-500",
        iconBg: "bg-indigo-100",
        accentColor: "text-indigo-700",
        accentBg: "bg-indigo-50 border-indigo-100",
    },
    503: {
        title: "Service temporairement indisponible",
        description: "L'application est actuellement en maintenance ou temporairement surchargée. Merci de réessayer dans quelques minutes.",
        icon: WifiOff,
        iconColor: "text-indigo-500",
        iconBg: "bg-indigo-100",
        accentColor: "text-indigo-700",
        accentBg: "bg-indigo-50 border-indigo-100",
    },
    504: {
        title: "Délai d'attente dépassé",
        description: "Le serveur a mis trop de temps à répondre. Veuillez réessayer dans quelques instants.",
        icon: WifiOff,
        iconColor: "text-indigo-500",
        iconBg: "bg-indigo-100",
        accentColor: "text-indigo-700",
        accentBg: "bg-indigo-50 border-indigo-100",
    },
};

const DEFAULT_CONFIG = {
    title: "Erreur",
    description: "Une erreur est survenue. Veuillez réessayer plus tard.",
    icon: AlertCircle,
    iconColor: "text-gray-500",
    iconBg: "bg-gray-100",
    accentColor: "text-gray-700",
    accentBg: "bg-gray-50 border-gray-100",
};

export default function ErrorPage({ status, message }) {
    const config = ERROR_CONFIG[status] || DEFAULT_CONFIG;
    const IconComponent = config.icon;
    const displayMessage = message || config.description;

    return (
        <div className="min-h-screen flex items-center justify-center px-4"
            style={{ background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)" }}>
            <div className="max-w-md w-full">
                <div className="bg-white rounded-2xl shadow-xl overflow-hidden text-center p-8">
                    {/* Icône d'erreur */}
                    <div className={`w-20 h-20 mx-auto mb-6 rounded-full flex items-center justify-center ${config.iconBg}`}>
                        <IconComponent className={`w-10 h-10 ${config.iconColor}`} />
                    </div>

                    {/* Code HTTP discret */}
                    <div className="mb-4">
                        <span className="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-600 border border-gray-200">
                            <span className="font-mono">HTTP</span>
                            <span className="font-mono text-lg">{status}</span>
                        </span>
                    </div>

                    {/* Titre */}
                    <h1 className="text-2xl font-bold text-gray-900 mb-2">
                        {config.title}
                    </h1>

                    {/* Description */}
                    <p className="text-gray-600 mb-8 leading-relaxed">
                        {displayMessage}
                    </p>

                    {/* Actions principales */}
                    <div className="space-y-3">
                        {/* Bouton Retour à la page précédente */}
                        <button
                            onClick={() => window.history.back()}
                            className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors"
                            type="button"
                        >
                            <ArrowLeft className="w-5 h-5" />
                            Retour à la page précédente
                        </button>

                        {/* Bouton Actualiser la page (pour 419) */}
                        {config.showRefreshButton && (
                            <button
                                onClick={() => window.location.reload()}
                                className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-purple-600 text-white font-semibold hover:bg-purple-700 transition-colors"
                                type="button"
                            >
                                <RefreshCw className="w-5 h-5" />
                                Actualiser la page
                            </button>
                        )}

                        {/* Bouton Se connecter (pour 401) */}
                        {config.showLoginButton && (
                            <Link
                                href="/login"
                                className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-green-600 text-white font-semibold hover:bg-green-700 transition-colors"
                            >
                                <User className="w-5 h-5" />
                                Se connecter
                            </Link>
                        )}

                        {/* Bouton Retour à l'accueil / Tableau de bord */}
                        <Link
                            href="/"
                            className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-gray-200 text-gray-900 font-semibold hover:bg-gray-300 transition-colors"
                        >
                            <Home className="w-5 h-5" />
                            Retour à l'accueil
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    );
}
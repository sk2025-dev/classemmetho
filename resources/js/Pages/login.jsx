import React, { useState, useEffect, useRef } from "react";
import { useForm, Link, router, usePage } from "@inertiajs/react";
import { ArrowLeft, Eye, EyeOff } from "lucide-react";
import WelcomeLoader from "../Components/WelcomeLoader";
import { withBasePath } from "../Utils/urlHelper";

export default function Login() {
    const { csrf_token, app } = usePage().props;
    const basePath = app?.basePath || "";
    const withBase = (path) => withBasePath(basePath, path);
    const [step, setStep] = useState(1);
    const [showPassword, setShowPassword] = useState(false);
    const [isLoggingIn, setIsLoggingIn] = useState(false);
    const [errorMessage, setErrorMessage] = useState("");
    const [showWelcomeLoader, setShowWelcomeLoader] = useState(false);
    const [welcomeUserName, setWelcomeUserName] = useState("");
    const [welcomePhotoUrl, setWelcomePhotoUrl] = useState(null);
    const [redirectUrl, setRedirectUrl] = useState("");
    const [postLoginRedirect, setPostLoginRedirect] = useState("");

    // Countdown state for rate limiting
    const [retryAfter, setRetryAfter] = useState(0);
    const [isCountdown, setIsCountdown] = useState(false);
    const countdownRef = useRef(null);

    const { data, setData } = useForm({
        code_membre: "",
        password: "",
    });

    useEffect(() => {
        const query = new URLSearchParams(window.location.search);
        const redirectTo = query.get("redirect_to") || "";
        setPostLoginRedirect(redirectTo);
    }, []);

    // Countdown effect for rate limiting
    useEffect(() => {
        if (retryAfter > 0 && isCountdown) {
            countdownRef.current = setInterval(() => {
                setRetryAfter((prev) => {
                    if (prev <= 1) {
                        clearInterval(countdownRef.current);
                        setIsCountdown(false);
                        setErrorMessage("");
                        return 0;
                    }
                    return prev - 1;
                });
            }, 1000);
        }
        return () => clearInterval(countdownRef.current);
    }, [retryAfter, isCountdown]);

    const handleContinue = (e) => {
        e.preventDefault();
        if (data.code_membre.trim() !== "") {
            setStep(2);
            setErrorMessage("");
        }
    };

    const handleBack = () => {
        setStep(1);
        setData("password", "");
        setErrorMessage("");
    };

    const handleLogin = async (e) => {
        e.preventDefault();

        // Validation côté client
        if (!data.code_membre.trim() || !data.password.trim()) {
            return;
        }

        setIsLoggingIn(true);
        setErrorMessage("");

        try {
            const response = await fetch(withBase("/login"), {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                    "X-CSRF-TOKEN": csrf_token || "",
                },
                body: JSON.stringify({
                    code_membre: data.code_membre,
                    password: data.password,
                    redirect_to: postLoginRedirect || undefined,
                }),
            });

            const responseData = await response.json();

            if (response.ok) {
                // Succès: construire le nom à afficher
                let welcomeName = "";
                if (
                    responseData.user?.prenom &&
                    responseData.user.prenom.trim() !== ""
                ) {
                    welcomeName = responseData.user.prenom;
                } else if (
                    responseData.user?.nom &&
                    responseData.user.nom.trim() !== ""
                ) {
                    welcomeName = responseData.user.nom;
                } else {
                    welcomeName = responseData.user?.name || "Utilisateur";
                }

                const redirectUrl = responseData.redirect_url || "/dashboard";
                const welcomePhoto = responseData.user?.photo_url || null;

                // Stocker les données dans window pour AppLayout
                window.justLoggedIn = true;
                window.welcomeUserName = welcomeName;
                window.welcomeRedirectUrl = redirectUrl;
                window.welcomePhotoUrl = welcomePhoto;

                // Afficher le welcome loader pendant 2.5s puis naviguer
                setWelcomeUserName(welcomeName);
                setWelcomePhotoUrl(welcomePhoto);
                setRedirectUrl(redirectUrl);
                setShowWelcomeLoader(true);
            } else {
                // Erreur: gérer 429 (rate limiting) vs autres erreurs
                if (response.status === 429 && responseData.retry_after) {
                    // Blocage: démarrer le compte à rebours
                    setRetryAfter(responseData.retry_after);
                    setIsCountdown(true);
                    setErrorMessage(responseData.message);
                } else {
                    // Autre erreur
                    setErrorMessage(responseData.message || "Une erreur est survenue.");
                }
                setIsLoggingIn(false);
            }
        } catch (error) {
            console.error("Erreur lors de la connexion:", error);
            setErrorMessage("Une erreur est survenue. Veuillez réessayer.");
            setIsLoggingIn(false);
        }
    };

    return (
        <>
            {showWelcomeLoader && (
                <WelcomeLoader
                    userName={welcomeUserName}
                    redirectUrl={redirectUrl}
                    photoUrl={welcomePhotoUrl}
                />
            )}

            <div
                className="min-h-screen flex flex-col"
                style={{
                    background:
                        "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)",
                }}
            >
                {/* Header avec lien retour */}
                <div className="p-6 flex items-center">
                    <Link
                        href={withBase("/")}
                        className="flex items-center gap-2 text-white hover:text-[#f5c542] transition-colors font-semibold"
                    >
                        <ArrowLeft size={20} />
                        Accueil
                    </Link>
                </div>

                {/* Contenu principal */}
                <div className="flex-1 flex items-center justify-center p-4 pb-20">
                    <div className="bg-white rounded-2xl shadow-2xl p-8 w-full max-w-md text-center animate-fadeIn">
                        {/* Logo institutionnel */}
                        <div className="mb-6">
                            <img
                                src={withBase("/images/image.png")}
                                alt="Logo Jubilé"
                                className="mx-auto w-24 h-24 object-contain"
                            />
                            <h1 className="text-xl font-bold text-[#1e2a78] mt-2">
                                JUBILÉ DE COCODY
                            </h1>
                        </div>

                        {/* Étape 1 */}
                        {step === 1 && (
                            <div className="animate-slideFade">
                                <h2 className="text-2xl font-bold text-gray-800 mb-4">
                                    Connexion
                                </h2>
                                <p className="text-gray-600 mb-6">
                                    Entrez votre code membre
                                </p>
                                <form
                                    onSubmit={handleContinue}
                                    className="space-y-6"
                                >
                                    <div className="text-left">
                                        <label className="block text-gray-700 font-medium mb-2">
                                            Code membre
                                        </label>
                                        <input
                                            type="text"
                                            value={data.code_membre}
                                            onChange={(e) =>
                                                setData(
                                                    "code_membre",
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Votre code membre"
                                            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-yellow-400 focus:outline-none"
                                            required
                                        />
                                    </div>
                                    <button
                                        type="submit"
                                        className="w-full bg-gradient-to-r from-[#f5c542] to-[#fbbf24] text-[#1e2a78] py-3 rounded-lg font-semibold hover:shadow-lg transition-all duration-300 transform hover:scale-105"
                                    >
                                        Continuer →
                                    </button>
                                </form>
                            </div>
                        )}

                        {/* Étape 2 */}
                        {step === 2 && (
                            <div className="animate-slideFade">
                                <h2 className="text-2xl font-bold text-gray-800 mb-4">
                                    Connexion
                                </h2>
                                <p className="text-gray-600 mb-6">
                                    Bonjour,{" "}
                                    <span className="font-semibold">
                                        {data.code_membre}
                                    </span>
                                </p>

                                <div className="w-20 h-20 mx-auto flex items-center justify-center rounded-full bg-[#f5c542] text-[#1e2a78] text-3xl font-bold shadow-md mb-6">
                                    {data.code_membre.charAt(0).toUpperCase()}
                                </div>

                                <form
                                    onSubmit={handleLogin}
                                    className="space-y-6"
                                >
                                    <div className="text-left relative">
                                        <label
                                            htmlFor="password"
                                            className="block text-gray-700 font-medium mb-2"
                                        >
                                            Mot de passe
                                        </label>
                                        <div className="relative flex items-center">
                                            <input
                                                id="password"
                                                type={
                                                    showPassword
                                                        ? "text"
                                                        : "password"
                                                }
                                                value={data.password}
                                                onChange={(e) =>
                                                    setData(
                                                        "password",
                                                        e.target.value,
                                                    )
                                                }
                                                placeholder="Votre mot de passe"
                                                autoComplete="current-password"
                                                className="w-full pl-4 pr-10 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-yellow-400 focus:outline-none"
                                                required
                                            />
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setShowPassword(!showPassword)
                                                }
                                                aria-label={
                                                    showPassword
                                                        ? "Masquer le mot de passe"
                                                        : "Afficher le mot de passe"
                                                }
                                                aria-pressed={showPassword}
                                                className="absolute right-3 top-1/2 -translate-y-1/2 flex items-center justify-center text-slate-500 hover:text-slate-700 focus:outline-none focus-visible:text-slate-700"
                                            >
                                                {showPassword ? (
                                                    <EyeOff className="h-5 w-5" aria-hidden="true" />
                                                ) : (
                                                    <Eye className="h-5 w-5" aria-hidden="true" />
                                                )}
                                            </button>
                                        </div>
                                    </div>

                                    {/* Zone d'erreur avec compte à rebours */}
                                    {errorMessage && (
                                        <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded text-sm animate-pulse">
                                            {errorMessage}
                                            {isCountdown && retryAfter > 0 && (
                                                <span className="ml-2 font-mono font-bold">
                                                    (Réessayer dans {retryAfter}s)
                                                </span>
                                            )}
                                        </div>
                                    )}

                                    <button
                                        type="submit"
                                        disabled={isLoggingIn || isCountdown}
                                        className={`w-full py-3 rounded-lg font-semibold transition-all duration-300 ${
                                            isLoggingIn || isCountdown
                                                ? "bg-gray-400 text-gray-600 cursor-not-allowed"
                                                : "bg-gradient-to-r from-[#f5c542] to-[#fbbf24] text-[#1e2a78] hover:shadow-lg transform hover:scale-105"
                                        }`}
                                    >
                                        {isCountdown && retryAfter > 0
                                            ? `Réessayer dans ${retryAfter}s`
                                            : "Se connecter"}
                                    </button>

                                    <div className="flex justify-between items-center mt-4 text-sm text-[#1e2a78]">
                                        <button
                                            type="button"
                                            onClick={handleBack}
                                            className="hover:underline flex items-center"
                                            disabled={isCountdown}
                                        >
                                            Retour
                                        </button>
                                    </div>
                                </form>
                            </div>
                        )}
                    </div>
                </div>

                {/* Animations CSS + Masquage icônes natives navigateurs */}
                <style>{`
          /* Masquer les icônes natives du navigateur pour le mot de passe */
          input[type="password"]::-ms-reveal,
          input[type="password"]::-ms-clear,
          input[type="password"]::-webkit-credentials-auto-fill-button {
            display: none !important;
          }

          @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
          }
          .animate-fadeIn {
            animation: fadeIn 0.8s ease-out both;
          }
          @keyframes slideFade {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
          }
          .animate-slideFade {
            animation: slideFade 0.5s ease-out both;
          }
          @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.6; }
          }
          .animate-pulse {
            animation: pulse 1.5s ease-in-out infinite;
          }
        `}</style>
            </div>
        </>
    );
}
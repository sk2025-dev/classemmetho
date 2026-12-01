import React from "react";
import { withBasePath } from "../Utils/urlHelper";
import { AlertCircle, Home, RefreshCw } from "lucide-react";

/**
 * Composant ErrorBoundary pour capturer les erreurs React
 * Affiche une interface de secours plutôt que de crasher toute la page
 */
export default class ErrorBoundary extends React.Component {
    constructor(props) {
        super(props);
        this.state = {
            hasError: false,
            error: null,
            errorInfo: null,
        };
    }

    static getDerivedStateFromError(error) {
        return { hasError: true };
    }

    componentDidCatch(error, errorInfo) {
        console.error("Error caught by boundary:", error, errorInfo);
        this.setState({
            error,
            errorInfo,
        });
    }

    handleReset = () => {
        this.setState({
            hasError: false,
            error: null,
            errorInfo: null,
        });
    };

    handleReload = () => {
        window.location.reload();
    };

    handleGoHome = () => {
        window.location.href = withBasePath("", "/");
    };

    render() {
        if (this.state.hasError) {
            return (
                <div className="min-h-screen flex items-center justify-center px-4"
                    style={{ background: "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)" }}>
                    <div className="max-w-md w-full">
                        <div className="bg-white rounded-2xl shadow-xl overflow-hidden text-center p-8">
                            <div className="w-20 h-20 mx-auto mb-6 rounded-full bg-red-100 flex items-center justify-center">
                                <AlertCircle className="w-10 h-10 text-red-500" />
                            </div>

                            <div className="mb-4">
                                <span className="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-gray-100 text-gray-600 border border-gray-200">
                                    <span className="font-mono">JS Error</span>
                                </span>
                            </div>

                            <h1 className="text-2xl font-bold text-gray-900 mb-2">
                                Oups ! Une erreur s'est produite
                            </h1>
                            <p className="text-gray-600 mb-8 leading-relaxed">
                                Nous nous excusons. Une erreur inattendue s'est produite dans l'application.
                                Veuillez réessayer ou actualiser la page.
                            </p>

                            {process.env.NODE_ENV === "development" &&
                                this.state.error && (
                                    <details className="mb-6 text-left">
                                        <summary className="font-bold text-red-600 mb-2 cursor-pointer">
                                            Détails de l'erreur (développement)
                                        </summary>
                                        <pre className="bg-gray-100 rounded p-4 text-xs text-gray-700 overflow-auto max-h-40">
                                            {this.state.error.toString()}
                                            {this.state.errorInfo?.componentStack && `\n\n${this.state.errorInfo.componentStack}`}
                                        </pre>
                                    </details>
                                )}

                            <div className="space-y-3">
                                <button
                                    onClick={this.handleReset}
                                    className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-blue-600 text-white font-semibold hover:bg-blue-700 transition-colors"
                                    type="button"
                                >
                                    <RefreshCw className="w-5 h-5" />
                                    Réessayer
                                </button>
                                <button
                                    onClick={this.handleReload}
                                    className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-purple-600 text-white font-semibold hover:bg-purple-700 transition-colors"
                                    type="button"
                                >
                                    <RefreshCw className="w-5 h-5" />
                                    Actualiser la page
                                </button>
                                <button
                                    onClick={this.handleGoHome}
                                    className="inline-flex items-center gap-2 w-full justify-center px-6 py-3 rounded-lg bg-gray-200 text-gray-900 font-semibold hover:bg-gray-300 transition-colors"
                                    type="button"
                                >
                                    <Home className="w-5 h-5" />
                                    Retour à l'accueil
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            );
        }

        return this.props.children;
    }
}
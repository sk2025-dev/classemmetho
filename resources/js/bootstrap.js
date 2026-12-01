import axios from 'axios';

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Set CSRF token for Laravel
const setCSRFToken = () => {
    const tokenMeta = document.querySelector('meta[name="csrf-token"]');
    if (tokenMeta) {
        const token = tokenMeta.getAttribute('content');
        window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token;
        // Aussi ajouter à la configuration POST/PUT/PATCH/DELETE
        window.axios.defaults.headers.post['X-CSRF-TOKEN'] = token;
        window.axios.defaults.headers.put['X-CSRF-TOKEN'] = token;
        window.axios.defaults.headers.patch['X-CSRF-TOKEN'] = token;
    }
};

// Appeler au démarrage et après chaque réponse
setCSRFToken();

// Messages d'erreur par défaut en français
const ERROR_MESSAGES = {
    400: 'La demande envoyée n\'a pas pu être comprise. Vérifiez les informations saisies et réessayez.',
    401: 'Votre session a expiré ou vous devez être connecté pour accéder à cette page.',
    403: 'Vous n\'avez pas les autorisations nécessaires pour accéder à cette ressource.',
    404: 'La page ou le document que vous recherchez n\'existe pas ou a été déplacé.',
    405: 'La méthode demandée n\'est pas autorisée pour cette ressource.',
    419: 'Votre session a expiré par mesure de sécurité. Veuillez actualiser la page et réessayer.',
    422: 'Les données fournies ne sont pas valides.',
    429: 'Vous avez effectué trop de requêtes en peu de temps. Veuillez patienter quelques instants avant de réessayer.',
    500: 'Une erreur technique inattendue s\'est produite. Notre équipe en a été informée.',
    502: 'L\'application est actuellement en maintenance ou temporairement surchargée. Merci de réessayer dans quelques minutes.',
    503: 'L\'application est actuellement en maintenance ou temporairement surchargée. Merci de réessayer dans quelques minutes.',
    504: 'Le serveur a mis trop de temps à répondre. Veuillez réessayer dans quelques instants.',
};

// Intercepteur global pour normaliser les erreurs
window.axios.interceptors.response.use(
    response => response,
    error => {
        // Si erreur 419, le token a peut-être expiré, régénérer et recharger
        if (error.response?.status === 419) {
            setCSRFToken();
            // Pour les requêtes Inertia, laisser Inertia gérer la redirection
            if (error.config.headers?.['X-Inertia']) {
                window.location.reload();
            }
            return Promise.reject(error);
        }

        // Ne pas interférer avec les erreurs 422 (validation de formulaire gérée localement)
        if (error.response?.status === 422) {
            // Normaliser le message utilisateur pour les composants qui l'utilisent
            if (error.response.data?.message && !error.response.data.userMessage) {
                error.response.data.userMessage = ERROR_MESSAGES[422];
            }
            return Promise.reject(error);
        }

        // Pour les autres erreurs HTTP, normaliser le message utilisateur
        const status = error.response?.status;
        if (status && ERROR_MESSAGES[status]) {
            // S'assurer que l'erreur a un message utilisateur en français
            if (!error.response.data?.userMessage) {
                error.response.data = error.response.data || {};
                error.response.data.userMessage = ERROR_MESSAGES[status];
            }

            // Gestion spécifique selon le type d'erreur
            switch (status) {
                case 401:
                case 419:
                    // Session expirée - recharger la page pour rediriger vers login
                    if (error.config.headers?.['X-Inertia']) {
                        setTimeout(() => window.location.reload(), 1000);
                    }
                    break;
                case 403:
                case 404:
                case 429:
                case 500:
                case 502:
                case 503:
                case 504:
                    // Ces erreurs seront affichées via la page d'erreur Inertia
                    // ou via les composants qui écoutent les erreurs globales
                    break;
            }
        }

        return Promise.reject(error);
    }
);
function normalizeBasePath(value = "") {
    if (!value || value === "/") {
        return "";
    }

    return String(value).replace(/\/+$/, "");
}

function detectBasePathFromAssetUrls() {
    if (typeof document === "undefined") {
        return "";
    }

    const assetElement =
        document.querySelector('script[src*="/build/assets/"]') ||
        document.querySelector('link[href*="/build/assets/"]');

    const assetUrl =
        assetElement?.getAttribute("src") ||
        assetElement?.getAttribute("href") ||
        "";

    if (!assetUrl) {
        return "";
    }

    try {
        const pathname = new URL(assetUrl, window.location.origin).pathname;
        const buildIndex = pathname.indexOf("/build/");

        if (buildIndex === -1) {
            return "";
        }

        return normalizeBasePath(pathname.slice(0, buildIndex));
    } catch {
        return "";
    }
}

export function resolveBasePath(basePath = "") {
    const explicitBasePath = normalizeBasePath(basePath);
    if (explicitBasePath) {
        return explicitBasePath;
    }

    if (typeof window !== "undefined") {
        const windowBasePath = normalizeBasePath(
            window.__APP_BASE_PATH__ || "",
        );
        if (windowBasePath) {
            return windowBasePath;
        }

        const detectedBasePath = detectBasePathFromAssetUrls();
        if (detectedBasePath) {
            window.__APP_BASE_PATH__ = detectedBasePath;
            return detectedBasePath;
        }
    }

    return "";
}

export function withBasePath(basePath = "", path = "") {
    const cleanBase = resolveBasePath(basePath);

    if (!path || path === "/") {
        return cleanBase || "/";
    }

    const normalized = String(path);

    // Idempotence : ne pas re-préfixer un chemin qui contient déjà le base path
    // (ex. une URL photo renvoyée par le backend déjà en "/demo/storage/...").
    // On normalise d'abord les barres initiales pour que « demo » (sans barre)
    // soit reconnu comme base path déjà présent.
    if (cleanBase) {
        const barre = normalized.replace(/^\/+/, "/");
        if (barre === cleanBase || barre.startsWith(`${cleanBase}/`)) {
            return barre;
        }
    }

    const cleanPath = `/${normalized.replace(/^\/+/, "")}`;
    return `${cleanBase}${cleanPath}`;
}

/**
 * Ensure route URLs stay on the current host when APP_URL/Ziggy points elsewhere.
 */
export function localizeUrl(url = "", fallbackPath = "/", basePath = "") {
    if (!url) {
        return withBasePath(basePath, fallbackPath);
    }

    const value = String(url).trim();
    if (!value) {
        return withBasePath(basePath, fallbackPath);
    }

    if (/^https?:\/\//i.test(value)) {
        try {
            const parsed = new URL(value);

            if (
                typeof window !== "undefined" &&
                parsed.origin !== window.location.origin
            ) {
                const pathWithQuery = `${parsed.pathname}${parsed.search}${parsed.hash}`;
                return withBasePath(basePath, pathWithQuery);
            }
        } catch {
            return withBasePath(basePath, fallbackPath);
        }
    }

    return value;
}

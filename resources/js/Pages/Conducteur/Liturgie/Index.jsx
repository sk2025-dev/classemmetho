import { useEffect, useMemo, useRef, useState } from "react";
import { normalizePhotoUrl } from "@/Helpers/PhotoUrlHelper";
import { withBasePath } from "../../../Utils/urlHelper";
import Select2Single from "../../../Components/Select2Single";
import { PRIERE_TYPES, getRefusalInfo } from "../../Liturgie/helpers/acteTypes";
import {
    isPendingStatus,
    isValidatedStatus,
    isRejectedStatus,
    getDossierStageLabel,
    getStatusLabel,
    countActesParCategorie,
    ANNONCE_TYPES,
} from "../../Liturgie/constants/workflowLabels";
import { formatDateHeure } from "../../ResponsableFamille/Liturgie/partials/acteFormat";
import {
    BookOpen,
    ExternalLink,
    Clock,
    FileText,
    Heart,
    Baby,
    Droplet,
    Wheat,
    Flame,
    Cross,
    Sparkles,
    Megaphone,
    Home,
    Plus,
    CheckCircle2,
    XCircle,
} from "lucide-react";
import AnnonceDetailsModal from "../../Liturgie/components/AnnonceDetailsModal";

const sacrementTypes = ["bapteme", "premiere_communion", "bapteme_premiere_communion"];

const isPendingActe = acte => acte.campagne_id && acte.suivi_sacrement?.etape
    ? ['soumis', 'a_corriger'].includes(acte.suivi_sacrement.etape)
    : ['SOUMISE', 'EN_ATTENTE_CONDUCTEUR'].includes(acte.statut);
const isAwaitingConductor = acte => isPendingActe(acte)
    && (!acte.demandeur_is_conducteur || sacrementTypes.includes(acte.type_acte))
    && !PRIERE_TYPES.includes(String(acte.type_acte || '').toLowerCase());
const isTransmittedActe = acte => acte.campagne_id && acte.suivi_sacrement?.etape
    ? acte.suivi_sacrement.etape === 'transmis'
    : ['TRANSMISE_AU_BUREAU_CONDUCTEUR', 'TRANSMISE_AU_PASTEUR'].includes(acte.statut);

const sacrementEtapes = { brouillon: "Brouillon", soumis: "À vérifier", a_corriger: "À corriger par la famille", controle: "Validé par le conducteur", transmis: "Liste transmise", admis: "Admis par le pasteur", partiel: "Célébration partielle", celebre: "Célébré", refuse: "Refusé / exclu", annule: "Annulé", reporte: "Reporté", archive: "Archivé" };

function SacrementFiche({ acte }) {
    const details = acte.details || {};
    const suivi = acte.suivi_sacrement || {};
    const fields = {
        "Référence": acte.reference,
        "Classe": acte.classe?.nom,
        "État": sacrementEtapes[suivi.etape] || getStatusLabel(acte.statut),
        "Téléphone de contact": details.telephone,
        "Autre téléphone": details.telephone2,
        "Adresse e-mail": details.email,
        "Parents": details.parents,
        "Parrain": details.parrain,
        "Marraine": details.marraine,
    };
    return <article className="rounded-xl border border-slate-200 bg-white p-5">
        <p className="text-sm font-semibold text-emerald-800">{prettyType(acte.type_acte)}</p>
        <h3 className="mt-1 text-xl font-bold text-slate-900">{acte.membre?.prenom} {acte.membre?.nom}</h3>
        <dl className="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
            {Object.entries(fields).map(([label, value]) => <div key={label}><dt className="text-sm text-slate-600">{label}</dt><dd className="break-words font-medium">{value || "Non renseigné"}</dd></div>)}
        </dl>
        {details.observations && <p className="mt-4 whitespace-pre-wrap"><strong>Informations complémentaires : </strong>{details.observations}</p>}
        {(suivi.observation || suivi.controle?.observation || acte.note_conducteur) && <p className="mt-4 whitespace-pre-wrap"><strong>Observation du conducteur : </strong>{suivi.observation || suivi.controle?.observation || acte.note_conducteur}</p>}
        {acte.historiques?.length > 0 && <section className="mt-5 border-t pt-4"><h4 className="font-semibold">Historique</h4><ol className="mt-2 space-y-3">{acte.historiques.map(h => <li key={h.id} className="text-sm"><p>{h.created_at ? formatDateHeure(h.created_at) : ""} · {h.acteur?.prenom} {h.acteur?.nom} · {getStatusLabel(h.statut_nouveau)}</p>{h.commentaire && <p className="whitespace-pre-wrap text-slate-600">{h.commentaire}</p>}</li>)}</ol></section>}
    </article>;
}

// Composant pour visualiser les fiches PDF par date
function FichesMariageModal({ open, onClose, acte, ids, selectedActes = [], onEdit, onSent }) {
    const ficheActes = acte ? [acte] : selectedActes;
    const nativeFiche = ficheActes.some(item => ["bapteme", "premiere_communion", "bapteme_premiere_communion"].includes(item.type_acte));
    useEffect(() => {
        if (!open) return;
        const previous = document.activeElement;
        const handleKey = event => { if (event.key === "Escape") onClose(); };
        document.addEventListener("keydown", handleKey);
        return () => { document.removeEventListener("keydown", handleKey); previous?.focus?.(); };
    }, [open, onClose]);
    const [dates, setDates] = useState([]);
    const [loading, setLoading] = useState(false);
    const [selectedDate, setSelectedDate] = useState(null);
    const [pdfUrl, setPdfUrl] = useState("");
    const [destinataire, setDestinataire] = useState("");
    const [subject, setSubject] = useState("Fiche finale des mariages");
    const [message, setMessage] = useState(
        "Bonjour,\n\nVeuillez trouver en pièce jointe la fiche finale des mariages.\n\nBien cordialement.",
    );
    const [sending, setSending] = useState(false);
    const [sendError, setSendError] = useState("");

    // Ajustement pendant le rendu : réinitialise le formulaire e-mail et
    // synchronise l'état de la fiche quand la modale s'ouvre ou que la source
    // de la fiche change (même sémantique que l'effet précédent, sans
    // setState dans un effet).
    const [ficheSync, setFicheSync] = useState({
        open: false,
        acte: undefined,
        ids: undefined,
        nativeFiche: false,
    });
    if (!open) {
        if (ficheSync.open) setFicheSync({ ...ficheSync, open: false });
    } else {
        const wasClosed = !ficheSync.open;
        const sourceChanged =
            ficheSync.acte !== acte ||
            ficheSync.ids !== ids ||
            ficheSync.nativeFiche !== nativeFiche;
        if (wasClosed || sourceChanged) {
            setFicheSync({ open, acte, ids, nativeFiche });

            // Reset form state when modal opens
            if (wasClosed) {
                setSendError("");
                setDestinataire("");
                setSubject("Fiche finale des mariages");
                setMessage(
                    "Bonjour,\n\nVeuillez trouver en pièce jointe la fiche finale des mariages.\n\nBien cordialement.",
                );
            }

            // Compute the state updates based on current props
            // Déclarés sans valeur initiale : chaque branche ci-dessous les assigne.
            let shouldSetLoading;
            let shouldSetSelectedDate = false;
            let shouldSetPdfUrl;
            let shouldFetchDates = false;

            if (nativeFiche) {
                shouldSetLoading = false;
                shouldSetPdfUrl = "";
            } else if (acte) {
                shouldSetLoading = false;
                shouldSetSelectedDate = true;
                const type = String(acte.type_acte || "").toLowerCase();
                const previewUrl =
                    type === "naissance" || type === "deces"
                        ? withBasePath(
                              "",
                              `/conducteur/liturgie/${acte.id}/fiche?preview=1`,
                          )
                        : withBasePath(
                              "",
                              `/conducteur/liturgie/${acte.id}/fiche-conducteur?preview=1`,
                          );
                shouldSetPdfUrl = previewUrl;
            } else if (ids?.length > 0) {
                shouldSetLoading = false;
                shouldSetSelectedDate = true;
                shouldSetPdfUrl = withBasePath(
                    "",
                    `/conducteur/liturgie/${ids[0]}/fiche-conducteur?preview=1&ids=${ids.join(",")}`,
                );
            } else {
                shouldSetLoading = true;
                shouldSetSelectedDate = true;
                shouldSetPdfUrl = "";
                shouldFetchDates = true;
            }

            // Apply state updates
            if (shouldSetLoading !== undefined) setLoading(shouldSetLoading);
            if (shouldSetSelectedDate) setSelectedDate(null);
            if (shouldSetPdfUrl) setPdfUrl(shouldSetPdfUrl);

            if (shouldFetchDates) {
                axios
                    .get(
                        withBasePath(
                            "",
                            "/api/conducteur/liturgie/fiches-dates",
                        ),
                    )
                    .then((res) => setDates(res.data?.dates || []))
                    .finally(() => setLoading(false));
            }
        }
    }

    const handleSendFromApp = async () => {
        const targetIds =
            Array.isArray(ids) && ids.length > 0
                ? ids
                : acte?.id
                  ? [acte.id]
                  : [];

        if (!targetIds.length) {
            setSendError("Aucune demande sélectionnée pour l'envoi.");
            return;
        }

        if (!destinataire.trim()) {
            setSendError("L'adresse email du destinataire est obligatoire.");
            return;
        }

        try {
            setSending(true);
            setSendError("");
            const res = await axios.post(
                withBasePath("", "/conducteur/liturgie/fiche/envoyer"),
                {
                    ids: targetIds,
                    destinataire: destinataire.trim(),
                    subject: subject.trim(),
                    message: message.trim(),
                },
            );
            onSent?.(res.data);
            onClose?.();
        } catch (error) {
            setSendError(
                error?.response?.data?.message ||
                    "Impossible d'envoyer l'email depuis l'application.",
            );
        } finally {
            setSending(false);
        }
    };

    const renderSendForm = () => (
        <div
            style={{
                marginTop: 16,
                padding: 12,
                border: "1px solid #dbeafe",
                borderRadius: 8,
                background: "#f8fbff",
            }}
        >
            <div
                style={{
                    fontSize: 13,
                    fontWeight: 700,
                    color: "#1e40af",
                    marginBottom: 10,
                }}
            >
                Envoyer la fiche par email depuis l'application
            </div>
            <div style={{ display: "grid", gap: 10 }}>
                <input
                    type="email"
                    value={destinataire}
                    onChange={(event) => setDestinataire(event.target.value)}
                    placeholder="Destinataire (ex: contact@eglise.org)"
                    style={{
                        width: "100%",
                        padding: "8px 10px",
                        borderRadius: 6,
                        border: "1px solid #cbd5e1",
                    }}
                />
                <input
                    type="text"
                    value={subject}
                    onChange={(event) => setSubject(event.target.value)}
                    placeholder="Objet"
                    style={{
                        width: "100%",
                        padding: "8px 10px",
                        borderRadius: 6,
                        border: "1px solid #cbd5e1",
                    }}
                />
                <textarea
                    value={message}
                    onChange={(event) => setMessage(event.target.value)}
                    rows={4}
                    placeholder="Message"
                    style={{
                        width: "100%",
                        padding: "8px 10px",
                        borderRadius: 6,
                        border: "1px solid #cbd5e1",
                        resize: "vertical",
                    }}
                />
            </div>
            {sendError ? (
                <div style={{ marginTop: 8, color: "#b91c1c", fontSize: 12 }}>
                    {sendError}
                </div>
            ) : null}
            <div
                style={{
                    display: "flex",
                    justifyContent: "flex-end",
                    marginTop: 10,
                }}
            >
                <button
                    type="button"
                    onClick={handleSendFromApp}
                    disabled={sending}
                    style={{
                        background: sending ? "#94a3b8" : "#1e40af",
                        color: "#fff",
                        border: "none",
                        borderRadius: 6,
                        padding: "8px 14px",
                        cursor: sending ? "not-allowed" : "pointer",
                        fontWeight: 600,
                    }}
                >
                    {sending
                        ? "Envoi en cours..."
                        : "Envoyer depuis l'application"}
                </button>
            </div>
        </div>
    );

    const handleVoirFiche = (date) => {
        setSelectedDate(date);
        setPdfUrl(
            withBasePath("", `/api/conducteur/liturgie/fiche-pdf?date=${date}`),
        );
    };
    if (!open) return null;
    return (
        <div
            style={{
                position: "fixed",
                top: 0,
                left: 0,
                width: "100vw",
                height: "100vh",
                background: "rgba(0,0,0,0.35)",
                zIndex: 1000,
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
            }}
        >
            <div
                style={{
                    background: "#fff",
                    borderRadius: 8,
                    padding: 24,
                    minWidth: 350,
                    maxWidth: nativeFiche ? 900 : 700,
                    width: "90%",
                    maxHeight: "90vh",
                    overflowY: "auto",
                    boxShadow: "0 2px 16px rgba(0,0,0,0.15)",
                }}
                role="dialog"
                aria-modal="true"
                aria-label="Fiche de la demande"
            >
                <div
                    style={{
                        display: "flex",
                        justifyContent: "space-between",
                        alignItems: "center",
                        marginBottom: 12,
                    }}
                >
                    <h2 style={{ margin: 0, fontSize: 20 }}>
                        {nativeFiche ? "Fiches d’inscription aux sacrements" : acte ? `Fiche de ${prettyType(acte.type_acte)}` : "Fiches des demandes de mariage par jour"}
                    </h2>
                    <button
                        onClick={onClose}
                        aria-label="Fermer la fiche"
                        autoFocus
                        style={{
                            fontSize: 22,
                            background: "none",
                            border: "none",
                            cursor: "pointer",
                        }}
                    >
                        &times;
                    </button>
                </div>
                {nativeFiche ? (
                    <div className="space-y-5 text-slate-900">
                        {ficheActes.map(item => <SacrementFiche key={item.id} acte={item} />)}
                        <div className="flex flex-wrap justify-end gap-3 border-t pt-4">
                            <button type="button" onClick={onClose} className="rounded-lg border px-4 py-2">Fermer</button>
                            <Link href={withBasePath("", "/sacrements")} className="rounded-lg bg-emerald-800 px-4 py-2 text-white">Accéder au suivi des inscriptions</Link>
                        </div>
                    </div>
                ) : loading ? (
                    <div>Chargement…</div>
                ) : acte ? (
                    <div>
                        <div
                            style={{
                                marginBottom: 16,
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "space-between",
                                gap: 12,
                            }}
                        >
                            <div>
                                <strong>
                                    Fiche de la demande de{" "}
                                    {prettyType(acte.type_acte)}
                                </strong>
                                <div>
                                    {acte.membre?.prenom} {acte.membre?.nom}
                                </div>
                            </div>
                            {onEdit && (
                                <button
                                    className="btn"
                                    onClick={() => onEdit(acte)}
                                    style={{
                                        padding: "8px 14px",
                                        fontSize: 13,
                                        cursor: "pointer",
                                    }}
                                >
                                    Voir / modifier la demande
                                </button>
                            )}
                        </div>
                        {pdfUrl ? (
                            <div
                                style={{
                                    height: 600,
                                    border: "1px solid #ccc",
                                }}
                            >
                                <iframe
                                    src={pdfUrl}
                                    title="Fiche PDF"
                                    width="100%"
                                    height="100%"
                                    style={{ border: "none" }}
                                    allow="autoplay"
                                />
                            </div>
                        ) : (
                            <div>Chargement de la fiche…</div>
                        )}
                        {renderSendForm()}
                    </div>
                ) : ids?.length > 0 ? (
                    <div>
                        <div
                            style={{
                                marginBottom: 16,
                                display: "flex",
                                alignItems: "center",
                                justifyContent: "space-between",
                                gap: 12,
                            }}
                        >
                            <div>
                                <strong>
                                    Fiche des demandes sélectionnées
                                </strong>
                                <div>{ids.length} demande(s)</div>
                            </div>
                        </div>
                        {pdfUrl ? (
                            <div
                                style={{
                                    height: 600,
                                    border: "1px solid #ccc",
                                }}
                            >
                                <iframe
                                    src={pdfUrl}
                                    title="Fiche PDF"
                                    width="100%"
                                    height="100%"
                                    style={{ border: "none" }}
                                    allow="autoplay"
                                />
                            </div>
                        ) : (
                            <div>Chargement de la fiche…</div>
                        )}
                        {renderSendForm()}
                    </div>
                ) : (
                    <div>
                        <ul style={{ marginBottom: 16 }}>
                            {dates.length === 0 && (
                                <li>Aucune fiche disponible.</li>
                            )}
                            {dates.map((date) => (
                                <li key={date} style={{ marginBottom: 8 }}>
                                    <button
                                        onClick={() => handleVoirFiche(date)}
                                        style={{ marginRight: 8 }}
                                    >
                                        Voir la fiche du {date}
                                    </button>
                                    {selectedDate === date && pdfUrl && (
                                        <span style={{ color: "green" }}>
                                            {" "}
                                            (ouverte ci-dessous)
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {pdfUrl && (
                            <div
                                style={{
                                    height: 600,
                                    border: "1px solid #ccc",
                                }}
                            >
                                <iframe
                                    src={pdfUrl}
                                    title="Fiche PDF"
                                    width="100%"
                                    height="100%"
                                    style={{ border: "none" }}
                                    allow="autoplay"
                                />
                            </div>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
import axios from "axios";
import { Link, router } from "@inertiajs/react";
import MiniCalendar from "../../../Components/MiniCalendar";
import FluxUnifieConducteur from "./tabs/FluxUnifieConducteur";
import ActeDetailsModal from "../../ResponsableFamille/Liturgie/partials/ActeDetailsModal";
import { unifiedStyles } from "../../ResponsableFamille/Liturgie/partials/unifiedStyles";
import DatesTab from "./tabs/DatesTab";
import CalendarTab from "./tabs/CalendarTab";
import AnnoncesTab from "./tabs/AnnoncesTab";
import SoumisesTab from "./tabs/SoumisesTab";
import HistoriqueTab from "./tabs/HistoriqueTab";
import StatsTab from "./tabs/StatsTab";
import ProgrammeObsequesEditor from "../../Liturgie/forms/ProgrammeObsequesEditor";
import {
    emptyProgrammeRow,
    validateProgrammeRows,
    formatProgrammeRow,
    normalizeRowFromServer as normalizeProgrammeRowFromServer,
    programmeStatutLabel,
} from "../../Liturgie/forms/programmeObseques";

/** Types de demandes de prière du flux unifié (miroir du backend). */
const TYPES_PRIERE_FLUX = ["priere", "grace", "generale", "felicitations"];

/* Statuts d'arrivée à terme du flux — alimentent l'onglet « Historique ». */
const STATUTS_FIN_FLUX = [
    "VALIDEE",
    "PUBLIEE",
    "ARCHIVEE",
    "REFUSEE_PAR_CONDUCTEUR",
    "REFUSEE_PAR_BUREAU_CONDUCTEUR",
    "REFUSEE_PAR_PASTEUR",
];

// Types d'annonces exclus de l'historique (deces est un acte liturgique, pas une annonce)
const TYPES_ANNONCE_HISTORIQUE = ["priere", "grace", "generale"];

const ACTE_TYPES = [
    { value: "bapteme", label: "Baptême" },
    { value: "premiere_communion", label: "Première Communion" },
    {
        value: "bapteme_premiere_communion",
        label: "Baptême + Première Communion",
    },
    { value: "confirmation", label: "Confirmation" },
    { value: "mariage", label: "Mariage" },
    { value: "naissance", label: "Naissance" },
    { value: "deces", label: "Décès" },
];

const ACTE_REQUIRED_FIELDS = {
    bapteme: [],
    premiere_communion: ["date", "lieu"],
    bapteme_premiere_communion: ["date", "lieu"],
    confirmation: ["confirmand", "date", "lieu"],
    // Le membre concerne est deja l'un des conjoints
    mariage: ["date", "lieu", "type_mariage"],
    naissance: ["nom_enfant", "date_naissance", "parents"],
    // Le membre concerne est deja le defunt
    deces: ["date_deces"],
};

const ACTE_DETAIL_LABELS = {
    date: "Date de l'acte",
    lieu: "Lieu",
    confirmand: "Confirmand",
    conjoint_1: "Conjoint 1",
    conjoint_2: "Conjoint 2",
    type_mariage: "Type de mariage",
    nom_enfant: "Nom de l'enfant",
    date_naissance: "Date de naissance",
    parents: "Parents",
    nom_defunt: "Nom du défunt",
    date_deces: "Date du décès",
    lien_familial: "Lien familial",
};

const ACTE_DETAIL_INPUT_TYPES = {
    date: "date",
    date_naissance: "date",
    date_deces: "date",
};

export default function Index({
    actes = [],
    familyMembers = [],
    classes = [],
    annonces: rawAnnonces = [],
    calendarEvents = [],
    flashInfoPropres = [],
    soumisesFlux = null,
    transmisesFlux = null,
    mesDemandesFlux = null,
    annoncesFlux = null,
    soumisesFilters = {},
    transmisesFilters = {},
    mesDemandesFilters = {},
    annoncesFilters = {},
    calendarFilters = {},
}) {
    // ...existing code...
    // Modal pour fiches PDF mariage
    const [ficheModalOpen, setFicheModalOpen] = useState(false);
    const [ficheModalActe, setFicheModalActe] = useState(null);
    const [ficheModalSelectedIds, setFicheModalSelectedIds] = useState([]);
    const closeFicheModal = () => {
        setFicheModalOpen(false);
        setFicheModalActe(null);
        setFicheModalSelectedIds([]);
    };
    const openFicheModalForActe = (acte) => {
        setFicheModalSelectedIds([]);
        setFicheModalActe(acte);
        setFicheModalOpen(true);
    };
    /* ── Flux unifiés paginés côté serveur (« À valider » et « Transmises ») ──
       Actes liturgiques + demandes de prière, hors annonces / Flash Info.
       Chaque onglet a ses propres paramètres de query ({phase}_q, {phase}_type,
       {phase}_statut, {phase}_membre) et de page ({phase}_page), pour ne pas
       qu'un onglet écrase l'offset de l'autre. */
    const NAVIGUER_FLUX = { preserveScroll: true, preserveState: true };
    // Variante générique : chaque onglet flux possède ses propres clés de filtres
    // ({phase}_q, {phase}_type, …) pour que les onglets ne s'écrasent pas.
    const appliquerFiltreParams = (phase, cles, patch = {}) => {
        // On préserve les paramètres des AUTRES onglets (query string courante)
        const params = new URLSearchParams(window.location.search);
        cles.forEach((cle) => {
            if (cle in patch) {
                const key = `${phase}_${cle}`;
                patch[cle] ? params.set(key, patch[cle]) : params.delete(key);
            }
        });
        // Tout changement de filtre ramène à la page 1 de l'onglet concerné
        params.delete(`${phase}_page`);
        router.get(
            withBasePath("", `/conducteur/liturgie?${params.toString()}`),
            {},
            NAVIGUER_FLUX,
        );
    };
    const appliquerFiltreFlux = (phase, patch = {}) =>
        appliquerFiltreParams(phase, ["q", "type", "statut", "membre"], patch);
    // Onglet fusionné « Annonces » (flux serveur « annonces_page »).
    const appliquerFiltreAnnonces = (patch = {}) =>
        appliquerFiltreParams(
            "annonces",
            ["q", "type", "statut", "debut", "fin"],
            patch,
        );
    // Onglet « Calendrier » (recherche conjoint/membre + période).
    const appliquerFiltreCalendar = (patch = {}) =>
        appliquerFiltreParams("calendrier", ["q", "debut", "fin"], patch);
    const allerPageFlux = (url) => {
        if (!url) return;
        // Les liens du paginateur Laravel (prev_page_url, next_page_url, links[].url)
        // sont ABSOLUS (« http://hote/chemin?... »). withBasePath traiterait cette
        // URL comme un chemin relatif et produirait « /http://hote/... » (invalide).
        // On n'en conserve donc que le chemin + la query string : withBasePath
        // re-préfixera alors correctement la base de l'application (il est bien
        // idempotent pour un chemin contenant déjà cette base).
        let destination = url;
        try {
            const parsed = new URL(url, window.location.origin);
            destination = `${parsed.pathname}${parsed.search}`;
        } catch {
            // URL non analysable : on tente avec la valeur brute.
        }
        router.get(withBasePath("", destination), {}, NAVIGUER_FLUX);
    };

    /* ── ACTES state ── */
    // NB : la sélection groupée des flux « À valider » / « Transmises » est
    // gérée localement par FluxUnifieConducteur ; plus d'état global ici.
    const [localActes, setLocalActes] = useState(actes);
    const prevActesRef = useRef(actes);
    useEffect(() => {
        if (prevActesRef.current !== actes) {
            prevActesRef.current = actes;
            setLocalActes(actes);
        }
    }, [actes]);

    useEffect(() => {
        // Refresh server state when returning from the sacrament workflow or another tab.
        const refresh = () => {
            if (document.visibilityState === 'visible') {
                router.reload({ only: ['actes'], preserveState: true, preserveScroll: true });
            }
        };
        refresh();
        window.addEventListener('focus', refresh);
        return () => window.removeEventListener('focus', refresh);
    }, []);

    const [tab, setTab] = useState("soumises");
    const [modal, setModal] = useState(null);
    // Acte dont on affiche la modale de détail partagée (ActeDetailsModal du
    // Responsable Famille) depuis l'onglet « À valider ».
    const [acteDetailFlux, setActeDetailFlux] = useState(null);
    const [programmeEdit, setProgrammeEdit] = useState(null);
    const [programmeEditRows, setProgrammeEditRows] = useState([]);
    const [programmeEditErrors, setProgrammeEditErrors] = useState({});
    const [programmeBusy, setProgrammeBusy] = useState(false);
    const [detailTab, setDetailTab] = useState("infos");
    const [selected, setSelected] = useState(null);
    const [commentaire, setCommentaire] = useState("");
    const [processing, setProcessing] = useState(false);
    const selectedIsMariage =
        String(selected?.type_acte || "").toLowerCase() === "mariage";
    const [toast, setToast] = useState("");
    const [selectedCeremonyIds, setSelectedCeremonyIds] = useState(
        () => new Set(),
    );
    const defaultCreateForm = () => ({
        type_acte: "",
        membre_id: familyMembers[0]?.id || "",
        classe_id: familyMembers[0]?.classe_id || classes[0]?.id || "",
        date_souhaitee: "",
        message: "",
        details: {},
    });
    const [createForm, setCreateForm] = useState(defaultCreateForm);
    const [acteProcessing, setActeProcessing] = useState(false);
    /* ── CRÉATION D'ANNONCE PAROISSIALE (onglet fusionné « Annonces ») ──
       Trois types : Flash Info (endpoint dédié), annonce générale et annonce
       liturgique (endpoint /conducteur/liturgie/annonces). */
    const [showFlashModal, setShowFlashModal] = useState(false);
    const [flashForm, setFlashForm] = useState({
        type_annonce: "annonce",
        titre: "",
        contenu: "",
        date_expiration: "",
        membre_id: "",
    });
    const [flashSubmitting, setFlashSubmitting] = useState(false);
    const [flashErrors, setFlashErrors] = useState({});

    const fermerFlashModal = () => {
        setShowFlashModal(false);
        setFlashErrors({});
        setFlashForm({
            type_annonce: "annonce",
            titre: "",
            contenu: "",
            date_expiration: "",
            membre_id: "",
        });
    };

    const handleFlashSubmit = async (e) => {
        e.preventDefault();
        const errs = {};
        if (!flashForm.titre.trim()) errs.titre = "Le titre est obligatoire.";
        if (!flashForm.contenu.trim()) errs.contenu = "Le contenu est obligatoire.";
        if (Object.keys(errs).length) { setFlashErrors(errs); return; }
        setFlashSubmitting(true);
        try {
            // La Flash Info conserve son endpoint dédié ; les annonces générales
            // et liturgiques passent par le nouvel endpoint du flux « Annonces ».
            const url = flashForm.type_annonce === "annonce"
                ? "/conducteur/flash-info"
                : "/conducteur/liturgie/annonces";
            await axios.post(withBasePath("", url), {
                type: flashForm.type_annonce,
                titre: flashForm.titre,
                contenu: flashForm.contenu,
                date_expiration: flashForm.date_expiration || null,
                membre_id: flashForm.membre_id || null,
            });
            fermerFlashModal();
            setToast("Annonce soumise ! Elle sera publiée après validation par l'administrateur.");
            // Le flux serveur doit afficher la nouvelle annonce en tête de liste.
            router.reload(NAVIGUER_FLUX);
        } catch (err) {
            setToast("Erreur : " + (err.response?.data?.message || "Une erreur est survenue."));
        } finally {
            setFlashSubmitting(false);
        }
    };

    /* ── ANNONCES state ──
       L'onglet fusionné est alimenté par le flux serveur « annoncesFlux ».
       Ce qui reste ici concerne la modale de traitement des prières (déclenchée
       depuis les flux unifiés) et les statistiques locales. */
    const [localAnnonces, setLocalAnnonces] = useState(rawAnnonces);
    const [selectedAnnonce, setSelectedAnnonce] = useState(null);
    const [annonceModal, setAnnonceModal] = useState(null);
    const [annonceComment, setAnnonceComment] = useState("");
    const [annonceProcessing, setAnnonceProcessing] = useState(false);
    // Détail d'une annonce paroissiale (onglet « Annonces » → AnnonceDetailsModal).
    const [annonceDetail, setAnnonceDetail] = useState(null);
    const requiredActeFields = ACTE_REQUIRED_FIELDS[createForm.type_acte] || [];

    /* ── COMPUTED actes ── */
    const stats = useMemo(() => {
        const soumises = localActes.filter(
            (a) => isAwaitingConductor(a),
        ).length;
        const actesTransmises = localActes.filter(
            (a) =>
                isTransmittedActe(a) &&
                !["priere", "grace", "generale"].includes(
                    String(a.type_acte || "").toLowerCase(),
                ),
        ).length;
        const annoncesTransmises = localAnnonces.filter(
            (a) => a.statut === "TRANSMISE_AU_BUREAU_CONDUCTEUR",
        ).length;
        const transmises = actesTransmises + annoncesTransmises;
        // KPIs « En cours / Succès / Échec » sur le dernier statut de chaque acte.
        const kpis = countActesParCategorie(localActes);
        return {
            soumises,
            transmises,
            en_cours: kpis.en_cours,
            succes: kpis.succes,
            // Conservé pour l'onglet Statistiques (anneau de progression).
            valides: kpis.succes,
            echec: kpis.echec,
            total: localActes.length,
        };
    }, [localActes, localAnnonces]);
    const kpiPct = (n) => (stats.total ? Math.round((n / stats.total) * 100) : 0);

    /* ── STATISTIQUES CONSOLIDÉES ──
       L'onglet « Statistiques » agrège TOUT ce que suit le conducteur :
       actes liturgiques ET prières/annonces (localAnnonces). Les compteurs
       et graphiques sont calculés sur cette base réelle fusionnée, sans
       toucher aux KPIs d'en-tête (qui gardent `stats`). */
    const toutesDemandes = useMemo(
        () => [...localActes, ...localAnnonces],
        [localActes, localAnnonces],
    );
    const statsConsolidees = useMemo(() => {
        const kpis = countActesParCategorie(toutesDemandes);
        return {
            en_cours: kpis.en_cours,
            succes: kpis.succes,
            echec: kpis.echec,
            total: toutesDemandes.length,
        };
    }, [toutesDemandes]);

    /* ── HISTORIQUE ──
       Liste brute des actes au statut final (les filtres dédiés — recherche
       membre/référence, type, statut, période — et la pagination 10 par page
       sont gérés dans HistoriqueTab). Tri du plus récent au plus ancien.
       Les constantes de statut/type vivent au niveau module (STATUTS_FIN_FLUX,
       TYPES_ANNONCE_HISTORIQUE) pour rester stables entre les rendus. */
    const historique = useMemo(
        () =>
            [...localActes]
                .filter(
                    (a) =>
                        STATUTS_FIN_FLUX.includes(a.statut) &&
                        !TYPES_ANNONCE_HISTORIQUE.includes(
                            String(a.type_acte || "").toLowerCase(),
                        ),
                )
                .sort((a, b) => {
                    // Du plus récent au plus ancien (id en départage).
                    const ta = new Date(a.updated_at || a.created_at || 0).getTime();
                    const tb = new Date(b.updated_at || b.created_at || 0).getTime();
                    return tb - ta || (b.id ?? 0) - (a.id ?? 0);
                }),
        [localActes],
    );

    const ceremonyActs = useMemo(() => {
        return [...localActes]
            .filter((act) => {
                const date = act.date_souhaitee || act.details?.date_souhaitee;
                return (
                    String(act.type_acte || "").toLowerCase() === "mariage" &&
                    act.details?.ceremonie_statut ===
                        "CEREMONIE_SOUMISE_AU_CONDUCTEUR" &&
                    Boolean(date)
                );
            })
            .sort((a, b) => {
                const dateA = new Date(
                    a.details?.ceremonie_soumise_at || a.updated_at,
                ).getTime();
                const dateB = new Date(
                    b.details?.ceremonie_soumise_at || b.updated_at,
                ).getTime();
                return dateB - dateA;
            });
    }, [localActes]);

    const allCeremonySelected =
        ceremonyActs.length > 0 &&
        ceremonyActs.every((a) => selectedCeremonyIds.has(a.id));

    const toggleCeremonySelect = (id) =>
        setSelectedCeremonyIds((prev) => {
            const next = new Set(prev);
            next.has(id) ? next.delete(id) : next.add(id);
            return next;
        });

    const clearCeremonySelection = () => setSelectedCeremonyIds(new Set());

    const toggleSelectAllCeremony = () =>
        setSelectedCeremonyIds((prev) => {
            const next = new Set(prev);
            if (allCeremonySelected) {
                ceremonyActs.forEach((a) => next.delete(a.id));
            } else {
                ceremonyActs.forEach((a) => next.add(a.id));
            }
            return next;
        });

    const approveSelectedCeremony = async () => {
        const ids = Array.from(selectedCeremonyIds);
        if (!ids.length) {
            showToast("Sélectionnez au moins une date.");
            return;
        }

        try {
            setProcessing(true);
            const results = await Promise.all(
                ids.map((id) =>
                    axios.post(
                        withBasePath(
                            "",
                            `/conducteur/liturgie/${id}/ceremonie/decision`,
                        ),
                        {
                            statut: "CEREMONIE_TRANSMISE_AU_PASTEUR",
                            commentaire: "",
                        },
                    ),
                ),
            );

            const updatedById = new Map(
                results
                    .map((r) => r?.data?.acte)
                    .filter(Boolean)
                    .map((a) => [a.id, a]),
            );

            setLocalActes((prev) =>
                prev.map((a) => updatedById.get(a.id) || a),
            );

            clearCeremonySelection();
            showToast(
                `${ids.length} date${ids.length > 1 ? "s" : ""} transmise${ids.length > 1 ? "s" : ""} au pasteur.`,
            );
        } catch (e) {
            showToast(
                e?.response?.data?.message ||
                    "Echec de la validation groupée des dates.",
            );
        } finally {
            setProcessing(false);
        }
    };

    const conducteurClasseId = useMemo(
        () => String(classes?.[0]?.id || familyMembers?.[0]?.classe_id || ""),
        [classes, familyMembers],
    );

    const ceremonyHistoryRows = useMemo(() => {
        const uniqueRows = new Map();

        localActes.forEach((acte) => {
            const type = String(acte?.type_acte || "")
                .trim()
                .toLowerCase();
            if (type !== "mariage") return;

            const details = acte?.details || {};
            const ceremonyStatut = String(details?.ceremonie_statut || "")
                .trim()
                .toUpperCase();
            const classId = String(acte?.classe_id || acte?.classe?.id || "");

            if (conducteurClasseId && classId && classId !== conducteurClasseId)
                return;

            const validatedByConducteur =
                ceremonyStatut === "CEREMONIE_TRANSMISE_AU_PASTEUR" ||
                [
                    "CEREMONIE_VALIDEE_PAR_PASTEUR",
                    "CEREMONIE_VALIDE_PAR_PASTEUR",
                    "CEREMONIE_REFUSEE_PAR_PASTEUR",
                ].includes(ceremonyStatut) ||
                Boolean(details?.ceremonie_transmise_pasteur_at);

            if (!validatedByConducteur) return;

            const dateChosen =
                details?.date_souhaitee || acte?.date_souhaitee || null;
            if (!dateChosen) return;

            const memberName =
                `${acte?.membre?.prenom || ""} ${acte?.membre?.nom || ""}`.trim() ||
                "Membre inconnu";
            const fianceName =
                [details?.conjoint_prenom, details?.conjoint_nom]
                    .filter(Boolean)
                    .join(" ") ||
                [details?.epoux_prenom, details?.epoux_nom]
                    .filter(Boolean)
                    .join(" ") ||
                [details?.conjoint_1, details?.conjoint_2]
                    .filter(Boolean)
                    .join(" ") ||
                "—";
            const witnesses =
                [details?.temoin_femme, details?.temoin_homme]
                    .filter(Boolean)
                    .join(" / ") ||
                details?.temoins ||
                "—";
            const conducteurValidatedAt =
                details?.ceremonie_transmise_pasteur_at ||
                details?.ceremonie_soumise_at ||
                acte?.updated_at ||
                acte?.created_at;

            const rowKey = [
                acte?.id,
                dateChosen,
                ceremonyStatut,
                conducteurValidatedAt || "",
            ].join("|");

            if (!uniqueRows.has(rowKey)) {
                uniqueRows.set(rowKey, {
                    rowKey,
                    id: acte?.id,
                    reference: acte?.reference || `ACTE-${acte?.id}`,
                    memberName,
                    fianceName,
                    witnesses,
                    dateChosen,
                    ceremonyStatut,
                    conducteurValidatedAt,
                    classeName: acte?.classe?.nom || "—",
                });
            }
        });

        return Array.from(uniqueRows.values()).sort((a, b) => {
            const dateA = new Date(a?.conducteurValidatedAt || 0).getTime();
            const dateB = new Date(b?.conducteurValidatedAt || 0).getTime();
            return dateB - dateA;
        });
    }, [localActes, conducteurClasseId]);

    // Sync localAnnonces with rawAnnonces when props change
    const prevRawAnnoncesRef = useRef(rawAnnonces);
    useEffect(() => {
        if (prevRawAnnoncesRef.current !== rawAnnonces) {
            prevRawAnnoncesRef.current = rawAnnonces;
            setLocalAnnonces(rawAnnonces);
        }
    }, [rawAnnonces]);


    // Valeurs par défaut du formulaire de création : ajustement pendant le
    // rendu quand les listes changent (même sémantique que l'effet précédent).
    const [defaultsSync, setDefaultsSync] = useState({
        members: null,
        classes: null,
    });
    if (
        familyMembers !== defaultsSync.members ||
        classes !== defaultsSync.classes
    ) {
        setDefaultsSync({ members: familyMembers, classes });
        setCreateForm((prev) => ({
            ...prev,
            membre_id: familyMembers[0]?.id || prev.membre_id,
            classe_id:
                familyMembers[0]?.classe_id || classes[0]?.id || prev.classe_id,
        }));
    }
    /* ── HELPERS ── */
    const showToast = (msg) => {
        setToast(msg);
        setTimeout(() => setToast(""), 3500);
    };

    const submitActe = async () => {
        if (acteProcessing) return;
        if (!createForm.type_acte) {
            showToast("Sélectionnez un type d'acte.");
            return;
        }
        if (!createForm.membre_id) {
            showToast("Sélectionnez un membre concerné.");
            return;
        }
        if (!createForm.date_souhaitee) {
            showToast("La date souhaitée est requise.");
            return;
        }
        if (!createForm.message.trim()) {
            showToast("Ajoutez un message ou une note.");
            return;
        }
        for (const field of requiredActeFields) {
            const value = String(createForm.details?.[field] || "").trim();
            if (!value) {
                showToast(
                    `Le champ "${ACTE_DETAIL_LABELS[field] || field}" est requis.`,
                );
                return;
            }
        }
        try {
            setActeProcessing(true);
            const selectedMember = familyMembers.find(
                (member) => String(member.id) === String(createForm.membre_id),
            );
            const selectedMemberName = selectedMember
                ? `${selectedMember.prenom || ""} ${selectedMember.nom || ""}`.trim()
                : "";

            // Compatibilite aval: certains ecrans utilisent encore ces cles detail.
            const normalizedDetails = {
                ...(createForm.details || {}),
            };
            if (createForm.type_acte === "mariage" && selectedMemberName) {
                normalizedDetails.conjoint_1 = selectedMemberName;
            }
            if (createForm.type_acte === "deces" && selectedMemberName) {
                normalizedDetails.nom_defunt = selectedMemberName;
            }

            const payload = {
                type_acte: createForm.type_acte,
                membre_id: createForm.membre_id,
                classe_id: createForm.classe_id || null,
                date_souhaitee: createForm.date_souhaitee,
                details: {
                    message: createForm.message,
                    ...normalizedDetails,
                },
            };
            const res = await axios.post(
                withBasePath("", "/conducteur/liturgie"),
                payload,
            );
            const acte = res.data?.acte;
            if (acte) {
                setLocalActes((prev) => [acte, ...prev]);
            }
            setCreateForm(defaultCreateForm());
            closeModal();
            showToast(res.data?.message || "Demande transmise au Bureau des conducteurs.");
        } catch (e) {
            showToast(
                e?.response?.data?.message || "Échec de la création de l'acte.",
            );
        } finally {
            setActeProcessing(false);
        }
    };

    /* ── ACTES actions ── */
    // Ouvre la modale de détails partagée (ActeDetailsModal) depuis un
    // identifiant — événement du calendrier, ligne d'historique de
    // « Dates choisies » : le dossier complet (historique, createur,
    // conductrice, replis de stepline) est déjà chargé dans `localActes`.
    const ouvrirDetailParId = (id) => {
        const acte = localActes.find((a) => String(a.id) === String(id));
        if (acte) setActeDetailFlux(acte);
    };

    const openModal = (name, acte = null) => {
        setSelected(acte);
        setCommentaire("");
        if (name === "create") {
            setCreateForm(defaultCreateForm());
        }
        if (name === "detail") {
            setDetailTab("infos");
        }
        if (name === "ceremony") {
            setDetailTab("ceremony");
        }
        setModal(name);
    };
    const closeModal = () => {
        setSelected(null);
        setCommentaire("");
        setModal(null);
        setCreateForm(defaultCreateForm());
    };

    /**
     * Validation groupée du flux unifié « À valider » : les actes passent par la
     * transition liturgique, les demandes de prière par le circuit des annonces.
     */
    const transmettreFluxSelection = async (ids) => {
        if (!ids?.length) return;
        try {
            setProcessing(true);
            const flux = soumisesFlux?.data ?? [];
            for (const id of ids) {
                const acte = flux.find((a) => a.id === id);
                const estPriere = acte && TYPES_PRIERE_FLUX.includes(
                    String(acte.type_acte || "").toLowerCase(),
                );
                if (estPriere) {
                    await getAnnonceAction("TRANSMISE_AU_PASTEUR", id);
                } else {
                    await axios.post(
                        withBasePath("", `/conducteur/liturgie/${id}/transition`),
                        {
                            statut: "TRANSMISE_AU_BUREAU_CONDUCTEUR", commentaire: "",
                        },
                    );
                }
            }
            router.reload(NAVIGUER_FLUX);
            showToast("Demandes transmises au Bureau des Conducteurs.");
        } catch (e) {
            showToast(
                e?.response?.data?.message || "Echec de la validation groupée.",
            );
        } finally {
            setProcessing(false);
        }
    };

    /**
     * Refus groupé du flux « À valider » : le motif est obligatoire côté serveur
     * (contrainte de TransitionActeuurgiqueRequest), il est saisi dans la barre
     * d'actions groupées de SoumisesTab avant confirmation.
     */
    const refuserFluxSelection = async (ids, motif) => {
        if (!ids?.length || !motif?.trim()) return;
        try {
            setProcessing(true);
            const flux = soumisesFlux?.data ?? [];
            for (const id of ids) {
                const acte = flux.find((a) => a.id === id);
                const estPriere = acte && TYPES_PRIERE_FLUX.includes(
                    String(acte.type_acte || "").toLowerCase(),
                );
                if (estPriere) {
                    await getAnnonceAction("REFUSEE_PAR_CONDUCTEUR", id, motif.trim());
                } else {
                    await axios.post(
                        withBasePath("", `/conducteur/liturgie/${id}/transition`),
                        {
                            statut: "REFUSEE_PAR_CONDUCTEUR",
                            commentaire: motif.trim(),
                        },
                    );
                }
            }
            router.reload(NAVIGUER_FLUX);
            showToast("Demandes refusées.");
        } catch (e) {
            showToast(
                e?.response?.data?.message || "Echec du refus groupé.",
            );
        } finally {
            setProcessing(false);
        }
    };

    /** Action « Valider / Transmettre » sur une carte du flux unifié. */
    const validerDuFlux = (acte) => {
        const estPriere = TYPES_PRIERE_FLUX.includes(
            String(acte.type_acte || "").toLowerCase(),
        );
        if (estPriere) openAnnonceModal("approve", acte);
        else openModal("approve", acte);
    };

    /** Action « Refuser » sur une carte du flux unifié. */
    const refuserDuFlux = (acte) => {
        const estPriere = TYPES_PRIERE_FLUX.includes(
            String(acte.type_acte || "").toLowerCase(),
        );
        if (estPriere) openAnnonceModal("refuse", acte);
        else openModal("refuse", acte);
    };

    // const refuseSelected = async () => { TODO: implémenter le refus groupé
    //     // Exclure les sacrements du refus groupé
    //     const ids = Array.from(selectedIds).filter((id) => {
    //         const acte = localActes.find((a) => a.id === id);
    //         return acte && !sacrementTypes.includes(acte.type_acte);
    //     });
    //     if (!ids.length) return;
    //     setBulkRefuseIds(ids);
    //     setBulkRefuseReason("");
    //     setBulkRefuseOpen(true);
    // };
    // const [bulkRefuseIds, setBulkRefuseIds] = useState([]);
    // const [bulkRefuseReason, setBulkRefuseReason] = useState("");

    const submitTransition = async (statut) => {
        if (!selected?.id) return;
        if (statut === "REFUSEE_PAR_CONDUCTEUR" && !commentaire.trim()) {
            showToast("Le motif du refus est obligatoire.");
            return;
        }
        try {
            setProcessing(true);
            await axios.post(
                withBasePath(
                    "",
                    `/conducteur/liturgie/${selected.id}/transition`,
                ),
                {
                    statut,
                    commentaire,
                },
            );
            setLocalActes((prev) =>
                prev.map((a) =>
                    a.id === selected.id
                        ? {
                              ...a,
                              statut,
                              updated_at: new Date().toISOString(),
                              note_conducteur: commentaire || a.note_conducteur,
                          }
                        : a,
                ),
            );
            closeModal();
            showToast(
                statut === "TRANSMISE_AU_BUREAU_CONDUCTEUR" ? "Demande transmise au Bureau des Conducteurs."
                    : "Demande refusée.",
            );
            // Les flux unifiés sont paginés côté serveur : on recharge pour
            // retirer l'acte traité de « À valider » (ou l'avancer vers « Transmises »).
            router.reload(NAVIGUER_FLUX);
        } catch (e) {
            showToast(
                e?.response?.data?.errors?.commentaire?.[0] ||
                    e?.response?.data?.message ||
                    "Echec de la mise à jour.",
            );
        } finally {
            setProcessing(false);
        }
    };

    const patchActeLocal = (updated) => {
        if (!updated) return;
        setLocalActes((prev) =>
            prev.map((a) => (a.id === updated.id ? { ...a, ...updated } : a)),
        );
        setSelected((prev) => (prev?.id === updated.id ? { ...prev, ...updated } : prev));
    };

    const openProgrammeEditor = (acte) => {
        const rows = Array.isArray(acte?.details?.programme_evenements)
            ? acte.details.programme_evenements.map(normalizeProgrammeRowFromServer)
            : [];
        setProgrammeEditRows(rows.length ? rows : [emptyProgrammeRow()]);
        setProgrammeEditErrors({});
        setProgrammeEdit(acte);
    };

    const submitProgrammeEdit = async () => {
        if (!programmeEdit) return;
        const { valid, errors, cleaned } = validateProgrammeRows(programmeEditRows);
        if (!valid) {
            setProgrammeEditErrors(errors);
            showToast("Vérifiez les dates et désignations du programme.");
            return;
        }
        try {
            setProgrammeBusy(true);
            const { data } = await axios.put(
                withBasePath("", `/conducteur/liturgie/${programmeEdit.id}/programme`),
                { programme_evenements: cleaned },
            );
            patchActeLocal(data?.acte);
            setProgrammeEdit(null);
            showToast(data?.message || "Programme d'obsèques enregistré.");
        } catch (e) {
            showToast(e?.response?.data?.message || "Echec de l'enregistrement du programme.");
        } finally {
            setProgrammeBusy(false);
        }
    };

    const toggleProgrammeCloture = async (acte) => {
        if (!acte?.id) return;
        const clos =
            acte.programme_est_clos === true ||
            String(acte.details?.programme_statut || "OUVERT").toUpperCase() === "CLOS";
        try {
            setProgrammeBusy(true);
            const { data } = await axios.post(
                withBasePath("", `/conducteur/liturgie/${acte.id}/programme/cloture`),
                { action: clos ? "REOUVRIR" : "CLOTURER" },
            );
            patchActeLocal(data?.acte);
            showToast(data?.message || (clos ? "Programme ré-ouvert." : "Programme clôturé."));
        } catch (e) {
            showToast(e?.response?.data?.message || "Echec de l'opération sur le programme.");
        } finally {
            setProgrammeBusy(false);
        }
    };

    const submitCeremonyDecision = async (statut, acte = selected) => {
        if (!acte?.id) return;
        if (
            statut === "CEREMONIE_REFUSEE_PAR_CONDUCTEUR" &&
            !commentaire.trim()
        ) {
            showToast("Le motif du refus est obligatoire.");
            return;
        }
        try {
            setProcessing(true);
            const { data } = await axios.post(
                withBasePath(
                    "",
                    `/conducteur/liturgie/${acte.id}/ceremonie/decision`,
                ),
                {
                    statut,
                    commentaire,
                },
            );
            if (data?.acte) {
                setLocalActes((prev) =>
                    prev.map((a) => (a.id === acte.id ? data.acte : a)),
                );
                setSelected(data.acte);
            }
            closeModal();
            showToast(
                statut === "CEREMONIE_TRANSMISE_AU_PASTEUR"
                    ? "La date choisie a été transmise au pasteur."
                    : "La demande de date a été refusée.",
            );
        } catch (e) {
            showToast(
                e?.response?.data?.message ||
                    "Echec de l'envoi de la decision de ceremonie.",
            );
        } finally {
            setProcessing(false);
        }
    };

    /* ── ANNONCES actions (traitement des prières depuis les flux unifiés) ── */
    const openAnnonceModal = (name, ann = null) => {
        setSelectedAnnonce(ann);
        setAnnonceComment("");
        setAnnonceModal(name);
    };
    const closeAnnonceModal = () => {
        setSelectedAnnonce(null);
        setAnnonceComment("");
        setAnnonceModal(null);
    };

    const getAnnonceAction = (statut, id, commentaire = "") => {
        if (statut === "TRANSMISE_AU_PASTEUR") {
            return axios.post(
                withBasePath("", `/conducteur/annonces/${id}/valider`),
                {
                    note: commentaire,
                },
            );
        }
        if (statut === "REFUSEE_PAR_CONDUCTEUR") {
            return axios.post(
                withBasePath("", `/conducteur/annonces/${id}/rejeter`),
                {
                    motif_rejet: commentaire,
                },
            );
        }
        // fallback : valider
        return axios.post(
            withBasePath("", `/conducteur/annonces/${id}/valider`),
            {
                note: commentaire,
            },
        );
    };

    const submitAnnonceTransition = async (statut) => {
        if (!selectedAnnonce?.id) return;
        if (statut === "REFUSEE_PAR_CONDUCTEUR" && !annonceComment.trim()) {
            showToast("Le motif du refus est obligatoire.");
            return;
        }
        try {
            setAnnonceProcessing(true);
            await getAnnonceAction(statut, selectedAnnonce.id, annonceComment);
            setLocalAnnonces((prev) =>
                prev.map((a) =>
                    a.id === selectedAnnonce.id
                        ? { ...a, statut, updated_at: new Date().toISOString() }
                        : a,
                ),
            );
            // Sync with localActes
            setLocalActes((prev) =>
                prev.map((a) =>
                    a.id === selectedAnnonce.id
                        ? { ...a, statut, updated_at: new Date().toISOString() }
                        : a,
                ),
            );
            closeAnnonceModal();
            showToast(
                statut === "TRANSMISE_AU_BUREAU_CONDUCTEUR"
                    ? "Demande de prière transmise au Bureau des Conducteurs."
                    : "Demande de prière refusée.",
            );
            // Le flux unifié est paginé côté serveur : rechargement pour que la
            // prière traitée quitte « À valider » (ou rejoigne « Transmises »).
            router.reload(NAVIGUER_FLUX);
        } catch (e) {
            showToast(e?.response?.data?.message || "Echec.");
        } finally {
            setAnnonceProcessing(false);
        }
    };

    /* ════════════════════════ RENDER ════════════════════════ */
    return (
        <div className="conductor-page">
            {/* Bouton pour ouvrir le modal des fiches PDF */}

            <FichesMariageModal
                open={ficheModalOpen}
                onClose={closeFicheModal}
                acte={ficheModalActe}
                ids={ficheModalSelectedIds}
                selectedActes={localActes.filter(item => ficheModalSelectedIds.some(id => String(id) === String(item.id)))}
                onSent={(payload) => {
                    const updatedActes = Array.isArray(payload?.actes)
                        ? payload.actes
                        : [];
                    if (updatedActes.length) {
                        setLocalActes((prev) =>
                            prev.map((item) => {
                                const match = updatedActes.find(
                                    (a) => a.id === item.id,
                                );
                                return match ? { ...item, ...match } : item;
                            }),
                        );
                    }
                    showToast(
                        payload?.message ||
                            "Fiche envoyée avec succès depuis l'application.",
                    );
                }}
                onEdit={(acte) => {
                    setSelected(acte);
                    closeFicheModal();
                    // Ouvre la modale complète de détails (ActeDetailsModal partagée),
                    // et non l'ancienne modale « detail » incomplète.
                    setActeDetailFlux(acte);
                }}
            />
            <style>{styles}{unifiedStyles}</style>
            <main className="main">
                <div className="page-content">
                    {/* TOP ACTIONS */}
                    <div className="top-actions">
                        <Link
                            href={withBasePath("", "/conducteur/dashboard")}
                            className="btn-back"
                        >
                            <svg
                                width="14"
                                height="14"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                strokeWidth="2"
                            >
                                <path
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                    d="M15 19l-7-7 7-7"
                                />
                            </svg>
                            Retour
                        </Link>
                        <div className="page-heading">
                            <h1 className="page-title">Gestion des demandes</h1>
                        </div>
                        <div className="top-actions-col">
                            <Link
                                href={withBasePath("", "/conducteur/liturgie/selection")}
                                className="btn-create"
                            >
                                <Plus size={14} /> Créer un acte
                            </Link>
                            {/* Accès direct au module baptême et communion,
                                déplacé ici depuis les onglets. */}
                            <Link
                                href={withBasePath("", "/sacrements")}
                                className="btn-sacrements-module"
                                title="Ouvrir le module baptême et communion"
                            >
                                <BookOpen size={14} /> <Sparkles size={14} /> Ouvrir le module baptême et communion
                            </Link>
                        </div>
                    </div>

                    {/* ALERT BANNERS */}
                    {stats.soumises > 0 && (
                        <div className="alerts-row">
                            {stats.soumises > 0 && (
                                <div className="alert-banner alert-actes">
                                    <div className="alert-left">
                                        <div className="alert-icon-wrap">
                                            <svg
                                                width="16"
                                                height="16"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2.5"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"
                                                />
                                            </svg>
                                        </div>
                                        <div className="alert-text">
                                            <strong>
                                                {stats.soumises} acte
                                                {stats.soumises > 1
                                                    ? "s"
                                                    : ""}{" "}
                                                en attente
                                            </strong>
                                            <span>Traitez dans les 48h</span>
                                        </div>
                                    </div>
                                    <button
                                        className="alert-action"
                                        onClick={() => setTab("soumises")}
                                    >
                                        Voir les actes à valider{" "}
                                        <svg
                                            width="13"
                                            height="13"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            strokeWidth="2.5"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M9 5l7 7-7 7"
                                            />
                                        </svg>
                                    </button>
                                </div>
                            )}
                        </div>
                    )}

                    {/* KPI CARDS — En cours / Succès / Échec (dernier statut de chaque acte) */}
                    <div className="kpi-row">
                        <div className="kpi-card kpi-orange">
                            <div className="kpi-top">
                                <div className="kpi-icon-wrap kpi-icon-orange">
                                    <Clock size={20} strokeWidth={1.8} aria-hidden="true" />
                                </div>
                                <span className="kpi-badge kpi-badge-orange">
                                    {stats.soumises} à traiter
                                </span>
                            </div>
                            <div className="kpi-number">{stats.en_cours}</div>
                            <div className="kpi-label">En cours</div>
                            <div className="kpi-bar">
                                <div
                                    className="kpi-bar-fill kpi-bar-orange"
                                    style={{ width: `${kpiPct(stats.en_cours)}%` }}
                                />
                            </div>
                        </div>
                        <div className="kpi-card kpi-green">
                            <div className="kpi-top">
                                <div className="kpi-icon-wrap kpi-icon-green">
                                    <CheckCircle2 size={20} strokeWidth={1.8} aria-hidden="true" />
                                </div>
                                <span className="kpi-badge kpi-badge-green">
                                    sur {stats.total} actes
                                </span>
                            </div>
                            <div className="kpi-number">{stats.succes}</div>
                            <div className="kpi-label">Succès</div>
                            <div className="kpi-bar">
                                <div
                                    className="kpi-bar-fill kpi-bar-green"
                                    style={{ width: `${kpiPct(stats.succes)}%` }}
                                />
                            </div>
                        </div>
                        <div className="kpi-card kpi-red">
                            <div className="kpi-top">
                                <div className="kpi-icon-wrap kpi-icon-red">
                                    <XCircle size={20} strokeWidth={1.8} aria-hidden="true" />
                                </div>
                                <span className="kpi-badge kpi-badge-red">
                                    sur {stats.total} actes
                                </span>
                            </div>
                            <div className="kpi-number">{stats.echec}</div>
                            <div className="kpi-label">Échec</div>
                            <div className="kpi-bar">
                                <div
                                    className="kpi-bar-fill kpi-bar-red"
                                    style={{ width: `${kpiPct(stats.echec)}%` }}
                                />
                            </div>
                        </div>
                    </div>

                    {/* TABS */}
                    <div className="tab-toolbar">
                        <div className="tab-bar">
                            <button
                                className={`tab ${tab === "soumises" ? "active" : ""}`}
                                onClick={() => setTab("soumises")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2"
                                    />
                                </svg>
                                À valider
                                {/* Compteur serveur du flux unifié (actes + prières, hors annonces) */}
                                {(soumisesFlux?.total ?? 0) > 0 && (
                                    <span className="tab-count tab-red">
                                        {soumisesFlux.total}
                                    </span>
                                )}
                            </button>
                            <button
                                className={`tab ${tab === "transmises" ? "active" : ""}`}
                                onClick={() => setTab("transmises")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"
                                    />
                                </svg>
                                Transmises
                                {/* Compteur serveur du flux unifié (actes + prières, hors annonces) */}
                                {(transmisesFlux?.total ?? 0) > 0 && (
                                    <span className="tab-count tab-gold">
                                        {transmisesFlux.total}
                                    </span>
                                )}
                            </button>
                            <button
                                className={`tab tab-date ${tab === "dates" ? "active" : ""}`}
                                onClick={() => setTab("dates")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M5 4h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V6a2 2 0 012-2z"
                                    />
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M16 2v4M8 2v4M3 10h18"
                                    />
                                </svg>
                                Dates choisies
                                {ceremonyActs.length > 0 && (
                                    <span className="tab-count tab-sage">
                                        {ceremonyActs.length}
                                    </span>
                                )}
                            </button>
                            <button
                                className={`tab ${tab === "calendar" ? "active" : ""}`}
                                onClick={() => setTab("calendar")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <rect
                                        x="3"
                                        y="5"
                                        width="18"
                                        height="16"
                                        rx="2"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                    />
                                    <path d="M3 9h18M7 3v4M17 3v4" />
                                </svg>
                                Calendrier
                            </button>
                            <button
                                className={`tab tab-mes-demandes ${tab === "mes-demandes" ? "active" : ""}`}
                                onClick={() => setTab("mes-demandes")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2"
                                    />
                                </svg>
                                Mes demandes d'acte
                            </button>
                            {/* ONGLET FUSIONNÉ « ANNONCES » (Flash Info + annonces
                                paroissiales, flux serveur paginé) */}
                            <button
                                className={`tab tab-flash ${tab === "annonces" ? "active" : ""}`}
                                onClick={() => setTab("annonces")}
                            >
                                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                    <path strokeLinecap="round" strokeLinejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z" />
                                </svg>
                                Annonces
                                {/* Compteur TOTAL du flux serveur (toutes statuts,
                                    toutes pages), visible dès l'onglet fermé. */}
                                <span className="tab-count tab-gold">
                                    {annoncesFlux?.total ?? 0}
                                </span>
                                {flashInfoPropres.filter((a) => a.statut === "SOUMISE").length > 0 && (
                                    <span className="tab-count tab-amber">
                                        {flashInfoPropres.filter((a) => a.statut === "SOUMISE").length}
                                    </span>
                                )}
                            </button>
                            <button
                                className={`tab ${tab === "historique" ? "active" : ""}`}
                                onClick={() => setTab("historique")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"
                                    />
                                </svg>
                                Historique
                            </button>
                            <button
                                className={`tab ${tab === "stats" ? "active" : ""}`}
                                onClick={() => setTab("stats")}
                            >
                                <svg
                                    width="13"
                                    height="13"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"
                                    />
                                </svg>
                                Statistiques
                            </button>
                        </div>
                        {/* NB : l'ancienne barre de filtres partagée a été supprimée —
                            chaque onglet dispose désormais de sa propre barre de filtres
                            dédiée (flux serveur pour « À valider », « Transmises »,
                            « Mes demandes », « Annonces » ; filtres internes pour
                            « Historique », « Dates choisies », « Calendrier »). */}
                    </div>

                    {/* ══════════ ONGLET À VALIDER (design compact, flux serveur) ══════════ */}
                    {tab === "soumises" && (
                        <SoumisesTab
                            paginator={soumisesFlux}
                            filters={soumisesFilters}
                            members={familyMembers}
                            processing={processing}
                            onFilter={(patch) => appliquerFiltreFlux("soumises", patch)}
                            onPage={allerPageFlux}
                            onPreview={openFicheModalForActe}
                            onDetail={(acte) => setActeDetailFlux(acte)}
                            onValider={validerDuFlux}
                            onRefuser={refuserDuFlux}
                            onBulkApprouver={transmettreFluxSelection}
                            onBulkRefuser={refuserFluxSelection}
                            prettyType={prettyType}
                            formatDate={formatDate}
                            tone={tone}
                            IconEmoji={IconEmoji}
                            normalizePhotoUrl={normalizePhotoUrl}
                        />
                    )}

                    {/* ══════════ ONGLET TRANSMISES (flux unifié serveur) ══════════ */}
                    {tab === "transmises" && (
                        <FluxUnifieConducteur
                            phase="transmise"
                            paginator={transmisesFlux}
                            filters={transmisesFilters}
                            members={familyMembers}
                            processing={processing}
                            onFilter={(patch) => appliquerFiltreFlux("transmises", patch)}
                            onPage={allerPageFlux}
                            onPreview={openFicheModalForActe}
                            onValider={validerDuFlux}
                            onRefuser={refuserDuFlux}
                        />
                    )}

                    {/* ══════════ ONGLET DATES CHOISIES ══════════ */}
                    {tab === "dates" && (
                        <DatesTab
                            ceremonyActs={ceremonyActs}
                            ceremonyHistoryRows={ceremonyHistoryRows}
                            selectedCeremonyIds={selectedCeremonyIds}
                            allCeremonySelected={allCeremonySelected}
                            processing={processing}
                            toggleSelectAllCeremony={toggleSelectAllCeremony}
                            clearCeremonySelection={clearCeremonySelection}
                            approveSelectedCeremony={approveSelectedCeremony}
                            toggleCeremonySelect={toggleCeremonySelect}
                            openModal={openModal}
                            onDetail={ouvrirDetailParId}
                            formatDate={formatDate}
                            formatDateTime={formatDateTime}
                            ceremonyStatusLabel={ceremonyStatusLabel}
                        />
                    )}

                    {/* ══════════ ONGLET CALENDRIER (filtres serveur calendrier_*) ══════════ */}
                    {tab === "calendar" && (
                        <CalendarTab
                            calendarEvents={calendarEvents}
                            filters={calendarFilters}
                            hasFilters={Boolean(
                                calendarFilters.q ||
                                    calendarFilters.debut ||
                                    calendarFilters.fin,
                            )}
                            total={calendarEvents.length}
                            onFilter={appliquerFiltreCalendar}
                            onDetail={ouvrirDetailParId}
                            onReset={() =>
                                appliquerFiltreCalendar({
                                    q: "",
                                    debut: "",
                                    fin: "",
                                })
                            }
                        />
                    )}

                    {/* ══════════ ONGLET FUSIONNÉ « ANNONCES »
                        Flash Info + annonces paroissiales, flux serveur
                        (5/page, plus récentes d'abord, filtres dédiés). */}
                    {tab === "annonces" && (
                        <AnnoncesTab
                            paginator={annoncesFlux}
                            filters={annoncesFilters}
                            processing={annonceProcessing}
                            onFilter={appliquerFiltreAnnonces}
                            onPage={allerPageFlux}
                            onCreate={() => setShowFlashModal(true)}
                            onDetail={(acte) => setAnnonceDetail(acte)}
                        />
                    )}

                    {/* ══════════ ONGLET HISTORIQUE ══════════ */}
                    {tab === "historique" && (
                        <HistoriqueTab
                            historique={historique}
                            onDetail={(acte) => setActeDetailFlux(acte)}
                            prettyType={prettyType}
                            prettyStatut={prettyStatut}
                            formatDate={formatDate}
                            tone={tone}
                            IconEmoji={IconEmoji}
                            normalizePhotoUrl={normalizePhotoUrl}
                            getActeStatus={getActeStatus}
                            dot={dot}
                        />
                    )}

                    {/* ══════════ ONGLET STATS ══════════ */}
                    {tab === "stats" && (
                        <StatsTab
                            stats={statsConsolidees}
                            localActes={toutesDemandes}
                            prettyType={prettyType}
                            tone={tone}
                            IconEmoji={IconEmoji}
                        />
                    )}

                    {/* ══════════ ONGLET MES DEMANDES D'ACTE (flux serveur, cartes + stepline) ══════════ */}
                    {tab === "mes-demandes" && (
                        <FluxUnifieConducteur
                            phase="mes-demandes"
                            paginator={mesDemandesFlux}
                            filters={mesDemandesFilters}
                            members={familyMembers}
                            processing={processing}
                            onFilter={(patch) => appliquerFiltreFlux("mes_demandes", patch)}
                            onPage={allerPageFlux}
                            onPreview={openFicheModalForActe}
                        />
                    )}

                    {/* ══════════ MODALE CRÉATION D'ANNONCE (onglet « Annonces » fusionné) ══════════
                        L'ancien onglet « Flash Info » a été fusionné dans « Annonces » :
                        sa modale de création vit désormais à la racine, déclenchée
                        par le bouton « Nouvelle annonce » d'AnnoncesTab. */}
                </div>
            </main>

            {/* Rendue HORS de <main> : .main (position:relative + z-index:1) crée
                un contexte d'empilement qui emprisonne toute modale `fixed` sous
                le header sticky z-50 du layout — d'où sa position au niveau
                racine de la page, à côté des autres modales. */}
            {showFlashModal && (
                <div className="fi-modal-overlay" onClick={() => fermerFlashModal()}>
                                    <div className="fi-modal-box" onClick={(e) => e.stopPropagation()}>
                                        {/* En-tête */}
                                        <div className="fi-modal-head">
                                            <div className="fi-modal-head-left">
                                                <div className="fi-modal-icon"><Megaphone size={24} /></div>
                                                <div>
                                                    <div className="fi-modal-title">Nouvelle annonce</div>
                                                    <div className="fi-modal-sub">Sera publiée après validation par l'administrateur</div>
                                                </div>
                                            </div>
                                            <button className="fi-modal-close" onClick={() => fermerFlashModal()}>×</button>
                                        </div>

                                        <form onSubmit={handleFlashSubmit}>
                                            <div className="fi-modal-body">
                                                {/* Type d'annonce */}
                                                <div className="fi-field">
                                                    <label className="fi-label">Type d'annonce <span className="fi-req">*</span></label>
                                                    <select
                                                        className="fi-input"
                                                        value={flashForm.type_annonce}
                                                        onChange={(e) => setFlashForm((p) => ({ ...p, type_annonce: e.target.value }))}
                                                    >
                                                        <option value="annonce">Flash Info</option>
                                                        <option value="generale">Annonce générale</option>
                                                        <option value="annonce_liturgique">Annonce liturgique</option>
                                                    </select>
                                                </div>

                                                {/* Titre */}
                                                <div className="fi-field">
                                                    <label className="fi-label">Titre <span className="fi-req">*</span></label>
                                                    <input
                                                        type="text"
                                                        className={`fi-input ${flashErrors.titre ? "fi-input-err" : ""}`}
                                                        placeholder="ex: Réunion de prière, Service du dimanche..."
                                                        value={flashForm.titre}
                                                        onChange={(e) => { setFlashForm((p) => ({ ...p, titre: e.target.value })); setFlashErrors((p) => ({ ...p, titre: "" })); }}
                                                    />
                                                    {flashErrors.titre && <p className="fi-err-msg">{flashErrors.titre}</p>}
                                                </div>

                                                {/* Membre concerné */}
                                                <div className="fi-field">
                                                    <label className="fi-label">
                                                        Membre concerné
                                                        <span className="fi-hint"> (optionnel)</span>
                                                    </label>
                                                    <Select2Single
                                                        name="flash_membre_id"
                                                        value={flashForm.membre_id}
                                                        onChange={(e) => setFlashForm((p) => ({ ...p, membre_id: e.target.value }))}
                                                        options={familyMembers.map((m) => ({
                                                            value: m.id,
                                                            label: `${m.prenom} ${m.nom}`,
                                                        }))}
                                                        placeholder="-- Aucun membre spécifique --"
                                                    />
                                                </div>

                                                {/* Message */}
                                                <div className="fi-field">
                                                    <label className="fi-label">Message <span className="fi-req">*</span></label>
                                                    <textarea
                                                        rows={4}
                                                        className={`fi-textarea ${flashErrors.contenu ? "fi-input-err" : ""}`}
                                                        placeholder="Rédigez votre message ici. Il sera affiché dans le flash info de votre classe..."
                                                        value={flashForm.contenu}
                                                        onChange={(e) => { setFlashForm((p) => ({ ...p, contenu: e.target.value })); setFlashErrors((p) => ({ ...p, contenu: "" })); }}
                                                    />
                                                    <div className="fi-char-count">{flashForm.contenu.length}/2000</div>
                                                    {flashErrors.contenu && <p className="fi-err-msg">{flashErrors.contenu}</p>}
                                                </div>

                                                {/* Date expiration */}
                                                <div className="fi-field">
                                                    <label className="fi-label">
                                                        Date d'expiration
                                                        <span className="fi-hint"> (optionnel — laisser vide = permanent)</span>
                                                    </label>
                                                    <input
                                                        type="date"
                                                        className="fi-input"
                                                        value={flashForm.date_expiration}
                                                        min={new Date().toISOString().split("T")[0]}
                                                        onChange={(e) => setFlashForm((p) => ({ ...p, date_expiration: e.target.value }))}
                                                    />
                                                </div>

                                                {/* Notice */}
                                                <div className="fi-modal-notice">
                                                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                                                        <path strokeLinecap="round" strokeLinejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                    Cette annonce sera publiée <strong>uniquement après validation par l'administrateur</strong>.
                                                </div>
                                            </div>

                                            <div className="fi-modal-foot">
                                                <button type="button" className="fi-btn-cancel" onClick={() => fermerFlashModal()}>
                                                    Annuler
                                                </button>
                                                <button type="submit" className="fi-btn-submit" disabled={flashSubmitting}>
                                                    {flashSubmitting ? (
                                                        <>
                                                            <svg className="fi-spin" width="14" height="14" fill="none" viewBox="0 0 24 24">
                                                                <circle cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="4" strokeOpacity=".25" />
                                                                <path fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
                                                            </svg>
                                                            Envoi en cours…
                                                        </>
                                                    ) : (
                                                        <>Créer l'annonce</>
                                                    )}
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
            )}

            {/* ══════════ MODALE DE DÉTAIL PARTAGÉE (onglet « À valider ») ══════════
                Même modale que le Responsable Famille : référence, type, statut,
                membre, famille, classe, dates avec heure, stepline (exécutant +
                date/heure), motif, observations et historique complet. */}
            {acteDetailFlux && (
                <ActeDetailsModal
                    acte={acteDetailFlux}
                    onClose={() => setActeDetailFlux(null)}
                    onPreview={openFicheModalForActe}
                    ficheBase="/conducteur"
                    sectionExtra={
                        String(acteDetailFlux.type_acte || "").toLowerCase() ===
                        "deces" ? (
                            <div
                                style={{
                                    display: "flex",
                                    alignItems: "center",
                                    justifyContent: "space-between",
                                    flexWrap: "wrap",
                                    gap: 8,
                                    marginBottom: 18,
                                    padding: "10px 12px",
                                    background: "#f8fafc",
                                    border: "1px solid #e2e8f0",
                                    borderRadius: 10,
                                }}
                            >
                                <span
                                    style={{
                                        fontSize: 12.5,
                                        fontWeight: 700,
                                        color: "var(--text2)",
                                    }}
                                >
                                    Programme d'obsèques —{" "}
                                    {programmeStatutLabel(
                                        acteDetailFlux.details
                                            ?.programme_statut,
                                    )}
                                    {acteDetailFlux.details?.programme_clos_par_nom
                                        ? ` (par ${acteDetailFlux.details.programme_clos_par_nom})`
                                        : ""}
                                </span>
                                <span style={{ display: "flex", gap: 6 }}>
                                    <button
                                        type="button"
                                        className="btn-modal btn-modal-ghost"
                                        disabled={
                                            programmeBusy ||
                                            acteDetailFlux.programme_est_clos ===
                                                true ||
                                            String(
                                                acteDetailFlux.details
                                                    ?.programme_statut ||
                                                    "OUVERT",
                                            ).toUpperCase() === "CLOS"
                                        }
                                        onClick={() =>
                                            openProgrammeEditor(acteDetailFlux)
                                        }
                                    >
                                        Éditer
                                    </button>
                                    <button
                                        type="button"
                                        className="btn-modal btn-modal-ghost"
                                        disabled={programmeBusy}
                                        onClick={() =>
                                            toggleProgrammeCloture(
                                                acteDetailFlux,
                                            )
                                        }
                                    >
                                        {acteDetailFlux.programme_est_clos ===
                        true ||
                                        String(
                                            acteDetailFlux.details
                                                ?.programme_statut || "OUVERT",
                                        ).toUpperCase() === "CLOS"
                                            ? "Ré-ouvrir le programme"
                                            : "Clôturer le programme"}
                                    </button>
                                </span>
                            </div>
                        ) : null
                    }
                />
            )}

            {/* ══════════ MODAL ACTES ══════════ */}
            {modal && (
                <div className="modal-overlay open" onClick={closeModal}>
                    <div className="modal" onClick={(e) => e.stopPropagation()}>
                        <div className="modal-head">
                            <div className="modal-head-left">
                                {modal === "create" ? (
                                    <div className="acte-head-icon">+</div>
                                ) : (
                                    <div
                                        className={`modal-head-icon ${
                                            modal === "approve"
                                                ? "gold"
                                                : modal === "refuse"
                                                  ? "red"
                                                  : "blue"
                                        }`}
                                    >
                                        {modal === "detail" && (
                                            <svg
                                                width="16"
                                                height="16"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                                />
                                            </svg>
                                        )}
                                        {modal === "approve" && (
                                            <svg
                                                width="16"
                                                height="16"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2.5"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M5 13l4 4L19 7"
                                                />
                                            </svg>
                                        )}
                                        {modal === "refuse" && (
                                            <svg
                                                width="16"
                                                height="16"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2.5"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M6 18L18 6M6 6l12 12"
                                                />
                                            </svg>
                                        )}
                                    </div>
                                )}
                                <div>
                                    <div className="modal-title">
                                        {modal === "detail"
                                            ? "Détail de la demande"
                                            : modal === "approve"
                                              ? "Valider et transmettre"
                                              : modal === "refuse"
                                                ? "Refuser la demande"
                                                : modal === "ceremony"
                                                  ? "Date choisie"
                                                  : "Créer un acte direct"}
                                    </div>
                                    {modal === "create" && (
                                        <div className="modal-sub">
                                            Demande transmise au Bureau des
                                            conducteurs
                                        </div>
                                    )}
                                </div>
                            </div>
                            <button
                                className="modal-close"
                                onClick={closeModal}
                            >
                                <svg
                                    width="14"
                                    height="14"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2.5"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                        <div className="modal-body">
                            {modal === "detail" && selected && (
                                <>
                                    <div className="modal-detail-tabs">
                                        <button
                                            type="button"
                                            className={`modal-detail-tab ${detailTab === "infos" ? "active" : ""}`}
                                            onClick={() =>
                                                setDetailTab("infos")
                                            }
                                        >
                                            Informations
                                        </button>
                                        {selectedIsMariage && (
                                            <button
                                                type="button"
                                                className={`modal-detail-tab ${detailTab === "calendar" ? "active" : ""}`}
                                                onClick={() =>
                                                    setDetailTab("calendar")
                                                }
                                            >
                                                Calendrier
                                            </button>
                                        )}
                                    </div>
                                    {detailTab === "infos" && (
                                        <>
                                            <div className="modal-info-row">
                                                <span className="modal-info-key">
                                                    Réference
                                                </span>
                                                <span className="modal-info-val mono">
                                                    {selected?.reference || "?"}
                                                </span>
                                            </div>
                                            <div className="modal-info-row">
                                                <span className="modal-info-key">
                                                    Type d'acte
                                                </span>
                                                <span className="modal-info-val">
                                                    {prettyType(
                                                        selected?.type_acte,
                                                    )}
                                                </span>
                                            </div>
                                            <div className="modal-info-row">
                                                <span className="modal-info-key">
                                                    Membre
                                                </span>
                                                <span className="modal-info-val">
                                                    {selected?.membre?.prenom}{" "}
                                                    {selected?.membre?.nom}
                                                </span>
                                            </div>
                                            <div className="modal-info-row no-border">
                                                <span className="modal-info-key">
                                                    Statut
                                                </span>
                                                <span className="modal-info-val">
                                                    <span
                                                        className={`badge ${getActeBadgeClass(selected)}`}
                                                    >
                                                        <span className="badge-dot" />
                                                        {prettyStatut(selected)}
                                                    </span>
                                                </span>
                                            </div>
                                            {(() => {
                                                const refusalInfo = getRefusalInfo(selected);
                                const isReturnedForCorrection = selected?.suivi_sacrement?.etape === 'a_corriger' || selected?.statut === 'EN_ATTENTE_CONDUCTEUR';
                                const isCancelled = String(selected?.statut || '') === 'ANNULEE' || selected?.suivi_sacrement?.etape === 'annule';

                                if (refusalInfo.isRefused || isReturnedForCorrection || isCancelled) {
                                    const getLastHistoryComment = () => {
                                        if (!selected?.historiques?.length) return null;
                                        const lastHistory = selected.historiques[0];
                                        return lastHistory?.commentaire || null;
                                    };
                                    const lastComment = getLastHistoryComment();
                                    const motif = refusalInfo.motif || lastComment;
                                    const acteur = refusalInfo.refusePar || selected?.historiques?.[0]?.acteur;
                                    const date = selected?.historiques?.[0]?.created_at;

                                    return (
                                        <div style={{ marginTop: 14, padding: 12, background: refusalInfo.isRefused ? "#fef2f2" : isCancelled ? "#f5f5f5" : "#fffbeb", border: refusalInfo.isRefused ? "1px solid #fecaca" : isCancelled ? "1px solid #d1d5db" : "1px solid #fde68a", borderRadius: 8 }}>
                                            <div style={{ display: "flex", alignItems: "flex-start", gap: 8 }}>
                                                <div style={{ flexShrink: 0, marginTop: 1 }}>
                                                    {refusalInfo.isRefused && (
                                                        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#dc2626" strokeWidth="2">
                                                            <path strokeLinecap="round" strokeLinejoin="round" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                                        </svg>
                                                    )}
                                                    {isCancelled && !refusalInfo.isRefused && (
                                                        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#9ca3af" strokeWidth="2">
                                                            <path strokeLinecap="round" strokeLinejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                        </svg>
                                                    )}
                                                    {isReturnedForCorrection && !refusalInfo.isRefused && !isCancelled && (
                                                        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="#f59e0b" strokeWidth="2">
                                                            <path strokeLinecap="round" strokeLinejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                        </svg>
                                                    )}
                                                </div>
                                                <div style={{ flex: 1 }}>
                                                    <span style={{ fontWeight: 700, color: refusalInfo.isRefused ? "#dc2626" : isCancelled ? "#9ca3af" : "#f59e0b" }}>
                                                        {refusalInfo.isRefused ? "Refusé" : isCancelled ? "Annulé" : "Renvoyé pour correction"}
                                                    </span>
                                                    {motif && (
                                                        <div style={{ marginTop: 4, color: refusalInfo.isRefused ? "#991b1b" : isCancelled ? "#6b7280" : "#92400e", whiteSpace: "pre-wrap" }}>
                                                            <strong>Motif : </strong>{motif}
                                                        </div>
                                                    )}
                                                    {(acteur || date) && (
                                                        <div style={{ marginTop: 4, fontSize: 12, color: "#6b7280" }}>
                                                            {acteur && (
                                                                <span>
                                                                    <strong>Par : </strong>
                                                                    {typeof acteur === 'object' ? `${acteur.prenom} ${acteur.nom}` : acteur}
                                                                </span>
                                                            )}
                                                            {acteur && date && <span style={{ marginLeft: 12 }}> · </span>}
                                                            {date && (
                                                                <span>
                                                                    <strong>Le : </strong>
                                                                    {formatDateTime(date)}
                                                                </span>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                }
                                return null;
                                            })()}
                                            {String(selected?.type_acte || "").toLowerCase() === "deces" && (
                                                <div style={{ marginTop: 14, borderTop: "1px solid #e2e8f0", paddingTop: 14 }}>
                                                    <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", flexWrap: "wrap", gap: 8, marginBottom: 8 }}>
                                                        <span className="modal-info-key">
                                                            Programme d'obsèques —{" "}
                                                            {programmeStatutLabel(selected?.details?.programme_statut)}
                                                            {selected?.details?.programme_clos_par_nom
                                                                ? ` (par ${selected.details.programme_clos_par_nom})`
                                                                : ""}
                                                        </span>
                                                        <span style={{ display: "flex", gap: 6 }}>
                                                            <button
                                                                type="button"
                                                                className="btn btn-ghost"
                                                                disabled={
                                                                    programmeBusy ||
                                                                    selected?.programme_est_clos === true ||
                                                                    String(selected?.details?.programme_statut || "OUVERT").toUpperCase() === "CLOS"
                                                                }
                                                                onClick={() => openProgrammeEditor(selected)}
                                                            >
                                                                Éditer
                                                            </button>
                                                            <button
                                                                type="button"
                                                                className="btn btn-ghost"
                                                                disabled={programmeBusy}
                                                                onClick={() => toggleProgrammeCloture(selected)}
                                                            >
                                                                {selected?.programme_est_clos === true ||
                                                                String(selected?.details?.programme_statut || "OUVERT").toUpperCase() === "CLOS"
                                                                    ? "Ré-ouvrir le programme"
                                                                    : "Clôturer le programme"}
                                                            </button>
                                                        </span>
                                                    </div>
                                                    {Array.isArray(selected?.details?.programme_evenements) &&
                                                    selected.details.programme_evenements.length > 0 ? (
                                                        <ul style={{ margin: 0, paddingLeft: 16 }}>
                                                            {selected.details.programme_evenements.map((ev, i) => (
                                                                <li key={i} style={{ fontSize: 13, color: "#334155", padding: "2px 0" }}>
                                                                    {formatProgrammeRow(ev)}
                                                                </li>
                                                            ))}
                                                        </ul>
                                                    ) : (
                                                        <p style={{ fontSize: 13, color: "#94a3b8", margin: 0 }}>
                                                            Aucune étape renseignée par la famille.
                                                        </p>
                                                    )}
                                                </div>
                                            )}
                                        </>
                                    )}
                                    {selectedIsMariage &&
                                        detailTab === "calendar" && (
                                            <MiniCalendar
                                                events={calendarEvents}
                                                highlightId={selected?.id}
                                                title="Calendrier des dates choisies"
                                            />
                                        )}
                                    {selected?.statut === "SOUMISE" && (
                                        <div className="modal-actions-inline">
                                            {sacrementTypes.includes(String(selected?.type_acte || "").toLowerCase()) ? (
                                                <Link
                                                    href={withBasePath("", "/sacrements")}
                                                    className="btn-modal btn-modal-emerald"
                                                    style={{
                                                        width: "100%",
                                                        display: "inline-flex",
                                                        alignItems: "center",
                                                        justifyContent: "center",
                                                        gap: 8,
                                                        textDecoration: "none",
                                                    }}
                                                    target="_blank"
                                                >
                                                    <BookOpen size={14} />
                                                    <Sparkles size={14} />
                                                    Gérer dans Sacrements
                                                    <ExternalLink size={14} />
                                                </Link>
                                            ) : (
                                                <>
                                                    <button
                                                        className="btn-modal btn-modal-gold"
                                                        onClick={() =>
                                                            setModal("approve")
                                                        }
                                                    >
                                                        <svg
                                                            width="13"
                                                            height="13"
                                                            fill="none"
                                                            viewBox="0 0 24 24"
                                                            stroke="currentColor"
                                                            strokeWidth="2.5"
                                                        >
                                                            <path
                                                                strokeLinecap="round"
                                                                strokeLinejoin="round"
                                                                d="M5 13l4 4L19 7"
                                                            />
                                                        </svg>
                                                        Valider & transmettre
                                                    </button>
                                                    <button
                                                        className="btn-modal btn-modal-red"
                                                        onClick={() =>
                                                            setModal("refuse")
                                                        }
                                                    >
                                                        <svg
                                                            width="13"
                                                            height="13"
                                                            fill="none"
                                                            viewBox="0 0 24 24"
                                                            stroke="currentColor"
                                                            strokeWidth="2.5"
                                                        >
                                                            <path
                                                                strokeLinecap="round"
                                                                strokeLinejoin="round"
                                                                d="M6 18L18 6M6 6l12 12"
                                                            />
                                                        </svg>
                                                        Refuser
                                                    </button>
                                                </>
                                            )}
                                        </div>
                                    )}
                                    {selected?.details?.ceremonie_statut ===
                                        "CEREMONIE_SOUMISE_AU_CONDUCTEUR" && (
                                        <div className="modal-actions-inline">
                                            <button
                                                className="btn-modal btn-modal-gold"
                                                onClick={() =>
                                                    submitCeremonyDecision(
                                                        "CEREMONIE_TRANSMISE_AU_PASTEUR",
                                                    )
                                                }
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? "Traitement..."
                                                    : "Transmettre au pasteur"}
                                            </button>
                                            <button
                                                className="btn-modal btn-modal-red"
                                                onClick={() =>
                                                    submitCeremonyDecision(
                                                        "CEREMONIE_REFUSEE_PAR_CONDUCTEUR",
                                                    )
                                                }
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? "Traitement..."
                                                    : "Refuser la date"}
                                            </button>
                                        </div>
                                    )}
                                    {[
                                        "TRANSMISE_AU_BUREAU_CONDUCTEUR", "TRANSMISE_AU_PASTEUR", "VALIDEE", "PUBLIEE", "ARCHIVEE",].includes(selected?.statut) && (
                                        <div style={{ marginTop: 16 }}>
                                            <button
                                                style={{
                                                    width: "100%",
                                                    padding: "10px 14px",
                                                    backgroundColor: "#3b82f6",
                                                    color: "#fff",
                                                    border: "none",
                                                    borderRadius: 6,
                                                    fontSize: 13,
                                                    fontWeight: 600,
                                                    cursor: "pointer",
                                                    display: "flex",
                                                    alignItems: "center",
                                                    justifyContent: "center",
                                                    gap: 8,
                                                    transition:
                                                        "background 0.2s",
                                                }}
                                                onMouseEnter={(e) =>
                                                    (e.target.style.backgroundColor =
                                                        "#2563eb")
                                                }
                                                onMouseLeave={(e) =>
                                                    (e.target.style.backgroundColor =
                                                        "#3b82f6")
                                                }
                                                onClick={() => {
                                                    window.open(
                                                        withBasePath(
                                                            "",
                                                            `/conducteur/liturgie/${selected.id}/fiche?preview=1`,
                                                        ),
                                                        "_blank",
                                                    );
                                                }}
                                            >
                                                <svg
                                                    width="13"
                                                    height="13"
                                                    fill="none"
                                                    viewBox="0 0 24 24"
                                                    stroke="currentColor"
                                                    strokeWidth="2"
                                                >
                                                    <path
                                                        strokeLinecap="round"
                                                        strokeLinejoin="round"
                                                        d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                                    />
                                                </svg>
                                                Voir la fiche
                                            </button>
                                        </div>
                                    )}
                                </>
                            )}
                            {modal === "ceremony" && selected && (
                                <div className="ceremony-tab">
                                    {/* En-tête explicite : référence du dossier et
                                        couple concerné, avec le statut de la date. */}
                                    <div className="ceremony-headline">
                                        <div className="ceremony-headline-main">
                                            <span className="ceremony-ref">
                                                {selected?.reference ||
                                                    "Référence indisponible"}
                                            </span>
                                            <span className="ceremony-couple">
                                                {[
                                                    selected?.membre?.prenom,
                                                    selected?.membre?.nom,
                                                ]
                                                    .filter(Boolean)
                                                    .join(" ") ||
                                                    "Membre concerné"}
                                                {ceremonyConjointName(
                                                    selected,
                                                ) && (
                                                    <>
                                                        {" "}
                                                        avec{" "}
                                                        {ceremonyConjointName(
                                                            selected,
                                                        )}
                                                    </>
                                                )}
                                            </span>
                                        </div>
                                        <span
                                            className={`badge ${
                                                String(
                                                    selected?.details
                                                        ?.ceremonie_statut ||
                                                        "",
                                                ).includes("REFUSEE")
                                                    ? "badge-refuse"
                                                    : "badge-valide"
                                            }`}
                                        >
                                            <span className="badge-dot" />
                                            {ceremonyStatusLabel(
                                                selected?.details
                                                    ?.ceremonie_statut,
                                            )}
                                        </span>
                                    </div>

                                    {/* Grille d'informations structurée : date avec
                                        heure, créneau, lieu et témoins. */}
                                    <div className="ceremony-summary">
                                        <div>
                                            <strong>Date souhaitée</strong>
                                            <span className="modal-detail-val">
                                                {formatDateTime(
                                                    selected?.date_souhaitee ||
                                                        selected?.details
                                                            ?.date_souhaitee,
                                                )}
                                            </span>
                                        </div>
                                        <div>
                                            <strong>Créneau</strong>
                                            <span className="modal-detail-val">
                                                {ceremonyCreneauLabel(
                                                    selected?.details
                                                        ?.ceremonie_creneau,
                                                )}
                                            </span>
                                        </div>
                                        <div>
                                            <strong>Lieu</strong>
                                            <span className="modal-detail-val">
                                                {selected?.details
                                                    ?.lieu_ceremonie || "—"}
                                            </span>
                                        </div>
                                        <div>
                                            <strong>Témoins</strong>
                                            <span className="modal-detail-val">
                                                {selected?.details?.temoins ||
                                                    "—"}
                                            </span>
                                        </div>
                                    </div>
                                    {selected?.details
                                        ?.ceremonie_commentaire_conducteur && (
                                        <div className="modal-detail-row">
                                            <span className="modal-detail-key">
                                                Commentaire conducteur
                                            </span>
                                            <span className="modal-detail-val">
                                                {
                                                    selected?.details
                                                        ?.ceremonie_commentaire_conducteur
                                                }
                                            </span>
                                        </div>
                                    )}
                                    {selected?.details
                                        ?.ceremonie_commentaire_pasteur && (
                                        <div className="modal-detail-row">
                                            <span className="modal-detail-key">
                                                Commentaire pasteur
                                            </span>
                                            <span className="modal-detail-val">
                                                {
                                                    selected?.details
                                                        ?.ceremonie_commentaire_pasteur
                                                }
                                            </span>
                                        </div>
                                    )}
                                    {selected?.details
                                        ?.ceremonie_soumise_at && (
                                        <div className="modal-detail-row">
                                            <span className="modal-detail-key">
                                                Soumise le
                                            </span>
                                            <span className="modal-detail-val">
                                                {formatDateTime(
                                                    selected?.details
                                                        ?.ceremonie_soumise_at,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                    {selected?.details
                                        ?.ceremonie_transmise_pasteur_at && (
                                        <div className="modal-detail-row">
                                            <span className="modal-detail-key">
                                                Transmise au pasteur
                                            </span>
                                            <span className="modal-detail-val">
                                                {formatDateTime(
                                                    selected?.details
                                                        ?.ceremonie_transmise_pasteur_at,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                    {selected?.details
                                        ?.ceremonie_validee_pasteur_at && (
                                        <div className="modal-detail-row">
                                            <span className="modal-detail-key">
                                                Validée par le pasteur
                                            </span>
                                            <span className="modal-detail-val">
                                                {formatDateTime(
                                                    selected?.details
                                                        ?.ceremonie_validee_pasteur_at,
                                                )}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            )}
                            {modal === "ceremony" &&
                                ["VALIDEE", "PUBLIEE"].includes(
                                    selected?.statut,
                                ) && (
                                    <div style={{ marginTop: 16 }}>
                                        <button
                                            style={{
                                                width: "100%",
                                                padding: "10px 14px",
                                                backgroundColor: "#3b82f6",
                                                color: "#fff",
                                                border: "none",
                                                borderRadius: 6,
                                                fontSize: 13,
                                                fontWeight: 600,
                                                cursor: "pointer",
                                                display: "flex",
                                                alignItems: "center",
                                                justifyContent: "center",
                                                gap: 8,
                                                transition: "background 0.2s",
                                            }}
                                            onMouseEnter={(e) =>
                                                (e.target.style.backgroundColor =
                                                    "#2563eb")
                                            }
                                            onMouseLeave={(e) =>
                                                (e.target.style.backgroundColor =
                                                    "#3b82f6")
                                            }
                                            onClick={() => {
                                                window.open(
                                                    withBasePath(
                                                        "",
                                                        `/conducteur/liturgie/${selected.id}/fiche?preview=1`,
                                                    ),
                                                    "_blank",
                                                );
                                            }}
                                        >
                                            <svg
                                                width="13"
                                                height="13"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                                />
                                            </svg>
                                            Voir la fiche
                                        </button>
                                    </div>
                                )}
                            {modal === "ceremony" &&
                                selected?.details?.ceremonie_statut ===
                                    "CEREMONIE_SOUMISE_AU_CONDUCTEUR" && (
                                    <>
                                        {/* Motif obligatoire pour « Refuser la date » :
                                            submitCeremonyDecision bloque un refus sans
                                            commentaire — le champ doit donc être visible
                                            avant les boutons de décision. */}
                                        <div className="ceremony-refus-motif">
                                            <label className="modal-label">
                                                Motif du refus{" "}
                                                <span className="modal-optional">
                                                    (obligatoire en cas de refus)
                                                </span>
                                            </label>
                                            <textarea
                                                className="modal-textarea"
                                                value={commentaire}
                                                onChange={(e) =>
                                                    setCommentaire(e.target.value)
                                                }
                                                placeholder="Expliquez pourquoi la date choisie doit être revue…"
                                            />
                                        </div>
                                        {/* Boutons d'action équilibrés : même largeur
                                            minimale, retour à la ligne sur mobile. */}
                                        <div className="ceremony-actions">
                                            <button
                                                className="btn-modal btn-modal-gold"
                                                onClick={() =>
                                                    submitCeremonyDecision(
                                                        "CEREMONIE_TRANSMISE_AU_PASTEUR",
                                                    )
                                                }
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? "Traitement..."
                                                    : "Valider et transmettre au pasteur"}
                                            </button>
                                            <button
                                                className="btn-modal btn-modal-red"
                                                onClick={() =>
                                                    submitCeremonyDecision(
                                                        "CEREMONIE_REFUSEE_PAR_CONDUCTEUR",
                                                    )
                                                }
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? "Traitement..."
                                                    : "Refuser la date"}
                                            </button>
                                        </div>
                                    </>
                                )}
                            {modal === "approve" && (
                                <div className="modal-field">
                                    <label className="modal-label">
                                        Commentaire pour le Pasteur{" "}
                                        <span className="modal-optional">
                                            (optionnel)
                                        </span>
                                    </label>
                                    <textarea
                                        className="modal-textarea"
                                        value={commentaire}
                                        onChange={(e) =>
                                            setCommentaire(e.target.value)
                                        }
                                        placeholder="Ajoutez un commentaire ou des précisions pour le pasteur…"
                                    />
                                </div>
                            )}
                            {modal === "refuse" && (
                                <div className="modal-field">
                                    <label className="modal-label">
                                        Motif du refus{" "}
                                        <span className="modal-required">
                                            *
                                        </span>
                                    </label>
                                    <textarea
                                        className="modal-textarea"
                                        value={commentaire}
                                        onChange={(e) =>
                                            setCommentaire(e.target.value)
                                        }
                                        placeholder="Expliquez la raison du refus (champ obligatoire)…"
                                    />
                                </div>
                            )}
                            {modal === "create" && (
                                <div className="acte-form-root">
                                    <div className="acte-form">
                                        <Field label="Type d'acte" required>
                                            <select
                                                className="modal-input"
                                                value={createForm.type_acte}
                                                onChange={(e) =>
                                                    setCreateForm((f) => ({
                                                        ...f,
                                                        type_acte:
                                                            e.target.value,
                                                        details: {},
                                                    }))
                                                }
                                            >
                                                <option value="">
                                                    — Sélectionner —
                                                </option>
                                                {ACTE_TYPES.map((type) => (
                                                    <option
                                                        key={type.value}
                                                        value={type.value}
                                                    >
                                                        {type.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label="Membre concerné" required>
                                            <Select2Single
                                                name="create_membre_id"
                                                value={createForm.membre_id}
                                                onChange={(e) =>
                                                    setCreateForm((f) => ({
                                                        ...f,
                                                        membre_id:
                                                            e.target.value,
                                                    }))
                                                }
                                                options={familyMembers.map((member) => ({
                                                    value: member.id,
                                                    label: `${member.prenom} ${member.nom}`,
                                                }))}
                                                placeholder="— Sélectionner un membre —"
                                                isClearable={false}
                                            />
                                        </Field>
                                        <Field label="Date souhaitée" required>
                                            <input
                                                className="modal-input"
                                                type="date"
                                                min={new Date().toISOString().split('T')[0]}
                                                value={
                                                    createForm.date_souhaitee
                                                }
                                                onChange={(e) =>
                                                    setCreateForm((f) => ({
                                                        ...f,
                                                        date_souhaitee:
                                                            e.target.value,
                                                    }))
                                                }
                                            />
                                        </Field>
                                        <Field label="Note pour le pasteur">
                                            <textarea
                                                className="modal-textarea"
                                                rows={3}
                                                placeholder="Ajoutez un contexte ou des précisions..."
                                                value={createForm.message}
                                                onChange={(e) =>
                                                    setCreateForm((f) => ({
                                                        ...f,
                                                        message: e.target.value,
                                                    }))
                                                }
                                            />
                                        </Field>
                                        {requiredActeFields.length > 0 && (
                                            <>
                                                {requiredActeFields.map(
                                                    (field) => (
                                                        <Field
                                                            key={field}
                                                            label={
                                                                ACTE_DETAIL_LABELS[
                                                                    field
                                                                ] || field
                                                            }
                                                            required
                                                        >
                                                            <input
                                                                className="modal-input"
                                                                type={
                                                                    ACTE_DETAIL_INPUT_TYPES[
                                                                        field
                                                                    ] || "text"
                                                                }
                                                                value={
                                                                    createForm
                                                                        .details?.[
                                                                        field
                                                                    ] || ""
                                                                }
                                                                onChange={(e) =>
                                                                    setCreateForm(
                                                                        (
                                                                            f,
                                                                        ) => ({
                                                                            ...f,
                                                                            details:
                                                                                {
                                                                                    ...(f.details ||
                                                                                        {}),
                                                                                    [field]:
                                                                                        e
                                                                                            .target
                                                                                            .value,
                                                                                },
                                                                        }),
                                                                    )
                                                                }
                                                            />
                                                        </Field>
                                                    ),
                                                )}
                                            </>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>
                        <div className="modal-foot">
                            <button
                                className="btn-modal btn-modal-ghost"
                                onClick={closeModal}
                            >
                                Annuler
                            </button>

                            {modal === "approve" && (
                                <button
                                    className="btn-modal btn-modal-gold"
                                    disabled={processing}
                                    onClick={() =>
                                        submitTransition("TRANSMISE_AU_BUREAU_CONDUCTEUR")
                                    }
                                >
                                    <svg
                                        width="13"
                                        height="13"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                    >
                                        <path
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"
                                        />
                                    </svg>
                                    {processing
                                        ? "Transmission..."
                                        : "Transmettre au Bureau des conducteurs"}
                                </button>
                            )}
                            {modal === "refuse" && (
                                <button
                                    className="btn-modal btn-modal-red"
                                    disabled={processing}
                                    onClick={() =>
                                        submitTransition(
                                            "REFUSEE_PAR_CONDUCTEUR",
                                        )
                                    }
                                >
                                    {processing
                                        ? "Traitement..."
                                        : "Confirmer le refus"}
                                </button>
                            )}

                            {modal === "create" && (
                                <button
                                    className="btn-modal btn-msubmit acte-submit"
                                    disabled={acteProcessing}
                                    onClick={submitActe}
                                >
                                    {acteProcessing ? (
                                        <>
                                            <svg
                                                width="13"
                                                height="13"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2"
                                                className="spin"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"
                                                />
                                            </svg>{" "}
                                            Création...
                                        </>
                                    ) : (
                                        <>+ Créer l'acte</>
                                    )}
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* ══════════ MODAL ÉDITION PROGRAMME D'OBSÈQUES ══════════ */}
            {programmeEdit && (
                <div
                    className="modal-overlay open"
                    onClick={() => !programmeBusy && setProgrammeEdit(null)}
                >
                    <div className="modal" onClick={(e) => e.stopPropagation()}>
                        <div className="modal-head">
                            <div>
                                <div className="modal-title">Programme d'obsèques</div>
                                <div className="modal-sub">
                                    {programmeEdit.membre?.prenom} {programmeEdit.membre?.nom}
                                </div>
                            </div>
                            <button
                                type="button"
                                className="modal-close"
                                onClick={() => !programmeBusy && setProgrammeEdit(null)}
                            >
                                ×
                            </button>
                        </div>
                        <div className="modal-body" style={{ padding: 20 }}>
                            <ProgrammeObsequesEditor
                                value={programmeEditRows}
                                onChange={setProgrammeEditRows}
                                errors={programmeEditErrors}
                            />
                        </div>
                        <div className="modal-foot">
                            <button
                                className="btn-modal btn-modal-ghost"
                                onClick={() => !programmeBusy && setProgrammeEdit(null)}
                            >
                                Annuler
                            </button>
                            <button
                                className="btn-modal btn-modal-gold"
                                disabled={programmeBusy}
                                onClick={submitProgrammeEdit}
                            >
                                {programmeBusy ? "Enregistrement..." : "Enregistrer le programme"}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* L'ancien assistant de création « Prières & annonces » (3 étapes) a été supprimé : les annonces paroissiales se créent désormais via la modale unifiée, et les prières via les formulaires dédiés de la page. */}

            {annonceModal && selectedAnnonce && (
                <div className="modal-overlay open" onClick={closeAnnonceModal}>
                    <div
                        className="modal modal-ann"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="modal-head">
                            <div className="modal-head-left">
                                <div
                                    className={`modal-head-icon ${annonceModal === "refuse" ? "red" : "violet"}`}
                                >
                                    {annonceModal === "detail" && (
                                        <span style={{ fontSize: 20 }}>
                                            {(() => {
                                                const t = ANNONCE_TYPES.find(
                                                    (x) =>
                                                        x.value ===
                                                        (selectedAnnonce.type_annonce || selectedAnnonce.type_acte),
                                                );
                                                return t ? <t.icon size={20} /> : <Megaphone size={20} />;
                                            })()}
                                        </span>
                                    )}
                                    {annonceModal === "approve" && (
                                        <svg
                                            width="16"
                                            height="16"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            strokeWidth="2.5"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"
                                            />
                                        </svg>
                                    )}
                                    {annonceModal === "refuse" && (
                                        <svg
                                            width="16"
                                            height="16"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            strokeWidth="2.5"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M6 18L18 6M6 6l12 12"
                                            />
                                        </svg>
                                    )}
                                </div>
                                <div>
                                    <div className="modal-title">
                                        {annonceModal === "detail"
                                            ? "Détail de l'annonce"
                                            : annonceModal === "approve"
                                              ? "Transmettre au Bureau des conducteurs"
                                              : "Refuser l'annonce"}
                                    </div>
                                    <div
                                        style={{
                                            fontSize: 12,
                                            fontWeight: 600,
                                            color: "#64748b",
                                            marginTop: 2,
                                        }}
                                    >
                                        Type :{" "}
                                        {ANNONCE_TYPES.find(
                                            (t) =>
                                                t.value ===
                                                (selectedAnnonce.type_annonce || selectedAnnonce.type_acte),
                                        )?.label ||
                                            selectedAnnonce.type_annonce ||
                                            selectedAnnonce.type_acte}
                                    </div>
                                </div>
                            </div>
                            <button
                                className="modal-close"
                                onClick={closeAnnonceModal}
                            >
                                <svg
                                    width="14"
                                    height="14"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                    stroke="currentColor"
                                    strokeWidth="2.5"
                                >
                                    <path
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                        <div className="modal-body">
                            {/* Informations principales */}
                            <div className="ann-modal-preview">
                                <div className="modal-info-row">
                                    <span className="modal-info-key">
                                        Type d'annonce
                                    </span>
                                    <span className="modal-info-val">
                                        {(() => {
                                            const t = ANNONCE_TYPES.find(
                                                (x) =>
                                                    x.value ===
                                                    (selectedAnnonce.type_annonce || selectedAnnonce.type_acte),
                                            );
                                            return t ? <> <t.icon size={14} /> {t.label} </> : <> <Megaphone size={14} /> Annonce </>;
                                        })()}
                                    </span>
                                </div>

                                {(selectedAnnonce.createur?.prenom ||
                                    selectedAnnonce.createur?.nom) && (
                                    <div className="modal-info-row">
                                        <span className="modal-info-key">
                                            Créée par
                                        </span>
                                        <span className="modal-info-val">
                                            {[
                                                selectedAnnonce.createur
                                                    ?.prenom,
                                                selectedAnnonce.createur?.nom,
                                            ]
                                                .filter(Boolean)
                                                .join(" ")}
                                        </span>
                                    </div>
                                )}

                                {selectedAnnonce.nom_concerne && (
                                    <div className="modal-info-row">
                                        <span className="modal-info-key">
                                            Concerné(e)
                                        </span>
                                        <span className="modal-info-val">
                                            {selectedAnnonce.nom_concerne}
                                        </span>
                                    </div>
                                )}

                                {selectedAnnonce.classe?.nom && (
                                    <div className="modal-info-row">
                                        <span className="modal-info-key">
                                            Classe
                                        </span>
                                        <span className="modal-info-val">
                                            <Home size={14} /> {selectedAnnonce.classe.nom}
                                        </span>
                                    </div>
                                )}

                                <div className="modal-info-row">
                                    <span className="modal-info-key">
                                        Statut
                                    </span>
                                    <span
                                        className="modal-info-val"
                                        style={{
                                            fontWeight: 700,
                                            color:
                                                selectedAnnonce.statut ===
                                                "SOUMISE"
                                                    ? "#7c3aed"
                                                    : selectedAnnonce.statut ===
                                                        "TRANSMISE_AU_PASTEUR"
                                                      ? "#2563eb"
                                                      : [
                                                              "VALIDEE",
                                                              "PUBLIEE",
                                                          ].includes(
                                                              selectedAnnonce.statut,
                                                          )
                                                        ? "#16a34a"
                                                        : "#dc2626",
                                        }}
                                    >
                                        {prettyStatut(selectedAnnonce.statut)}
                                    </span>
                                </div>

                                <div className="modal-info-row">
                                    <span className="modal-info-key">
                                        Soumise le
                                    </span>
                                    <span className="modal-info-val">
                                        {formatDateTime(
                                            selectedAnnonce.created_at,
                                        )}
                                    </span>
                                </div>

                                {selectedAnnonce.date_annonce && (
                                    <div className="modal-info-row">
                                        <span className="modal-info-key">
                                            Date événement
                                        </span>
                                        <span className="modal-info-val">
                                            {formatDate(
                                                selectedAnnonce.date_annonce,
                                            )}
                                        </span>
                                    </div>
                                )}

                                {selectedAnnonce.updated_at &&
                                    selectedAnnonce.updated_at !==
                                        selectedAnnonce.created_at && (
                                        <div className="modal-info-row no-border">
                                            <span className="modal-info-key">
                                                Dernière modif.
                                            </span>
                                            <span className="modal-info-val">
                                                {formatDateTime(
                                                    selectedAnnonce.updated_at,
                                                )}
                                            </span>
                                        </div>
                                    )}
                            </div>

                            {/* Message */}
                            <div style={{ margin: "18px 0 8px" }}>
                                <label className="modal-label">
                                    Message de l'annonce
                                </label>
                            </div>
                            <div className="ann-modal-msg">
                                {selectedAnnonce.message ||
                                    selectedAnnonce.details?.contenu ||
                                    "Aucun message"}
                            </div>

                            {/* Circuit de validation */}
                            {selectedAnnonce.statut === "SOUMISE" && (
                                <div
                                    style={{
                                        marginTop: 16,
                                        padding: "12px 14px",
                                        background: "rgba(124,58,237,.05)",
                                        border: "1px solid rgba(124,58,237,.15)",
                                        borderRadius: 8,
                                        fontSize: 12,
                                        color: "#7c3aed",
                                        display: "flex",
                                        alignItems: "center",
                                        gap: 8,
                                    }}
                                >
                                    <svg
                                        width="14"
                                        height="14"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                    >
                                        <path
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                                        />
                                    </svg>
                                    <span>
                                        Circuit : <strong>Conducteur</strong> →{" "}
                                        <strong>Bureau des conducteurs</strong> →{" "}
                                        <strong>Pasteur</strong> →{" "}
                                        <strong>Publication</strong>
                                    </span>
                                </div>
                            )}

                            {selectedAnnonce.statut ===
                                "TRANSMISE_AU_PASTEUR" && (
                                <div
                                    style={{
                                        marginTop: 16,
                                        padding: "12px 14px",
                                        background: "rgba(37,99,235,.05)",
                                        border: "1px solid rgba(37,99,235,.15)",
                                        borderRadius: 8,
                                        fontSize: 12,
                                        color: "#2563eb",
                                        display: "flex",
                                        alignItems: "center",
                                        gap: 8,
                                    }}
                                >
                                    <svg
                                        width="14"
                                        height="14"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                    >
                                        <path
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"
                                        />
                                    </svg>
                                    <span>
                                        En attente de validation par le{" "}
                                        <strong>Pasteur</strong>
                                    </span>
                                </div>
                            )}

                            {/* Bouton télécharger fiche dès transmission au Bureau des conducteurs */}
                            {[
                                "TRANSMISE_AU_BUREAU_CONDUCTEUR",
                                "TRANSMISE_AU_PASTEUR",
                                "VALIDEE",
                                "PUBLIEE",
                                "ARCHIVEE",
                            ].includes(selectedAnnonce.statut) && (
                                <div style={{ marginTop: 16 }}>
                                    <button
                                        style={{
                                            width: "100%",
                                            padding: "10px 14px",
                                            backgroundColor: "#3b82f6",
                                            color: "#fff",
                                            border: "none",
                                            borderRadius: 6,
                                            fontSize: 13,
                                            fontWeight: 600,
                                            cursor: "pointer",
                                            display: "flex",
                                            alignItems: "center",
                                            justifyContent: "center",
                                            gap: 8,
                                            transition: "background 0.2s",
                                        }}
                                        onMouseEnter={(e) =>
                                            (e.target.style.backgroundColor =
                                                "#2563eb")
                                        }
                                        onMouseLeave={(e) =>
                                            (e.target.style.backgroundColor =
                                                "#3b82f6")
                                        }
                                        onClick={() => {
                                            window.location.href = withBasePath("", `/conducteur/annonces/${selectedAnnonce.id}/fiche`);
                                        }}
                                    >
                                        <svg
                                            width="13"
                                            height="13"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            strokeWidth="2"
                                        >
                                            <path
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                            />
                                        </svg>
                                        Télécharger la fiche
                                    </button>
                                </div>
                            )}

                            {["VALIDEE", "PUBLIEE"].includes(
                                selectedAnnonce.statut,
                            ) && (
                                <div
                                    style={{
                                        marginTop: 16,
                                        padding: "12px 14px",
                                        background: "rgba(22,163,74,.05)",
                                        border: "1px solid rgba(22,163,74,.15)",
                                        borderRadius: 8,
                                        fontSize: 12,
                                        color: "#16a34a",
                                        display: "flex",
                                        alignItems: "center",
                                        gap: 8,
                                        fontWeight: 600,
                                    }}
                                >
                                    <svg
                                        width="14"
                                        height="14"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        strokeWidth="2.5"
                                    >
                                        <path
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                                        />
                                    </svg>
                                    <span>Demande de prière validée et publiée</span>
                                </div>
                            )}

                            {(() => {
                                const refusalInfo = getRefusalInfo(selectedAnnonce);
                                if (!refusalInfo.isRefused || !refusalInfo.motif) return null;
                                return (
                                    <div
                                        style={{
                                            marginTop: 16,
                                            padding: "12px 14px",
                                            background: "rgba(220,38,38,.05)",
                                            border: "1px solid rgba(220,38,38,.15)",
                                            borderLeft: "3px solid #dc2626",
                                            borderRadius: 8,
                                            fontSize: 12.5,
                                            color: "#dc2626",
                                        }}
                                    >
                                        <div
                                            style={{
                                                fontWeight: 700,
                                                marginBottom: 6,
                                            }}
                                        >
                                            Motif du refus :
                                        </div>
                                        <div style={{ color: "#991b1b" }}>
                                            Par {refusalInfo.refusePar || "inconnu"} : {refusalInfo.motif}
                                        </div>
                                    </div>
                                );
                            })()}

                            {/* Boutons d'action dans le détail */}
                            {annonceModal === "detail" &&
                                selectedAnnonce.statut === "SOUMISE" && (
                                    <div
                                        className="modal-actions-inline"
                                        style={{ marginTop: 18 }}
                                    >
                                        <button
                                            className="btn-modal btn-modal-violet"
                                            onClick={() =>
                                                setAnnonceModal("approve")
                                            }
                                        >
                                            <svg
                                                width="13"
                                                height="13"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2.5"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"
                                                />
                                            </svg>
                                            Transmettre au Bureau des
                                            conducteurs
                                        </button>
                                        <button
                                            className="btn-modal btn-modal-red"
                                            onClick={() =>
                                                setAnnonceModal("refuse")
                                            }
                                        >
                                            <svg
                                                width="13"
                                                height="13"
                                                fill="none"
                                                viewBox="0 0 24 24"
                                                stroke="currentColor"
                                                strokeWidth="2.5"
                                            >
                                                <path
                                                    strokeLinecap="round"
                                                    strokeLinejoin="round"
                                                    d="M6 18L18 6M6 6l12 12"
                                                />
                                            </svg>
                                            Refuser
                                        </button>
                                    </div>
                                )}

                            {/* Formulaires commentaire */}
                            {annonceModal === "approve" && (
                                <div
                                    className="modal-field"
                                    style={{ marginTop: 16 }}
                                >
                                    <label className="modal-label">
                                        Commentaire pour le pasteur{" "}
                                        <span className="modal-optional">
                                            (optionnel)
                                        </span>
                                    </label>
                                    <textarea
                                        className="modal-textarea"
                                        value={annonceComment}
                                        onChange={(e) =>
                                            setAnnonceComment(e.target.value)
                                        }
                                        placeholder="Ajoutez une remarque ou un contexte pour le pasteur…"
                                    />
                                </div>
                            )}
                            {annonceModal === "refuse" && (
                                <div
                                    className="modal-field"
                                    style={{ marginTop: 16 }}
                                >
                                    <label className="modal-label">
                                        Motif du refus{" "}
                                        <span className="modal-required">
                                            *
                                        </span>
                                    </label>
                                    <textarea
                                        className="modal-textarea"
                                        value={annonceComment}
                                        onChange={(e) =>
                                            setAnnonceComment(e.target.value)
                                        }
                                        placeholder="Expliquez pourquoi cette annonce est refusée…"
                                    />
                                </div>
                            )}
                        </div>
                        <div className="modal-foot">
                            <button
                                className="btn-modal btn-modal-ghost"
                                onClick={closeAnnonceModal}
                            >
                                Fermer
                            </button>
                            {annonceModal === "approve" && (
                                <button
                                    className="btn-modal btn-modal-violet"
                                    disabled={annonceProcessing}
                                    onClick={() =>
                                        submitAnnonceTransition(
                                            "TRANSMISE_AU_BUREAU_CONDUCTEUR",
                                        )
                                    }
                                >
                                    <svg
                                        width="13"
                                        height="13"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                        strokeWidth="2"
                                    >
                                        <path
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                            d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"
                                        />
                                    </svg>
                                    {annonceProcessing
                                        ? "Envoi..."
                                        : "Transmettre au Bureau"}
                                </button>
                            )}
                            {annonceModal === "refuse" && (
                                <button
                                    className="btn-modal btn-modal-red"
                                    disabled={annonceProcessing}
                                    onClick={() =>
                                        submitAnnonceTransition(
                                            "REFUSEE_PAR_CONDUCTEUR",
                                        )
                                    }
                                >
                                    {annonceProcessing
                                        ? "Traitement..."
                                        : "Confirmer le refus"}
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            )}

            {/* ══════════ DÉTAIL D'UNE ANNONCE PAROISSIALE (onglet « Annonces ») ══════════
                Modale partagée avec Membre/Responsable Famille, sans stepline :
                statuts regroupés (En attente / Publiée / Refusée / Archivée). */}
            {annonceDetail && (
                <AnnonceDetailsModal
                    annonce={annonceDetail}
                    onClose={() => setAnnonceDetail(null)}
                    ficheUrl={
                        ["VALIDEE", "PUBLIEE", "ARCHIVEE", "CELEBRE", "TERMINE"].includes(annonceDetail.statut)
                            ? withBasePath("", `/conducteur/annonces/${annonceDetail.id}/fiche`)
                            : null
                    }
                />
            )}

            {/* TOAST */}
            {toast && <div className="toast">{toast}</div>}
        </div>
    );
}

/* ════════ HELPERS ════════ */
function prettyType(type) {
    const m = {
        bapteme: "Baptême",
        mariage: "Mariage",
        premiere_communion: "Première Communion",
        bapteme_premiere_communion: "Baptême + Première Communion",
        confirmation: "Confirmation",
        naissance: "Naissance",
        deces: "Décès",
        // Prières et annonces — affichées dans les statistiques consolidées.
        priere: "Prière d'intercession",
        grace: "Action de grâce",
        generale: "Prière générale",
        felicitations: "Félicitations",
        annonce: "Flash Info",
        annonce_liturgique: "Annonce liturgique",
    };
    return m[type] || type || "Acte";
}
function getActeStatus(acte) {
    if (!acte) return null;
    // Pour les cérémonies de mariage, on garde le statut de cérémonie
    if (acte.type_acte === 'mariage' && acte.details?.ceremonie_statut) {
        return acte.details.ceremonie_statut;
    }
    // Pour les sacrements, on retourne le statut business (sera utilisé avec getDossierStageLabel)
    return acte.statut;
}

function getActeBadgeClass(acte) {
    // Pour les cérémonies de mariage
    if (acte.type_acte === 'mariage' && acte.details?.ceremonie_statut) {
        const status = acte.details.ceremonie_statut;
        if (isPendingStatus(status)) return "badge-soumise";
        if (isValidatedStatus(status)) return "badge-valide";
        if (isRejectedStatus(status)) return "badge-refuse";
        return "badge-transmis";
    }
    // Pour les sacrements, on utilise le badge basé sur le statut business
    const status = acte.statut;
    if (isPendingStatus(status)) return "badge-soumise";
    if (isValidatedStatus(status)) return "badge-valide";
    if (isRejectedStatus(status)) return "badge-refuse";
    return "badge-transmis";
}

function prettyStatut(acteOrStatus) {
    // Si c'est un objet acte (pour les sacrements), utiliser getDossierStageLabel
    if (acteOrStatus && typeof acteOrStatus === 'object' && acteOrStatus.id) {
        // C'est un dossier sacrement
        return getDossierStageLabel(acteOrStatus);
    }
    // Sinon c'est un statut string (pour les cérémonies ou annonces)
    const s = acteOrStatus;
    const m = {
        SOUMISE: "Soumise",
        TRANSMISE_AU_BUREAU_CONDUCTEUR: "Transmise au Bureau",
        TRANSMISE_AU_PASTEUR: "Transmise au pasteur",
        EN_ATTENTE_CONDUCTEUR: "En attente du conducteur",
        CEREMONIE_SOUMISE_AU_CONDUCTEUR: "Date soumise au conducteur",
        CEREMONIE_TRANSMISE_AU_PASTEUR: "Date transmise au pasteur",
        CEREMONIE_VALIDEE_PAR_PASTEUR: "Date acceptée",
        VALIDEE: "Validée",
        PUBLIEE: "Publiée",
        ARCHIVEE: "Archivée",
        REFUSEE_PAR_BUREAU_CONDUCTEUR: "Refusée par le Bureau",
        REFUSEE_PAR_CONDUCTEUR: "Date refusée par conducteur",
        CEREMONIE_REFUSEE_PAR_CONDUCTEUR: "Date refusée",
        REFUSEE_PAR_PASTEUR: "Refusée par pasteur",
        CEREMONIE_REFUSEE_PAR_PASTEUR: "Date refusée",
    };
    return m[s] || s;
}
function ceremonyStatusLabel(status) {
    const labels = {
        CEREMONIE_SOUMISE_AU_CONDUCTEUR: "Date soumise au conducteur",
        CEREMONIE_TRANSMISE_AU_PASTEUR: "Date transmise au pasteur",
        CEREMONIE_VALIDEE_PAR_PASTEUR: "Date validée",
        CEREMONIE_REFUSEE_PAR_CONDUCTEUR: "Date refusée",
        CEREMONIE_REFUSEE_PAR_PASTEUR: "Date refusée",
    };
    return labels[status] || "Date proposée";
}

// Créneau de cérémonie : libellés lisibles plutôt que les codes bruts
// stockés dans details.ceremonie_creneau (exigence « zéro code technique »).
function ceremonyCreneauLabel(value) {
    if (value === "matin") return "Matin (09h – 10h)";
    if (value === "apres_midi") return "Après-midi (15h – 16h)";
    return value || "—";
}

// Nom du conjoint(e) du futur époux, quel que soit le jeu de champs rempli
// dans details (conjoint_prenom/nom, epoux_prenom/nom, conjoint_1/2).
function ceremonyConjointName(acte) {
    const d = acte?.details || {};
    return (
        [d.conjoint_prenom, d.conjoint_nom].filter(Boolean).join(" ") ||
        [d.epoux_prenom, d.epoux_nom].filter(Boolean).join(" ") ||
        [d.conjoint_1, d.conjoint_2].filter(Boolean).join(" ") ||
        ""
    );
}
function tone(type) {
    const m = {
        bapteme: "blue",
        mariage: "red",
        premiere_communion: "gold",
        bapteme_premiere_communion: "blue",
        confirmation: "blue",
        naissance: "green",
        deces: "orange",
        // Prières et annonces (statistiques consolidées).
        priere: "gold",
        grace: "gold",
        generale: "gold",
        felicitations: "green",
        annonce: "orange",
        annonce_liturgique: "green",
    };
    return m[type] || "blue";
}
function IconEmoji({ type, size = 18 }) {
    const icons = {
        bapteme: Droplet,
        mariage: Heart,
        premiere_communion: Wheat,
        bapteme_premiere_communion: Droplet,
        confirmation: Cross,
        naissance: Baby,
        deces: Flame,
        // Prières et annonces (statistiques consolidées).
        priere: Heart,
        grace: Heart,
        generale: Heart,
        felicitations: Heart,
    };
    const Icon = icons[type] || FileText;
    return <Icon size={size} />;
}
function dot(status) {
    if (
        [
            "VALIDEE",
            "PUBLIEE",
            "ARCHIVEE",
            "CEREMONIE_VALIDEE_PAR_PASTEUR",
        ].includes(status)
    )
        return "green";
    if (
        String(status).startsWith("REFUSEE") ||
        String(status).startsWith("CEREMONIE_REFUSEE")
    )
        return "red";
    return "gold";
}
function formatDate(value) {
    if (!value) return "—";
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleDateString("fr-FR");
}

function formatDateTime(value) {
    if (!value) return "—";
    const d = new Date(value);
    if (Number.isNaN(d.getTime())) return value;
    // Format conventionnel de l'application : jj/mm/aaaa HH:mm.
    const date = d.toLocaleDateString("fr-FR");
    const time = d.toLocaleTimeString("fr-FR", {
        hour: "2-digit",
        minute: "2-digit",
    });
    return `${date} ${time}`;
}

function Field({ label, required, children }) {
    return (
        <div className="modal-field">
            <label className="modal-label">
                {label}
                {required && <span className="modal-required"> *</span>}
            </label>
            {children}
        </div>
    );
}

/* ════════ STYLES ════════ */
const styles = `
@import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap');
*{box-sizing:border-box}
.fiche-blue-btn {
    background: #2563eb;
    color: #fff;
    border: none;
    border-radius: 6px;
    padding: 4px 12px;
    font-size: 13px;
    margin-left: 8px;
    transition: background 0.2s;
    cursor: pointer;
}
.fiche-blue-btn:hover {
    background: #1d4ed8;
}
.conductor-page{
  --grad:linear-gradient(135deg,#6B46C1 0%,#1E40AF 50%,#B6C01A 100%);
  --surface:rgba(255,255,255,0.92);--surface2:rgba(255,255,255,0.75);--surface3:rgba(255,255,255,0.18);
  --border:rgba(255,255,255,0.55);--border2:rgba(255,255,255,0.25);
  --text:#0f172a;--text2:#334155;--text3:#64748b;
  --gold:#B6C01A;--gold-dim:rgba(182,192,26,0.18);--gold-glow:rgba(182,192,26,0.32);
  --green:#16a34a;--green-dim:rgba(22,163,74,0.13);
  --red:#b91c1c;--red-dim:#fef2f2;
  --blue:#1E40AF;--blue-dim:rgba(30,64,175,0.13);
  --orange:#ea580c;--orange-dim:rgba(234,88,12,0.13);
  --violet:#5B3FAF;--violet-dim:rgba(91,63,175,0.13);--violet-glow:rgba(91,63,175,0.28);
  background:var(--grad);color:var(--text);min-height:100vh;
  font-family:'Outfit',system-ui,sans-serif;position:relative;
}
.conductor-page::before{content:"";position:fixed;inset:0;background-image:radial-gradient(circle,rgba(255,255,255,0.1) 1px,transparent 1px);background-size:28px 28px;pointer-events:none;z-index:0;}
.conductor-page::after{content:"";position:fixed;inset:0;background:radial-gradient(ellipse 80% 60% at 0% 0%,rgba(139,92,246,0.12),transparent 50%),radial-gradient(ellipse 60% 40% at 100% 100%,rgba(182,192,26,0.1),transparent 50%);pointer-events:none;z-index:0;}
.main{min-height:100vh;position:relative;z-index:1}
.page-content{padding:28px 38px}

/* ── TOP ── */
.top-actions{display:flex;align-items:center;gap:16px;margin-bottom:24px}
.btn-back{display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:9px;background:var(--surface2);border:1px solid var(--border);color:var(--text2);font-size:12.5px;font-weight:600;text-decoration:none;backdrop-filter:blur(12px);transition:all .2s;}
.btn-back:hover{background:var(--surface);color:var(--text)}
.page-heading{flex:1}.page-title{font-size:22px;font-weight:700;color:white;text-shadow:0 1px 3px rgba(0,0,0,.2);line-height:1.2;}
.btn-create{display:inline-flex;align-items:center;gap:8px;padding:10px 20px;background:var(--gold);color:#1a1a00;border:none;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 4px 14px var(--gold-glow);transition:all .2s;}
.btn-create:hover{transform:translateY(-1px);box-shadow:0 8px 20px var(--gold-glow)}
/* Colonne d'actions de l'en-tête : « Créer un acte » puis, juste en dessous,
   l'accès au module baptême et communion. */
.top-actions-col{display:flex;flex-direction:column;align-items:flex-end;gap:8px;min-width:0}
.btn-sacrements-module{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border:none;border-radius:8px;font-size:12.5px;font-weight:700;text-decoration:none;box-shadow:0 2px 8px rgba(124,58,237,.3);transition:all .2s;max-width:100%;text-align:right}
.btn-sacrements-module:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(124,58,237,.35);color:#fff}

/* ── ALERTS ── */
.alerts-row{display:flex;gap:8px;margin-bottom:22px}
.alert-banner{display:flex;align-items:center;justify-content:space-between;gap:14px;border-radius:10px;padding:13px 18px;color:white;}
.alert-actes{background:var(--red);border:1px solid #b91c1c;border-left:3px solid #7f1d1d;}
.alert-annonces{background:linear-gradient(90deg,#4C1D95,var(--violet));border:1px solid rgba(91,63,175,.6);border-left:3px solid #2D0B80;}
.alert-left{display:flex;align-items:center;gap:12px}
.alert-icon-wrap{width:32px;height:32px;border-radius:8px;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;color:white;flex-shrink:0;}
.alert-text{display:flex;flex-direction:column;gap:2px}.alert-text strong{font-size:13px;font-weight:700}.alert-text span{font-size:11.5px;color:rgba(255,255,255,.85)}
.alert-action{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.35);color:white;font-size:12px;font-weight:700;cursor:pointer;transition:all .2s;white-space:nowrap;}
.alert-action:hover{background:rgba(255,255,255,.28)}

/* ── KPI ── */
.kpi-row{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:24px}
.kpi-card{background:var(--surface);border:1px solid var(--border);border-radius:14px;padding:22px 22px 18px;backdrop-filter:blur(12px);box-shadow:0 8px 32px rgba(0,0,0,.12),0 1px 0 rgba(255,255,255,.6) inset;transition:transform .2s,box-shadow .2s;position:relative;overflow:hidden;}
.kpi-card::before{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(255,255,255,0.5) 0%,rgba(255,255,255,0) 60%);pointer-events:none;}
.kpi-card:hover{transform:translateY(-3px);box-shadow:0 16px 40px rgba(0,0,0,.16)}
.kpi-top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:16px}
.kpi-icon-wrap{width:44px;height:44px;border-radius:12px;display:flex;align-items:center;justify-content:center;border:1px solid rgba(255,255,255,.5);}
.kpi-icon-orange{background:var(--orange-dim);color:var(--orange)}.kpi-icon-gold{background:var(--gold-dim);color:#857400}.kpi-icon-green{background:var(--green-dim);color:var(--green)}.kpi-icon-blue{background:var(--blue-dim);color:var(--blue)}.kpi-icon-violet{background:var(--violet-dim);color:var(--violet)}
.kpi-badge{font-size:10.5px;font-weight:700;padding:3px 9px;border-radius:20px}
.kpi-badge-orange{background:var(--orange-dim);color:var(--orange);border:1px solid rgba(234,88,12,.2)}.kpi-badge-gold{background:var(--gold-dim);color:#857400;border:1px solid rgba(182,192,26,.3)}.kpi-badge-green{background:var(--green-dim);color:var(--green);border:1px solid rgba(22,163,74,.2)}.kpi-badge-blue{background:var(--blue-dim);color:var(--blue);border:1px solid rgba(30,64,175,.2)}.kpi-badge-violet{background:var(--violet-dim);color:var(--violet);border:1px solid rgba(91,63,175,.25)}
.kpi-number{font-size:38px;font-weight:700;line-height:1;color:var(--text);margin-bottom:4px}.kpi-label{font-size:12px;color:var(--text3);font-weight:500;margin-bottom:14px}
.kpi-bar{height:3px;background:rgba(30,41,59,.08);border-radius:10px;overflow:hidden}.kpi-bar-fill{height:100%;border-radius:10px;transition:width .6s ease}
.kpi-bar-orange{background:var(--orange)}.kpi-bar-gold{background:var(--gold)}.kpi-bar-green{background:var(--green)}.kpi-bar-red{background:var(--red)}.kpi-icon-red{background:var(--red-dim);color:var(--red)}.kpi-badge-red{background:var(--red-dim);color:var(--red);border:1px solid rgba(185,28,28,.2)}.kpi-bar-blue{background:var(--blue)}.kpi-bar-violet{background:var(--violet)}

/* ── TABS ── */
.tab-toolbar{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:22px}
/* Responsivité desktop : la barre wrap proprement (width:fit-content + max-width:100%),
   chaque onglet garde sa taille (flex:0 0 auto) pour ne jamais être écrasé. */
.tab-bar{display:flex;gap:3px;background:var(--surface2);border:1px solid var(--border);border-radius:11px;padding:4px;margin-bottom:0;width:auto;max-width:100%;flex-wrap:wrap;backdrop-filter:blur(12px);box-shadow:0 2px 12px rgba(0,0,0,.08);}
.tab{display:inline-flex;align-items:center;gap:7px;padding:9px 20px;border-radius:8px;font-size:13px;font-weight:600;color:var(--text3);background:none;border:none;cursor:pointer;transition:all .2s;white-space:nowrap;flex:0 0 auto;}
.tab:hover{color:var(--text);background:rgba(255,255,255,.4)}.tab.active{background:var(--surface);color:var(--text);box-shadow:0 1px 6px rgba(0,0,0,.1)}.tab svg{opacity:.6}.tab.active svg{opacity:1}
.tab-count{font-size:10px;padding:2px 7px;border-radius:10px;font-weight:700}
.tab-red{background:var(--red);color:white}.tab-gold{background:var(--gold-dim);color:#857400;border:1px solid rgba(182,192,26,.3)}
.tab-violet{background:var(--violet);color:white}
.tab-ann.active{color:var(--violet)}
.tab-flash.active{color:#b45309}
.tab-count.tab-amber{background:rgba(217,119,6,.15);color:#b45309;border:1px solid rgba(217,119,6,.25)}
.tab-date{color:var(--text3)}
.tab-date.active{color:var(--text);background:rgba(30,64,175,.12);border-color:transparent;box-shadow:0 4px 12px rgba(91,63,175,.25)}
.tab-count.tab-sage{background:rgba(74,124,94,.2);color:#4a7c5e;border:1px solid rgba(74,124,94,.3)}
 
.date-tab-root{display:flex;flex-direction:column;gap:18px}
.date-section-panel{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:20px;box-shadow:0 10px 30px rgba(15,23,42,.18)}
.date-section-history{border-color:rgba(15,23,42,.2)}
.calendar-tab-root{background:var(--surface);border:1px solid var(--border);border-radius:16px;padding:20px;box-shadow:0 10px 30px rgba(15,23,42,.18)}
.date-shell{display:flex;flex-direction:column;gap:18px}
.date-shell-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:8px 6px 2px}
.date-shell-title{font-size:18px;font-weight:800;color:var(--text);letter-spacing:-.02em}
.date-shell-sub{font-size:12.5px;color:var(--text3);margin-top:6px;max-width:620px;line-height:1.55}
.date-shell-tools{display:flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end}
.date-shell-count{display:inline-flex;align-items:center;justify-content:center;min-width:112px;padding:9px 14px;border-radius:999px;background:rgba(126,182,255,.16);border:1px solid rgba(126,182,255,.28);color:#22437a;font-size:12px;font-weight:800}
.date-history-shell{display:flex;flex-direction:column;gap:12px}
.date-history-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;padding:6px 6px 4px}
.date-history-title{font-size:18px;font-weight:800;color:var(--text);letter-spacing:-.02em}
.date-history-sub{font-size:12.5px;color:var(--text3);margin-top:6px;max-width:700px;line-height:1.55}
.date-history-count{display:inline-flex;align-items:center;justify-content:center;min-width:112px;padding:9px 14px;border-radius:999px;background:var(--green-dim);border:1px solid rgba(22,163,74,.22);color:var(--green);font-size:12px;font-weight:800}
.date-history-table-scroll{margin-top:4px}
.date-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,360px));gap:18px}
.date-card{padding:20px;border-radius:18px;border:1px solid rgba(15,23,42,.08);background:linear-gradient(180deg,rgba(255,255,255,.98),rgba(245,247,251,.96));display:flex;flex-direction:column;gap:14px;box-shadow:0 12px 34px rgba(15,23,42,.12);min-height:246px}
.date-card-check{display:inline-flex;align-items:center;gap:7px;font-size:11px;font-weight:700;color:var(--text3);width:fit-content}
.date-card-check input{width:15px;height:15px;accent-color:var(--violet);cursor:pointer}
.date-card-check span{user-select:none}
.date-card-main{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.date-card-heading{display:flex;flex-direction:column;gap:6px;min-width:0}
.date-card-title{font-size:17px;font-weight:800;color:var(--text);line-height:1.15;text-transform:none}
.date-card-ref{font-size:11px;font-weight:700;color:#94a3b8;letter-spacing:.04em;text-transform:uppercase}
/* Bandeau date + créneau : pastille blanche lisible sur le dégradé de carte. */
.date-card-meta{display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:12.5px;color:#334155;font-weight:700;background:rgba(255,255,255,.85);border:1px solid rgba(15,23,42,.06);border-radius:8px;padding:7px 10px;width:fit-content;max-width:100%}
.date-card-sep{color:#cbd5e1}
.date-card-body{display:flex;flex-direction:column;gap:12px;padding-top:4px}
.date-card-field{display:flex;flex-direction:column;gap:4px}
.date-card-label{font-size:11px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#94a3b8}
.date-card-value{font-size:14px;font-weight:700;color:var(--text);line-height:1.45;word-break:break-word}
/* Valeur « conjoint(e) » mise en avant : le couple concerné est l'info clé. */
.date-card-value.date-card-couple{color:#5b21b6}
/* Boutons alignés et équilibrés : pleine largeur, retour à la ligne si besoin. */
.date-card-actions{display:flex;gap:8px;margin-top:auto;flex-wrap:wrap}
.date-card .badge{font-size:10px;padding:3px 10px}
.date-card-button{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 14px;border-radius:9px;background:#fff;color:var(--text2);border:1px solid var(--border2);font-size:12px;font-weight:700;cursor:pointer;transition:all .2s;font-family:inherit;flex:1 1 0;min-width:0}
.date-card-button:hover{background:#f1f5f9;color:var(--text);border-color:#cbd5e1}
/* Action principale : « Voir la date choisie » en dégradé violet. */
.date-card-button-primary{background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border-color:transparent}
.date-card-button-primary:hover{background:linear-gradient(90deg,#6D28D9,#4338CA);color:#fff}
.history-table{border-collapse:collapse;width:100%;margin:0;background:rgba(255,255,255,.94);border-radius:8px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.08)}
.history-table thead{background:linear-gradient(135deg,rgba(0,71,171,0.95) 0%,rgba(30,64,175,0.95) 100%);color:#fff;font-weight:600;font-size:12px}
.history-table thead tr th{padding:12px 16px;text-align:left;border-bottom:2px solid rgba(0,71,171,0.3);white-space:nowrap}
.history-table tbody tr{border-bottom:1px solid rgba(0,0,0,0.08);transition:background .15s}
.history-table tbody tr:nth-child(odd){background:rgba(248,250,252,0.5)}
.history-table tbody tr:hover{background:rgba(248,250,252,1)}
.history-table tbody td{padding:11px 16px;font-size:13px;color:#0f172a;vertical-align:top}
.quick-tools{display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end}
.quick-dropdown{min-width:300px;height:40px;background:#ECEFF4;border:2px solid #D9DEE8;border-radius:10px;padding:0 48px 0 46px;font-size:16px;font-weight:800;color:#111827;cursor:pointer;outline:none;appearance:none;-webkit-appearance:none;-moz-appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' fill='none' viewBox='0 0 24 24' stroke='%23586A84' stroke-width='2'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E"),url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='18' height='18' fill='none' viewBox='0 0 24 24' stroke='%23374151' stroke-width='2.2'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat,no-repeat;background-position:left 16px center,right 16px center;background-size:18px 18px,18px 18px}
.quick-dropdown:focus{border-color:var(--violet);box-shadow:0 0 0 3px rgba(91,63,175,.12)}
.quick-search{min-width:260px;background:rgba(255,255,255,.95);border:1px solid var(--border);border-radius:9px;padding:9px 12px;font-size:12.5px;color:var(--text);outline:none}
.quick-search:focus{border-color:var(--violet);box-shadow:0 0 0 3px rgba(91,63,175,.12)}

/* ── GRIDS ── */
.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:20px}.grid-3-1{display:grid;grid-template-columns:2fr 1fr;gap:20px}

/* ── PANELS ── */
.panel{background:var(--surface);border:1px solid var(--border);border-radius:14px;overflow:hidden;backdrop-filter:blur(12px);box-shadow:0 8px 30px rgba(0,0,0,.1),0 1px 0 rgba(255,255,255,.7) inset;}
.panel-head{padding:18px 24px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;}
.panel-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}
.btn-bulk{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:8px;background:var(--gold-dim);color:#857400;border:1px solid rgba(182,192,26,.3);font-size:11.5px;font-weight:700;cursor:pointer;transition:all .15s;}
.btn-bulk:disabled{opacity:.5;cursor:not-allowed}
.btn-bulk-refuse{background:var(--red-dim);color:var(--red);border:1px solid #fecaca;}
.btn-bulk-violet{background:var(--violet-dim);color:var(--violet);border:1px solid rgba(91,63,175,.25);}
.btn-bulk-violet:hover:not(:disabled){background:var(--violet);color:white}
.panel-title{display:flex;align-items:center;gap:8px;font-size:15px;font-weight:700;color:var(--text);}
.panel-subtitle{font-size:11.5px;color:var(--text3);margin-top:3px}
.panel-count-badge{font-size:11px;font-weight:800;padding:4px 11px;border-radius:20px;background:var(--red-dim);color:var(--red);border:1px solid #fecaca;}
.panel-count-gold{background:var(--gold-dim);color:#857400;border-color:rgba(182,192,26,.3)}
.panel-body{padding:0}

/* ── CIRCUIT ── */
.circuit-steps{padding:18px 20px;display:flex;flex-direction:column}
.circuit-step{display:flex;align-items:flex-start;gap:12px;position:relative;padding-bottom:16px}.circuit-step:last-child{padding-bottom:0}
.circuit-dot{width:24px;height:24px;border-radius:50%;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:700;border:2px solid transparent;position:relative;z-index:1;}
.circuit-dot.done{background:var(--green);color:white;border-color:var(--green)}.circuit-dot.active{background:var(--gold-dim);color:#857400;border-color:var(--gold);animation:pulse 2s infinite}.circuit-dot.pending{background:rgba(100,116,139,.1);color:var(--text3);border:2px dashed rgba(100,116,139,.3);font-size:9px}
@keyframes pulse{0%,100%{box-shadow:0 0 0 0 rgba(182,192,26,.4)}50%{box-shadow:0 0 0 6px rgba(182,192,26,0)}}
.circuit-line{position:absolute;left:11px;top:26px;width:2px;height:calc(100% - 10px);background:var(--border);z-index:0;}.circuit-line.done{background:var(--green);opacity:.4}
.circuit-text{padding-top:2px}.circuit-text strong{display:block;font-size:12.5px;font-weight:700;color:var(--text)}.circuit-text span{font-size:11px;color:var(--text3)}
.panel-side-body{padding:16px 20px}.panel-side-body p{font-size:12.5px;color:var(--text3);line-height:1.65;margin-bottom:14px}
.btn-create-side{display:inline-flex;align-items:center;gap:7px;width:100%;justify-content:center;padding:10px;border-radius:8px;background:var(--gold-dim);color:#857400;border:1px solid rgba(182,192,26,.3);font-size:12.5px;font-weight:700;cursor:pointer;transition:all .2s;}
.btn-create-side:hover{background:var(--gold);color:#1a1a00}
.btn-cta-ann{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;padding:12px;background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border:none;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 4px 14px rgba(124,58,237,.3);transition:all .2s}
.btn-cta-ann:hover{transform:translateY(-1px);box-shadow:0 8px 20px rgba(124,58,237,.35)}
.btn-cta-ann-sm{width:auto;padding:10px 18px}

/* ── DEMANDE ITEMS ── */
.demande-item{display:flex;align-items:center;gap:16px;padding:15px 24px;border-bottom:1px solid var(--border);cursor:pointer;transition:background .15s;}
.bulk-check{display:flex;align-items:center}.bulk-check input{width:16px;height:16px;accent-color:var(--gold)}
.demande-item:last-child{border-bottom:none}.demande-item:hover{background:rgba(255,255,255,.5)}.demande-item.urgent{background:#fef2f2;border-left:3px solid #b91c1c;}
.demande-acte-icon{width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;border:1px solid rgba(255,255,255,.5);}
.demande-acte-icon.orange{background:var(--orange-dim)}.demande-acte-icon.blue{background:var(--blue-dim)}.demande-acte-icon.gold{background:var(--gold-dim)}.demande-acte-icon.green{background:var(--green-dim)}.demande-acte-icon.red{background:var(--red-dim)}
.demande-info{flex:1;min-width:0}.demande-name{font-size:13.5px;font-weight:600;color:var(--text)}.demande-type{font-size:11.5px;color:var(--text3);margin-top:2px}
.demande-meta{display:flex;flex-direction:column;align-items:flex-end;gap:7px;flex-shrink:0}

/* ── BADGES ── */
.badge{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;font-size:10px;font-weight:700;letter-spacing:.04em;}
.badge-dot{width:5px;height:5px;border-radius:50%;background:currentColor}
.badge-soumise{background:var(--orange-dim);color:var(--orange);border:1px solid rgba(234,88,12,.22)}
.badge-transmis{background:var(--gold-dim);color:#857400;border:1px solid rgba(182,192,26,.28)}
.badge-transmis-pasteur{background:var(--violet-dim);color:var(--violet);border:1px solid rgba(91,63,175,.28)}
.badge-valide{background:var(--green-dim);color:var(--green);border:1px solid rgba(22,163,74,.22)}
.badge-refuse{background:var(--red-dim);color:var(--red);border:1px solid #fecaca}

/* ── BUTTONS ── */
.item-actions{display:flex;gap:6px}
.btn-small{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:7px;font-size:11px;font-weight:700;border:none;cursor:pointer;transition:all .15s;font-family:inherit;}
.btn-view{background:rgba(255,255,255,.6);color:var(--text2);border:1px solid var(--border)}.btn-view:hover{background:rgba(255,255,255,.9)}
.btn-approve{background:var(--green-dim);color:var(--green);border:1px solid rgba(22,163,74,.2)}.btn-approve:hover{background:var(--green);color:white}
.btn-refuse{background:var(--red-dim);color:var(--red);border:1px solid #fecaca}.btn-refuse:hover{background:var(--red);color:white}

/* ── EMPTY / PAGER ── */
.empty-state{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;padding:40px 20px;color:var(--text3);font-size:13px;}.empty-state svg{opacity:.3}
.pager{display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:12px 22px;border-top:1px solid var(--border);background:rgba(255,255,255,.35)}
.pager-btn{border:1px solid var(--border);background:var(--surface2);color:var(--text2);border-radius:8px;padding:6px 12px;font-size:11.5px;font-weight:700;cursor:pointer}.pager-btn:disabled{opacity:.5;cursor:not-allowed}
.pager-info{font-size:11.5px;color:var(--text3);font-weight:700}

/* ════════════════════════════════════
   ONGLET ANNONCES
════════════════════════════════════ */
.ann-tab-root{display:flex;flex-direction:column;gap:16px}

/* Héro bannière */
.ann-hero{
  display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:16px;
  background:linear-gradient(135deg,rgba(91,63,175,.2) 0%,rgba(30,64,175,.18) 60%,rgba(182,192,26,.1) 100%);
  border:1px solid rgba(91,63,175,.28);
  border-radius:14px;padding:20px 26px;
  backdrop-filter:blur(14px);
  box-shadow:0 8px 30px rgba(91,63,175,.15);
}
.ann-hero-left{display:flex;align-items:center;gap:16px}
.ann-hero-pulse{
  width:54px;height:54px;border-radius:14px;
  background:linear-gradient(135deg,rgba(91,63,175,.3),rgba(30,64,175,.3));
  border:1px solid rgba(91,63,175,.4);
  display:flex;align-items:center;justify-content:center;
  color:white;flex-shrink:0;
  animation:heroPulse 3s ease-in-out infinite;
}
@keyframes heroPulse{0%,100%{box-shadow:0 0 0 0 rgba(91,63,175,.3)}50%{box-shadow:0 0 0 10px rgba(91,63,175,0)}}
.ann-hero-title{font-size:20px;font-weight:800;color:white;text-shadow:0 1px 4px rgba(0,0,0,.2)}
.ann-hero-sub{font-size:12px;color:rgba(255,255,255,.65);margin-top:4px;line-height:1.5}
.ann-hero-stats{display:flex;gap:12px;flex-wrap:wrap}
.ann-mini-stat{text-align:center;padding:10px 18px;border-radius:10px;border:1px solid rgba(255,255,255,.2);min-width:70px;backdrop-filter:blur(8px);}
.ann-mini-n{font-size:22px;font-weight:800;line-height:1}
.ann-mini-l{font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.07em;margin-top:3px;opacity:.75}
.ann-mini-orange{background:rgba(234,88,12,.15);color:#ea8c4c;border-color:rgba(234,88,12,.2)}
.ann-mini-gold{background:rgba(182,192,26,.15);color:#c4cf22;border-color:rgba(182,192,26,.2)}
.ann-mini-green{background:rgba(22,163,74,.15);color:#4ade80;border-color:rgba(22,163,74,.2)}
.ann-mini-red{background:rgba(220,38,38,.15);color:#f87171;border-color:rgba(220,38,38,.2)}
.ann-mini-total{background:rgba(15,23,42,.15);color:#0f172a;border-color:rgba(15,23,42,.35)}
.ann-modal{max-width:540px;border-radius:14px;box-shadow:0 20px 50px rgba(15,23,42,.3);max-height:85vh;display:flex;flex-direction:column;overflow:hidden;}
.ann-modal-head{padding:20px 22px;border-bottom:1px solid #E8E4DC;display:flex;align-items:flex-start;justify-content:space-between;}
.ann-modal-head .modal-title{font-weight:800;font-size:19px;color:#1E1B16;}
.ann-modal-head .modal-sub{font-size:13px;color:#9C9484;margin-top:4px;}
.ann-steps-bar{display:flex;padding:16px 24px;border-bottom:1px solid #E8E4DC;gap:0;}
.asb-step{flex:1;display:flex;align-items:center;gap:10px;font-size:12px;color:#9C9484;font-weight:600;position:relative;}
.asb-step:not(:last-child)::after{content:"→";position:absolute;right:-8px;color:#D6D1C7;font-weight:500;}
.asb-step .asb-dot{width:28px;height:28px;border-radius:50%;border:2px solid #D6D1C7;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:11px;color:#9C9484;background:#F5F4F0;flex-shrink:0;}
.asb-step.done .asb-dot{background:#4A7C5E;border-color:#4A7C5E;color:#fff;}
.asb-step.active .asb-dot{background:rgba(91,63,175,.12);border-color:#5B3FAF;color:#5B3FAF;}
.asb-step.active{color:#5B3FAF;}
.ann-type-grid{grid-template-columns:repeat(2,minmax(0,1fr));}

/* Sous-tabs À traiter / Traitées */
.ann-subtabs{display:inline-flex;gap:3px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.15);border-radius:9px;padding:3px;}
.ann-subtab{padding:7px 16px;border-radius:7px;font-size:12.5px;font-weight:700;color:var(--text3);background:none;border:none;cursor:pointer;transition:all .2s;display:inline-flex;align-items:center;gap:7px;}
.ann-subtab:hover{color:var(--text);background:rgba(255,255,255,.4)}.ann-subtab.active{background:var(--surface);color:var(--violet);box-shadow:0 1px 6px rgba(91,63,175,.15)}
.ann-subtab-badge{font-size:10px;padding:2px 7px;border-radius:8px;font-weight:800;background:var(--orange);color:white}
.ann-subtab-badge-done{background:var(--green-dim);color:var(--green);border:1px solid rgba(22,163,74,.25)}

/* Items annonces */
.ann-item{display:flex;align-items:flex-start;gap:14px;padding:16px 24px;border-bottom:1px solid var(--border);transition:background .15s;}
.ann-item:last-child{border-bottom:none}.ann-item:hover{background:rgba(255,255,255,.5)}
.ann-item-pending{border-left:3px solid var(--violet);background:rgba(91,63,175,.02)}
.ann-type-icon{width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0;border:1px solid rgba(255,255,255,.5);}
.aicon-violet{background:rgba(157,143,224,.12)}.aicon-gold{background:var(--gold-dim)}.aicon-slate{background:rgba(90,90,90,.07)}.aicon-orange{background:var(--orange-dim)}.aicon-green{background:var(--green-dim)}
.ann-item-body{flex:1;min-width:0;cursor:pointer}
.ann-item-header{display:flex;align-items:center;gap:8px;margin-bottom:5px;flex-wrap:wrap}
.ann-item-type{font-size:13.5px;font-weight:700;color:var(--text)}.ann-item-who{font-size:13px;color:var(--text2)}
.ann-item-msg{font-size:12px;color:var(--text3);line-height:1.6;margin-bottom:8px}
.ann-item-footer{display:flex;align-items:center;gap:7px;flex-wrap:wrap}
.ann-status-line{font-size:11px;color:rgba(15,23,42,.65);margin-top:8px;font-weight:600}
.ann-chip{font-size:10.5px;font-weight:600;padding:3px 9px;border-radius:6px;background:rgba(30,41,59,.06);border:1px solid rgba(30,41,59,.1);color:var(--text3)}
.ann-chip-class{background:var(--violet-dim);color:var(--violet);border-color:rgba(91,63,175,.2)}
.ann-date{font-size:10.5px;color:var(--text3)}
.ann-item-right{display:flex;flex-direction:column;align-items:flex-end;gap:8px;flex-shrink:0;min-width:120px}
.

/* Stat sidebar annonces */
.ann-stat-row{display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid rgba(30,41,59,.06)}.ann-stat-row:last-child{border-bottom:none}
.ann-stat-emoji{font-size:18px;width:24px;text-align:center;flex-shrink:0}
.ann-stat-info{flex:1;min-width:0}.ann-stat-name{font-size:11.5px;font-weight:600;color:var(--text2);margin-bottom:5px}
.ann-stat-bar{height:4px;background:rgba(30,41,59,.08);border-radius:6px;overflow:hidden}.ann-stat-fill{height:100%;border-radius:6px;transition:width .6s}
.asfill-violet{background:var(--violet)}.asfill-gold{background:var(--gold)}.asfill-slate{background:#909090}.asfill-orange{background:var(--orange)}.asfill-green{background:var(--green)}
.ann-stat-cnt{font-size:15px;font-weight:800;color:var(--text);width:22px;text-align:right}

/* ── TIMELINE ── */
.timeline-item{display:flex;gap:14px;padding:14px 24px;border-bottom:1px solid var(--border);align-items:flex-start}.timeline-item:last-child{border-bottom:none}
.timeline-dot{width:8px;height:8px;border-radius:50%;margin-top:5px;flex-shrink:0}.timeline-dot.green{background:var(--green)}.timeline-dot.gold{background:var(--gold)}.timeline-dot.red{background:var(--red)}
.timeline-content{flex:1}.timeline-action{font-size:13px;font-weight:600;color:var(--text)}.timeline-detail{font-size:11.5px;color:var(--text3);margin-top:2px}
.timeline-time{font-size:10.5px;color:var(--text3);white-space:nowrap;padding-top:2px}

/* ── STATS ── */
.stats-types{padding:20px 24px;display:flex;flex-direction:column;gap:16px}
.stat-type-row{display:flex;align-items:center;gap:12px}.stat-type-icon{width:36px;height:36px;border-radius:9px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:16px;}
.stat-type-icon.blue{background:var(--blue-dim)}.stat-type-icon.red{background:var(--red-dim)}.stat-type-icon.gold{background:var(--gold-dim)}.stat-type-icon.orange{background:var(--orange-dim)}
.stat-type-info{flex:1;min-width:0}.stat-type-name{font-size:12.5px;font-weight:600;color:var(--text);margin-bottom:5px}
.stat-type-bar-wrap{display:flex;align-items:center;gap:8px}.stat-type-bar{flex:1;height:5px;background:rgba(30,41,59,.08);border-radius:10px;overflow:hidden}.stat-type-bar-fill{height:100%;border-radius:10px;transition:width .6s}
.stat-type-bar-fill.blue{background:var(--blue)}.stat-type-bar-fill.red{background:var(--red)}.stat-type-bar-fill.gold{background:var(--gold)}.stat-type-bar-fill.orange{background:var(--orange)}
.stat-type-pct{font-size:11px;font-weight:700;color:var(--text3);width:30px;text-align:right}.stat-type-count{font-size:15px;font-weight:800;color:var(--text);width:28px;text-align:right}
.stats-rates{padding:24px;display:flex;flex-direction:column;gap:24px}.rate-big{display:flex;justify-content:center}.rate-circle{position:relative;width:120px;height:120px}.rate-svg{width:100%;height:100%;transform:rotate(-90deg)}.rate-center{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}.rate-pct{font-size:26px;font-weight:800;color:var(--text);line-height:1}.rate-lbl{font-size:10px;color:var(--text3);font-weight:600;text-transform:uppercase;letter-spacing:.08em}
.rate-rows{display:flex;flex-direction:column;gap:8px}.rate-row{display:flex;align-items:center;gap:10px;padding:8px 12px;background:rgba(255,255,255,.4);border-radius:8px}.rate-row.total-row{border-top:1px solid var(--border);margin-top:4px;padding-top:12px;background:rgba(255,255,255,.6)}
.rate-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}.rate-dot.green{background:var(--green)}.rate-dot.gold{background:var(--gold)}.rate-dot.orange{background:var(--orange)}.rate-dot.red{background:var(--red)}.rate-dot.blue{background:var(--blue)}
.rate-name{flex:1;font-size:12.5px;color:var(--text2);font-weight:500}.rate-val{font-size:14px;font-weight:800;color:var(--text)}

/* ── MODALS ── */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:200;align-items:center;justify-content:center;backdrop-filter:blur(8px);padding:16px;overflow-y:auto;}
.modal-overlay.open{display:flex}
.modal{background:rgba(255,255,255,.97);border:1px solid rgba(255,255,255,.8);border-radius:16px;width:100%;max-width:500px;margin:auto;max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.25);animation:modalIn .3s cubic-bezier(.34,1.56,.64,1) both;}
.acte-head-icon{width:44px;height:44px;background:rgba(16,185,129,.15);border-radius:12px;color:#047857;display:flex;align-items:center;justify-content:center;font-size:26px;font-weight:700;flex-shrink:0;border:1px solid rgba(16,185,129,.5);}
.acte-form-root{background:#f8fafc;border:1px solid rgba(15,23,42,.08);border-radius:16px;padding:18px;margin-top:8px;box-shadow:0 8px 24px rgba(15,23,42,.08);}
.acte-form{display:flex;flex-direction:column;gap:18px;}
.acte-form .modal-field{margin-bottom:0;}
.acte-submit{background:linear-gradient(90deg,#16a34a,#15803d);color:white;border:none;box-shadow:0 4px 12px rgba(16,185,129,.35);}
.acte-submit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 20px rgba(16,185,129,.45);}
.acte-submit:disabled{opacity:.6;cursor:not-allowed;box-shadow:none;}
.modal-ann{max-width:560px}
@keyframes modalIn{from{opacity:0;transform:scale(.95) translateY(10px)}to{opacity:1;transform:scale(1) translateY(0)}}
.modal-head{padding:20px 24px;border-bottom:1px solid rgba(0,0,0,.07);display:flex;align-items:center;justify-content:space-between;}
.modal-head-left{display:flex;align-items:center;gap:12px}
.modal-head-icon{width:36px;height:36px;border-radius:9px;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.modal-head-icon.blue{background:var(--blue-dim);color:var(--blue)}.modal-head-icon.gold{background:var(--gold-dim);color:#857400}.modal-head-icon.red{background:var(--red-dim);color:var(--red)}.modal-head-icon.green{background:var(--green-dim);color:var(--green)}.modal-head-icon.violet{background:var(--violet-dim);color:var(--violet)}
.modal-title{font-size:17px;font-weight:700;color:var(--text)}
.modal-close{width:32px;height:32px;border-radius:8px;background:rgba(0,0,0,.05);border:1px solid rgba(0,0,0,.08);color:var(--text3);cursor:pointer;display:flex;align-items:center;justify-content:center;transition:all .2s;}
.modal-close:hover{background:rgba(0,0,0,.1);color:var(--text)}
.modal-body{padding:24px 22px;flex:1;overflow-y:auto;}
.modal-info-row{display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid rgba(0,0,0,.05);font-size:13px;gap:12px;}
.modal-info-row.no-border{border-bottom:none}.modal-info-key{color:var(--text3);font-weight:600}.modal-info-val{color:var(--text);font-weight:500;text-align:right}.modal-info-val.mono{font-family:monospace;font-size:12px;background:rgba(0,0,0,.04);padding:2px 7px;border-radius:4px}
.modal-detail-tabs{display:flex;gap:10px;margin-bottom:16px}
.modal-detail-tab{padding:8px 16px;border-radius:999px;border:none;background:rgba(15,23,42,.08);color:var(--text2);font-weight:600;cursor:pointer;transition:all .2s}
.modal-detail-tab:hover{background:rgba(15,23,42,.2)}
.modal-detail-tab.active{background:var(--surface);color:var(--text);box-shadow:0 2px 8px rgba(0,0,0,.15)}
.ceremony-tab{display:flex;flex-direction:column;gap:12px;padding-top:8px}
/* En-tête de la modale « Date choisie » : référence + couple concerné. */
.ceremony-headline{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:14px 16px;border-radius:12px;background:linear-gradient(180deg,#f8faff,#f1f5fd);border:1px solid rgba(30,64,175,.12)}
.ceremony-headline-main{display:flex;flex-direction:column;gap:4px;min-width:0}
.ceremony-ref{font-size:11px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;color:#64748b}
.ceremony-couple{font-size:15.5px;font-weight:800;color:var(--text);line-height:1.3;overflow-wrap:break-word}
.ceremony-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;padding:14px;border-radius:12px;background:linear-gradient(180deg,#ffffff,#f8fafc);border:1px solid rgba(15,23,42,.08)}
.ceremony-summary strong{display:block;font-size:10.5px;letter-spacing:.08em;text-transform:uppercase;color:var(--text3);font-weight:700;margin-bottom:4px}
/* Bloc « motif du refus » : teinte ambre douce, visuellement distincte. */
.ceremony-refus-motif{margin-top:14px;padding:14px;border-radius:12px;background:#fff8f1;border:1px solid rgba(217,119,6,.2)}
/* Boutons d'action équilibrés : largeur minimale identique, retour à la ligne. */
.ceremony-actions{display:flex;gap:10px;margin-top:14px;flex-wrap:wrap}
.ceremony-actions .btn-modal{flex:1 1 220px;justify-content:center}
.modal-detail-row{display:flex;justify-content:space-between;padding:8px 0;border-bottom:1px solid rgba(0,0,0,.05);font-size:13px;gap:12px}
.modal-detail-row:last-child{border-bottom:none}
.modal-actions-inline{display:flex;gap:8px;flex-wrap:wrap;}
.modal-field{margin-bottom:4px}
.modal-label{font-size:10.5px;letter-spacing:.09em;text-transform:uppercase;color:var(--text3);font-weight:700;margin-bottom:8px;display:block;}
.modal-optional{font-size:9px;color:var(--text3);text-transform:none;letter-spacing:0;font-weight:500}.modal-required{color:var(--red)}
.modal-input,.modal-textarea,.modal-select{width:100%;padding:11px 14px;background:rgba(241,245,249,.8);border:1.5px solid rgba(30,41,59,.12);border-radius:9px;color:var(--text);font-family:'Outfit',system-ui,sans-serif;font-size:13.5px;outline:none;transition:border-color .2s,box-shadow .2s;-webkit-appearance:none;}
.modal-input:focus,.modal-textarea:focus,.modal-select:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(30,64,175,.1);background:white;}
.modal-textarea{min-height:95px;resize:vertical;line-height:1.6}
.modal-select{background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='10' height='6'%3E%3Cpath d='M1 1l4 4 4-4' stroke='%2364748b' stroke-width='1.5' fill='none' stroke-linecap='round'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 13px center;padding-right:36px;cursor:pointer}
.member-pager{display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:8px}
.modal-foot{padding:16px 22px;border-top:1px solid #E8E4DC;display:flex;justify-content:flex-end;gap:10px;background:#FBFAF8;}
.btn-modal{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:8px;border:none;cursor:pointer;font-size:12.5px;font-weight:700;font-family:'Outfit',system-ui,sans-serif;transition:all .2s;}
.btn-modal-ghost{background:rgba(0,0,0,.05);color:var(--text2);border:1px solid rgba(0,0,0,.1)}.btn-modal-ghost:hover{background:rgba(0,0,0,.1)}
.btn-modal-gold{background:var(--gold);color:#1a1a00;box-shadow:0 2px 8px var(--gold-glow)}.btn-modal-gold:hover{transform:translateY(-1px);box-shadow:0 6px 16px var(--gold-glow)}
.btn-modal-red{background:var(--red);color:white}.btn-modal-red:hover{background:#b91c1c;transform:translateY(-1px)}
.btn-modal-green{background:var(--green);color:white}.btn-modal-green:hover{background:#15803d;transform:translateY(-1px)}
.btn-modal-violet{background:var(--violet);color:white;box-shadow:0 2px 8px var(--violet-glow)}.btn-modal-violet:hover{background:#4C34A0;transform:translateY(-1px);box-shadow:0 6px 16px var(--violet-glow)}
.btn-modal:disabled{opacity:.5;cursor:not-allowed;transform:none !important}

/* announcement form styles */
.ann-field{display:flex;flex-direction:column;gap:8px}.ann-label{font-size:12px;font-weight:800;letter-spacing:.09em;text-transform:uppercase;color:#5C5748}.ann-req{color:#C06040}
.ann-input{padding:12px 16px;background:#F5F4F0;border:1.5px solid #D6D1C7;border-radius:8px;font-size:14px;color:#1E1B16;outline:none;transition:border-color .2s,box-shadow .2s;font-family:inherit}
.ann-input:focus{border-color:#5B3FAF;box-shadow:0 0 0 3px rgba(91,63,175,.08);background:#fff}
.ann-textarea{padding:12px 16px;background:#F5F4F0;border:1.5px solid #D6D1C7;border-radius:8px;font-size:14px;color:#1E1B16;outline:none;resize:vertical;line-height:1.6;font-family:inherit;transition:border-color .2s,box-shadow .2s}
.ann-textarea:focus{border-color:#5B3FAF;box-shadow:0 0 0 3px rgba(91,63,175,.08);background:#fff}
.ann-type-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.ann-type-btn{display:flex;align-items:center;gap:14px;padding:16px 18px;border-radius:10px;border:2px solid #E8E4DC;background:#FAFAF7;cursor:pointer;transition:all .2s;text-align:left;position:relative;}
.ann-type-btn:hover{border-color:#5B3FAF;background:rgba(91,63,175,.04)}.ann-type-btn.sel{border-color:#5B3FAF;background:rgba(91,63,175,.07);box-shadow:0 0 0 3px rgba(91,63,175,.12)}
.atb-emoji{font-size:28px;flex-shrink:0}.atb-label{font-size:13px;font-weight:700;color:#1E1B16;line-height:1.4;flex:1;}
.atb-check{width:22px;height:22px;border-radius:50%;background:#5B3FAF;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0;}
.ann-form{display:flex;flex-direction:column;gap:18px;}
.ann-chars{font-size:11px;color:#9C9484;text-align:right;}
.ann-visibility{display:flex;align-items:center;gap:8px;padding:12px 14px;background:rgba(74,124,94,.06);border:1px solid rgba(74,124,94,.18);border-radius:8px;font-size:13px;color:#4A7C5E;font-weight:600;}
.ann-recap{display:flex;flex-direction:column;gap:14px;}
.ann-recap-type{display:flex;align-items:center;gap:16px;padding:18px;border-radius:10px;background:#F5F4F0;border:1.5px solid #E8E4DC;}
.ann-recap-row{display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px dashed #E8E4DC;font-size:13px;gap:10px;}
.ann-recap-msg{background:#F5F4F0;border-radius:8px;padding:14px;border:1px solid #E8E4DC;}
.arm-label{font-size:11px;font-weight:800;letter-spacing:.09em;text-transform:uppercase;color:#9C9484;margin-bottom:8px;}
.arm-text{font-size:13.5px;color:#1E1B16;line-height:1.7;}
@media(max-width:768px){.ann-type-grid{grid-template-columns:1fr}}

/* Modal annonce */
.ann-modal-preview{background:rgba(91,63,175,.04);border:1px solid rgba(91,63,175,.12);border-radius:10px;padding:14px 16px;margin-bottom:4px;}
.ann-modal-msg{background:#F8F7FF;border:1px solid rgba(91,63,175,.15);border-left:3px solid var(--violet);border-radius:8px;padding:14px;font-size:13.5px;color:var(--text);line-height:1.7}

/* ── TOAST ── */
.toast{position:fixed;right:24px;bottom:24px;background:rgba(255,255,255,.97);border:1px solid rgba(255,255,255,.8);border-left:4px solid var(--green);color:var(--text);padding:13px 18px;border-radius:11px;z-index:220;font-size:13px;font-weight:600;box-shadow:0 8px 30px rgba(0,0,0,.15);backdrop-filter:blur(8px);animation:toastIn .35s cubic-bezier(.34,1.56,.64,1) both;}
@keyframes toastIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}

@media(max-width:1100px){.kpi-row{grid-template-columns:repeat(2,1fr)}.grid-3-1,.grid-2{grid-template-columns:1fr}}
@media(max-width:768px){.page-content{padding:18px}.kpi-row{grid-template-columns:1fr 1fr}.tab-toolbar{align-items:stretch}.tab-bar{width:100%;overflow-x:auto;margin-bottom:0}.quick-tools{width:100%;justify-content:flex-start}.quick-dropdown{width:100%;min-width:0}.quick-search{width:100%;min-width:0}.top-actions{flex-wrap:wrap}.page-heading{order:-1;width:100%}.ann-hero{flex-direction:column;align-items:flex-start}.ann-hero-stats{width:100%}.ann-item-right{min-width:auto}.date-shell-head{flex-direction:column;align-items:flex-start}.date-shell-tools{width:100%;justify-content:flex-start}.date-shell-count{min-width:0}.date-history-head{flex-direction:column;align-items:flex-start}.date-history-count{min-width:0}.date-card{min-height:auto;padding:18px}.date-grid{grid-template-columns:1fr}}
@media(max-width:500px){.kpi-row{grid-template-columns:1fr}}

/* ── FLASH INFO MODAL ── */
.fi-modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:20px;z-index:1100;backdrop-filter:blur(6px)}
.fi-modal-box{width:100%;max-width:540px;max-height:90vh;overflow-y:auto;background:#fff;border-radius:16px;box-shadow:0 20px 60px rgba(15,23,42,.3);animation:fiMIn .25s cubic-bezier(.34,1.56,.64,1) both}
@keyframes fiMIn{from{opacity:0;transform:scale(.96) translateY(10px)}to{opacity:1;transform:scale(1) translateY(0)}}
.fi-modal-head{display:flex;align-items:flex-start;justify-content:space-between;padding:20px 24px 16px;border-bottom:1px solid #f1f5f9}
.fi-modal-head-left{display:flex;align-items:center;gap:12px}
.fi-modal-icon{width:42px;height:42px;background:#dbeafe;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0}
.fi-modal-title{font-size:16px;font-weight:800;color:#111827}
.fi-modal-sub{font-size:12px;color:#6b7280;margin-top:2px}
.fi-modal-close{width:30px;height:30px;border-radius:7px;border:1px solid #e5e7eb;background:#f9fafb;color:#6b7280;cursor:pointer;font-size:18px;line-height:1;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.fi-modal-close:hover{background:#f3f4f6;color:#374151}
.fi-modal-body{padding:20px 24px;display:flex;flex-direction:column;gap:16px}
.fi-modal-foot{display:flex;justify-content:flex-end;align-items:center;gap:10px;padding:14px 24px;border-top:1px solid #f1f5f9;background:#f9fafb;border-radius:0 0 16px 16px}
.fi-field{display:flex;flex-direction:column;gap:5px}
.fi-label{font-size:13px;font-weight:600;color:#374151}
.fi-req{color:#ef4444}
.fi-hint{font-size:11px;font-weight:400;color:#9ca3af}
.fi-input{width:100%;height:44px;border:1.5px solid #d1d5db;border-radius:8px;padding:0 14px;font-size:13.5px;color:#111827;outline:none;font-family:inherit;transition:border-color .2s,box-shadow .2s;background:#fff}
.fi-input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.1)}
.fi-input-err{border-color:#ef4444!important}
.fi-textarea{width:100%;border:1.5px solid #d1d5db;border-radius:8px;padding:12px 14px;font-size:13px;color:#111827;outline:none;resize:vertical;line-height:1.6;font-family:inherit;transition:border-color .2s}
.fi-textarea:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,.1)}
.fi-char-count{font-size:11px;color:#9ca3af;text-align:right}
.fi-err-msg{font-size:11px;color:#ef4444;margin-top:2px}
.fi-modal-notice{display:flex;align-items:flex-start;gap:8px;padding:10px 14px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;font-size:12px;color:#1d4ed8;font-weight:500;line-height:1.5}
.fi-modal-notice strong{font-weight:700}
.fi-btn-cancel{padding:9px 18px;border-radius:8px;background:#f3f4f6;border:1px solid #e5e7eb;color:#374151;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;transition:all .15s}
.fi-btn-cancel:hover{background:#e5e7eb}
.fi-btn-submit{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;border-radius:8px;background:#2563eb;color:#fff;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;box-shadow:0 2px 8px rgba(37,99,235,.3);transition:all .2s}
.fi-btn-submit:disabled{opacity:.5;cursor:not-allowed}
.fi-btn-submit:hover:not(:disabled){background:#1d4ed8;transform:translateY(-1px)}
.fi-spin{animation:spin .8s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

/* ── FLASH INFO TAB ── */
.flash-info-tab{display:flex;flex-direction:column;gap:16px}
.fi-header{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;background:rgba(255,255,255,.92);border:1px solid rgba(255,255,255,.7);border-radius:12px;padding:16px 20px;backdrop-filter:blur(8px)}
.fi-header-left{display:flex;align-items:center;gap:12px}
.fi-icon{font-size:26px}
.fi-title{font-size:16px;font-weight:800;color:#1E1B16}
.fi-sub{font-size:11.5px;color:#9C9484;margin-top:2px}
.fi-btn-new{display:inline-flex;align-items:center;gap:6px;padding:10px 18px;background:linear-gradient(90deg,#d97706,#b45309);color:#fff;border:none;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;box-shadow:0 4px 12px rgba(180,83,9,.3);transition:all .2s}
.fi-btn-new:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(180,83,9,.35)}
.fi-notice{display:flex;align-items:center;gap:8px;padding:10px 16px;background:rgba(30,64,175,.08);border:1px solid rgba(30,64,175,.18);border-radius:8px;font-size:12px;color:#1e3a8a;font-weight:500}
.fi-notice strong{font-weight:700}
.fi-list{display:flex;flex-direction:column;gap:10px}
.fi-filters{display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap}
.fi-filter-input{flex:1;min-width:180px;padding:8px 12px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;outline:none;background:#fff}
.fi-filter-input:focus{border-color:#4A7C5E;box-shadow:0 0 0 2px rgba(74,124,94,.12)}
.fi-filter-select{padding:8px 10px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff;outline:none;cursor:pointer}
.fi-filter-select:focus{border-color:#4A7C5E;box-shadow:0 0 0 2px rgba(74,124,94,.12)}
.fi-item{background:#fff;border-radius:12px;border:1.5px solid #e8e4dc;padding:16px;box-shadow:0 2px 8px rgba(0,0,0,.06)}
.fi-pending{border-left:4px solid #f59e0b}
.fi-published{border-left:4px solid #4A7C5E}
.fi-archived{border-left:4px solid #d1d5db;opacity:.7}
.fi-item-top{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:6px;flex-wrap:wrap}
.fi-item-title{font-size:14px;font-weight:700;color:#1E1B16;display:flex;align-items:center;gap:6px}
.fi-zap{display:inline-flex;align-items:center;color:#f59e0b;flex-shrink:0}
.fi-badge{font-size:10.5px;font-weight:700;padding:3px 10px;border-radius:20px;flex-shrink:0}
.fi-badge-wait{background:rgba(245,158,11,.1);color:#b45309;border:1px solid rgba(245,158,11,.25)}
.fi-badge-ok{background:rgba(74,124,94,.1);color:#4A7C5E;border:1px solid rgba(74,124,94,.25)}
.fi-badge-arc{background:#f3f4f6;color:#6b7280;border:1px solid #e5e7eb}
.fi-badge-refuse{background:rgba(220,38,38,.08);color:#991b1b;border:1px solid rgba(220,38,38,.25)}
.fi-item-content{font-size:12.5px;color:#5C5748;line-height:1.55;margin-bottom:8px}
.fi-item-meta{display:flex;flex-wrap:wrap;gap:10px;font-size:11px;color:#9C9484}
.fi-meta-ok{color:#4A7C5E;font-weight:600}
.fi-empty{display:flex;flex-direction:column;align-items:center;padding:48px 24px;background:rgba(255,255,255,.85);border-radius:14px;border:1px solid rgba(255,255,255,.7);text-align:center;gap:8px}
.fi-empty-icon{font-size:40px}
.fi-empty-title{font-size:15px;font-weight:700;color:#1E1B16}
.fi-empty-sub{font-size:12.5px;color:#9C9484;margin-bottom:8px}
.fi-modal{max-width:520px}

  /* ── RESPONSIVE DESIGN ── */
  /* Tablet - 1024px and below */
  @media(max-width:1024px){
    .grid-3-1,.grid-2{grid-template-columns:1fr}
    .panel-side{order:1}
    .panel{order:2}
    .circuit-steps{flex-direction:row;flex-wrap:wrap;justify-content:center;gap:16px}
    .circuit-step{flex:1;min-width:140px;text-align:center}
    .circuit-line{display:none}
    .kpi-row{grid-template-columns:repeat(2,1fr)}
    .ann-stat-row{flex-wrap:wrap;gap:8px}
    .ann-stat-bar{flex:1;min-width:120px}
    .ann-stat-cnt{margin-left:auto}
    .date-grid{grid-template-columns:repeat(2,1fr)}
    .fi-header{flex-direction:column;align-items:flex-start}
    .fi-header-left{width:100%}
    .fi-btn-new{width:100%;justify-content:center}
    .fi-item-top{flex-direction:column;gap:6px}
    .fi-item-meta{flex-direction:column;gap:4px}
    .quick-tools{flex-wrap:wrap}
    .quick-dropdown{width:100%}
    .quick-search{width:100%}
  }

  /* Mobile - 768px and below */
  @media(max-width:768px){
    .page-content{padding:14px}
    .page-heading h1{font-size:20px}
    .kpi-row{grid-template-columns:1fr 1fr;gap:10px}
    .kpi-card{padding:12px}
    .kpi-icon{font-size:20px}
    .kpi-value{font-size:20px}
    .kpi-label{font-size:11px}
    .tab-bar{overflow-x:auto;white-space:nowrap;-webkit-overflow-scrolling:touch}
    .tab{padding:10px 14px;font-size:12px;flex-shrink:0}
    .panel-head{flex-direction:column;align-items:flex-start;gap:10px}
    .panel-actions{width:100%;flex-wrap:wrap;gap:8px}
    .panel-actions button,.panel-actions a{flex:1;min-width:120px;text-align:center}
    .panel-count-badge{order:-1}
    .demande-item{padding:12px;flex-direction:column;gap:8px}
    .demande-acte-icon{width:44px;height:44px;font-size:18px;flex-shrink:0}
    .demande-info{width:100%}
    .demande-meta{width:100%;flex-direction:column;align-items:flex-start;gap:8px}
    .item-actions{width:100%;flex-wrap:wrap;gap:8px}
    .item-actions button{flex:1;min-width:80px}
    .bulk-check{margin-right:8px;flex-shrink:0}
    .ann-subtabs{flex-wrap:wrap;gap:6px}
    .ann-subtab{flex:1;min-width:80px;text-align:center;padding:8px 6px;font-size:11px}
    .ann-item{flex-direction:column;gap:10px;padding:12px}
    .ann-type-icon{width:38px;height:38px;font-size:16px;flex-shrink:0}
    .ann-item-body{width:100%}
    .ann-item-header{flex-wrap:wrap;gap:6px}
    .ann-item-right{width:100%;flex-wrap:wrap;gap:8px;justify-content:flex-start}
    .ann-item-right .badge{flex:1;text-align:center}
    .ann-item-right .item-actions{width:100%}
    .circuit-steps{flex-direction:column;gap:12px}
    .circuit-step{min-width:100%}
    .circuit-dot{margin:0 auto 8px}
    .circuit-text{text-align:center}
    .date-shell-head{flex-direction:column;align-items:flex-start;gap:8px}
    .date-shell-tools{width:100%;justify-content:flex-start}
    .date-history-head{flex-direction:column;align-items:flex-start;gap:8px}
    .date-card{padding:14px}
    .date-grid{grid-template-columns:1fr}
    .fi-list{gap:8px}
    .fi-item{padding:12px}
    .fi-item-title{font-size:13px}
    .fi-item-content{font-size:12px}
    .fi-empty{padding:32px 16px}
    .fi-empty-icon{font-size:32px}
    .fi-modal-box{margin:10px;max-height:calc(100vh - 20px);border-radius:12px}
    .fi-modal-head{padding:16px 18px}
    .fi-modal-body{padding:16px 18px}
    .fi-modal-foot{padding:12px 18px;flex-direction:column-reverse;gap:8px}
    .fi-btn-cancel,.fi-btn-submit{width:100%;text-align:center}
    .modal{margin:10px;max-height:calc(100vh - 20px);border-radius:12px}
    .modal-body{padding:18px 16px}
    .modal-head{padding:14px 16px}
    .modal-foot{padding:12px 16px;flex-direction:column-reverse;gap:8px}
    .btn-modal{width:100%;justify-content:center}
    .ann-type-grid{grid-template-columns:1fr}
    .pager{flex-wrap:wrap;gap:8px}
    .pager-btn{flex:1;min-width:80px}
    .tab-count{font-size:10px;padding:1px 5px}
    .empty-state svg{width:24px;height:24px}
    .empty-state span{font-size:13px}
    .ann-stat-row{flex-direction:column;align-items:flex-start;gap:6px}
    .ann-stat-bar{width:100%}
    .ann-stat-cnt{margin-left:0}
    .ann-recap-type{flex-direction:column;text-align:center;gap:10px}
    .fi-badge{font-size:9.5px;padding:2px 8px}
    .ann-modal-preview{padding:10px 12px}
    .fi-modal-notice{font-size:11px;padding:8px 12px}
  }

  /* Small mobile - 480px and below */
  @media(max-width:480px){
    .page-content{padding:10px}
    .kpi-row{grid-template-columns:1fr}
    .tab{padding:8px 10px;font-size:11px}
    .tab svg{width:12px;height:12px}
    .panel-actions button,.panel-actions a{min-width:100%;width:100%}
    .demande-acte-icon{width:40px;height:40px;font-size:16px}
    .item-actions button{min-width:100%;width:100%}
    .bulk-check{display:none}
    .ann-subtab{min-width:70px;padding:6px 4px;font-size:10px}
    .ann-type-icon{width:34px;height:34px;font-size:14px}
    .ann-item-right .badge{min-width:100%;width:100%}
    .fi-btn-new{padding:10px 14px;font-size:12px}
    .fi-item{padding:10px}
    .fi-modal-box{margin:5px}
    .fi-modal-head{padding:14px 16px}
    .fi-modal-body{padding:14px 16px}
    .fi-modal-foot{padding:10px 16px}
    .modal{margin:5px;max-height:calc(100vh - 10px)}
    .modal-body{padding:14px 12px}
    .modal-input,.modal-textarea,.modal-select{padding:10px 12px;font-size:13px}
    .btn-modal{padding:10px 16px;font-size:12px}
    .fi-input,.fi-textarea{height:40px;font-size:13px}
    .fi-btn-cancel,.fi-btn-submit{padding:10px 16px;font-size:12px}
    .circuit-step{font-size:11px}
    .circuit-dot{width:24px;height:24px}
    .date-card{padding:12px}
  }

  /* Ensure all cards/rows use full width on small screens */
  @media(max-width:768px){
    .panel,.panel-side{width:100%}
    .demande-item,.ann-item,.fi-item,.date-card{
      box-sizing:border-box;
      max-width:100%;
      overflow:hidden;
    }
    .demande-info,.ann-item-body,.fi-item-content{
      word-break:break-word;
      overflow-wrap:break-word;
    }
    .ann-item-msg,.demande-type,.ann-item-type{
      white-space:normal;
      overflow:hidden;
      text-overflow:ellipsis;
      max-width:100%;
    }
  }

/* ════════════════════════════════════
   MODALE DE DÉTAIL PARTAGÉE (ActeDetailsModal du Responsable Famille)
   Classes manquantes sur cette page pour que la modale partagée s'affiche
   correctement (défussions alignées sur la page Responsable Famille).
════════════════════════════════════ */
.modal-sub{font-size:12px;color:var(--text3);margin-top:3px}
.btn-mghost{padding:9px 18px;border-radius:8px;background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.btn-mghost:hover{background:#ECEAE4}
.btn-msubmit{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;border-radius:8px;background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;box-shadow:0 4px 14px rgba(124,58,237,.3);transition:all .2s}
.btn-msubmit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 20px rgba(124,58,237,.35)}
.btn-msubmit:disabled{opacity:.5;cursor:not-allowed}

/* ════════════════════════════════════
   FOND BLANC DOUX DES SURFACES DU FLUX (lisibilité sur le dégradé)
   Le fond .conductor-page (dégradé violet/bleu/jaune-vert) était trop vif
   derrière les surfaces translucides ou transparentes des flux unifiés
   (.demande, .uf-filters, .uf-pager, panneaux). Surcharge locale, scope
   .conductor-page : les pages Responsable Famille / Membre Famille ne sont
   pas impactées. Contraste texte conforme WCAG AA sur fond blanc.
════════════════════════════════════ */
.conductor-page .flux-panel{background:rgba(255,255,255,0.97);border:1px solid #e2e8f0;box-shadow:0 8px 24px rgba(15,23,42,.10)}
.conductor-page .demande{background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 1px 2px rgba(15,23,42,.04),0 4px 12px rgba(15,23,42,.05)}
.conductor-page .demande:last-child{border:1px solid #e2e8f0}
.conductor-page .uf-filters{background:#ffffff;border-bottom:1px solid #e2e8f0}
.conductor-page .pager,.conductor-page .uf-pager{background:#ffffff;border-top:1px solid #e2e8f0}
.conductor-page .demande-item:hover{background:rgba(241,245,249,.7)}
.conductor-page .uf-loading{box-shadow:0 4px 12px rgba(15,23,42,.12)}
`;

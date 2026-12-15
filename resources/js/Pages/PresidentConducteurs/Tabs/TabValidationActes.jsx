import { useState, useEffect, useRef } from "react";
import { Link, router } from "@inertiajs/react";
import axios from "axios";
import {
    formatProgrammeRow,
    programmeStatutLabel,
} from "../../Liturgie/forms/programmeObseques";
import { withBasePath } from "../../../Utils/urlHelper";
import { getStatusLabel } from "../../Liturgie/constants/workflowLabels";
import TabHistoriqueActes, { TYPE_OPTIONS as HISTORIQUE_TYPE_OPTIONS } from "./TabHistoriqueActes";
import useToast from "../../../Hooks/useToast";
import ToastContainer from "../../../Components/ToastContainer";
import {
    CheckCircle, XCircle, Clock, FileText,
    ChevronDown, ChevronUp, AlertCircle, Send, RotateCcw,
    User, BookOpen, Calendar, Hash, Bell, RefreshCw, Search,
    Eye, Download, AlertTriangle, Sparkles,
} from "lucide-react";

/* ─── Helpers ────────────────────────────────────────── */
const isSacrement = acte => ['bapteme', 'premiere_communion', 'bapteme_premiere_communion'].includes(acte.type_acte);
const TYPE_LABELS = {
    bapteme_premiere_communion: "Baptême + Première communion",
    bapteme:            "Baptême",
    mariage:            "Mariage",
    naissance:          "Naissance",
    deces:              "Décès",
    premiere_communion: "1ère Communion",
    grace:              "Action de grâce",
    priere:             "Prière d'intercession",
    generale:           "Prière générale",
    annonce:            "Annonce",
    annonce_liturgique: "Annonce liturgique",
    felicitations:      "Félicitations",
};

const TYPE_COLORS = {
    bapteme:            { bg: "#eff6ff", border: "#bfdbfe", text: "#1d4ed8" },
    mariage:            { bg: "#fdf4ff", border: "#e9d5ff", text: "#7c3aed" },
    naissance:          { bg: "#f0fdf4", border: "#bbf7d0", text: "#166534" },
    deces:              { bg: "#fef2f2", border: "#fecaca", text: "#991b1b" },
    premiere_communion: { bg: "#fffbeb", border: "#fde68a", text: "#92400e" },
    default:            { bg: "#f8fafc", border: "#e2e8f0", text: "#475569" },
};

function typeColor(type) {
    return TYPE_COLORS[type] || TYPE_COLORS.default;
}

function prettyDateHeure(val) {
    if (!val) return "—";
    const d = new Date(val);
    if (isNaN(d)) return val;
    return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric" })
        + " à " + d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });
}

function heureCulteLabel(val) {
    if (!val) return "—";
    const v = String(val).toLowerCase().trim();
    if (/^0?7\s*[h:]\s*30/.test(v)) return "Culte de 07h30";
    if (/^0?9\s*[h:]\s*30/.test(v)) return "Culte de 09h30";
    return String(val);
}

function prettyDate(val) {
    if (!val) return "—";
    const d = new Date(val);
    if (isNaN(d)) return val;
    return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "long", year: "numeric" });
}

function Pagination({ paginator, onPage }) {
    if (!paginator?.last_page || paginator.last_page <= 1) return null;
    const prev = paginator.prev_page_url;
    const next = paginator.next_page_url;
    return (
        <div className="flex items-center justify-center gap-3 mt-4">
            <button
                disabled={!prev}
                onClick={() => prev && onPage(prev)}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
            >
                ← Précédent
            </button>
            <span className="text-xs text-gray-500 font-medium">
                Page {paginator.current_page} / {paginator.last_page}
            </span>
            <button
                disabled={!next}
                onClick={() => next && onPage(next)}
                className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium rounded-lg border border-gray-300 bg-white text-gray-700 hover:bg-gray-50 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
            >
                Suivant →
            </button>
        </div>
    );
}

/* ─── ActeCard ────────────────────────────────────────── */
function ActeCard({ acte, onValidate, onRefuse, isProcessing, selected, onToggleSelect }) {
    const { error } = useToast();
    const [expanded, setExpanded] = useState(false);
    const [motifRefus, setMotifRefus] = useState("");
    const [showRefuseForm, setShowRefuseForm] = useState(false);
    const [commentaireValidation, setCommentaireValidation] = useState("");
    const [showValidateForm, setShowValidateForm] = useState(false);
    const [programmeBusy, setProgrammeBusy] = useState(false);
    const [showDetailModal, setShowDetailModal] = useState(false);

    const toggleProgrammeCloture = async () => {
        const clos =
            String(acte.details?.programme_statut || "OUVERT").toUpperCase() === "CLOS";
        try {
            setProgrammeBusy(true);
            await axios.post(
                withBasePath(
                    "",
                    `/president-conducteurs/liturgie/${acte.id}/programme/cloture`,
                ),
                { action: clos ? "REOUVRIR" : "CLOTURER" },
            );
            router.reload({ only: ["actes"] });
        } catch (e) {
            error(
                e?.response?.data?.message ||
                    "Échec de l'opération sur le programme d'obsèques.",
            );
        } finally {
            setProgrammeBusy(false);
        }
    };

    const type = (acte.type_acte || "").toLowerCase();
    const col = typeColor(type);
    const membre = acte.membre;
    const conducteurName = acte.conducteur
        ? `${acte.conducteur.prenom || ""} ${acte.conducteur.nom || ""}`.trim()
        : "—";

    // Check if acte is at Bureau des Conducteurs level
    const isAtBureau = acte.statut === "TRANSMISE_AU_BUREAU_CONDUCTEUR";

    const handleValidate = () => {
        onValidate(acte.id, commentaireValidation);
        setShowValidateForm(false);
        setCommentaireValidation("");
    };

    const handleRefuse = () => {
        if (!motifRefus.trim()) return;
        onRefuse(acte.id, motifRefus);
        setShowRefuseForm(false);
        setMotifRefus("");
    };

    return (
        <>
        <div
            className={`bg-white rounded-xl shadow-sm border overflow-hidden transition-shadow hover:shadow-md ${selected ? "ring-2 ring-purple-400" : ""}`}
            style={{ borderColor: selected ? "#a78bfa" : col.border }}
        >
            {/* Header */}
            <div
                className="flex items-start justify-between p-4 gap-3"
                style={{ borderBottom: `1px solid ${selected ? "#a78bfa" : col.border}` }}
            >
                <div className="flex items-start gap-3 flex-1 min-w-0">
                    {/* Checkbox sélection groupée */}
                    <label className="flex-shrink-0 mt-0.5 cursor-pointer" onClick={e => e.stopPropagation()}>
                        <input
                            type="checkbox"
                            disabled={isSacrement(acte)}
                            title={isSacrement(acte) ? "Validation par liste de classe dans le module sacrements" : undefined}
                            checked={!!selected}
                            onChange={() => onToggleSelect(acte.id)}
                            className="w-4 h-4 rounded border-gray-300 text-purple-600 cursor-pointer accent-purple-600"
                        />
                    </label>
                    <span
                        className="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold flex-shrink-0"
                        style={{ background: col.bg, color: col.text, border: `1px solid ${col.border}` }}
                    >
                        <BookOpen size={11} />
                        {TYPE_LABELS[type] || type}
                    </span>

                    <div className="min-w-0">
                        <div className="flex items-center gap-2 flex-wrap">
                            <span className="font-bold text-gray-900 text-sm">
                                {membre ? `${membre.prenom} ${membre.nom}` : "—"}
                            </span>
                            {acte.reference && (
                                <span className="text-xs text-gray-400 font-mono">#{acte.reference}</span>
                            )}
                        </div>
                        <div className="flex items-center gap-3 mt-1 flex-wrap text-xs text-gray-500">
                            {acte.classe && (
                                <span className="flex items-center gap-1">
                                    <User size={10} />
                                    {acte.classe.nom}
                                </span>
                            )}
                            {conducteurName !== "—" && (
                                <span className="flex items-center gap-1">
                                    <Hash size={10} />
                                    Cond. : {conducteurName}
                                </span>
                            )}
                            {acte.date_souhaitee && (
                                <span className="flex items-center gap-1">
                                    <Calendar size={10} />
                                    {prettyDate(acte.date_souhaitee)}
                                </span>
                            )}
                        </div>
                    </div>
                </div>

                <button
                    onClick={() => setExpanded(!expanded)}
                    className="text-gray-400 hover:text-gray-700 flex-shrink-0 transition-colors"
                >
                    {expanded ? <ChevronUp size={18} /> : <ChevronDown size={18} />}
                </button>
            </div>

            {/* Détails expandable */}
            {expanded && acte.details && Object.keys(acte.details).length > 0 && (
                <div className="px-4 py-3 bg-gray-50 text-xs text-gray-600 border-b border-gray-100">
                    <div className="font-semibold text-gray-700 mb-2 flex items-center gap-1">
                        <FileText size={12} /> Détails
                    </div>
                    <div className="grid grid-cols-2 gap-x-4 gap-y-1">
                        {Object.entries(acte.details)
                            .filter(([k]) => ![
                                "fiche_conducteur_envoye",
                                "fiche_pasteur_envoyee",
                                "programme_evenements",
                                "programme_clos_par_id",
                            ].includes(k))
                            .slice(0, 10)
                            .map(([k, v]) => (
                                <div key={k} className="flex gap-1">
                                    <span className="text-gray-400 capitalize">{k.replace(/_/g, " ")} :</span>
                                    <span className="font-medium text-gray-700 truncate">
                                        {typeof v === "object" ? JSON.stringify(v) : String(v || "—")}
                                    </span>
                                </div>
                            ))}
                    </div>

                    {type === "deces" &&
                        Array.isArray(acte.details.programme_evenements) &&
                        acte.details.programme_evenements.length > 0 && (
                            <div className="mt-3 border-t border-gray-200 pt-2">
                                <div className="mb-1 flex items-center justify-between">
                                    <span className="font-semibold text-gray-700">
                                        Programme d'obsèques —{" "}
                                        {programmeStatutLabel(acte.details.programme_statut)}
                                        {acte.details.programme_clos_par_nom
                                            ? ` (par ${acte.details.programme_clos_par_nom})`
                                            : ""}
                                    </span>
                                    <button
                                        type="button"
                                        disabled={programmeBusy}
                                        onClick={toggleProgrammeCloture}
                                        className="rounded-lg border border-purple-300 px-2 py-1 text-[11px] font-semibold text-purple-700 hover:bg-purple-50 disabled:opacity-50"
                                    >
                                        {String(acte.details.programme_statut || "OUVERT").toUpperCase() === "CLOS"
                                            ? "Ré-ouvrir"
                                            : "Clôturer"}
                                    </button>
                                </div>
                                <ul className="list-disc pl-4">
                                    {acte.details.programme_evenements.map((ev, i) => (
                                        <li key={i} className="text-gray-700">
                                            {formatProgrammeRow(ev)}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                </div>
            )}

            {/* Note conducteur */}
            {expanded && acte.historiques?.length > 0 && (
                <div className="px-4 py-3 bg-blue-50 text-xs border-b border-blue-100">
                    <div className="font-semibold text-blue-700 mb-1">Note du conducteur</div>
                    {acte.historiques
                        .filter((h) => h.acteur?.role === "conducteur")
                        .slice(-1)
                        .map((h) => (
                            <p key={h.id} className="text-blue-600 italic">
                                {h.commentaire || "Aucune note."}
                            </p>
                        ))}
                </div>
            )}

            {/* Actions */}
            <div className="p-4 flex flex-col gap-3">
                {isSacrement(acte) ? <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-emerald-50 p-3">
                    <p className="text-sm text-emerald-900">Cette inscription se valide avec la liste de sa classe, après contrôle du conducteur.</p>
                    <Link href={withBasePath('', `/sacrements${acte.campagne_id ? `?campagne_id=${acte.campagne_id}` : ''}#listes-transmises`)} className="rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white">Examiner et valider la liste → Pasteur</Link>
                </div> : !showRefuseForm && !showValidateForm ? (
                    <div className="flex items-center gap-2 flex-wrap">
                        {/* Voir détails complets */}
                        <button
                            onClick={() => setShowDetailModal(true)}
                            className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium border border-gray-300 text-gray-700 bg-white rounded-lg hover:bg-gray-50 transition-colors"
                        >
                            <Eye size={13} /> Voir détails complets
                        </button>

                        {isAtBureau && (
                            <>
                                {/* Valider et transmettre au Pasteur */}
                                <button
                                    onClick={() => setShowValidateForm(true)}
                                    disabled={isProcessing}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-purple-700 text-white rounded-lg hover:bg-purple-800 transition-colors disabled:opacity-50 shadow-sm"
                                >
                                    <Send size={14} />
                                    {isProcessing ? "Traitement..." : "Valider → Pasteur"}
                                </button>

                                {/* Refuser (avec motif) */}
                                <button
                                    onClick={() => setShowRefuseForm(true)}
                                    disabled={isProcessing}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-red-50 text-red-700 border border-red-200 rounded-lg hover:bg-red-100 transition-colors disabled:opacity-50"
                                >
                                    <XCircle size={14} /> Refuser
                                </button>
                            </>
                        )}

                        {!isAtBureau && (
                            <>
                                <a
                                    href={withBasePath(
                                        "",
                                        ["grace", "priere"].includes(type)
                                            ? `/president-conducteurs/liturgie/${acte.id}/fiche-priere?preview=1`
                                            : `/president-conducteurs/liturgie/${acte.id}/fiche-conducteur?preview=1`,
                                    )}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium border border-gray-300 text-gray-700 bg-white rounded-lg hover:bg-gray-50 transition-colors"
                                >
                                    <FileText size={13} />{" "}
                                    {["grace", "priere"].includes(type)
                                        ? "Fiche prière"
                                        : "Fiche conducteur"}
                                </a>

                                <div className="flex items-center gap-2 ml-auto">
                                    <button
                                        onClick={() => setShowRefuseForm(true)}
                                        disabled={isProcessing}
                                        className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-red-50 text-red-700 border border-red-200 rounded-lg hover:bg-red-100 transition-colors disabled:opacity-50"
                                    >
                                        <XCircle size={14} /> Refuser
                                    </button>
                                    <button
                                        onClick={() => setShowValidateForm(true)}
                                        disabled={isProcessing}
                                        className="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold bg-purple-700 text-white rounded-lg hover:bg-purple-800 transition-colors disabled:opacity-50 shadow-sm"
                                    >
                                        <Send size={14} />
                                        {isProcessing ? "Traitement..." : "Valider → Pasteur"}
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                ) : showValidateForm ? (
                    <div className="space-y-2">
                        <label className="block text-xs font-semibold text-purple-700">
                            Motivation{" "}
                            <span className="text-gray-400 font-normal">(optionnel)</span>
                        </label>
                        <textarea
                            value={commentaireValidation}
                            onChange={(e) => setCommentaireValidation(e.target.value)}
                            rows={3}
                            placeholder="Ajouter une note pour le pasteur (facultatif)..."
                            className="w-full text-sm border border-purple-300 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-purple-300 resize-none"
                        />
                        <div className="flex items-center gap-2 justify-end">
                            <button
                                onClick={() => { setShowValidateForm(false); setCommentaireValidation(""); }}
                                className="px-3 py-1.5 text-xs font-medium text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50"
                            >
                                Annuler
                            </button>
                            <button
                                onClick={handleValidate}
                                disabled={isProcessing}
                                className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold bg-purple-700 text-white rounded-lg hover:bg-purple-800 transition-colors disabled:opacity-50"
                            >
                                <Send size={13} />
                                {isProcessing ? "Traitement..." : "Confirmer → Pasteur"}
                            </button>
                        </div>
                    </div>
                ) : (
                    <div className="space-y-2">
                        <label className="block text-xs font-semibold text-red-700">
                            Motif du refus <span className="text-red-500">*</span>
                        </label>
                        <textarea
                            value={motifRefus}
                            onChange={(e) => setMotifRefus(e.target.value)}
                            rows={3}
                            placeholder="Expliquer le motif du refus..."
                            className="w-full text-sm border border-red-300 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-red-300 resize-none"
                        />
                        <div className="flex items-center gap-2 justify-end">
                            <button
                                onClick={() => { setShowRefuseForm(false); setMotifRefus(""); }}
                                className="px-3 py-1.5 text-xs font-medium text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50"
                            >
                                Annuler
                            </button>
                            <button
                                onClick={handleRefuse}
                                disabled={isProcessing || !motifRefus.trim()}
                                className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50"
                            >
                                <XCircle size={13} /> Confirmer le refus
                            </button>
                        </div>
                    </div>
                )}
            </div>
        </div>
        {showDetailModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50" onClick={() => setShowDetailModal(false)}>
                    <div className="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto" onClick={e => e.stopPropagation()}>
                        <div className="flex items-center justify-between p-4 border-b border-gray-200 sticky top-0 bg-white z-10 rounded-t-2xl">
                            <div>
                                <h3 className="text-lg font-bold text-gray-900">Détails complets de l'acte</h3>
                                <p className="text-sm text-gray-500">{TYPE_LABELS[type] || type} — {membre ? `${membre.prenom} ${membre.nom}` : "—"}</p>
                            </div>
                            <button onClick={() => setShowDetailModal(false)} className="text-gray-400 hover:text-gray-600 text-2xl leading-none p-1">×</button>
                        </div>
                        <div className="p-4 space-y-4">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Demandeur</label>
                                    <p className="font-medium text-gray-900">{acte.createur ? `${acte.createur.prenom} ${acte.createur.nom}` : (membre ? `${membre.prenom} ${membre.nom}` : "—")}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Demande soumise le</label>
                                    <p className="font-medium text-gray-900">{prettyDateHeure(acte.created_at)}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Heure du culte</label>
                                    <p className="font-medium text-gray-900">{heureCulteLabel(acte.details?.heure_culte)}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Candidat</label>
                                    <p className="font-medium text-gray-900">{membre ? `${membre.prenom} ${membre.nom}` : "—"}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Famille</label>
                                    <p className="font-medium text-gray-900">{acte.family?.nom || acte.membre?.family?.nom || acte.famille?.nom || "—"}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Classe</label>
                                    <p className="font-medium text-gray-900">{acte.classe?.nom || "—"}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Conducteur</label>
                                    <p className="font-medium text-gray-900">{conducteurName}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Type d'acte</label>
                                    <p className="font-medium text-gray-900">{TYPE_LABELS[type] || type}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Référence</label>
                                    <p className="font-medium text-gray-900 font-mono text-sm">{acte.reference || `ACTE-${acte.id}`}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Date souhaitée</label>
                                    <p className="font-medium text-gray-900">{prettyDate(acte.date_souhaitee)}</p>
                                </div>
                                <div>
                                    <label className="text-xs font-medium text-gray-500">Statut</label>
                                    <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold" style={{ background: col.bg, color: col.text, border: `1px solid ${col.border}` }}>
                                        {getStatusLabel(acte.statut)}
                                    </span>
                                </div>
                            </div>

                            {Array.isArray(acte.historiques) && acte.historiques.length > 0 && (
                                <div className="border-t border-gray-200 pt-4">
                                    <h4 className="font-semibold text-gray-900 mb-3 flex items-center gap-2"><Clock size={16} /> Historique du dossier</h4>
                                    <ol className="space-y-2">
                                        {[...acte.historiques]
                                            .sort((a, b) => String(a.created_at || "").localeCompare(String(b.created_at || "")))
                                            .map((h) => (
                                                <li key={h.id} className="bg-gray-50 rounded-lg p-3 text-sm">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="font-medium text-gray-900">
                                                            {h.statut_precedent ? `${getStatusLabel(h.statut_precedent)} → ` : ""}{getStatusLabel(h.statut_nouveau)}
                                                        </span>
                                                        <span className="text-xs text-gray-500">{prettyDateHeure(h.created_at)}</span>
                                                    </div>
                                                    <div className="text-xs text-gray-600 mt-1">
                                                        Par {h.acteur ? `${h.acteur.prenom} ${h.acteur.nom}` : "—"}
                                                        {h.commentaire ? ` · ${h.commentaire}` : ""}
                                                    </div>
                                                </li>
                                            ))}
                                    </ol>
                                </div>
                            )}

                            {acte.details && Object.keys(acte.details).length > 0 && (
                                <div className="border-t border-gray-200 pt-4">
                                    <h4 className="font-semibold text-gray-900 mb-3 flex items-center gap-2"><FileText size={16} /> Informations renseignées</h4>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        {Object.entries(acte.details)
                                            .filter(([k]) => ![
                                                "fiche_conducteur_envoye",
                                                "fiche_pasteur_envoyee",
                                                "programme_evenements",
                                                "programme_clos_par_id",
                                            ].includes(k))
                                            .map(([k, v]) => (
                                                <div key={k} className="bg-gray-50 rounded-lg p-3">
                                                    <label className="text-xs font-medium text-gray-500 capitalize">{k.replace(/_/g, " ")}</label>
                                                    <p className="text-sm font-medium text-gray-900 break-words mt-1">{typeof v === "object" ? JSON.stringify(v) : String(v || "—")}</p>
                                                </div>
                                            ))}
                                    </div>
                                </div>
                            )}

                            {type === "bapteme" || type === "premiere_communion" || type === "bapteme_premiere_communion" ? (
                                <div className="border-t border-gray-200 pt-4">
                                    <h4 className="font-semibold text-gray-900 mb-3 flex items-center gap-2"><AlertTriangle size={16} className="text-amber-600" /> Parents / Parrain / Marraine</h4>
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                        {['parents', 'parrain', 'marraine'].map(field => (
                                            <div key={field} className="bg-gray-50 rounded-lg p-3">
                                                <label className="text-xs font-medium text-gray-500 capitalize">{field}</label>
                                                <p className="text-sm font-medium text-gray-900 break-words mt-1">{acte.details?.[field] || "—"}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : null}

                            {type === "mariage" ? (
                                <div className="border-t border-gray-200 pt-4">
                                    <h4 className="font-semibold text-gray-900 mb-3 flex items-center gap-2">Conjoints / Témoins</h4>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        {['conjoint_1', 'conjoint_2', 'temoin_homme', 'temoin_femme'].map(field => (
                                            <div key={field} className="bg-gray-50 rounded-lg p-3">
                                                <label className="text-xs font-medium text-gray-500 capitalize">{field.replace(/_/g, " ")}</label>
                                                <p className="text-sm font-medium text-gray-900 break-words mt-1">{acte.details?.[field] || "—"}</p>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : null}

                            {acte.indicateurs && (
                                <div className="border-t border-gray-200 pt-4 bg-green-50 rounded-lg p-4">
                                    <h4 className="font-semibold text-green-900 mb-3 flex items-center gap-2">Indicateurs FIMECO & Assiduité</h4>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                                        <div>
                                            <label className="text-xs font-medium text-green-700">FIMECO familiale</label>
                                            <p className="font-medium text-gray-900">{acte.indicateurs.fimeco?.statut || "Non renseignée"}</p>
                                        </div>
                                        <div>
                                            <label className="text-xs font-medium text-green-700">Assiduité</label>
                                            <p className="font-medium text-gray-900">{acte.indicateurs.assiduite?.taux ? `${acte.indicateurs.assiduite.presents} présences, ${acte.indicateurs.assiduite.absents} absences, ${acte.indicateurs.assiduite.taux}%` : "Non renseignée"}</p>
                                        </div>
                                    </div>
                                </div>
                            )}

                            {acte.piecesJointes && acte.piecesJointes.length > 0 && (
                                <div className="border-t border-gray-200 pt-4">
                                    <h4 className="font-semibold text-gray-900 mb-3 flex items-center gap-2"><Download size={16} /> Pièces jointes ({acte.piecesJointes.length})</h4>
                                    <div className="space-y-2">
                                        {acte.piecesJointes.map(piece => (
                                            <a key={piece.id} href={piece.url} target="_blank" rel="noopener noreferrer" className="flex items-center gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                                                <Download size={20} className="text-green-700 shrink-0" />
                                                <span className="text-sm font-medium text-gray-900 truncate">{piece.nom}</span>
                                                <span className="text-xs text-green-700">Consulter →</span>
                                            </a>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {acte.ficheUrl && (
                                <div className="border-t border-gray-200 pt-4">
                                    <a href={acte.ficheUrl} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-2 px-4 py-2 bg-purple-700 text-white rounded-lg hover:bg-purple-800 transition-colors font-semibold text-sm">
                                        <FileText size={16} /> Voir la fiche PDF
                                    </a>
                                </div>
                            )}

                            <div className="border-t border-gray-200 pt-4 flex justify-end gap-2">
                                <button onClick={() => setShowDetailModal(false)} className="px-4 py-2 text-sm font-medium text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                                    Fermer
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}

/* ─── HistoriqueCard ──────────────────────────────────── */
function HistoriqueCard({ item }) {
    const isValidated = item.statut === "TRANSMISE_AU_PASTEUR";
    const type = (item.type_acte || "").toLowerCase();
    const col = typeColor(type);

    // Types qui ont une fiche conducteur
    const hasFicheConducteur = ['naissance', 'deces', 'bapteme', 'mariage', 'premiere_communion', 'bapteme_premiere_communion'].includes(type);
    // Types qui ont une fiche prière
    const hasFichePriere = ['grace', 'priere'].includes(type);

    return (
        <div
            className="bg-white rounded-lg border p-3 flex items-start gap-3"
            style={{ borderColor: col.border }}
        >
            <div className={`flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center ${
                isValidated ? "bg-green-100 text-green-600" : "bg-red-100 text-red-600"
            }`}>
                {isValidated ? <CheckCircle size={16} /> : <XCircle size={16} />}
            </div>
            <div className="min-w-0 flex-1">
                <div className="flex items-center gap-2 flex-wrap">
                    <span className="font-semibold text-gray-900 text-sm">
                        {item.membre ? `${item.membre.prenom} ${item.membre.nom}` : "—"}
                    </span>
                    <span
                        className="text-xs px-2 py-0.5 rounded-full"
                        style={{ background: col.bg, color: col.text }}
                    >
                        {TYPE_LABELS[type] || type}
                    </span>
                </div>
                <div className="text-xs text-gray-500 mt-0.5">
                    {isValidated ? "Transmis au Pasteur" : "Refusé par le Bureau"}
                    {item.validated_at && (
                        <span className="ml-2">{prettyDate(item.validated_at)}</span>
                    )}
                </div>
                {item.commentaire && (
                    <p className="text-xs text-gray-500 italic mt-0.5 truncate">
                        &ldquo;{item.commentaire}&rdquo;
                    </p>
                )}
                {/* Lien vers la fiche PDF pour les actes concernés */}
                {(hasFicheConducteur || hasFichePriere) && (
                    <a
                        key={item.id}
                        href={hasFichePriere
                            ? withBasePath("", `/president-conducteurs/liturgie/${item.id}/fiche-priere?preview=1`)
                            : withBasePath("", `/president-conducteurs/liturgie/${item.id}/fiche-conducteur?preview=1`)}
                        target="_blank"
                        rel="noopener noreferrer"
                        className="inline-flex items-center gap-1 mt-2 px-3 py-1.5 text-xs font-medium border border-blue-300 text-blue-700 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors"
                    >
                        <FileText size={11} />
                        {hasFichePriere ? "Voir la fiche prière" : "Voir la fiche PDF"}
                    </a>
                )}
            </div>
        </div>
    );
}

/* ─── Onglet Validation des actes ─────────────────────── */
export default function TabValidationActes({
    actes,
    historique = {},
    pendingCount = 0,
    validatedCount = 0,
    refusedCount = 0,
    kpisActes = null,
    listesSacrements = [],
    historiqueClasses = [],
}) {
    // KPIs calculés côté serveur sur le DERNIER statut de chaque acte.
    // Repli sur les anciens compteurs si la prop n'est pas fournie.
    const kpis = kpisActes ?? { en_cours: pendingCount, succes: validatedCount, echec: refusedCount };
    const [localActes, setLocalActes] = useState(actes?.data ?? []);
    const [localPaginator, setLocalPaginator] = useState(actes);
    const [localHistorique, setLocalHistorique] = useState(historique?.data ?? []);
    const [localHistoriquePaginator, setLocalHistoriquePaginator] = useState(historique);
    const [processing, setProcessing] = useState(false);
    const { success, error, info, toasts, removeToast } = useToast();
    const [activeSubTab, setActiveSubTab] = useState("pending");
    const [selectedIds, setSelectedIds] = useState(new Set());
    const [newRequestsCount, setNewRequestsCount] = useState(0);
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [historiqueSearch, setHistoriqueSearch] = useState(() => new URLSearchParams(window.location.search).get("historique_search") || "");
    // Mêmes filtres que « Suivi des actes » : type, statut, classe (appliqués côté serveur)
    const [historiqueFiltres, setHistoriqueFiltres] = useState(() => {
        const p = new URLSearchParams(window.location.search);
        return {
            historique_type: p.get("historique_type") || "",
            historique_statut: p.get("historique_statut") || "",
            historique_classe_id: p.get("historique_classe_id") || "",
        };
    });
    const historiqueCle = JSON.stringify({ historiqueSearch, ...historiqueFiltres });
    const lastHistoriqueSearch = useRef(historiqueCle);
    const lastKnownCount = useRef(pendingCount);
    const pollingRef = useRef(null);

    // Bulk refuse modal state
    const [showBulkRefuseModal, setShowBulkRefuseModal] = useState(false);
    const [bulkRefuseMotif, setBulkRefuseMotif] = useState("");
    const [bulkRefuseIds, setBulkRefuseIds] = useState([]);

    // Individual candidate refuse modal state (for listesSacrements)
    const [showCandidateRefuseModal, setShowCandidateRefuseModal] = useState(false);
    const [candidateRefuseMotif, setCandidateRefuseMotif] = useState("");
    const [candidateRefuseData, setCandidateRefuseData] = useState(null); // { listeId, candidatId, candidatNom }

    // Sync local state when Inertia reloads props
    useEffect(() => {
        const incoming = actes?.data ?? [];
        const newPending = pendingCount;

        // Detect new requests since last check
        if (newPending > lastKnownCount.current) {
            const diff = newPending - lastKnownCount.current;
            setNewRequestsCount((prev) => prev + diff);
        }
        lastKnownCount.current = newPending;
        setLocalActes(incoming);
        setLocalPaginator(actes);
        setLocalHistorique(historique?.data ?? []);
        setLocalHistoriquePaginator(historique);
        setIsRefreshing(false);
        setSelectedIds(new Set());
    }, [pendingCount, actes, historique]);

    // Poll every 30 seconds for new requests
    useEffect(() => {
        pollingRef.current = setInterval(() => {
            router.reload({
                only: ["actes", "pendingCount", "validatedCount", "refusedCount", "historique", "statsActes"],
                preserveState: true,
            });
        }, 30000);

        return () => {
            if (pollingRef.current) clearInterval(pollingRef.current);
        };
    }, []);

    const handleManualRefresh = () => {
        setIsRefreshing(true);
        router.reload({
            only: ["actes", "pendingCount", "validatedCount", "refusedCount", "historique", "statsActes"],
            preserveState: true,
        });
    };

    const handlePageChange = (url) => {
        router.get(url, {}, {
            preserveState: true,
            onSuccess: (page) => {
                const freshActes = page.props.actes;
                setLocalActes(freshActes?.data ?? []);
                setLocalPaginator(freshActes);
                setSelectedIds(new Set());
            },
        });
    };

    const handleHistoriquePageChange = (url) => {
        router.get(url, {}, {
            preserveState: true,
            onSuccess: (page) => {
                const freshHistorique = page.props.historique;
                setLocalHistorique(freshHistorique?.data ?? []);
                setLocalHistoriquePaginator(freshHistorique);
            },
        });
    };

    // Recherche dans l'historique (débounce 400ms)
    useEffect(() => {
        if (historiqueCle === lastHistoriqueSearch.current) return;
        const handle = setTimeout(() => {
            lastHistoriqueSearch.current = historiqueCle;
            const params = Object.fromEntries(new URLSearchParams(window.location.search));
            delete params.historique_page;
            router.get(window.location.pathname, { ...params, historique_search: historiqueSearch, ...historiqueFiltres }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ["historique"],
                onSuccess: (page) => {
                    const freshHistorique = page.props.historique;
                    setLocalHistorique(freshHistorique?.data ?? []);
                    setLocalHistoriquePaginator(freshHistorique);
                },
            });
        }, 400);

        return () => clearTimeout(handle);
    }, [historiqueCle]); // eslint-disable-line react-hooks/exhaustive-deps

    const refreshAfterDecision = () => new Promise(resolve => {
        router.reload({
            only: ["actes", "pendingCount", "validatedCount", "refusedCount", "historique", "statsActes"],
            preserveState: true,
            preserveScroll: true,
            onFinish: resolve,
        });
    });

    const handleValidate = async (id, commentaire = "") => {
        try {
            setProcessing(true);
            await axios.post(
                withBasePath("", `/president-conducteurs/liturgie/${id}/transition`),
                { statut: "TRANSMISE_AU_PASTEUR", commentaire }
            );
            setLocalActes((prev) => prev.filter((a) => a.id !== id));
            success("✅ Acte validé et transmis au Pasteur.");
        } catch (e) {
            error(e?.response?.data?.message || "Erreur lors de la validation.");
        } finally {
            await refreshAfterDecision();
            setProcessing(false);
        }
    };

    const handleRefuse = async (id, motif) => {
        try {
            setProcessing(true);
            await axios.post(
                withBasePath("", `/president-conducteurs/liturgie/${id}/transition`),
                { statut: "REFUSEE_PAR_BUREAU_CONDUCTEUR", commentaire: motif }
            );
            setLocalActes((prev) => prev.filter((a) => a.id !== id));
            info("Acte refusé par le Bureau des Conducteurs.");
        } catch (e) {
            error(e?.response?.data?.message || "Erreur lors du refus.");
        } finally {
            await refreshAfterDecision();
            setProcessing(false);
        }
    };

    // Handler pour refuser un candidat individuel dans les listes de sacrements
    const handleCandidateRefuse = async (listeId, candidatId, motif) => {
        try {
            setProcessing(true);
            await router.post(
                withBasePath("", `/sacrements/listes/${listeId}/candidats/${candidatId}/refuser`),
                { motif },
                {
                    preserveState: true,
                    onSuccess: () => {
                        success("Candidat refusé avec succès.");
                        setShowCandidateRefuseModal(false);
                        setCandidateRefuseMotif("");
                        setCandidateRefuseData(null);
                    },
                    onError: (errors) => {
                        error(errors.motif?.[0] || "Erreur lors du refus du candidat.");
                    },
                }
            );
        } catch (e) {
            error(e?.response?.data?.message || "Erreur lors du refus du candidat.");
        } finally {
            setProcessing(false);
        }
    };

    // Ouvre la modale de refus pour un candidat
    const openCandidateRefuseModal = (listeId, candidatId, candidatNom) => {
        setCandidateRefuseData({ listeId, candidatId, candidatNom });
        setCandidateRefuseMotif("");
        setShowCandidateRefuseModal(true);
    };

    const handleViewDetails = (acte) => {
        // Open a modal with all details
        const details = {
            candidat: acte.membre ? `${acte.membre.prenom} ${acte.membre.nom}` : "—",
            famille: acte.family?.nom || acte.membre?.family?.nom || "—",
            classe: acte.classe?.nom || "—",
            conducteur: acte.conducteur ? `${acte.conducteur.prenom} ${acte.conducteur.nom}` : "—",
            type: TYPE_LABELS[(acte.type_acte || "").toLowerCase()] || acte.type_acte,
            parents: acte.details?.parents || "—",
            parrain: acte.details?.parrain || "—",
            marraine: acte.details?.marraine || "—",
            fimeco: acte.details?.fimeco || "—",
            assiduite: acte.details?.assiduite || "—",
            piecesJointes: acte.piecesJointes || [],
            ficheUrl: ["grace", "priere"].includes((acte.type_acte || "").toLowerCase())
                ? withBasePath("", `/president-conducteurs/liturgie/${acte.id}/fiche-priere?preview=1`)
                : withBasePath("", `/president-conducteurs/liturgie/${acte.id}/fiche-conducteur?preview=1`),
        };
        info(`Détails complets:\n\nCandidat: ${details.candidat}\nFamille: ${details.famille}\nClasse: ${details.classe}\nConducteur: ${details.conducteur}\nType: ${details.type}\nParents: ${details.parents}\nParrain: ${details.parrain}\nMarraine: ${details.marraine}\n\n[Cliquez sur "Voir détails complets" dans la carte pour ouvrir la modale complète]`);
        // TODO: Open a proper modal with all details
    };

    const toggleSelect = (id) =>
        setSelectedIds((prev) => {
            const n = new Set(prev);
            n.has(id) ? n.delete(id) : n.add(id);
            return n;
        });

    const selectableActes = localActes.filter(a => !isSacrement(a));
    const toggleSelectAll = () => {
        if (selectedIds.size === selectableActes.length && selectableActes.length > 0) {
            setSelectedIds(new Set());
        } else {
            setSelectedIds(new Set(selectableActes.map((a) => a.id)));
        }
    };

    const allSelected = selectableActes.length > 0 && selectedIds.size === selectableActes.length;

    const handleBulkValidate = async () => {
        const ids = Array.from(selectedIds).filter(id => selectableActes.some(a => a.id === id));
        if (!ids.length) return;
        try {
            setProcessing(true);
            for (const id of ids) {
                await axios.post(
                    withBasePath("", `/president-conducteurs/liturgie/${id}/transition`),
                    { statut: "TRANSMISE_AU_PASTEUR", commentaire: "" }
                );
            }
            setLocalActes((prev) => prev.filter((a) => !ids.includes(a.id)));
            setSelectedIds(new Set());
            success(`✅ ${ids.length} acte${ids.length > 1 ? "s" : ""} validé${ids.length > 1 ? "s" : ""} et transmis au Pasteur.`);
        } catch (e) {
            error(e?.response?.data?.message || "Erreur lors de la validation groupée.");
        } finally {
            await refreshAfterDecision();
            setProcessing(false);
        }
    };

    const handleBulkRefuse = () => {
        const ids = Array.from(selectedIds).filter(id => selectableActes.some(a => a.id === id));
        if (!ids.length) return;
        setBulkRefuseIds(ids);
        setBulkRefuseMotif("");
        setShowBulkRefuseModal(true);
    };

    const handleConfirmBulkRefuse = async () => {
        const ids = bulkRefuseIds;
        const motif = bulkRefuseMotif.trim();
        if (!ids.length || !motif) return;
        try {
            setProcessing(true);
            for (const id of ids) {
                await axios.post(
                    withBasePath("", `/president-conducteurs/liturgie/${id}/transition`),
                    { statut: "REFUSEE_PAR_BUREAU_CONDUCTEUR", commentaire: motif }
                );
            }
            setLocalActes((prev) => prev.filter((a) => !ids.includes(a.id)));
            setSelectedIds(new Set());
            info(`${ids.length} acte${ids.length > 1 ? "s" : ""} refusé${ids.length > 1 ? "s" : ""}.`);
        } catch (e) {
            error(e?.response?.data?.message || "Erreur lors du refus groupé.");
        } finally {
            await refreshAfterDecision();
            setProcessing(false);
            setShowBulkRefuseModal(false);
            setBulkRefuseIds([]);
            setBulkRefuseMotif("");
        }
    };

    const subTabs = [
        { id: "pending",    label: "En attente",     count: pendingCount,                                icon: Clock },
        { id: "suivi",      label: "Suivi des actes", count: null,                                        icon: FileText },
        { id: "historique", label: "Historique",     count: historique?.total ?? localHistorique.length, icon: RotateCcw },
    ];

    return (
        <div>
            {/* Toast */}
            <ToastContainer toasts={toasts} removeToast={removeToast} />

            {/* Refresh */}
            <div className="flex items-center justify-between mb-4">
                <div className="flex items-center gap-3">
                    <h3 className="text-xl font-extrabold text-white">
                        Validation des actes
                    </h3>
                    {pendingCount > 0 && (
                        <span className="relative inline-flex">
                            <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75" />
                            <span className="relative inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-red-600 text-white text-xs font-bold shadow-lg">
                                <Bell size={11} />
                                {pendingCount > 99 ? "99+" : pendingCount}
                            </span>
                        </span>
                    )}
                </div>

                <div className="flex items-center gap-3">
                    <Link
                        href={withBasePath("", "/sacrements")}
                        className="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold bg-gradient-to-r from-purple-700 to-indigo-700 text-white rounded-full hover:from-purple-800 hover:to-indigo-800 transition-all shadow-sm"
                        title="Accéder au module Baptême & Première communion"
                    >
                        <BookOpen size={14} /> <Sparkles size={14} /> Baptême & Communion
                    </Link>
                    <button
                        onClick={handleManualRefresh}
                        disabled={isRefreshing}
                        className="inline-flex items-center gap-2 text-gray-500 hover:text-gray-800 px-3 py-2 rounded-full hover:bg-gray-100 transition-all text-xs font-medium"
                        title="Actualiser"
                    >
                        <RefreshCw size={14} className={isRefreshing ? "animate-spin" : ""} />
                        {isRefreshing ? "Actualisation..." : "Actualiser"}
                    </button>
                </div>
            </div>

            {/* Bannière de nouvelles demandes (pulsante) */}
            {newRequestsCount > 0 && (
                <div className="mb-5 flex items-center gap-3 px-5 py-3 rounded-xl bg-amber-400/90 backdrop-blur shadow-lg animate-pulse">
                    <span className="relative flex h-3 w-3 flex-shrink-0">
                        <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-600 opacity-75" />
                        <span className="relative inline-flex rounded-full h-3 w-3 bg-red-600" />
                    </span>
                    <Bell size={16} className="text-amber-900 flex-shrink-0" />
                    <p className="text-sm font-bold text-amber-900">
                        {newRequestsCount} nouvelle{newRequestsCount > 1 ? "s" : ""} demande{newRequestsCount > 1 ? "s" : ""} reçue{newRequestsCount > 1 ? "s" : ""} depuis votre dernière consultation !
                    </p>
                    <button
                        onClick={() => { setNewRequestsCount(0); setActiveSubTab("pending"); }}
                        className="ml-auto text-xs font-semibold text-amber-900 bg-white/50 hover:bg-white/80 px-3 py-1 rounded-full transition-colors flex-shrink-0"
                    >
                        Voir les demandes ×
                    </button>
                </div>
            )}

            {/* Stats - responsive grid */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
                {[
                    // La pastille animée reste liée à la file du bureau (pendingCount = actes à valider)
                    { label: "En cours", value: kpis.en_cours, color: "text-amber-600",  bg: "bg-amber-50",  icon: Clock,         pulse: pendingCount > 0 },
                    { label: "Succès",   value: kpis.succes,   color: "text-green-600",  bg: "bg-green-50",  icon: CheckCircle,   pulse: false },
                    { label: "Échec",    value: kpis.echec,    color: "text-red-600",    bg: "bg-red-50",    icon: XCircle,       pulse: false },
                ].map(({ label, value, color, bg, icon: Icon, pulse }) => (
                    <div
                        key={label}
                        className={`bg-white rounded-xl p-4 shadow-sm border flex items-center gap-3 relative overflow-hidden ${pulse ? "ring-2 ring-amber-400 ring-offset-1" : ""}`}
                    >
                        {pulse && (
                            <span className="absolute top-2 right-2">
                                <span className="relative flex h-2.5 w-2.5">
                                    <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75" />
                                    <span className="relative inline-flex rounded-full h-2.5 w-2.5 bg-amber-500" />
                                </span>
                            </span>
                        )}
                        <div className={`w-10 h-10 rounded-lg ${bg} ${color} flex items-center justify-center flex-shrink-0`}>
                            <Icon size={20} />
                        </div>
                        <div>
                            <p className="text-2xl font-black text-gray-900">{value}</p>
                            <p className="text-xs text-gray-500 font-medium">{label}</p>
                        </div>
                    </div>
                ))}
            </div>

            {/* Card principale */}
            <div className="bg-white rounded-xl shadow-sm border overflow-hidden">
                {/* Sous-onglets - défilables sur mobile */}
                <div className="flex border-b border-gray-200 overflow-x-auto">
                    {subTabs.map(({ id, label, count, icon: Icon }) => (
                        <button
                            key={id}
                            onClick={() => setActiveSubTab(id)}
                            className={`flex items-center gap-2 px-6 py-4 text-sm font-semibold transition-colors ${
                                activeSubTab === id
                                    ? "border-b-2 border-purple-700 text-purple-700"
                                    : "text-gray-500 hover:text-gray-700"
                            }`}
                        >
                            <Icon size={15} />
                            {label}
                            {count !== null && (
                                <span className={`relative inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full text-xs font-bold ${
                                    activeSubTab === id
                                        ? "bg-purple-100 text-purple-700"
                                        : id === "pending" && count > 0
                                        ? "bg-red-100 text-red-700"
                                        : "bg-gray-100 text-gray-500"
                                }`}>
                                    {id === "pending" && count > 0 && activeSubTab !== "pending" && (
                                        <span className="absolute -top-0.5 -right-0.5 flex h-2 w-2">
                                            <span className="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-400 opacity-75" />
                                            <span className="relative inline-flex rounded-full h-2 w-2 bg-red-500" />
                                        </span>
                                    )}
                                    {count}
                                </span>
                            )}
                        </button>
                    ))}
                </div>

                <div className="p-6">
                    {/* Sous-onglet En attente */}
                    {activeSubTab === "pending" && (
                        <>
                            {/* Listes sacrements transmises au bureau */}
                            {(listesSacrements && listesSacrements.length > 0) && (
                                <div className="space-y-4 mb-6">
                                    <div className="flex items-center gap-2 text-sm text-blue-700 bg-blue-50 border border-blue-200 rounded-lg px-4 py-2">
                                        <BookOpen size={15} />
                                        <span>
                                            <b>{listesSacrements.reduce((sum, l) => sum + (l.candidats?.length || 0), 0)}</b> candidat{listesSacrements.reduce((sum, l) => sum + (l.candidats?.length || 0), 0) > 1 ? "s" : ""} sacrement(s) transmis au bureau
                                        </span>
                                    </div>
                                    {listesSacrements.map((liste) => (
                                        <div key={liste.id} className="bg-white rounded-xl shadow-sm border border-emerald-200 overflow-hidden">
                                            <div className="px-4 py-3 bg-emerald-50 border-b border-emerald-100 flex items-center justify-between">
                                                <div className="flex items-center gap-3">
                                                    <span className="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                                                        <BookOpen size={11} />
                                                        {liste.type === 'bapteme_premiere_communion' ? 'Baptême + Communion' : liste.type === 'bapteme' ? 'Baptême' : 'Communion'}
                                                    </span>
                                                    <span className="font-semibold text-gray-900 text-sm">
                                                        Classe : {liste.classe?.nom || '—'}
                                                    </span>
                                                    <span className="text-xs text-gray-500 font-mono">Campagne v{liste.version}</span>
                                                </div>
                                                <span className="text-xs text-emerald-700 bg-emerald-100 px-2 py-1 rounded-full">
                                                    {liste.candidats?.filter(c => {
                                                        const dossier = (liste.dossiers || []).find(d => Number(d.id) === Number(c.id));
                                                        return dossier?.suivi_sacrement?.etape === 'transmis' || dossier?.suivi_sacrement?.etape === 'bureau';
                                                    }).length || 0} en attente au bureau
                                                </span>
                                            </div>
                                            <div className="p-4">
                                                <div className="overflow-x-auto">
                                                    <table className="w-full text-left text-sm">
                                                        <thead>
                                                            <tr className="text-xs text-gray-500 uppercase tracking-wider">
                                                                <th className="pb-2">Candidat</th>
                                                                <th className="pb-2">Parents</th>
                                                                <th className="pb-2">Parrain</th>
                                                                <th className="pb-2">Marraine</th>
                                                                <th className="pb-2">FIMECO</th>
                                                                <th className="pb-2">Assiduité</th>
                                                                <th className="pb-2">Pièces jointes</th>
                                                                <th className="pb-2">État</th>
                                                                <th className="pb-2">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            {liste.candidats?.map((candidat) => {
                                                                const dossier = (liste.dossiers || []).find(d => Number(d.id) === Number(candidat.id));
                                                                const etape = dossier?.suivi_sacrement?.etape || 'soumis';
                                                                const isAtBureau = etape === 'transmis' || etape === 'bureau';
                                                                return (
                                                                    <tr key={`${liste.id}-${candidat.id}`} className={isAtBureau ? 'bg-emerald-50' : ''}>
                                                                        <td className="py-3 font-medium text-gray-900">{candidat.nom}</td>
                                                                        <td className="py-3 text-gray-700">{candidat.details?.parents || '—'}</td>
                                                                        <td className="py-3 text-gray-700">{candidat.details?.parrain || '—'}</td>
                                                                        <td className="py-3 text-gray-700">{candidat.details?.marraine || '—'}</td>
                                                                        <td className="py-3">
                                                                            <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${candidat.indicateurs?.fimeco?.statut === 'OK' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-700'}`}>
                                                                                {candidat.indicateurs?.fimeco?.statut || '—'}
                                                                            </span>
                                                                        </td>
                                                                        <td className="py-3">
                                                                            {candidat.indicateurs?.assiduite?.taux !== undefined ? (
                                                                                <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${candidat.indicateurs.assiduite.taux >= 75 ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'}`}>
                                                                                    {candidat.indicateurs.assiduite.taux}%
                                                                            </span>
                                                                            ) : (
                                                                                <span className="text-gray-400">—</span>
                                                                            )}
                                                                        </td>
                                                                        <td className="py-3">
                                                                            {dossier?.piecesJointes && dossier.piecesJointes.length > 0 ? (
                                                                                <div className="flex gap-1">
                                                                                    {dossier.piecesJointes.slice(0, 3).map((piece) => (
                                                                                        <a key={piece.id} href={piece.url} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:underline text-xs" title={piece.nom}>
                                                                                            📎
                                                                                        </a>
                                                                                    ))}
                                                                                    {dossier.piecesJointes.length > 3 && <span className="text-xs text-gray-500">+{dossier.piecesJointes.length - 3}</span>}
                                                                                </div>
                                                                            ) : (
                                                                                <span className="text-gray-400">—</span>
                                                                            )}
                                                                        </td>
                                                                        <td className="py-3">
                                                                            <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-medium ${etape === 'transmis' || etape === 'bureau' ? 'bg-blue-100 text-blue-700' : etape === 'admis' ? 'bg-green-100 text-green-700' : etape === 'refuse' ? 'bg-red-100 text-red-700' : etape === 'a_corriger' ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-700'}`}>
                                                                                {etape === 'transmis' ? 'Transmis au bureau' : etape === 'bureau' ? 'Au bureau' : etape === 'admis' ? 'Admis' : etape === 'refuse' ? 'Refusé' : etape === 'a_corriger' ? 'À corriger' : etape}
                                                                            </span>
                                                                        </td>
                                                                        <td className="py-3">
                                                                            {isAtBureau && (
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => openCandidateRefuseModal(liste.id, candidat.id, candidat.nom)}
                                                                                    disabled={processing}
                                                                                    className="inline-flex items-center gap-1 px-2 py-1 text-[10px] font-semibold bg-red-50 text-red-700 border border-red-200 rounded hover:bg-red-100 disabled:opacity-50"
                                                                                >
                                                                                    <XCircle size={10} /> Refuser ce candidat
                                                                                </button>
                                                                            )}
                                                                            {!isAtBureau && (
                                                                                <span className="text-xs text-gray-400">En attente</span>
                                                                            )}
                                                                        </td>
                                                                    </tr>
                                                                );
                                                            })}
                                                            {!liste.candidats?.length && (
                                                                <tr>
                                                                    <td colSpan={9} className="text-center py-8 text-gray-400">Aucun candidat dans cette liste</td>
                                                                </tr>
                                                            )}
                                                        </tbody>
                                                    </table>
                                                </div>
                                                <div className="mt-3 flex justify-end">
                                                    <a
                                                        href={withBasePath('', `/sacrements?campagne_id=${liste.campagne_id}#listes-transmises`)}
                                                        className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold bg-emerald-800 text-white rounded-lg hover:bg-emerald-900"
                                                    >
                                                        <Send size={12} />
                                                        Examiner et valider la liste complète → Pasteur
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}

                            {localActes.length === 0 && (!listesSacrements || listesSacrements.length === 0) ? (
                                <div className="text-center py-12">
                                    <CheckCircle size={48} className="text-green-300 mx-auto mb-3" />
                                    <h3 className="text-lg font-semibold text-gray-700">
                                        Aucun acte en attente
                                    </h3>
                                    <p className="text-sm text-gray-400 mt-1">
                                        Tous les actes ont été traités.
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {pendingCount > 0 && (
                                        <div className="flex items-center gap-2 text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-4 py-2">
                                            <AlertCircle size={15} />
                                            <span>
                                                <b>{pendingCount}</b> acte{pendingCount > 1 ? "s" : ""} en attente de validation
                                            </span>
                                        </div>
                                    )}

                                    {/* Barre de sélection groupée */}
                                    <div className="flex items-center gap-3 flex-wrap">
                                        <button
                                            type="button"
                                            onClick={toggleSelectAll}
                                            className="inline-flex items-center gap-2 px-3 py-1.5 text-xs font-semibold border border-purple-300 text-purple-700 bg-purple-50 rounded-lg hover:bg-purple-100 transition-colors"
                                        >
                                            <input
                                                type="checkbox"
                                                readOnly
                                                checked={allSelected}
                                                className="w-3.5 h-3.5 accent-purple-600 pointer-events-none"
                                            />
                                            {allSelected ? "Tout désélectionner" : "Tout sélectionner"}
                                        </button>

                                        {selectedIds.size > 0 && (
                                            <>
                                                <span className="text-xs font-semibold text-purple-700 bg-purple-100 px-2.5 py-1 rounded-full">
                                                    {selectedIds.size} sélectionné{selectedIds.size > 1 ? "s" : ""}
                                                </span>
                                                <button
                                                    type="button"
                                                    onClick={handleBulkValidate}
                                                    disabled={processing}
                                                    className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold bg-purple-700 text-white rounded-lg hover:bg-purple-800 transition-colors disabled:opacity-50 shadow-sm"
                                                >
                                                    <Send size={12} />
                                                    Valider tout → Pasteur
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={handleBulkRefuse}
                                                    disabled={processing}
                                                    className="inline-flex items-center gap-1.5 px-4 py-1.5 text-xs font-semibold bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50"
                                                >
                                                    <XCircle size={12} />
                                                    Refuser tout
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setSelectedIds(new Set())}
                                                    className="text-xs text-gray-500 hover:text-gray-700 underline"
                                                >
                                                    Annuler
                                                </button>
                                            </>
                                        )}
                                    </div>

                                    {localActes.map((acte) => (
                                        <ActeCard
                                            key={acte.id}
                                            acte={acte}
                                            onValidate={handleValidate}
                                            onRefuse={handleRefuse}
                                            onViewDetails={handleViewDetails}
                                            isProcessing={processing}
                                            selected={selectedIds.has(acte.id)}
                                            onToggleSelect={toggleSelect}
                                        />
                                    ))}
                                    <Pagination
                                        paginator={localPaginator}
                                        onPage={handlePageChange}
                                    />
                                </div>
                            )}
                        </>
                    )}

                    {/* Sous-onglet Historique */}
                    {activeSubTab === "historique" && (
                        <>
                            <div className="flex flex-wrap items-center gap-2 mb-4">
                            <div className="relative w-full max-w-sm">
                                <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" />
                                <input
                                    type="text"
                                    value={historiqueSearch}
                                    onChange={(e) => setHistoriqueSearch(e.target.value)}
                                    placeholder="Rechercher par nom du membre ou référence..."
                                    className="w-full border rounded-lg pl-8 pr-3 py-2 text-sm text-gray-700"
                                />
                            </div>
                            <select aria-label="Filtrer l'historique par type" value={historiqueFiltres.historique_type} onChange={(e) => setHistoriqueFiltres((f) => ({ ...f, historique_type: e.target.value }))} className="border rounded-lg px-3 py-2 text-sm text-gray-700">
                                {HISTORIQUE_TYPE_OPTIONS.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                            </select>
                            <select aria-label="Filtrer l'historique par décision" value={historiqueFiltres.historique_statut} onChange={(e) => setHistoriqueFiltres((f) => ({ ...f, historique_statut: e.target.value }))} className="border rounded-lg px-3 py-2 text-sm text-gray-700">
                                <option value="">Toutes les décisions</option>
                                <option value="TRANSMISE_AU_PASTEUR">{getStatusLabel("TRANSMISE_AU_PASTEUR")}</option>
                                <option value="REFUSEE_PAR_BUREAU_CONDUCTEUR">{getStatusLabel("REFUSEE_PAR_BUREAU_CONDUCTEUR")}</option>
                            </select>
                            <select aria-label="Filtrer l'historique par classe" value={historiqueFiltres.historique_classe_id} onChange={(e) => setHistoriqueFiltres((f) => ({ ...f, historique_classe_id: e.target.value }))} className="border rounded-lg px-3 py-2 text-sm text-gray-700">
                                <option value="">Toutes les classes</option>
                                {historiqueClasses.map((c) => <option key={c.id} value={String(c.id)}>{c.nom}</option>)}
                            </select>
                            </div>

                            {localHistorique.length === 0 ? (
                                <div className="text-center py-12">
                                    <RotateCcw size={48} className="text-gray-200 mx-auto mb-3" />
                                    <h3 className="text-lg font-semibold text-gray-700">
                                        {historiqueSearch ? "Aucun résultat" : "Aucun historique"}
                                    </h3>
                                    <p className="text-sm text-gray-400 mt-1">
                                        {historiqueSearch
                                            ? "Aucun acte ne correspond à cette recherche."
                                            : "Les actes traités apparaîtront ici."}
                                    </p>
                                </div>
                            ) : (
                                <div className="space-y-2">
                                    {localHistorique.map((item, idx) => (
                                        <HistoriqueCard key={`${item.id}-${idx}`} item={item} />
                                    ))}
                                    <Pagination
                                        paginator={localHistoriquePaginator}
                                        onPage={handleHistoriquePageChange}
                                    />
                                </div>
                            )}
                        </>
                    )}

                    {/* Sous-onglet Suivi des actes */}
                    {activeSubTab === "suivi" && <TabHistoriqueActes />}
                </div>
            </div>
        {/* Modal de refus groupé */}
        {showBulkRefuseModal && (
            <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50" onClick={() => { setShowBulkRefuseModal(false); setBulkRefuseIds([]); setBulkRefuseMotif(""); }}>
                <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md" onClick={e => e.stopPropagation()}>
                    <div className="flex items-center justify-between p-4 border-b border-gray-200 rounded-t-2xl">
                        <h3 className="text-lg font-bold text-gray-900">Refuser {bulkRefuseIds.length} acte{bulkRefuseIds.length > 1 ? "s" : ""}</h3>
                        <button onClick={() => { setShowBulkRefuseModal(false); setBulkRefuseIds([]); setBulkRefuseMotif(""); }} className="text-gray-400 hover:text-gray-600 text-2xl leading-none p-1">×</button>
                    </div>
                    <div className="p-4 space-y-4">
                        <p className="text-sm text-gray-600">Le même motif s'appliquera à tous les actes sélectionnés.</p>
                        <div>
                            <label className="block text-xs font-semibold text-red-700 mb-1">
                                Motif du refus <span className="text-red-500">*</span>
                            </label>
                            <textarea
                                value={bulkRefuseMotif}
                                onChange={(e) => setBulkRefuseMotif(e.target.value)}
                                rows={4}
                                placeholder="Expliquer le motif du refus pour tous les actes sélectionnés..."
                                className="w-full text-sm border border-red-300 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-red-300 resize-none"
                            />
                        </div>
                        <div className="flex items-center gap-2 justify-end pt-2 border-t border-gray-100">
                            <button
                                onClick={() => { setShowBulkRefuseModal(false); setBulkRefuseIds([]); setBulkRefuseMotif(""); }}
                                className="px-4 py-2 text-sm font-medium text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors"
                            >
                                Annuler
                            </button>
                            <button
                                onClick={handleConfirmBulkRefuse}
                                disabled={processing || !bulkRefuseMotif.trim()}
                                className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50"
                            >
                                <XCircle size={14} /> Confirmer le refus
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        )}

        {/* Modal de refus candidat individuel (listes sacrements) */}
        {showCandidateRefuseModal && candidateRefuseData && (
            <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50" onClick={() => { setShowCandidateRefuseModal(false); setCandidateRefuseMotif(""); setCandidateRefuseData(null); }}>
                <div className="bg-white rounded-2xl shadow-2xl w-full max-w-md" onClick={e => e.stopPropagation()}>
                    <div className="flex items-center justify-between p-4 border-b border-gray-200 rounded-t-2xl">
                        <h3 className="text-lg font-bold text-gray-900">Refuser le candidat</h3>
                        <button onClick={() => { setShowCandidateRefuseModal(false); setCandidateRefuseMotif(""); setCandidateRefuseData(null); }} className="text-gray-400 hover:text-gray-600 text-2xl leading-none p-1">×</button>
                    </div>
                    <div className="p-4 space-y-4">
                        <p className="text-sm text-gray-600">
                            Candidat : <span className="font-medium">{candidateRefuseData.candidatNom}</span>
                        </p>
                        <div>
                            <label className="block text-xs font-semibold text-red-700 mb-1">
                                Motif du refus <span className="text-red-500">*</span>
                            </label>
                            <textarea
                                value={candidateRefuseMotif}
                                onChange={(e) => setCandidateRefuseMotif(e.target.value)}
                                rows={4}
                                placeholder="Expliquer le motif du refus..."
                                className="w-full text-sm border border-red-300 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-red-300 resize-none"
                            />
                        </div>
                        <div className="flex items-center gap-2 justify-end pt-2 border-t border-gray-100">
                            <button
                                onClick={() => { setShowCandidateRefuseModal(false); setCandidateRefuseMotif(""); setCandidateRefuseData(null); }}
                                className="px-4 py-2 text-sm font-medium text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors"
                            >
                                Annuler
                            </button>
                            <button
                                onClick={() => handleCandidateRefuse(candidateRefuseData.listeId, candidateRefuseData.candidatId, candidateRefuseMotif)}
                                disabled={processing || !candidateRefuseMotif.trim()}
                                className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors disabled:opacity-50"
                            >
                                <XCircle size={14} /> Confirmer le refus
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        )}
    </div>
    );
}

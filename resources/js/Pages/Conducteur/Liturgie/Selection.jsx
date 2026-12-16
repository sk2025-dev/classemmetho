import { useState } from "react";
import { Link, router } from "@inertiajs/react";
import {
    ArrowLeft,
    ChevronRight,
    Sparkles,
    Megaphone,
    User,
    MessageSquare,
    Calendar,
    Clock,
    HandHeart,
    Heart,
} from "lucide-react";
import axios from "axios";
import { withBasePath } from "../../../Utils/urlHelper";
import Select2Single from "../../../Components/Select2Single";
import HeureCulteSelector, { heureCulteResolve } from "../../Liturgie/forms/HeureCulteSelector";

const ACTE_OPTIONS = [
    {
        key: "mariage",
        title: "Mariage",
        badge: "Union",
        description: "Demande pour mariage religieux ou celebration.",
        tone: "rose",
    },
    {
        key: "naissance",
        title: "Présentation Enfant",
        badge: "Présentation",
        description: "Présentation de l'enfant devant l'assemblée.",
        tone: "green",
    },
    {
        key: "deces",
        title: "Annonce Décès",
        badge: "Annonce",
        description: "Annonce de décès pour accompagnement de l'église.",
        tone: "slate",
    },
];

const ANNONCE_TYPES = [
    {
        value: "grace",
        label: "Prière d'action de grâce / remerciement",
        icon: HandHeart,
        color: "amber",
    },
    {
        value: "priere",
        label: "Prière d'intercession",
        icon: Heart,
        color: "violet",
    },
];

const MOTIFS_GRACE = [
    { value: "guerison", label: "Guérison" },
    { value: "deuil", label: "Deuil" },
    { value: "mariage", label: "Bénédiction de Mariage" },
    { value: "autres_bienfaits", label: "Autre(s) bienfait(s)" },
];

const MOTIFS_INTERCESSION = [
    { value: "soutien_assistance", label: "Soutien et assistance" },
    { value: "maladie", label: "Maladie" },
    { value: "autre_probleme", label: "Autre(s) problème(s)" },
];

function getPlaceholder(type) {
    const p = {
        grace: "Ex : La famille Kouassi rend grâce à Dieu pour la naissance de…",
        generale: "Rédigez votre annonce à destination de l'assemblée…",
    };
    return p[type] || "Rédigez votre message…";
}

/** Motifs dont le choix impose une précision (`motif_autre`). */
const MOTIFS_AVEC_PRECISION = ["autres_bienfaits", "autre_probleme"];

/** Formulaire vierge de la demande de prière. */
const EMPTY_ANNONCE_FORM = {
    type_annonce: "",
    motif: "",
    motif_autre: "",
    temoignage_public: false,
    membre_id: "",
    message: "",
    date_annonce: "",
    heure_culte: "",
    heure_culte_libre: "",
};

/** Date du jour au format YYYY-MM-DD (pour l'attribut `min` du champ date). */
function dateAujourdhui() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

export default function Selection({
    basePath: basePathProp = "/conducteur/liturgie",
    familyMembers = [],
    campagneSacrement = null,
    peutInscrireSacrements = false,
}) {
    const basePath = withBasePath("", basePathProp);
    const [showAnnonceModal, setShowAnnonceModal] = useState(false);
    const [annonceStep, setAnnonceStep] = useState(1);
    const [annonceProcessing, setAnnonceProcessing] = useState(false);
    const [annonceForm, setAnnonceForm] = useState(EMPTY_ANNONCE_FORM);
    const [toast, setToast] = useState(null);

    const selectedType = ANNONCE_TYPES.find(
        (t) => t.value === annonceForm.type_annonce,
    );
    const selectedMotifLabel =
        annonceForm.type_annonce === "grace"
            ? MOTIFS_GRACE.find((m) => m.value === annonceForm.motif)?.label
            : annonceForm.type_annonce === "priere"
              ? MOTIFS_INTERCESSION.find((m) => m.value === annonceForm.motif)
                    ?.label
              : null;

    const notify = (msg, type = "success") => {
        setToast({ msg, type });
        setTimeout(() => setToast(null), 3500);
    };

    const openAnnonce = () => {
        setAnnonceForm(EMPTY_ANNONCE_FORM);
        setAnnonceStep(1);
        setShowAnnonceModal(true);
    };

    const closeAnnonce = () => {
        if (annonceProcessing) return;
        setShowAnnonceModal(false);
        setAnnonceStep(1);
        setAnnonceForm(EMPTY_ANNONCE_FORM);
    };

    // La précision « motif_autre » est obligatoire quand le motif « Autre » est choisi
    const estMotifAutreRequis =
        (annonceForm.type_annonce === "grace" ||
            annonceForm.type_annonce === "priere") &&
        MOTIFS_AVEC_PRECISION.includes(annonceForm.motif);

    // Contrôle commun aux boutons « Suivant » et « Soumettre »
    const validerChampsDetails = () => {
        if (!annonceForm.message.trim()) {
            notify("Le message est obligatoire.", "error");
            return false;
        }
        if (estMotifAutreRequis && !annonceForm.motif_autre.trim()) {
            notify("Veuillez préciser le motif sélectionné (« Autre »).", "error");
            return false;
        }
        if (
            String(annonceForm.heure_culte).trim().toLowerCase() === "autre" &&
            !/^([01]?\d|2[0-3]):([0-5]\d)$/.test(annonceForm.heure_culte_libre)
        ) {
            notify("Précisez l'heure du culte au format HH:MM (ex. 11:30).", "error");
            return false;
        }
        return true;
    };

    const submitAnnonce = async () => {
        if (!annonceForm.type_annonce || !annonceForm.message.trim()) {
            notify("Veuillez remplir tous les champs obligatoires.", "error");
            return;
        }
        if (
            (annonceForm.type_annonce === "grace" ||
                annonceForm.type_annonce === "priere") &&
            !annonceForm.motif
        ) {
            notify("Veuillez sélectionner un motif.", "error");
            return;
        }
        if (!validerChampsDetails()) return;
        try {
            setAnnonceProcessing(true);
            await axios.post(
                withBasePath("", "/conducteur/annonces"),
                annonceForm,
            );
            closeAnnonce();
            notify("Demande de prière soumise ! Elle sera transmise au Bureau des Conducteurs.");
            setTimeout(() => router.visit(basePath), 1800);
        } catch (e) {
            notify(
                e?.response?.data?.message || "Une erreur est survenue.",
                "error",
            );
        } finally {
            setAnnonceProcessing(false);
        }
    };

    return (
        <div
            className="min-h-screen py-10 px-4"
            style={{
                background:
                    "linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)",
            }}
        >
            <style>{modalStyles}</style>

            {toast && (
                <div
                    style={{
                        position: "fixed",
                        bottom: 24,
                        right: 24,
                        zIndex: 200,
                        background:
                            toast.type === "error" ? "#C06040" : "#4A7C5E",
                        color: "#fff",
                        padding: "12px 20px",
                        borderRadius: 10,
                        fontSize: 13,
                        fontWeight: 700,
                        boxShadow: "0 8px 24px rgba(0,0,0,.2)",
                        maxWidth: 360,
                    }}
                >
                    {toast.msg}
                </div>
            )}

            <div className="max-w-6xl mx-auto">
                <Link
                    href={basePath}
                    className="inline-flex items-center gap-2 text-white hover:text-yellow-300 font-semibold transition-colors mb-6"
                >
                    <ArrowLeft size={18} />
                    Retour
                </Link>

                <div className="text-center mb-8">
                    <p className="inline-flex items-center px-4 py-1 rounded-full bg-white/20 text-white text-xs font-semibold tracking-wider uppercase mb-3">
                        Actes Liturgiques
                    </p>
                    <h1 className="text-3xl md:text-4xl font-bold text-white mb-3">
                        Choisir le type de demande
                    </h1>
                    <p className="text-blue-100 max-w-2xl mx-auto">
                        Selectionnez un acte. Vous serez ensuite redirige vers
                        le formulaire correspondant.
                    </p>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-5 gap-5">
                    {ACTE_OPTIONS.map((option) => (
                        <Link
                            key={option.key}
                            href={`${basePath}/nouvelle/formulaire?type_acte=${option.key}`}
                            className="group bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden hover:-translate-y-1 hover:shadow-xl transition-all"
                        >
                            <div className={`h-1.5 ${toneBar(option.tone)}`} />
                            <div className="p-5">
                                <div className="flex items-center justify-between mb-3">
                                    <span
                                        className={`text-xs font-bold px-2.5 py-1 rounded-full border ${toneBadge(option.tone)}`}
                                    >
                                        {option.badge}
                                    </span>
                                </div>

                                <h2 className="text-xl font-bold text-gray-900 mb-2">
                                    {option.title}
                                </h2>
                                <p className="text-sm text-gray-600 mb-4">
                                    {option.description}
                                </p>

                                <div className="inline-flex items-center justify-between w-full text-sm font-semibold text-slate-500">
                                    Cliquer pour ouvrir
                                    <ChevronRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
                                </div>
                            </div>
                        </Link>
                    ))}

                    {/* 5ème carte : Demande de prière */}
                    <button
                        type="button"
                        onClick={openAnnonce}
                        className="group bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden hover:-translate-y-1 hover:shadow-xl transition-all text-left w-full"
                    >
                        <div className="h-1.5 bg-violet-500" />
                        <div className="p-5">
                            <div className="flex items-center justify-between mb-3">
                                <span className="text-xs font-bold px-2.5 py-1 rounded-full border bg-violet-50 text-violet-700 border-violet-200">
                                    Prière
                                </span>
                            </div>
                            <h2 className="text-xl font-bold text-gray-900 mb-2">
                                Demande de prière
                            </h2>
                            <p className="text-sm text-gray-600 mb-4">
                                Soumettre une demande de prière ou d'action de
                                grâce.
                            </p>
                            <div className="inline-flex items-center justify-between w-full text-sm font-semibold text-slate-500">
                                Cliquer pour ouvrir
                                <ChevronRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
                            </div>
                        </div>
                    </button>

                    {peutInscrireSacrements && (
                        <Link
                            href={withBasePath("", campagneSacrement?.inscriptions_ouvertes ? "/sacrements?inscription=1" : "/sacrements")}
                            className="group bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden hover:-translate-y-1 hover:shadow-xl transition-all"
                        >
                            <div className="h-1.5 bg-blue-500" />
                            <div className="p-5">
                                <div className="flex items-center justify-between mb-3">
                                    <span className="text-xs font-bold px-2.5 py-1 rounded-full border bg-blue-50 text-blue-700 border-blue-200">
                                        Inscription
                                    </span>
                                </div>
                                <h2 className="text-xl font-bold text-gray-900 mb-2">
                                    Baptême / Première communion
                                </h2>
                                <p className="text-sm text-gray-600 mb-4">
                                    {campagneSacrement?.inscriptions_ouvertes
                                        ? "Inscrire un membre de votre classe au baptême ou à la première communion."
                                        : "Les inscriptions sont fermées. Vous pouvez consulter les dossiers de votre classe."}
                                </p>
                                <div className="inline-flex items-center justify-between w-full text-sm font-semibold text-slate-500">
                                    {campagneSacrement?.inscriptions_ouvertes ? "Cliquer pour inscrire" : "Consulter les inscriptions"}
                                    <ChevronRight className="w-4 h-4 group-hover:translate-x-1 transition-transform" />
                                </div>
                            </div>
                        </Link>
                    )}

                </div>

                <div className="mt-6 bg-white/95 rounded-xl p-4 border border-gray-200">
                    <p className="text-sm text-gray-700">
                        Le dossier suit ce circuit: <strong>Conducteur</strong>{" "}
                        puis <strong>Bureau des conducteurs</strong> puis{" "}
                        <strong>Pasteur</strong>. Vous serez notifie a
                        chaque etape.
                    </p>
                </div>
            </div>

            {/* ══ MODAL DEMANDE DE PRIÈRE ══ */}
            {showAnnonceModal && (
                <div className="sel-modal-overlay" onClick={closeAnnonce}>
                    <div
                        className="sel-modal"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="sel-modal-head">
                            <div>
                                <div className="sel-modal-title">
                                    {annonceStep === 1 &&
                                        "Type de demande de prière"}
                                    {annonceStep === 2 &&
                                        selectedType && (
                                            <>
                                                <selectedType.icon size={16} />{" "}
                                                {selectedType.label}
                                            </>
                                        )}
                                    {annonceStep === 3 && "Confirmation"}
                                </div>
                                <div className="sel-modal-sub">
                                    Étape {annonceStep} / 3 · Circuit :
                                    Bureau des Conducteurs → Pasteur →
                                    Publication
                                </div>
                            </div>
                            <button
                                type="button"
                                className="sel-modal-close"
                                onClick={closeAnnonce}
                            >
                                ×
                            </button>
                        </div>

                        <div className="sel-ann-steps-bar">
                            {["Type", "Détails", "Confirmation"].map((s, i) => (
                                <div
                                    key={i}
                                    className={`sel-asb-step ${annonceStep > i + 1 ? "done" : annonceStep === i + 1 ? "active" : ""}`}
                                >
                                    <div className="sel-asb-dot">
                                        {annonceStep > i + 1 ? "✓" : i + 1}
                                    </div>
                                    <span>{s}</span>
                                </div>
                            ))}
                        </div>

                        <div className="sel-modal-body">
                            {/* ÉTAPE 1 — choix du type */}
                            {annonceStep === 1 && (
                                <div className="sel-ann-type-grid">
                                    {ANNONCE_TYPES.map((t) => (
                                        <button
                                            key={t.value}
                                            type="button"
                                            className={`sel-ann-type-btn ${annonceForm.type_annonce === t.value ? "sel" : ""}`}
                                            onClick={() =>
                                                setAnnonceForm((f) => ({
                                                    ...f,
                                                    type_annonce: t.value,
                                                    motif: "",
                                                }))
                                            }
                                        >
                                            <span style={{ fontSize: 24, flexShrink: 0 }}>
                                                <t.icon size={24} />
                                            </span>
                                            <span style={{ fontSize: 12.5, fontWeight: 700, flex: 1, textAlign: "left", lineHeight: 1.3 }}>
                                                {t.label}
                                            </span>
                                            {annonceForm.type_annonce ===
                                                t.value && (
                                                <span style={{ width: 20, height: 20, borderRadius: "50%", background: "#5B3FAF", color: "#fff", display: "flex", alignItems: "center", justifyContent: "center", fontSize: 11, fontWeight: 700, flexShrink: 0 }}>
                                                    ✓
                                                </span>
                                            )}
                                        </button>
                                    ))}
                                </div>
                            )}

                            {/* ÉTAPE 2 — détails */}
                            {annonceStep === 2 && (
                                <div style={{ display: "flex", flexDirection: "column", gap: 16 }}>
                                    {(annonceForm.type_annonce === "grace" ||
                                        annonceForm.type_annonce ===
                                            "priere") && (
                                        <div className="sel-card">
                                            <SelField
                                                label="Motif"
                                                icon={<Sparkles size={13} />}
                                                required
                                            >
                                                <div style={{ display: "flex", flexWrap: "wrap", gap: 8, marginTop: 4 }}>
                                                    {(annonceForm.type_annonce ===
                                                    "grace"
                                                        ? MOTIFS_GRACE
                                                        : MOTIFS_INTERCESSION
                                                    ).map((m) => (
                                                        <button
                                                            key={m.value}
                                                            type="button"
                                                            className={`sel-chip ${annonceForm.motif === m.value ? "sel" : ""}`}
                                                            onClick={() =>
                                                                setAnnonceForm(
                                                                    (f) => ({
                                                                        ...f,
                                                                        motif: m.value,
                                                                    }),
                                                                )
                                                            }
                                                        >
                                                            {annonceForm.motif ===
                                                                m.value && "✓ "}
                                                            {m.label}
                                                        </button>
                                                    ))}
                                                </div>
                                                {estMotifAutreRequis && (
                                                    <input
                                                        className="sel-ann-input"
                                                        style={{ marginTop: 8 }}
                                                        type="text"
                                                        maxLength={255}
                                                        placeholder="Précisez le motif… *"
                                                        value={annonceForm.motif_autre}
                                                        onChange={(e) =>
                                                            setAnnonceForm((f) => ({
                                                                ...f,
                                                                motif_autre: e.target.value,
                                                            }))
                                                        }
                                                    />
                                                )}
                                            </SelField>

                                            <SelField
                                                label="Voulez-vous rendre publiquement témoignage ?"
                                                icon={<Megaphone size={13} />}
                                            >
                                                <div style={{ display: "flex", gap: 10, marginTop: 4 }}>
                                                    {[
                                                        { val: true, label: "OUI" },
                                                        {
                                                            val: false,
                                                            label: "NON",
                                                        },
                                                    ].map(({ val, label }) => (
                                                        <button
                                                            key={label}
                                                            type="button"
                                                            className={`sel-chip ${annonceForm.temoignage_public === val ? "sel" : ""}`}
                                                            style={{ minWidth: 64, textAlign: "center" }}
                                                            onClick={() =>
                                                                setAnnonceForm(
                                                                    (f) => ({
                                                                        ...f,
                                                                        temoignage_public:
                                                                            val,
                                                                    }),
                                                                )
                                                            }
                                                        >
                                                            {label}
                                                        </button>
                                                    ))}
                                                </div>
                                                <div style={{ fontSize: 11, color: "#9C9484", marginTop: 6 }}>
                                                    Pour cas exceptionnel
                                                </div>
                                            </SelField>
                                        </div>
                                    )}

                                    <div className="sel-card">
                                        <SelField
                                            label="Personne concernée (optionnel)"
                                            icon={<User size={13} />}
                                        >
                                            <Select2Single
                                                name="membre_id"
                                                value={annonceForm.membre_id}
                                                onChange={(e) =>
                                                    setAnnonceForm((f) => ({
                                                        ...f,
                                                        membre_id:
                                                            e.target.value,
                                                    }))
                                                }
                                                options={familyMembers.map(
                                                    (m) => ({
                                                        value: m.id,
                                                        label: `${m.prenom} ${m.nom}`,
                                                    }),
                                                )}
                                                placeholder="Rechercher un membre..."
                                                noOptionsMessage="Aucun membre trouvé"
                                            />
                                        </SelField>
                                        <SelField
                                            label="Message de l'annonce"
                                            icon={<MessageSquare size={13} />}
                                            required
                                        >
                                            <textarea
                                                className="sel-ann-textarea"
                                                rows={4}
                                                maxLength={500}
                                                placeholder={getPlaceholder(
                                                    annonceForm.type_annonce,
                                                )}
                                                value={annonceForm.message}
                                                onChange={(e) =>
                                                    setAnnonceForm((f) => ({
                                                        ...f,
                                                        message: e.target.value,
                                                    }))
                                                }
                                            />
                                            <div style={{ fontSize: 10.5, color: "#9C9484", textAlign: "right", marginTop: 2 }}>
                                                {annonceForm.message.length}/500
                                            </div>
                                        </SelField>
                                    </div>

                                    <div className="sel-card">
                                        <div style={{ display: "flex", gap: 12, flexWrap: "wrap" }}>
                                            <SelField
                                                label="Date du culte"
                                                icon={<Calendar size={13} />}
                                                style={{ flex: "1 1 140px" }}
                                            >
                                                <input
                                                    className="sel-ann-input"
                                                    type="date"
                                                    min={dateAujourdhui()}
                                                    value={annonceForm.date_annonce}
                                                    onChange={(e) =>
                                                        setAnnonceForm((f) => ({
                                                            ...f,
                                                            date_annonce:
                                                                e.target.value,
                                                        }))
                                                    }
                                                />
                                            </SelField>
                                            <SelField
                                                label="Heure du culte"
                                                icon={<Clock size={13} />}
                                                style={{ flex: "1 1 140px" }}
                                            >
                                                <HeureCulteSelector
                                                    value={annonceForm.heure_culte}
                                                    libreValue={annonceForm.heure_culte_libre}
                                                    onChange={(v) =>
                                                        setAnnonceForm((f) => ({
                                                            ...f,
                                                            heure_culte: v,
                                                        }))
                                                    }
                                                    onChangeLibre={(v) =>
                                                        setAnnonceForm((f) => ({
                                                            ...f,
                                                            heure_culte_libre: v,
                                                        }))
                                                    }
                                                    selectClassName="sel-ann-input"
                                                    inputClassName="sel-ann-input"
                                                />
                                            </SelField>
                                        </div>
                                    </div>

                                    <div style={{ display: "flex", alignItems: "center", gap: 8, padding: "10px 14px", background: "rgba(74,124,94,.06)", border: "1px solid rgba(74,124,94,.18)", borderRadius: 8, fontSize: 12, color: "#4A7C5E", fontWeight: 600 }}>
                                        Visible par toute la paroisse après
                                        validation du pasteur
                                    </div>
                                </div>
                            )}

                            {/* ÉTAPE 3 — confirmation */}
                            {annonceStep === 3 && (
                                <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                                    <div style={{ display: "flex", alignItems: "center", gap: 14, padding: 16, borderRadius: 10, background: "#F5F4F0", border: "1px solid #E8E4DC" }}>
                                        <span style={{ fontSize: 30 }}>
                                            {selectedType && <selectedType.icon size={30} />}
                                        </span>
                                        <div>
                                            <div style={{ fontSize: 16, fontWeight: 800 }}>
                                                {selectedType?.label}
                                            </div>
                                            {selectedMotifLabel && (
                                                <div style={{ fontSize: 11, color: "#9C9484", marginTop: 2, fontWeight: 600 }}>
                                                    Motif : {selectedMotifLabel}
                                                    {annonceForm.motif_autre.trim() && ` — ${annonceForm.motif_autre.trim()}`}
                                                </div>
                                            )}
                                            <div style={{ fontSize: 11, color: "#9C9484", marginTop: 2 }}>
                                                Demande de prière paroissiale
                                            </div>
                                        </div>
                                    </div>
                                    {annonceForm.membre_id && (
                                        <SelRecapRow
                                            label="Concerné(e)"
                                            value={(() => {
                                                const m = familyMembers.find(
                                                    (fm) =>
                                                        String(fm.id) ===
                                                        String(
                                                            annonceForm.membre_id,
                                                        ),
                                                );
                                                return m
                                                    ? `${m.prenom} ${m.nom}`
                                                    : "Membre";
                                            })()}
                                        />
                                    )}
                                    {annonceForm.date_annonce && (
                                        <SelRecapRow
                                            label="Date du culte"
                                            value={annonceForm.date_annonce}
                                        />
                                    )}
                                    {annonceForm.heure_culte && (
                                        <SelRecapRow
                                            label="Heure du culte"
                                            value={(() => {
                                                const resolvee = heureCulteResolve(
                                                    annonceForm.heure_culte,
                                                    annonceForm.heure_culte_libre,
                                                );
                                                // « Autre » sans heure encore saisie : on affiche le créneau choisi
                                                return resolvee || String(annonceForm.heure_culte);
                                            })()}
                                        />
                                    )}
                                    <div style={{ background: "#F5F4F0", borderRadius: 8, padding: 13 }}>
                                        <div style={{ fontSize: 10, fontWeight: 800, letterSpacing: ".09em", textTransform: "uppercase", color: "#9C9484", marginBottom: 6 }}>
                                            Message
                                        </div>
                                        <div style={{ fontSize: 13, color: "#1E1B16", lineHeight: 1.7 }}>
                                            {annonceForm.message}
                                        </div>
                                    </div>
                                    <div style={{ display: "flex", alignItems: "center", gap: 7, fontSize: 12, color: "#9C9484", background: "rgba(91,63,175,.05)", border: "1px solid rgba(91,63,175,.15)", borderRadius: 8, padding: "10px 14px" }}>
                                        Après soumission :{" "}
                                        <strong style={{ color: "#5B3FAF" }}>
                                            Bureau des Conducteurs
                                        </strong>{" "}
                                        →{" "}
                                        <strong style={{ color: "#5B3FAF" }}>
                                            Pasteur
                                        </strong>{" "}
                                        →{" "}
                                        <strong style={{ color: "#5B3FAF" }}>
                                            Publication
                                        </strong>
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="sel-modal-foot">
                            {annonceStep > 1 ? (
                                <button
                                    type="button"
                                    className="sel-btn-mghost"
                                    onClick={() =>
                                        setAnnonceStep((s) => s - 1)
                                    }
                                >
                                    ← Retour
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    className="sel-btn-mghost"
                                    onClick={closeAnnonce}
                                >
                                    Annuler
                                </button>
                            )}
                            {annonceStep < 3 ? (
                                <button
                                    type="button"
                                    className="sel-btn-mnext"
                                    disabled={
                                        annonceStep === 1 &&
                                        !annonceForm.type_annonce
                                    }
                                    onClick={() => {
                                        if (
                                            annonceStep === 2 &&
                                            (annonceForm.type_annonce ===
                                                "grace" ||
                                                annonceForm.type_annonce ===
                                                    "priere") &&
                                            !annonceForm.motif
                                        ) {
                                            notify(
                                                "Veuillez sélectionner un motif.",
                                                "error",
                                            );
                                            return;
                                        }
                                        if (annonceStep === 2 && !validerChampsDetails()) return;
                                        setAnnonceStep((s) => s + 1);
                                    }}
                                >
                                    Suivant →
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    className="sel-btn-msubmit"
                                    disabled={annonceProcessing}
                                    onClick={submitAnnonce}
                                >
                                    {annonceProcessing
                                        ? "Envoi en cours…"
                                        : "Soumettre la demande"}
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}

function SelField({ label, icon, required, children, style }) {
    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 6, ...style }}>
            <label style={{ display: "flex", alignItems: "center", gap: 6, fontSize: 10.5, fontWeight: 800, letterSpacing: ".09em", textTransform: "uppercase", color: "#5C5748" }}>
                {icon && (
                    <span style={{ color: "#9C8BD9", display: "inline-flex" }}>
                        {icon}
                    </span>
                )}
                {label}
                {required && (
                    <span style={{ color: "#C06040" }}> *</span>
                )}
            </label>
            {children}
        </div>
    );
}

function SelRecapRow({ label, value }) {
    return (
        <div style={{ display: "flex", justifyContent: "space-between", padding: "8px 0", borderBottom: "1px dashed #E8E4DC", fontSize: 12.5, gap: 10 }}>
            <span style={{ color: "#9C9484", fontWeight: 600 }}>{label}</span>
            <span style={{ color: "#1E1B16", fontWeight: 700, textAlign: "right" }}>
                {value}
            </span>
        </div>
    );
}

function toneBar(tone) {
    const map = {
        blue: "bg-blue-500",
        rose: "bg-rose-500",
        amber: "bg-amber-500",
        green: "bg-green-500",
        slate: "bg-slate-500",
    };
    return map[tone] || "bg-blue-500";
}

function toneBadge(tone) {
    const map = {
        blue: "bg-blue-50 text-blue-700 border-blue-200",
        rose: "bg-rose-50 text-rose-700 border-rose-200",
        amber: "bg-amber-50 text-amber-700 border-amber-200",
        green: "bg-green-50 text-green-700 border-green-200",
        slate: "bg-slate-50 text-slate-700 border-slate-200",
    };
    return map[tone] || "bg-blue-50 text-blue-700 border-blue-200";
}

const modalStyles = `
*{box-sizing:border-box}
.sel-modal-overlay{position:fixed;inset:0;background:rgba(15,23,42,.5);display:flex;align-items:center;justify-content:center;padding:18px;z-index:120;backdrop-filter:blur(6px)}
.sel-modal{width:100%;max-width:540px;max-height:90vh;overflow:auto;background:#fff;border:1px solid #E8E4DC;border-radius:14px;box-shadow:0 20px 50px rgba(15,23,42,.3);animation:selMIn .28s cubic-bezier(.34,1.56,.64,1) both}
@keyframes selMIn{from{opacity:0;transform:scale(.97) translateY(8px)}to{opacity:1;transform:scale(1) translateY(0)}}
.sel-modal-head{display:flex;align-items:flex-start;justify-content:space-between;padding:18px 22px;border-bottom:1px solid #E8E4DC}
.sel-modal-title{font-size:18px;font-weight:800;color:#1E1B16}
.sel-modal-sub{font-size:12px;color:#9C9484;margin-top:3px}
.sel-modal-close{width:30px;height:30px;border-radius:7px;border:1px solid #D6D1C7;background:#F5F4F0;color:#5C5748;cursor:pointer;font-size:18px;line-height:1;display:flex;align-items:center;justify-content:center}
.sel-ann-steps-bar{display:flex;padding:12px 24px;border-bottom:1px solid #E8E4DC;gap:0}
.sel-asb-step{flex:1;display:flex;align-items:center;gap:8px;font-size:11.5px;color:#9C9484;font-weight:600;position:relative}
.sel-asb-step:not(:last-child)::after{content:"→";position:absolute;right:-4px;color:#D6D1C7}
.sel-asb-step.active{color:#5B3FAF}.sel-asb-step.done{color:#4A7C5E}
.sel-asb-dot{width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:10px;font-weight:800;background:#F5F4F0;border:2px solid #D6D1C7;color:#9C9484;flex-shrink:0}
.sel-asb-step.active .sel-asb-dot{background:rgba(91,63,175,.1);border-color:#5B3FAF;color:#5B3FAF}
.sel-asb-step.done .sel-asb-dot{background:#4A7C5E;border-color:#4A7C5E;color:#fff}
.sel-modal-body{padding:18px 22px}
.sel-modal-foot{display:flex;justify-content:flex-end;gap:8px;padding:14px 22px;border-top:1px solid #E8E4DC;background:#FBFAF8}
.sel-ann-type-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.sel-ann-type-btn{display:flex;align-items:center;gap:12px;padding:14px 16px;border-radius:10px;border:2px solid #E8E4DC;background:#FAFAF7;cursor:pointer;transition:all .2s;text-align:left;position:relative;width:100%}
.sel-ann-type-btn:hover{border-color:#5B3FAF;background:rgba(91,63,175,.04)}
.sel-ann-type-btn.sel{border-color:#5B3FAF;background:rgba(91,63,175,.06);box-shadow:0 0 0 3px rgba(91,63,175,.1)}
.sel-ann-input{width:100%;padding:10px 14px;background:#F5F4F0;border:1.5px solid #D6D1C7;border-radius:8px;font-size:13.5px;color:#1E1B16;outline:none;transition:border-color .2s,box-shadow .2s;font-family:inherit}
.sel-ann-input:focus{border-color:#5B3FAF;box-shadow:0 0 0 3px rgba(91,63,175,.08);background:#fff}
.sel-ann-input:hover{border-color:#B9B2A3}
.sel-ann-textarea{width:100%;padding:10px 14px;background:#F5F4F0;border:1.5px solid #D6D1C7;border-radius:8px;font-size:13px;color:#1E1B16;outline:none;resize:vertical;line-height:1.6;font-family:inherit;transition:border-color .2s,box-shadow .2s}
.sel-ann-textarea:focus{border-color:#5B3FAF;box-shadow:0 0 0 3px rgba(91,63,175,.08);background:#fff}
.sel-card{display:flex;flex-direction:column;gap:16px;padding:16px;background:#FBFAF8;border:1px solid #ECE8DE;border-radius:12px}
.sel-chip{padding:7px 15px;border-radius:20px;border:1.5px solid #D6D1C7;background:#fff;color:#374151;font-weight:600;font-size:12px;cursor:pointer;transition:all .15s;font-family:inherit}
.sel-chip:hover{border-color:#d97706;background:#fffbeb}
.sel-chip.sel{border-color:#d97706;background:#fffbeb;color:#b45309;font-weight:700;box-shadow:0 0 0 3px rgba(217,119,6,.1)}
.sel-btn-mghost{padding:9px 18px;border-radius:8px;background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.sel-btn-mnext{padding:9px 22px;border-radius:8px;background:#5B3FAF;color:#fff;border:none;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .2s}
.sel-btn-mnext:disabled{opacity:.4;cursor:not-allowed}
.sel-btn-mnext:hover:not(:disabled){background:#4C34A0;transform:translateY(-1px)}
.sel-btn-msubmit{display:inline-flex;align-items:center;gap:8px;padding:10px 22px;border-radius:8px;background:linear-gradient(90deg,#7C3AED,#4F46E5);color:#fff;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;box-shadow:0 4px 14px rgba(124,58,237,.3);transition:all .2s}
.sel-btn-msubmit:disabled{opacity:.5;cursor:not-allowed}
.sel-btn-msubmit:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 8px 20px rgba(124,58,237,.35)}
`;

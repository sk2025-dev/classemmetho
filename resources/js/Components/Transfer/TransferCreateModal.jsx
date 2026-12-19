import { useState, useMemo } from "react";
import Select2Single from "../Select2Single";
import {
  ArrowLeft as LucideArrowLeft,
  ArrowRight as LucideArrowRight,
  Info as LucideInfo,
  MapPin,
  ShieldCheck,
  User,
  Users,
} from "lucide-react";

const modalStyles = {
  backdrop: {
    position: "fixed",
    inset: 0,
    zIndex: 90,
    background: "rgba(15,23,42,.56)",
    backdropFilter: "blur(8px)",
    display: "flex",
    alignItems: "center",
    justifyContent: "center",
    padding: "12px 16px",
    overflowY: "auto",
  },
  modal: {
    width: "min(680px, 100%)",
    maxHeight: "90vh",
    display: "flex",
    flexDirection: "column",
    background: "#f8fbff",
    border: "1px solid #d9e2ef",
    borderRadius: 24,
    boxShadow: "0 30px 60px rgba(15,23,42,.25)",
    overflow: "hidden",
  },
  header: { padding: "24px 24px 22px", flexShrink: 0 },
  body: { padding: "24px", flex: 1, overflowY: "auto", minHeight: 0 },
  footer: {
    padding: "16px 24px",
    borderTop: "1px solid #f0f0f0",
    background: "#fafafa",
    display: "flex",
    justifyContent: "space-between",
    alignItems: "center",
    gap: 10,
    flexWrap: "wrap",
    flexShrink: 0,
  },
};

const transferTypeOptions = [
  {
    value: "member_internal",
    type: "member",
    transferMode: "internal",
    label: "Un membre",
    description: "Transfert individuel d'un membre vers une autre classe.",
    icon: User,
    accent: "#f97316",
    soft: "#fff7ed",
  },
  {
    value: "family_internal",
    type: "family",
    transferMode: "internal",
    label: "Toute la famille",
    description: "Transfert complet de la famille vers une autre classe.",
    icon: Users,
    accent: "#06b6d4",
    soft: "#ecfeff",
  },
  {
    value: "member_emancipation",
    type: "member_emancipation",
    transferMode: "internal",
    label: "Émancipation — créer une nouvelle famille",
    description:
      "Un membre majeur quitte sa famille pour créer la sienne et en devient responsable.",
    icon: Users,
    accent: "#22c55e",
    soft: "#f0fdf4",
  },
  {
    value: "member_attach",
    type: "member_attach",
    transferMode: "internal",
    label: "Rattachement — transférer vers une famille existante",
    description:
      "Un membre rejoint une autre famille (ex: mariage, regroupement familial).",
    icon: User,
    accent: "#a855f7",
    soft: "#faf5ff",
  },
  {
    value: "member_external",
    type: "member",
    transferMode: "external",
    label: "Sortie externe d'un membre",
    description: "Archive un membre comme ancien membre vers une autre église.",
    icon: MapPin,
    accent: "#8b5cf6",
    soft: "#f5f3ff",
  },
  {
    value: "family_external",
    type: "family",
    transferMode: "external",
    label: "Sortie externe d'une famille",
    description: "Archive toute la famille hors communauté vers une autre église.",
    icon: MapPin,
    accent: "#7c3aed",
    soft: "#f5f3ff",
  },
];

// Regroupement des 6 types de transfert en 3 familles logiques, pour une
// meilleure lisibilité de l'étape 1 (hiérarchie : catégorie puis option).
const transferTypeGroups = [
  {
    label: "Vers une autre classe",
    hint: "Le membre ou la famille reste dans la communauté.",
    types: ["member_internal", "family_internal"],
  },
  {
    label: "Réorganisation familiale",
    hint: "Émancipation ou rattachement au sein d'une classe.",
    types: ["member_emancipation", "member_attach"],
  },
  {
    label: "Sortie externe",
    hint: "Archivage hors de la communauté vers une autre église.",
    types: ["member_external", "family_external"],
  },
];

// Encart d'information affiché sous l'option sélectionnée à l'étape 1.
const typeNoticeTones = {
  info: { background: "#eff6ff", border: "#dbeafe", icon: "#3b82f6", text: "#1e40af" },
  success: { background: "#f0fdf4", border: "#bbf7d0", icon: "#22c55e", text: "#166534" },
  purple: { background: "#faf5ff", border: "#e9d5ff", icon: "#a855f7", text: "#6b21a8" },
  warning: { background: "#fff7ed", border: "#fed7aa", icon: "#f97316", text: "#9a3412" },
};

const typeNotices = {
  member_internal: {
    tone: "info",
    text: "Une fois finalisé, le membre deviendra responsable de sa nouvelle famille.",
  },
  member_emancipation: {
    tone: "success",
    text: "Le membre doit être majeur (18 ans). Une fois validé, il créera sa propre famille et en deviendra responsable.",
  },
  member_attach: {
    tone: "purple",
    text: "Le membre rejoindra une famille existante (ex : mariage, regroupement familial). Sélectionnez la famille cible à l'étape suivante.",
  },
  member_external: {
    tone: "warning",
    text: "Après approbation, le dossier sera archivé comme sortie externe vers l'église de destination.",
  },
  family_external: {
    tone: "warning",
    text: "Après approbation, la famille sera archivée comme sortie externe vers l'église de destination.",
  },
};

const stepSubtitles = {
  1: "Sélectionnez le type de mouvement concerné.",
  2: "Renseignez les informations requises pour ce transfert.",
  3: "Vérifiez le récapitulatif avant de confirmer l'envoi.",
};

const initialForm = {
  type: "member_internal",
  member_id: "",
  family_id: "",
  target_class_id: "",
  target_family_id: "",
  destination_city: "",
  destination_church: "",
  reason: "",
  motif_type: "",
  autre_motif: "",
  user_id: "",
};

const inputLabel = { display: "grid", gap: 8 };
const inputLabelText = { fontSize: 13, fontWeight: 700, color: "#334155" };

function StepDots({ current, total }) {
  return (
    <div
      style={{
        display: "flex",
        alignItems: "center",
        gap: 6,
        justifyContent: "center",
        marginTop: 12,
      }}
    >
      {Array.from({ length: total }).map((_, i) => (
        <div
          key={i}
          style={{
            borderRadius: 100,
            height: 4,
            width: i + 1 === current ? 20 : 8,
            background:
              i + 1 <= current
                ? "rgba(255,255,255,0.9)"
                : "rgba(255,255,255,0.3)",
            transition: "all 0.3s ease",
          }}
        />
      ))}
    </div>
  );
}

function SummaryRow({ label, value, strong = false }) {
  return (
    <div
      style={{
        display: "flex",
        justifyContent: "space-between",
        gap: 18,
        padding: "13px 16px",
        alignItems: "flex-start",
      }}
    >
      <span
        style={{
          fontSize: 12,
          fontWeight: 700,
          letterSpacing: ".06em",
          textTransform: "uppercase",
          color: "#64748b",
        }}
      >
        {label}
      </span>
      <span
        style={{
          fontSize: 14,
          fontWeight: strong ? 800 : 600,
          color: "#0f172a",
          textAlign: "right",
          maxWidth: "65%",
          lineHeight: 1.45,
        }}
      >
        {value || "-"}
      </span>
    </div>
  );
}

// Helper functions defined outside the component to avoid esbuild issues
function buildMemberOptions(members) {
  return members.map((m) => {
    const familyName = m.family_name || m.family?.nom || "Sans famille";
    const code = m.code_membre || m.code || "";
    return {
      value: m.id,
      label: `${m.nom} ${m.prenom} - ${familyName}`,
      description: code ? `${code} - ${familyName}` : familyName,
      disabled: m.transfer_locked,
    };
  });
}

// Une seule fabrique d'options famille : famille source et famille cible
// affichent exactement la même libellé (nom + code + responsable).
function buildFamilyOptions(families) {
  return families.map((f) => ({
    value: f.id,
    label: `${f.nom} - ${f.code_famille || ""}`,
    description: f.responsable
      ? `Responsable : ${f.responsable}`
      : "Sans responsable",
    disabled: f.transfer_locked,
  }));
}

// Carte cliquable d'un type de transfert (étape 1).
function TypeOptionButton({ option, active, onSelect }) {
  const Icon = option.icon;
  return (
    <button
      type="button"
      className={`step-option ${active ? "step-option-active" : ""}`}
      onClick={() => onSelect(option.value)}
      style={{
        display: "flex",
        alignItems: "center",
        gap: 14,
        textAlign: "left",
        width: "100%",
      }}
    >
      <div
        style={{
          width: 48,
          height: 48,
          borderRadius: 16,
          background: active ? option.soft : "#f5f5f5",
          color: active ? option.accent : "#9ca3af",
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          flexShrink: 0,
        }}
      >
        <Icon size={20} />
      </div>
      <div style={{ minWidth: 0, flex: 1 }}>
        <div
          style={{
            fontSize: 15,
            fontWeight: 800,
            color: "#0f172a",
            marginBottom: 4,
          }}
        >
          {option.label}
        </div>
        <div
          style={{
            fontSize: 13,
            lineHeight: 1.55,
            color: "#64748b",
          }}
        >
          {option.description}
        </div>
      </div>
    </button>
  );
}

// Encart d'information contextuel (couleurs dérivées de typeNotices).
function TypeNotice({ type }) {
  const notice = typeNotices[type];
  if (!notice) return null;
  const tone = typeNoticeTones[notice.tone];
  return (
    <div
      style={{
        display: "flex",
        alignItems: "flex-start",
        gap: 10,
        background: tone.background,
        border: `1px solid ${tone.border}`,
        borderRadius: 10,
        padding: "12px 14px",
        marginTop: 16,
      }}
    >
      <LucideInfo
        size={15}
        style={{ color: tone.icon, flexShrink: 0, marginTop: 1 }}
      />
      <p
        style={{
          fontSize: 12,
          color: tone.text,
          margin: 0,
          lineHeight: 1.5,
        }}
      >
        {notice.text}
      </p>
    </div>
  );
}

function buildClassOptions(classes) {
  return classes.map((c) => ({ value: c.id, label: c.nom }));
}

function buildDestinationFields(form, setForm, targetFamilyOptions, classOptions, inputLabel, inputLabelText) {
  if (form.type === "member_attach") {
    return (
      <label style={inputLabel}>
        <span style={inputLabelText}>Famille cible</span>
        <Select2Single
          name="target_family_id"
          value={form.target_family_id}
          placeholder="Sélectionner une famille"
          onChange={(e) =>
            setForm((cur) => ({
              ...cur,
              target_family_id: e.target.value,
            }))
          }
          options={targetFamilyOptions}
        />
      </label>
    );
  }

  if (form.type?.includes("external")) {
    return (
      <div style={{ display: "grid", gap: 14 }}>
        <label style={inputLabel}>
          <span style={inputLabelText}>Ville de destination</span>
          <input
            className="field"
            value={form.destination_city}
            onChange={(e) =>
              setForm((cur) => ({
                ...cur,
                destination_city: e.target.value,
              }))
            }
            placeholder="Ex: Abidjan"
          />
        </label>
        <label style={inputLabel}>
          <span style={inputLabelText}>Nom d'église de destination</span>
          <input
            className="field"
            value={form.destination_church}
            onChange={(e) =>
              setForm((cur) => ({
                ...cur,
                destination_church: e.target.value,
              }))
            }
            placeholder="Ex: Église Genèse"
          />
        </label>
      </div>
    );
  }

  return (
    <label style={inputLabel}>
      <span style={inputLabelText}>Classe d'accueil</span>
      <Select2Single
        name="target_class_id"
        value={form.target_class_id}
        placeholder={
          form.type === "member_emancipation"
            ? "Optionnel (classe actuelle par défaut)"
            : "Sélectionner une classe"
        }
        onChange={(e) =>
          setForm((cur) => ({
            ...cur,
            target_class_id: e.target.value,
          }))
        }
        options={classOptions}
      />
    </label>
  );
}

export default function TransferCreateModal({
  open,
  onClose,
  step,
  setStep,
  form,
  setForm,
  processing,
  members = [],
  families = [],
  classes = [],
  onSubmit,
  canSubmit,
  stepTwoValid,
  formErrors = [],
  selectedType,
  reviewRows = [],
  onError,
}) {
  const [serverErrors, setServerErrors] = useState([]);

  // Réinitialisation des erreurs serveur au changement d'étape ou de type :
  // ajuste au rendu (pattern propre react-hooks/set-state-in-effect).
  const resetKey = `${step}-${form.type}`;
  const [prevResetKey, setPrevResetKey] = useState(resetKey);
  if (prevResetKey !== resetKey) {
    setPrevResetKey(resetKey);
    if (serverErrors.length > 0) setServerErrors([]);
  }

  const memberOptions = useMemo(() => buildMemberOptions(members), [members]);
  const familyOptions = useMemo(() => buildFamilyOptions(families), [families]);
  const classOptions = useMemo(() => buildClassOptions(classes), [classes]);

  if (!open) return null;

  // Helper to get the selected member ID (supports both member_id and user_id)
  const selectedMemberId = form.member_id || form.user_id || "";

  const handleTypeChange = (type) => {
    setForm((prev) => ({
      ...initialForm,
      type,
      member_id: prev.member_id,
      family_id: prev.family_id,
      user_id: prev.user_id,
    }));
  };

  const handleNextStep = () => {
    if (step === 1) {
      setStep(2);
      return;
    }
    if (step === 2 && stepTwoValid) {
      setStep(3);
    }
  };

  const previousStep = () => {
    if (step > 1) {
      setStep(step - 1);
      return;
    }
    onClose();
  };

  const submit = () => {
    if (!canSubmit) return;
    const result = onSubmit();
    if (result && typeof result.catch === "function") {
      result.catch((error) => {
        let errorMessages = ["Une erreur est survenue lors de l'envoi"];
        if (error?.response?.data?.errors) {
          errorMessages = Object.values(error.response.data.errors).flat();
        } else if (error?.response?.data?.message) {
          errorMessages = [error.response.data.message];
        } else if (error?.message) {
          errorMessages = [error.message];
        }
        setServerErrors(errorMessages);
        if (onError) {
          onError(errorMessages);
        }
      });
    }
  };

  // Champs obligatoires manquants pour l'étape 2 (validation en direct)
  const validationErrors = [];
  if (form.type?.startsWith("member") && !selectedMemberId) {
    validationErrors.push("Veuillez sélectionner un membre concerné");
  }
  if (form.type === "member_attach" && !form.target_family_id) {
    validationErrors.push("Veuillez sélectionner une famille cible");
  }
  if (form.type === "member_attach" && form.motif_type === "autre" && !form.autre_motif) {
    validationErrors.push("Veuillez préciser le motif du rattachement");
  }
  if (!(form.reason || "").trim()) {
    validationErrors.push("Veuillez indiquer le motif du transfert");
  }
  if (form.type?.includes("external")) {
    if (!form.destination_city) validationErrors.push("Veuillez indiquer la ville de destination");
    if (!form.destination_church) validationErrors.push("Veuillez indiquer l'église de destination");
  } else if (!["member_emancipation", "member_attach"].includes(form.type)) {
    if (!form.target_class_id) validationErrors.push("Veuillez sélectionner une classe d'accueil");
  }

  const renderStepOne = () => (
    <div style={{ display: "grid", gap: 18 }}>
      <div>
        <div
          style={{
            fontSize: 13,
            fontWeight: 700,
            color: "#475569",
            marginBottom: 14,
          }}
        >
          Qui concerne ce transfert ?
        </div>
        <div style={{ display: "grid", gap: 18 }}>
          {transferTypeGroups.map((group) => (
            <div key={group.label} style={{ display: "grid", gap: 10 }}>
              <div>
                <div style={{ fontSize: 12, fontWeight: 700, color: "#334155" }}>
                  {group.label}
                </div>
                <div style={{ fontSize: 12, color: "#64748b", marginTop: 2 }}>
                  {group.hint}
                </div>
              </div>
              <div style={{ display: "grid", gap: 10 }}>
                {transferTypeOptions
                  .filter((option) => group.types.includes(option.value))
                  .map((option) => (
                    <TypeOptionButton
                      key={option.value}
                      option={option}
                      active={form.type === option.value}
                      onSelect={handleTypeChange}
                    />
                  ))}
              </div>
            </div>
          ))}
        </div>
        <TypeNotice type={form.type} />
      </div>
    </div>
  );

  const renderStepTwo = () => (
    <div style={{ display: "grid", gap: 18 }}>
      {validationErrors.length > 0 ? (
        <div
          style={{
            borderRadius: 12,
            border: "1px solid #fde68a",
            background: "#fffbeb",
            padding: "12px 14px",
            color: "#92400e",
          }}
        >
          <div style={{ fontWeight: 700, fontSize: 13, marginBottom: 6 }}>
            À compléter pour continuer :
          </div>
          <ul style={{ margin: 0, paddingLeft: 18, fontSize: 13, lineHeight: 1.6 }}>
            {validationErrors.map((err, i) => (
              <li key={i}>{err}</li>
            ))}
          </ul>
        </div>
      ) : (
        <div
          style={{
            borderRadius: 12,
            border: "1px solid #bbf7d0",
            background: "#f0fdf4",
            padding: "10px 14px",
            color: "#166534",
            fontSize: 13,
            fontWeight: 600,
          }}
        >
          Toutes les informations requises sont renseignées.
        </div>
      )}
      <div
        style={{
          display: "grid",
          gap: 16,
          gridTemplateColumns: "repeat(auto-fit, minmax(220px, 1fr))",
        }}
      >
        {form.type?.startsWith("member") ? (
          <label style={inputLabel}>
            <span style={inputLabelText}>Membre concerné</span>
            <Select2Single
              name="member_id"
              value={form.member_id || form.user_id || ""}
              placeholder="Sélectionner un membre"
              onChange={(e) =>
                setForm((cur) => ({
                  ...cur,
                  member_id: e.target.value,
                  user_id: e.target.value,
                }))
              }
              options={memberOptions}
            />
          </label>
        ) : (
          <label style={inputLabel}>
            <span style={inputLabelText}>Famille concernée</span>
            <Select2Single
              name="family_id"
              value={form.family_id}
              placeholder="Sélectionner une famille"
              onChange={(e) =>
                setForm((cur) => ({
                  ...cur,
                  family_id: e.target.value,
                }))
              }
              options={familyOptions}
            />
          </label>
        )}

        {buildDestinationFields(form, setForm, familyOptions, classOptions, inputLabel, inputLabelText)}
      </div>

      {form.type === "member_attach" && (
        <div style={{ marginTop: 8 }}>
          <label
            style={{
              display: "block",
              fontSize: 12,
              fontWeight: 600,
              color: "#555",
              textTransform: "uppercase",
              letterSpacing: "0.06em",
              marginBottom: 8,
            }}
          >
            Motif du rattachement
          </label>
          <Select2Single
            name="motif_type"
            value={form.motif_type}
            onChange={(e) =>
              setForm((cur) => ({
                ...cur,
                motif_type: e.target.value,
              }))
            }
            options={[
              { value: "mariage", label: "Mariage" },
              {
                value: "regroupement",
                label: "Regroupement familial",
              },
              { value: "autre", label: "Autre" },
            ]}
            placeholder="Sélectionner un motif"
            allowClearOption={true}
          />
          {form.motif_type === "autre" && (
            <input
              type="text"
              value={form.autre_motif}
              onChange={(e) =>
                setForm((cur) => ({
                  ...cur,
                  autre_motif: e.target.value,
                }))
              }
              className="field"
              placeholder="Précisez le motif"
              style={{ marginTop: 8 }}
            />
          )}
        </div>
      )}

      <div>
        <label style={inputLabel}>
          <span style={inputLabelText}>
            Motif du transfert <span style={{ color: "#dc2626" }}>*</span>
          </span>
          <textarea
            className="field"
            rows={4}
            maxLength={500}
            value={form.reason}
            onChange={(e) =>
              setForm((cur) => ({
                ...cur,
                reason: e.target.value,
              }))
            }
            placeholder="Expliquez la raison du transfert — ce texte sera visible par le conducteur et le pasteur…"
            style={{ resize: "vertical", minHeight: 96 , padding: 10}}
          />
        </label>
        <div
          style={{
            display: "flex",
            justifyContent: "space-between",
            fontSize: 11,
            marginTop: 4,
          }}
        >
          <span style={{ color: (form.reason || "").trim() ? "#16a34a" : "#dc2626" }}>
            {(form.reason || "").trim()
              ? "Motif renseigné"
              : "Le motif est obligatoire pour justifier la demande"}
          </span>
          <span style={{ color: "#94a3b8" }}>{(form.reason || "").length}/500</span>
        </div>
      </div>
    </div>
  );

  const renderStepThree = () => (
    <div style={{ display: "grid", gap: 18 }}>
      <div
        style={{
          fontSize: 13,
          fontWeight: 700,
          color: "#475569",
          marginBottom: 14,
        }}
      >
        Récapitulatif avant envoi
      </div>
      <div
        style={{
          borderRadius: 20,
          overflow: "hidden",
          background: "#fff",
          border: "1px solid #e2e8f0",
        }}
      >
        {reviewRows.map((row, index) => {
          const rowKey = row.label + "-" + index;
          const isLast = index === reviewRows.length - 1;
          const borderStyle = isLast ? "none" : "1px solid #e2e8f0";
          return (
            <div key={rowKey} style={{ borderBottom: borderStyle }}>
              <SummaryRow label={row.label} value={row.value} strong={row.strong} />
            </div>
          );
        })}
      </div>
      <div
        style={{
          borderRadius: 18,
          border: "1px solid #c7f9cc",
          background: "#f0fdf4",
          color: "#166534",
          padding: 16,
          display: "flex",
          gap: 12,
          alignItems: "flex-start",
        }}
      >
        <ShieldCheck
          size={18}
          style={{ flexShrink: 0, marginTop: 1 }}
        />
        <div style={{ fontSize: 13, lineHeight: 1.65 }}>
          Vérifiez les informations ci-dessus avant de confirmer
          l'envoi de votre demande.
        </div>
      </div>
    </div>
  );

  return (
    <div
      style={modalStyles.backdrop}
      onClick={() => {
        onClose();
        setForm(initialForm);
      }}
    >
      <div style={modalStyles.modal} onClick={(e) => e.stopPropagation()}>
        <div
          style={{
            ...modalStyles.header,
            background: selectedType?.accent || "#f97316",
            borderBottom: "1px solid rgba(255,255,255,.12)",
            display: "flex",
            justifyContent: "space-between",
            gap: 12,
            alignItems: "flex-start",
          }}
        >
          <div>
            <div
              style={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: ".12em",
                textTransform: "uppercase",
                color: "rgba(255,255,255,.68)",
                marginBottom: 8,
              }}
            >
              Étape {step} sur 3
            </div>
            <div
              style={{
                fontSize: 26,
                lineHeight: 1.1,
                fontWeight: 800,
                color: "#fff",
                marginBottom: 8,
              }}
            >
              Nouveau transfert
            </div>
            <div
              style={{
                color: "rgba(255,255,255,.85)",
                fontSize: 13.5,
                lineHeight: 1.55,
                maxWidth: 540,
              }}
            >
              {stepSubtitles[step] || stepSubtitles[1]}
            </div>
            <StepDots current={step} total={3} />
          </div>
          <button
            type="button"
            onClick={onClose}
            style={{
              background: "rgba(255,255,255,.15)",
              color: "#fff",
              border: "1px solid rgba(255,255,255,.2)",
              borderRadius: 8,
              padding: "6px 12px",
              cursor: "pointer",
              fontWeight: 600,
            }}
          >
            Fermer
          </button>
        </div>

        <div style={modalStyles.body}>
          {formErrors.length > 0 && (
            <div
              style={{
                borderRadius: 16,
                border: "1px solid #fecaca",
                background: "#fff1f2",
                padding: 14,
                color: "#9f1239",
                marginBottom: 18,
              }}
            >
              {formErrors.map((m, i) => (
                <div key={`${m}-${i}`}>- {m}</div>
              ))}
            </div>
          )}

          {serverErrors.length > 0 && (
            <div
              style={{
                borderRadius: 12,
                border: "1px solid #fecaca",
                background: "#fff1f2",
                padding: 14,
                color: "#9f1239",
                marginBottom: 18,
              }}
            >
              <div style={{ fontWeight: 600, marginBottom: 8 }}>Erreur :</div>
              <ul style={{ margin: 0, paddingLeft: 20 }}>
                {serverErrors.map((err, i) => (
                  <li key={i}>{err}</li>
                ))}
              </ul>
            </div>
          )}

          {step === 1 && renderStepOne()}
          {step === 2 && renderStepTwo()}
          {step === 3 && renderStepThree()}
        </div>

        <div style={modalStyles.footer}>
          <button
            type="button"
            onClick={previousStep}
            style={{
              display: "inline-flex",
              alignItems: "center",
              gap: 6,
              fontSize: 13,
              fontWeight: 600,
              color: "#475569",
              background: "#fff",
              border: "1px solid #cbd5e1",
              borderRadius: 10,
              cursor: "pointer",
              padding: "10px 14px",
            }}
          >
            <LucideArrowLeft size={14} aria-hidden="true" />
            {step > 1 ? "Retour" : "Annuler"}
          </button>

          {step < 3 ? (
            (() => {
              // État désactivé explicite : opacité réduite, fond grisé et curseur
              // « non disponible » pour que le bouton ne paraisse jamais cliquable.
              const disabled = step === 2 && !stepTwoValid;
              return (
                <button
                  type="button"
                  onClick={handleNextStep}
                  disabled={disabled}
                  aria-disabled={disabled}
                  style={{
                    display: "inline-flex",
                    alignItems: "center",
                    gap: 8,
                    fontSize: 14,
                    fontWeight: 700,
                    color: disabled ? "#94a3b8" : "#ffffff",
                    background: disabled ? "#e2e8f0" : "#0f172a",
                    border: "1px solid " + (disabled ? "#e2e8f0" : "#0f172a"),
                    borderRadius: 12,
                    padding: "12px 22px",
                    cursor: disabled ? "not-allowed" : "pointer",
                    boxShadow: disabled
                      ? "none"
                      : "0 10px 24px rgba(15,23,42,.25)",
                    transition: "all .2s ease",
                  }}
                >
                  Continuer
                  <LucideArrowRight size={15} aria-hidden="true" />
                </button>
              );
            })()
          ) : (
            <button
              type="button"
              onClick={submit}
              disabled={!canSubmit || processing}
              style={{
                display: "inline-flex",
                alignItems: "center",
                gap: 8,
                fontSize: 14,
                fontWeight: 700,
                color: !canSubmit || processing ? "#94a3b8" : "#ffffff",
                background: !canSubmit || processing ? "#e2e8f0" : "#15803d",
                border:
                  "1px solid " + (!canSubmit || processing ? "#e2e8f0" : "#15803d"),
                borderRadius: 12,
                padding: "12px 22px",
                cursor: !canSubmit || processing ? "not-allowed" : "pointer",
                boxShadow:
                  !canSubmit || processing
                    ? "none"
                    : "0 10px 24px rgba(21,128,61,.25)",
                transition: "all .2s ease",
              }}
            >
              {processing ? "Envoi en cours…" : "Confirmer l'envoi"}
            </button>
          )}
        </div>
      </div>
    </div>
  );
}
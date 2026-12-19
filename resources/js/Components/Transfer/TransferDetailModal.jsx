import { useState, useEffect } from "react";
import { User, Users, Clock, ArrowRight, CheckCircle, XCircle, Calendar, MapPin, Building2, Shield, AlertCircle, Info } from "lucide-react";

/**
 * Helper pour convertir toute valeur en texte sûr pour l'affichage JSX
 * Évite l'erreur "Objects are not valid as a React child"
 * Utilise "Non spécifié" comme fallback par défaut au lieu de "—"
 * Accepte plusieurs valeurs et retourne la première truthy
 */
function safeText(...args) {
  const fallback = args[args.length - 1] === "Non spécifié" || typeof args[args.length - 1] === "string" && args.length > 1
    ? args.pop()
    : "Non spécifié";

  for (const val of args) {
    if (val === null || val === undefined) continue;
    if (typeof val === "string") {
      if (val.trim()) return val;
      continue;
    }
    if (typeof val === "number") return String(val);
    if (typeof val === "object") {
      if (val.nom && val.prenom) return `${val.prenom} ${val.nom}`;
      if (val.name) return val.name;
      if (val.nom) return val.nom;
      if (val.label) return val.label;
      if (val.title) return val.title;
      const firstStr = Object.values(val).find(v => typeof v === "string" && v?.trim());
      if (firstStr) return firstStr;
      continue;
    }
  }
  return fallback;
}

const modalStyles = {
  overlay: {
    position: 'fixed', inset: 0, zIndex: 9999,
    overflowY: 'auto', padding: '24px 16px',
    display: 'flex', alignItems: 'center', justifyContent: 'center',
    background: 'rgba(15,23,42,.56)', backdropFilter: 'blur(8px)',
  },
  modal: {
    width: 'min(700px, 100%)', maxHeight: '88vh',
    display: 'flex', flexDirection: 'column',
    background: '#f8fbff', border: '1px solid #d9e2ef',
    borderRadius: 24, boxShadow: '0 30px 60px rgba(15,23,42,.25)',
  },
  header: { padding: '20px 24px', flexShrink: 0 },
  body: { padding: '20px 24px', flex: 1, overflowY: 'auto', minHeight: 0 },
  footer: { padding: '16px 24px', borderTop: '1px solid #f0f0f0', background: '#fafafa', display: 'flex', justifyContent: 'space-between', alignItems: 'center', flexShrink: 0 },
};

function StatusPill({ status }) {
  const configs = {
    EN_ATTENTE_SOURCE:  { label: "Attente validation source",  bg: "#fff7ed", color: "#c2410c", dot: "#f97316" },
    EN_ATTENTE_ACCUEIL: { label: "Attente validation accueil", bg: "#ecfeff", color: "#155e75", dot: "#06b6d4" },
    EN_ATTENTE_PASTEUR: { label: "Attente validation pasteur", bg: "#f5f3ff", color: "#6d28d9", dot: "#7c3aed" },
    TERMINEE:           { label: "Terminée",        bg: "#f0fdf4", color: "#166534", dot: "#22c55e" },
    REFUSEE:            { label: "Refusée",         bg: "#fff1f2", color: "#9f1239", dot: "#f43f5e" },
    SOUMISE:            { label: "Soumise",         bg: "#eff6ff", color: "#1d4ed8", dot: "#3b82f6" },
    VALIDEE_SOURCE:     { label: "Validée source",  bg: "#f0f4ff", color: "#3730a3", dot: "#6366f1" },
    VALIDEE_ACCUEIL:    { label: "Validée accueil", bg: "#f0fdf4", color: "#14532d", dot: "#22c55e" },
  };
  const cfg = configs[status] || { label: status || "Inconnu", bg: "#f8fafc", color: "#475569", dot: "#94a3b8" };
  return (
    <span style={{ display: "inline-flex", alignItems: "center", padding: "4px 12px", borderRadius: "100px", fontSize: 11, fontWeight: 600, letterSpacing: "0.02em", textTransform: "uppercase", background: cfg.bg, color: cfg.color }}>
      <span style={{ width: 7, height: 7, borderRadius: "50%", background: cfg.dot, display: "inline-block", marginRight: 6 }} />
      {cfg.label}
    </span>
  );
}

function InfoCard({ icon: Icon, label, value, children }) {
  const displayValue = children ? undefined : safeText(value);
  return (
    <div style={{ background: "#fff", border: "1px solid #e2e8f0", borderRadius: 14, padding: "14px 16px", minWidth: 0 }}>
      <div style={{ display: "flex", gap: 8, alignItems: "center", marginBottom: 8, color: "#64748b", fontSize: 11, fontWeight: 700, textTransform: "uppercase" }}>
        <Icon size={14} />
        {label}
      </div>
      {children ? (
        <div>{children}</div>
      ) : (
        <div style={{ fontSize: 14, fontWeight: 600, color: "#0f172a", lineHeight: 1.4 }}>{displayValue}</div>
      )}
    </div>
  );
}

function Section({ title, icon: Icon, children, iconColor = "#64748b" }) {
  return (
    <div style={{ marginBottom: 20 }}>
      <div style={{ display: "flex", alignItems: "center", gap: 8, marginBottom: 12, paddingBottom: 8, borderBottom: "1px solid #e2e8f0" }}>
        <Icon size={16} style={{ color: iconColor }} />
        <span style={{ fontSize: 13, fontWeight: 700, color: "#334155", textTransform: "uppercase", letterSpacing: "0.06em" }}>{title}</span>
      </div>
      <div style={{ display: "grid", gap: 10, gridTemplateColumns: "repeat(auto-fit, minmax(200px, 1fr))" }}>
        {children}
      </div>
    </div>
  );
}

function _TwoColumn({ leftLabel, leftValue, rightLabel, rightValue, leftIcon, rightIcon }) {
  return (
    <div style={{ display: "grid", gridTemplateColumns: "1fr auto 1fr", gap: 12, alignItems: "start" }}>
      <InfoCard icon={leftIcon} label={leftLabel} value={leftValue} />
      <div style={{ width: 36, height: 36, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", background: "#f1f5f9", color: "#64748b", justifySelf: "center" }}>
        <ArrowRight size={16} />
      </div>
      <InfoCard icon={rightIcon} label={rightLabel} value={rightValue} />
    </div>
  );
}

function Badge({ children, bg, color, icon: Icon }) {
  return (
    <span style={{ display: "inline-flex", alignItems: "center", gap: 6, padding: "4px 10px", borderRadius: 999, fontSize: 11, fontWeight: 600, background: bg, color: color }}>
      {Icon && <Icon size={12} />}
      {children}
    </span>
  );
}

/**
 * Formate une date « Y-m-d H:i » (ou ISO) en « jj/mm/aaaa HH:mm » français.
 * Aucune date brute ne doit être affichée telle quelle dans l'interface.
 */
function formatDateTimeFr(value) {
  if (!value) return "Non spécifié";
  const date = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return String(value);
  return date.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

function formatRoleLabel(role) {
  if (!role) return "Non spécifié";
  const labels = {
    responsable_famille: "Responsable de famille",
    membre_famille: "Membre",
    membre: "Membre",
    conducteur: "Conducteur",
    bureau_conducteur: "Bureau des conducteurs",
    pasteur: "Pasteur",
    admin: "Administrateur",
    secretaire: "Secrétaire",
    tresorier: "Trésorier",
    point_focal: "Point focal",
    president_conducteurs: "Bureau des conducteurs",
  };
  return labels[role] || role;
}

export default function TransferDetailModal({ transfer, onApprove, onRefuse, onClose }) {
  const [showRefuse, setShowRefuse] = useState(false);
  const [reason, setReason] = useState("");
  const [processing, setProcessing] = useState(false);

  // Reset processing when transfer changes (e.g., after approval/rejection)
  useEffect(() => {
    if (transfer) {
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setProcessing(false);
    }
  }, [transfer]);

  if (!transfer) return null;

  const statusColors = {
    EN_ATTENTE_SOURCE:  { bg: "#fff7ed", color: "#c2410c", border: "#fed7aa" },
    EN_ATTENTE_ACCUEIL: { bg: "#ecfeff", color: "#155e75", border: "#a5f3fc" },
    EN_ATTENTE_PASTEUR: { bg: "#f5f3ff", color: "#6d28d9", border: "#d8b4fe" },
    TERMINEE:           { bg: "#f0fdf4", color: "#166534", border: "#bbf7d0" },
    REFUSEE:            { bg: "#fff1f2", color: "#9f1239", border: "#fecdd3" },
    SOUMISE:            { bg: "#eff6ff", color: "#1d4ed8", border: "#bfdbfe" },
    VALIDEE_SOURCE:     { bg: "#f0f4ff", color: "#3730a3", border: "#c7d2fe" },
    VALIDEE_ACCUEIL:    { bg: "#f0fdf4", color: "#14532d", border: "#bbf7d0" },
  };
  const sc = statusColors[transfer.status] || statusColors.SOUMISE;

  const type = transfer.type;
  // Règle globale : aucun code technique brut ne doit être affiché. Le libellé
  // serveur (type_label) prime, sinon mapping français, sinon libellé générique.
  const typeFallbackLabels = {
    member: "Transfert d'un membre",
    family: "Transfert d'une famille",
    member_emancipation: "Émancipation — création d'une nouvelle famille",
    member_attach: "Rattachement à une famille existante",
    member_external: "Sortie externe d'un membre",
    family_external: "Sortie externe d'une famille",
  };
  const typeLabel = transfer.type_label || typeFallbackLabels[type] || "Transfert";
  const isEmancipation = type === 'member_emancipation';
  const isAttach = type === 'member_attach';
  const isInternalMember = type === 'member';
  const isInternalFamily = type === 'family';
  const isExternal = transfer.transfer_mode === 'external' || transfer.is_external;

  const member = transfer.member;
  const sourceFamily = transfer.famille_source;
  const targetFamily = transfer.famille_cible;
  const sourceClass = transfer.classe_source;
  const targetClass = transfer.classe_cible;
  const createdBy = transfer.created_by;
  const validatedSource = transfer.validated_source;
  const validatedAccueil = transfer.validated_accueil;
  const motifType = transfer.motif_type;
  const autreMotif = transfer.autre_motif;

  const approve = () => { setProcessing(true); onApprove(transfer.id); };
  const refuse = () => { if (!reason.trim()) return; setProcessing(true); onRefuse(transfer.id, reason); };

  // Calculer le nom de la nouvelle famille pour émancipation
  const newFamilyName = isEmancipation && member
    ? `Famille ${member.nom}`
    : null;

  // ── Progression adaptée au réel workflow ──────────────────────────────
  // Le circuit dépend du type et de la classe de destination :
  //  - externe (sortie de la paroisse) : Soumis → Pasteur → Terminée ;
  //  - même classe (ex. émancipation interne) : Soumis → Conducteur source
  //    → Terminée (pas d'étape « accueil ») ;
  //  - inter-classes : Soumis → Conducteur source → Conducteur destinataire.
  // Chaque étape affiche l'intervenant réel (nom) et la date/heure
  // (jj/mm/aaaa HH:mm) quand elles existent.
  const isSameClass = !!sourceClass && !!targetClass &&
    sourceClass.id === targetClass.id;
  const progressionSteps = isExternal
    ? [
        { key: "soumis", label: "Soumis", doneFrom: 0 },
        { key: "pasteur", label: "Pasteur", doneFrom: 1 },
        { key: "terminee", label: "Terminée", doneFrom: 4 },
      ]
    : isSameClass || isEmancipation
      ? [
          { key: "soumis", label: "Soumis", doneFrom: 0 },
          { key: "source", label: "Conducteur source", doneFrom: 1 },
          { key: "terminee", label: "Terminée", doneFrom: 3 },
        ]
      : [
          { key: "soumis", label: "Soumis", doneFrom: 0 },
          { key: "source", label: "Conducteur source", doneFrom: 1 },
          { key: "accueil", label: "Conducteur destinataire", doneFrom: 3 },
          { key: "terminee", label: "Terminée", doneFrom: 5 },
        ];
  const progressOrder = [
    "SOUMISE",
    "EN_ATTENTE_SOURCE",
    "VALIDEE_SOURCE",
    "EN_ATTENTE_ACCUEIL",
    "VALIDEE_ACCUEIL",
    "EN_ATTENTE_PASTEUR",
    "TERMINEE",
  ];
  const currentProgressIdx = progressOrder.indexOf(transfer.status);
  const isRefused = transfer.status === "REFUSEE";
  const stepDetail = {
    soumis: createdBy ? safeText(createdBy.nom) : null,
    soumissionDate: formatDateTimeFr(transfer.created_at),
    source: validatedSource?.nom ? safeText(validatedSource.nom) : null,
    sourceDate: validatedSource?.date ? formatDateTimeFr(validatedSource.date) : null,
    accueil: validatedAccueil?.nom ? safeText(validatedAccueil.nom) : null,
    accueilDate: validatedAccueil?.date ? formatDateTimeFr(validatedAccueil.date) : null,
    pasteur: null,
  };

  return (
    <div style={modalStyles.overlay} onClick={onClose}>
      <div style={modalStyles.modal} onClick={e => e.stopPropagation()}>
        {/* En-tête modal */}
        <div style={{ ...modalStyles.header, background: sc.bg, borderBottom: `1px solid ${sc.border}`, display: "flex", justifyContent: "space-between", alignItems: "flex-start", gap: 12 }}>
          <div style={{ display: "flex", gap: 12, alignItems: "flex-start", minWidth: 0 }}>
            <div style={{ width: 44, height: 44, borderRadius: 12, background: sc.color, color: "#fff", display: "flex", alignItems: "center", justifyContent: "center", flexShrink: 0 }}>
              {isInternalMember || isEmancipation || isAttach ? <User size={18} /> : isInternalFamily ? <Users size={18} /> : <Building2 size={18} />}
            </div>
            <div>
              <div style={{ fontSize: 17, fontWeight: 800, color: "#0f172a", lineHeight: 1.2 }}>
                {safeText(
                  member?.name,
                  member?.nom ? `${member.prenom} ${member.nom}` : undefined,
                  sourceFamily?.nom,
                  "Non spécifié"
                )}
                {(isInternalMember || isEmancipation || isAttach) && sourceFamily && (
                  <span style={{ fontSize: 13, fontWeight: 500, color: "#64748b", marginLeft: 8 }}>
                    — {safeText(sourceFamily.nom)}
                  </span>
                )}
              </div>
              <div style={{ display: "flex", gap: 6, marginTop: 4, flexWrap: "wrap", alignItems: "center" }}>
                <Badge>{typeLabel}</Badge>
                <span className="mono" style={{ color: "#64748b", fontSize: 11 }}>{transfer.reference}</span>
                <StatusPill status={transfer.status} />
              </div>
            </div>
          </div>
          <button onClick={onClose} style={{ border: "none", background: "rgba(0,0,0,.08)", borderRadius: "50%", width: 32, height: 32, display: "flex", alignItems: "center", justifyContent: "center", cursor: "pointer", flexShrink: 0 }}>
            <XCircle size={16} style={{ color: "#64748b" }} />
          </button>
        </div>

        {/* Corps */}
        <div style={modalStyles.body}>
          {/* 0. Progression du circuit — adaptée au workflow réel */}
          <div style={{
            background: isRefused ? "#fff1f2" : "#f8fafc",
            border: `1px solid ${isRefused ? "#fecdd3" : "#e2e8f0"}`,
            borderRadius: 14,
            padding: 16,
            minWidth: 0,
            overflowWrap: "anywhere",
          }}>
            <div style={{ fontSize: 11, fontWeight: 700, color: isRefused ? "#9f1239" : "#475569", textTransform: "uppercase", marginBottom: 12 }}>
              {isRefused ? "Demande refusée" : "Progression de la demande"}
            </div>
            <div style={{ display: "flex", alignItems: "flex-start", gap: 0, flexWrap: "wrap", rowGap: 14 }}>
              {progressionSteps.map((step, i) => {
                const done = !isRefused && currentProgressIdx >= step.doneFrom;
                const current = !isRefused &&
                  currentProgressIdx >= step.doneFrom &&
                  (i === progressionSteps.length - 1 || currentProgressIdx < progressionSteps[i + 1].doneFrom);
                const intervenant = stepDetail[step.key];
                const dateEtape = step.key === "soumis"
                  ? stepDetail.soumissionDate
                  : step.key === "source"
                    ? stepDetail.sourceDate
                    : step.key === "accueil"
                      ? stepDetail.accueilDate
                      : null;
                return (
                  <div key={step.key} style={{ display: "flex", alignItems: "flex-start", flex: "1 1 0", minWidth: 120 }}>
                    <div style={{ display: "flex", flexDirection: "column", alignItems: "flex-start", minWidth: 0, flex: 1 }}>
                      <div style={{ display: "flex", alignItems: "center", width: "100%" }}>
                        <div style={{
                          width: 26, height: 26, borderRadius: "50%", flexShrink: 0,
                          display: "flex", alignItems: "center", justifyContent: "center",
                          fontSize: 12, fontWeight: 800,
                          background: isRefused && i === 0 ? "#fecdd3" : done ? "#16a34a" : current ? "#f59e0b" : "#e2e8f0",
                          color: done || current ? "#fff" : "#64748b",
                        }}>
                          {done && !current ? <CheckCircle size={14} /> : current ? "…" : i + 1}
                        </div>
                        {i < progressionSteps.length - 1 && (
                          <div style={{ flex: 1, height: 2, background: done && currentProgressIdx >= progressionSteps[i + 1].doneFrom ? "#16a34a" : "#e2e8f0" }} />
                        )}
                      </div>
                      <div style={{ marginTop: 6, minWidth: 0 }}>
                        <div style={{ fontSize: 12, fontWeight: 700, color: isRefused ? "#9f1239" : done ? "#166534" : current ? "#92400e" : "#64748b" }}>
                          {step.label}
                        </div>
                        {intervenant && (
                          <div style={{ fontSize: 11, color: "#334155", overflowWrap: "anywhere" }}>{intervenant}</div>
                        )}
                        {dateEtape && (
                          <div style={{ fontSize: 11, color: "#64748b" }}>{dateEtape}</div>
                        )}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
            {isRefused && (
              <div style={{ marginTop: 10, fontSize: 12, color: "#9f1239", overflowWrap: "anywhere" }}>
                La demande a été refusée par {validatedSource?.nom ? safeText(validatedSource.nom) : "un responsable"}
                {validatedSource?.date ? ` le ${formatDateTimeFr(validatedSource.date)}` : ""}.
              </div>
            )}
          </div>

          {/* 1. Bénéficiaire & Situation actuelle */}
          {member && (
            <Section title="Bénéficiaire & Situation actuelle" icon={User} iconColor={isEmancipation ? "#22c55e" : isAttach ? "#a855f7" : "#f97316"}>
              <InfoCard icon={User} label="Nom complet" value={safeText(`${member?.prenom} ${member?.nom}`)} />
              {member.code_membre && <InfoCard icon={Shield} label="Code membre" value={safeText(member.code_membre)} />}
              {member.date_naissance && (
                <InfoCard icon={Calendar} label="Date de naissance" value={member.date_naissance}>
                  <div style={{ display: "flex", alignItems: "center", gap: 8, marginTop: 4 }}>
                    <Badge
                      bg={member.age !== null && member.age >= 18 ? "#dcfce7" : "#fef3c7"}
                      color={member.age !== null && member.age >= 18 ? "#166534" : "#92400e"}
                      icon={member.age !== null && member.age >= 18 ? CheckCircle : AlertCircle}
                    >
                      {member.age !== null ? `${member.age} an${member.age > 1 ? 's' : ''}` : 'Âge inconnu'}
                      {member.age !== null && member.age >= 18 && isEmancipation && ' Majeur'}
                    </Badge>
                  </div>
                </InfoCard>
              )}
              {member.telephone && <InfoCard icon={Info} label="Téléphone" value={safeText(member.telephone)} />}
              {member.email && <InfoCard icon={Info} label="Email" value={safeText(member.email)} />}
              <InfoCard icon={Shield} label="Rôle dans la famille" value={formatRoleLabel(member.role_in_family)} />
              {member.classe_nom && <InfoCard icon={Building2} label="Classe actuelle" value={safeText(member.classe_nom)} />}
            </Section>
          )}

          {/* Famille source pour transfert membre (émancipation, rattachement, transfert membre) */}
          {(isInternalMember || isEmancipation || isAttach) && sourceFamily && (
            <Section title="Famille d'origine" icon={Users} iconColor="#06b6d4">
              <InfoCard icon={Users} label="Nom de la famille" value={safeText(sourceFamily.nom)} />
              {sourceFamily.code_famille && <InfoCard icon={Shield} label="Code famille" value={safeText(sourceFamily.code_famille)} />}
              {sourceFamily.responsable && <InfoCard icon={User} label="Responsable actuel" value={safeText(sourceFamily.responsable?.nom)} />}
              <InfoCard icon={Building2} label="Classe d'origine" value={safeText(sourceFamily.classe_nom, sourceFamily?.classe?.nom, "Non spécifié")} />
              <InfoCard icon={Info} label="Membres restants" value={sourceFamily.membres_count ? `${sourceFamily.membres_count} membre${sourceFamily.membres_count > 1 ? 's' : ''}` : "Non spécifié"} />
            </Section>
          )}

          {/* Famille source pour transfert famille */}
          {isInternalFamily && sourceFamily && (
            <Section title="Famille source" icon={Users} iconColor="#06b6d4">
              <InfoCard icon={Users} label="Nom de la famille" value={safeText(sourceFamily.nom)} />
              {sourceFamily.code_famille && <InfoCard icon={Shield} label="Code famille" value={safeText(sourceFamily.code_famille)} />}
              {sourceFamily.responsable && <InfoCard icon={User} label="Responsable actuel" value={safeText(sourceFamily.responsable?.nom)} />}
              <InfoCard icon={Building2} label="Classe d'origine" value={safeText(sourceFamily.classe_nom, sourceFamily?.classe?.nom, "Non spécifié")} />
              <InfoCard icon={Info} label="Membres restants" value={sourceFamily.membres_count ? `${sourceFamily.membres_count} membre${sourceFamily.membres_count > 1 ? 's' : ''}` : "Non spécifié"} />
            </Section>
          )}

          {/* 2. Destination & Impact selon le type */}
          <Section title="Destination & Impact de la validation" icon={ArrowRight} iconColor="#64748b">
            {isEmancipation && (
              <div style={{ background: "#f0fdf4", border: "1px solid #bbf7d0", borderRadius: 14, padding: "16px" }}>
                <div style={{ display: "flex", alignItems: "flex-start", gap: 10, marginBottom: 12 }}>
                  <div style={{ width: 40, height: 40, borderRadius: 10, background: "#dcfce7", color: "#166534", display: "flex", alignItems: "center", justifyContent: "center", flexShrink: 0 }}>
                    <Users size={18} />
                  </div>
                  <div>
                    <div style={{ fontWeight: 700, color: "#166534", marginBottom: 4 }}>Création d'une nouvelle famille</div>
                    <div style={{ fontSize: 13, color: "#166534" }}>
                      <span>L'approbation créera la nouvelle famille </span>
                      <strong>{newFamilyName}</strong>
                      {targetClass?.nom && (
                        <span>{` dans la classe `}<strong>{safeText(targetClass.nom)}</strong></span>
                      )}
                      <span>{" et attribuera le rôle de "}</span>
                      <strong>Responsable de famille</strong>
                      <span>{" au membre."}</span>
                    </div>
                  </div>
                </div>
                <div style={{ display: "grid", gap: 8, gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))" }}>
                  <InfoCard icon={Building2} label="Classe de rattachement" value={safeText(targetClass?.nom, member?.classe_nom || "Classe actuelle par défaut")} />
                </div>
              </div>
            )}

            {isAttach && targetFamily && (
              <div style={{ background: "#faf5ff", border: "1px solid #e9d5ff", borderRadius: 14, padding: "16px" }}>
                <div style={{ display: "flex", alignItems: "flex-start", gap: 10, marginBottom: 12 }}>
                  <div style={{ width: 40, height: 40, borderRadius: 10, background: "#f3e8ff", color: "#a855f7", display: "flex", alignItems: "center", justifyContent: "center", flexShrink: 0 }}>
                    <Users size={18} />
                  </div>
                  <div>
                    <div style={{ fontWeight: 700, color: "#a855f7", marginBottom: 4 }}>Rattachement à une famille existante</div>
                    <div style={{ fontSize: 13, color: "#6b21a8" }}>
                      <span>Le membre rejoindra la famille </span>
                      <strong>{safeText(targetFamily.nom)}</strong>
                      {targetFamily.code_famille && <span>{` (${safeText(targetFamily.code_famille)})`}</span>}
                      {targetFamily.responsable ? (
                        <>
                          <span>{" dont le responsable est "}</span>
                          <strong>{safeText(targetFamily.responsable.nom)}</strong>
                          <span>{"."}</span>
                        </>
                      ) : (
                        <span>{"."}</span>
                      )}
                    </div>
                  </div>
                </div>
                <div style={{ display: "grid", gap: 8, gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))" }}>
                  <InfoCard icon={Users} label="Famille cible" value={safeText(targetFamily.nom)} />
                  {targetFamily.code_famille && <InfoCard icon={Shield} label="Code famille" value={safeText(targetFamily.code_famille)} />}
                  {targetFamily.responsable && <InfoCard icon={User} label="Responsable cible" value={safeText(targetFamily.responsable.nom)} />}
                  {targetFamily.classe_nom && <InfoCard icon={Building2} label="Classe de la famille cible" value={safeText(targetFamily.classe_nom)} />}
                </div>
                {(motifType || autreMotif) && (
                  <div style={{ marginTop: 12, padding: 12, background: "#fff", borderRadius: 10, border: "1px dashed #e9d5ff" }}>
                    <div style={{ fontSize: 11, fontWeight: 700, color: "#a855f7", textTransform: "uppercase", marginBottom: 6 }}>Motif du rattachement</div>
                    <div style={{ fontSize: 13, color: "#6b21a8" }}>
                      {motifType === 'mariage' && 'Mariage'}
                      {motifType === 'regroupement' && 'Regroupement familial'}
                      {motifType === 'autre' && 'Autre'}
                      {autreMotif && <span style={{ marginLeft: 8 }}>: {safeText(autreMotif)}</span>}
                    </div>
                  </div>
                )}
              </div>
            )}

            {!isEmancipation && !isAttach && !isExternal && (
              <div style={{ display: "grid", gap: 10, gridTemplateColumns: "1fr auto 1fr", alignItems: "center" }}>
                <InfoCard icon={Building2} label="Depuis (classe source)" value={safeText(sourceClass?.nom, sourceFamily?.classe_nom, "Non spécifié")} />
                <div style={{ width: 36, height: 36, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", background: sc.bg, border: `1px solid ${sc.border}`, color: sc.color, justifySelf: "center" }}>
                  <ArrowRight size={16} />
                </div>
                <InfoCard icon={Building2} label="Vers (classe cible)" value={safeText(targetClass?.nom, "Non spécifié")} />
              </div>
            )}

            {isExternal && (
              <div style={{ display: "grid", gap: 10, gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))" }}>
                <InfoCard icon={MapPin} label="Ville de destination" value={safeText(transfer.destination_city, "Non spécifié")} />
                <InfoCard icon={Building2} label="Église de destination" value={safeText(transfer.destination_church, "Non spécifié")} />
                <InfoCard icon={Building2} label="Classe source" value={safeText(sourceClass?.nom, sourceFamily?.classe_nom, "Non spécifié")} />
              </div>
            )}

            {isInternalFamily && !isEmancipation && !isAttach && (
              <div style={{ display: "grid", gap: 10, gridTemplateColumns: "1fr auto 1fr", alignItems: "center" }}>
                <InfoCard icon={Users} label="Depuis (famille source)" value={safeText(sourceFamily?.nom, "Non spécifié")} />
                <div style={{ width: 36, height: 36, borderRadius: "50%", display: "flex", alignItems: "center", justifyContent: "center", background: sc.bg, border: `1px solid ${sc.border}`, color: sc.color, justifySelf: "center" }}>
                  <ArrowRight size={16} />
                </div>
                <InfoCard icon={Building2} label="Vers (classe cible)" value={safeText(targetClass?.nom, "Non spécifié")} />
              </div>
            )}
          </Section>

          {/* 3. Motif & Historique */}
          {transfer.reason && (
            <Section title="Motif détaillé" icon={Info} iconColor="#64748b">
              <InfoCard icon={Info} label="Commentaire" value={safeText(transfer.reason)} />
            </Section>
          )}

          {/* Motif du refus - affiché quand le statut est REFUSEE */}
          {transfer.status === 'REFUSEE' && (transfer.refusal_reason || transfer.motif_refus) && (
            <Section title="Motif du refus" icon={AlertCircle} iconColor="#ef4444">
              <div style={{ background: "#fff1f2", border: "1px solid #fecdd3", borderRadius: 12, padding: "16px" }}>
                <div style={{ display: "flex", alignItems: "flex-start", gap: 10, marginBottom: 12 }}>
                  <div style={{ width: 32, height: 32, borderRadius: 8, background: "#fee2e2", color: "#dc2626", display: "flex", alignItems: "center", justifyContent: "center", flexShrink: 0 }}>
                    <AlertCircle size={16} />
                  </div>
                  <div style={{ flex: 1 }}>
                    <div style={{ fontWeight: 700, color: "#9f1239", marginBottom: 4 }}>Raison du refus</div>
                    <div style={{ fontSize: 14, color: "#9f1239", lineHeight: 1.5 }}>
                      {safeText(transfer.refusal_reason || transfer.motif_refus)}
                    </div>
                  </div>
                </div>
                {(validatedSource || validatedAccueil) && (
                  <div style={{ display: "flex", gap: 8, flexWrap: "wrap", fontSize: 12, color: "#9f1239" }}>
                    {validatedSource && (
                      <span>Refusé par le conducteur source : <strong>{safeText(validatedSource.nom)}</strong> ({formatRoleLabel(validatedSource.role)}) le {formatDateTimeFr(validatedSource.date)}</span>
                    )}
                    {validatedAccueil && !validatedSource && (
                      <span>Refusé par le conducteur destinataire : <strong>{safeText(validatedAccueil.nom)}</strong> ({formatRoleLabel(validatedAccueil.role)}) le {formatDateTimeFr(validatedAccueil.date)}</span>
                    )}
                  </div>
                )}
              </div>
            </Section>
          )}

          {(validatedSource || validatedAccueil) && (
            <Section title="Historique des validations" icon={Shield} iconColor="#64748b">
              {validatedSource && (
                <InfoCard icon={CheckCircle} label="Conducteur source" value={formatDateTimeFr(validatedSource.date)}>
                  <div style={{ marginTop: 4 }}>
                    <Badge bg="#dbeafe" color="#1e40af">{safeText(validatedSource.nom)}</Badge>
                    <Badge bg="#f1f5f9" color="#475569">{formatRoleLabel(validatedSource.role)}</Badge>
                  </div>
                </InfoCard>
              )}
              {validatedAccueil && (
                <InfoCard icon={CheckCircle} label="Conducteur destinataire" value={formatDateTimeFr(validatedAccueil.date)}>
                  <div style={{ marginTop: 4 }}>
                    <Badge bg="#dcfce7" color="#166534">{safeText(validatedAccueil.nom)}</Badge>
                    <Badge bg="#f1f5f9" color="#475569">{formatRoleLabel(validatedAccueil.role)}</Badge>
                  </div>
                </InfoCard>
              )}
              {createdBy && !validatedSource && (
                <InfoCard icon={User} label="Demandeur" value={formatDateTimeFr(transfer.created_at)}>
                  <div style={{ marginTop: 4 }}>
                    <Badge bg="#f1f5f9" color="#475569">{safeText(createdBy.nom)}</Badge>
                    <Badge bg="#f1f5f9" color="#475569">{formatRoleLabel(createdBy.role)}</Badge>
                  </div>
                </InfoCard>
              )}
            </Section>
          )}

          {/* 4. Informations demandeur */}
          {createdBy && !validatedSource && !validatedAccueil && (
            <Section title="Demandeur" icon={User} iconColor="#64748b">
              <InfoCard icon={User} label="Nom" value={safeText(createdBy.nom)} />
              <InfoCard icon={Shield} label="Rôle" value={formatRoleLabel(createdBy.role)} />
              <InfoCard icon={Clock} label="Date de soumission" value={formatDateTimeFr(transfer.created_at)} />
            </Section>
          )}

          {/* Actions */}
          {transfer.requires_action ? (
            !showRefuse ? (
              <div style={{ display: "flex", gap: 10, marginTop: 8 }}>
                <button type="button" className="btn btn-primary" onClick={approve} disabled={processing} style={{ flex: 1 }}>
                  <CheckCircle size={15} />
                  {processing ? "Traitement..." : "Approuver"}
                </button>
                <button type="button" className="btn btn-danger" onClick={() => setShowRefuse(true)} disabled={processing} style={{ flex: 1 }}>
                  <XCircle size={15} />
                  Refuser
                </button>
              </div>
            ) : (
              <div style={{ borderRadius: 14, background: "#fff1f2", border: "1px solid #fecdd3", padding: 14, marginTop: 8 }}>
                <textarea className="field" rows={3} value={reason} onChange={e => setReason(e.target.value)} placeholder="Motif du refus (obligatoire)" style={{ resize: "vertical", marginBottom: 10, width: "100%", padding: "10px 12px", borderRadius: 8, border: "1px solid #fca5a5", fontSize: 13 }} />
                <div style={{ display: "flex", gap: 10 }}>
                  <button type="button" className="btn btn-ghost" onClick={() => { setShowRefuse(false); setReason(""); }} style={{ flex: 1 }}>Annuler</button>
                  <button type="button" className="btn btn-danger" onClick={refuse} disabled={!reason.trim() || processing} style={{ flex: 1 }}>Confirmer le refus</button>
                </div>
              </div>
            )
          ) : (
            transfer.status === 'EN_ATTENTE_ACCUEIL' && validatedSource && (
              <div style={{ borderRadius: 12, background: "#eff6ff", border: "1px solid #bfdbfe", padding: "12px 14px", color: "#334155", fontSize: 14, lineHeight: 1.5, marginTop: 8 }}>
                <strong style={{ color: "#1d4ed8" }}>En attente du conducteur d'accueil.</strong>{" "}
                <span>Validé par </span>
                <strong>{safeText(validatedSource.nom)}</strong>
                <span>{` le ${formatDateTimeFr(validatedSource.date)}. La demande attend la classe `}</span>
                <strong>{safeText(targetClass?.nom, "d'accueil")}</strong>
                <span>{"."}</span>
              </div>
            )
          )}
        </div>

        {/* Footer */}
        <div style={modalStyles.footer}>
          <button
            type="button"
            onClick={onClose}
            style={{
              fontSize: 13,
              fontWeight: 600,
              color: "#64748b",
              background: "none",
              border: "none",
              cursor: "pointer",
              padding: "6px 8px",
            }}
          >
            Fermer
          </button>
        </div>
      </div>
    </div>
  );
}
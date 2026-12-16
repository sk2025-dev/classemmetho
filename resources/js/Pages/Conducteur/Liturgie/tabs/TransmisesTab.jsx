import { useState } from "react";
import { withBasePath } from "../../../../Utils/urlHelper";
import {
    formatProgrammeRow,
    programmeStatutLabel,
} from "../../../Liturgie/forms/programmeObseques";
import { HandHeart, Heart, FileText, Eye } from "lucide-react";
import {
    ANNONCE_TYPES,
    getStatusLabel,
    getDossierStageLabel,
} from "../../../Liturgie/constants/workflowLabels";
import { heureCulteResolve } from "../../../Liturgie/forms/HeureCulteSelector";

const BADGE_CONFIG = {
    grace:  { label: 'Action de grâce',       icon: HandHeart, bg: '#fef3c7', color: '#d97706' },
    priere: { label: "Prière d'intercession", icon: Heart, bg: '#ede9fe', color: '#7c3aed' },
};

const MOTIFS_GRACE = [
    { value: "guerison",        label: "Guérison" },
    { value: "deuil",           label: "Deuil" },
    { value: "mariage",         label: "Bénédiction de Mariage" },
    { value: "autres_bienfaits",label: "Autre(s) bienfait(s)" },
];
const MOTIFS_INTERCESSION = [
    { value: "soutien_assistance", label: "Soutien et assistance" },
    { value: "maladie",            label: "Maladie" },
    { value: "autre_probleme",     label: "Autre(s) problème(s)" },
];

function formatDT(val) {
    if (!val) return '—';
    const d = new Date(val);
    if (isNaN(d)) return val;
    return d.toLocaleDateString('fr-FR', { day:'2-digit', month:'2-digit', year:'numeric' })
        + ' à ' + d.toLocaleTimeString('fr-FR', { hour:'2-digit', minute:'2-digit' });
}

function Row({ label, value }) {
    if (!value && value !== false) return null;
    return (
        <div style={{ display:'flex', gap:8, alignItems:'flex-start' }}>
            <span style={{ color:'#64748b', minWidth:130, flexShrink:0, fontSize:12 }}>{label}</span>
            <span style={{ fontWeight:600, color:'#1e2070', fontSize:13 }}>{value}</span>
        </div>
    );
}

function MiniDetail({ item, isAnn, onClose }) {
    const typeKey = item.type_annonce || item.type_acte;
    const b = isAnn ? (BADGE_CONFIG[typeKey] || { label: typeKey, icon: Heart, bg:'#ede9fe', color:'#7c3aed' }) : null;
    const submitter = item.createur
        ? `${item.createur.prenom} ${item.createur.nom}${item.createur.role ? ' · ' + item.createur.role : ''}`
        : item.membre
            ? `${item.membre.prenom} ${item.membre.nom}`
            : '—';

    // Motif label (+ précision saisie quand le motif « Autre » est choisi)
    const motifVal = item.details?.motif;
    const motifLabelBase = motifVal
        ? ([...MOTIFS_GRACE, ...MOTIFS_INTERCESSION].find(m => m.value === motifVal)?.label || motifVal)
        : null;
    const motifAutre = String(item.details?.motif_autre ?? '').trim();
    const motifLabel = motifLabelBase
        ? (motifAutre ? `${motifLabelBase} — ${motifAutre}` : motifLabelBase)
        : null;

    const dateSouhaitee = item.date_souhaitee || item.details?.date_annonce;
    // Heure finale : créneau choisi, ou heure libre au format HH:MM si « Autre »
    const heureCulte = (() => {
        const brute = item.details?.heure_culte;
        if (!brute) return null;
        const resolvee = heureCulteResolve(brute, item.details?.heure_culte_libre);
        return resolvee || String(brute);
    })();
    const temoignage   = item.details?.temoignage_public;
    const contenu      = item.details?.contenu || item.message;
    const ficheStatuts = [
        'TRANSMISE_AU_BUREAU_CONDUCTEUR',
        'TRANSMISE_AU_PASTEUR',
        'VALIDEE',
        'PUBLIEE',
        'ARCHIVEE',
    ];
    const ficheUrl = item.id && ficheStatuts.includes(item.statut)
        ? withBasePath(
              "",
              isAnn
                  ? `/conducteur/annonces/${item.id}/fiche?preview=1`
                  : `/conducteur/liturgie/${item.id}/fiche?preview=1`,
          )
        : null;

    return (
        <div style={{ position:'fixed', inset:0, background:'rgba(0,0,0,0.4)', zIndex:9999, display:'flex', alignItems:'center', justifyContent:'center' }} onClick={onClose}>
            <div style={{ background:'#fff', borderRadius:16, padding:28, minWidth:360, maxWidth:480, boxShadow:'0 8px 40px rgba(0,0,0,0.2)', width:'90%' }} onClick={e => e.stopPropagation()}>

                {/* Header */}
                <div style={{ display:'flex', alignItems:'center', justifyContent:'space-between', marginBottom:20 }}>
                    <div style={{ display:'flex', alignItems:'center', gap:8 }}>
                        {isAnn && b && (
                            <span style={{ background:b.bg, color:b.color, borderRadius:20, padding:'3px 12px', fontSize:12, fontWeight:700, display: 'inline-flex', alignItems: 'center', gap: 4 }}>
                                {b.icon ? <b.icon size={14} /> : <Heart size={14} />} {b.label}
                            </span>
                        )}
                        {!isAnn && (
                            <span style={{ background:'#e0e7ff', color:'#3730a3', borderRadius:20, padding:'3px 12px', fontSize:12, fontWeight:700, display: 'inline-flex', alignItems: 'center', gap: 4 }}>
                                <FileText size={14} /> Détails de la demande
                            </span>
                        )}
                    </div>
                    <button onClick={onClose} style={{ background:'none', border:'none', fontSize:22, cursor:'pointer', color:'#94a3b8', lineHeight:1 }}>×</button>
                </div>

                {/* Rows */}
                <div style={{ display:'flex', flexDirection:'column', gap:12 }}>
                    <Row label="Soumis par" value={submitter} />
                    {item.membre && (
                        <Row label="Membre concerné" value={`${item.membre.prenom} ${item.membre.nom}`} />
                    )}
                    <Row label="Date de soumission" value={formatDT(item.created_at)} />

                    {/* ── MARIAGE ── */}
                    {!isAnn && item.type_acte === 'mariage' && (<>
                        {(item.details?.epoux_prenom || item.details?.epoux_nom) && (
                            <Row label="Conjoint(e)" value={`${item.details.epoux_prenom || ''} ${item.details.epoux_nom || ''}`.trim()} />
                        )}
                        {item.details?.epoux_nat && (
                            <Row label="Nationalité" value={item.details.epoux_nat} />
                        )}
                        {item.details?.epoux_date_naissance && (
                            <Row label="Date de naissance" value={new Date(item.details.epoux_date_naissance).toLocaleDateString('fr-FR')} />
                        )}
                        {item.details?.epoux_eglise && (
                            <Row label="Église du conjoint" value={item.details.epoux_eglise} />
                        )}
                    </>)}

                    {/* ── DÉCÈS : programme d'obsèques ── */}
                    {!isAnn && item.type_acte === 'deces' &&
                        Array.isArray(item.details?.programme_evenements) &&
                        item.details.programme_evenements.length > 0 && (
                        <div style={{ marginTop:4 }}>
                            <div style={{ fontSize:11, color:'#64748b', marginBottom:6, textTransform:'uppercase', letterSpacing:'0.06em' }}>
                                Programme d'obsèques — {programmeStatutLabel(item.details?.programme_statut)}
                                {item.details?.programme_clos_par_nom ? ` (par ${item.details.programme_clos_par_nom})` : ''}
                            </div>
                            {item.details.programme_evenements.map((ev, i) => (
                                <div key={i} style={{ fontSize:13, color:'#334155', padding:'2px 0' }}>
                                    • {formatProgrammeRow(ev)}
                                </div>
                            ))}
                        </div>
                    )}

                    {/* ── BAPTÊME ── */}
                    {!isAnn && item.type_acte === 'bapteme' && (<>
                        {item.details?.personne && (
                            <Row label="Personne à baptiser" value={item.details.personne} />
                        )}
                        {item.details?.date_naissance && (
                            <Row label="Date de naissance" value={new Date(item.details.date_naissance).toLocaleDateString('fr-FR')} />
                        )}
                        {item.details?.deja_baptise && (
                            <Row label="Déjà baptisé(e)" value={item.details.deja_baptise} />
                        )}
                        {item.details?.observations && (
                            <Row label="Observations" value={item.details.observations} />
                        )}
                    </>)}

                    {isAnn && motifLabel && (
                        <Row label="Motif" value={motifLabel} />
                    )}
                    {isAnn && dateSouhaitee && (
                        <Row label="Date souhaitée" value={new Date(dateSouhaitee).toLocaleDateString('fr-FR', { day:'2-digit', month:'long', year:'numeric' })} />
                    )}
                    {isAnn && heureCulte && (
                        <Row label="Heure du culte" value={heureCulte} />
                    )}
                    {isAnn && temoignage !== undefined && temoignage !== null && (
                        <Row label="Témoignage public" value={temoignage ? 'Oui' : 'Non'} />
                    )}

                    {isAnn && contenu && (
                        <div style={{ marginTop:4 }}>
                            <div style={{ fontSize:11, color:'#64748b', marginBottom:6, textTransform:'uppercase', letterSpacing:'0.06em' }}>Contenu</div>
                            <div style={{ background:'#f8faff', border:'1px solid #e0e7ff', borderRadius:10, padding:'12px 16px', color:'#374151', lineHeight:1.7, fontSize:13 }}>
                                {contenu}
                            </div>
                        </div>
                    )}
                </div>

                {ficheUrl && (
                    <a href={ficheUrl} target="_blank" rel="noreferrer" style={{ display:'inline-flex', alignItems:'center', gap:8, marginTop:20, background:'linear-gradient(135deg,#7c3aed,#5b21b6)', color:'#fff', borderRadius:10, padding:'10px 20px', textDecoration:'none', fontWeight:700, fontSize:13 }}>
                        <Eye size={14} /> Voir la fiche
                    </a>
                )}
            </div>
        </div>
    );
}

// ── Flux unique : actes liturgiques + demandes de prière transmis ──
const PER_PAGE = 10;
const ETAPES = ["Soumise", "Conducteur", "Bureau des conducteurs", "Pasteur", "Validée"];
const STATUTS_TERMINES = ["VALIDEE", "PUBLIEE", "CELEBRE", "TERMINE", "ARCHIVEE", "ADMIS"];

// Index de l'étape en cours, déduit du statut (et du suivi sacrement si présent)
function etapeCourante(item) {
    const statut = String(item?.statut || "").toUpperCase();
    const suivi = item?.suivi_sacrement || item?.details?.suivi_sacrement || {};
    if (STATUTS_TERMINES.includes(statut)) return 4;
    if (statut === "TRANSMISE_AU_PASTEUR") return suivi.etape === "transmis" ? 2 : 3;
    if (statut === "TRANSMISE_AU_BUREAU_CONDUCTEUR" || statut === "REFUSEE_PAR_BUREAU_CONDUCTEUR") return 2;
    if (statut === "REFUSEE_PAR_PASTEUR") return 3;
    return 1;
}

function libelleStatut(item) {
    const suivi = item?.suivi_sacrement || item?.details?.suivi_sacrement;
    return suivi?.etape ? getDossierStageLabel(item) : getStatusLabel(item?.statut);
}

function Etapes({ courante, refusee }) {
    return (
        <ol style={{ display: "flex", gap: 6, listStyle: "none", margin: "10px 0 0", padding: 0, flexWrap: "wrap" }}>
            {ETAPES.map((label, i) => {
                const faite = i < courante || (i === courante && courante === ETAPES.length - 1);
                const active = i === courante && !faite;
                const bg = refusee && i === courante ? "#fee2e2" : faite ? "#dcfce7" : active ? "#e0e7ff" : "#f1f5f9";
                const color = refusee && i === courante ? "#b91c1c" : faite ? "#15803d" : active ? "#3730a3" : "#94a3b8";
                return (
                    <li key={label} aria-current={active ? "step" : undefined}
                        style={{ background: bg, color, borderRadius: 999, padding: "3px 10px", fontSize: 11, fontWeight: 700 }}>
                        {i + 1}. {label}
                    </li>
                );
            })}
        </ol>
    );
}

export default function TransmisesTab({ transmises = [], annTransmises = [], openModal, prettyType }) {
    const [detail, setDetail] = useState(null); // { item, isAnn }
    const [page, setPage] = useState(1);

    const flux = [
        ...transmises.map((item) => ({ item, isAnn: false })),
        ...annTransmises.map((item) => ({ item, isAnn: true })),
    ].sort((a, b) =>
        String(b.item.updated_at || b.item.created_at || "").localeCompare(
            String(a.item.updated_at || a.item.created_at || ""),
        ),
    );

    const total = flux.length;
    const totalPages = Math.max(1, Math.ceil(total / PER_PAGE));
    const pageCourante = Math.min(page, totalPages);
    const visibles = flux.slice((pageCourante - 1) * PER_PAGE, pageCourante * PER_PAGE);

    return (
        <>
        <div className="panel" style={{ width: "100%" }}>
            <div className="panel-head">
                <div>
                    <div className="panel-title">
                        <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="2">
                            <path strokeLinecap="round" strokeLinejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                        </svg>
                        Transmises (Bureau / Pasteur)
                    </div>
                    <div className="panel-subtitle">
                        Actes liturgiques et demandes de prière transmis, du plus récent au plus ancien
                    </div>
                </div>
                <span className="panel-count-badge panel-count-gold">{total}</span>
            </div>
            <div className="panel-body">
                {total === 0 && (
                    <div className="empty-state">
                        <svg width="32" height="32" fill="none" viewBox="0 0 24 24" stroke="currentColor" strokeWidth="1.2">
                            <path strokeLinecap="round" strokeLinejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8" />
                        </svg>
                        <span>Aucune demande transmise (Bureau ou Pasteur)</span>
                    </div>
                )}

                {visibles.map(({ item, isAnn }) => {
                    const typeKey = isAnn ? (item.type_annonce || item.type_acte) : item.type_acte;
                    const typeAnnonce = ANNONCE_TYPES.find((x) => x.value === typeKey);
                    const b = BADGE_CONFIG[typeKey] || {
                        label: isAnn ? (typeAnnonce?.label || "Demande de prière") : prettyType(item.type_acte),
                        icon: isAnn ? Heart : FileText,
                        bg: isAnn ? "#ede9fe" : "#e0e7ff",
                        color: isAnn ? "#7c3aed" : "#3730a3",
                    };
                    const Icon = b.icon || FileText;
                    const personne = item.membre || item.createur;
                    const nom = personne ? `${personne.prenom || ""} ${personne.nom || ""}`.trim() : "—";
                    const statut = String(item.statut || "").toUpperCase();
                    const refusee = statut.startsWith("REFUSEE");
                    const message = isAnn ? (item.details?.contenu || item.message || "") : "";

                    return (
                        <div key={`${isAnn ? "ann" : "acte"}-${item.id}`}
                            style={{ display: "flex", flexDirection: "column", alignItems: "stretch", gap: 4, padding: "14px 20px", borderBottom: "1px solid var(--border, #e5e7eb)" }}>
                            <div style={{ display: "flex", alignItems: "flex-start", gap: 12, width: "100%" }}>
                                <div className="demande-acte-icon" style={{ background: b.bg, color: b.color, flexShrink: 0 }}>
                                    {item.membre?.profile_photo_url ? (
                                        <img src={item.membre.profile_photo_url} alt={nom} style={{ width: "100%", height: "100%", objectFit: "cover", borderRadius: "50%" }} />
                                    ) : (
                                        <Icon size={18} />
                                    )}
                                </div>
                                <div className="demande-info" style={{ flex: 1, minWidth: 0 }}>
                                    <div className="demande-name">{nom}</div>
                                    <div className="demande-type">
                                        {b.label}
                                        {item.reference ? ` · Réf. ${item.reference}` : ""}
                                    </div>
                                    {message && (
                                        <div className="demande-type" style={{ marginTop: 2 }}>
                                            {message.slice(0, 120)}{message.length > 120 ? "…" : ""}
                                        </div>
                                    )}
                                </div>
                                <span className={`badge ${refusee ? "badge-refuse" : statut === "VALIDEE" ? "badge-valide" : "badge-transmis"}`}>
                                    <span className="badge-dot" />{libelleStatut(item)}
                                </span>
                            </div>

                            <Etapes courante={etapeCourante(item)} refusee={refusee} />

                            <div style={{ display: "flex", alignItems: "center", justifyContent: "space-between", gap: 10, flexWrap: "wrap", marginTop: 8 }}>
                                <div className="demande-type">
                                    Soumise le {formatDT(item.created_at)} · Mise à jour le {formatDT(item.updated_at || item.created_at)}
                                </div>
                                <div className="item-actions">
                                    <button type="button" className="btn-small btn-view" onClick={() => setDetail({ item, isAnn })}>
                                        <Eye size={11} /> Voir détails
                                    </button>
                                    {!isAnn && openModal && (
                                        <button type="button" className="btn-small btn-view" onClick={() => openModal("detail", item)}>
                                            <FileText size={11} /> Ouvrir le dossier
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>
                    );
                })}

                {totalPages > 1 && (
                    <div className="pager">
                        <button type="button" className="pager-btn" onClick={() => setPage(Math.max(1, pageCourante - 1))} disabled={pageCourante === 1}>
                            Précédent
                        </button>
                        <div className="pager-info">Page {pageCourante}/{totalPages}</div>
                        <button type="button" className="pager-btn" onClick={() => setPage(Math.min(totalPages, pageCourante + 1))} disabled={pageCourante === totalPages}>
                            Suivant
                        </button>
                    </div>
                )}
            </div>
        </div>
        {detail && (
            <MiniDetail
                item={detail.item}
                isAnn={detail.isAnn}
                onClose={() => setDetail(null)}
                ANNONCE_TYPES={ANNONCE_TYPES}
            />
        )}
        </>
    );
}

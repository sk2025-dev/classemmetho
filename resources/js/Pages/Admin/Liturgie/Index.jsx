import { useState, useEffect, useCallback, useRef } from "react";
import { Head, Link, router } from "@inertiajs/react";
import { QRCodeCanvas } from "qrcode.react";
import axios from "axios";
import { withBasePath } from "../../../Utils/urlHelper";
import { jsPDF } from "jspdf";
import autoTable from "jspdf-autotable";
import useToast from "../../../Hooks/useToast";
import {
    getStatusLabel,
    getBadgeClass,
    getKpiCategorie,
    KPI_CATEGORIES,
    KPI_LABELS,
    STATUS_LABELS,
    isPendingStatus,
    isValidatedStatus,
    isRejectedStatus
} from "../../Liturgie/constants/workflowLabels";

const GLOBAL_STYLES = `
    :root {
        --primary: #2563eb; --primary-hover: #1d4ed8;
        --success: #16a34a; --danger: #dc2626; --warning: #ca8a04;
        --glass-bg: rgba(255, 255, 255, 0.7); --glass-border: rgba(255, 255, 255, 0.5);
        --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        --envelope-bg: #C2B280; --envelope-border: #A69060; --envelope-flap: #D6C89E;
    }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
    @keyframes fadeOut { from { opacity: 1; } to { opacity: 0; } }
    @keyframes scaleIn { from { transform: scale(0.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
    @keyframes scaleOut { from { transform: scale(1); opacity: 1; } to { transform: scale(0.95); opacity: 0; } }
    .animate-fade-in { animation: fadeIn 0.2s ease forwards; }
    .animate-fade-out { animation: fadeOut 0.2s ease forwards; }
    .animate-scale-in { animation: scaleIn 0.2s ease forwards; }
    .animate-scale-out { animation: scaleOut 0.2s ease forwards; }
    .glass-panel { background: var(--glass-bg); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); border: 1px solid var(--glass-border); box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05); }
    .btn { display: inline-flex; align-items: center; justify-content: center; padding: 0.5rem 1rem; border-radius: 0.75rem; font-weight: 600; font-size: 0.875rem; cursor: pointer; transition: all 0.2s; border: 1px solid transparent; gap: 0.5rem; }
    .btn-primary { background-color: var(--primary); color: white; } .btn-primary:hover { background-color: var(--primary-hover); }
    .btn-success { background-color: var(--success); color: white; } .btn-success:hover { background-color: #15803d; }
    .btn-danger { background-color: var(--danger); color: white; } .btn-danger:hover { background-color: #b91c1c; }
    .btn-warning { background-color: var(--warning); color: white; } .btn-warning:hover { background-color: #b45309; }
    .btn-secondary { background-color: white; border-color: #d1d5db; color: #111827; } .btn-secondary:hover { background-color: #f3f4f6; }
    .btn-view { background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; } .btn-view:hover { background-color: #dbeafe; }
    .btn-download-paper { background-color: #374151; color: white; border: 1px solid #374151; } .btn-download-paper:hover { background-color: #1f2937; }
    .btn-excel { background-color: var(--primary); color: white; } .btn-excel:hover { background-color: var(--primary-hover); }
    .btn-pdf { background-color: var(--warning); color: white; } .btn-pdf:hover { background-color: #b45309; }
    .filters-bar { border-radius: 1rem; padding: 1.5rem; margin-bottom: 1.5rem; display: flex; flex-direction: column; gap: 1rem; }
    .filter-group { display: flex; gap: 0.5rem; align-items: center; flex-wrap: nowrap; overflow-x: auto; padding-bottom: 0.25rem; width: 100%; }
    .input-control { padding: 0.625rem 1rem; border-radius: 0.75rem; border: 1px solid #e5e7eb; background-color: rgba(255, 255, 255, 0.8); font-size: 0.875rem; color: #111827; transition: ring 0.2s; white-space: nowrap; }
    .input-control:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1); outline: none; }
    .input-search-wrapper { position: relative; flex: 1; min-width: 200px; }
    .input-search-icon { position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: #9ca3af; width: 1.25rem; height: 1.25rem; }
    .input-search { padding-left: 2.5rem; width: 100%; }
    .filter-second-row { display: flex; justify-content: space-between; align-items: center; width: 100%; flex-wrap: wrap; gap: 1rem; border-top: 1px solid rgba(255, 255, 255, 0.5); padding-top: 1rem; }
    .filter-nav { display: flex; gap: 0.5rem; flex-wrap: wrap; }
    .filter-nav-btn { background: rgba(255,255,255,0.5); border: 1px solid rgba(255,255,255,0.5); padding: 0.5rem 1rem; border-radius: 2rem; font-weight: 600; font-size: 0.875rem; color: #1f2937; cursor: pointer; transition: all 0.2s; backdrop-filter: blur(4px); white-space: nowrap; }
    .filter-nav-btn:hover { background: white; border-color: var(--primary); }
    .filter-nav-btn.active { background: var(--primary); color: white; border-color: var(--primary); }
    .filter-actions { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-left: auto; }
    .table-container { background: var(--glass-bg); border-radius: 1rem; box-shadow: var(--shadow-lg); overflow: hidden; border: 1px solid var(--glass-border); display: flex; flex-direction: column; flex: 1; min-height: 500px; position: relative; }
    .table-scroll { overflow-x: auto; width: 100%; -webkit-overflow-scrolling: touch; }
    table { width: 100%; min-width: 1800px; border-collapse: collapse; text-align: left; }
    thead { background: #f59e0b; color: white; position: sticky; top: 0; z-index: 10; }
    th { padding: 0.75rem; font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em; white-space: nowrap; }
    td { padding: 0.75rem; border-bottom: 1px solid #f3f4f6; font-size: 0.875rem; vertical-align: middle; }
    tr:hover td { background-color: rgba(255, 255, 255, 0.9); }
    .modal-overlay { position: fixed; inset: 0; background-color: rgba(0, 0, 0, 0.5); backdrop-filter: blur(4px); z-index: 1000; display: flex; align-items: center; justify-content: center; animation: fadeIn 0.2s ease; padding: 2rem 1rem; }
    .modal-overlay.closing { animation: fadeOut 0.2s ease forwards; }
    .modal-content { background: transparent; width: 100%; max-width: 900px; max-height: 90vh; display: flex; flex-direction: column; animation: scaleIn 0.3s cubic-bezier(0.16, 1, 0.3, 1); position: relative; }
    .modal-content.closing { animation: scaleOut 0.2s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    .letter-paper { background-color: #ffffff; width: 100%; flex: 1; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.4); border-radius: 4px; overflow-y: auto; padding: 3rem; position: relative; color: #1f2937; font-family: system-ui, -apple-system, sans-serif; }
    .modal-header { padding-bottom: 1.5rem; border-bottom: 2px solid #e5e7eb; margin-bottom: 2rem; display: flex; justify-content: space-between; align-items: flex-start; }
    .modal-header h2 { color: #111827; font-family: 'Georgia', serif; font-size: 2rem; margin: 0; font-weight: 700; }
    .modal-header .subtitle { color: #6b7280; font-style: italic; margin-top: 0.5rem; }
    .modal-close-btn { position: absolute; top: -40px; right: 0; background: white; border: 1px solid #e5e7eb; border-radius: 50%; width: 32px; height: 32px; cursor: pointer; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: flex; align-items: center; justify-content: center; z-index: 20; transition: transform 0.2s; }
    .modal-close-btn:hover { transform: scale(1.1); }
    .grid-view { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 2rem; padding: 2rem 1rem; }
    .envelope-card { background-color: var(--envelope-bg); position: relative; display: flex; flex-direction: column; align-items: center; cursor: pointer; transition: all 0.3s ease; padding-top: 30px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-bottom-left-radius: 8px; border-bottom-right-radius: 8px; height: 160px; }
    .envelope-flap { position: absolute; top: 0; left: 0; width: 0; height: 0; border-left: 120px solid transparent; border-right: 120px solid transparent; border-top: 50px solid var(--envelope-flap); transform-origin: top; transition: transform 0.4s ease, border-color 0.3s; z-index: 2; }
    .envelope-card:hover { transform: translateY(-5px); box-shadow: 0 10px 15px rgba(0,0,0,0.1); }
    .envelope-card:hover .envelope-flap { transform: rotateX(180deg); z-index: 0; border-top-color: #A69060; }
    .envelope-inside { position: absolute; top: 0; left: 0; width: 100%; height: 50px; background: #fff; border-top-left-radius: 4px; border-top-right-radius: 4px; z-index: 1; display: flex; justify-content: center; align-items: flex-start; padding-top: 8px; }
    .envelope-seal { width: 40px; height: 40px; background: var(--primary); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
    .envelope-content { z-index: 3; text-align: center; width: 100%; padding: 0 1rem; }
    .envelope-type { text-transform: uppercase; font-size: 0.75rem; letter-spacing: 1px; color: #4B4B4B; font-weight: 700; margin-bottom: 0.25rem; }
    .envelope-name { font-weight: 700; color: #1f2937; font-size: 1rem; margin-bottom: 0.5rem; line-height: 1.2; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .envelope-meta { display: flex; justify-content: center; gap: 0.5rem; align-items: center; font-size: 0.75rem; color: #4B4B4B; }
    .fiche-a4 { background: #ffffff; width: 100%; padding: 0; color: #000000; font-family: 'Lato', sans-serif; }
    .fiche-header { display: flex; align-items: center; justify-content: flex-start; gap: 20px; margin-bottom: 40px; border-bottom: 2px solid #003366; padding-bottom: 20px; }
    .fiche-logo { width: 60px; height: 60px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .fiche-logo img { width: 100%; height: 100%; object-fit: contain; }
    .fiche-church-info { text-align: left; font-family: 'Cinzel', serif; color: #000; }
    .fiche-church-name { font-size: 20px; font-weight: 700; color: #003366; text-transform: uppercase; letter-spacing: 2px; margin-bottom: 5px; }
    .fiche-district-name { font-size: 13px; text-transform: uppercase; letter-spacing: 1px; color: #333; margin-bottom: 8px; }
    .fiche-temple-name { font-family: 'Playfair Display', serif; font-size: 17px; font-style: italic; font-weight: 600; }
    .fiche-main-title { text-align: center; margin-bottom: 35px; }
    .fiche-main-title h2 { font-family: 'Cinzel', serif; font-size: 22px; color: #000; text-transform: uppercase; border: 1px solid #000; padding: 10px 20px; display: inline-block; min-width: 60%; }
    .fiche-section { margin-bottom: 30px; }
    .fiche-field-row { display: flex; align-items: baseline; margin-bottom: 12px; }
    .fiche-field-row .fiche-label { font-weight: 700; color: #003366; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px; width: 140px; flex-shrink: 0; }
    .fiche-field-row .fiche-value { font-size: 15px; line-height: 1.5; border-bottom: 1px solid #ddd; padding-bottom: 2px; flex: 1; }
    .fiche-info-grid { display: grid; grid-template-columns: 140px 1fr; gap: 15px; margin-bottom: 15px; }
    .fiche-label { font-weight: 700; color: #003366; text-transform: uppercase; font-size: 11px; letter-spacing: 0.5px; padding-top: 2px; }
    .fiche-value { font-size: 15px; line-height: 1.5; border-bottom: 1px solid #ddd; padding-bottom: 2px; }
    .fiche-value.no-border { border-bottom: none; }
    .fiche-highlight { font-weight: 700; color: #003366; text-transform: uppercase; font-size: 16px; }
    .fiche-plain-text { margin: 30px 0; font-family: 'Lato', sans-serif; font-size: 14px; line-height: 1.8; color: #1e1e1e; }
    .fiche-plain-text p { margin: 0 0 12px 0; }
    .fiche-plain-text p:last-child { margin-bottom: 0; }
    .fiche-plain-text strong { font-weight: 700; }
    .fiche-conductor-row { display: flex; justify-content: space-between; align-items: baseline; margin-top: 20px; margin-bottom: 5px; }
    .fiche-conductor-left, .fiche-conductor-right { font-weight: bold; }
    .fiche-conductor-title { text-decoration: underline; }
    .fiche-conductor-name { display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 35mm; font-size: 14px; }
    .fiche-quotes-mini { margin-top: 20px; font-size: 10px; font-weight: bold; color: #003366; line-height: 1.5; border-top: 2px solid #003366; border-bottom: 2px solid #003366; padding: 10px; text-align: center; background: #ffffff; border-radius: 5px; font-style: normal; }
    .fiche-quotes-mini p { margin: 5px 0; }
    .fiche-quote-box { background-color: transparent; border-left: 3px solid #003366; padding: 15px 20px; margin: 30px 0; font-family: 'Playfair Display', serif; font-style: italic; font-size: 15px; color: #333; }
    .fiche-quote-ref { display: block; margin-top: 8px; font-size: 13px; color: #003366; font-weight: bold; font-style: normal; text-align: right; }
    .fiche-footer { margin-top: 60px; display: flex; justify-content: space-between; align-items: flex-end; padding-top: 20px; border-top: 1px solid #000; }
    .fiche-conductor-info { font-size: 13px; color: #000; }
    .fiche-signature-block { text-align: center; width: 220px; }
    .fiche-signature-line { border-top: 1px solid #000; margin-top: 60px; padding-top: 5px; font-size: 11px; text-transform: uppercase; color: #000; letter-spacing: 1px; }
    @media (max-width: 600px) {
        .fiche-field-row { flex-direction: column; align-items: flex-start; gap: 4px; }
        .fiche-field-row .fiche-label { width: auto; }
        .fiche-conductor-row { flex-direction: column; align-items: flex-start; gap: 8px; }
        .fiche-a4 { padding: 30px 20px; }
        .fiche-info-grid { grid-template-columns: 1fr; gap: 5px; }
        .fiche-label { margin-bottom: 2px; }
        .fiche-footer { flex-direction: column; align-items: center; gap: 30px; }
    }
    @media print {
        * { background: transparent !important; color: black !important; box-shadow: none !important; text-shadow: none !important; backdrop-filter: none !important; }
        .btn-back, .btn-create, .btn-bulk, .item-actions, .bulk-check, .quick-tools, .tab-bar, .modal-overlay, .toast, .alert-action, .btn-cta-ann, .ann-hero-pulse, .ann-mini-stat, .ann-subtabs, .btn-pdf, .btn-create-side, .btn-view, .btn-approve, .btn-refuse, .pager-btn, .modal-foot, .modal-close, .panel-actions button:not(.panel-count-badge) { display: none !important; }
        @page { size: A4; margin: 1.5cm; }
        body { font-family: 'Times New Roman', serif; font-size: 11pt; line-height: 1.4; background: white; }
        .conductor-page { background: white; min-height: auto; }
        .page-content { padding: 0; max-width: 100%; }
        .panel, .kpi-card, .alert-banner, .demande-item, .ann-item, .timeline-item, .panel-side { border: 1px solid #aaa !important; margin-bottom: 0.3cm; page-break-inside: avoid; background: white !important; border-radius: 0; }
        .panel-head { border-bottom: 1px solid #aaa; background: #f5f5f5 !important; }
        .badge { border: 1px solid black !important; background: none !important; color: black !important; }
        .badge-dot { display: none; }
        .badge-soumise, .badge-transmis, .badge-valide, .badge-refuse { background: none !important; color: black !important; }
        .page-content::before { content: "Gestion des demandes - Impression du " counter(page); display: block; text-align: right; font-size: 9pt; color: #444; margin-bottom: 0.5cm; }
        h1, h2, h3, h4 { page-break-after: avoid; }
        img, svg { max-width: 100% !important; }
        .panel-head, .panel-body, .demande-item, .ann-item { padding: 0.3cm 0.4cm; }
        .panel-title { font-size: 14pt; font-weight: bold; }
        .demande-name, .ann-item-type { font-size: 12pt; }
        .demande-type, .ann-item-msg, .modal-info-key, .modal-info-val { font-size: 10pt; }
        .timeline-dot { display: none; }
    }
`;

// KPIs calculés sur le DERNIER statut de l'acte brut (statut + suivi_sacrement).
// `a.status` est une chaîne d'affichage normalisée : elle ne doit pas servir aux calculs.
const kpiCategorie = (a) => getKpiCategorie(a?.raw || a);
const isValidated = (a) => kpiCategorie(a) === KPI_CATEGORIES.SUCCES;
const isPending = (a) => kpiCategorie(a) === KPI_CATEGORIES.EN_COURS;
const isRejected = (a) => kpiCategorie(a) === KPI_CATEGORIES.ECHEC;

function normalizeActeType(typeRaw) {
    const typeMap = {
        bapteme: "Baptême", premiere_communion: "1ère Communion",
        bapteme_premiere_communion: "Baptême + 1ère Communion",
        confirmation: "Confirmation", mariage: "Mariage",
        naissance: "Naissance", deces: "Décès",
        annonce: "Flash annonce", annonce_liturgique: "Annonce liturgique",
        felicitations: "Félicitations", grace: "Action de grâce",
        priere: "Prière d'intercession", generale: "Prière générale",
    };
    const normalized = String(typeRaw || "").toLowerCase().trim();
    return typeMap[normalized] || typeRaw;
}

function getCategory(typeRaw) {
    const t = String(typeRaw || "").toLowerCase().trim();
    if (["bapteme", "premiere_communion", "bapteme_premiere_communion", "confirmation", "mariage", "naissance", "deces"].includes(t)) return "classique";
    if (["annonce", "annonce_liturgique"].includes(t)) return "annonce";
    if (["grace", "priere", "generale", "felicitations"].includes(t)) return "priere";
    return "classique";
}

const getDocumentMeta = (acte) => {
    const canDownloadCertificate = acte.can_download_certificate === true;
    const canDownloadFiche = acte.can_download_fiche === true;
    const downloadBlockedReason = acte.download_blocked_reason;
    const typeRaw = String(acte?.raw?.type_acte || "").toLowerCase();
    const isFicheType = ["naissance", "deces"].includes(typeRaw);
    const isCertificatType = ["bapteme", "mariage", "premiere_communion", "confirmation", "bapteme_premiere_communion"].includes(typeRaw);
    const isAnnonceType = ["grace", "priere", "generale", "annonce", "annonce_liturgique", "felicitations"].includes(typeRaw);
    let url = null;
    if (isFicheType || isAnnonceType) url = withBasePath("", `/admin/liturgie/${acte.id}/fiche`);
    else if (isCertificatType) url = withBasePath("", `/admin/liturgie/${acte.id}/certificat`);
    const available = (isFicheType && canDownloadFiche) || (isCertificatType && canDownloadCertificate) || (isAnnonceType && canDownloadFiche);
    return { isFicheType, isCertificatType, isAnnonceType, url, available, downloadBlockedReason };
};

const ActeStatusBadge = ({ status }) => {
    const label = getStatusLabel(status);
    const badgeClass = getBadgeClass(status);
    return (
        <span className={`inline-flex px-2 py-1 rounded-full text-xs font-bold border ${badgeClass}`}>
            {label}
        </span>
    );
};

function formatLongDate(dateString) { if (!dateString) return "—"; const d = new Date(dateString); if (isNaN(d.getTime())) return dateString; return d.toLocaleDateString("fr-FR", {weekday:"long",year:"numeric",month:"long",day:"numeric"}); }
function formatLongTime(dateString) { if (!dateString) return "—"; const d = new Date(dateString); if (isNaN(d.getTime())) return dateString; return `${d.getHours().toString().padStart(2,"0")}h${d.getMinutes().toString().padStart(2,"0")}`; }
function formatDate(dateString) { if (!dateString) return "—"; const d = new Date(dateString); if (isNaN(d.getTime())) return dateString; return d.toLocaleDateString("fr-FR"); }
function formatTime(dateString) { if (!dateString) return "—"; const d = new Date(dateString); if (isNaN(d.getTime())) return dateString; return d.toLocaleTimeString("fr-FR", {hour:"2-digit",minute:"2-digit"}); }

function generateRequestTextHTML(acte) {
    const type = acte.type || "Acte liturgique", personne = acte.member || "—", dateLong = acte.date ? formatLongDate(acte.date) : "—", heureLong = acte.date ? formatLongTime(acte.date) : "—", lieu = "—", ville = "Abidjan", conducteur = acte.conductor || "—", pasteur = acte.pastor || "—";
    return `<p><strong>Objet : <strong><em>${type}</em></strong></strong></p><p>Madame(s) / Monsieur(s) les Responsables de la communauté,</p><p>Par la présente, je viens respectueusement solliciter auprès de la communauté l'annonce de <strong><em>${type}</em></strong> concernant <strong><em>${personne}</em></strong>.</p><p>Nous souhaiterions que cette annonce soit faite auprès de la communauté afin d'informer les fidèles et de les inviter à s'associer à cet événement par leur présence et leurs prières. Pour le : <strong><em>${dateLong}</em></strong> à <strong><em>${heureLong}</em></strong> à <strong><em>${lieu}</em></strong>.</p><p>Dans l'attente d'une suite favorable à notre demande, nous vous prions d'agréer, Madame(s) / Monsieur(s) les Responsables, l'expression de nos salutations respectueuses et fraternelles en Christ.</p><p>Fait à : <strong><em>${ville}</em></strong>.</p><div class="fiche-conductor-row"><div class="fiche-conductor-left"><strong class="fiche-conductor-title">Conducteur de la Classe :</strong></div><div class="fiche-conductor-right"><strong class="fiche-conductor-title">Bureau des Conducteurs / Pasteur</strong></div></div><div class="fiche-conductor-name"><span><strong><em>${conducteur}</em></strong></span><span><strong><em>${pasteur}</em></strong></span></div>`;
}

const CertificateDisplay = ({ acte }) => {
    const contentData = {
        Baptême: {title:"Certificat de Baptême",text:"Pour avoir reçu le sacrement saint du baptême au sein de notre communauté paroissiale, marquant son entrée dans la famille de Dieu."},
        Mariage: {title:"Certificat de Mariage",text:"Pour avoir uni leurs liens par le sacrement du mariage, témoignant de leur amour et de leur engagement devant Dieu et l'Assemblée."},
        Décès: {title:"Certificat de Funérailles",text:"Pour avoir accompagné avec dignité et prière le défunt vers la maison du Père, en présence de ses proches et de la communauté."},
        "1ère Communion": {title:"Certificat de 1ère Communion",text:"Pour avoir reçu pour la première fois le sacrement de l'Eucharistie, scellant son union avec le Christ et l'Église."},
        Naissance: {title:"Certificat de Naissance",text:"Pour célébrer et bénir la naissance de cet enfant au sein de notre communauté, signe d'espérance et de vie."},
    };
    const data = contentData[acte.type] || {title:`Certificat de ${acte.type}`,text:acte.description||"Acte liturgique célébré selon la tradition de notre Église."};
    let bodyText = data.text;
    if (acte.type === "Décès") bodyText = `Pour avoir accompagné avec dignité et prière le défunt ${acte.member} vers la maison du Père, en présence de ses proches et de la communauté.`;
    const formattedDate = new Date(acte.date).toLocaleDateString("fr-FR", {day:"2-digit",month:"2-digit",year:"numeric"});
    return (
        <div className="certificate-full"><div className="border-frame"><div className="border-inner">
            <div className="cert-header"><div className="logo-container"><img src={withBasePath("","/images/image.png")} alt="Logo Jubilé" className="logo-img"/></div><div className="title-container"><h1>{data.title}</h1></div><div className="qr-container"><QRCodeCanvas value={`Verification-ACT-${acte.id}`} size={60} bgColor="#ffffff" fgColor="#000000" level="L" includeMargin={false} className="qr-img"/></div></div>
            <div className="subtitle-cert">Ce certificat est fièrement décerné à</div>
            <div className="recipient-name">{acte.member}</div>
            <div className={`body-text ${acte.type === "Décès" ? "body-text-italic" : ""}`}>{bodyText}</div>
            <div className="cert-footer"><div className="footer-left"><div className="date-display">Fait le : {formattedDate} à Abidjan</div></div><div className="footer-center"></div><div className="footer-right"><div className="signature-label">signature et cachet du Pasteur</div><div className="signature-block"><img src={withBasePath("","/images/signature.jpg")} alt="Cachet" className="stamp-img"/><span className="signature-name-plain">{acte.pastor}</span></div></div></div>
        </div></div></div>
    );
};

const ActeDetailsModal = ({ acte }) => {
    const printRef = useRef(); if (!acte) return null;
    const showCertificate = acte.status === "validated";
    const handleDownload = () => { const docMeta = getDocumentMeta(acte); if (docMeta.url && docMeta.available) window.open(docMeta.url, "_blank"); else if (printRef.current) window.print(); };
    return (
        <div className="letter-paper">
            <div className="modal-header"><div><h2>Détails de la Demande</h2><div className="subtitle">Réf : ACT-{acte.id} • <ActeStatusBadge status={acte.status}/></div></div>{acte.status === "validated" && (<button onClick={handleDownload} className="btn btn-download-paper" title="Télécharger le PDF"><svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg><span>Télécharger</span></button>)}</div>
            <div className="acte-details" ref={printRef}>{showCertificate ? <CertificateDisplay acte={acte}/> : (<div className="fiche-a4"><header className="fiche-header"><div className="fiche-logo"><img src={withBasePath("","/images/image.png")} alt="Logo Jubilé" className="w-full h-full object-contain"/></div><div className="fiche-church-info"><div className="fiche-church-name">Eglise Méthodiste de Côte d'Ivoire</div><div className="fiche-district-name">District Abidjan Nord</div><div className="fiche-temple-name">Temple du Jubilé de Cocody</div></div></header><div className="fiche-main-title"><h2>Fiche d'Acte Liturgique</h2></div><div className="fiche-section"><div className="fiche-field-row"><span className="fiche-label">DEMANDEUR :</span><span className="fiche-value">{acte.member}</span></div><div className="fiche-field-row"><span className="fiche-label">FAMILLE :</span><span className="fiche-value">{acte.family||"—"}</span></div><div className="fiche-field-row"><span className="fiche-label">CLASSE :</span><span className="fiche-value">{acte.class||"—"}</span></div><div className="fiche-field-row"><span className="fiche-label">DATE D'ANNONCE :</span><span className="fiche-value">{acte.date?formatDate(acte.date):"—"}</span></div><div className="fiche-field-row"><span className="fiche-label">HEURE :</span><span className="fiche-value">{acte.date?formatTime(acte.date):"—"}</span></div><div className="fiche-plain-text" dangerouslySetInnerHTML={{__html:generateRequestTextHTML(acte)}}/><div className="fiche-quotes-mini"><p>Psaume 65 : 3 « O toi qui écoutes la prière ! Tous les hommes viendront à toi. »</p><p>Jean 14 : 13-14 « …tout ce que vous demanderez en mon nom, je le ferai afin que le Père soit glorifié dans le Fils. Si vous demandez quelque chose en mon nom, je le ferai. »</p></div></div></div>)}</div>
        </div>
    );
};

function TableSection({ acts, viewMode, itemsPerPage, currentPage, onPageChange, openModal, deleteAct, getDocumentMeta, loading }) {
    const [localPage, setLocalPage] = useState(currentPage);
    const [localItemsPerPage, setLocalItemsPerPage] = useState(itemsPerPage);
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => setLocalPage(currentPage), [currentPage]);
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => setLocalItemsPerPage(itemsPerPage), [itemsPerPage]);
    const totalPages = Math.max(1, Math.ceil(acts.length / localItemsPerPage));
    const paginatedActs = acts.slice((localPage - 1) * localItemsPerPage, localPage * localItemsPerPage);
    const _handlePageChange = (newPage, newPerPage) => { setLocalPage(newPage); if (newPerPage !== localItemsPerPage) setLocalItemsPerPage(newPerPage); onPageChange(newPage, newPerPage); };
    if (acts.length === 0) return null;

    // Helper pour générer les numéros de page à afficher
    const getPageNumbers = () => {
        if (totalPages <= 7) return Array.from({ length: totalPages }, (_, i) => i + 1);
        const pages = [1];
        if (localPage > 3) pages.push('...');
        for (let i = Math.max(2, localPage - 1); i <= Math.min(totalPages - 1, localPage + 1); i++) pages.push(i);
        if (localPage < totalPages - 2) pages.push('...');
        pages.push(totalPages);
        return pages;
    };
    if (viewMode === "table") {
        return (
            <div className="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th className="text-center">Membre Concerné</th>
                            <th className="text-center">Type</th>
                            <th className="text-center">Famille</th>
                            <th className="text-center">Classe</th>
                            <th className="text-center">Conducteur Concerné</th>
                            <th className="text-center">Pasteur Concerné</th>
                            <th className="text-center">Date Cérémonie</th>
                            <th className="text-center">Pièce Jointe</th>
                            <th className="text-center">Statut</th>
                            <th className="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        {paginatedActs.map((acte) => (
                            <tr key={acte.id} className="hover:bg-white/90 transition">
                                <td className="text-center" style={{padding:"0.75rem",verticalAlign:"middle"}}>
                                    <div style={{display:"flex",alignItems:"center",justifyContent:"flex-start",gap:"12px",minHeight:"50px",paddingLeft:"16px",paddingRight:"16px"}}>
                                        {acte.memberPhoto && <img src={acte.memberPhoto} alt={acte.member} style={{width:"40px",height:"40px",borderRadius:"50%",objectFit:"cover",flexShrink:0}} />}
                                        <span style={{fontWeight:"500"}}>{acte.member}</span>
                                    </div>
                                </td>
                                <td className="text-center font-medium">{acte.type}</td>
                                <td className="text-center">{acte.family}</td>
                                <td className="text-center">{acte.class}</td>
                                <td className="text-center">{acte.conductor}</td>
                                <td className="text-center">{acte.pastor}</td>
                                <td className="text-center">{new Date(acte.date).toLocaleDateString("fr-FR")}</td>
                                <td className="text-center">
                                    {(() => {
                                        const doc = getDocumentMeta(acte);
                                        if (!doc.url) return <span className="text-gray-400 italic">-</span>;
                                        return (
                                            <button
                                                onClick={() => doc.available && window.open(doc.url, "_blank")}
                                                className={`underline ${doc.available ? "text-blue-600 hover:text-blue-800" : "text-gray-400 cursor-not-allowed"}`}
                                                title={doc.available ? "Télécharger le document PDF" : "Document disponible après validation du pasteur"}
                                                disabled={!doc.available}
                                            >
                                                Vue fichier
                                            </button>
                                        );
                                    })()}
                                </td>
                                <td className="text-center"><ActeStatusBadge status={acte.status} /></td>
                                <td className="text-center" style={{display:"flex",gap:"6px",justifyContent:"center",alignItems:"center",minHeight:"50px",padding:"0.75rem"}}>
                                    <button onClick={() => openModal(acte)} className="btn btn-view text-xs px-3 py-1.5" disabled={loading}>
                                        <svg className="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                        Voir
                                    </button>
                                    <button onClick={() => deleteAct(acte.id)} className="btn btn-danger text-xs px-3 py-1.5" disabled={loading} title="Supprimer">
                                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                        Suppr.
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {totalPages > 1 && (
                    <div style={{ display: "flex", flexDirection: "column", alignItems: "center", gap: 8, marginTop: 16 }}>
                        <p style={{ fontSize: 13, color: "#888" }}>
                            Affichage <strong>{(localPage - 1) * localItemsPerPage + 1}–{Math.min(localPage * localItemsPerPage, acts.length)}</strong> sur <strong>{acts.length}</strong> actes
                        </p>
                        <div style={{ display: "flex", gap: 4, alignItems: "center" }}>
                            <button
                                onClick={() => setLocalPage(p => Math.max(1, p - 1))}
                                disabled={localPage === 1}
                                style={{ width: 34, height: 34, borderRadius: 8, border: "1px solid #e5e7eb", background: "#fff", cursor: localPage === 1 ? "not-allowed" : "pointer", opacity: localPage === 1 ? 0.4 : 1, fontWeight: 700, fontSize: 16 }}
                            >‹</button>
                            {getPageNumbers().map((page, idx) =>
                                page === '...'
                                    ? <span key={`e-${idx}`} style={{ padding: "0 6px", color: "#aaa", fontWeight: 700 }}>…</span>
                                    : <button
                                        key={page}
                                        onClick={() => setLocalPage(page)}
                                        style={{ width: 34, height: 34, borderRadius: 8, border: localPage === page ? "2px solid #2d2f8f" : "1px solid #e5e7eb", background: localPage === page ? "#2d2f8f" : "#fff", color: localPage === page ? "#fff" : "#374151", cursor: "pointer", fontWeight: 700, fontSize: 14 }}
                                    >{page}</button>
                            )}
                            <button
                                onClick={() => setLocalPage(p => Math.min(totalPages, p + 1))}
                                disabled={localPage === totalPages}
                                style={{ width: 34, height: 34, borderRadius: 8, border: "1px solid #e5e7eb", background: "#fff", cursor: localPage === totalPages ? "not-allowed" : "pointer", opacity: localPage === totalPages ? 0.4 : 1, fontWeight: 700, fontSize: 16 }}
                            >›</button>
                        </div>
                    </div>
                )}
            </div>
        );
    }
    return (
        <div className="grid-view">
            {acts.slice((localPage - 1) * localItemsPerPage, localPage * localItemsPerPage).map((acte) => {
                const typeRaw = String(acte.raw?.type_acte || "").toLowerCase();
                const isFicheType = ["naissance", "deces"].includes(typeRaw);
                const isCertificatType = ["bapteme", "mariage", "premiere_communion", "confirmation", "bapteme_premiere_communion"].includes(typeRaw);
                const isAnnonce = ["grace", "priere", "generale", "annonce", "annonce_liturgique", "felicitations"].includes(typeRaw);
                const documentMeta = getDocumentMeta(acte);
                const documentDispo = documentMeta.available;
                const documentUrl = documentMeta.url;
                let sealColor = "var(--primary)";
                if (isValidated(acte)) sealColor = "var(--success)";
                if (isRejected(acte)) sealColor = "var(--danger)";
                if (isPending(acte)) sealColor = "var(--warning)";
                const handleEnvelopeClick = () => { if (documentUrl && documentDispo) window.open(documentUrl, "_blank"); else openModal(acte); };
                const grise = (isFicheType || isCertificatType || isAnnonce) && !documentDispo;
                return (
                    <div key={acte.id} style={{display:"flex",flexDirection:"column",gap:6}}>
                        <div className="envelope-card" onClick={handleEnvelopeClick} title={grise ? "Document non encore disponible" : documentUrl ? "Cliquez pour télécharger le document" : "Cliquez pour ouvrir"} style={grise ? {opacity:0.45,filter:"grayscale(80%)",cursor:"not-allowed"} : {}}>
                            <div className="envelope-flap"></div>
                            <div className="envelope-inside">
                                <div className="envelope-seal" style={{backgroundColor: grise ? "#9ca3af" : sealColor}}>
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2-2v12a2 2 0 002 2z" />
                                    </svg>
                                </div>
                            </div>
                            <div className="envelope-content">
                                <div className="envelope-type">{acte.type}</div>
                                <div className="envelope-name">{acte.member}</div>
                                <div className="envelope-meta">
                                    <svg className="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2-2v12a2 2 0 002 2z" />
                                    </svg>
                                    {new Date(acte.date).toLocaleDateString("fr-FR")}
                                </div>
                                <div className="mt-2"><ActeStatusBadge status={acte.status} /></div>
                            </div>
                        </div>
                        {grise ? (
                            <div style={{textAlign:"center",fontSize:11,color:"#9ca3af",fontStyle:"italic"}}>Document non disponible</div>
                        ) : documentUrl ? (
                            <div style={{textAlign:"center",fontSize:11,color:"#15803d",fontWeight:600}}>
                                {isFicheType ? "📄 Cliquer pour la fiche" : "📜 Cliquer pour le certificat"}
                            </div>
                        ) : isAnnonce ? (
                            <div style={{textAlign:"center",fontSize:11,color:"#7c3aed",fontWeight:600}}>🙏 Demande de prière liturgique</div>
                        ) : null}
                    </div>
                );
            })}
        </div>
    );
}

export default function ActesLiturgique({ _auth, actesClassiques = [], annoncesFlash = [], demandesPriereFamille = [] }) {
    const { success, error } = useToast();
    const mapActe = (acte) => ({id:acte.id,type:normalizeActeType(acte.type_acte),date:acte.date_souhaitee||acte.created_at,member:acte.membre?`${acte.membre.prenom} ${acte.membre.nom}`:"—",memberPhoto:acte.membre?.profile_photo_url||null,family:acte.family?.nom||acte.classe?.nom||"—",class:acte.classe?.nom||"—",conductor:acte.conducteur?`${acte.conducteur.prenom} ${acte.conducteur.nom}`:"À assigner",pastor:acte.pasteur?`${acte.pasteur.prenom} ${acte.pasteur.nom}`:"À assigner",description:acte.details?.notes||"Sans description",attachment:null,status:acte.statut?.toLowerCase().replace("_"," ")||"pending",reference:acte.reference,role:acte.membre?.role||"",raw:acte,});
    const initialActs = [...actesClassiques.map(mapActe),...annoncesFlash.map(mapActe),...demandesPriereFamille.map(mapActe)];
    const [allActs, setAllActs] = useState(initialActs);
    const [filteredActs, setFilteredActs] = useState(initialActs);
    const [loading, setLoading] = useState(false);
    const [viewMode, setViewMode] = useState("table");
    const [searchTerm, setSearchTerm] = useState("");
    const [typeFilter, setTypeFilter] = useState("");
    const [statusFilter, setStatusFilter] = useState("");
    const [pastorFilter, setPastorFilter] = useState("");
    const [classeFilter, setClasseFilter] = useState("");
    const [selectedAct, setSelectedAct] = useState(null);
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isExiting, setIsExiting] = useState(false);
    const [currentPageClassique, setCurrentPageClassique] = useState(1);
    const [currentPageAnnonce, setCurrentPageAnnonce] = useState(1);
    const [currentPagePriere, setCurrentPagePriere] = useState(1);
    const [itemsPerPage, _setItemsPerPage] = useState(10);

    useEffect(() => {
        const mapActe = (acte) => ({
            id: acte.id,
            type: normalizeActeType(acte.type_acte),
            date: acte.date_souhaitee || acte.created_at,
            member: acte.membre ? `${acte.membre.prenom} ${acte.membre.nom}` : "—",
            memberPhoto: acte.membre?.profile_photo_url || null,
            // Résolution stricte du nom de famille : family > membre.family > createur.family > details.nom_famille
            family: acte.family?.nom
                || acte.membre?.family?.nom
                || acte.createur?.family?.nom
                || acte.details?.nom_famille
                || "—",
            // Résolution de la classe : classe > membre.classe > createur.classe
            class: acte.classe?.nom
                || acte.membre?.classe?.nom
                || acte.createur?.classe?.nom
                || "—",
            conductor: acte.conducteur ? `${acte.conducteur.prenom} ${acte.conducteur.nom}` : "À assigner",
            pastor: acte.pasteur ? `${acte.pasteur.prenom} ${acte.pasteur.nom}` : "À assigner",
            description: acte.details?.notes || "Sans description",
            attachment: null,
            status: acte.statut?.toLowerCase().replace("_", " ") || "pending",
            reference: acte.reference,
            raw: acte,
        });
        // eslint-disable-next-line react-hooks/set-state-in-effect
        setAllActs([...actesClassiques.map(mapActe), ...annoncesFlash.map(mapActe), ...demandesPriereFamille.map(mapActe)]);
    }, [actesClassiques, annoncesFlash, demandesPriereFamille]);

    const applyFilters = useCallback(() => {
        let filtered = [...allActs];
        if (searchTerm) { const search = searchTerm.toLowerCase(); filtered = filtered.filter((a)=>`${a.type} ${a.member} ${a.family} ${a.pastor}`.toLowerCase().includes(search)); }
        if (typeFilter) {
            if (typeFilter === "classique") filtered = filtered.filter((a)=>getCategory(a.raw?.type_acte)==="classique");
            else if (typeFilter === "annonce") filtered = filtered.filter((a)=>getCategory(a.raw?.type_acte)==="annonce");
            else if (typeFilter === "priere") filtered = filtered.filter((a)=>getCategory(a.raw?.type_acte)==="priere");
        }
        if (statusFilter) { filtered = filtered.filter((a)=>{if(statusFilter==="pending")return isPending(a);if(statusFilter==="validated")return isValidated(a);if(statusFilter==="rejected")return isRejected(a);return true;}); }
        if (pastorFilter) filtered = filtered.filter((a)=>a.pastor===pastorFilter||a.conductor===pastorFilter);
        if (classeFilter) filtered = filtered.filter((a)=>a.class===classeFilter);
         
        setFilteredActs(filtered); setCurrentPageClassique(1); setCurrentPageAnnonce(1); setCurrentPagePriere(1);
    }, [allActs, searchTerm, typeFilter, statusFilter, pastorFilter, classeFilter]);
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => applyFilters(), [applyFilters]);

    const classiquesFiltres = filteredActs.filter(a=>getCategory(a.raw?.type_acte)==="classique");
    const annoncesFiltres = filteredActs.filter(a=>getCategory(a.raw?.type_acte)==="annonce");
    const priereFiltres = filteredActs.filter(a=>getCategory(a.raw?.type_acte)==="priere");
    const _uniqueTypes = [...new Set(allActs.map((a)=>a.type))].sort();
    const uniqueClasses = [...new Set(allActs.map((a)=>a.class).filter((c)=>c&&c!=="—"))].sort();

    const refreshActs = useCallback(async()=>{setLoading(true);try{await router.get(withBasePath("","/admin/liturgie"),{},{preserveScroll:true});}catch(e){console.warn("Erreur:",e);}finally{setLoading(false);}},[]);
    const deleteAct = useCallback(async(id)=>{if(!window.confirm("Supprimer cet acte?"))return;try{setLoading(true);await axios.delete(withBasePath("",`/admin/liturgie/${id}`));setAllActs(p=>p.filter(a=>a.id!==id));success("Acte supprimé");}catch(e){error("Erreur: "+(e.response?.data?.message||e.message));}finally{setLoading(false);}},[]);
    const _updateActStatus = useCallback(async(id,newStatus)=>{try{setLoading(true);await axios.post(withBasePath("",`/admin/liturgie/${id}/transition`),{statut:newStatus,commentaire:""});setAllActs(p=>p.map(a=>a.id===id?{...a,status:newStatus.toLowerCase().replace(/_/g," ")}:a));}catch(e){error("Erreur: "+(e.response?.data?.message||e.message));}finally{setLoading(false);}},[]);

    const openModal = (acte)=>{setSelectedAct(acte);setIsExiting(false);setIsModalOpen(true);};
    const closeModal = ()=>{setIsExiting(true);setTimeout(()=>{setIsExiting(false);setIsModalOpen(false);setSelectedAct(null);},200);};
    const [showRefuseModal, setShowRefuseModal] = useState(false);
    const [refuseComment, setRefuseComment] = useState("");
    const [refuseProcessing, setRefuseProcessing] = useState(false);
    const _openRefuseModal = (acte)=>{setSelectedAct(acte);setRefuseComment("");setShowRefuseModal(true);};
    const closeRefuseModal = ()=>{if(refuseProcessing)return;setShowRefuseModal(false);setRefuseComment("");};
    const handleRefuse = async()=>{if(!selectedAct||!refuseComment.trim())return;try{setRefuseProcessing(true);await axios.post(withBasePath("",`/admin/liturgie/${selectedAct.id}/refuse`),{statut:"REFUSEE_PAR_ADMIN",commentaire:refuseComment.trim()});setShowRefuseModal(false);setRefuseComment("");await refreshActs();}catch(e){error("Erreur: "+(e.response?.data?.message||e.message));}finally{setRefuseProcessing(false);}};

    const exportToExcel = ()=>{if(filteredActs.length===0)return error("Aucune donnée");const columns=["Type","Membre","Famille","Classe","Conducteur","Pasteur","Date","Description","Pièce","Statut"];const rows=filteredActs.map(a=>[a.type,a.member,a.family,a.class,a.conductor,a.pastor,a.date,a.description,a.attachment,a.status]);const csv=["﻿"+columns.join(";"),...rows.map(r=>r.map(c=>`"${c}"`).join(";"))].join("\n");const blob=new Blob([csv],{type:"text/csv;charset=utf-8;"});const link=document.createElement("a");link.href=URL.createObjectURL(blob);link.setAttribute("download",`actes_liturgiques_${new Date().toISOString().slice(0,10)}.csv`);document.body.appendChild(link);link.click();document.body.removeChild(link);};
    const exportToPDF = ()=>{if(filteredActs.length===0)return error("Aucune donnée");const doc=new jsPDF({orientation:"landscape",unit:"mm",format:"a4"});doc.setFontSize(16);doc.setTextColor(37,99,235);doc.text("Actes Liturgiques",14,16);doc.setFontSize(9);doc.setTextColor(100);doc.text(`Exporté le ${new Date().toLocaleDateString("fr-FR")} — ${filteredActs.length} acte(s)`,14,23);autoTable(doc,{startY:28,head:[["Référence","Type","Membre","Famille","Classe","Conducteur","Pasteur","Date","Statut"]],body:filteredActs.map(a=>[a.reference||"—",a.type||"—",a.member||"—",a.family||"—",a.class||"—",a.conductor||"—",a.pastor||"—",a.date?new Date(a.date).toLocaleDateString("fr-FR"):"—",a.status||"—"]),styles:{fontSize:8,cellPadding:3},headStyles:{fillColor:[37,99,235],textColor:255,fontStyle:"bold"},alternateRowStyles:{fillColor:[240,245,255]},columnStyles:{0:{cellWidth:22},7:{cellWidth:22},8:{cellWidth:24}}});doc.save(`actes_liturgiques_${new Date().toISOString().slice(0,10)}.pdf`);};

    const stats = {total:filteredActs.length,pending:filteredActs.filter(a=>isPending(a)).length,validated:filteredActs.filter(a=>isValidated(a)).length,rejected:filteredActs.filter(a=>isRejected(a)).length};
    const statsTitle = typeFilter ? typeFilter : "Global";

    // Pour "Tous" : un seul tableau unifié avec pagination unique
    const [currentPageAll, setCurrentPageAll] = useState(1);
    // Pour les catégories spécifiques : pagination par catégorie

    return (
        <>
            <Head title="Actes Liturgiques"><link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@400;700&family=Great+Vibes&family=Lato:wght@300;400;700&display=swap" rel="stylesheet"/></Head>
            <style>{GLOBAL_STYLES}</style>
            {isModalOpen&&selectedAct&&(<div className={`modal-overlay ${isExiting?"closing":""}`} onClick={closeModal}><div className={`modal-content ${isExiting?"closing":""}`} onClick={e=>e.stopPropagation()}><button className="modal-close-btn" onClick={closeModal} title="Fermer"><svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12"/></svg></button><ActeDetailsModal acte={selectedAct} getDocumentMeta={getDocumentMeta}/></div></div>)}
            {showRefuseModal&&(<div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm" onClick={closeRefuseModal}><div className="bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" onClick={e=>e.stopPropagation()}><h3 className="text-xl font-bold text-gray-900 mb-4">Refuser l'acte</h3><p className="text-gray-600 mb-4">Acte : {selectedAct?.type} — {selectedAct?.member}</p><textarea value={refuseComment} onChange={e=>setRefuseComment(e.target.value)} placeholder="Motif du refus (obligatoire)" className="w-full p-3 border border-gray-300 rounded-lg mb-4 min-h-[100px]" rows={4}/><div className="flex justify-end gap-3"><button onClick={closeRefuseModal} className="btn btn-secondary" disabled={refuseProcessing}>Annuler</button><button onClick={handleRefuse} className="btn btn-danger" disabled={refuseProcessing||!refuseComment.trim()}>{refuseProcessing?"Traitement...":"Confirmer le refus"}</button></div></div></div>)}
            <div className="min-h-screen py-8 px-4 animate-fade-in-up" style={{background:"linear-gradient(135deg, #6B46C1 0%, #1E40AF 50%, #B6C01A 100%)"}}><div className="w-full max-w-[1800px] mx-auto">
                <div className="flex flex-col md:flex-row items-center justify-between mb-6 gap-4 w-full"><div className="w-full md:w-auto flex-shrink-0"><Link href={withBasePath("","/dashboard")} className="btn btn-secondary gap-2 w-full md:w-auto justify-center"><svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>Retour</Link></div><h1 className="text-xl md:text-2xl font-bold text-white text-center flex-1 order-first md:order-none">Gestion des Actes Liturgiques</h1><div className="w-full md:w-auto flex-shrink-0"><Link href={withBasePath("","/admin/annonces")} className="btn btn-primary gap-2 w-full md:w-auto justify-center" style={{background:"#7c3aed",borderColor:"#7c3aed"}}><svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>Faire une annonce</Link></div></div>
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <div className="bg-white/90 backdrop-blur-sm border border-white/50 p-6 rounded-xl shadow-lg flex items-center justify-between hover:transform hover:-translate-y-1 transition-transform duration-200"><div><p className="text-sm font-semibold text-slate-500 uppercase tracking-wide">Total {statsTitle}</p><p className="text-3xl font-bold text-slate-800 mt-1">{stats.total}</p></div><div className="w-12 h-12 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center"><svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg></div></div>
                    <div className="bg-white/90 backdrop-blur-sm border border-white/50 p-6 rounded-xl shadow-lg flex items-center justify-between hover:transform hover:-translate-y-1 transition-transform duration-200"><div><p className="text-sm font-semibold text-slate-500 uppercase tracking-wide">{KPI_LABELS.en_cours}</p><p className="text-3xl font-bold text-yellow-600 mt-1">{stats.pending}</p></div><div className="w-12 h-12 bg-yellow-100 text-yellow-600 rounded-full flex items-center justify-center"><svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div></div>
                    <div className="bg-white/90 backdrop-blur-sm border border-white/50 p-6 rounded-xl shadow-lg flex items-center justify-between hover:transform hover:-translate-y-1 transition-transform duration-200"><div><p className="text-sm font-semibold text-slate-500 uppercase tracking-wide">{KPI_LABELS.succes}</p><p className="text-3xl font-bold text-green-600 mt-1">{stats.validated}</p></div><div className="w-12 h-12 bg-green-100 text-green-600 rounded-full flex items-center justify-center"><svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div></div>
                    <div className="bg-white/90 backdrop-blur-sm border border-white/50 p-6 rounded-xl shadow-lg flex items-center justify-between hover:transform hover:-translate-y-1 transition-transform duration-200"><div><p className="text-sm font-semibold text-slate-500 uppercase tracking-wide">{KPI_LABELS.echec}</p><p className="text-3xl font-bold text-red-600 mt-1">{stats.rejected}</p></div><div className="w-12 h-12 bg-red-100 text-red-600 rounded-full flex items-center justify-center"><svg className="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg></div></div>
                </div>
                <div className="glass-panel filters-bar">
                    <div className="filter-group"><div className="input-search-wrapper"><svg className="input-search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg><input type="text" placeholder="Rechercher (type, membre, famille...)" className="input-control input-search" value={searchTerm} onChange={e=>setSearchTerm(e.target.value)}/></div><select value={typeFilter} onChange={e=>setTypeFilter(e.target.value)} className="input-control" style={{minWidth:"140px"}}><option value="">Toutes catégories</option><option value="classique">📜 Actes liturgiques</option><option value="annonce">📢 Annonces</option><option value="priere">🙏 Demandes de prière</option></select><select value={statusFilter} onChange={e=>setStatusFilter(e.target.value)} className="input-control" style={{minWidth:"140px"}}><option value="">Tous statuts</option><option value="pending">En cours</option><option value="validated">Succès</option><option value="rejected">Échec</option><option value="SOUMISE">Soumise</option><option value="EN_ATTENTE_CONDUCTEUR">En attente du conducteur</option><option value="TRANSMISE_AU_BUREAU_CONDUCTEUR">Transmise au Bureau des Conducteurs</option><option value="TRANSMISE_AU_PASTEUR">Transmise au pasteur</option><option value="VALIDEE">Validée</option><option value="PUBLIEE">Publiée</option><option value="CELEBRE">Célébré</option><option value="TERMINE">Terminé</option><option value="ARCHIVEE">Archivée</option><option value="REFUSEE_PAR_CONDUCTEUR">Refusée par le conducteur</option><option value="REFUSEE_PAR_BUREAU_CONDUCTEUR">Refusée par le Bureau des Conducteurs</option><option value="REFUSEE_PAR_PASTEUR">Refusée par le pasteur</option><option value="REFUSEE_PAR_ADMIN">Refusée par l'admin</option><option value="ANNULEE">Annulée</option></select><select value={classeFilter} onChange={e=>setClasseFilter(e.target.value)} className="input-control" style={{minWidth:"160px"}}><option value="">Toutes les classes</option>{uniqueClasses.map(c=>(<option key={c} value={c}>{c}</option>))}</select><button onClick={()=>{setSearchTerm("");setTypeFilter("");setStatusFilter("");setPastorFilter("");setClasseFilter("");}} className="btn btn-success"><svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12"/></svg>Réinitialiser</button></div>
                    <div className="filter-second-row"><div className="filter-nav"><button onClick={()=>setTypeFilter("")} className={`filter-nav-btn ${typeFilter===""?"active":""}`}>Tous</button><button onClick={()=>setTypeFilter("classique")} className={`filter-nav-btn ${typeFilter==="classique"?"active":""}`}>📜 Actes liturgiques</button><button onClick={()=>setTypeFilter("annonce")} className={`filter-nav-btn ${typeFilter==="annonce"?"active":""}`}>📢 Annonces</button><button onClick={()=>setTypeFilter("priere")} className={`filter-nav-btn ${typeFilter==="priere"?"active":""}`}>🙏 Demandes de prière</button></div><div className="filter-actions"><button onClick={()=>setViewMode(viewMode==="table"?"grid":"table")} className={`btn ${viewMode==="grid"?"btn-primary":"btn-secondary"}`}>{viewMode==="table"?"Vue Fichier":"Vue Table"}</button><button onClick={exportToExcel} className="btn btn-excel">Excel</button><button onClick={exportToPDF} className="btn btn-pdf">PDF</button></div></div>
                </div>
                <div className="space-y-8">
                    {/* MODE "TOUS" : un seul tableau unifié */}
                    {typeFilter === "" && filteredActs.length > 0 && (
                        <section className="table-container">
                            <div className="flex items-center justify-between mb-4 p-4 bg-gray-50 rounded-lg border border-gray-100">
                                <h3 className="text-lg font-bold text-gray-800 flex items-center gap-2">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    Tous les actes ({filteredActs.length})
                                </h3>
                                <span className="px-3 py-1 bg-gray-100 text-gray-700 rounded-full text-sm font-medium">
                                    Actes liturgiques, Annonces, Demandes de prière
                                </span>
                            </div>
                            <TableSection
                                acts={filteredActs}
                                viewMode={viewMode}
                                itemsPerPage={itemsPerPage}
                                currentPage={currentPageAll}
                                onPageChange={setCurrentPageAll}
                                openModal={openModal}
                                deleteAct={deleteAct}
                                getDocumentMeta={getDocumentMeta}
                                loading={loading}
                            />
                        </section>
                    )}

                    {/* MODE CATÉGORIES SPÉCIFIQUES : un tableau par catégorie */}
                    {typeFilter === "classique" && classiquesFiltres.length > 0 && (
                        <section className="table-container">
                            <div className="flex items-center justify-between mb-4 p-4 bg-blue-50 rounded-lg border border-blue-100">
                                <h3 className="text-lg font-bold text-blue-800 flex items-center gap-2">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    Actes liturgiques ({classiquesFiltres.length})
                                </h3>
                                <span className="px-3 py-1 bg-blue-100 text-blue-700 rounded-full text-sm font-medium">
                                    Baptême, Mariage, Décès, Naissance, Communion, Confirmation
                                </span>
                            </div>
                            <TableSection
                                acts={classiquesFiltres}
                                viewMode={viewMode}
                                itemsPerPage={itemsPerPage}
                                currentPage={currentPageClassique}
                                onPageChange={setCurrentPageClassique}
                                openModal={openModal}
                                deleteAct={deleteAct}
                                getDocumentMeta={getDocumentMeta}
                                loading={loading}
                            />
                        </section>
                    )}

                    {typeFilter === "annonce" && annoncesFiltres.length > 0 && (
                        <section className="table-container">
                            <div className="flex items-center justify-between mb-4 p-4 bg-yellow-50 rounded-lg border border-yellow-100">
                                <h3 className="text-lg font-bold text-yellow-800 flex items-center gap-2">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                                    Annonces ({annoncesFiltres.length})
                                </h3>
                                <span className="px-3 py-1 bg-yellow-100 text-yellow-700 rounded-full text-sm font-medium">
                                    Flash annonce, Annonce paroissiale, Annonce liturgique
                                </span>
                            </div>
                            <TableSection
                                acts={annoncesFiltres}
                                viewMode={viewMode}
                                itemsPerPage={itemsPerPage}
                                currentPage={currentPageAnnonce}
                                onPageChange={setCurrentPageAnnonce}
                                openModal={openModal}
                                deleteAct={deleteAct}
                                getDocumentMeta={getDocumentMeta}
                                loading={loading}
                            />
                        </section>
                    )}

                    {typeFilter === "priere" && priereFiltres.length > 0 && (
                        <section className="table-container">
                            <div className="flex items-center justify-between mb-4 p-4 bg-purple-50 rounded-lg border border-purple-100">
                                <h3 className="text-lg font-bold text-purple-800 flex items-center gap-2">
                                    <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 14l9-5-9-5-9 5 9 5z"/></svg>
                                    Demandes de prière ({priereFiltres.length})
                                </h3>
                                <span className="px-3 py-1 bg-purple-100 text-purple-700 rounded-full text-sm font-medium">
                                    Action de grâce, Prière d'intercession, Prière générale, Félicitations
                                </span>
                            </div>
                            <TableSection
                                acts={priereFiltres}
                                viewMode={viewMode}
                                itemsPerPage={itemsPerPage}
                                currentPage={currentPagePriere}
                                onPageChange={setCurrentPagePriere}
                                openModal={openModal}
                                deleteAct={deleteAct}
                                getDocumentMeta={getDocumentMeta}
                                loading={loading}
                            />
                        </section>
                    )}

                    {/* État vide global */}
                    {filteredActs.length === 0 && (
                        <div className="text-center py-12 text-gray-400 italic bg-white/30 rounded-xl border border-white/50">
                            Aucun acte liturgique trouvé.
                        </div>
                    )}
                </div>
            </div></div>
        </>
    );
}
/**
 * Styles du flux unifié « Mes actes » (préfixe uf-), dans la palette de la page
 * (terra #C06040, sage #4A7C5E, amber #B87A20, violet #5B3FAF).
 */
export const unifiedStyles = `
.d-icon.violet{background:rgba(91,63,175,.08);border:1px solid rgba(91,63,175,.2);color:#5B3FAF}
.uf-photo{width:100%;height:100%;object-fit:cover;border-radius:50%}
.uf-meta-item{display:inline-flex;align-items:center;gap:4px}
.b-warn{background:#fffbeb;color:#b45309;border:1px solid #fde68a}

/* Carte */
.uf-card.is-warning{box-shadow:inset 3px 0 0 #f59e0b}
.uf-card.is-refused{box-shadow:inset 3px 0 0 #dc2626}

/* Filtres serveur */
.uf-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:12px 22px;border-bottom:1px solid #E8E4DC;background:#FBFAF8}
.uf-select{height:34px;border:1px solid #D6D1C7;border-radius:8px;background:#fff;padding:0 10px;font-size:12.5px;font-weight:600;color:#1E1B16;cursor:pointer;max-width:230px}
.uf-select:focus,.uf-search:focus-within{outline:none;border-color:#5B3FAF;box-shadow:0 0 0 3px rgba(91,63,175,.12)}
.uf-search{display:inline-flex;align-items:center;gap:6px;height:34px;border:1px solid #D6D1C7;border-radius:8px;background:#fff;padding:0 10px;color:#9C9484;flex:1;min-width:180px}
.uf-search input{border:none;outline:none;font-size:12.5px;color:#1E1B16;width:100%;background:transparent;padding:0}
.uf-search input:focus{box-shadow:none}
.uf-reset{height:34px;border:none;background:none;color:#5B3FAF;font-size:12px;font-weight:700;cursor:pointer;text-decoration:underline}

/* Liste + chargement */
.uf-list{position:relative;min-height:80px;transition:opacity .2s}
.uf-list.is-loading > .demande{opacity:.45}
.uf-loading{position:absolute;top:12px;left:50%;transform:translateX(-50%);z-index:2;display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid #E8E4DC;border-radius:20px;padding:5px 12px;font-size:12px;font-weight:700;color:#5B3FAF;box-shadow:0 4px 12px rgba(15,23,42,.1)}
.uf-pager{justify-content:space-between;flex-wrap:wrap}
.uf-pages{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.uf-pages .pager-btn{display:inline-flex;align-items:center;gap:4px}
.pager-btn.is-active{background:#5B3FAF;border-color:#5B3FAF;color:#fff;opacity:1}

/* Stepline compacte (carte) */
.uf-track{display:flex;align-items:flex-start;gap:0;overflow-x:auto;background:#F5F4F0;border:1px solid #E8E4DC;border-radius:10px;padding:14px 12px 12px;margin-top:4px}
.uf-step{flex:1;min-width:104px;display:flex;flex-direction:column;align-items:center;text-align:center;gap:2px}
.uf-step-head{display:flex;align-items:center;width:100%}
.uf-half{flex:1;height:2px;background:#E2DED6}
.uf-half.is-done{background:#4A7C5E;opacity:.55}
.uf-half.is-refused{background:#fca5a5}
.uf-half.is-hidden{visibility:hidden}
.uf-dot{width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #D6D1C7;background:#fff;color:#9C9484;flex-shrink:0}
.uf-step.is-done .uf-dot{background:#4A7C5E;border-color:#4A7C5E;color:#fff}
.uf-step.is-active .uf-dot{border-color:#B87A20;color:#B87A20;background:#FFF8EC;animation:activePulse 2s infinite}
.uf-step.is-refused .uf-dot{background:#dc2626;border-color:#dc2626;color:#fff}
.uf-step.is-warning .uf-dot{background:#f59e0b;border-color:#f59e0b;color:#fff}
.uf-step-lbl{font-size:10.5px;font-weight:700;color:#9C9484;margin-top:5px;line-height:1.25}
.uf-step.is-done .uf-step-lbl{color:#4A7C5E}.uf-step.is-active .uf-step-lbl{color:#B87A20}
.uf-step.is-refused .uf-step-lbl{color:#dc2626}.uf-step.is-warning .uf-step-lbl{color:#b45309}
.uf-step-who{font-size:10px;font-weight:700;color:#3F3B33;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.uf-step-date{font-size:9.5px;color:#7E7A70;font-weight:600;white-space:nowrap}
.uf-step-wait{font-size:9.5px;color:#B87A20;font-style:italic;max-width:120px}
.uf-step-comment{font-size:9.5px;font-style:italic;color:#b91c1c;max-width:130px;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}

/* Informations clés */
.uf-keyinfo{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:8px 16px;margin:12px 0 0;padding:10px 12px;border:1px dashed #E2DED6;border-radius:10px;background:#fff}
.uf-keyinfo-item dt{font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#9C9484}
.uf-keyinfo-item dd{margin:2px 0 0;font-size:12.5px;font-weight:600;color:#1E1B16;line-height:1.45;word-break:break-word}

/* Alertes */
.uf-alert{display:flex;align-items:center;flex-wrap:wrap;gap:8px;margin-top:10px;padding:10px 12px;border-radius:8px;font-size:12.5px;line-height:1.45}
.uf-alert-warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e}
.uf-alert-error{background:#fef2f2;border:1px solid #fecaca;color:#991b1b;margin:0 0 14px}
.uf-alert-cta{margin-left:auto;display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:7px;background:#d97706;color:#fff;font-weight:700;text-decoration:none}

/* Modale détails */
.uf-modal{max-width:860px}
.uf-modal-head-right{display:flex;align-items:center;gap:10px}
.uf-section{margin-bottom:18px}
.uf-section-title{display:flex;align-items:center;gap:6px;font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#5B3FAF;margin:0 0 8px;padding-bottom:6px;border-bottom:1px solid #EEEAF8}
.uf-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 18px;margin:0}
.uf-row{display:flex;justify-content:space-between;gap:12px;padding:7px 0;border-bottom:1px dashed #ECE8E2}
.uf-row dt{font-size:12px;color:#9C9484;font-weight:600;flex-shrink:0}
.uf-row dd{margin:0;font-size:12.5px;color:#1E1B16;font-weight:700;text-align:right;word-break:break-word;white-space:pre-wrap}
.uf-files{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px}
.uf-files li{display:flex;justify-content:space-between;gap:10px;align-items:center;font-size:12.5px;padding:8px 10px;border:1px solid #E8E4DC;border-radius:8px}
.uf-files a{display:inline-flex;align-items:center;gap:6px;color:#5B3FAF;font-weight:700;text-decoration:none}
.uf-files span{color:#9C9484;font-size:11.5px}
/* Boutons de la section documents : apparence explicite de bouton
   (les simples liens héritaient du reset Tailwind et passaient
   pour du texte inerte). */
.uf-files .uf-file-btn{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:7px;border:1px solid #D8CFEF;background:#F4F1FC;color:#5B3FAF;font-size:12px;font-weight:700;text-decoration:none;cursor:pointer;transition:background .15s ease,border-color .15s ease}
.uf-files .uf-file-btn:hover{background:#E9E3F8;border-color:#B9A9E4}
.uf-files .uf-file-btn:active{background:#DDD4F3}
.uf-files .uf-file-disabled{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:7px;border:1px dashed #D9D4C9;color:#B4AC9C;font-size:12px;font-weight:600;opacity:.7;cursor:not-allowed}

/* Stepline verticale (modale) */
.uf-vline{list-style:none;margin:0;padding:0}
.uf-vstep{position:relative;display:flex;gap:12px;padding-bottom:14px}
.uf-vstep:not(:last-child)::before{content:"";position:absolute;left:13px;top:28px;bottom:2px;width:2px;background:#E8E4DC}
.uf-vstep.is-done:not(:last-child)::before{background:rgba(74,124,94,.45)}
.uf-vdot{width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;border:2px solid #D6D1C7;background:#fff;color:#9C9484;flex-shrink:0;position:relative;z-index:1}
.uf-vstep.is-done .uf-vdot{background:#4A7C5E;border-color:#4A7C5E;color:#fff}
.uf-vstep.is-active .uf-vdot{border-color:#B87A20;color:#B87A20;background:#FFF8EC}
.uf-vstep.is-refused .uf-vdot{background:#dc2626;border-color:#dc2626;color:#fff}
.uf-vstep.is-warning .uf-vdot{background:#f59e0b;border-color:#f59e0b;color:#fff}
.uf-vbody{padding-top:3px;min-width:0}
.uf-vlabel{font-size:13px;font-weight:800;color:#1E1B16;display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.uf-vnote{font-size:11px;font-weight:700;color:#B87A20;background:#FFF8EC;border:1px solid #F3DDB5;border-radius:10px;padding:1px 8px}
.uf-vstep.is-refused .uf-vnote{color:#b91c1c;background:#fef2f2;border-color:#fecaca}
.uf-vmeta{display:flex;flex-wrap:wrap;gap:4px 10px;font-size:12px;color:#5C5748;margin-top:2px}
.uf-vmeta strong{color:#1E1B16}
.uf-vwait{font-size:11.5px;color:#9C9484;font-style:italic;margin-top:2px}
.uf-vcomment{margin-top:5px;font-size:12px;font-style:italic;color:#5C5748;background:#F5F4F0;border:1px solid #E2DED6;border-radius:6px;padding:6px 10px;white-space:pre-wrap}
.uf-vcomment.is-alert{color:#991b1b;background:#fef2f2;border-color:#fecaca}

/* Journal complet */
.uf-journal{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px}
.uf-journal li{border:1px solid #E8E4DC;border-radius:8px;padding:8px 12px;background:#FBFAF8}
.uf-journal li.is-refus{border-color:#fecaca;background:#fef2f2}
.uf-journal-head{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;font-size:12.5px}
.uf-journal-head span{color:#7E7A70;font-weight:700;font-size:11.5px;white-space:nowrap}
.uf-journal-who{font-size:12px;color:#5C5748;margin-top:2px}
.uf-journal-comment{font-size:12px;font-style:italic;color:#5C5748;margin-top:4px;white-space:pre-wrap}

/* ── Classes partagées des cartes / badges / pagination (utilisées par UnifiedActeCard,
   UnifiedActesList et ActeDetailsModal). Elles doivent exister sur TOUTES les pages
   qui affichent le flux unifié (Responsable Famille ET Membre Famille) ; les pages
   qui les redéfinissent à l'identique dans leurs propres styles ne sont pas impactées. ── */
.demande{padding:18px 22px;border-bottom:1px solid #E8E4DC}.demande:last-child{border-bottom:none}
.d-top{display:flex;align-items:flex-start;gap:14px;margin-bottom:12px}
.d-icon{width:42px;height:42px;border-radius:11px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.d-icon.terra{background:rgba(192,96,64,.08);border:1px solid rgba(192,96,64,.2);color:#C06040}
.d-icon.sage{background:rgba(74,124,94,.08);border:1px solid rgba(74,124,94,.2);color:#4A7C5E}
.d-icon.amber{background:rgba(184,122,32,.08);border:1px solid rgba(184,122,32,.22);color:#B87A20}
.d-content{flex:1;min-width:0}
.d-name{font-size:14px;font-weight:700}
.d-meta{font-size:11.5px;color:#9C9484;display:flex;gap:12px;flex-wrap:wrap;margin-top:4px}
.badge{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:6px;font-size:10px;font-weight:700;letter-spacing:.04em}
.bdot{width:5px;height:5px;border-radius:50%;background:currentColor}
.b-cond{background:rgba(58,124,168,.08);color:#3A7CA8;border:1px solid rgba(58,124,168,.2)}
.b-pastor{background:rgba(124,111,205,.08);color:#7C6FCD;border:1px solid rgba(124,111,205,.22)}
.b-valid{background:rgba(74,124,94,.08);color:#4A7C5E;border:1px solid rgba(74,124,94,.2)}
.b-refuse{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.pager{display:flex;align-items:center;justify-content:flex-end;gap:10px;padding:12px 22px;border-top:1px solid #E8E4DC;background:#FBFAF8}
.pager-btn{border:1px solid #D6D1C7;background:#F5F4F0;color:#5C5748;border-radius:8px;padding:6px 12px;font-size:11.5px;font-weight:700;cursor:pointer}
.pager-btn:disabled{opacity:.5;cursor:not-allowed}
.pager-info{font-size:11.5px;color:#9C9484;font-weight:700}
.rf-empty-details{font-size:12px;color:#9C9484;padding:10px 0}

/* Actions de carte + boutons « voir la fiche » / PDF (définitions identiques à la page
   Responsable Famille — nécessaires sur toute page qui affiche UnifiedActeCard). */
.empty{padding:22px;color:#9C9484;font-size:13px}
.d-actions{display:flex;gap:8px;margin-top:11px;flex-wrap:wrap}
.btn-see,.btn-pdf{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-size:11.5px;font-weight:700;cursor:pointer}
.btn-see{background:#F5F4F0;border:1px solid #D6D1C7;color:#5C5748}
.btn-pdf{background:#C06040;border:none;color:#fff}
.btn-pdf-sm{padding:5px 10px;font-size:11px}
.btn-pdf:disabled,.btn-disabled{opacity:.55;cursor:not-allowed;filter:grayscale(.15)}

/* Forme des boutons Valider / Refuser du flux unifié. :not(.btn-small) évite d'écraser
   la version compacte utilisée ailleurs sur la page Conducteur (Annonces, Soumises). */
.btn-approve:not(.btn-small),.btn-refuse:not(.btn-small){display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;font-size:11.5px;font-weight:700;cursor:pointer}
.spin{animation:spin 1s linear infinite}
@keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}

@media(max-width:768px){
  .uf-grid{grid-template-columns:1fr}
  .uf-select{max-width:none;flex:1 1 45%}
  .uf-pager{justify-content:center}
}
@media(prefers-reduced-motion:reduce){
  .uf-step.is-active .uf-dot{animation:none}
}
`;

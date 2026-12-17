import HistoriqueSacrements from "./HistoriqueSacrements";
import { downloadSacrements } from "./exportSacrements";
import { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { withBasePath } from '../../../Utils/urlHelper';
import Pagination, { useClientPagination } from '../../../Components/Pagination';

const types = { bapteme: 'Baptême', premiere_communion: 'Première communion', bapteme_premiere_communion: 'Baptême et première communion' };
const stages = { admis: 'Admis', partiel: 'Célébration partielle', celebre: 'Célébré', reporte: 'Reporté', archive: 'Archivé', refuse: 'Refusé', soumis: 'À vérifier', controle: 'Contrôlé', transmis: 'Transmis', a_corriger: 'À corriger', annule: 'Annulé' };

// Le contrôleur Pasteur envoie { type_acte, membre, classe_nom, campagne_annee }
// alors que le snapshot de liste stocke { nom, type } et que les dossiers
// peuvent être absents : on normalise pour que l'écran accepte les deux formes.
const toList = list => ({
    ...list,
    classe: list.classe || { id: list.classe_id, nom: list.classe_nom },
    campagne: list.campagne || { id: list.campagne_id, annee: list.campagne_annee },
});
const toRow = (list, candidate) => {
    const dossier = (list.dossiers || []).find(d => Number(d.id) === Number(candidate.id)) || candidate;
    const type = candidate.type || candidate.type_acte;
    const nom = candidate.nom || [candidate.membre?.prenom, candidate.membre?.nom].filter(Boolean).join(' ');
    // « pending » : seul un dossier transmis au pasteur peut recevoir une décision.
    const pending = dossier?.statut === 'TRANSMISE_AU_PASTEUR' && dossier?.suivi_sacrement?.etape === 'transmis' && type in types;
    return { ...candidate, type, nom, list, dossier, pending };
};

export default function ListesSacrements({ listes = [], historique = [] }) {
    const [view, setView] = useState('pending');
    const [decision, setDecision] = useState(null);
    const [selected, setSelected] = useState([]);
    const [search, setSearch] = useState('');
    const [campagne, setCampagne] = useState('');
    const [classe, setClasse] = useState('');
    const [typeActe, setTypeActe] = useState('');
    const [statut, setStatut] = useState('');
    const [motif, setMotif] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [selectionError, setSelectionError] = useState('');
    const [success, setSuccess] = useState('');
    const [exporting, setExporting] = useState('');
    const [exportError, setExportError] = useState('');
    // Ajustement d'état pendant le rendu : réinitialise la sélection quand les filtres changent.
    const filterKey = `${listes.length}|${search}|${campagne}|${classe}|${typeActe}|${statut}`;
    const [prevFilterKey, setPrevFilterKey] = useState(filterKey);
    if (filterKey !== prevFilterKey) {
        setPrevFilterKey(filterKey);
        setSelected([]);
        setSelectionError('');
    }
    const normalizedLists = listes.map(toList);
    const rows = normalizedLists.flatMap(list => (list.candidats || []).map(candidate => toRow(list, candidate)));
    const campaigns = [...new Map(normalizedLists.map(list => [list.campagne_id, list.campagne])).entries()];
    const classes = [...new Map(normalizedLists.map(list => [list.classe_id, list.classe])).entries()];
    const normalize = value => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const visible = rows.filter(row => {
        // Logique inclusive pour baptême et première communion
        const matchesType = !typeActe ||
            (typeActe === 'bapteme' && (row.type === 'bapteme' || row.type === 'bapteme_premiere_communion')) ||
            (typeActe === 'premiere_communion' && (row.type === 'premiere_communion' || row.type === 'bapteme_premiere_communion')) ||
            (typeActe === 'bapteme_premiere_communion' && row.type === 'bapteme_premiere_communion');

        return (!campagne || String(row.list.campagne_id) === campagne) &&
            (!classe || String(row.list.classe_id) === classe) &&
            matchesType &&
            (!statut || row.dossier?.suivi_sacrement?.etape === statut) &&
            normalize(`${row.nom} ${row.reference} ${row.list.classe?.nom} ${types[row.type]}`).includes(normalize(search.trim()));
    });
    const pending = visible.filter(row => row.pending);
    const selectedPending = pending.filter(row => selected.includes(row.id));
    const resetFilters = () => { setSearch(''); setCampagne(''); setClasse(''); setTypeActe(''); setStatut(''); };
    const exportFile = async format => {
        if (exporting || !visible.length) return;
        setExporting(format); setExportError('');
        try { await downloadSacrements(format, visible); }
        catch { setExportError('Le téléchargement a échoué. Veuillez réessayer.'); }
        finally { setExporting(''); }
    };
    // Une décision groupée ne part que si TOUS les dossiers sont encore en attente
    // (statut TRANSMISE_AU_PASTEUR + étape « transmis ») : sinon on bloque et on explique.
    const choose = (items, action) => {
        if (!items.length) return;
        const notPending = items.filter(row => !row.pending);
        if (notPending.length) {
            setSelectionError(`${notPending.length} dossier(s) ne sont plus en attente de décision (${notPending.map(row => row.nom).join(', ')}). Actualisez la page puis refaites la sélection.`);
            return;
        }
        setSelectionError('');
        setDecision({ items, action }); setMotif(''); setError('');
    };
    const submit = e => {
        e.preventDefault();
        if (busy || !decision?.items.every(row => row.pending)) return;
        router.post(withBasePath('', '/sacrements/candidats/decision-pastorale'), {
            decision: decision.action, commentaire: motif,
            candidats: decision.items.map(row => ({ id: row.id, liste_id: row.list.id, revision: row.dossier.suivi_sacrement.revision })),
        }, {
            preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false),
            onError: errors => setError(Object.values(errors).flat().join(' ')),
            onSuccess: () => { setSuccess('Décision pastorale enregistrée. Les familles, conducteurs et le bureau sont notifiés.'); setDecision(null); setSelected([]); },
        });
    };
    return <section className="pastor-sacraments">
        <div className="pastor-section-heading"><div><h2>Baptême et première communion</h2><p>Toutes les classes dans une seule liste. Examinez puis validez un candidat ou une sélection.</p></div><span>{rows.filter(row => row.pending).length} candidat(s) en attente</span></div>
        {success && <div role="status" className="pastor-success">{success} <button type="button" className="underline font-semibold ml-2" onClick={() => setView('history')}>Voir l'historique et télécharger la liste →</button></div>}
        <div className="pastor-sacrament-tabs" role="group" aria-label="Suivi des inscriptions">
            <button type="button" aria-pressed={view === 'pending'} onClick={() => setView('pending')}>À valider <span>{rows.filter(row => row.pending).length}</span></button>
            <button type="button" aria-pressed={view === 'history'} onClick={() => setView('history')}>Historique <span>{historique.reduce((count, list) => count + list.candidats.length, 0)}</span></button>
        </div>
        {view === 'history' ? <HistoriqueSacrements listes={historique} /> : <>
        <div className="flex flex-wrap gap-3 mb-4">
            <input type="search" aria-label="Rechercher un candidat" placeholder="Nom, classe, référence, sacrement…" value={search} onChange={e => setSearch(e.target.value)} className="min-w-0 flex-1 rounded-lg border border-slate-300 p-3 text-sm"/>
            <select aria-label="Campagne" className="rounded-lg border border-slate-300 p-3 text-sm min-w-[160px]" value={campagne} onChange={e => setCampagne(e.target.value)}>
                <option value="">Toutes les campagnes</option>
                {campaigns.map(([id, value]) => <option key={id} value={id}>{[value?.annee, value?.titre].filter(Boolean).join(' · ') || `Campagne ${id}`}</option>)}
            </select>
            <select aria-label="Classe" className="rounded-lg border border-slate-300 p-3 text-sm min-w-[150px]" value={classe} onChange={e => setClasse(e.target.value)}>
                <option value="">Toutes les classes</option>
                {classes.map(([id, value]) => <option key={id} value={id}>{value?.nom}</option>)}
            </select>
            <select aria-label="Type d'acte" className="rounded-lg border border-slate-300 p-3 text-sm min-w-[180px]" value={typeActe} onChange={e => setTypeActe(e.target.value)}>
                <option value="">Tous les sacrements</option>
                {Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
            <select aria-label="Statut" className="rounded-lg border border-slate-300 p-3 text-sm min-w-[180px]" value={statut} onChange={e => setStatut(e.target.value)}>
                <option value="">Tous les statuts</option>
                {Object.entries(stages).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </select>
            <button type="button" className="btn-see" onClick={resetFilters}>Réinitialiser</button>
        </div>
        <div className="flex flex-wrap items-center gap-3 mb-4"><button type="button" className="btn-see" disabled={!!exporting || !visible.length} onClick={() => exportFile('pdf')}>{exporting === 'pdf' ? 'Préparation du PDF…' : 'Télécharger PDF'}</button><button type="button" className="btn-see" disabled={!!exporting || !visible.length} onClick={() => exportFile('excel')}>{exporting === 'excel' ? 'Préparation Excel…' : 'Télécharger Excel'}</button><span className="text-xs text-slate-500">{visible.length} candidat(s) · Les exports respectent les filtres affichés.</span></div>
        {exportError && <p role="alert" className="mb-4 rounded-lg bg-red-50 p-3 text-red-800">{exportError}</p>}
        <div className="pastor-list-actions mb-4"><button type="button" className="btn-validate" disabled={busy || !selectedPending.length} onClick={() => choose(selectedPending, 'valider')}>Valider la sélection ({selectedPending.length})</button><button type="button" className="btn-see" disabled={busy || !pending.length} onClick={() => choose(pending, 'valider')}>Valider tous les candidats affichés ({pending.length})</button><button type="button" className="btn-refuse-sm" disabled={busy || !selectedPending.length} onClick={() => choose(selectedPending, 'refuser')}>Refuser la sélection ({selectedPending.length})</button></div>
        {selectionError && <p role="alert" className="mb-4 rounded-lg bg-red-50 p-3 text-red-800">{selectionError}</p>}
        <div className="overflow-x-auto rounded-xl border border-slate-200"><table className="w-full min-w-[820px] text-left text-sm"><thead className="whitespace-nowrap"><tr><th><input type="checkbox" aria-label="Sélectionner tous les candidats en attente affichés" disabled={!pending.length || busy} checked={!!pending.length && pending.every(row => selected.includes(row.id))} onChange={e => setSelected(e.target.checked ? pending.map(row => row.id) : [])}/></th><th>Candidat</th><th>Classe</th><th>Contact</th><th>Détails / Famille</th><th>Sacrement</th><th>État</th><th>Actions</th></tr></thead><tbody>{visible.map(row => <tr key={`${row.list.id}-${row.id}`}><td>{row.pending && <input type="checkbox" aria-label={`Sélectionner ${row.nom}`} disabled={busy} checked={selected.includes(row.id)} onChange={e => setSelected(e.target.checked ? [...selected, row.id] : selected.filter(id => id !== row.id))}/>}</td><td><strong>{row.nom}</strong><p className="text-xs text-slate-500 mt-1">{row.reference}</p><Link className="pastor-detail-link mt-2" href={withBasePath('', `/sacrements?campagne_id=${row.list.campagne_id}&search=${encodeURIComponent(row.nom)}#listes-transmises`)}>Dossier et contrôles →</Link></td><td>{row.list.classe?.nom}<p className="text-xs text-slate-500">{row.list.campagne?.annee} · Liste v{row.list.version}</p></td><td>{row.details?.telephone || '—'}</td><td><div className="space-y-1 text-xs"><div className="flex items-center gap-2"><span className="text-slate-500">Père:</span><span className="font-medium">{row.details?.pere || '—'}</span></div><div className="flex items-center gap-2"><span className="text-slate-500">Mère:</span><span className="font-medium">{row.details?.mere || '—'}</span></div><div className="flex items-center gap-2"><span className="text-slate-500">Parrain:</span><span className="font-medium">{row.details?.parrain || '—'}</span></div><div className="flex items-center gap-2"><span className="text-slate-500">Marraine:</span><span className="font-medium">{row.details?.marraine || '—'}</span></div><div className="flex items-center gap-2"><span className="text-slate-500">FIMECO:</span><span className={row.details?.fimeco_ok ? 'text-green-600 font-medium' : 'text-red-600 font-medium'}>{row.details?.fimeco_ok ? 'À jour' : 'En retard'}</span></div><div className="flex items-center gap-2"><span className="text-slate-500">Assiduité:</span><span className={row.details?.assiduite_ok ? 'text-green-600 font-medium' : 'text-red-600 font-medium'}>{row.details?.assiduite_ok ? 'Bonne' : 'Faible'}</span></div></div></td><td>{types[row.type] || row.type}</td><td><span className={`pastor-history-status is-${row.dossier?.suivi_sacrement?.etape || 'soumis'}`}>{stages[row.dossier?.suivi_sacrement?.etape] || row.dossier?.suivi_sacrement?.etape}</span></td><td>{row.pending ? <div className="pastor-list-actions"><button className="btn-validate" disabled={busy} onClick={() => choose([row], 'valider')}>Valider</button><button className="btn-refuse-sm" disabled={busy} onClick={() => choose([row], 'refuser')}>Refuser</button></div> : <span className="font-semibold">{row.dossier?.suivi_sacrement?.etape === 'refuse' ? 'Refusé' : row.dossier?.suivi_sacrement?.etape === 'admis' ? 'Admis par le pasteur' : 'Déjà traité'}</span>}</td></tr>)}{!visible.length && <tr><td colSpan={8} className="pastor-empty">Aucun candidat pour ces critères.</td></tr>}</tbody></table></div>
        </>}
        {decision && <DecisionModal decision={decision} motif={motif} setMotif={setMotif} busy={busy} error={error} onClose={() => setDecision(null)} onSubmit={submit} />}
    </section>;
}


function DecisionModal({ decision, motif, setMotif, busy, error, onClose, onSubmit }) {
    const [search, setSearch] = useState('');
    const modalRef = useRef(null);
    const titleRef = useRef(null);
    const validating = decision.action === 'valider';
    const total = decision.items.length;
    const classCount = new Set(decision.items.map(row => row.list.classe_id)).size;
    const normalize = value => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const displayed = decision.items.map((row, index) => ({ ...row, position: index + 1 })).filter(row =>
        normalize(`${row.nom} ${row.reference} ${row.list.classe?.nom} ${types[row.type]}`).includes(normalize(search.trim()))
    );
    // Pagination globale : 10 candidats par page dans la modale de décision.
    const pagDisplayed = useClientPagination(displayed, 10);

    useEffect(() => {
        const previousFocus = document.activeElement;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        titleRef.current?.focus();
        return () => {
            document.body.style.overflow = previousOverflow;
            if (previousFocus?.isConnected) previousFocus.focus();
        };
    }, []);

    const handleKeyDown = event => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            if (!busy) onClose();
        }
        if (event.key !== 'Tab') return;
        const elements = [...modalRef.current.querySelectorAll('button:not(:disabled), input:not(:disabled), textarea:not(:disabled), [tabindex="0"]')];
        const first = elements[0];
        const last = elements[elements.length - 1];
        if (event.shiftKey && (document.activeElement === first || document.activeElement === titleRef.current)) {
            event.preventDefault(); last?.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault(); first?.focus();
        }
    };

    return <div className="pastor-decision-overlay" onClick={() => !busy && onClose()}>
        <form ref={modalRef} onSubmit={onSubmit} onClick={event => event.stopPropagation()} onKeyDown={handleKeyDown}
            role="dialog" aria-modal="true" aria-labelledby="pastor-decision-title" aria-describedby="pastor-decision-description"
            aria-busy={busy} className={`pastor-decision-modal${validating ? '' : ' is-refusal'}`}>
            <header className="pastor-decision-header">
                <div>
                    <span className="pastor-decision-eyebrow">Décision pastorale</span>
                    <h2 ref={titleRef} tabIndex={-1} id="pastor-decision-title">{validating ? 'Confirmer les admissions' : 'Confirmer les refus'}</h2>
                    <p id="pastor-decision-description">Vérifiez les candidats concernés avant de confirmer.</p>
                </div>
                <button type="button" className="pastor-decision-close" aria-label="Fermer la confirmation" disabled={busy} onClick={onClose}>×</button>
            </header>
            <div className="pastor-decision-body">
                <div className="pastor-decision-summary">
                    <span><strong>{total}</strong> candidat{total > 1 ? 's' : ''} sélectionné{total > 1 ? 's' : ''}</span>
                    <span><strong>{classCount}</strong> classe{classCount > 1 ? 's' : ''}</span>
                    <span className="pastor-decision-outcome">{validating ? 'Admission' : 'Refus'}</span>
                </div>
                <div className="pastor-decision-search">
                    <label htmlFor="pastor-decision-search">Candidats concernés</label>
                    <input id="pastor-decision-search" type="search" onKeyDown={event => { if (event.key === 'Enter') event.preventDefault(); }} placeholder="Rechercher un nom, une classe, un sacrement…" value={search} onChange={event => setSearch(event.target.value)} />
                    <p aria-live="polite">{displayed.length} sur {total} affiché{displayed.length > 1 ? 's' : ''} · La recherche ne modifie pas la sélection.</p>
                </div>
                <div className="pastor-decision-candidates" role="region" aria-label="Liste des candidats concernés" tabIndex={0}>
                    <table>
                        <thead><tr><th scope="col">N°</th><th scope="col">Candidat</th><th scope="col">Classe</th><th scope="col">Sacrement</th></tr></thead>
                        <tbody>{pagDisplayed.pageItems.map(row => <tr key={row.id}>
                            <td>{row.position}</td>
                            <td><strong>{row.nom}</strong><small>{row.reference}</small></td>
                            <td><span className="pastor-decision-class">{row.list.classe?.nom || 'Non renseignée'}</span></td>
                            <td>{types[row.type] || row.type}</td>
                        </tr>)}{!displayed.length && <tr><td colSpan={4} className="pastor-decision-empty">Aucun candidat ne correspond à cette recherche.</td></tr>}</tbody>
                    </table>
                    <Pagination
                        page={pagDisplayed.page}
                        totalPages={pagDisplayed.totalPages}
                        totalItems={displayed.length}
                        from={(pagDisplayed.page - 1) * pagDisplayed.perPage + 1}
                        to={Math.min(pagDisplayed.page * pagDisplayed.perPage, displayed.length)}
                        onChange={pagDisplayed.setPage}
                        noun="candidats"
                    />
                </div>
                <p className="pastor-decision-notice">{validating
                    ? "L'admission sera confirmée pour toute la sélection et la chaîne de validation sera notifiée. La célébration sera enregistrée séparément."
                    : "Le refus s'applique à toute la sélection. Précisez le motif dans la note pastorale."}</p>
                <div className="pastor-decision-note">
                    <label htmlFor="pastor-decision-note">Note pastorale <span>({validating ? 'facultative' : 'obligatoire'})</span></label>
                    <textarea id="pastor-decision-note" disabled={busy} required={!validating} maxLength={2000} rows={3} value={motif} onChange={event => setMotif(event.target.value)} placeholder={validating ? 'Ajouter une observation pour les personnes notifiées…' : 'Indiquer le motif du refus…'} />
                    <small>{motif.length} / 2 000 caractères · Note commune à la sélection</small>
                </div>
                {error && <p role="alert" className="pastor-decision-error">{error}</p>}
            </div>
            <footer className="pastor-decision-footer">
                <p><strong>{total} candidat{total > 1 ? 's' : ''}</strong><span>concerné{total > 1 ? 's' : ''} par cette décision</span></p>
                <div className="pastor-list-actions">
                    <button type="button" className="btn-see" disabled={busy} onClick={onClose}>Annuler</button>
                    <button type="submit" className={validating ? 'btn-validate' : 'btn-refuse-sm'} disabled={busy}>{busy ? 'Enregistrement…' : `${validating ? 'Valider' : 'Refuser'} ${total} candidat${total > 1 ? 's' : ''}`}</button>
                </div>
            </footer>
        </form>
    </div>;
}
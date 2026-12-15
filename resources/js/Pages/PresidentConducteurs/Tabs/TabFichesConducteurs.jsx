import DashboardFilter from "./DashboardFilter";
import { useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import { withBasePath } from '../../../Utils/urlHelper';

const endpoint = withBasePath('', '/president-conducteurs/fiches-conducteurs');
export default function TabFichesConducteurs() {
    const [rows, setRows] = useState([]);
    const [title, setTitle] = useState('Inscription cours de baptême et première communion');
    const [busy, setBusy] = useState(true);
    const [error, setError] = useState('');
    const [search, setSearch] = useState('');
    const [classe, setClasse] = useState('');
    const [sacrement, setSacrement] = useState('');
    const [statut, setStatut] = useState('');
    const [refresh, setRefresh] = useState(0);
    const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0, per_page: 10 });

    const loadFiches = useCallback(() => {
        const controller = new AbortController();
        setBusy(true); setError('');
        const params = { page: pagination.current_page };
        if (classe) params.classe = classe;
        if (sacrement) params.sacrement = sacrement;
        if (statut) params.statut = statut;
        axios.get(endpoint, { params, signal: controller.signal }).then(({ data }) => {
            setRows(data.fiches || []);
            setTitle(data.title);
            if (data.pagination) setPagination(data.pagination);
        })
            .catch(e => { if (!controller.signal.aborted) setError(e.response?.data?.message || 'Impossible de charger les fiches.'); })
            .finally(() => { if (!controller.signal.aborted) setBusy(false); });
    }, [pagination.current_page, classe, sacrement, statut]);

    useEffect(() => {
        // eslint-disable-next-line react-hooks/set-state-in-effect -- Loading state reset is standard pattern for async fetch
        loadFiches();
    }, [refresh, loadFiches]);

    const normalize = value => String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    // Le filtrage par recherche se fait côté client (sur la page courante)
    // Les filtres classe/sacrement/statut se font côté serveur via les params
    const filtered = rows.filter(row => Object.values(row).some(value => normalize(value).includes(normalize(search.trim()))));

    // Pour les options de filtre, on utilise les données reçues (page courante)
    // Idéalement, le backend fournirait les distincts globaux, mais on se base sur la page pour l'instant
    const classes = [...new Set(rows.map(r => r.classe))].filter(Boolean).sort();
    const types = [...new Set(rows.map(r => r.type))].filter(Boolean).sort();
    const statuts = [...new Set(rows.map(r => r.statut))].filter(Boolean).sort();

    return <section className="rounded-2xl bg-white border border-slate-200 p-5 space-y-5 text-slate-900">
        <div className="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div className="flex items-center gap-4">
                    <img src={withBasePath('', '/images/metho.jpg')} alt="Église méthodiste" className="h-16 w-16 object-contain"/>
                    <h2 className="text-xl font-bold">{title}</h2>
                    <img src={withBasePath('', '/images/logo.png')} alt="Jubilé de Cocody" className="h-16 w-16 object-contain"/>
                </div>
                <p className="mt-1 text-sm text-slate-600">Les inscriptions transmises au baptême et à la première communion sont regroupées pour toutes les classes.</p>
            </div>
            <div className="flex flex-wrap gap-2">
                <button disabled={busy} onClick={() => setRefresh(value => value + 1)} className="rounded-lg border px-4 py-2 text-sm disabled:opacity-50">Actualiser</button>
                <a href={`${endpoint}?pdf=1`} target="_blank" rel="noopener noreferrer" className="rounded-lg bg-blue-600 hover:bg-blue-700 px-4 py-2 text-sm text-white">PDF de toutes les classes</a>
            </div>
        </div>

        <input type="search" aria-label="Rechercher dans les fiches des conducteurs" placeholder="Candidat, classe, conducteur, référence…" className="w-full rounded-xl border border-slate-300 p-3 text-sm" value={search} onChange={e => setSearch(e.target.value)}/>

        <div className="flex flex-wrap items-end gap-3">
            <label className="space-y-1 text-xs font-semibold text-slate-600 flex-1 min-w-[150px]">
                <span>Classe</span>
                <DashboardFilter value={classe} onChange={e => setClasse(e.target.value)} className="w-full">
                    <option value="">Toutes</option>
                    {classes.map(option => <option key={option} value={option}>{option}</option>)}
                </DashboardFilter>
            </label>
            <label className="space-y-1 text-xs font-semibold text-slate-600 flex-1 min-w-[150px]">
                <span>Sacrement</span>
                <DashboardFilter value={sacrement} onChange={e => setSacrement(e.target.value)} className="w-full">
                    <option value="">Tous</option>
                    {types.map(option => <option key={option} value={option}>{option}</option>)}
                </DashboardFilter>
            </label>
            <label className="space-y-1 text-xs font-semibold text-slate-600 flex-1 min-w-[150px]">
                <span>État</span>
                <DashboardFilter value={statut} onChange={e => setStatut(e.target.value)} className="w-full">
                    <option value="">Tous</option>
                    {statuts.map(option => <option key={option} value={option}>{option}</option>)}
                </DashboardFilter>
            </label>
            <button className="rounded-lg border px-3 py-2 text-sm whitespace-nowrap" onClick={() => { setSearch(''); setClasse(''); setSacrement(''); setStatut(''); }}>Réinitialiser</button>
        </div>

        {error && <p role="alert" className="rounded-lg bg-red-50 p-3 text-red-800">{error}</p>}
        {busy ? <p role="status">Chargement des fiches…</p> : (
            <>
                <p className="text-sm text-slate-600">{filtered.length} demande(s) affichée(s) sur {rows.length} · Le PDF comprend toutes les classes.</p>
                <div className="overflow-x-auto rounded-xl border border-slate-200">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50">
                            <tr>
                                {['Référence','Candidat','Contact','Classe','Conducteur','Sacrement','Date souhaitée','État'].map(label => <th key={label} className="p-3 font-semibold">{label}</th>)}
                            </tr>
                        </thead>
                        <tbody>
                            {filtered.map(row => (
                                <tr key={row.id} className="border-t border-slate-100 hover:bg-slate-50">
                                    {['reference','candidat','contact','classe','conducteur','type','date','statut'].map(key => (
                                        <td key={key} className={`p-3 ${key === 'classe' ? 'font-semibold text-emerald-800' : ''}`}>
                                            {row[key] || '—'}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                            {!filtered.length && (
                                <tr>
                                    <td colSpan={8} className="p-8 text-center text-slate-500">
                                        {search ? 'Aucune fiche ne correspond à cette recherche.' : 'Aucune fiche transmise pour le moment.'}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                    {pagination.last_page > 1 && (
                        <div className="flex items-center justify-between mt-4 text-sm text-slate-600">
                            <span>Page {pagination.current_page} sur {pagination.last_page} — {pagination.total} au total</span>
                            <div className="flex gap-2">
                                <button
                                    disabled={busy || pagination.current_page === 1}
                                    onClick={() => setPagination(p => ({ ...p, current_page: p.current_page - 1 }))}
                                    className="rounded-lg border px-3 py-1 disabled:opacity-50"
                                >
                                    Précédente
                                </button>
                                <button
                                    disabled={busy || pagination.current_page === pagination.last_page}
                                    onClick={() => setPagination(p => ({ ...p, current_page: p.current_page + 1 }))}
                                    className="rounded-lg border px-3 py-1 disabled:opacity-50"
                                >
                                    Suivante
                                </button>
                            </div>
                        </div>
                    )}
            </>
        )}
    </section>;
}
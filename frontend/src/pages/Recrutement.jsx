import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { Plus, Save, UserCheck } from 'lucide-react';

const CONTRACTS = { contrat_enseignant: 'Enseignant', contrat_administratif: 'Administratif', vacation: 'Vacation' };
const STATUS_LABEL = { received: 'Reçue', shortlisted: 'Présélectionnée', interview: 'Entretien', rejected: 'Refusée', hired: 'Embauché' };
const HIRE_ROLES = { teacher: 'Enseignant', hr_manager: 'Responsable RH', accountant: 'Comptable', academic_manager: 'Chef d\'UFR' };

const inputClass = 'w-full px-3 py-2 rounded-xl border border-slate-200 text-sm bg-white';

const Recrutement = () => {
    const [offers, setOffers] = useState([]);
    const [ufrs, setUfrs] = useState([]);
    const [selectedId, setSelectedId] = useState(null);
    const [newOffer, setNewOffer] = useState({ title: '', contract_type: 'contrat_enseignant', ufr_id: '', location: '', deadline: '', description: '' });

    const load = useCallback(async () => {
        try {
            const [o, u] = await Promise.all([api.get('/recruitment/offers'), api.get('/ufrs')]);
            setOffers(o.data.data);
            setUfrs(u.data.data || u.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, []);

    // Chargement initial : les données arrivent après un await, pas de cascade de rendu
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const create = async (e) => {
        e.preventDefault();
        try {
            await api.post('/recruitment/offers', { ...newOffer, ufr_id: newOffer.ufr_id || null, deadline: newOffer.deadline || null });
            toast.success('Offre créée en brouillon');
            setNewOffer({ title: '', contract_type: 'contrat_enseignant', ufr_id: '', location: '', deadline: '', description: '' });
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Création impossible');
        }
    };

    return (
        <div className="max-w-6xl mx-auto space-y-6 animate-fade-in pb-20">
            <form onSubmit={create} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 grid sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                <input required placeholder="Intitulé du poste" value={newOffer.title} onChange={(e) => setNewOffer({ ...newOffer, title: e.target.value })} className={inputClass} />
                <select value={newOffer.contract_type} onChange={(e) => setNewOffer({ ...newOffer, contract_type: e.target.value })} className={inputClass}>
                    {Object.entries(CONTRACTS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </select>
                <select value={newOffer.ufr_id} onChange={(e) => setNewOffer({ ...newOffer, ufr_id: e.target.value })} className={inputClass}>
                    <option value="">Hors UFR</option>
                    {ufrs.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                </select>
                <input type="date" value={newOffer.deadline} onChange={(e) => setNewOffer({ ...newOffer, deadline: e.target.value })} className={inputClass} />
                <textarea placeholder="Description du poste" value={newOffer.description} onChange={(e) => setNewOffer({ ...newOffer, description: e.target.value })} className={`${inputClass} lg:col-span-3`} rows={2} />
                <button type="submit" className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700">
                    <Plus size={16} /> Créer le brouillon
                </button>
            </form>

            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th className="px-5 py-3">Poste</th>
                            <th className="px-5 py-3">Type</th>
                            <th className="px-5 py-3">Statut</th>
                            <th className="px-5 py-3">Candidatures</th>
                            <th className="px-5 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {offers.map((o) => (
                            <tr key={o.id} className={selectedId === o.id ? 'bg-teal-50/50' : ''}>
                                <td className="px-5 py-3 font-semibold text-slate-800">{o.title}<span className="block text-xs text-slate-400">{o.ufr || 'Hors UFR'}</span></td>
                                <td className="px-5 py-3">{CONTRACTS[o.contract_type]}</td>
                                <td className="px-5 py-3"><StatusControl offer={o} onChanged={load} /></td>
                                <td className="px-5 py-3">{o.applications}</td>
                                <td className="px-5 py-3 text-right">
                                    <button type="button" onClick={() => setSelectedId(selectedId === o.id ? null : o.id)} className="px-3 py-1.5 rounded-lg border border-teal-200 text-teal-700 text-xs font-bold hover:bg-teal-50">
                                        {selectedId === o.id ? 'Fermer' : 'Candidatures'}
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {selectedId && <OfferDetail offerId={selectedId} ufrs={ufrs} />}
        </div>
    );
};

const StatusControl = ({ offer, onChanged }) => {
    const change = async (status) => {
        try {
            await api.put(`/recruitment/offers/${offer.id}`, { status });
            onChanged();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Changement impossible');
        }
    };
    return (
        <select value={offer.status} onChange={(e) => change(e.target.value)} className="px-2 py-1 rounded-lg border border-slate-200 text-xs font-semibold">
            <option value="draft">Brouillon</option>
            <option value="open">Ouverte</option>
            <option value="closed">Clôturée</option>
        </select>
    );
};

const OfferDetail = ({ offerId, ufrs }) => {
    const [data, setData] = useState(null);
    const [criteria, setCriteria] = useState([{ label: '', weight: 1 }]);
    const [notes, setNotes] = useState({});

    const load = useCallback(async () => {
        try {
            const res = await api.get(`/recruitment/offers/${offerId}/applications`);
            setData(res.data);
            setCriteria(res.data.criteria.length ? res.data.criteria.map((c) => ({ label: c.label, weight: c.weight })) : [{ label: '', weight: 1 }]);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, [offerId]);

    // Chargement initial : les données arrivent après un await, pas de cascade de rendu
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const saveCriteria = async () => {
        try {
            await api.put(`/recruitment/offers/${offerId}/criteria`, { criteria: criteria.filter((c) => c.label.trim()) });
            toast.success('Grille enregistrée');
            load();
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Enregistrement impossible'));
        }
    };

    const saveScores = async (applicationId) => {
        const rows = data.criteria
            .filter((c) => notes[`${applicationId}-${c.id}`] !== undefined && notes[`${applicationId}-${c.id}`] !== '')
            .map((c) => ({ criterion_id: c.id, score: Number(notes[`${applicationId}-${c.id}`]) }));
        if (!rows.length) return;
        try {
            await api.put(`/recruitment/applications/${applicationId}/scores`, { scores: rows });
            toast.success('Évaluation enregistrée');
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Enregistrement impossible');
        }
    };

    // Le CV est protégé par authentification : on le télécharge avec le jeton, puis on l'ouvre
    const downloadCv = async (application) => {
        try {
            const res = await api.get(`/recruitment/applications/${application.id}/cv`, { responseType: 'blob' });
            const url = URL.createObjectURL(res.data);
            const link = document.createElement('a');
            link.href = url;
            link.download = `CV-${application.reference}`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 10000);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Téléchargement impossible');
        }
    };

    const setStatus = async (applicationId, status) => {
        try {
            await api.patch(`/recruitment/applications/${applicationId}/status`, { status });
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Changement impossible');
        }
    };

    const hire = async (applicationId) => {
        const role = window.prompt('Rôle du collaborateur (teacher, hr_manager, accountant, academic_manager) :', 'teacher');
        if (!role) return;
        let ufrId = null;
        if (role === 'teacher') {
            ufrId = Number(window.prompt(`Identifiant de l'UFR (${ufrs.map((u) => `${u.id}=${u.name}`).join(', ')}) :`, String(ufrs[0]?.id || '')));
            if (!ufrId) return;
        }
        try {
            const res = await api.post(`/recruitment/applications/${applicationId}/hire`, { role, ufr_id: ufrId });
            toast.success(res.data.message);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Embauche impossible');
        }
    };

    if (!data) return <p className="text-sm text-slate-400">Chargement…</p>;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-6">
            <div>
                <h3 className="font-black text-slate-800">Grille d'évaluation</h3>
                <p className="text-xs text-slate-500">Chaque critère est noté de 0 à 5 par chaque évaluateur. Le poids pondère la note finale.</p>
                <div className="mt-3 space-y-2">
                    {criteria.map((c, i) => (
                        <div key={i} className="flex gap-2">
                            <input value={c.label} onChange={(e) => setCriteria(criteria.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)))} placeholder="Critère (ex. Expérience)" className={`${inputClass} flex-1`} />
                            <input type="number" min="1" max="5" value={c.weight} onChange={(e) => setCriteria(criteria.map((x, j) => (j === i ? { ...x, weight: Number(e.target.value) } : x)))} className={`${inputClass} w-20`} />
                        </div>
                    ))}
                </div>
                <div className="mt-3 flex gap-2">
                    <button type="button" onClick={() => setCriteria([...criteria, { label: '', weight: 1 }])} className="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-bold">+ Critère</button>
                    <button type="button" onClick={saveCriteria} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-teal-600 text-white text-xs font-bold"><Save size={13} /> Enregistrer la grille</button>
                </div>
            </div>

            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Candidat</th>
                            <th className="px-4 py-3">Note /100</th>
                            <th className="px-4 py-3">Mes notes (0–5)</th>
                            <th className="px-4 py-3">Décision</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 align-top">
                        {data.data.map((a) => (
                            <tr key={a.id}>
                                <td className="px-4 py-3">
                                    <p className="font-semibold text-slate-800">{a.full_name}</p>
                                    <p className="text-xs text-slate-400">{a.reference} · {a.email}</p>
                                    {a.cv_link && <a href={a.cv_link} target="_blank" rel="noreferrer" className="block text-xs text-teal-600 underline">Lien CV</a>}
                                    {a.has_cv && <button type="button" onClick={() => downloadCv(a)} className="block text-xs text-teal-600 underline">Télécharger le CV</button>}
                                    {a.motivation && <p className="mt-1 text-xs text-slate-500 max-w-xs">{a.motivation}</p>}
                                </td>
                                <td className="px-4 py-3 font-black text-slate-800">{a.score ?? '—'}</td>
                                <td className="px-4 py-3">
                                    <div className="space-y-1">
                                        {data.criteria.map((c) => (
                                            <label key={c.id} className="flex items-center gap-2 text-xs">
                                                <span className="w-32 truncate text-slate-600">{c.label}</span>
                                                <input type="number" min="0" max="5" value={notes[`${a.id}-${c.id}`] ?? (a.my_scores?.[c.id]?.score ?? '')} onChange={(e) => setNotes({ ...notes, [`${a.id}-${c.id}`]: e.target.value })} className="w-16 px-2 py-1 rounded-lg border border-slate-200" />
                                            </label>
                                        ))}
                                        {data.criteria.length > 0 && <button type="button" onClick={() => saveScores(a.id)} className="mt-1 text-xs font-bold text-teal-700">Enregistrer mes notes</button>}
                                    </div>
                                </td>
                                <td className="px-4 py-3 space-y-2">
                                    <span className="inline-block px-2 py-0.5 rounded-full bg-slate-100 text-xs font-bold text-slate-600">{STATUS_LABEL[a.status]}</span>
                                    {a.status !== 'hired' && a.status !== 'rejected' && (
                                        <div className="flex flex-wrap gap-1">
                                            {a.status === 'received' && <button type="button" onClick={() => setStatus(a.id, 'shortlisted')} className="px-2 py-1 rounded-lg border text-xs font-bold">Présélectionner</button>}
                                            {['received', 'shortlisted'].includes(a.status) && <button type="button" onClick={() => setStatus(a.id, 'interview')} className="px-2 py-1 rounded-lg border text-xs font-bold">Entretien</button>}
                                            <button type="button" onClick={() => setStatus(a.id, 'rejected')} className="px-2 py-1 rounded-lg border border-red-200 text-red-600 text-xs font-bold">Refuser</button>
                                            {['shortlisted', 'interview'].includes(a.status) && <button type="button" onClick={() => hire(a.id)} className="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold"><UserCheck size={12} /> Embaucher</button>}
                                        </div>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
};

export default Recrutement;

import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import useAuthStore from '../store/authStore';
import toast from '../utils/toast';
import { hasAnyRole } from '../utils/roles';
import { StudentDossierPanel, AppointmentsQueue, FeesPanel } from './ScolaritePanels';
import { CheckCircle2, XCircle, Plus } from 'lucide-react';

const LEVELS = ['L1', 'L2', 'L3', 'M1', 'M2'];

const FINANCIAL = {
    non_renseigne: { label: 'Non renseigné', badge: 'bg-slate-50 text-slate-600 border-slate-200' },
    a_jour: { label: 'À jour', badge: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    partiel: { label: 'Paiement partiel', badge: 'bg-amber-50 text-amber-700 border-amber-200' },
    impaye: { label: 'Impayé', badge: 'bg-red-50 text-red-700 border-red-200' },
};

const REENROLL_STATUS = {
    submitted: { label: 'En attente', badge: 'bg-amber-50 text-amber-700 border-amber-200' },
    approved: { label: 'Validée', badge: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    rejected: { label: 'Refusée', badge: 'bg-red-50 text-red-700 border-red-200' },
};

const EMPTY_FORM = { name: '', email: '', phone: '', matricule: '', level: 'L1' };

const Badge = ({ className, children }) => (
    <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full border text-xs font-bold ${className}`}>{children}</span>
);

const Scolarite = () => {
    const user = useAuthStore((state) => state.user);
    const canCreate = hasAnyRole(user, ['admin', 'hr_manager']);
    const canEditFinance = hasAnyRole(user, ['admin', 'hr_manager', 'accountant']);

    const [tab, setTab] = useState('reenrollments');

    return (
        <div className="max-w-6xl mx-auto space-y-6 animate-fade-in pb-20">
            <div className="inline-flex p-1 rounded-xl bg-slate-100">
                {[['reenrollments', 'Réinscriptions'], ['students', 'Étudiants'], ['rendezvous', 'Rendez-vous'], ['frais', 'Frais']].map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setTab(key)}
                        className={`px-4 py-2 rounded-lg text-sm font-bold transition-colors ${tab === key ? 'bg-white text-teal-700 shadow-sm' : 'text-slate-500 hover:text-slate-700'}`}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {tab === 'reenrollments' && <ReenrollmentsPanel />}
            {tab === 'students' && <StudentsPanel canCreate={canCreate} canEditFinance={canEditFinance} />}
            {tab === 'rendezvous' && <AppointmentsQueue />}
            {tab === 'frais' && <FeesPanel />}
        </div>
    );
};

const StandingCell = ({ standing }) => (
    standing.in_good_standing
        ? <Badge className="bg-emerald-50 text-emerald-700 border-emerald-200">En règle</Badge>
        : <span title={standing.reasons.join(' · ')}><Badge className="bg-red-50 text-red-700 border-red-200">Non en règle ({standing.reasons.length})</Badge></span>
);

const ReenrollmentsPanel = () => {
    const [items, setItems] = useState([]);
    const [status, setStatus] = useState('submitted');
    const [loading, setLoading] = useState(true);
    const [rejecting, setRejecting] = useState(null);
    const [note, setNote] = useState('');

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const res = await api.get('/reenrollments', { params: status ? { status } : {} });
            setItems(res.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        } finally {
            setLoading(false);
        }
    }, [status]);

    useEffect(() => { load(); }, [load]);

    const review = async (id, decision, reviewNote = null) => {
        try {
            const res = await api.patch(`/reenrollments/${id}/review`, { decision, review_note: reviewNote });
            toast.success(res.data.message);
            setRejecting(null);
            setNote('');
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Action impossible');
        }
    };

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <div className="flex items-center justify-between px-6 py-4 border-b border-slate-100">
                <h2 className="font-black text-slate-800">Demandes de réinscription</h2>
                <select value={status} onChange={(e) => setStatus(e.target.value)} className="px-3 py-2 rounded-xl border border-slate-200 text-sm font-semibold">
                    <option value="submitted">En attente</option>
                    <option value="approved">Validées</option>
                    <option value="rejected">Refusées</option>
                    <option value="">Toutes</option>
                </select>
            </div>

            {loading ? (
                <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>
            ) : items.length === 0 ? (
                <p className="p-8 text-center text-sm text-slate-400">Aucune demande.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                            <tr>
                                <th className="px-5 py-3">Étudiant</th>
                                <th className="px-5 py-3">Année</th>
                                <th className="px-5 py-3">Niveau</th>
                                <th className="px-5 py-3">Dossier</th>
                                <th className="px-5 py-3">Demande</th>
                                <th className="px-5 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {items.map((r) => (
                                <tr key={r.id} className="align-top">
                                    <td className="px-5 py-3">
                                        <p className="font-semibold text-slate-800">{r.student_name}</p>
                                        <p className="font-mono text-xs text-slate-400">{r.matricule}</p>
                                    </td>
                                    <td className="px-5 py-3 text-slate-600">{r.academic_year}</td>
                                    <td className="px-5 py-3 font-semibold">{r.level}</td>
                                    <td className="px-5 py-3"><StandingCell standing={r.administrative_status} /></td>
                                    <td className="px-5 py-3">
                                        <Badge className={REENROLL_STATUS[r.status].badge}>{REENROLL_STATUS[r.status].label}</Badge>
                                        {r.review_note && <p className="mt-1 text-xs text-slate-500">{r.review_note}</p>}
                                    </td>
                                    <td className="px-5 py-3 text-right">
                                        {r.status === 'submitted' && rejecting !== r.id && (
                                            <div className="inline-flex gap-2">
                                                <button type="button" onClick={() => review(r.id, 'approve')} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">
                                                    <CheckCircle2 size={14} /> Valider
                                                </button>
                                                <button type="button" onClick={() => { setRejecting(r.id); setNote(''); }} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-red-200 text-red-600 text-xs font-bold hover:bg-red-50">
                                                    <XCircle size={14} /> Refuser
                                                </button>
                                            </div>
                                        )}
                                        {rejecting === r.id && (
                                            <div className="flex flex-col items-end gap-2">
                                                <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={2} placeholder="Motif du refus (obligatoire)" className="w-64 px-3 py-2 rounded-lg border border-slate-200 text-xs" />
                                                <div className="flex gap-2">
                                                    <button type="button" onClick={() => setRejecting(null)} className="px-3 py-1.5 text-xs font-bold text-slate-500">Annuler</button>
                                                    <button type="button" disabled={!note.trim()} onClick={() => review(r.id, 'reject', note.trim())} className="px-3 py-1.5 rounded-lg bg-red-600 text-white text-xs font-bold disabled:opacity-50">Confirmer le refus</button>
                                                </div>
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
};

const StudentsPanel = ({ canCreate, canEditFinance }) => {
    const [students, setStudents] = useState([]);
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [form, setForm] = useState(EMPTY_FORM);
    const [saving, setSaving] = useState(false);
    const [openId, setOpenId] = useState(null);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const res = await api.get('/students', { params: search ? { q: search } : {} });
            setStudents(res.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        } finally {
            setLoading(false);
        }
    }, [search]);

    useEffect(() => {
        const t = setTimeout(load, 300);
        return () => clearTimeout(t);
    }, [load]);

    const updateFinancial = async (student, financialStatus) => {
        try {
            await api.patch(`/students/${student.id}/financial-status`, { financial_status: financialStatus });
            toast.success('Situation mise à jour');
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Mise à jour impossible');
        }
    };

    const createStudent = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.post('/students', form);
            toast.success('Étudiant créé. Un e-mail d\'activation lui a été envoyé.');
            setForm(EMPTY_FORM);
            load();
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Création impossible'));
        } finally {
            setSaving(false);
        }
    };

    const inputClass = 'w-full px-3 py-2 rounded-xl border border-slate-200 text-sm';

    return (
        <div className="space-y-6">
            {canCreate && (
                <form onSubmit={createStudent} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 grid sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                    <input required placeholder="Nom complet" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={inputClass} />
                    <input required type="email" placeholder="E-mail" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputClass} />
                    <input required placeholder="Matricule" value={form.matricule} onChange={(e) => setForm({ ...form, matricule: e.target.value })} className={inputClass} />
                    <select value={form.level} onChange={(e) => setForm({ ...form, level: e.target.value })} className={inputClass}>
                        {LEVELS.map((l) => <option key={l} value={l}>{l}</option>)}
                    </select>
                    <button type="submit" disabled={saving} className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700 disabled:opacity-60">
                        <Plus size={16} /> Ajouter
                    </button>
                </form>
            )}

            {openId && (
                <div className="bg-white rounded-2xl border border-teal-100 shadow-sm p-6">
                    <div className="flex justify-between items-center mb-4">
                        <h3 className="font-black text-slate-800">Dossier de l'étudiant</h3>
                        <button type="button" onClick={() => setOpenId(null)} className="text-xs font-bold text-slate-500">Fermer</button>
                    </div>
                    <StudentDossierPanel key={openId} studentId={openId} onChanged={load} />
                </div>
            )}
            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-100">
                    <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Rechercher par nom ou matricule" className="w-full sm:w-80 px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                </div>
                {loading ? (
                    <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>
                ) : students.length === 0 ? (
                    <p className="p-8 text-center text-sm text-slate-400">Aucun étudiant.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th className="px-5 py-3">Étudiant</th>
                                    <th className="px-5 py-3">Niveau</th>
                                    <th className="px-5 py-3">Scolarité</th>
                                    <th className="px-5 py-3">Statut administratif</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {students.map((s) => (
                                    <tr key={s.id}>
                                        <td className="px-5 py-3">
                                            <button type="button" onClick={() => setOpenId(openId === s.id ? null : s.id)} className="font-semibold text-teal-700 hover:underline text-left">{s.name}</button>
                                            <p className="font-mono text-xs text-slate-400">{s.matricule}</p>
                                        </td>
                                        <td className="px-5 py-3 font-semibold">{s.level}</td>
                                        <td className="px-5 py-3">
                                            {canEditFinance ? (
                                                <select value={s.financial_status} onChange={(e) => updateFinancial(s, e.target.value)} className="px-2 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold">
                                                    {Object.entries(FINANCIAL).map(([key, v]) => <option key={key} value={key}>{v.label}</option>)}
                                                </select>
                                            ) : (
                                                <Badge className={FINANCIAL[s.financial_status]?.badge}>{s.financial_label}</Badge>
                                            )}
                                        </td>
                                        <td className="px-5 py-3"><StandingCell standing={s.administrative_status} /></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </div>
    );
};

export default Scolarite;

import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import useAuthStore from '../store/authStore';
import toast from '../utils/toast';
import { hasAnyRole } from '../utils/roles';
import { Printer, Users, LayoutGrid, Shuffle, Save } from 'lucide-react';

const EXAM_TYPES = { DS: 'DS', Examen: 'Examen', Rattrapage: 'Rattrapage', midterm: 'Partiel', final: 'Final', quiz: 'Quiz' };

const Examens = () => {
    const user = useAuthStore((state) => state.user);
    const canPlan = hasAnyRole(user, ['admin', 'academic_manager', 'hr_manager']);

    return (
        <div className="max-w-6xl mx-auto space-y-6 animate-fade-in pb-20">
            <MyInvigilations />
            {canPlan && <Planning />}
        </div>
    );
};

const MyInvigilations = () => {
    const [items, setItems] = useState(null);

    useEffect(() => {
        api.get('/exam-planning/mine')
            .then((res) => setItems(res.data.data))
            .catch(() => setItems([]));
    }, []);

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6">
            <h2 className="font-black text-slate-800">Mes surveillances</h2>
            {items === null ? (
                <p className="mt-3 text-sm text-slate-400">Chargement…</p>
            ) : items.length === 0 ? (
                <p className="mt-3 text-sm text-slate-400">Aucune surveillance affectée.</p>
            ) : (
                <ul className="mt-3 divide-y divide-slate-100">
                    {items.map((e) => (
                        <li key={e.id} className="py-3 flex flex-wrap justify-between gap-2 text-sm">
                            <span className="font-semibold text-slate-800">{e.subject} · {EXAM_TYPES[e.exam_type] || e.exam_type}</span>
                            <span className="text-slate-600">{e.date} · {e.start_time}–{e.end_time} · {e.room}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};

const Planning = () => {
    const [exams, setExams] = useState([]);
    const [loading, setLoading] = useState(true);
    const [selectedId, setSelectedId] = useState(null);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const res = await api.get('/exam-planning');
            setExams(res.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    return (
        <div className="space-y-6">
            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h2 className="font-black text-slate-800">Planification des examens</h2>
                    <span className="text-xs text-slate-400">Seuls les étudiants en règle reçoivent une place</span>
                </div>
                {loading ? (
                    <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>
                ) : exams.length === 0 ? (
                    <p className="p-8 text-center text-sm text-slate-400">Aucun examen planifié pour l'année active.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th className="px-5 py-3">Date & horaire</th>
                                    <th className="px-5 py-3">Matière</th>
                                    <th className="px-5 py-3">Salle</th>
                                    <th className="px-5 py-3">Placés / cohorte</th>
                                    <th className="px-5 py-3">Surveillants</th>
                                    <th className="px-5 py-3 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {exams.map((e) => (
                                    <tr key={e.id} className={selectedId === e.id ? 'bg-teal-50/50' : ''}>
                                        <td className="px-5 py-3 font-mono text-xs text-slate-700">{e.date}<br />{e.start_time}–{e.end_time}</td>
                                        <td className="px-5 py-3 font-semibold text-slate-800">{e.subject} <span className="text-xs text-slate-400">({e.level})</span></td>
                                        <td className="px-5 py-3 text-slate-600">{e.room}</td>
                                        <td className="px-5 py-3">{e.seated} / {e.cohort_size}</td>
                                        <td className="px-5 py-3 text-xs text-slate-600">{e.invigilators.length ? e.invigilators.join(', ') : <span className="text-amber-600 font-semibold">Aucun</span>}</td>
                                        <td className="px-5 py-3 text-right">
                                            <button type="button" onClick={() => setSelectedId(selectedId === e.id ? null : e.id)} className="px-3 py-1.5 rounded-lg border border-teal-200 text-teal-700 text-xs font-bold hover:bg-teal-50">
                                                {selectedId === e.id ? 'Fermer' : 'Gérer'}
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            {selectedId && <ExamDetail examId={selectedId} onChanged={load} />}
        </div>
    );
};

const ExamDetail = ({ examId, onChanged }) => {
    const [plan, setPlan] = useState(null);
    const [candidates, setCandidates] = useState([]);
    const [selected, setSelected] = useState([]);
    const [busy, setBusy] = useState(false);

    const load = useCallback(async () => {
        try {
            const [planRes, candRes] = await Promise.all([
                api.get(`/exam-planning/${examId}`),
                api.get('/exam-planning/candidates'),
            ]);
            setPlan(planRes.data);
            setCandidates(candRes.data.data);
            setSelected(planRes.data.invigilators.map((i) => i.id));
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, [examId]);

    useEffect(() => { load(); }, [load]);

    const generate = async () => {
        setBusy(true);
        try {
            const res = await api.post(`/exam-planning/${examId}/seats`, {});
            toast.success(`${res.data.seated} place(s) attribuée(s)`);
            await load();
            onChanged();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Génération impossible');
        } finally {
            setBusy(false);
        }
    };

    const saveInvigilators = async () => {
        setBusy(true);
        try {
            await api.put(`/exam-planning/${examId}/invigilators`, { user_ids: selected });
            toast.success('Surveillants enregistrés');
            await load();
            onChanged();
        } catch (err) {
            const conflicts = err.response?.data?.conflicts;
            toast.error(conflicts ? conflicts.join(' ') : (err.response?.data?.message || 'Enregistrement impossible'));
        } finally {
            setBusy(false);
        }
    };

    const toggle = (id) => setSelected((cur) => (cur.includes(id) ? cur.filter((x) => x !== id) : [...cur, id]));

    if (!plan) return <p className="p-6 text-sm text-slate-400">Chargement…</p>;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="font-black text-slate-800">{plan.exam.subject} · {plan.exam.date} {plan.exam.start_time}–{plan.exam.end_time}</h3>
                    <p className="text-sm text-slate-500">{plan.exam.room} · {plan.seated} étudiant(s) placé(s)</p>
                </div>
                <div className="flex gap-2">
                    <button type="button" onClick={generate} disabled={busy} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700 disabled:opacity-60">
                        <Shuffle size={15} /> Générer le plan de salle
                    </button>
                    <button type="button" onClick={() => window.print()} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-200 text-sm font-bold text-slate-700 hover:border-teal-300">
                        <Printer size={15} /> Imprimer
                    </button>
                </div>
            </div>

            <div>
                <h4 className="flex items-center gap-2 text-sm font-black text-slate-700"><LayoutGrid size={15} /> Plan de salle</h4>
                {plan.rooms.length === 0 ? (
                    <p className="mt-2 text-sm text-slate-400">Plan non généré.</p>
                ) : plan.rooms.map((room) => (
                    <div key={room.room} className="mt-3">
                        <p className="text-xs font-bold uppercase tracking-wider text-slate-500">{room.room} · capacité {room.capacity}</p>
                        <div className="mt-2 grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                            {room.seats.map((s) => (
                                <div key={s.seat} className="rounded-lg border border-slate-100 px-3 py-2 text-sm flex justify-between">
                                    <span className="font-mono text-xs text-slate-400">Place {s.seat}</span>
                                    <span className="font-semibold text-slate-700">{s.name} <span className="font-mono text-xs text-slate-400">{s.matricule}</span></span>
                                </div>
                            ))}
                        </div>
                    </div>
                ))}
            </div>

            {plan.excluded.length > 0 && (
                <div className="rounded-xl bg-red-50 border border-red-100 p-4">
                    <p className="text-sm font-black text-red-700">Étudiants sans place ({plan.excluded.length}) — non en règle</p>
                    <ul className="mt-2 space-y-1 text-xs text-red-700">
                        {plan.excluded.map((e) => (
                            <li key={e.matricule}>{e.name} ({e.matricule}) : {e.reasons.join(' · ')}</li>
                        ))}
                    </ul>
                </div>
            )}

            <div>
                <h4 className="flex items-center gap-2 text-sm font-black text-slate-700"><Users size={15} /> Surveillants</h4>
                <div className="mt-3 grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
                    {candidates.map((c) => (
                        <label key={c.id} className="flex items-center gap-2 rounded-lg border border-slate-100 px-3 py-2 text-sm cursor-pointer hover:bg-slate-50">
                            <input type="checkbox" checked={selected.includes(c.id)} onChange={() => toggle(c.id)} />
                            <span className="text-slate-700">{c.name}</span>
                        </label>
                    ))}
                </div>
                <button type="button" onClick={saveInvigilators} disabled={busy} className="mt-4 inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-teal-200 text-teal-700 text-sm font-bold hover:bg-teal-50 disabled:opacity-60">
                    <Save size={15} /> Enregistrer les surveillants
                </button>
            </div>
        </div>
    );
};

export default Examens;

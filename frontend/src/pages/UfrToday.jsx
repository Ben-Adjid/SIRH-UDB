import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import { RefreshCw, CheckCircle2, Clock, XCircle, Hourglass } from 'lucide-react';

const STATUS = {
    present: { label: 'Présent', badge: 'bg-emerald-50 text-emerald-700 border-emerald-200', icon: CheckCircle2 },
    late: { label: 'Retard', badge: 'bg-amber-50 text-amber-700 border-amber-200', icon: Clock },
    late_pending: { label: 'Non pointé (après l\'heure)', badge: 'bg-orange-50 text-orange-700 border-orange-200', icon: Hourglass },
    absent: { label: 'Absent', badge: 'bg-red-50 text-red-700 border-red-200', icon: XCircle },
    pending: { label: 'En attente', badge: 'bg-slate-50 text-slate-600 border-slate-200', icon: Hourglass },
};

const SUMMARY_CARDS = [
    { key: 'present', label: 'Présents', color: 'text-emerald-600' },
    { key: 'late', label: 'En retard', color: 'text-amber-600' },
    { key: 'absent', label: 'Absents', color: 'text-red-600' },
    { key: 'pending', label: 'En attente', color: 'text-slate-600' },
];

const REFRESH_MS = 60000;

const UfrToday = () => {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');

    const load = useCallback(async () => {
        try {
            const res = await api.get('/attendance/ufr-today');
            setData(res.data);
            setError('');
        } catch (err) {
            setError(err.response?.data?.message || 'Impossible de charger les présences du jour');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        load();
        const timer = setInterval(load, REFRESH_MS);
        return () => clearInterval(timer);
    }, [load]);

    const courses = data?.courses || [];
    const summary = data?.summary || {};

    return (
        <div className="max-w-5xl mx-auto space-y-6 animate-fade-in pb-20">
            <div className="flex items-center justify-between">
                <p className="text-sm text-slate-500">
                    {data?.date ? `Journée du ${new Date(data.date).toLocaleDateString('fr-FR')}` : ' '}
                    <span className="block text-xs text-slate-400">Actualisé automatiquement toutes les minutes</span>
                </p>
                <button
                    type="button"
                    onClick={load}
                    className="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-200 bg-white text-sm font-bold text-slate-700 hover:border-teal-300 hover:text-teal-700 transition-colors"
                >
                    <RefreshCw size={15} /> Actualiser
                </button>
            </div>

            <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
                {SUMMARY_CARDS.map(({ key, label, color }) => (
                    <div key={key} className="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                        <p className="text-xs font-bold uppercase tracking-wider text-slate-400">{label}</p>
                        <p className={`mt-2 text-3xl font-black ${color}`}>{summary[key] ?? 0}</p>
                    </div>
                ))}
            </div>

            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                {loading ? (
                    <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>
                ) : error ? (
                    <p className="p-8 text-center text-sm text-red-600">{error}</p>
                ) : courses.length === 0 ? (
                    <p className="p-8 text-center text-sm text-slate-400">Aucun cours prévu aujourd'hui pour votre UFR.</p>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                                <tr>
                                    <th className="px-5 py-3">Horaire</th>
                                    <th className="px-5 py-3">Enseignant</th>
                                    <th className="px-5 py-3">Matière</th>
                                    <th className="px-5 py-3">Salle</th>
                                    <th className="px-5 py-3">Arrivée</th>
                                    <th className="px-5 py-3">Statut</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {courses.map((c) => {
                                    const s = STATUS[c.status] || STATUS.pending;
                                    const Icon = s.icon;
                                    return (
                                        <tr key={c.schedule_id} className="hover:bg-teal-50/40">
                                            <td className="px-5 py-3 font-mono font-bold text-slate-700">{c.start_time} – {c.end_time}</td>
                                            <td className="px-5 py-3 font-semibold text-slate-800">{c.teacher_name || '—'}</td>
                                            <td className="px-5 py-3 text-slate-600">{c.subject_name || '—'}</td>
                                            <td className="px-5 py-3 text-slate-600">{c.classroom_name || '—'}</td>
                                            <td className="px-5 py-3 font-mono text-slate-600">{c.check_in_time || '—'}</td>
                                            <td className="px-5 py-3">
                                                <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-bold ${s.badge}`}>
                                                    <Icon size={13} /> {s.label}
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </div>
    );
};

export default UfrToday;

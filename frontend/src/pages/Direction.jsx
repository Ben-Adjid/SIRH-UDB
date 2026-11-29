import { createElement, useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { RefreshCw, Users, GraduationCap, TrendingDown, Trophy } from 'lucide-react';

const PERIODS = [
    { value: 7, label: '7 derniers jours' },
    { value: 30, label: '30 derniers jours' },
    { value: 90, label: '3 derniers mois' },
    { value: 365, label: 'Un an' },
];

const pct = (v) => (v === null || v === undefined ? '—' : `${v} %`);

const Bar = ({ value, tone }) => (
    <div className="h-2 w-full rounded-full bg-slate-100 overflow-hidden">
        <div className={`h-full rounded-full ${tone}`} style={{ width: `${Math.min(value ?? 0, 100)}%` }} />
    </div>
);

const KpiCard = ({ icon, label, value, hint, tone }) => (
    <div className="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
        <div className="flex items-center justify-between">
            <p className="text-xs font-bold uppercase tracking-wider text-slate-400">{label}</p>
            <span className={`w-9 h-9 rounded-xl flex items-center justify-center ${tone}`}>{createElement(icon, { size: 17 })}</span>
        </div>
        <p className="mt-3 text-3xl font-black text-slate-800">{value}</p>
        {hint && <p className="mt-1 text-xs text-slate-400">{hint}</p>}
    </div>
);

const Direction = () => {
    const [days, setDays] = useState(30);
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);

    const load = useCallback(async () => {
        setLoading(true);
        try {
            const res = await api.get('/dashboards/executive', { params: { days } });
            setData(res.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Impossible de charger le tableau de bord');
        } finally {
            setLoading(false);
        }
    }, [days]);

    useEffect(() => { load(); }, [load]);

    if (loading && !data) return <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>;
    if (!data) return null;

    const { kpis, reenrollments, financial, ufrs } = data;
    const financialTotal = Object.values(financial).reduce((a, b) => a + b, 0) || 1;

    return (
        <div className="max-w-6xl mx-auto space-y-6 animate-fade-in pb-20">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-slate-500">
                    Année {data.academic_year || '—'} · absentéisme sur {days} jours · généré à {data.generated_at}
                </p>
                <div className="flex items-center gap-2">
                    <select value={days} onChange={(e) => setDays(Number(e.target.value))} className="px-3 py-2 rounded-xl border border-slate-200 bg-white text-sm font-semibold">
                        {PERIODS.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
                    </select>
                    <button type="button" onClick={load} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-200 bg-white text-sm font-bold text-slate-700 hover:border-teal-300 hover:text-teal-700">
                        <RefreshCw size={15} /> Actualiser
                    </button>
                </div>
            </div>

            <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <KpiCard icon={GraduationCap} label="Étudiants actifs" value={kpis.students} hint={`${kpis.ufrs} UFR`} tone="bg-teal-50 text-teal-600" />
                <KpiCard icon={Users} label="Enseignants actifs" value={kpis.teachers} hint={`${kpis.attendance_records} pointages analysés`} tone="bg-cyan-50 text-cyan-600" />
                <KpiCard icon={TrendingDown} label="Taux d'absentéisme" value={pct(kpis.absenteeism_rate)} hint="Enseignants, sur la période" tone="bg-red-50 text-red-600" />
                <KpiCard icon={Trophy} label="Taux de réussite" value={pct(kpis.success_rate)} hint={`${kpis.students_with_grades} étudiants notés (moyenne ≥ 10)`} tone="bg-emerald-50 text-emerald-600" />
            </div>

            <div className="grid lg:grid-cols-2 gap-6">
                <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                    <h2 className="font-black text-slate-800">Réinscriptions · année en cours</h2>
                    <div className="mt-4 grid grid-cols-3 gap-3 text-center">
                        <div><p className="text-2xl font-black text-emerald-600">{reenrollments.approved}</p><p className="text-xs text-slate-500">Validées</p></div>
                        <div><p className="text-2xl font-black text-amber-600">{reenrollments.submitted}</p><p className="text-xs text-slate-500">En attente</p></div>
                        <div><p className="text-2xl font-black text-red-600">{reenrollments.rejected}</p><p className="text-xs text-slate-500">Refusées</p></div>
                    </div>
                </div>

                <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                    <h2 className="font-black text-slate-800">Situation de la scolarité</h2>
                    <div className="mt-4 space-y-3 text-sm">
                        {[
                            ['a_jour', 'À jour', 'bg-emerald-500'],
                            ['partiel', 'Paiement partiel', 'bg-amber-500'],
                            ['impaye', 'Impayé', 'bg-red-500'],
                            ['non_renseigne', 'Non renseigné', 'bg-slate-400'],
                        ].map(([key, label, tone]) => (
                            <div key={key}>
                                <div className="flex justify-between text-xs font-semibold text-slate-600 mb-1">
                                    <span>{label}</span><span>{financial[key]}</span>
                                </div>
                                <Bar value={(financial[key] * 100) / financialTotal} tone={tone} />
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <h2 className="px-6 pt-5 pb-3 font-black text-slate-800">Indicateurs par UFR</h2>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                            <tr>
                                <th className="px-5 py-3">UFR</th>
                                <th className="px-5 py-3 text-right">Étudiants</th>
                                <th className="px-5 py-3 text-right">Enseignants</th>
                                <th className="px-5 py-3 w-56">Absentéisme</th>
                                <th className="px-5 py-3 w-56">Réussite</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {ufrs.map((u) => (
                                <tr key={u.id}>
                                    <td className="px-5 py-3 font-semibold text-slate-800">{u.name}</td>
                                    <td className="px-5 py-3 text-right">{u.students}</td>
                                    <td className="px-5 py-3 text-right">{u.teachers}</td>
                                    <td className="px-5 py-3">
                                        <div className="flex items-center gap-3"><Bar value={u.absenteeism_rate} tone="bg-red-400" /><span className="w-14 text-right text-xs font-bold">{pct(u.absenteeism_rate)}</span></div>
                                    </td>
                                    <td className="px-5 py-3">
                                        <div className="flex items-center gap-3"><Bar value={u.success_rate} tone="bg-emerald-500" /><span className="w-14 text-right text-xs font-bold">{pct(u.success_rate)}</span></div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
};

export default Direction;

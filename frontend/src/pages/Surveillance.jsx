import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { MapPin, Clock, AlertTriangle, CheckCircle2, Users } from 'lucide-react';

const SEVERITY = {
    info: { label: 'Information', cls: 'bg-slate-100 text-slate-700' },
    warning: { label: 'Avertissement', cls: 'bg-amber-100 text-amber-800' },
    critical: { label: 'Critique', cls: 'bg-red-100 text-red-700' },
};

// Interface mobile du surveillant : pointage sur site, plan de salle, incidents
const Surveillance = () => {
    const [exams, setExams] = useState(null);

    const load = useCallback(async () => {
        try {
            const res = await api.get('/surveillance/mine');
            setExams(res.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
            setExams([]);
        }
    }, []);

    // Chargement initial : les données arrivent après un await
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const checkIn = async (exam) => {
        try {
            const res = await api.post(`/surveillance/exams/${exam.id}/check-in`);
            toast.success(res.data.message);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Pointage impossible');
        }
    };

    if (exams === null) return <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>;

    return (
        <div className="max-w-xl mx-auto space-y-4 pb-24 animate-fade-in">
            <h1 className="text-xl font-black text-slate-800">Mes surveillances</h1>
            {exams.length === 0 ? (
                <p className="text-sm text-slate-400">Aucune surveillance affectée.</p>
            ) : exams.map((exam) => (
                <div key={exam.id} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-5 space-y-4">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-wider text-teal-600">{exam.exam_type} · {exam.date}</p>
                        <h2 className="text-lg font-black text-slate-800">{exam.subject}</h2>
                        <p className="mt-1 text-sm text-slate-500 flex flex-wrap gap-3">
                            <span className="inline-flex items-center gap-1"><Clock size={14} />{exam.start_time}–{exam.end_time}</span>
                            <span className="inline-flex items-center gap-1"><MapPin size={14} />{exam.room}</span>
                            <span className="inline-flex items-center gap-1"><Users size={14} />{exam.seated} place(s)</span>
                        </p>
                    </div>

                    {exam.checked_in_at ? (
                        <p className="flex items-center gap-2 text-sm font-bold text-emerald-700"><CheckCircle2 size={16} /> Présence confirmée à {exam.checked_in_at.slice(11, 16)}</p>
                    ) : (
                        <button type="button" disabled={!exam.can_check_in} onClick={() => checkIn(exam)} className="w-full py-3 rounded-xl bg-teal-600 text-white font-bold disabled:bg-slate-200 disabled:text-slate-500">
                            {exam.can_check_in ? 'Je suis sur place' : 'Pointage ouvert 30 min avant l\'épreuve'}
                        </button>
                    )}

                    <SeatsList examId={exam.id} />
                    <IncidentForm examId={exam.id} onReported={load} />
                </div>
            ))}
        </div>
    );
};

const SeatsList = ({ examId }) => {
    const [open, setOpen] = useState(false);
    const [seats, setSeats] = useState(null);

    const toggle = async () => {
        if (!open && seats === null) {
            try {
                const res = await api.get(`/surveillance/exams/${examId}/seats`);
                setSeats(res.data.data);
            } catch (err) {
                toast.error(err.response?.data?.message || 'Plan indisponible');
                return;
            }
        }
        setOpen(!open);
    };

    return (
        <div>
            <button type="button" onClick={toggle} className="text-sm font-bold text-teal-700">{open ? 'Masquer le plan de salle' : 'Voir le plan de salle'}</button>
            {open && seats && (
                <ul className="mt-2 divide-y divide-slate-100 text-sm max-h-72 overflow-y-auto rounded-xl border border-slate-100">
                    {seats.length === 0 ? <li className="p-3 text-slate-400">Plan non généré.</li> : seats.map((s) => (
                        <li key={s.seat} className="px-3 py-2 flex justify-between"><span className="font-mono text-xs text-slate-400">Place {s.seat}</span><span className="font-semibold text-slate-700">{s.name}</span></li>
                    ))}
                </ul>
            )}
        </div>
    );
};

const IncidentForm = ({ examId, onReported }) => {
    const [severity, setSeverity] = useState('info');
    const [description, setDescription] = useState('');
    const [sending, setSending] = useState(false);

    const submit = async (e) => {
        e.preventDefault();
        setSending(true);
        try {
            await api.post(`/surveillance/exams/${examId}/incidents`, { severity, description });
            toast.success('Incident signalé');
            setDescription('');
            onReported();
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Signalement impossible'));
        } finally {
            setSending(false);
        }
    };

    return (
        <form onSubmit={submit} className="rounded-xl border border-slate-100 p-4 space-y-3">
            <p className="flex items-center gap-2 text-sm font-black text-slate-700"><AlertTriangle size={15} /> Signaler un incident</p>
            <div className="flex gap-2">
                {Object.entries(SEVERITY).map(([key, v]) => (
                    <button key={key} type="button" onClick={() => setSeverity(key)} className={`flex-1 py-2 rounded-lg text-xs font-bold border ${severity === key ? v.cls + ' border-transparent' : 'border-slate-200 text-slate-500'}`}>{v.label}</button>
                ))}
            </div>
            <textarea required minLength={5} rows={3} value={description} onChange={(e) => setDescription(e.target.value)} placeholder="Décrivez brièvement l'incident" className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
            <button type="submit" disabled={sending} className="w-full py-2.5 rounded-xl bg-slate-800 text-white text-sm font-bold disabled:opacity-60">Envoyer le signalement</button>
            {severity === 'critical' && <p className="text-xs text-red-600">Un incident critique est immédiatement notifié à l'administration et au chef d'UFR.</p>}
        </form>
    );
};

export default Surveillance;

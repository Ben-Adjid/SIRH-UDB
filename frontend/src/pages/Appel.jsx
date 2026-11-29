import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { Save, CheckCheck } from 'lucide-react';

const STATUSES = [
    { key: 'present', label: 'Présent', cls: 'bg-emerald-600 text-white' },
    { key: 'late', label: 'Retard', cls: 'bg-amber-500 text-white' },
    { key: 'absent', label: 'Absent', cls: 'bg-red-600 text-white' },
    { key: 'excused', label: 'Excusé', cls: 'bg-slate-500 text-white' },
];

const today = () => new Date().toISOString().slice(0, 10);

// Appel des étudiants par séance de cours
const Appel = () => {
    const [date, setDate] = useState(today());
    const [courses, setCourses] = useState([]);
    const [courseId, setCourseId] = useState(null);

    const loadCourses = useCallback(async () => {
        try {
            const res = await api.get('/attendance-calls/courses', { params: { date } });
            setCourses(res.data.data);
            setCourseId(null);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, [date]);

    // Chargement après changement de date
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { loadCourses(); }, [loadCourses]);

    return (
        <div className="max-w-4xl mx-auto space-y-6 animate-fade-in pb-20">
            <div className="flex flex-wrap items-end gap-4">
                <label>
                    <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Date de la séance</span>
                    <input type="date" value={date} max={today()} onChange={(e) => setDate(e.target.value)} className="px-3 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold" />
                </label>
            </div>

            {courses.length === 0 ? (
                <p className="text-sm text-slate-400">Aucun cours à appeler ce jour-là.</p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2">
                    {courses.map((c) => (
                        <button
                            key={c.id}
                            type="button"
                            onClick={() => setCourseId(c.id)}
                            className={`text-left rounded-2xl border p-4 shadow-sm transition-colors ${courseId === c.id ? 'border-teal-400 bg-teal-50' : 'border-slate-100 bg-white hover:border-teal-200'}`}
                        >
                            <p className="font-black text-slate-800">{c.subject}</p>
                            <p className="text-xs text-slate-500">{c.level} · {c.start_time}–{c.end_time} · {c.room || '—'}</p>
                        </button>
                    ))}
                </div>
            )}

            {courseId && <Roster courseId={courseId} date={date} />}
        </div>
    );
};

const Roster = ({ courseId, date }) => {
    const [data, setData] = useState(null);
    const [marks, setMarks] = useState({});
    const [saving, setSaving] = useState(false);

    const load = useCallback(async () => {
        try {
            const res = await api.get(`/attendance-calls/${courseId}`, { params: { date } });
            setData(res.data);
            setMarks(Object.fromEntries(res.data.students.map((s) => [s.student_id, s.status || 'present'])));
        } catch (err) {
            toast.error(err.response?.data?.message || 'Feuille d\'appel indisponible');
            setData(null);
        }
    }, [courseId, date]);

    // Chargement après sélection du cours
    useEffect(() => { load(); }, [load]);

    const save = async () => {
        setSaving(true);
        try {
            const records = Object.entries(marks).map(([student_id, status]) => ({ student_id: Number(student_id), status }));
            await api.put(`/attendance-calls/${courseId}`, { date, records });
            toast.success('Appel enregistré');
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Enregistrement impossible');
        } finally {
            setSaving(false);
        }
    };

    if (!data) return null;

    const counts = STATUSES.reduce((acc, s) => ({ ...acc, [s.key]: Object.values(marks).filter((v) => v === s.key).length }), {});

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="font-black text-slate-800">Feuille d'appel · {data.course.subject}</h2>
                    <p className="text-xs text-slate-500">{data.date} · {counts.present} présent(s), {counts.absent} absent(s), {counts.late} en retard</p>
                </div>
                <button type="button" onClick={() => setMarks(Object.fromEntries(data.students.map((s) => [s.student_id, 'present'])))} className="inline-flex items-center gap-1 px-3 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600">
                    <CheckCheck size={14} /> Tous présents
                </button>
            </div>
            {data.students.length === 0 ? (
                <p className="p-6 text-sm text-slate-400">Aucun étudiant dans cette cohorte.</p>
            ) : (
                <ul className="divide-y divide-slate-100">
                    {data.students.map((s) => (
                        <li key={s.student_id} className="px-6 py-3 flex flex-wrap items-center justify-between gap-3">
                            <span>
                                <span className="font-semibold text-slate-800">{s.name}</span>
                                <span className="ml-2 font-mono text-xs text-slate-400">{s.matricule}</span>
                            </span>
                            <span className="flex flex-wrap gap-1">
                                {STATUSES.map((st) => (
                                    <button
                                        key={st.key}
                                        type="button"
                                        onClick={() => setMarks({ ...marks, [s.student_id]: st.key })}
                                        className={`px-3 py-1.5 rounded-lg text-xs font-bold border ${marks[s.student_id] === st.key ? st.cls + ' border-transparent' : 'border-slate-200 text-slate-500'}`}
                                    >
                                        {st.label}
                                    </button>
                                ))}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
            {data.students.length > 0 && (
                <div className="px-6 py-4 border-t border-slate-100 flex justify-end">
                    <button type="button" onClick={save} disabled={saving} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-teal-600 text-white font-bold hover:bg-teal-700 disabled:opacity-60">
                        <Save size={16} /> Enregistrer l'appel
                    </button>
                </div>
            )}
        </div>
    );
};

export default Appel;

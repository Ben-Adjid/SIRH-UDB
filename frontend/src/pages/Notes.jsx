import { useCallback, useEffect, useMemo, useState } from 'react';
import api from '../services/api';
import useAuthStore from '../store/authStore';
import toast from '../utils/toast';
import { hasAnyRole } from '../utils/roles';
import { Save, Send } from 'lucide-react';

const PASS_MARK = 10;

const STATUS_BADGE = {
    none: { label: 'Non saisie', cls: 'bg-slate-50 text-slate-500 border-slate-200' },
    draft: { label: 'Brouillon', cls: 'bg-amber-50 text-amber-700 border-amber-200' },
    published: { label: 'Publiée', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
};

const Notes = () => {
    const user = useAuthStore((state) => state.user);
    const canPublish = hasAnyRole(user, ['admin', 'academic_manager']);

    const [subjects, setSubjects] = useState([]);
    const [subjectId, setSubjectId] = useState('');
    const [semester, setSemester] = useState('S1');
    const [students, setStudents] = useState([]);
    const [drafts, setDrafts] = useState({});
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        api.get('/grades/subjects')
            .then((res) => {
                setSubjects(res.data.data);
                if (res.data.data.length) setSubjectId(String(res.data.data[0].id));
            })
            .catch(() => toast.error('Impossible de charger vos matières'));
    }, []);

    const load = useCallback(async () => {
        if (!subjectId) return;
        setLoading(true);
        try {
            const res = await api.get('/grades', { params: { subject_id: subjectId, semester } });
            setStudents(res.data.students);
            setDrafts(Object.fromEntries(res.data.students.map((s) => [s.student_id, s.score ?? ''])));
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
            setStudents([]);
        } finally {
            setLoading(false);
        }
    }, [subjectId, semester]);

    useEffect(() => { load(); }, [load]);

    const changed = useMemo(
        () => students.filter((s) => String(drafts[s.student_id] ?? '') !== String(s.score ?? '')),
        [students, drafts]
    );

    const save = async () => {
        const grades = changed.map((s) => ({
            student_id: s.student_id,
            score: drafts[s.student_id] === '' ? null : Number(drafts[s.student_id]),
        }));
        setSaving(true);
        try {
            await api.put('/grades', { subject_id: Number(subjectId), semester, grades });
            toast.success('Notes enregistrées en brouillon');
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Enregistrement impossible');
        } finally {
            setSaving(false);
        }
    };

    const publish = async () => {
        if (!window.confirm('Publier les notes de cette matière ? Les étudiants seront notifiés et les notes ne seront plus modifiables.')) return;
        setSaving(true);
        try {
            const res = await api.post('/grades/publish', { subject_id: Number(subjectId), semester });
            toast.success(res.data.message);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Publication impossible');
        } finally {
            setSaving(false);
        }
    };

    const selectClass = 'px-3 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold';

    return (
        <div className="max-w-5xl mx-auto space-y-6 animate-fade-in pb-20">
            <div className="flex flex-wrap items-end gap-3">
                <label>
                    <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Matière</span>
                    <select value={subjectId} onChange={(e) => setSubjectId(e.target.value)} className={selectClass}>
                        {subjects.map((s) => <option key={s.id} value={s.id}>{s.name} ({s.level})</option>)}
                    </select>
                </label>
                <label>
                    <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Semestre</span>
                    <select value={semester} onChange={(e) => setSemester(e.target.value)} className={selectClass}>
                        <option value="S1">Semestre 1</option>
                        <option value="S2">Semestre 2</option>
                    </select>
                </label>
            </div>

            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                {loading ? (
                    <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>
                ) : students.length === 0 ? (
                    <p className="p-8 text-center text-sm text-slate-400">Aucun étudiant inscrit à cette matière (même niveau et même UFR).</p>
                ) : (
                    <table className="w-full text-sm">
                        <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                            <tr>
                                <th className="px-5 py-3">Étudiant</th>
                                <th className="px-5 py-3 w-40">Note /20</th>
                                <th className="px-5 py-3">Statut</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {students.map((s) => {
                                const value = drafts[s.student_id] ?? '';
                                const badge = STATUS_BADGE[s.status] || STATUS_BADGE.none;
                                const locked = s.status === 'published';
                                const below = value !== '' && Number(value) < PASS_MARK;
                                return (
                                    <tr key={s.student_id}>
                                        <td className="px-5 py-3">
                                            <p className="font-semibold text-slate-800">{s.name}</p>
                                            <p className="font-mono text-xs text-slate-400">{s.matricule}</p>
                                        </td>
                                        <td className="px-5 py-3">
                                            <input
                                                type="number"
                                                min="0"
                                                max="20"
                                                step="0.25"
                                                value={value}
                                                disabled={locked}
                                                onChange={(e) => setDrafts({ ...drafts, [s.student_id]: e.target.value })}
                                                className={`w-24 px-3 py-2 rounded-lg border text-sm font-bold disabled:bg-slate-50 ${below ? 'text-red-600 border-red-200' : 'border-slate-200'}`}
                                            />
                                        </td>
                                        <td className="px-5 py-3">
                                            <span className={`inline-flex px-2.5 py-0.5 rounded-full border text-xs font-bold ${badge.cls}`}>{badge.label}</span>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                )}
            </div>

            {students.length > 0 && (
                <div className="flex flex-wrap justify-end gap-3">
                    <button type="button" onClick={save} disabled={saving || changed.length === 0} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-teal-200 text-teal-700 font-bold hover:bg-teal-50 disabled:opacity-50">
                        <Save size={16} /> Enregistrer le brouillon {changed.length > 0 && `(${changed.length})`}
                    </button>
                    {canPublish && (
                        <button type="button" onClick={publish} disabled={saving || !students.some((s) => s.status === 'draft')} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-teal-600 text-white font-bold hover:bg-teal-700 disabled:opacity-50">
                            <Send size={16} /> Publier les notes
                        </button>
                    )}
                </div>
            )}
        </div>
    );
};

export default Notes;

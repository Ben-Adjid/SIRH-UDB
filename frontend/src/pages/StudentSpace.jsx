import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { CheckCircle2, AlertTriangle, GraduationCap, Send } from 'lucide-react';

const LEVELS = ['L1', 'L2', 'L3', 'M1', 'M2'];

const REENROLL_STATUS = {
    submitted: { label: 'En attente', badge: 'bg-amber-50 text-amber-700 border-amber-200' },
    approved: { label: 'Validée', badge: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    rejected: { label: 'Refusée', badge: 'bg-red-50 text-red-700 border-red-200' },
};

const Internships = () => {
    const [state, setState] = useState(null);

    const load = useCallback(async () => {
        try {
            const res = await api.get('/student/internships');
            setState(res.data);
        } catch {
            setState({ in_good_standing: false, data: [] });
        }
    }, []);

    // Chargement initial : les données arrivent après un await
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const apply = async (offer) => {
        try {
            const res = await api.post(`/student/internships/${offer.id}/apply`, {});
            toast.success(res.data.message);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Candidature impossible');
        }
    };

    if (!state) return null;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
            <h2 className="text-lg font-black text-slate-800">Stages</h2>
            {state.data.length === 0 ? (
                <p className="mt-2 text-sm text-slate-400">Aucune offre de stage pour votre niveau.</p>
            ) : (
                <ul className="mt-3 divide-y divide-slate-100">
                    {state.data.map((o) => (
                        <li key={o.id} className="py-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                            <span>
                                <span className="font-semibold text-slate-800">{o.title}</span>
                                <span className="block text-xs text-slate-400">{o.company} · {o.duration_weeks} semaine(s){o.deadline ? ` · avant le ${o.deadline}` : ''}</span>
                            </span>
                            {o.my_status ? (
                                <span className="text-xs font-bold text-slate-600">Candidature : {o.my_status === 'submitted' ? 'envoyée' : o.my_status === 'accepted' ? 'acceptée' : 'refusée'}</span>
                            ) : (
                                <button type="button" disabled={!state.in_good_standing} onClick={() => apply(o)} className="px-3 py-1.5 rounded-lg bg-teal-600 text-white text-xs font-bold disabled:bg-slate-200 disabled:text-slate-500">
                                    {state.in_good_standing ? 'Candidater' : 'Dossier non en règle'}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};

const Convocations = () => {
    const [state, setState] = useState(null);

    useEffect(() => {
        api.get('/student/convocations')
            .then((res) => setState(res.data))
            .catch(() => setState({ in_good_standing: false, reasons: ['Impossible de charger les convocations'], data: [] }));
    }, []);

    if (!state) return null;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
            <h2 className="text-lg font-black text-slate-800">Mes convocations d'examen</h2>
            {!state.in_good_standing ? (
                <p className="mt-2 text-sm text-red-700">Convocations indisponibles tant que votre dossier n'est pas en règle.</p>
            ) : state.data.length === 0 ? (
                <p className="mt-2 text-sm text-slate-400">Aucune convocation pour le moment.</p>
            ) : (
                <ul className="mt-3 divide-y divide-slate-100">
                    {state.data.map((c) => (
                        <li key={`${c.date}-${c.subject}`} className="py-3 flex flex-wrap justify-between gap-2 text-sm">
                            <span className="font-semibold text-slate-800">{c.subject} · {c.exam_type}</span>
                            <span className="text-slate-600">{c.date} · {c.start_time}–{c.end_time} · {c.room} · place {c.seat}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};

const StudentSpace = () => {
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [level, setLevel] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const load = useCallback(async () => {
        try {
            const res = await api.get('/student/me');
            setData(res.data);
            setLevel((current) => current || res.data.student.level);
            setError('');
        } catch (err) {
            setError(err.response?.data?.message || 'Impossible de charger votre dossier');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    const handleSubmit = async (e) => {
        e.preventDefault();
        setSubmitting(true);
        try {
            const res = await api.post('/student/reenrollments', { level });
            toast.success(res.data.message);
            await load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Demande impossible');
        } finally {
            setSubmitting(false);
        }
    };

    if (loading) return <p className="p-8 text-center text-sm text-slate-400">Chargement…</p>;
    if (error) return <p className="p-8 text-center text-sm text-red-600">{error}</p>;

    const { student, reenrollments } = data;
    const standing = student.administrative_status;
    const currentYearRequest = reenrollments.find(
        (r) => r.academic_year === standing.academic_year && r.status !== 'rejected'
    );

    return (
        <div className="max-w-4xl mx-auto space-y-6 animate-fade-in pb-20">
            {/* Statut administratif */}
            <div className={`rounded-2xl border p-6 shadow-sm ${standing.in_good_standing ? 'bg-emerald-50 border-emerald-200' : 'bg-red-50 border-red-200'}`}>
                <div className="flex items-start gap-4">
                    {standing.in_good_standing
                        ? <CheckCircle2 className="text-emerald-600 shrink-0" size={28} />
                        : <AlertTriangle className="text-red-600 shrink-0" size={28} />}
                    <div>
                        <p className="text-lg font-black text-slate-800">
                            {standing.in_good_standing ? 'Vous êtes en règle' : 'Votre dossier n\'est pas en règle'}
                        </p>
                        {!standing.in_good_standing && (
                            <ul className="mt-2 list-disc pl-5 text-sm text-red-700 space-y-1">
                                {standing.reasons.map((reason) => <li key={reason}>{reason}</li>)}
                            </ul>
                        )}
                        <p className="mt-2 text-xs text-slate-500">
                            Le statut est mis à jour par la scolarité. Il conditionne l'accès aux examens.
                        </p>
                    </div>
                </div>
            </div>

            {/* Fiche */}
            <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 className="flex items-center gap-2 text-lg font-black text-slate-800"><GraduationCap size={20} className="text-teal-600" /> Ma fiche</h2>
                <dl className="mt-4 grid sm:grid-cols-2 gap-4 text-sm">
                    <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Nom</dt><dd className="font-semibold text-slate-800">{student.name}</dd></div>
                    <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Matricule</dt><dd className="font-mono font-semibold text-slate-800">{student.matricule}</dd></div>
                    <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Niveau</dt><dd className="font-semibold text-slate-800">{student.level}</dd></div>
                    <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">UFR</dt><dd className="font-semibold text-slate-800">{student.ufr_name || '—'}</dd></div>
                    <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Année académique</dt><dd className="font-semibold text-slate-800">{standing.academic_year || 'Aucune année active'}</dd></div>
                    <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Scolarité</dt><dd className="font-semibold text-slate-800">{student.financial_label}</dd></div>
                </dl>
            </div>

            {/* Réinscription */}
            <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 className="text-lg font-black text-slate-800">Réinscription</h2>
                {currentYearRequest ? (
                    <p className="mt-2 text-sm text-slate-600">
                        Votre demande pour {standing.academic_year} est
                        <span className={`ml-2 inline-flex px-2.5 py-0.5 rounded-full border text-xs font-bold ${REENROLL_STATUS[currentYearRequest.status].badge}`}>
                            {REENROLL_STATUS[currentYearRequest.status].label}
                        </span>
                        {currentYearRequest.review_note && <span className="block mt-2 text-red-700">Motif : {currentYearRequest.review_note}</span>}
                    </p>
                ) : standing.academic_year ? (
                    <form onSubmit={handleSubmit} className="mt-4 flex flex-wrap items-end gap-3">
                        <label className="block">
                            <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Niveau visé</span>
                            <select value={level} onChange={(e) => setLevel(e.target.value)} className="px-3 py-2.5 rounded-xl border border-slate-200 bg-white text-sm font-semibold">
                                {LEVELS.map((l) => <option key={l} value={l}>{l}</option>)}
                            </select>
                        </label>
                        <button type="submit" disabled={submitting} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-teal-600 text-white font-bold hover:bg-teal-700 disabled:opacity-60 transition-colors">
                            <Send size={16} /> Demander ma réinscription
                        </button>
                    </form>
                ) : (
                    <p className="mt-2 text-sm text-slate-500">Les réinscriptions ne sont pas ouvertes pour le moment.</p>
                )}
            </div>

            <Convocations />

            <Internships />

            {/* Notes publiées */}
            <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 className="text-lg font-black text-slate-800">Mes notes {data.grades?.academic_year && <span className="text-sm font-semibold text-slate-400">· {data.grades.academic_year}</span>}</h2>
                {data.grades?.overall === null || data.grades?.overall === undefined ? (
                    <p className="mt-2 text-sm text-slate-400">Aucune note publiée pour le moment.</p>
                ) : (
                    <>
                        <p className="mt-2 text-sm text-slate-600">
                            Moyenne générale : <span className={`font-black ${data.grades.overall >= data.grades.pass_mark ? 'text-emerald-600' : 'text-red-600'}`}>{data.grades.overall} / 20</span>
                        </p>
                        {['S1', 'S2'].map((sem) => {
                            const block = data.grades.semesters[sem];
                            if (!block || block.subjects.length === 0) return null;
                            return (
                                <div key={sem} className="mt-5">
                                    <p className="text-xs font-bold uppercase tracking-wider text-slate-500">Semestre {sem === 'S1' ? 1 : 2} · moyenne {block.average ?? '—'}</p>
                                    <ul className="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-100">
                                        {block.subjects.map((s) => (
                                            <li key={`${sem}-${s.subject}`} className="px-4 py-2.5 flex items-center justify-between text-sm">
                                                <span className="text-slate-700">{s.subject} <span className="text-xs text-slate-400">({s.credits} cr.)</span></span>
                                                <span className={`font-black ${s.score >= data.grades.pass_mark ? 'text-emerald-600' : 'text-red-600'}`}>{s.score} / 20</span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            );
                        })}
                    </>
                )}
            </div>

            {/* Historique */}
            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <h2 className="px-6 pt-5 pb-3 text-lg font-black text-slate-800">Historique des demandes</h2>
                {reenrollments.length === 0 ? (
                    <p className="px-6 pb-6 text-sm text-slate-400">Aucune demande pour le moment.</p>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {reenrollments.map((r) => (
                            <li key={r.id} className="px-6 py-3 flex items-center justify-between text-sm">
                                <span className="text-slate-700">{r.academic_year} · {r.level}</span>
                                <span className={`px-2.5 py-0.5 rounded-full border text-xs font-bold ${REENROLL_STATUS[r.status].badge}`}>
                                    {REENROLL_STATUS[r.status].label}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
};

export default StudentSpace;

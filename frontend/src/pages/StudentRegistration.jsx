import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { FileText, CalendarClock, Wallet, Upload, CheckCircle2, AlertTriangle, Clock } from 'lucide-react';

const DOC_STATUS = {
    submitted: { label: 'En cours de vérification', cls: 'bg-amber-50 text-amber-700 border-amber-200', icon: Clock },
    validated: { label: 'Validée', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200', icon: CheckCircle2 },
    rejected: { label: 'À reprendre', cls: 'bg-red-50 text-red-700 border-red-200', icon: AlertTriangle },
};

const APPOINTMENT_STATUS = {
    requested: 'Demandé',
    scheduled: 'Fixé',
    done: 'Honoré',
    cancelled: 'Annulé',
};

const PURPOSES = {
    reenrollment: 'Inscription / réinscription',
    payment: 'Régularisation de paiement',
    other: 'Autre',
};

const money = (value) => (value === null || value === undefined ? '—' : `${Number(value).toLocaleString('fr-FR')} FCFA`);

// Section « Mon dossier » : pièces à déposer, paiements au guichet et rendez-vous
export default function StudentRegistration() {
    const [dossier, setDossier] = useState(null);
    const [payments, setPayments] = useState(null);
    const [appointments, setAppointments] = useState([]);
    const [error, setError] = useState(false);
    const [uploading, setUploading] = useState(null);
    const [appointmentForm, setAppointmentForm] = useState({ purpose: 'reenrollment', requested_date: '', note: '' });
    const [sending, setSending] = useState(false);

    const load = useCallback(async () => {
        try {
            const [d, a] = await Promise.all([api.get('/student/dossier'), api.get('/student/appointments')]);
            setDossier(d.data.dossier);
            setPayments(d.data.payments);
            setAppointments(a.data.data);
            setError(false);
        } catch {
            setError(true);
        }
    }, []);

    // Chargement initial : les données arrivent après un await
    useEffect(() => { load(); }, [load]);

    const upload = async (type, file) => {
        if (!file) return;
        setUploading(type);
        const data = new FormData();
        data.append('type', type);
        data.append('file', file);
        try {
            const res = await api.post('/student/dossier/documents', data, { headers: { 'Content-Type': 'multipart/form-data' } });
            toast.success(res.data.message);
            load();
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Dépôt impossible'));
        } finally {
            setUploading(null);
        }
    };

    const requestAppointment = async (e) => {
        e.preventDefault();
        setSending(true);
        try {
            const res = await api.post('/student/appointments', appointmentForm);
            toast.success(res.data.message);
            setAppointmentForm({ purpose: 'reenrollment', requested_date: '', note: '' });
            load();
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Demande impossible'));
        } finally {
            setSending(false);
        }
    };

    if (error) {
        return (
            <div className="bg-red-50 border border-red-100 rounded-2xl p-6">
                <p className="font-black text-red-800">Mon dossier : chargement impossible</p>
                <button type="button" onClick={load} className="mt-3 px-3 py-1.5 rounded-lg bg-red-600 text-white text-xs font-bold">Réessayer</button>
            </div>
        );
    }
    if (!dossier || !payments) return null;

    const activeAppointment = appointments.find((a) => ['requested', 'scheduled'].includes(a.status));

    return (
        <div className="space-y-6">
            {/* Dossier */}
            <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 className="flex items-center gap-2 text-lg font-black text-slate-800"><FileText size={18} className="text-teal-600" /> Mon dossier d'inscription</h2>
                <p className="mt-1 text-sm text-slate-500">
                    {dossier.status.complete
                        ? 'Toutes vos pièces sont validées. La scolarité peut valider votre inscription.'
                        : 'Déposez les pièces demandées. Une pièce refusée doit être remplacée.'}
                </p>
                <ul className="mt-4 divide-y divide-slate-100">
                    {dossier.items.map((item) => {
                        const doc = item.document;
                        const badge = doc ? DOC_STATUS[doc.status] : null;
                        return (
                            <li key={item.type} className="py-3 flex flex-wrap items-center justify-between gap-3 text-sm">
                                <span>
                                    <span className="font-semibold text-slate-800">{item.label}</span>
                                    {item.required && <span className="ml-2 text-xs font-bold text-red-600">obligatoire</span>}
                                    {doc && <span className="block text-xs text-slate-400">{doc.original_name}</span>}
                                    {doc?.status === 'rejected' && doc.review_note && <span className="block text-xs text-red-700">Motif : {doc.review_note}</span>}
                                </span>
                                <span className="flex items-center gap-3">
                                    {badge ? (
                                        <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full border text-xs font-bold ${badge.cls}`}>{badge.label}</span>
                                    ) : (
                                        <span className="text-xs text-slate-400">Non déposée</span>
                                    )}
                                    {(!doc || doc.status !== 'validated') && (
                                        <label className="cursor-pointer inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-teal-200 text-teal-700 text-xs font-bold hover:bg-teal-50">
                                            <Upload size={13} /> {uploading === item.type ? 'Envoi…' : (doc ? 'Remplacer' : 'Déposer')}
                                            <input type="file" accept=".pdf,.jpg,.jpeg,.png" className="hidden" disabled={uploading !== null} onChange={(e) => upload(item.type, e.target.files[0])} />
                                        </label>
                                    )}
                                </span>
                            </li>
                        );
                    })}
                </ul>
                <p className="mt-3 text-xs text-slate-400">PDF, JPG ou PNG, 5 Mo maximum.</p>
            </div>

            {/* Paiements */}
            <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 className="flex items-center gap-2 text-lg font-black text-slate-800"><Wallet size={18} className="text-teal-600" /> Ma scolarité</h2>
                {payments.fee === null ? (
                    <p className="mt-2 text-sm text-slate-500">Les frais de scolarité de votre niveau ne sont pas encore publiés. Votre situation est indiquée par la scolarité.</p>
                ) : (
                    <dl className="mt-4 grid grid-cols-3 gap-3 text-center">
                        <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Frais</dt><dd className="font-black text-slate-800">{money(payments.fee)}</dd></div>
                        <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Payé</dt><dd className="font-black text-emerald-700">{money(payments.paid)}</dd></div>
                        <div><dt className="text-xs uppercase tracking-wider text-slate-400 font-bold">Reste à payer</dt><dd className={`font-black ${payments.balance > 0 ? 'text-red-600' : 'text-emerald-700'}`}>{money(payments.balance)}</dd></div>
                    </dl>
                )}
                {payments.history.length > 0 && (
                    <ul className="mt-4 divide-y divide-slate-100 text-sm">
                        {payments.history.map((p) => (
                            <li key={p.id} className="py-2 flex justify-between">
                                <span className="text-slate-600">{p.paid_at} · {p.method}{p.reference ? ` · réf. ${p.reference}` : ''}</span>
                                <span className="font-semibold text-slate-800">{money(p.amount)}</span>
                            </li>
                        ))}
                    </ul>
                )}
                <p className="mt-3 text-xs text-slate-400">Les paiements se règlent au guichet de la scolarité, sur rendez-vous.</p>
            </div>

            {/* Rendez-vous */}
            <div className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm">
                <h2 className="flex items-center gap-2 text-lg font-black text-slate-800"><CalendarClock size={18} className="text-teal-600" /> Rendez-vous à la scolarité</h2>
                {activeAppointment ? (
                    <p className="mt-2 text-sm text-slate-700">
                        {activeAppointment.status === 'scheduled'
                            ? <>Votre rendez-vous est fixé le <span className="font-bold">{activeAppointment.slot_at}</span>. Apportez vos pièces originales et votre paiement.</>
                            : <>Votre demande de rendez-vous ({activeAppointment.requested_date}) est en attente de confirmation par la scolarité.</>}
                    </p>
                ) : (
                    <form onSubmit={requestAppointment} className="mt-4 grid sm:grid-cols-3 gap-3 items-end">
                        <label className="block text-sm">
                            <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Motif</span>
                            <select value={appointmentForm.purpose} onChange={(e) => setAppointmentForm({ ...appointmentForm, purpose: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm bg-white">
                                {Object.entries(PURPOSES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </select>
                        </label>
                        <label className="block text-sm">
                            <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Date souhaitée</span>
                            <input required type="date" min={new Date().toISOString().slice(0, 10)} value={appointmentForm.requested_date} onChange={(e) => setAppointmentForm({ ...appointmentForm, requested_date: e.target.value })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                        </label>
                        <button type="submit" disabled={sending} className="px-4 py-2.5 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700 disabled:opacity-60">Demander un rendez-vous</button>
                    </form>
                )}
                {appointments.length > 0 && (
                    <ul className="mt-4 divide-y divide-slate-100 text-sm">
                        {appointments.map((a) => (
                            <li key={a.id} className="py-2 flex justify-between">
                                <span className="text-slate-600">{a.requested_date} · {PURPOSES[a.purpose] || a.purpose}</span>
                                <span className="font-semibold text-slate-700">{APPOINTMENT_STATUS[a.status] || a.status}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}

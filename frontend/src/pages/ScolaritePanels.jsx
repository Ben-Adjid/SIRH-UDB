import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { CheckCircle2, XCircle, Eye, Wallet, Save } from 'lucide-react';

const METHODS = { cash: 'Espèces', bank_transfer: 'Virement', mobile_money: 'Mobile money', check: 'Chèque' };
const LEVELS = ['L1', 'L2', 'L3', 'M1', 'M2'];
const APPOINTMENT_STATUS = { requested: 'Demandé', scheduled: 'Fixé', done: 'Honoré', cancelled: 'Annulé' };
const PURPOSES = { reenrollment: 'Inscription / réinscription', payment: 'Régularisation de paiement', other: 'Autre' };
const money = (v) => (v === null || v === undefined ? '—' : `${Number(v).toLocaleString('fr-FR')} FCFA`);
const errorText = (err, fallback) => {
    const errors = err.response?.data?.errors;
    return errors ? Object.values(errors)[0][0] : (err.response?.data?.message || fallback);
};

// Ouvre un document protégé (authentifié) dans un nouvel onglet
async function openProtected(url, fileName) {
    const res = await api.get(url, { responseType: 'blob' });
    const objectUrl = URL.createObjectURL(res.data);
    window.open(objectUrl, '_blank', 'noopener');
    setTimeout(() => URL.revokeObjectURL(objectUrl), 60000);
    return fileName;
}

// Dossier d'un étudiant : pièces à vérifier, paiements au guichet, rendez-vous
export function StudentDossierPanel({ studentId, onChanged }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState(false);
    const [note, setNote] = useState({});
    const [payment, setPayment] = useState({ amount: '', method: 'cash', reference: '', paid_at: new Date().toISOString().slice(0, 10), note: '' });
    const [saving, setSaving] = useState(false);

    const load = useCallback(async () => {
        try {
            const res = await api.get(`/students/${studentId}/dossier`);
            setData(res.data);
            setError(false);
        } catch {
            setError(true);
        }
    }, [studentId]);

    // Chargement initial : les données arrivent après un await
    useEffect(() => { load(); }, [load]);

    const review = async (doc, decision) => {
        if (decision === 'reject' && !(note[doc.document.id] || '').trim()) {
            toast.error('Indiquez le motif du refus');
            return;
        }
        try {
            await api.patch(`/student-documents/${doc.document.id}/review`, { decision, note: note[doc.document.id] || null });
            toast.success(decision === 'validate' ? 'Pièce validée' : 'Pièce refusée');
            load();
            onChanged?.();
        } catch (err) {
            toast.error(errorText(err, 'Action impossible'));
        }
    };

    const recordPayment = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.post(`/students/${studentId}/payments`, payment);
            toast.success('Paiement enregistré');
            setPayment({ ...payment, amount: '', reference: '', note: '' });
            load();
            onChanged?.();
        } catch (err) {
            toast.error(errorText(err, 'Enregistrement impossible'));
        } finally {
            setSaving(false);
        }
    };

    if (error) return <p className="p-6 text-sm text-red-700">Dossier indisponible. <button type="button" onClick={load} className="font-bold underline">Réessayer</button></p>;
    if (!data) return <p className="p-6 text-sm text-slate-400">Chargement du dossier…</p>;

    const inputClass = 'w-full px-3 py-2 rounded-xl border border-slate-200 text-sm bg-white';

    return (
        <div className="space-y-6">
            <div>
                <h4 className="text-sm font-black text-slate-700">Pièces du dossier</h4>
                <ul className="mt-2 divide-y divide-slate-100">
                    {data.dossier.items.map((item) => (
                        <li key={item.type} className="py-3 text-sm space-y-2">
                            <div className="flex flex-wrap justify-between gap-2">
                                <span className="font-semibold text-slate-800">{item.label}{item.required && <span className="ml-2 text-xs font-bold text-red-600">obligatoire</span>}</span>
                                {item.document ? (
                                    <span className="text-xs font-bold text-slate-600">{item.document.status === 'validated' ? 'Validée' : item.document.status === 'rejected' ? 'Refusée' : 'À vérifier'}</span>
                                ) : <span className="text-xs text-slate-400">Non déposée</span>}
                            </div>
                            {item.document && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <button type="button" onClick={() => openProtected(`/student-documents/${item.document.id}/file`, item.document.original_name).catch(() => toast.error('Fichier introuvable'))} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 text-xs font-bold text-slate-600"><Eye size={13} /> Voir</button>
                                    {item.document.status !== 'validated' && (
                                        <button type="button" onClick={() => review(item, 'validate')} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold"><CheckCircle2 size={13} /> Valider</button>
                                    )}
                                    {item.document.status !== 'rejected' && (
                                        <>
                                            <input value={note[item.document.id] || ''} onChange={(e) => setNote({ ...note, [item.document.id]: e.target.value })} placeholder="Motif si refus" className="px-2 py-1 rounded-lg border border-slate-200 text-xs w-44" />
                                            <button type="button" onClick={() => review(item, 'reject')} className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-red-200 text-red-600 text-xs font-bold"><XCircle size={13} /> Refuser</button>
                                        </>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
                <p className="mt-2 text-xs text-slate-500">{data.dossier.status.complete ? 'Dossier complet : la réinscription peut être validée.' : 'Dossier incomplet : la validation est bloquée.'}</p>
            </div>

            <div>
                <h4 className="flex items-center gap-2 text-sm font-black text-slate-700"><Wallet size={15} /> Paiements au guichet</h4>
                <p className="mt-1 text-sm text-slate-600">
                    Frais {money(data.payments.fee)} · payé {money(data.payments.paid)} · reste {money(data.payments.balance)}
                    {data.payments.fee === null && <span className="block text-xs text-slate-400">Frais non configurés pour ce niveau : situation saisie manuellement.</span>}
                </p>
                <form onSubmit={recordPayment} className="mt-3 grid sm:grid-cols-5 gap-2 items-end">
                    <input required type="number" min="1" step="1" placeholder="Montant (FCFA)" value={payment.amount} onChange={(e) => setPayment({ ...payment, amount: e.target.value })} className={inputClass} />
                    <select value={payment.method} onChange={(e) => setPayment({ ...payment, method: e.target.value })} className={inputClass}>
                        {Object.entries(METHODS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                    </select>
                    <input placeholder="Référence" value={payment.reference} onChange={(e) => setPayment({ ...payment, reference: e.target.value })} className={inputClass} />
                    <input required type="date" value={payment.paid_at} onChange={(e) => setPayment({ ...payment, paid_at: e.target.value })} className={inputClass} />
                    <button type="submit" disabled={saving} className="px-3 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold disabled:opacity-60">Encaisser</button>
                </form>
                {data.payments.history.length > 0 && (
                    <ul className="mt-3 divide-y divide-slate-100 text-xs">
                        {data.payments.history.map((p) => <li key={p.id} className="py-1.5 flex justify-between"><span>{p.paid_at} · {p.method}{p.reference ? ` · ${p.reference}` : ''}</span><span className="font-bold">{money(p.amount)}</span></li>)}
                    </ul>
                )}
            </div>

            <div>
                <h4 className="text-sm font-black text-slate-700">Rendez-vous</h4>
                {data.appointments.length === 0 ? <p className="mt-1 text-xs text-slate-400">Aucun rendez-vous.</p> : (
                    <ul className="mt-2 text-xs divide-y divide-slate-100">
                        {data.appointments.map((a) => <li key={a.id} className="py-1.5 flex justify-between"><span>{a.requested_date} · {PURPOSES[a.purpose] || a.purpose}{a.slot_at ? ` · fixé ${a.slot_at}` : ''}</span><span className="font-bold">{APPOINTMENT_STATUS[a.status]}</span></li>)}
                    </ul>
                )}
            </div>
        </div>
    );
}

// File des rendez-vous : fixer un créneau, marquer honoré ou annuler
export function AppointmentsQueue() {
    const [items, setItems] = useState(null);
    const [error, setError] = useState(false);
    const [slots, setSlots] = useState({});
    const [status, setStatus] = useState('requested');

    const load = useCallback(async () => {
        try {
            const res = await api.get('/appointments', { params: status ? { status } : {} });
            setItems(res.data.data);
            setError(false);
        } catch {
            setError(true);
        }
    }, [status]);

    // Chargement après changement de filtre
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const act = async (id, body) => {
        try {
            await api.patch(`/appointments/${id}`, body);
            toast.success('Rendez-vous mis à jour');
            load();
        } catch (err) {
            toast.error(errorText(err, 'Action impossible'));
        }
    };

    if (error) return <p className="p-6 text-sm text-red-700">Rendez-vous indisponibles. <button type="button" onClick={load} className="font-bold underline">Réessayer</button></p>;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <h2 className="font-black text-slate-800">Rendez-vous des étudiants</h2>
                <select value={status} onChange={(e) => setStatus(e.target.value)} className="px-3 py-2 rounded-xl border border-slate-200 text-sm">
                    <option value="requested">À fixer</option>
                    <option value="scheduled">Fixés</option>
                    <option value="done">Honorés</option>
                    <option value="cancelled">Annulés</option>
                    <option value="">Tous</option>
                </select>
            </div>
            {!items ? <p className="p-6 text-sm text-slate-400">Chargement…</p> : items.length === 0 ? <p className="p-6 text-sm text-slate-400">Aucun rendez-vous.</p> : (
                <ul className="divide-y divide-slate-100 text-sm">
                    {items.map((a) => (
                        <li key={a.id} className="px-6 py-3 flex flex-wrap items-center justify-between gap-3">
                            <span>
                                <span className="font-semibold text-slate-800">{a.student_name}</span> <span className="font-mono text-xs text-slate-400">{a.matricule}</span>
                                <span className="block text-xs text-slate-500">souhaité le {a.requested_date} · {PURPOSES[a.purpose] || a.purpose}{a.slot_at ? ` · fixé ${a.slot_at}` : ''}</span>
                            </span>
                            <span className="flex flex-wrap items-center gap-2">
                                {a.status === 'requested' && (
                                    <>
                                        <input type="datetime-local" value={slots[a.id] || ''} onChange={(e) => setSlots({ ...slots, [a.id]: e.target.value })} className="px-2 py-1 rounded-lg border border-slate-200 text-xs" />
                                        <button type="button" disabled={!slots[a.id]} onClick={() => act(a.id, { action: 'schedule', slot_at: slots[a.id].replace('T', ' ') + ':00' })} className="px-2.5 py-1 rounded-lg bg-teal-600 text-white text-xs font-bold disabled:opacity-50">Fixer le créneau</button>
                                    </>
                                )}
                                {a.status === 'scheduled' && <button type="button" onClick={() => act(a.id, { action: 'done' })} className="px-2.5 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold">Marquer honoré</button>}
                                {['requested', 'scheduled'].includes(a.status) && <button type="button" onClick={() => act(a.id, { action: 'cancel' })} className="px-2.5 py-1 rounded-lg border border-red-200 text-red-600 text-xs font-bold">Annuler</button>}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

// Frais de scolarité par niveau
export function FeesPanel() {
    const [fees, setFees] = useState(null);
    const [error, setError] = useState(false);

    const load = useCallback(async () => {
        try {
            const res = await api.get('/finance/fees');
            setFees(res.data.fees);
            setError(false);
        } catch {
            setError(true);
        }
    }, []);

    // Chargement initial : les données arrivent après un await
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const save = async () => {
        try {
            await api.put('/finance/fees', { fees });
            toast.success('Frais enregistrés');
            load();
        } catch (err) {
            toast.error(errorText(err, 'Enregistrement impossible'));
        }
    };

    if (error) return <p className="p-6 text-sm text-red-700">Frais indisponibles. <button type="button" onClick={load} className="font-bold underline">Réessayer</button></p>;
    if (!fees) return <p className="p-6 text-sm text-slate-400">Chargement…</p>;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
            <h2 className="font-black text-slate-800">Frais de scolarité par niveau</h2>
            <p className="text-xs text-slate-500">0 = non configuré (la situation reste saisie à la main). Une fois configurés, la situation se calcule à partir des paiements.</p>
            <div className="grid grid-cols-2 sm:grid-cols-5 gap-3">
                {LEVELS.map((level) => (
                    <label key={level} className="block text-sm">
                        <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">{level} (FCFA)</span>
                        <input type="number" min="0" step="500" value={fees[level] ?? 0} onChange={(e) => setFees({ ...fees, [level]: Number(e.target.value) })} className="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm" />
                    </label>
                ))}
            </div>
            <button type="button" onClick={save} className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold"><Save size={15} /> Enregistrer les frais</button>
        </div>
    );
}

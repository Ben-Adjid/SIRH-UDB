import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { Building2, Users, UserPlus, Power, Save } from 'lucide-react';

const EMPTY_ADMIN = { name: '', email: '' };
const EMPTY_ESTABLISHMENT = { name: '', short_name: '', address: '', phone: '', support_email: '' };

const Platform = () => {
    const [overview, setOverview] = useState(null);
    const [form, setForm] = useState(EMPTY_ESTABLISHMENT);
    const [admins, setAdmins] = useState([]);
    const [newAdmin, setNewAdmin] = useState(EMPTY_ADMIN);
    const [saving, setSaving] = useState(false);
    const [windowForm, setWindowForm] = useState({ check_in_early_minutes: 15, late_threshold_minutes: 15 });

    const load = useCallback(async () => {
        try {
            const [ov, ad, win] = await Promise.all([api.get('/platform/overview'), api.get('/platform/admins'), api.get('/platform/attendance-window')]);
            setOverview(ov.data);
            setWindowForm({ check_in_early_minutes: win.data.check_in_early_minutes, late_threshold_minutes: win.data.late_threshold_minutes });
            setForm({ ...EMPTY_ESTABLISHMENT, ...ov.data.establishment });
            setAdmins(ad.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, []);

    useEffect(() => { load(); }, [load]);

    const firstError = (err, fallback) => {
        const errors = err.response?.data?.errors;
        return errors ? Object.values(errors)[0][0] : (err.response?.data?.message || fallback);
    };

    const saveWindow = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.put('/platform/attendance-window', windowForm);
            toast.success('Fenêtres de pointage mises à jour');
        } catch (err) {
            toast.error(firstError(err, 'Enregistrement impossible'));
        } finally {
            setSaving(false);
        }
    };

    const saveEstablishment = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.put('/platform/establishment', form);
            toast.success('Établissement mis à jour');
            load();
        } catch (err) {
            toast.error(firstError(err, 'Enregistrement impossible'));
        } finally {
            setSaving(false);
        }
    };

    const createAdmin = async (e) => {
        e.preventDefault();
        setSaving(true);
        try {
            const res = await api.post('/platform/admins', newAdmin);
            toast.success(res.data.message);
            setNewAdmin(EMPTY_ADMIN);
            load();
        } catch (err) {
            toast.error(firstError(err, 'Création impossible'));
        } finally {
            setSaving(false);
        }
    };

    const toggle = async (admin) => {
        try {
            const res = await api.patch(`/platform/admins/${admin.id}/toggle`);
            toast.success(res.data.message);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Action impossible');
        }
    };

    const inputClass = 'w-full px-3 py-2 rounded-xl border border-slate-200 text-sm';

    return (
        <div className="max-w-5xl mx-auto space-y-6 animate-fade-in pb-20">
            {overview && (
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    {[
                        ['Comptes', overview.users],
                        ['Étudiants actifs', overview.students_active],
                        ['Enseignants actifs', overview.teachers_active],
                        ['UFR', overview.ufrs],
                    ].map(([label, value]) => (
                        <div key={label} className="bg-white rounded-2xl border border-slate-100 p-5 shadow-sm">
                            <p className="text-xs font-bold uppercase tracking-wider text-slate-400">{label}</p>
                            <p className="mt-2 text-3xl font-black text-slate-800">{value}</p>
                        </div>
                    ))}
                </div>
            )}

            <form onSubmit={saveWindow} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
                <h2 className="font-black text-slate-800">Fenêtres de pointage</h2>
                <p className="text-xs text-slate-500">Un enseignant peut pointer à partir de X minutes avant son cours et jusqu'à la fin de celui-ci plus Y minutes. Au-delà de Y, le pointage est refusé.</p>
                <div className="grid sm:grid-cols-2 gap-3">
                    <label className="block text-sm">
                        <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Minutes avant le cours (X)</span>
                        <input type="number" min="0" max="120" value={windowForm.check_in_early_minutes} onChange={(e) => setWindowForm({ ...windowForm, check_in_early_minutes: Number(e.target.value) })} className={inputClass} />
                    </label>
                    <label className="block text-sm">
                        <span className="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Tolérance après la fin (Y)</span>
                        <input type="number" min="0" max="120" value={windowForm.late_threshold_minutes} onChange={(e) => setWindowForm({ ...windowForm, late_threshold_minutes: Number(e.target.value) })} className={inputClass} />
                    </label>
                </div>
                <button type="submit" disabled={saving} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-teal-600 text-white font-bold hover:bg-teal-700 disabled:opacity-60">
                    <Save size={16} /> Enregistrer les fenêtres
                </button>
            </form>

            <form onSubmit={saveEstablishment}className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
                <h2 className="flex items-center gap-2 font-black text-slate-800"><Building2 size={18} className="text-teal-600" /> Identité de l'établissement</h2>
                <p className="text-xs text-slate-500">Ce nom s'affiche sur l'accueil, la connexion et les documents.</p>
                <div className="grid sm:grid-cols-2 gap-3">
                    <input required placeholder="Nom complet" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={inputClass} />
                    <input required placeholder="Sigle" value={form.short_name} onChange={(e) => setForm({ ...form, short_name: e.target.value })} className={inputClass} />
                    <input placeholder="Adresse" value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} className={inputClass} />
                    <input placeholder="Téléphone" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} className={inputClass} />
                    <input type="email" placeholder="E-mail d'assistance" value={form.support_email} onChange={(e) => setForm({ ...form, support_email: e.target.value })} className={inputClass} />
                </div>
                <button type="submit" disabled={saving} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-teal-600 text-white font-bold hover:bg-teal-700 disabled:opacity-60">
                    <Save size={16} /> Enregistrer
                </button>
            </form>

            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
                <h2 className="flex items-center gap-2 font-black text-slate-800"><Users size={18} className="text-teal-600" /> Administrateurs de l'établissement</h2>
                <form onSubmit={createAdmin} className="grid sm:grid-cols-3 gap-3 items-end">
                    <input required placeholder="Nom complet" value={newAdmin.name} onChange={(e) => setNewAdmin({ ...newAdmin, name: e.target.value })} className={inputClass} />
                    <input required type="email" placeholder="E-mail" value={newAdmin.email} onChange={(e) => setNewAdmin({ ...newAdmin, email: e.target.value })} className={inputClass} />
                    <button type="submit" disabled={saving} className="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700 disabled:opacity-60">
                        <UserPlus size={16} /> Créer le compte
                    </button>
                </form>
                <ul className="divide-y divide-slate-100">
                    {admins.map((a) => (
                        <li key={a.id} className="py-3 flex items-center justify-between text-sm">
                            <span>
                                <span className="font-semibold text-slate-800">{a.name}</span>
                                <span className="ml-2 text-slate-400">{a.email}</span>
                            </span>
                            <span className="flex items-center gap-3">
                                <span className={`text-xs font-bold ${a.status === 'active' ? 'text-emerald-600' : 'text-slate-400'}`}>{a.status === 'active' ? 'Actif' : 'Désactivé'}</span>
                                <button type="button" onClick={() => toggle(a)} className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-bold text-slate-600 hover:border-teal-300">
                                    <Power size={13} /> {a.status === 'active' ? 'Désactiver' : 'Réactiver'}
                                </button>
                            </span>
                        </li>
                    ))}
                </ul>
            </div>
        </div>
    );
};

export default Platform;

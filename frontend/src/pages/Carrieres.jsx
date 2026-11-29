import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../services/api';
import useEstablishment from '../hooks/useEstablishment';
import toast from '../utils/toast';
import { Briefcase, MapPin, CalendarDays, CheckCircle2 } from 'lucide-react';

const CONTRACTS = {
    contrat_enseignant: 'Enseignant',
    contrat_administratif: 'Administratif',
    vacation: 'Vacation',
};

const EMPTY = { full_name: '', email: '', phone: '', cv_link: '', cv: null, motivation: '', consent: false };

// Page publique : offres ouvertes et candidature en ligne (sans connexion)
const Carrieres = () => {
    const establishment = useEstablishment();
    const [offers, setOffers] = useState(null);
    const [selected, setSelected] = useState(null);
    const [form, setForm] = useState(EMPTY);
    const [sending, setSending] = useState(false);
    const [reference, setReference] = useState(null);

    useEffect(() => {
        api.get('/public/job-offers')
            .then((res) => setOffers(res.data.data))
            .catch(() => setOffers([]));
    }, []);

    const submit = async (e) => {
        e.preventDefault();
        setSending(true);
        try {
            // Envoi multipart : le CV est un fichier (PDF ou Word, 5 Mo maximum)
            const data = new FormData();
            Object.entries(form).forEach(([key, value]) => {
                if (key === 'cv') {
                    if (value) data.append('cv', value);
                } else if (value !== '' && value !== null && value !== false) {
                    data.append(key, value === true ? '1' : value);
                }
            });
            const res = await api.post(`/public/job-offers/${selected.id}/applications`, data, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setReference(res.data.reference);
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Envoi impossible'));
        } finally {
            setSending(false);
        }
    };

    const inputClass = 'w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-white text-sm';

    return (
        <div className="min-h-screen bg-gradient-to-b from-teal-50 via-white to-slate-50 font-['Outfit'] text-slate-800">
            <header className="border-b border-slate-100 bg-white/80 backdrop-blur">
                <div className="max-w-5xl mx-auto px-6 h-16 flex items-center justify-between">
                    <Link to="/" className="font-black">{establishment.name}</Link>
                    <span className="text-sm font-bold text-teal-600">Carrières</span>
                </div>
            </header>

            <main className="max-w-5xl mx-auto px-6 py-12 space-y-8">
                <div>
                    <h1 className="text-3xl font-black">Rejoignez {establishment.name}</h1>
                    <p className="mt-2 text-slate-500">Consultez les offres ouvertes et déposez votre candidature en ligne.</p>
                </div>

                {offers === null ? (
                    <p className="text-sm text-slate-400">Chargement…</p>
                ) : offers.length === 0 ? (
                    <p className="text-sm text-slate-400">Aucune offre ouverte pour le moment.</p>
                ) : (
                    <div className="grid md:grid-cols-2 gap-5">
                        {offers.map((o) => (
                            <div key={o.id} className={`bg-white rounded-2xl border p-6 shadow-sm ${selected?.id === o.id ? 'border-teal-400' : 'border-slate-100'}`}>
                                <span className="inline-flex items-center gap-1 text-xs font-bold text-teal-700 bg-teal-50 px-2.5 py-1 rounded-full">
                                    <Briefcase size={12} /> {CONTRACTS[o.contract_type]}
                                </span>
                                <h2 className="mt-3 text-lg font-black">{o.title}</h2>
                                <p className="mt-1 text-xs text-slate-500 flex flex-wrap gap-3">
                                    {o.ufr && <span>{o.ufr}</span>}
                                    {o.location && <span className="inline-flex items-center gap-1"><MapPin size={12} />{o.location}</span>}
                                    {o.deadline && <span className="inline-flex items-center gap-1"><CalendarDays size={12} />Avant le {o.deadline}</span>}
                                </p>
                                {o.description && <p className="mt-3 text-sm text-slate-600 whitespace-pre-line">{o.description}</p>}
                                <button type="button" onClick={() => { setSelected(o); setReference(null); setForm(EMPTY); }} className="mt-4 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700">
                                    Postuler
                                </button>
                            </div>
                        ))}
                    </div>
                )}

                {selected && !reference && (
                    <form onSubmit={submit} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-4">
                        <h2 className="text-lg font-black">Candidature : {selected.title}</h2>
                        <div className="grid sm:grid-cols-2 gap-3">
                            <input required placeholder="Nom complet" value={form.full_name} onChange={(e) => setForm({ ...form, full_name: e.target.value })} className={inputClass} />
                            <input required type="email" placeholder="E-mail" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} className={inputClass} />
                            <input placeholder="Téléphone" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} className={inputClass} />
                            <input type="url" placeholder="Lien vers votre CV (optionnel)" value={form.cv_link} onChange={(e) => setForm({ ...form, cv_link: e.target.value })} className={inputClass} />
                            <label className="block">
                                <span className="block text-xs text-slate-500 mb-1">Ou joindre votre CV (PDF ou Word, 5 Mo max.)</span>
                                <input type="file" accept=".pdf,.doc,.docx" onChange={(e) => setForm({ ...form, cv: e.target.files[0] || null })} className="w-full text-sm" />
                            </label>
                        </div>
                        <textarea rows={4} placeholder="Lettre de motivation (optionnelle)" value={form.motivation} onChange={(e) => setForm({ ...form, motivation: e.target.value })} className={inputClass} />
                        <label className="flex items-start gap-3 text-sm text-slate-600">
                            <input type="checkbox" required checked={form.consent} onChange={(e) => setForm({ ...form, consent: e.target.checked })} className="mt-1" />
                            <span>J'accepte que mes données soient utilisées uniquement pour l'examen de ma candidature et conservées au plus 12 mois après sa clôture.</span>
                        </label>
                        <button type="submit" disabled={sending} className="px-5 py-2.5 rounded-xl bg-teal-600 text-white font-bold hover:bg-teal-700 disabled:opacity-60">
                            Envoyer ma candidature
                        </button>
                    </form>
                )}

                {reference && (
                    <div className="bg-emerald-50 border border-emerald-200 rounded-2xl p-6 flex gap-4">
                        <CheckCircle2 className="text-emerald-600 shrink-0" />
                        <div>
                            <p className="font-black text-emerald-800">Candidature enregistrée</p>
                            <p className="text-sm text-emerald-700 mt-1">Votre référence : <span className="font-mono font-bold">{reference}</span>. Conservez-la pour toute correspondance.</p>
                        </div>
                    </div>
                )}
            </main>
        </div>
    );
};

export default Carrieres;

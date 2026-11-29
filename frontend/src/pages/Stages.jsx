import { useCallback, useEffect, useState } from 'react';
import api from '../services/api';
import toast from '../utils/toast';
import { printConvention } from '../utils/print';
import { Building2, Plus } from 'lucide-react';

const LEVELS = ['', 'L1', 'L2', 'L3', 'M1', 'M2'];
const inputClass = 'w-full px-3 py-2 rounded-xl border border-slate-200 text-sm bg-white';

const Stages = () => {
    const [companies, setCompanies] = useState([]);
    const [offers, setOffers] = useState([]);
    const [selectedOffer, setSelectedOffer] = useState(null);
    const [companyForm, setCompanyForm] = useState({ name: '', sector: '', contact_name: '', contact_email: '' });
    const [offerForm, setOfferForm] = useState({ company_id: '', title: '', duration_weeks: 8, level: '', location: '', deadline: '' });

    const load = useCallback(async () => {
        try {
            const [c, o] = await Promise.all([api.get('/internships/companies'), api.get('/internships/offers')]);
            setCompanies(c.data.data);
            setOffers(o.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, []);

    // Chargement initial : les données arrivent après un await
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const addCompany = async (e) => {
        e.preventDefault();
        try {
            await api.post('/internships/companies', companyForm);
            toast.success('Entreprise ajoutée');
            setCompanyForm({ name: '', sector: '', contact_name: '', contact_email: '' });
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Ajout impossible');
        }
    };

    const addOffer = async (e) => {
        e.preventDefault();
        try {
            await api.post('/internships/offers', { ...offerForm, level: offerForm.level || null, deadline: offerForm.deadline || null });
            toast.success('Offre de stage créée (brouillon)');
            setOfferForm({ company_id: '', title: '', duration_weeks: 8, level: '', location: '', deadline: '' });
            load();
        } catch (err) {
            const errors = err.response?.data?.errors;
            toast.error(errors ? Object.values(errors)[0][0] : (err.response?.data?.message || 'Création impossible'));
        }
    };

    const setOfferStatus = async (offer, status) => {
        try {
            await api.put(`/internships/offers/${offer.id}`, { status });
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Changement impossible');
        }
    };

    return (
        <div className="max-w-6xl mx-auto space-y-6 animate-fade-in pb-20">
            <div className="grid lg:grid-cols-2 gap-6">
                <form onSubmit={addCompany} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-3">
                    <h2 className="flex items-center gap-2 font-black text-slate-800"><Building2 size={18} className="text-teal-600" /> Entreprises partenaires</h2>
                    <div className="grid sm:grid-cols-2 gap-3">
                        <input required placeholder="Nom de l'entreprise" value={companyForm.name} onChange={(e) => setCompanyForm({ ...companyForm, name: e.target.value })} className={inputClass} />
                        <input placeholder="Secteur" value={companyForm.sector} onChange={(e) => setCompanyForm({ ...companyForm, sector: e.target.value })} className={inputClass} />
                        <input placeholder="Contact" value={companyForm.contact_name} onChange={(e) => setCompanyForm({ ...companyForm, contact_name: e.target.value })} className={inputClass} />
                        <input type="email" placeholder="E-mail du contact" value={companyForm.contact_email} onChange={(e) => setCompanyForm({ ...companyForm, contact_email: e.target.value })} className={inputClass} />
                    </div>
                    <button type="submit" className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700"><Plus size={15} /> Ajouter</button>
                    <ul className="divide-y divide-slate-100 text-sm">
                        {companies.map((c) => (
                            <li key={c.id} className="py-2 flex justify-between"><span className="font-semibold text-slate-800">{c.name}</span><span className="text-xs text-slate-400">{c.offers_count} offre(s)</span></li>
                        ))}
                    </ul>
                </form>

                <form onSubmit={addOffer} className="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 space-y-3">
                    <h2 className="font-black text-slate-800">Nouvelle offre de stage</h2>
                    <div className="grid sm:grid-cols-2 gap-3">
                        <select required value={offerForm.company_id} onChange={(e) => setOfferForm({ ...offerForm, company_id: e.target.value })} className={inputClass}>
                            <option value="">Entreprise…</option>
                            {companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                        </select>
                        <input required placeholder="Intitulé du stage" value={offerForm.title} onChange={(e) => setOfferForm({ ...offerForm, title: e.target.value })} className={inputClass} />
                        <input type="number" min="1" max="52" value={offerForm.duration_weeks} onChange={(e) => setOfferForm({ ...offerForm, duration_weeks: Number(e.target.value) })} className={inputClass} placeholder="Durée (semaines)" />
                        <select value={offerForm.level} onChange={(e) => setOfferForm({ ...offerForm, level: e.target.value })} className={inputClass}>
                            {LEVELS.map((l) => <option key={l} value={l}>{l || 'Tous niveaux'}</option>)}
                        </select>
                        <input placeholder="Lieu" value={offerForm.location} onChange={(e) => setOfferForm({ ...offerForm, location: e.target.value })} className={inputClass} />
                        <input type="date" value={offerForm.deadline} onChange={(e) => setOfferForm({ ...offerForm, deadline: e.target.value })} className={inputClass} />
                    </div>
                    <button type="submit" className="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700"><Plus size={15} /> Créer le brouillon</button>
                </form>
            </div>

            <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 text-left text-xs uppercase tracking-wider text-slate-500">
                        <tr>
                            <th className="px-5 py-3">Stage</th>
                            <th className="px-5 py-3">Niveau</th>
                            <th className="px-5 py-3">Statut</th>
                            <th className="px-5 py-3">Candidatures</th>
                            <th className="px-5 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {offers.map((o) => (
                            <tr key={o.id}>
                                <td className="px-5 py-3 font-semibold text-slate-800">{o.title}<span className="block text-xs text-slate-400">{o.company} · {o.duration_weeks} sem.</span></td>
                                <td className="px-5 py-3">{o.level || 'Tous'}</td>
                                <td className="px-5 py-3">
                                    <select value={o.status} onChange={(e) => setOfferStatus(o, e.target.value)} className="px-2 py-1 rounded-lg border border-slate-200 text-xs font-semibold">
                                        <option value="draft">Brouillon</option>
                                        <option value="open">Ouverte</option>
                                        <option value="closed">Clôturée</option>
                                    </select>
                                </td>
                                <td className="px-5 py-3">{o.applications}</td>
                                <td className="px-5 py-3 text-right">
                                    <button type="button" onClick={() => setSelectedOffer(selectedOffer === o.id ? null : o.id)} className="px-3 py-1.5 rounded-lg border border-teal-200 text-teal-700 text-xs font-bold hover:bg-teal-50">
                                        {selectedOffer === o.id ? 'Fermer' : 'Candidatures'}
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {selectedOffer && <InternshipApplications offerId={selectedOffer} />}
        </div>
    );
};

const InternshipApplications = ({ offerId }) => {
    const [items, setItems] = useState(null);

    const load = useCallback(async () => {
        try {
            const res = await api.get(`/internships/offers/${offerId}/applications`);
            setItems(res.data.data);
        } catch (err) {
            toast.error(err.response?.data?.message || 'Chargement impossible');
        }
    }, [offerId]);

    // Chargement initial : les données arrivent après un await
    // eslint-disable-next-line react-hooks/set-state-in-effect
    useEffect(() => { load(); }, [load]);

    const decide = async (id, decision) => {
        try {
            await api.patch(`/internships/applications/${id}/decision`, { decision });
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Décision impossible');
        }
    };

    const requestAgreement = async (id) => {
        try {
            const res = await api.post(`/internships/applications/${id}/agreement`);
            toast.success(`Convention demandée (${res.data.reference})`);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Demande impossible');
        }
    };

    const printAgreement = async (agreementId) => {
        try {
            const res = await api.get(`/internships/agreements/${agreementId}/document`);
            if (!printConvention(res.data)) toast.error('Autorisez les fenêtres pop-up pour imprimer');
        } catch (err) {
            toast.error(err.response?.data?.message || 'Convention indisponible');
        }
    };

    const sign = async (agreementId) => {
        try {
            await api.patch(`/internships/agreements/${agreementId}/sign`);
            load();
        } catch (err) {
            toast.error(err.response?.data?.message || 'Signature impossible');
        }
    };

    if (!items) return <p className="text-sm text-slate-400">Chargement…</p>;

    return (
        <div className="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden">
            <div className="px-6 py-4 border-b border-slate-100 font-black text-slate-800">Candidatures de stage</div>
            {items.length === 0 ? (
                <p className="p-6 text-sm text-slate-400">Aucune candidature.</p>
            ) : (
                <table className="w-full text-sm">
                    <tbody className="divide-y divide-slate-100">
                        {items.map((a) => (
                            <tr key={a.id}>
                                <td className="px-5 py-3"><span className="font-semibold text-slate-800">{a.student_name}</span> <span className="font-mono text-xs text-slate-400">{a.matricule} · {a.level}</span></td>
                                <td className="px-5 py-3 text-xs font-bold text-slate-600">{a.status}</td>
                                <td className="px-5 py-3 text-xs">{a.agreement ? `${a.agreement.reference} · ${a.agreement.status === 'signed' ? 'signée' : 'à signer'}` : '—'}</td>
                                <td className="px-5 py-3 text-right space-x-2">
                                    {a.status === 'submitted' && (
                                        <>
                                            <button type="button" onClick={() => decide(a.id, 'accepted')} className="px-2 py-1 rounded-lg bg-emerald-600 text-white text-xs font-bold">Accepter</button>
                                            <button type="button" onClick={() => decide(a.id, 'rejected')} className="px-2 py-1 rounded-lg border border-red-200 text-red-600 text-xs font-bold">Refuser</button>
                                        </>
                                    )}
                                    {a.status === 'accepted' && !a.agreement && <button type="button" onClick={() => requestAgreement(a.id)} className="px-2 py-1 rounded-lg border border-teal-200 text-teal-700 text-xs font-bold">Demander la convention</button>}
                                    {a.agreement?.status === 'requested' && <button type="button" onClick={() => sign(a.agreement.id)} className="px-2 py-1 rounded-lg bg-teal-600 text-white text-xs font-bold">Signer la convention</button>}
                                    {a.agreement && <button type="button" onClick={() => printAgreement(a.agreement.id)} className="px-2 py-1 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold">Imprimer</button>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
};

export default Stages;

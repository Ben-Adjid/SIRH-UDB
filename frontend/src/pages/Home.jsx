import { Link } from 'react-router-dom';
import useAuthStore from '../store/authStore';
import useEstablishment from '../hooks/useEstablishment';
import { ArrowRight, Clock, Calendar, Users, Wallet, BookOpen, ShieldCheck } from 'lucide-react';

const MODULES = [
    { icon: Clock, title: 'Pointage', text: 'Pointage d\'arrivée et de sortie par code PIN, dans la fenêtre autorisée autour de chaque cours.' },
    { icon: Calendar, title: 'Emplois du temps', text: 'Planification des cours, des salles et des examens, avec détection des conflits.' },
    { icon: BookOpen, title: 'Devoirs et cours', text: 'Suivi des devoirs, des matières et des maquettes par UFR.' },
    { icon: Users, title: 'Ressources humaines', text: 'Dossiers des enseignants et du personnel, contrats, documents et congés.' },
    { icon: Wallet, title: 'Paie', text: 'Calcul des honoraires et bulletins à partir des heures effectuées.' },
    { icon: ShieldCheck, title: 'Sécurité', text: 'Accès par rôle, double authentification et journal des actions.' },
];

const Home = () => {
    const establishment = useEstablishment();
    const { isAuthenticated, user } = useAuthStore();
    const firstName = user?.name?.split(' ')[0];

    return (
        <div className="min-h-screen bg-gradient-to-b from-teal-50 via-white to-slate-50 font-['Outfit'] text-slate-800">
            {/* Barre de navigation */}
            <header className="sticky top-0 z-20 bg-white/80 backdrop-blur border-b border-slate-100">
                <div className="max-w-6xl mx-auto px-6 h-16 flex items-center justify-between">
                    <Link to="/" className="flex items-center gap-3">
                        <img src="/logo.jpg" alt="Logo UDB" className="w-10 h-10 rounded-xl object-cover" />
                        <span className="font-black tracking-tight">SIRH <span className="text-teal-600">{establishment.short_name}</span></span>
                    </Link>
                    {isAuthenticated ? (
                        <Link to="/dashboard" className="px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700 transition-colors">
                            Mon espace
                        </Link>
                    ) : (
                        <Link to="/login" className="px-4 py-2 rounded-xl bg-teal-600 text-white text-sm font-bold hover:bg-teal-700 transition-colors">
                            Se connecter
                        </Link>
                    )}
                </div>
            </header>

            {/* Accueil */}
            <section className="max-w-6xl mx-auto px-6 pt-16 pb-20 grid lg:grid-cols-2 gap-12 items-center">
                <div>
                    <p className="inline-block px-3 py-1 rounded-full bg-teal-100 text-teal-700 text-xs font-bold uppercase tracking-widest">
                        {establishment.name}
                    </p>
                    <h1 className="mt-5 text-4xl sm:text-5xl font-black leading-tight">
                        {isAuthenticated && firstName ? `Bonjour ${firstName},` : 'Gérez les ressources humaines'}
                        <span className="block text-teal-600">
                            {isAuthenticated ? 'bienvenue sur votre espace.' : 'de l\'université, simplement.'}
                        </span>
                    </h1>
                    <p className="mt-6 text-lg text-slate-600 leading-relaxed max-w-xl">
                        Le SIRH centralise le pointage, les emplois du temps, les dossiers du personnel et la paie
                        pour l'ensemble des UFR, avec un accès adapté à chaque rôle.
                    </p>
                    <div className="mt-8 flex flex-wrap gap-3">
                        {isAuthenticated ? (
                            <Link to="/dashboard" className="inline-flex items-center gap-2 px-6 py-3.5 rounded-xl bg-teal-600 text-white font-bold shadow-lg shadow-teal-600/25 hover:bg-teal-700 transition-colors">
                                Accéder au tableau de bord <ArrowRight size={18} />
                            </Link>
                        ) : (
                            <Link to="/login" className="inline-flex items-center gap-2 px-6 py-3.5 rounded-xl bg-teal-600 text-white font-bold shadow-lg shadow-teal-600/25 hover:bg-teal-700 transition-colors">
                                Se connecter <ArrowRight size={18} />
                            </Link>
                        )}
                        <a href="#modules" className="inline-flex items-center gap-2 px-6 py-3.5 rounded-xl border border-slate-200 bg-white font-bold text-slate-700 hover:border-teal-300 hover:text-teal-700 transition-colors">
                            Découvrir les modules
                        </a>
                    </div>
                </div>

                <div className="relative">
                    <div className="absolute -inset-4 bg-gradient-to-tr from-teal-200/50 to-cyan-200/40 rounded-[2.5rem] blur-2xl" />
                    <div className="relative bg-white rounded-3xl border border-teal-100 shadow-xl p-8 flex flex-col items-center text-center">
                        <img src="/logo.jpg" alt="Logo UDB" className="w-28 h-28 rounded-2xl object-cover shadow-lg" />
                        <p className="mt-6 text-2xl font-black">Système d'Information<br />des Ressources Humaines</p>
                        <p className="mt-3 text-sm text-slate-500">Une plateforme unique pour l'administration, les UFR, les enseignants et la comptabilité.</p>
                    </div>
                </div>
            </section>

            {/* Modules */}
            <section id="modules" className="max-w-6xl mx-auto px-6 pb-24">
                <h2 className="text-2xl sm:text-3xl font-black">Ce que vous pouvez faire</h2>
                <p className="mt-2 text-slate-500">Les modules visibles dépendent de votre rôle.</p>
                <div className="mt-8 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    {MODULES.map((item) => (
                        <div key={item.title} className="bg-white rounded-2xl border border-slate-100 p-6 shadow-sm hover:shadow-md hover:-translate-y-0.5 transition-all">
                            <span className="w-11 h-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center">
                                <item.icon size={21} />
                            </span>
                            <h3 className="mt-4 font-bold text-lg">{item.title}</h3>
                            <p className="mt-1.5 text-sm text-slate-500 leading-relaxed">{item.text}</p>
                        </div>
                    ))}
                </div>
            </section>

            <footer className="border-t border-slate-100 py-8 text-center text-xs text-slate-400">
                &copy; {new Date().getFullYear()} {establishment.name} · SIRH · <Link to="/carrieres" className="font-bold text-teal-600 hover:underline">Carrières et candidatures</Link>
            </footer>
        </div>
    );
};

export default Home;

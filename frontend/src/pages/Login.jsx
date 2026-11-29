import { useState } from 'react';
import { useNavigate, Link } from 'react-router-dom';
import useAuthStore from '../store/authStore';
import useEstablishment from '../hooks/useEstablishment';
import toast from '../utils/toast';
import { Lock, Mail, ArrowRight, ArrowLeft, Eye, EyeOff, ShieldCheck, Clock, Calendar } from 'lucide-react';

const IS_DEMO_MODE = import.meta.env.VITE_DEMO_MODE === 'true';

const HIGHLIGHTS = [
    { icon: Clock, text: 'Pointage sécurisé par code PIN' },
    { icon: Calendar, text: 'Emplois du temps et devoirs en un seul endroit' },
    { icon: ShieldCheck, text: 'Accès par rôle et double authentification' },
];

const Login = () => {
    const establishment = useEstablishment();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [showPassword, setShowPassword] = useState(false);
    const [loading, setLoading] = useState(false);
    const login = useAuthStore((state) => state.login);
    const navigate = useNavigate();

    const handleSubmit = async (e) => {
        e.preventDefault();
        setLoading(true);
        try {
            const result = await login(email.trim(), password);
            if (result?.success) {
                if (result.requires_2fa) {
                    navigate('/2fa-verify');
                } else if (result.must_change_password) {
                    navigate('/force-password-change');
                } else {
                    toast.success('Bienvenue dans votre espace');
                    navigate('/dashboard');
                }
            } else {
                const msg = result?.message || 'Identifiants incorrects';
                if (msg.toLowerCase().includes('désactiv') || msg.toLowerCase().includes('suspend')) {
                    toast.warning('Ce compte est désactivé. Contactez l\'administrateur.');
                } else if (msg.toLowerCase().includes('trop de tentatives')) {
                    toast.warning(msg);
                } else {
                    toast.error(msg);
                }
            }
        } catch {
            toast.error('Erreur de connexion au serveur');
        } finally {
            setLoading(false);
        }
    };

    const inputClass = 'w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder:text-slate-400 outline-none focus:bg-white focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10 transition-all font-medium disabled:opacity-60';

    return (
        <div className="min-h-screen flex items-center justify-center bg-gradient-to-br from-teal-50 via-white to-cyan-50 px-4 py-10 font-['Outfit']">
            <div className="w-full max-w-5xl grid md:grid-cols-2 bg-white rounded-3xl shadow-[0_24px_80px_-24px_rgba(15,118,110,0.25)] overflow-hidden border border-teal-100 animate-fade-in">

                {/* Panneau d'information */}
                <div className="hidden md:flex flex-col justify-between p-10 bg-gradient-to-br from-teal-600 to-cyan-600 text-white">
                    <div>
                        <div className="w-16 h-16 rounded-2xl overflow-hidden bg-white shadow-lg mb-6">
                            <img src="/logo.jpg" alt="Logo UDB" className="w-full h-full object-cover" />
                        </div>
                        <h2 className="text-3xl font-black leading-tight">Bienvenue sur le SIRH de {establishment.short_name}</h2>
                        <p className="mt-3 text-teal-50/90 text-sm leading-relaxed">
                            Le système d'information des ressources humaines de {establishment.name}.
                        </p>
                    </div>
                    <ul className="space-y-4">
                        {HIGHLIGHTS.map((item) => (
                            <li key={item.text} className="flex items-center gap-3 text-sm font-semibold">
                                <span className="w-9 h-9 rounded-xl bg-white/15 flex items-center justify-center">
                                    <item.icon size={17} />
                                </span>
                                {item.text}
                            </li>
                        ))}
                    </ul>
                </div>

                {/* Formulaire */}
                <div className="p-8 sm:p-10 flex flex-col justify-center">
                    <div className="md:hidden flex items-center gap-3 mb-6">
                        <img src="/logo.jpg" alt="Logo UDB" className="w-12 h-12 rounded-xl object-cover" />
                        <span className="text-lg font-black text-slate-800">SIRH {establishment.short_name}</span>
                    </div>

                    <h1 className="text-2xl sm:text-3xl font-black text-slate-800">Connexion</h1>
                    <p className="text-slate-500 text-sm mt-1 mb-8">Renseignez vos identifiants pour accéder à votre espace.</p>

                    <form onSubmit={handleSubmit} className="space-y-5">
                        <div>
                            <label htmlFor="login-email" className="block text-sm font-semibold text-slate-700 mb-1.5">Adresse e-mail</label>
                            <div className="relative">
                                <Mail className="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400" size={17} />
                                <input
                                    id="login-email"
                                    type="email"
                                    autoComplete="username"
                                    value={email}
                                    onChange={(e) => setEmail(e.target.value)}
                                    placeholder="vous@exemple.com"
                                    className={inputClass}
                                    disabled={loading}
                                    required
                                />
                            </div>
                        </div>

                        <div>
                            <div className="flex items-center justify-between mb-1.5">
                                <label htmlFor="login-password" className="block text-sm font-semibold text-slate-700">Mot de passe</label>
                                <Link to="/forgot-password" className="text-sm font-semibold text-teal-600 hover:text-teal-700">Mot de passe oublié ?</Link>
                            </div>
                            <div className="relative">
                                <Lock className="absolute left-4 top-1/2 -translate-y-1/2 text-slate-400" size={17} />
                                <input
                                    id="login-password"
                                    type={showPassword ? 'text' : 'password'}
                                    autoComplete="current-password"
                                    value={password}
                                    onChange={(e) => setPassword(e.target.value)}
                                    placeholder={IS_DEMO_MODE ? 'password' : '••••••••'}
                                    className={`${inputClass} pr-12`}
                                    disabled={loading}
                                    required
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword(!showPassword)}
                                    className="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 transition-colors"
                                    aria-label={showPassword ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                                >
                                    {showPassword ? <EyeOff size={18} /> : <Eye size={18} />}
                                </button>
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={loading}
                            className="w-full flex items-center justify-center gap-2 bg-teal-600 hover:bg-teal-700 text-white py-3.5 rounded-xl font-bold shadow-lg shadow-teal-600/25 transition-all active:scale-[0.98] disabled:opacity-60 disabled:cursor-not-allowed"
                        >
                            {loading ? (
                                <span className="w-5 h-5 border-2 border-white/40 border-t-white rounded-full animate-spin" />
                            ) : (
                                <>
                                    Se connecter
                                    <ArrowRight size={17} />
                                </>
                            )}
                        </button>
                    </form>

                    <Link to="/" className="mt-8 inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-teal-600 transition-colors">
                        <ArrowLeft size={15} />
                        Retour à l'accueil
                    </Link>

                    <p className="mt-8 text-xs text-slate-400">
                        &copy; {new Date().getFullYear()} {establishment.name}
                    </p>
                </div>
            </div>
        </div>
    );
};

export default Login;

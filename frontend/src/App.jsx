import { lazy, Suspense, useEffect } from 'react';
import { BrowserRouter as Router, Routes, Route, Navigate, useNavigate } from 'react-router-dom';
import useAuthStore from './store/authStore';
import { setNavigate } from './services/api';
import { ToastContainer } from './utils/toast';
import { hasAnyRole } from './utils/roles';
import ErrorBoundary from './components/ErrorBoundary';
import AccessDenied from './components/AccessDenied';
import Layout from './components/Layout';

const Home = lazy(() => import('./pages/Home'));
const Login = lazy(() => import('./pages/Login'));
const ForgotPassword = lazy(() => import('./pages/ForgotPassword'));
const ResetPassword = lazy(() => import('./pages/ResetPassword'));
const ActivationPage = lazy(() => import('./pages/ActivationPage'));
const TwoFactorSetup = lazy(() => import('./pages/TwoFactorSetup'));
const TwoFactorVerify = lazy(() => import('./pages/TwoFactorVerify'));
const PhoneVerification = lazy(() => import('./pages/PhoneVerification'));
const VerifyEmail = lazy(() => import('./pages/VerifyEmail'));
const ForcePasswordChange = lazy(() => import('./pages/ForcePasswordChange'));
const Dashboard = lazy(() => import('./pages/Dashboard'));
const Teachers = lazy(() => import('./pages/Teachers'));
const Ufrs = lazy(() => import('./pages/Ufrs'));
const Subjects = lazy(() => import('./pages/Subjects'));
const Classrooms = lazy(() => import('./pages/Classrooms'));
const Schedules = lazy(() => import('./pages/Schedules'));
const Homeworks = lazy(() => import('./pages/Homeworks'));
const Attendance = lazy(() => import('./pages/Attendance'));
const Leaves = lazy(() => import('./pages/Leaves'));
const Payroll = lazy(() => import('./pages/Payroll'));
const Users = lazy(() => import('./pages/Users'));
const Notifications = lazy(() => import('./pages/Notifications'));
const Profile = lazy(() => import('./pages/Profile'));
const Documents = lazy(() => import('./pages/Documents'));
const AuditLogs = lazy(() => import('./pages/AuditLogs'));
const UfrToday = lazy(() => import('./pages/UfrToday'));
const Notes = lazy(() => import('./pages/Notes'));
const Direction = lazy(() => import('./pages/Direction'));
const Examens = lazy(() => import('./pages/Examens'));
const Appel = lazy(() => import('./pages/Appel'));
const Platform = lazy(() => import('./pages/Platform'));
const Recrutement = lazy(() => import('./pages/Recrutement'));
const Carrieres = lazy(() => import('./pages/Carrieres'));
const Stages = lazy(() => import('./pages/Stages'));
const Surveillance = lazy(() => import('./pages/Surveillance'));
const StudentSpace = lazy(() => import('./pages/StudentSpace'));
const Scolarite = lazy(() => import('./pages/Scolarite'));

const PageLoader = () => (
    <div className="flex items-center justify-center h-64">
        <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-teal-600" />
    </div>
);

const NavigateSetter = () => {
    const nav = useNavigate();
    useEffect(() => { setNavigate(nav); }, [nav]);
    return null;
};

const DashboardGate = () => {
    const user = useAuthStore((state) => state.user);
    if (hasAnyRole(user, ['super_admin'])) return <Navigate to="/plateforme" replace />;
    if (hasAnyRole(user, ['student'])) return <Navigate to="/student" replace />;
    if (hasAnyRole(user, ['executive']) && !hasAnyRole(user, ['admin'])) return <Navigate to="/direction" replace />;
    return <Dashboard />;
};

const ProtectedRoute = ({ children, allowedRoles = [] }) => {
    const { isAuthenticated, user } = useAuthStore();
    if (!isAuthenticated) return <Navigate to="/login" replace />;
    if (allowedRoles.length > 0 && !hasAnyRole(user, allowedRoles)) {
        return <Navigate to="/access-denied" state={{ requiredRoles: allowedRoles }} replace />;
    }
    return children;
};

const GuestRoute = ({ children }) => {
    const { isAuthenticated } = useAuthStore();
    if (isAuthenticated) return <Navigate to="/dashboard" replace />;
    return children;
};

const TempTokenRoute = ({ children, tokenKey }) => {
    const token = localStorage.getItem(tokenKey);
    if (!token) return <Navigate to="/login" replace />;
    return children;
};

function AppContent() {
    return (
        <Router basename="/">
            <NavigateSetter />
            <ToastContainer />
            <ErrorBoundary>
            <Suspense fallback={<PageLoader />}>
            <Routes>
                <Route path="/carrieres" element={<Carrieres />} />
                <Route path="/login" element={<GuestRoute><Login /></GuestRoute>} />
                <Route path="/forgot-password" element={<GuestRoute><ForgotPassword /></GuestRoute>} />
                <Route path="/reset-password" element={<ResetPassword />} />
                <Route path="/activer-compte" element={<ActivationPage />} />
                <Route path="/verify-email" element={<VerifyEmail />} />
                <Route path="/2fa-verify" element={<TempTokenRoute tokenKey="temp_2fa_token"><TwoFactorVerify /></TempTokenRoute>} />
                <Route path="/force-password-change" element={<TempTokenRoute tokenKey="temp_force_pw_token"><ForcePasswordChange /></TempTokenRoute>} />
                <Route path="/2fa-setup" element={<ProtectedRoute><TwoFactorSetup /></ProtectedRoute>} />
                <Route path="/phone-verify" element={<ProtectedRoute><PhoneVerification /></ProtectedRoute>} />
                <Route path="/access-denied" element={<AccessDenied />} />
                <Route element={<Layout />}>
                    <Route path="/dashboard" element={<ProtectedRoute><DashboardGate /></ProtectedRoute>} />
                    <Route path="/teachers" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'academic_manager', 'accountant', 'teacher']}><Teachers /></ProtectedRoute>} />
                    <Route path="/ufrs" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager']}><Ufrs /></ProtectedRoute>} />
                    <Route path="/subjects" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager']}><Subjects /></ProtectedRoute>} />
                    <Route path="/classrooms" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager']}><Classrooms /></ProtectedRoute>} />
                    <Route path="/users" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager']}><Users /></ProtectedRoute>} />
                    <Route path="/notifications" element={<ProtectedRoute><Notifications /></ProtectedRoute>} />
                    <Route path="/schedules" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager', 'teacher', 'hr_manager']}><Schedules /></ProtectedRoute>} />
                    <Route path="/homeworks" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager', 'teacher', 'hr_manager']}><Homeworks /></ProtectedRoute>} />
                    <Route path="/attendance" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'teacher', 'accountant', 'academic_manager']}><Attendance /></ProtectedRoute>} />
                    <Route path="/notes" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager', 'teacher']}><Notes /></ProtectedRoute>} />
                    <Route path="/plateforme" element={<ProtectedRoute allowedRoles={['super_admin']}><Platform /></ProtectedRoute>} />
                    <Route path="/recrutement" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager']}><Recrutement /></ProtectedRoute>} />
                    <Route path="/stages" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'academic_manager']}><Stages /></ProtectedRoute>} />
                    <Route path="/surveillance" element={<ProtectedRoute><Surveillance /></ProtectedRoute>} />
                    <Route path="/appel" element={<ProtectedRoute allowedRoles={['admin', 'academic_manager', 'teacher']}><Appel /></ProtectedRoute>} />
                    <Route path="/examens" element={<ProtectedRoute><Examens /></ProtectedRoute>} />
                    <Route path="/direction" element={<ProtectedRoute allowedRoles={['admin', 'executive']}><Direction /></ProtectedRoute>} />
                    <Route path="/student" element={<ProtectedRoute allowedRoles={['student']}><StudentSpace /></ProtectedRoute>} />
                    <Route path="/scolarite" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'academic_manager', 'accountant']}><Scolarite /></ProtectedRoute>} />
                    <Route path="/ufr-today" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'academic_manager']}><UfrToday /></ProtectedRoute>} />
                    <Route path="/leaves" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'academic_manager', 'accountant', 'teacher']}><Leaves /></ProtectedRoute>} />
                    <Route path="/payroll" element={<ProtectedRoute allowedRoles={['admin', 'accountant', 'teacher', 'hr_manager']}><Payroll /></ProtectedRoute>} />
                    <Route path="/documents" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager', 'accountant', 'teacher']}><Documents /></ProtectedRoute>} />
                    <Route path="/audit-logs" element={<ProtectedRoute allowedRoles={['admin', 'hr_manager']}><AuditLogs /></ProtectedRoute>} />
                    <Route path="/profile" element={<ProtectedRoute><Profile /></ProtectedRoute>} />
                    <Route path="*" element={<Navigate to="/dashboard" replace />} />
                </Route>
                <Route path="/" element={<Home />} />
                <Route path="*" element={<Navigate to="/login" replace />} />
            </Routes>
            </Suspense>
            </ErrorBoundary>
        </Router>
    );
}

function App() {
    return <AppContent />;
}

export default App;

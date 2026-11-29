<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\AuthController;

// Health check - Simple status without sensitive info
Route::get('/health', fn() => response()->json(['status' => 'ok']))->middleware('throttle:60,1');

// Identité de l'établissement (publique : affichée avant connexion)
Route::get('/public/establishment', [App\Http\Controllers\Api\PlatformController::class, 'publicEstablishment'])->middleware('throttle:60,1');

// Recrutement public : offres ouvertes et candidature en ligne (sans connexion)
Route::get('/public/job-offers', [App\Http\Controllers\Api\RecruitmentController::class, 'publicOffers'])->middleware('throttle:60,1');
Route::post('/public/job-offers/{offer}/applications', [App\Http\Controllers\Api\RecruitmentController::class, 'apply'])->middleware('throttle:5,1');

// Diagnostic routes (admin only)
Route::middleware('auth:sanctum', 'role:admin')->group(function () {
    Route::get('/diagnostic/database-counts', function () {
        return response()->json([
            'users' => \App\Models\User::count(),
            'users_active' => \App\Models\User::where('status', 'active')->count(),
            'teachers' => \App\Models\Teacher::count(),
            'teachers_active' => \App\Models\Teacher::where('status', 'active')->count(),
            'attendance' => \App\Models\Attendance::count(),
            'leaves' => \App\Models\LeaveRequest::count(),
            'schedules' => \App\Models\Schedule::count(),
            'homeworks' => \App\Models\Homework::count(),
            'payrolls' => \App\Models\Payroll::count(),
            'database_status' => 'OK',
        ]);
    });
});

// Auth
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\TwoFactorController;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/auth/register', [AuthController::class, 'register'])->middleware(['auth:sanctum', 'role:admin|hr_manager', 'throttle:15,1']);

// ✅ NOUVEAU: Activation de compte via lien unique (publique)
Route::post('/auth/activation', [AuthController::class, 'activation'])->middleware('throttle:6,1');

// Refresh token
Route::middleware('auth:sanctum')->post('/auth/refresh', [AuthController::class, 'refreshToken'])->middleware('throttle:10,1');

// Routes publiques - Mot de passe oublié
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1');

// Vérification d'email (publique - lien reçu par email, utilisateur non connecté)
Route::post('/auth/verify-email', [AuthController::class, 'verifyEmail'])->middleware('throttle:3,1');

// 2FA login verification (publique - utilisé après login si 2FA activé)
Route::post('/auth/2fa/verify-login', [TwoFactorController::class, 'verifyLogin'])->middleware('throttle:10,1');
Route::post('/auth/2fa/verify-recovery', [TwoFactorController::class, 'verifyWithRecoveryCode'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    // ── ROUTES COMMUNES (Tous les utilisateurs authentifiés) ──
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout'])->middleware('throttle:30,1');
    Route::put('/auth/profile', [AuthController::class, 'updateProfile'])->middleware('throttle:20,1');
    Route::post('/auth/change-password', [AuthController::class, 'changePassword'])->middleware('throttle:5,1');
    Route::post('/auth/force-change-password', [AuthController::class, 'forceChangePassword'])->middleware('throttle:5,1');
    Route::post('/auth/send-verification-email', [AuthController::class, 'sendVerificationEmail'])->middleware('throttle:3,1');

    // ── DOUBLE AUTHENTIFICATION (2FA) ──
    Route::prefix('auth/2fa')->group(function () {
        Route::get('/secret', [TwoFactorController::class, 'getSecret']);
        Route::post('/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:5,1');
        Route::post('/disable', [TwoFactorController::class, 'disable'])->middleware('throttle:5,1');
    });

    // ── VÉRIFICATION TÉLÉPHONE ──
    Route::prefix('auth/phone')->group(function () {
        Route::post('/send-verification', [TwoFactorController::class, 'sendPhoneVerification'])->middleware('throttle:3,1');
        Route::post('/verify', [TwoFactorController::class, 'verifyPhone'])->middleware('throttle:5,1');
    });

    // Notifications (tous)
    Route::get('/notifications', [NotificationController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllAsRead'])->middleware('throttle:30,1');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->middleware('throttle:60,1');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->middleware('throttle:30,1');

    // Dashboards
    Route::prefix('dashboards')->group(function () {
        Route::middleware('role:admin', 'throttle:30,1')->get('/admin', [App\Http\Controllers\Api\DashboardController::class, 'adminStats']);
        Route::middleware('role:admin|hr_manager', 'throttle:30,1')->get('/hr', [App\Http\Controllers\Api\DashboardController::class, 'hrStats']);
        Route::middleware('role:teacher', 'throttle:30,1')->get('/teacher', [App\Http\Controllers\Api\DashboardController::class, 'teacherStats']);
        Route::middleware('role:admin|academic_manager', 'throttle:30,1')->get('/academic', [App\Http\Controllers\Api\DashboardController::class, 'academicStats']);
        Route::middleware('role:admin|accountant', 'throttle:30,1')->get('/accountant', [App\Http\Controllers\Api\DashboardController::class, 'accountantStats']);
    });

    // ── ADMINISTRATION SYSTÈME (Admin uniquement) ──
    Route::middleware('role:admin|hr_manager')->group(function () {
        Route::get('/auth/audit-logs', [App\Http\Controllers\Api\UserController::class, 'auditLogs']);
        Route::delete('/auth/audit-logs', [App\Http\Controllers\Api\UserController::class, 'clearAuditLogs']);
        Route::post('/auth/users', [App\Http\Controllers\Api\UserController::class, 'store']);
    });
    Route::middleware('role:admin|hr_manager')->get('/auth/users', [App\Http\Controllers\Api\UserController::class, 'index']);
    Route::middleware('role:admin|hr_manager')->group(function () {
        Route::put('/auth/users/{user}', [App\Http\Controllers\Api\UserController::class, 'update']);
    });
    Route::middleware('role:admin')->group(function () {
        Route::delete('/auth/users/{user}', [App\Http\Controllers\Api\UserController::class, 'destroy']);
        Route::patch('/auth/users/{user}/toggle-status', [App\Http\Controllers\Api\UserController::class, 'toggleStatus']);
        Route::post('/auth/users/{user}/resend-activation-link', [App\Http\Controllers\Api\UserController::class, 'resendActivationLink'])->middleware('throttle:5,1');
    });

    // ── DONNÉES DE RÉFÉRENCE (Lecture pour tous) ──
    Route::get('/academic-years', [App\Http\Controllers\Api\AcademicYearController::class, 'index'])->middleware('throttle:60,1');
    Route::middleware('role:admin|academic_manager')->group(function () {
        Route::post('/academic-years', [App\Http\Controllers\Api\AcademicYearController::class, 'store'])->middleware('throttle:20,1');
        Route::put('/academic-years/{academicYear}', [App\Http\Controllers\Api\AcademicYearController::class, 'update'])->middleware('throttle:20,1');
        Route::delete('/academic-years/{academicYear}', [App\Http\Controllers\Api\AcademicYearController::class, 'destroy'])->middleware('throttle:20,1');
        Route::post('/academic-years/{academicYear}/activate', [App\Http\Controllers\Api\AcademicYearController::class, 'activate'])->middleware('throttle:20,1');
        Route::post('/academic-years/{academicYear}/archive-semester', [App\Http\Controllers\Api\AcademicYearController::class, 'archiveSemester'])->middleware('throttle:20,1');
        Route::post('/academic-years/{academicYear}/restore-semester', [App\Http\Controllers\Api\AcademicYearController::class, 'restoreSemester'])->middleware('throttle:20,1');
        Route::delete('/academic-years/{academicYear}/delete-archived', [App\Http\Controllers\Api\AcademicYearController::class, 'deleteArchived'])->middleware('throttle:20,1');
    });
    Route::get('/ufrs', [App\Http\Controllers\Api\UfrController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/ufrs/{ufr}', [App\Http\Controllers\Api\UfrController::class, 'show'])->middleware('throttle:60,1');
    Route::get('/teaching-types', [App\Http\Controllers\Api\TeachingTypeController::class, 'index'])->middleware('throttle:60,1');
    Route::middleware('role:admin|academic_manager')->group(function () {
        Route::post('/teaching-types', [App\Http\Controllers\Api\TeachingTypeController::class, 'store'])->middleware('throttle:20,1');
        Route::put('/teaching-types/{teachingType}', [App\Http\Controllers\Api\TeachingTypeController::class, 'update'])->middleware('throttle:20,1');
        Route::delete('/teaching-types/{teachingType}', [App\Http\Controllers\Api\TeachingTypeController::class, 'destroy'])->middleware('throttle:20,1');
    });
    Route::get('/teachers', [App\Http\Controllers\Api\TeacherController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/teachers/{teacher}', [App\Http\Controllers\Api\TeacherController::class, 'show'])->middleware('throttle:60,1');
    Route::get('/subjects', [App\Http\Controllers\Api\SubjectController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/subjects/{subject}', [App\Http\Controllers\Api\SubjectController::class, 'show'])->middleware('throttle:60,1');
    Route::get('/classrooms', [App\Http\Controllers\Api\ClassroomController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/classrooms/{classroom}', [App\Http\Controllers\Api\ClassroomController::class, 'show'])->middleware('throttle:60,1');

    // Enseignants : création/modification (RH + Chef UFR, limité à son UFR côté contrôleur)
    Route::middleware('role:admin|hr_manager|academic_manager')->group(function () {
        Route::post('/teachers', [App\Http\Controllers\Api\TeacherController::class, 'store'])->middleware('throttle:30,1');
        Route::put('/teachers/{teacher}', [App\Http\Controllers\Api\TeacherController::class, 'update'])->middleware('throttle:60,1');
    });

    // ── RESSOURCES HUMAINES (Admin + RH) ──
    Route::middleware('role:admin|hr_manager')->group(function () {
        // Enseignants
        Route::delete('/teachers/{teacher}', [App\Http\Controllers\Api\TeacherController::class, 'destroy'])->middleware('throttle:30,1');
        Route::patch('/teachers/{teacher}/archive', [App\Http\Controllers\Api\TeacherController::class, 'archive']);

        // Contrats
        Route::post('/teachers/{teacher}/contracts', [App\Http\Controllers\Api\TeacherController::class, 'storeContract'])->middleware('throttle:30,1');
        Route::put('/teachers/{teacher}/contract', [App\Http\Controllers\Api\TeacherController::class, 'updateContract'])->middleware('throttle:60,1');

        // Rapports
        Route::get('/reports/teachers', [App\Http\Controllers\Api\TeacherController::class, 'report']);
    });

    Route::middleware('role:admin|hr_manager|academic_manager')->group(function () {
        Route::get('/reports/attendance', [App\Http\Controllers\Api\AttendanceController::class, 'report']);
    });

    // Documents enseignants (teacher accède aux siens, admin/rh accède à tous)
    Route::middleware('role:admin|hr_manager|accountant|teacher')->group(function () {
        Route::get('/teachers/{teacher}/documents', [DocumentController::class, 'index'])->middleware('throttle:120,1');
        Route::get('/documents/{document}/download', [DocumentController::class, 'download'])->middleware('throttle:30,1');
    });
    Route::middleware('role:admin|hr_manager|accountant|teacher')->group(function () {
        Route::post('/teachers/{teacher}/documents', [DocumentController::class, 'store'])->middleware('throttle:20,1');
        Route::put('/documents/{document}', [DocumentController::class, 'update'])->middleware('throttle:20,1');
        Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->middleware('throttle:20,1');
    });

    // ── UFR (Admin + Chef UFR) ──
    Route::middleware('role:admin|academic_manager')->group(function () {
        Route::post('/ufrs', [App\Http\Controllers\Api\UfrController::class, 'store']);
        Route::put('/ufrs/{ufr}', [App\Http\Controllers\Api\UfrController::class, 'update']);
        Route::delete('/ufrs/{ufr}', [App\Http\Controllers\Api\UfrController::class, 'destroy']);
    });

    // ── ACADÉMIQUE (Admin + Chef UFR) ──
    Route::middleware('role:admin|academic_manager')->group(function () {
        Route::post('/subjects', [App\Http\Controllers\Api\SubjectController::class, 'store']);
        Route::put('/subjects/{subject}', [App\Http\Controllers\Api\SubjectController::class, 'update']);
        Route::delete('/subjects/{subject}', [App\Http\Controllers\Api\SubjectController::class, 'destroy']);

        Route::post('/classrooms', [App\Http\Controllers\Api\ClassroomController::class, 'store']);
        Route::put('/classrooms/{classroom}', [App\Http\Controllers\Api\ClassroomController::class, 'update']);
        Route::delete('/classrooms/{classroom}', [App\Http\Controllers\Api\ClassroomController::class, 'destroy']);

        Route::patch('/homeworks/{homework}/approve', [App\Http\Controllers\Api\HomeworkController::class, 'approve']);
        Route::patch('/homeworks/{homework}/complete', [App\Http\Controllers\Api\HomeworkController::class, 'complete']);
        Route::patch('/homeworks/{homework}/cancel', [App\Http\Controllers\Api\HomeworkController::class, 'cancel']);
        Route::patch('/homeworks/{homework}/reschedule', [App\Http\Controllers\Api\HomeworkController::class, 'reschedule']);

        // Examens
        Route::post('/exams', [App\Http\Controllers\Api\ScheduleController::class, 'storeExam']);
        Route::put('/exams/{schedule}', [App\Http\Controllers\Api\ScheduleController::class, 'updateExam']);
        Route::delete('/exams/{schedule}', [App\Http\Controllers\Api\ScheduleController::class, 'destroyExam']);
    });

    Route::middleware('role:admin|academic_manager|teacher|hr_manager')->get('/exams', [App\Http\Controllers\Api\ScheduleController::class, 'exams']);


    // ── POINTAGE ──
    // Enseignant: pointer entrée/sortie, signaler absence
    Route::post('/attendance/check-in', [App\Http\Controllers\Api\AttendanceController::class, 'checkIn'])->middleware('throttle:10,1');
    Route::post('/attendance/check-out', [App\Http\Controllers\Api\AttendanceController::class, 'checkOut'])->middleware('throttle:10,1');
    Route::post('/attendance/check-in-online', [App\Http\Controllers\Api\AttendanceController::class, 'checkInOnline'])->middleware('throttle:10,1');
    Route::post('/attendance/check-out-online', [App\Http\Controllers\Api\AttendanceController::class, 'checkOutOnline'])->middleware('throttle:10,1');
    Route::get('/attendance/my-pin', [App\Http\Controllers\Api\AttendanceController::class, 'myPin'])->middleware('throttle:60,1');
    Route::post('/attendance/generate-pin', [App\Http\Controllers\Api\AttendanceController::class, 'generateTemporaryPin'])->middleware('throttle:10,1');
    Route::get('/attendance/active-code', [App\Http\Controllers\Api\AttendanceController::class, 'getActiveCode'])->middleware('throttle:30,1');
    Route::get('/attendance', [App\Http\Controllers\Api\AttendanceController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/attendance/report-absence', [App\Http\Controllers\Api\AttendanceController::class, 'reportAbsence'])->middleware('throttle:10,1');
    Route::post('/attendance/declare-availability', [App\Http\Controllers\Api\AttendanceController::class, 'declareAvailability'])->middleware('throttle:10,1');
    Route::get('/attendance/weekly', [App\Http\Controllers\Api\AttendanceController::class, 'weekly'])->middleware('throttle:30,1');

    Route::middleware('role:admin|hr_manager|accountant|academic_manager')->group(function () {
        Route::get('/attendance/stats', [App\Http\Controllers\Api\AttendanceController::class, 'stats'])->middleware('throttle:30,1');
         Route::get('/attendance/export', [App\Http\Controllers\Api\AttendanceController::class, 'export'])->middleware('throttle:30,1');
        Route::get('/attendance/ufr-today', [App\Http\Controllers\Api\AttendanceController::class, 'ufrToday'])->middleware('throttle:30,1');
        Route::get('/availabilities', [App\Http\Controllers\Api\AttendanceController::class, 'getAvailabilities'])->middleware('throttle:30,1');
    });

    // Admin/RH/Chef UFR: gestion des présences/absences
    Route::middleware('role:admin|hr_manager|academic_manager')->group(function () {
        Route::post('/attendance/generate-code', [App\Http\Controllers\Api\AttendanceController::class, 'generateCode']);
        Route::patch('/attendance/{attendance}/validate-absence', [App\Http\Controllers\Api\AttendanceController::class, 'validateAbsence']);
    });
    Route::middleware('role:admin|hr_manager')->group(function () {
        Route::patch('/attendance/{attendance}', [App\Http\Controllers\Api\AttendanceController::class, 'update']);
        Route::post('/attendance/record-absence', [App\Http\Controllers\Api\AttendanceController::class, 'recordAbsence']);
    });

    // ── CONGÉS (réservés au personnel non enseignant) ──
    Route::middleware('role:admin|hr_manager|academic_manager|accountant')->group(function () {
        Route::post('/leaves', [App\Http\Controllers\Api\LeaveController::class, 'store'])->middleware('throttle:30,1');
        Route::get('/leaves/history', [App\Http\Controllers\Api\LeaveController::class, 'getHistory'])->middleware('throttle:60,1');
        Route::get('/leaves/balances', [App\Http\Controllers\Api\LeaveController::class, 'getBalances'])->middleware('throttle:60,1');
    });
    Route::middleware('role:admin|hr_manager|academic_manager|accountant')->group(function () {
        Route::get('/leave-types', [App\Http\Controllers\Api\LeaveController::class, 'getLeaveTypes'])->middleware('throttle:60,1');
    });

    Route::middleware('role:admin|hr_manager|academic_manager|accountant')->group(function () {
        Route::get('/leaves', [App\Http\Controllers\Api\LeaveController::class, 'index']);
    });
    Route::middleware('role:admin|hr_manager')->group(function () {
        Route::patch('/leaves/{leave}/status', [App\Http\Controllers\Api\LeaveController::class, 'updateStatus'])->middleware('throttle:60,1');
        Route::post('/leaves/update-balance', [App\Http\Controllers\Api\LeaveController::class, 'updateBalance'])->middleware('throttle:30,1');
    });

    // Emploi du temps et devoirs
    Route::middleware('role:admin|academic_manager|teacher|hr_manager')->group(function () {
        Route::apiResource('schedules', App\Http\Controllers\Api\ScheduleController::class)->middleware('throttle:60,1');
        Route::apiResource('homeworks', App\Http\Controllers\Api\HomeworkController::class)->middleware('throttle:60,1');
        Route::post('/homeworks/{homework}/grades', [App\Http\Controllers\Api\HomeworkController::class, 'recordGrades'])->middleware('throttle:30,1');
        Route::get('/homeworks/{homework}/grades', [App\Http\Controllers\Api\HomeworkController::class, 'getGrades'])->middleware('throttle:30,1');
    });

    // ── PAIE (Admin + Comptable + RH) ──
    Route::middleware('role:admin|accountant|hr_manager')->group(function () {
        Route::get('/payroll/attendance-hours', [App\Http\Controllers\Api\PayrollController::class, 'attendanceSummary']);
        Route::post('/payroll/calculate', [App\Http\Controllers\Api\PayrollController::class, 'calculate'])->middleware('throttle:30,1');
        Route::post('/payroll/calculate-month', [App\Http\Controllers\Api\PayrollController::class, 'calculateMonth'])->middleware('throttle:30,1');
        Route::post('/payroll/{payroll}/line-item', [App\Http\Controllers\Api\PayrollController::class, 'addLineItem'])->middleware('throttle:30,1');
        Route::post('/payroll/{payroll}/validate', [App\Http\Controllers\Api\PayrollController::class, 'validatePayroll'])->middleware('throttle:30,1');
        Route::post('/payroll/{payroll}/mark-as-paid', [App\Http\Controllers\Api\PayrollController::class, 'markAsPaid'])->middleware('throttle:30,1');
        Route::get('/payroll/export', [App\Http\Controllers\Api\PayrollController::class, 'export']);
    });

    // Consultation paie (admin, RH, comptable, ou enseignant pour son propre)
    Route::middleware('role:admin|hr_manager|accountant|teacher')->group(function () {
        Route::get('/payroll', [App\Http\Controllers\Api\PayrollController::class, 'index']);
        Route::get('/payroll/{payroll}', [App\Http\Controllers\Api\PayrollController::class, 'show']);
        Route::get('/payroll/{payroll}/pdf', [App\Http\Controllers\Api\PayrollController::class, 'downloadPDF']);
    });

    // ── PARTENAIRES, STAGES ET CONVENTIONS ──
    Route::middleware('role:student')->group(function () {
        Route::get('/student/internships', [App\Http\Controllers\Api\InternshipController::class, 'studentOffers'])->middleware('throttle:60,1');
        Route::post('/student/internships/{offer}/apply', [App\Http\Controllers\Api\InternshipController::class, 'studentApply'])->middleware('throttle:10,1');
    });
    Route::middleware('role:admin|hr_manager|academic_manager')->prefix('internships')->group(function () {
        Route::get('/companies', [App\Http\Controllers\Api\InternshipController::class, 'companies'])->middleware('throttle:60,1');
        Route::post('/companies', [App\Http\Controllers\Api\InternshipController::class, 'storeCompany'])->middleware('throttle:30,1');
        Route::put('/companies/{company}', [App\Http\Controllers\Api\InternshipController::class, 'updateCompany'])->middleware('throttle:30,1');
        Route::get('/offers', [App\Http\Controllers\Api\InternshipController::class, 'offers'])->middleware('throttle:60,1');
        Route::post('/offers', [App\Http\Controllers\Api\InternshipController::class, 'storeOffer'])->middleware('throttle:30,1');
        Route::put('/offers/{offer}', [App\Http\Controllers\Api\InternshipController::class, 'updateOffer'])->middleware('throttle:30,1');
        Route::get('/offers/{offer}/applications', [App\Http\Controllers\Api\InternshipController::class, 'offerApplications'])->middleware('throttle:60,1');
        Route::patch('/applications/{application}/decision', [App\Http\Controllers\Api\InternshipController::class, 'decide'])->middleware('throttle:60,1');
        Route::post('/applications/{application}/agreement', [App\Http\Controllers\Api\InternshipController::class, 'requestAgreement'])->middleware('throttle:30,1');
    });
    Route::middleware('role:admin|academic_manager')->patch('/internships/agreements/{agreement}/sign', [App\Http\Controllers\Api\InternshipController::class, 'signAgreement'])->middleware('throttle:30,1');
    Route::get('/internships/agreements/{agreement}/document', [App\Http\Controllers\Api\InternshipAgreementDocument::class, 'show'])->middleware('throttle:30,1');
    Route::middleware('role:student')->get('/student/agreements', [App\Http\Controllers\Api\InternshipAgreementDocument::class, 'studentAgreements'])->middleware('throttle:60,1');

    // ── RECRUTEMENT (admin, RH) ──
    Route::middleware('role:admin|hr_manager')->prefix('recruitment')->group(function () {
        Route::get('/offers', [App\Http\Controllers\Api\RecruitmentController::class, 'offers'])->middleware('throttle:60,1');
        Route::post('/offers', [App\Http\Controllers\Api\RecruitmentController::class, 'storeOffer'])->middleware('throttle:30,1');
        Route::put('/offers/{offer}', [App\Http\Controllers\Api\RecruitmentController::class, 'updateOffer'])->middleware('throttle:30,1');
        Route::put('/offers/{offer}/criteria', [App\Http\Controllers\Api\RecruitmentController::class, 'setCriteria'])->middleware('throttle:30,1');
        Route::get('/offers/{offer}/applications', [App\Http\Controllers\Api\RecruitmentController::class, 'applications'])->middleware('throttle:60,1');
        Route::put('/applications/{application}/scores', [App\Http\Controllers\Api\RecruitmentController::class, 'scoreApplication'])->middleware('throttle:60,1');
        Route::get('/applications/{application}/cv', [App\Http\Controllers\Api\RecruitmentController::class, 'downloadCv'])->middleware('throttle:30,1');
        Route::patch('/applications/{application}/status', [App\Http\Controllers\Api\RecruitmentController::class, 'setStatus'])->middleware('throttle:60,1');
        Route::post('/applications/{application}/hire', [App\Http\Controllers\Api\RecruitmentController::class, 'hire'])->middleware('throttle:10,1');
    });

    // ── FENÊTRES DE POINTAGE (paramétrables par le super-admin) ──
    Route::middleware('role:super_admin')->group(function () {
        Route::get('/platform/attendance-window', [App\Http\Controllers\Api\PlatformController::class, 'attendanceWindow'])->middleware('throttle:30,1');
        Route::put('/platform/attendance-window', [App\Http\Controllers\Api\PlatformController::class, 'updateAttendanceWindow'])->middleware('throttle:10,1');
    });

    // ── APPEL ET ABSENCES DES ÉTUDIANTS ──
    Route::middleware('role:admin|academic_manager|teacher')->group(function () {
        Route::get('/attendance-calls/courses', [App\Http\Controllers\Api\StudentAbsenceController::class, 'courses'])->middleware('throttle:60,1');
        Route::get('/attendance-calls/{course}', [App\Http\Controllers\Api\StudentAbsenceController::class, 'roster'])->middleware('throttle:60,1');
        Route::put('/attendance-calls/{course}', [App\Http\Controllers\Api\StudentAbsenceController::class, 'record'])->middleware('throttle:30,1');
    });
    Route::middleware('role:student')->group(function () {
        Route::get('/student/absences', [App\Http\Controllers\Api\StudentAbsenceController::class, 'mine'])->middleware('throttle:60,1');
        Route::post('/student/absences/{absence}/justify', [App\Http\Controllers\Api\StudentAbsenceController::class, 'justify'])->middleware('throttle:10,1');
    });
    Route::middleware('role:admin|academic_manager|hr_manager')->patch('/student-absences/{absence}/justification', [App\Http\Controllers\Api\StudentAbsenceController::class, 'reviewJustification'])->middleware('throttle:60,1');

    // ── CONFORMITÉ ET PILOTAGE ──
    Route::match(['get', 'put'], '/me/notification-preferences', [App\Http\Controllers\Api\ComplianceController::class, 'notificationPreferences'])->middleware('throttle:30,1');
    Route::get('/me/personal-data', [App\Http\Controllers\Api\ComplianceController::class, 'personalData'])->middleware('throttle:10,1');
    Route::middleware('role:admin|executive')->get('/compliance/absenteeism-alerts', [App\Http\Controllers\Api\ComplianceController::class, 'absenteeismAlerts'])->middleware('throttle:30,1');
    Route::middleware('role:admin')->get('/compliance/audit-export', [App\Http\Controllers\Api\ComplianceController::class, 'auditExport'])->middleware('throttle:5,1');

    // ── DOSSIER D'INSCRIPTION, PAIEMENTS, RENDEZ-VOUS ──
    Route::middleware('role:student')->group(function () {
        Route::get('/student/dossier', [App\Http\Controllers\Api\RegistrationController::class, 'myDossier'])->middleware('throttle:60,1');
        Route::post('/student/dossier/documents', [App\Http\Controllers\Api\RegistrationController::class, 'uploadDocument'])->middleware('throttle:20,1');
        Route::get('/student/payments', [App\Http\Controllers\Api\RegistrationController::class, 'myPayments'])->middleware('throttle:60,1');
        Route::get('/student/appointments', [App\Http\Controllers\Api\RegistrationController::class, 'myAppointments'])->middleware('throttle:60,1');
        Route::post('/student/appointments', [App\Http\Controllers\Api\RegistrationController::class, 'requestAppointment'])->middleware('throttle:5,1');
    });
    Route::middleware('role:admin|hr_manager|academic_manager|accountant')->group(function () {
        Route::get('/students/{student}/dossier', [App\Http\Controllers\Api\RegistrationController::class, 'dossier'])->middleware('throttle:60,1');
        Route::get('/student-documents/{document}/file', [App\Http\Controllers\Api\RegistrationController::class, 'documentFile'])->middleware('throttle:30,1');
        Route::get('/appointments', [App\Http\Controllers\Api\RegistrationController::class, 'appointments'])->middleware('throttle:60,1');
        Route::get('/finance/fees', [App\Http\Controllers\Api\RegistrationController::class, 'fees'])->middleware('throttle:60,1');
    });
    Route::middleware('role:admin|hr_manager|academic_manager')->patch('/student-documents/{document}/review', [App\Http\Controllers\Api\RegistrationController::class, 'reviewDocument'])->middleware('throttle:60,1');
    Route::middleware('role:admin|hr_manager|accountant')->post('/students/{student}/payments', [App\Http\Controllers\Api\RegistrationController::class, 'recordPayment'])->middleware('throttle:60,1');
    Route::middleware('role:admin|hr_manager|accountant')->put('/finance/fees', [App\Http\Controllers\Api\RegistrationController::class, 'updateFees'])->middleware('throttle:20,1');
    Route::middleware('role:admin|hr_manager|academic_manager|accountant')->patch('/appointments/{appointment}', [App\Http\Controllers\Api\RegistrationController::class, 'updateAppointment'])->middleware('throttle:60,1');

    // ── PLATEFORME (super-administrateur) ──
    Route::middleware('role:super_admin')->prefix('platform')->group(function () {
        Route::get('/overview', [App\Http\Controllers\Api\PlatformController::class, 'overview'])->middleware('throttle:30,1');
        Route::get('/establishment', [App\Http\Controllers\Api\PlatformController::class, 'show'])->middleware('throttle:30,1');
        Route::put('/establishment', [App\Http\Controllers\Api\PlatformController::class, 'update'])->middleware('throttle:10,1');
        Route::get('/admins', [App\Http\Controllers\Api\PlatformController::class, 'admins'])->middleware('throttle:30,1');
        Route::post('/admins', [App\Http\Controllers\Api\PlatformController::class, 'createAdmin'])->middleware('throttle:10,1');
        Route::patch('/admins/{user}/toggle', [App\Http\Controllers\Api\PlatformController::class, 'toggleAdmin'])->middleware('throttle:20,1');
    });

    // ── SURVEILLANCE SUR SITE (surveillants, enseignants désignés, admin, chef d'UFR) ──
    Route::get('/surveillance/mine', [App\Http\Controllers\Api\SurveillanceController::class, 'mine'])->middleware('throttle:60,1');
    Route::get('/surveillance/exams/{exam}/seats', [App\Http\Controllers\Api\SurveillanceController::class, 'seats'])->middleware('throttle:60,1');
    Route::post('/surveillance/exams/{exam}/check-in', [App\Http\Controllers\Api\SurveillanceController::class, 'checkIn'])->middleware('throttle:10,1');
    Route::get('/surveillance/exams/{exam}/incidents', [App\Http\Controllers\Api\SurveillanceController::class, 'incidents'])->middleware('throttle:60,1');
    Route::post('/surveillance/exams/{exam}/incidents', [App\Http\Controllers\Api\SurveillanceController::class, 'reportIncident'])->middleware('throttle:20,1');

    // ── EXAMENS : PLAN DE SALLE, SURVEILLANTS, CONVOCATIONS ──
    // « mine » est déclaré avant la route avec paramètre {exam} pour ne pas être capturé par elle
    Route::get('/exam-planning/mine', [App\Http\Controllers\Api\ExamPlanningController::class, 'mine'])->middleware('throttle:60,1');
    Route::middleware('role:student')->get('/student/convocations', [App\Http\Controllers\Api\ExamPlanningController::class, 'convocations'])->middleware('throttle:60,1');
    Route::middleware('role:admin|academic_manager|hr_manager')->group(function () {
        Route::get('/exam-planning', [App\Http\Controllers\Api\ExamPlanningController::class, 'index'])->middleware('throttle:60,1');
        Route::get('/exam-planning/candidates', [App\Http\Controllers\Api\ExamPlanningController::class, 'candidates'])->middleware('throttle:30,1');
        Route::get('/exam-planning/{exam}', [App\Http\Controllers\Api\ExamPlanningController::class, 'plan'])->middleware('throttle:60,1');
        Route::post('/exam-planning/{exam}/seats', [App\Http\Controllers\Api\ExamPlanningController::class, 'generateSeats'])->middleware('throttle:10,1');
        Route::put('/exam-planning/{exam}/invigilators', [App\Http\Controllers\Api\ExamPlanningController::class, 'setInvigilators'])->middleware('throttle:30,1');
    });

    // ── NOTES PAR MATIÈRE & TABLEAU DE BORD DÉCISIONNEL ──
    Route::get('/grades/subjects', [App\Http\Controllers\Api\CourseGradeController::class, 'subjects'])->middleware('role:admin|academic_manager|teacher')->middleware('throttle:60,1');
    Route::middleware('role:admin|academic_manager|teacher')->group(function () {
        Route::get('/grades', [App\Http\Controllers\Api\CourseGradeController::class, 'index'])->middleware('throttle:60,1');
        Route::put('/grades', [App\Http\Controllers\Api\CourseGradeController::class, 'save'])->middleware('throttle:30,1');
    });
    Route::middleware('role:admin|academic_manager')->post('/grades/publish', [App\Http\Controllers\Api\CourseGradeController::class, 'publish'])->middleware('throttle:10,1');
    Route::middleware('role:admin|executive')->get('/dashboards/executive', [App\Http\Controllers\Api\DirectionController::class, 'index'])->middleware('throttle:30,1');

    // ── ÉTUDIANTS, SCOLARITÉ & RÉINSCRIPTIONS ──
    Route::middleware('role:student')->group(function () {
        Route::get('/student/timetable', [App\Http\Controllers\Api\StudentController::class, 'timetable'])->middleware('throttle:60,1');
        Route::get('/student/documents/enrollment-certificate', [App\Http\Controllers\Api\StudentController::class, 'enrollmentCertificate'])->middleware('throttle:20,1');
        Route::get('/student/me', [App\Http\Controllers\Api\StudentController::class, 'me'])->middleware('throttle:60,1');
        Route::post('/student/reenrollments', [App\Http\Controllers\Api\ReenrollmentController::class, 'store'])->middleware('throttle:5,1');
    });
    Route::middleware('role:admin|hr_manager|academic_manager|accountant')->get('/students', [App\Http\Controllers\Api\StudentController::class, 'index'])->middleware('throttle:60,1');
    Route::middleware('role:admin|hr_manager')->post('/students', [App\Http\Controllers\Api\StudentController::class, 'store'])->middleware('throttle:20,1');
    Route::middleware('role:admin|hr_manager|accountant')->patch('/students/{student}/financial-status', [App\Http\Controllers\Api\StudentController::class, 'updateFinancialStatus'])->middleware('throttle:30,1');
    Route::middleware('role:admin|hr_manager|academic_manager')->group(function () {
        Route::get('/reenrollments', [App\Http\Controllers\Api\ReenrollmentController::class, 'index'])->middleware('throttle:60,1');
        Route::patch('/reenrollments/{reenrollment}/review', [App\Http\Controllers\Api\ReenrollmentController::class, 'review'])->middleware('throttle:30,1');
    });

    // Disponibilités enseignants (now in the attendance group above)
});

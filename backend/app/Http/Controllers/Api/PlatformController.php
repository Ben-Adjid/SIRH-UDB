<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use App\Services\UserCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Console plateforme (super-administrateur) : identité de l'établissement,
 * comptes administrateurs de l'établissement, vue d'ensemble.
 * Un déploiement = un établissement : le super-admin configure cette instance.
 */
class PlatformController extends Controller
{
    public function __construct(private UserCreationService $userCreation)
    {
    }

    /** Identité publique (utilisée avant connexion : accueil, login). */
    public function publicEstablishment(): JsonResponse
    {
        $establishment = AppSetting::establishment();

        return response()->json([
            'name' => $establishment['name'],
            'short_name' => $establishment['short_name'],
        ]);
    }

    public function show(): JsonResponse
    {
        return response()->json(['establishment' => AppSetting::establishment()]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'short_name' => 'required|string|max:20',
            'address' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'support_email' => 'nullable|email|max:255',
        ]);

        $before = AppSetting::establishment();
        foreach ($validated as $key => $value) {
            AppSetting::put('establishment.' . $key, $value ?? '');
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'update',
            'model' => 'establishment',
            'model_id' => null,
            'old_values' => $before,
            'new_values' => $validated,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['message' => 'Établissement mis à jour', 'establishment' => AppSetting::establishment()]);
    }

    /** Comptes administrateurs de l'établissement. */
    public function admins(): JsonResponse
    {
        $admins = User::whereHas('roles', fn($q) => $q->where('name', 'admin'))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'status']);

        return response()->json(['data' => $admins]);
    }

    /** Création du compte administrateur de l'établissement (activation par e-mail). */
    public function createAdmin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
        ]);

        $result = $this->userCreation->createUser($validated, 'admin');

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'create',
            'model' => 'admin_account',
            'model_id' => $result['user']->id,
            'new_values' => ['email' => $validated['email'], 'name' => $validated['name']],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['message' => 'Compte administrateur créé. Un e-mail d\'activation a été envoyé.'], 201);
    }

    /** Activation ou désactivation d'un compte administrateur. Le dernier actif ne peut pas être désactivé. */
    public function toggleAdmin(Request $request, User $user): JsonResponse
    {
        if (!$user->hasRole('admin')) {
            return response()->json(['message' => "Ce compte n'est pas un administrateur de l'établissement."], 422);
        }

        $activating = $user->status !== 'active';
        if (!$activating) {
            $otherActiveAdmins = User::where('id', '!=', $user->id)
                ->where('status', 'active')
                ->whereHas('roles', fn($q) => $q->where('name', 'admin'))
                ->count();
            if ($otherActiveAdmins === 0) {
                return response()->json(['message' => 'Impossible de désactiver le dernier administrateur actif.'], 422);
            }
        }

        $user->update(['status' => $activating ? 'active' : 'inactive']);
        if (!$activating) {
            $user->tokens()->delete();
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $activating ? 'activate' : 'deactivate',
            'model' => 'admin_account',
            'model_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['message' => $activating ? 'Compte réactivé' : 'Compte désactivé', 'status' => $user->status]);
    }

    /** Fenêtres de pointage : minutes avant le cours et tolérance de retard. */
    public function attendanceWindow(): JsonResponse
    {
        return response()->json([
            'check_in_early_minutes' => (int) AppSetting::get('attendance.check_in_early_minutes', '15'),
            'late_threshold_minutes' => (int) AppSetting::get('attendance.late_threshold_minutes', '15'),
        ]);
    }

    public function updateAttendanceWindow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'check_in_early_minutes' => 'required|integer|min:0|max:120',
            'late_threshold_minutes' => 'required|integer|min:0|max:120',
        ]);

        $before = ['check_in_early_minutes' => AppSetting::get('attendance.check_in_early_minutes', '15'), 'late_threshold_minutes' => AppSetting::get('attendance.late_threshold_minutes', '15')];
        AppSetting::put('attendance.check_in_early_minutes', (string) $validated['check_in_early_minutes']);
        AppSetting::put('attendance.late_threshold_minutes', (string) $validated['late_threshold_minutes']);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'update',
            'model' => 'attendance_window',
            'model_id' => null,
            'old_values' => $before,
            'new_values' => $validated,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['message' => 'Fenêtres de pointage mises à jour', 'window' => $validated]);
    }

    /** Indicateurs globaux de l'instance. */
    public function overview(): JsonResponse
    {
        $byRole = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->selectRaw('roles.name as name, count(*) as c')
            ->groupBy('roles.name')
            ->pluck('c', 'name');

        return response()->json([
            'establishment' => AppSetting::establishment(),
            'users' => User::count(),
            'users_by_role' => $byRole,
            'students_active' => Student::where('status', 'active')->count(),
            'teachers_active' => Teacher::where('status', 'active')->count(),
            'ufrs' => Ufr::count(),
            'audit_entries' => AuditLog::count(),
        ]);
    }
}

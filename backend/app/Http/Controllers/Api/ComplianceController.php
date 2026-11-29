<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\CourseGrade;
use App\Models\InternshipApplication;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Services\AbsenteeismAlertService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Conformité et pilotage : alertes d'absentéisme, export du journal d'audit,
 * export des données personnelles de l'utilisateur connecté (droit d'accès).
 */
class ComplianceController extends Controller
{
    /** Enseignants dépassant le seuil d'absentéisme (admin et direction). */
    public function absenteeismAlerts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:7|max:365',
            'threshold' => 'nullable|numeric|min:1|max:100',
        ]);

        return response()->json([
            'days' => $validated['days'] ?? 30,
            'threshold' => $validated['threshold'] ?? 20,
            'data' => AbsenteeismAlertService::compute($validated['days'] ?? 30, (float) ($validated['threshold'] ?? 20)),
        ]);
    }

    /** Export CSV du journal d'audit sur une période (admin uniquement). */
    public function auditExport(Request $request): StreamedResponse|JsonResponse
    {
        $validated = $request->validate([
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);

        $from = Carbon::parse($validated['from'])->startOfDay();
        $to = Carbon::parse($validated['to'])->endOfDay();
        if ($from->diffInDays($to) > 366) {
            return response()->json(['message' => 'La période ne doit pas dépasser un an.'], 422);
        }

        $filename = 'journal-audit-' . $from->toDateString() . '-' . $to->toDateString() . '.csv';

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM pour Excel
            fputcsv($out, ['date', 'utilisateur_id', 'action', 'modele', 'modele_id', 'adresse_ip']);
            AuditLog::whereBetween('created_at', [$from, $to])
                ->orderBy('created_at')
                ->chunk(500, function ($logs) use ($out) {
                    foreach ($logs as $log) {
                        fputcsv($out, [
                            $log->created_at?->toDateTimeString(),
                            $log->user_id,
                            $log->action,
                            $log->model,
                            $log->model_id,
                            $log->ip_address,
                        ]);
                    }
                });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Préférence d'envoi des e-mails de notification (désactivable à tout moment). */
    public function notificationPreferences(Request $request): JsonResponse
    {
        if ($request->isMethod('put') || $request->isMethod('patch')) {
            $validated = $request->validate(['email_notifications' => 'required|boolean']);
            $request->user()->update(['email_notifications' => $validated['email_notifications']]);
        }

        return response()->json(['email_notifications' => (bool) $request->user()->fresh()->email_notifications]);
    }
    /** Données personnelles de l'utilisateur connecté (accès et portabilité). */
    public function personalData(Request $request): JsonResponse
    {
        $user = $request->user();
        $student = Student::where('user_id', $user->id)->first();

        $data = [
            'generated_at' => now()->toDateTimeString(),
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'address' => $user->address,
                'roles' => $user->getRoleNames()->values(),
                'account_status' => $user->status,
            ],
        ];

        if ($student) {
            $year = AcademicYear::where('is_active', true)->first();
            $data['student'] = [
                'matricule' => $student->matricule,
                'level' => $student->level,
                'status' => $student->status,
                'financial_status' => $student->financial_status,
                'reenrollments' => ReenrollmentRequest::where('student_id', $student->id)
                    ->get(['academic_year_id', 'level', 'status', 'submitted_at'])
                    ->all(),
                'published_grades' => CourseGrade::with('subject:id,name')
                    ->where('student_id', $student->id)
                    ->where('status', 'published')
                    ->when($year, fn($q) => $q->where('academic_year_id', $year->id))
                    ->get()
                    ->map(fn($g) => ['subject' => $g->subject?->name, 'semester' => $g->semester, 'score' => $g->score])
                    ->all(),
                'internship_applications' => InternshipApplication::with('offer:id,title')
                    ->where('student_id', $student->id)
                    ->get()
                    ->map(fn($a) => ['offer' => $a->offer?->title, 'status' => $a->status])
                    ->all(),
            ];
        }

        return response()->json($data);
    }
}

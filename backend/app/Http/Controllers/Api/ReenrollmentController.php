<?php

namespace App\Http\Controllers\Api;

use App\Services\EmailNotifier;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReenrollmentController extends Controller
{
    /** Demande de réinscription de l'étudiant connecté pour l'année active. */
    public function store(Request $request): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }
        if ($student->status !== 'active') {
            return response()->json(['message' => "Votre dossier n'est pas actif : réinscription impossible."], 422);
        }

        $year = AcademicYear::where('is_active', true)->first();
        if (!$year) {
            return response()->json(['message' => 'Aucune année académique active : les réinscriptions ne sont pas ouvertes.'], 422);
        }

        $alreadyRequested = ReenrollmentRequest::where('student_id', $student->id)
            ->where('academic_year_id', $year->id)
            ->whereIn('status', ['submitted', 'approved'])
            ->exists();
        if ($alreadyRequested) {
            return response()->json(['message' => 'Une demande de réinscription est déjà en cours ou validée pour cette année.'], 422);
        }

        $validated = $request->validate([
            'level' => ['required', 'string', Rule::in(['L1', 'L2', 'L3', 'M1', 'M2'])],
        ]);

        $reenrollment = ReenrollmentRequest::create([
            'student_id' => $student->id,
            'academic_year_id' => $year->id,
            'level' => $validated['level'],
            'status' => 'submitted',
            'submitted_at' => now(),
        ]);

        return response()->json(['message' => 'Demande de réinscription envoyée', 'id' => $reenrollment->id], 201);
    }

    /** Liste des demandes, avec le statut administratif de chaque étudiant. */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'nullable|string|in:submitted,approved,rejected',
        ]);

        $query = ReenrollmentRequest::with(['student.user', 'academicYear'])->latest('submitted_at');
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $items = $query->limit(200)->get()->map(fn($r) => [
            'id' => $r->id,
            'student_id' => $r->student_id,
            'student_name' => $r->student?->user?->name,
            'matricule' => $r->student?->matricule,
            'academic_year' => $r->academicYear?->name,
            'level' => $r->level,
            'status' => $r->status,
            'submitted_at' => $r->submitted_at?->toDateTimeString(),
            'review_note' => $r->review_note,
            'administrative_status' => $r->student?->administrativeStatus(),
        ]);

        return response()->json(['data' => $items]);
    }

    /** Validation ou rejet d'une demande par la scolarité. */
    public function review(Request $request, ReenrollmentRequest $reenrollment): JsonResponse
    {
        if ($reenrollment->status !== 'submitted') {
            return response()->json(['message' => 'Cette demande a déjà été traitée.'], 422);
        }

        $validated = $request->validate([
            'decision' => 'required|string|in:approve,reject',
            'review_note' => 'required_if:decision,reject|nullable|string|max:500',
        ]);

        // Validation : dossier complet, puis paiement enregistré au guichet quand les frais sont configurés
        if ($validated['decision'] === 'approve') {
            $student = $reenrollment->student()->first();
            $dossier = $student->dossierStatus();
            if (!$dossier['complete']) {
                $labels = array_map(fn($t) => \App\Models\StudentDocument::TYPES[$t] ?? $t, array_merge($dossier['missing'], $dossier['pending']));
                return response()->json(['message' => 'Dossier incomplet : ' . implode(', ', $labels) . '.'], 422);
            }
            if ($student->feeForLevel() !== null && $student->totalPaid() <= 0) {
                return response()->json(['message' => 'Aucun paiement enregistré : le paiement doit être fait au guichet avant la validation.'], 422);
            }
        }
        $approved = $validated['decision'] === 'approve';
        $reenrollment->update([
            'status' => $approved ? 'approved' : 'rejected',
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_note' => $validated['review_note'] ?? null,
        ]);

        $student = $reenrollment->student()->with('user')->first();
        NotificationService::send(
            $student->user_id,
            $approved ? 'Réinscription validée' : 'Réinscription refusée',
            $approved
                ? 'Votre réinscription pour ' . $reenrollment->academicYear?->name . ' a été validée.'
                : 'Votre demande de réinscription a été refusée. Motif : ' . ($validated['review_note'] ?? '—'),
            $approved ? 'success' : 'warning'
        );

        EmailNotifier::toUser($student->user, $approved ? 'Réinscription validée' : 'Réinscription refusée', $approved ? 'Votre réinscription pour ' . $reenrollment->academicYear?->name . ' a été validée.' : 'Votre demande de réinscription a été refusée. Motif : ' . ($validated['review_note'] ?? '—'));

        return response()->json(['message' => $approved ? 'Demande validée' : 'Demande refusée']);
    }
}

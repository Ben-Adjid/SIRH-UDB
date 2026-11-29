<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CourseGrade;
use App\Models\Schedule;
use App\Models\Student;
use App\Services\UserCreationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    private const LEVELS = ['L1', 'L2', 'L3', 'M1', 'M2'];

    public function __construct(private UserCreationService $userCreation)
    {
    }

    private function format(Student $student): array
    {
        return [
            'id' => $student->id,
            'name' => $student->user?->name,
            'email' => $student->user?->email,
            'matricule' => $student->matricule,
            'level' => $student->level,
            'ufr_name' => $student->ufr?->name,
            'status' => $student->status,
            'financial_status' => $student->effectiveFinancialStatus(),
            'financial_label' => Student::FINANCIAL_STATUSES[$student->effectiveFinancialStatus()] ?? $student->effectiveFinancialStatus(),
            'tuition' => [
                'fee' => $student->feeForLevel(),
                'paid' => $student->totalPaid(),
                'balance' => $student->feeForLevel() !== null ? max(0, $student->feeForLevel() - $student->totalPaid()) : null,
            ],
            'dossier' => $student->dossierStatus(),
            'financial_note' => $student->financial_note,
            'financial_updated_at' => $student->financial_updated_at?->toDateTimeString(),
            'administrative_status' => $student->administrativeStatus(),
        ];
    }

    /** Liste des étudiants avec leur statut administratif (scolarité, comptabilité, RH). */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => 'nullable|string|max:100',
            'financial_status' => 'nullable|string|in:' . implode(',', array_keys(Student::FINANCIAL_STATUSES)),
            'level' => 'nullable|string|in:' . implode(',', self::LEVELS),
        ]);

        $query = Student::with(['user', 'ufr'])->orderBy('matricule');

        if (!empty($validated['q'])) {
            $term = '%' . $validated['q'] . '%';
            $query->where(function ($q) use ($term) {
                $q->where('matricule', 'like', $term)
                    ->orWhereHas('user', fn($u) => $u->where('name', 'like', $term));
            });
        }
        if (!empty($validated['financial_status'])) {
            $query->where('financial_status', $validated['financial_status']);
        }
        if (!empty($validated['level'])) {
            $query->where('level', $validated['level']);
        }

        $students = $query->paginate(25);

        return response()->json([
            'data' => $students->getCollection()->map(fn($s) => $this->format($s))->values(),
            'meta' => [
                'total' => $students->total(),
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
            ],
        ]);
    }

    /** Création d'un étudiant : compte utilisateur (activation par e-mail) + fiche étudiant. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'matricule' => 'required|string|max:30|unique:students,matricule',
            'level' => ['required', 'string', Rule::in(self::LEVELS)],
            'ufr_id' => 'nullable|integer|exists:ufrs,id',
        ]);

        try {
            $result = $this->userCreation->createUser($validated, 'student');
            $student = Student::create([
                'user_id' => $result['user']->id,
                'matricule' => $validated['matricule'],
                'level' => $validated['level'],
                'ufr_id' => $validated['ufr_id'] ?? null,
                'status' => 'active',
                'financial_status' => 'non_renseigne',
            ]);
        } catch (\Throwable $e) {
            Log::error('Student creation failed', ['error' => $e->getMessage()]);
            return response()->json(['message' => "Impossible de créer l'étudiant."], 500);
        }

        return response()->json([
            'message' => 'Étudiant créé',
            'student' => $this->format($student->fresh(['user', 'ufr'])),
        ], 201);
    }

    /** Espace étudiant : sa fiche, son statut administratif et ses demandes de réinscription. */
    public function me(): JsonResponse
    {
        $student = Student::with(['user', 'ufr'])->where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $requests = $student->reenrollments()->with('academicYear')->latest()->get()->map(fn($r) => [
            'id' => $r->id,
            'academic_year' => $r->academicYear?->name,
            'level' => $r->level,
            'status' => $r->status,
            'submitted_at' => $r->submitted_at?->toDateTimeString(),
            'reviewed_at' => $r->reviewed_at?->toDateTimeString(),
            'review_note' => $r->review_note,
        ]);

        $year = AcademicYear::where('is_active', true)->first();
        $published = CourseGrade::with('subject')
            ->where('student_id', $student->id)
            ->where('status', 'published')
            ->when($year, fn($q) => $q->where('academic_year_id', $year->id))
            ->get();
        $semesters = [];
        foreach (['S1', 'S2'] as $semester) {
            $rows = $published->where('semester', $semester)->values();
            $semesters[$semester] = [
                'average' => $this->weightedAverage($rows),
                'subjects' => $rows->map(fn($g) => [
                    'subject' => $g->subject?->name,
                    'score' => (float) $g->score,
                    'credits' => (int) ($g->subject?->credit_hours ?? 1),
                ])->values(),
            ];
        }

        return response()->json([
            'student' => $this->format($student),
            'reenrollments' => $requests,
            'grades' => [
                'academic_year' => $year?->name,
                'pass_mark' => 10,
                'semesters' => $semesters,
                'overall' => $this->weightedAverage($published),
            ],
        ]);
    }

    /** Moyenne pondérée par les crédits (null si aucune note). */
    private function weightedAverage($rows): ?float
    {
        $weighted = 0;
        $credits = 0;
        foreach ($rows as $g) {
            $weight = max(1, (int) ($g->subject?->credit_hours ?? 1));
            $weighted += (float) $g->score * $weight;
            $credits += $weight;
        }
        return $credits > 0 ? round($weighted / $credits, 2) : null;
    }

    /** Emploi du temps hebdomadaire : cours du niveau et de l'UFR de l'étudiant, année active. */
    public function timetable(): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $year = AcademicYear::where('is_active', true)->first();
        $days = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

        $courses = Schedule::with(['subject', 'teacher.user', 'classroom'])
            ->where('type', 'course')
            ->where('is_archived', false)
            ->where('level', $student->level)
            ->when($year, fn($q) => $q->where('academic_year_id', $year->id))
            ->whereHas('subject', fn($q) => $q->where('ufr_id', $student->ufr_id))
            ->get()
            ->map(fn($s) => [
                'day' => $s->day_of_week,
                'start_time' => substr((string) $s->start_time, 0, 5),
                'end_time' => substr((string) $s->end_time, 0, 5),
                'subject' => $s->subject?->name,
                'teacher' => $s->teacher?->user?->name,
                'room' => $s->classroom?->name,
            ])
            ->sortBy([['day', 'asc'], ['start_time', 'asc']])
            ->values();

        return response()->json([
            'academic_year' => $year?->name,
            'days' => $days,
            'data' => $courses,
        ]);
    }

    /** Attestation de scolarité : disponible une fois la réinscription validée pour l'année active. */
    public function enrollmentCertificate(): JsonResponse
    {
        $student = Student::with(['user', 'ufr'])->where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $year = AcademicYear::where('is_active', true)->first();
        $enrolled = $year && $student->reenrollments()
            ->where('academic_year_id', $year->id)
            ->where('status', 'approved')
            ->exists();

        if (!$enrolled) {
            return response()->json(['message' => 'Attestation indisponible : réinscription non validée pour l\'année en cours.'], 422);
        }

        return response()->json([
            'student' => [
                'name' => $student->user?->name,
                'matricule' => $student->matricule,
                'level' => $student->level,
                'ufr' => $student->ufr?->name,
            ],
            'academic_year' => $year->name,
            'issued_at' => now()->toDateString(),
        ]);
    }

    /** Mise à jour de la situation financière (saisie manuelle, sans paiement en ligne). */
    public function updateFinancialStatus(Request $request, Student $student): JsonResponse
    {
        if ($student->feeForLevel() !== null) {
            return response()->json(['message' => 'La situation financière est calculée à partir des paiements enregistrés au guichet.'], 422);
        }

        $validated = $request->validate([
            'financial_status' => 'required|string|in:' . implode(',', array_keys(Student::FINANCIAL_STATUSES)),
            'financial_note' => 'nullable|string|max:500',
        ]);

        $student->update([
            'financial_status' => $validated['financial_status'],
            'financial_note' => $validated['financial_note'] ?? null,
            'financial_updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'Situation financière mise à jour',
            'student' => $this->format($student->fresh(['user', 'ufr'])),
        ]);
    }
}

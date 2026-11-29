<?php

namespace App\Http\Controllers\Api;

use App\Services\EmailNotifier;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CourseGrade;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Notes par matière : saisie par l'enseignant (brouillon), publication par la scolarité,
 * consultation par l'étudiant (uniquement les notes publiées).
 */
class CourseGradeController extends Controller
{
    private function activeYear(): ?AcademicYear
    {
        return AcademicYear::where('is_active', true)->first();
    }

    /** Matières accessibles à l'utilisateur. */
    private function accessibleSubjectIds(User $user): ?array
    {
        if ($user->hasRole('admin')) {
            return null; // pas de restriction
        }
        if ($user->hasRole('academic_manager')) {
            $ufrIds = Ufr::where('head_id', $user->id)->pluck('id');
            return Subject::whereIn('ufr_id', $ufrIds)->pluck('id')->all();
        }
        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher) {
            return Schedule::where('teacher_id', $teacher->id)->whereNotNull('subject_id')->distinct()->pluck('subject_id')->all();
        }
        return [];
    }

    private function canAccessSubject(User $user, Subject $subject): bool
    {
        $ids = $this->accessibleSubjectIds($user);
        return $ids === null || in_array($subject->id, $ids, true);
    }

    /** Étudiants concernés par une matière : même niveau et même UFR. */
    private function cohortFor(Subject $subject)
    {
        return Student::with('user')
            ->where('level', $subject->level)
            ->where('ufr_id', $subject->ufr_id)
            ->where('status', 'active')
            ->orderBy('matricule');
    }

    /** Matières que l'utilisateur peut noter. */
    public function subjects(): JsonResponse
    {
        $ids = $this->accessibleSubjectIds(auth()->user());
        $query = Subject::with('ufr')->orderBy('name');
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return response()->json([
            'data' => $query->get()->map(fn($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'level' => $s->level,
                'ufr_name' => $s->ufr?->name,
                'credit_hours' => $s->credit_hours,
            ])->values(),
        ]);
    }

    /** Liste des étudiants d'une matière avec leur note du semestre. */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => 'required|integer|exists:subjects,id',
            'semester' => ['required', Rule::in(CourseGrade::SEMESTERS)],
        ]);

        $subject = Subject::findOrFail($validated['subject_id']);
        if (!$this->canAccessSubject($request->user(), $subject)) {
            return response()->json(['message' => 'Vous ne pouvez pas consulter les notes de cette matière.'], 403);
        }

        $year = $this->activeYear();
        if (!$year) {
            return response()->json(['message' => 'Aucune année académique active.'], 422);
        }

        $grades = CourseGrade::where('subject_id', $subject->id)
            ->where('academic_year_id', $year->id)
            ->where('semester', $validated['semester'])
            ->get()
            ->keyBy('student_id');

        $students = $this->cohortFor($subject)->get()->map(function (Student $s) use ($grades) {
            $g = $grades->get($s->id);
            return [
                'student_id' => $s->id,
                'name' => $s->user?->name,
                'matricule' => $s->matricule,
                'score' => $g?->score !== null ? (float) $g->score : null,
                'status' => $g?->status ?? 'none',
            ];
        })->values();

        return response()->json([
            'subject' => ['id' => $subject->id, 'name' => $subject->name, 'level' => $subject->level],
            'semester' => $validated['semester'],
            'academic_year' => $year->name,
            'students' => $students,
            'published' => $students->where('status', 'published')->count() > 0,
        ]);
    }

    /** Saisie ou correction des notes en brouillon par l'enseignant. */
    public function save(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => 'required|integer|exists:subjects,id',
            'semester' => ['required', Rule::in(CourseGrade::SEMESTERS)],
            'grades' => 'required|array|min:1',
            'grades.*.student_id' => 'required|integer|exists:students,id',
            'grades.*.score' => 'nullable|numeric|min:0|max:20',
        ]);

        $subject = Subject::findOrFail($validated['subject_id']);
        $user = $request->user();
        if (!$this->canAccessSubject($user, $subject)) {
            return response()->json(['message' => 'Vous ne pouvez pas saisir de notes pour cette matière.'], 403);
        }
        $year = $this->activeYear();
        if (!$year) {
            return response()->json(['message' => 'Aucune année académique active.'], 422);
        }

        $cohort = $this->cohortFor($subject)->pluck('students.id')->all();
        $submitted = collect($validated['grades']);
        if ($submitted->contains(fn($g) => !in_array((int) $g['student_id'], $cohort, true))) {
            return response()->json(['message' => 'Un étudiant ne fait pas partie de cette matière.'], 422);
        }

        $locked = CourseGrade::where('subject_id', $subject->id)
            ->where('academic_year_id', $year->id)
            ->where('semester', $validated['semester'])
            ->where('status', 'published')
            ->whereIn('student_id', $submitted->pluck('student_id'))
            ->exists();
        if ($locked) {
            return response()->json(['message' => 'Certaines notes sont déjà publiées et ne peuvent plus être modifiées.'], 422);
        }

        foreach ($submitted as $row) {
            CourseGrade::updateOrCreate(
                [
                    'student_id' => $row['student_id'],
                    'subject_id' => $subject->id,
                    'academic_year_id' => $year->id,
                    'semester' => $validated['semester'],
                ],
                [
                    'score' => $row['score'] ?? null,
                    'status' => 'draft',
                    'entered_by' => $user->id,
                ]
            );
        }

        return response()->json(['message' => 'Notes enregistrées en brouillon', 'count' => $submitted->count()]);
    }

    /** Publication des notes saisies : réservée à la scolarité. Les étudiants sont notifiés. */
    public function publish(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject_id' => 'required|integer|exists:subjects,id',
            'semester' => ['required', Rule::in(CourseGrade::SEMESTERS)],
        ]);

        $subject = Subject::findOrFail($validated['subject_id']);
        if (!$this->canAccessSubject($request->user(), $subject)) {
            return response()->json(['message' => 'Matière hors de votre périmètre.'], 403);
        }
        $year = $this->activeYear();
        if (!$year) {
            return response()->json(['message' => 'Aucune année académique active.'], 422);
        }

        $pending = CourseGrade::with('student.user')
            ->where('subject_id', $subject->id)
            ->where('academic_year_id', $year->id)
            ->where('semester', $validated['semester'])
            ->where('status', 'draft')
            ->whereNotNull('score')
            ->get();

        if ($pending->isEmpty()) {
            return response()->json(['message' => 'Aucune note en brouillon à publier.'], 422);
        }

        foreach ($pending as $grade) {
            $grade->update(['status' => 'published', 'published_at' => now()]);
            if ($grade->student?->user) {
                EmailNotifier::toUser($grade->student->user, 'Note publiée', 'Votre note de ' . $subject->name . ' (' . $validated['semester'] . ') est disponible sur votre espace.');
            }
            if ($grade->student?->user_id) {
                NotificationService::send(
                    $grade->student->user_id,
                    'Note publiée',
                    'Votre note de ' . $subject->name . ' (' . $validated['semester'] . ') est disponible.',
                    'info'
                );
            }
        }

        return response()->json(['message' => 'Notes publiées', 'count' => $pending->count()]);
    }
}

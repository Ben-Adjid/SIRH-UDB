<?php

namespace App\Http\Controllers\Api;

use App\Services\EmailNotifier;
use AppServicesmailNotifier;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ExamInvigilator;
use App\Models\ExamSeat;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Planification des examens : plan de salle, surveillants et convocations.
 * Un examen est une ligne de `schedules` de type « exam » (date = start_date).
 * Seuls les étudiants en règle administrative reçoivent une place.
 */
class ExamPlanningController extends Controller
{
    private const DAYS = ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    private function activeYearId(): ?int
    {
        return AcademicYear::where('is_active', true)->value('id');
    }

    /** Un examen est gérable par l'admin, ou par le chef d'UFR de la matière. */
    private function canManage(User $user, Schedule $exam): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        if ($user->hasRole('academic_manager')) {
            $ufrIds = Ufr::where('head_id', $user->id)->pluck('id')->all();
            return in_array($exam->subject?->ufr_id, $ufrIds, true);
        }
        return false;
    }

    private function cohort(Schedule $exam)
    {
        return Student::with('user')
            ->where('level', $exam->level)
            ->where('ufr_id', $exam->subject?->ufr_id)
            ->where('status', 'active')
            ->orderBy('matricule')
            ->get();
    }

    private function examsQuery()
    {
        return Schedule::with(['subject', 'classroom', 'teacher.user'])
            ->where('type', 'exam')
            ->where('is_archived', false)
            ->when($this->activeYearId(), fn($q, $id) => $q->where('academic_year_id', $id))
            ->orderBy('start_date')
            ->orderBy('start_time');
    }

    private function describe(Schedule $exam): array
    {
        return [
            'id' => $exam->id,
            'subject' => $exam->subject?->name,
            'level' => $exam->level,
            'exam_type' => $exam->exam_type,
            'date' => $exam->start_date?->toDateString(),
            'start_time' => substr((string) $exam->start_time, 0, 5),
            'end_time' => substr((string) $exam->end_time, 0, 5),
            'room' => $exam->classroom?->name,
            'teacher' => $exam->teacher?->user?->name,
        ];
    }

    /** Liste des examens planifiables (matières de l'UFR pour le chef d'UFR). */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $exams = $this->examsQuery()->get()->filter(fn($e) => $this->canManage($user, $e))->values();

        return response()->json([
            'data' => $exams->map(function (Schedule $exam) {
                $seated = ExamSeat::where('schedule_id', $exam->id)->count();
                return array_merge($this->describe($exam), [
                    'cohort_size' => $this->cohort($exam)->count(),
                    'seated' => $seated,
                    'invigilators' => ExamInvigilator::where('schedule_id', $exam->id)->with('user')->get()
                        ->map(fn($i) => $i->user?->name)->values(),
                ]);
            }),
        ]);
    }

    /** Examens où l'utilisateur est surveillant. */
    public function mine(Request $request): JsonResponse
    {
        $exams = $this->examsQuery()
            ->whereIn('id', ExamInvigilator::where('user_id', $request->user()->id)->pluck('schedule_id'))
            ->get();

        return response()->json(['data' => $exams->map(fn($e) => $this->describe($e))->values()]);
    }

    /** Enseignants et personnels pouvant être désignés surveillants. */
    public function candidates(): JsonResponse
    {
        $users = User::where('status', 'active')
            ->whereHas('roles', fn($q) => $q->whereIn('name', ['teacher', 'academic_manager', 'hr_manager']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json(['data' => $users]);
    }

    /** Plan de salle complet : surveillants, places par salle, étudiants exclus et motif. */
    public function plan(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->canManage($request->user(), $exam)) {
            return response()->json(['message' => 'Examen hors de votre périmètre.'], 403);
        }

        $exam->load(['subject', 'classroom', 'teacher.user']);
        $seats = ExamSeat::with(['student.user', 'classroom'])->where('schedule_id', $exam->id)
            ->orderBy('classroom_id')->orderBy('seat_number')->get();

        $rooms = $seats->groupBy('classroom_id')->map(function ($rows) {
            $room = $rows->first()->classroom;
            return [
                'room' => $room?->name,
                'capacity' => $room?->capacity,
                'seats' => $rows->map(fn($s) => [
                    'seat' => $s->seat_number,
                    'name' => $s->student?->user?->name,
                    'matricule' => $s->student?->matricule,
                ])->values(),
            ];
        })->values();

        $excluded = $this->cohort($exam)->filter(fn($s) => !$seats->contains('student_id', $s->id))
            ->map(fn($s) => [
                'name' => $s->user?->name,
                'matricule' => $s->matricule,
                'reasons' => $s->administrativeStatus()['reasons'],
            ])->values();

        $invigilators = ExamInvigilator::with('user')->where('schedule_id', $exam->id)->get()
            ->map(fn($i) => ['id' => $i->user_id, 'name' => $i->user?->name])->values();

        return response()->json([
            'exam' => $this->describe($exam),
            'invigilators' => $invigilators,
            'rooms' => $rooms,
            'seated' => $seats->count(),
            'excluded' => $excluded,
        ]);
    }

    /**
     * Génère le plan de salle : étudiants en règle triés par matricule,
     * remplissage salle par salle selon la capacité.
     */
    public function generateSeats(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->canManage($request->user(), $exam)) {
            return response()->json(['message' => 'Examen hors de votre périmètre.'], 403);
        }

        $validated = $request->validate([
            'classroom_ids' => 'nullable|array|max:20',
            'classroom_ids.*' => 'integer|exists:classrooms,id',
        ]);

        $roomIds = !empty($validated['classroom_ids']) ? array_values($validated['classroom_ids']) : [$exam->classroom_id];
        $rooms = Classroom::whereIn('id', $roomIds)->get()->sortBy(fn($r) => array_search($r->id, $roomIds))->values();

        $cohort = $this->cohort($exam);
        $eligible = $cohort->filter(fn($s) => $s->administrativeStatus()['in_good_standing'])->values();
        $capacity = $rooms->sum('capacity');

        if ($eligible->isEmpty()) {
            return response()->json(['message' => 'Aucun étudiant en règle administrative pour cet examen.'], 422);
        }
        if ($capacity < $eligible->count()) {
            return response()->json([
                'message' => "Capacité insuffisante : {$capacity} place(s) pour {$eligible->count()} étudiant(s) en règle.",
            ], 422);
        }

        DB::transaction(function () use ($exam, $rooms, $eligible) {
            ExamSeat::where('schedule_id', $exam->id)->delete();
            $queue = $eligible->values();
            $index = 0;
            foreach ($rooms as $room) {
                for ($seat = 1; $seat <= $room->capacity && $index < $queue->count(); $seat++) {
                    ExamSeat::create([
                        'schedule_id' => $exam->id,
                        'student_id' => $queue[$index]->id,
                        'classroom_id' => $room->id,
                        'seat_number' => $seat,
                    ]);
                    $index++;
                }
            }
        });

        // Convocation par e-mail à chaque étudiant placé
        ExamSeat::with(['student.user', 'classroom'])->where('schedule_id', $exam->id)->get()->each(function (ExamSeat $seat) use ($exam) {
            if ($seat->student?->user) {
                EmailNotifier::toUser($seat->student->user, 'Votre convocation : ' . $exam->subject?->name,
                    'Examen : ' . $exam->subject?->name . ' (' . $exam->start_date?->toDateString() . ')' . PHP_EOL
                    . 'Horaire : ' . substr((string) $exam->start_time, 0, 5) . ' – ' . substr((string) $exam->end_time, 0, 5) . PHP_EOL
                    . 'Salle : ' . $seat->classroom?->name . ' · Place : ' . $seat->seat_number . PHP_EOL
                    . 'Consultez votre espace étudiant pour la convocation.');
            }
        });

        return response()->json([
            'message' => 'Plan de salle généré',
            'seated' => $eligible->count(),
            'not_in_good_standing' => $cohort->count() - $eligible->count(),
        ]);
    }

    /** Désignation des surveillants (remplace la liste). Refuse les conflits d'horaire. */
    public function setInvigilators(Request $request, Schedule $exam): JsonResponse
    {
        if (!$this->canManage($request->user(), $exam)) {
            return response()->json(['message' => 'Examen hors de votre périmètre.'], 403);
        }

        $validated = $request->validate([
            'user_ids' => 'present|array|max:30',
            'user_ids.*' => 'integer|distinct|exists:users,id',
        ]);

        $userIds = $validated['user_ids'];
        $conflicts = $this->invigilationConflicts($exam, $userIds);
        if (!empty($conflicts)) {
            return response()->json(['message' => 'Conflits détectés.', 'conflicts' => $conflicts], 422);
        }

        DB::transaction(function () use ($exam, $userIds) {
            ExamInvigilator::where('schedule_id', $exam->id)->whereNotIn('user_id', $userIds)->delete();
            foreach ($userIds as $userId) {
                ExamInvigilator::firstOrCreate(['schedule_id' => $exam->id, 'user_id' => $userId]);
            }
        });

        return response()->json(['message' => 'Surveillants enregistrés', 'count' => count($userIds)]);
    }

    /** Conflits : enseignant de l'examen lui-même, cours à la même heure, autre examen qui chevauche. */
    private function invigilationConflicts(Schedule $exam, array $userIds): array
    {
        $conflicts = [];
        $date = $exam->start_date?->toDateString();
        $dayName = self::DAYS[\Carbon\Carbon::parse($date)->dayOfWeekIso];

        foreach ($userIds as $userId) {
            $user = User::find($userId);
            $name = $user?->name ?? "#{$userId}";

            $teacher = Teacher::where('user_id', $userId)->first();
            if ($teacher && $exam->teacher_id === $teacher->id) {
                $conflicts[] = "{$name} enseigne cet examen et ne peut pas le surveiller.";
            }

            if ($teacher) {
                $course = Schedule::where('teacher_id', $teacher->id)
                    ->where('type', 'course')
                    ->where('is_archived', false)
                    ->where('day_of_week', $dayName)
                    ->where('start_time', '<', $exam->end_time)
                    ->where('end_time', '>', $exam->start_time)
                    ->exists();
                if ($course) {
                    $conflicts[] = "{$name} a un cours le {$dayName} qui chevauche l'examen.";
                }
            }

            $otherExam = Schedule::where('type', 'exam')
                ->where('is_archived', false)
                ->where('id', '!=', $exam->id)
                ->where('start_date', $date)
                ->where('start_time', '<', $exam->end_time)
                ->where('end_time', '>', $exam->start_time)
                ->whereIn('id', ExamInvigilator::where('user_id', $userId)->pluck('schedule_id'))
                ->exists();
            if ($otherExam) {
                $conflicts[] = "{$name} surveille déjà un autre examen à cet horaire.";
            }
        }

        return $conflicts;
    }

    /** Convocation de l'étudiant connecté : uniquement si son dossier est en règle. */
    public function convocations(): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $standing = $student->administrativeStatus();
        if (!$standing['in_good_standing']) {
            return response()->json([
                'in_good_standing' => false,
                'reasons' => $standing['reasons'],
                'data' => [],
            ]);
        }

        $seats = ExamSeat::with(['schedule.subject', 'schedule.classroom'])
            ->where('student_id', $student->id)
            ->get()
            ->filter(fn($s) => $s->schedule && !$s->schedule->is_archived)
            ->sortBy(fn($s) => $s->schedule->start_date?->toDateString() . $s->schedule->start_time)
            ->values();

        return response()->json([
            'in_good_standing' => true,
            'reasons' => [],
            'data' => $seats->map(fn($s) => [
                'subject' => $s->schedule->subject?->name,
                'exam_type' => $s->schedule->exam_type,
                'date' => $s->schedule->start_date?->toDateString(),
                'start_time' => substr((string) $s->schedule->start_time, 0, 5),
                'end_time' => substr((string) $s->schedule->end_time, 0, 5),
                'room' => $s->classroom?->name,
                'seat' => $s->seat_number,
            ])->all(),
        ]);
    }
}

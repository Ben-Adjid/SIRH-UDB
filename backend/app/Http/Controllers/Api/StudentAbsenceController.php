<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use App\Services\EmailNotifier;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Appel des étudiants par séance de cours, suivi des absences et justificatifs.
 */
class StudentAbsenceController extends Controller
{
    private const DAYS = ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    /** Enseignant du cours, chef d'UFR concerné ou administrateur. */
    private function canRecord(User $user, Schedule $course): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        $teacher = Teacher::where('user_id', $user->id)->first();
        if ($teacher && $course->teacher_id === $teacher->id) {
            return true;
        }
        if ($user->hasRole('academic_manager')) {
            return in_array($course->subject?->ufr_id, Ufr::where('head_id', $user->id)->pluck('id')->all(), true);
        }
        return false;
    }

    /** Étudiants concernés par un cours : même niveau et même UFR. */
    private function cohort(Schedule $course)
    {
        return Student::with('user')
            ->where('level', $course->level)
            ->where('ufr_id', $course->subject?->ufr_id)
            ->where('status', 'active')
            ->orderBy('matricule')
            ->get();
    }

    private function sessionDate(Schedule $course, string $date): ?Carbon
    {
        $day = Carbon::parse($date)->startOfDay();
        if ($day->isFuture() || self::DAYS[$day->dayOfWeekIso] !== $course->day_of_week) {
            return null;
        }
        return $day;
    }

    /** Cours de l'utilisateur pour une date donnée (enseignant : ses cours ; admin : tous). */
    public function courses(Request $request): JsonResponse
    {
        $validated = $request->validate(['date' => 'required|date']);
        $day = Carbon::parse($validated['date'])->startOfDay();
        $dayName = self::DAYS[$day->dayOfWeekIso];

        $query = Schedule::with(['subject', 'classroom', 'teacher.user'])
            ->where('type', 'course')
            ->where('is_archived', false)
            ->where('day_of_week', $dayName)
            ->orderBy('start_time');

        $user = $request->user();
        if (!$user->hasRole('admin')) {
            $teacher = Teacher::where('user_id', $user->id)->first();
            $ufrIds = Ufr::where('head_id', $user->id)->pluck('id')->all();
            if (!$teacher && empty($ufrIds)) {
                return response()->json(['data' => []]);
            }
            $query->where(function ($q) use ($teacher, $ufrIds) {
                if ($teacher) {
                    $q->orWhere('teacher_id', $teacher->id);
                }
                if ($ufrIds) {
                    $q->orWhereHas('subject', fn($s) => $s->whereIn('ufr_id', $ufrIds));
                }
            });
        }

        return response()->json([
            'data' => $query->get()->map(fn($c) => [
                'id' => $c->id,
                'subject' => $c->subject?->name,
                'level' => $c->level,
                'teacher' => $c->teacher?->user?->name,
                'room' => $c->classroom?->name,
                'start_time' => substr((string) $c->start_time, 0, 5),
                'end_time' => substr((string) $c->end_time, 0, 5),
                'date_is_session' => $day->isPast() || $day->isToday(),
            ])->values(),
        ]);
    }

    /** Feuille d'appel : chaque étudiant de la cohorte avec son statut pour la date. */
    public function roster(Request $request, Schedule $course): JsonResponse
    {
        if (!$this->canRecord($request->user(), $course)) {
            return response()->json(['message' => 'Ce cours ne fait pas partie de vos enseignements.'], 403);
        }
        $validated = $request->validate(['date' => 'required|date']);
        $date = $this->sessionDate($course, $validated['date']);
        if (!$date) {
            return response()->json(['message' => 'Date invalide : elle doit correspondre au jour du cours et ne pas être future.'], 422);
        }

        $marks = StudentAttendance::where('schedule_id', $course->id)
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('student_id');

        return response()->json([
            'date' => $date->toDateString(),
            'course' => ['id' => $course->id, 'subject' => $course->subject?->name, 'start_time' => substr((string) $course->start_time, 0, 5)],
            'students' => $this->cohort($course)->map(fn($s) => [
                'student_id' => $s->id,
                'name' => $s->user?->name,
                'matricule' => $s->matricule,
                'status' => $marks->get($s->id)?->status,
            ])->values(),
        ]);
    }

    /** Enregistrement de l'appel. Les absents sont notifiés par e-mail. */
    public function record(Request $request, Schedule $course): JsonResponse
    {
        if (!$this->canRecord($request->user(), $course)) {
            return response()->json(['message' => 'Ce cours ne fait pas partie de vos enseignements.'], 403);
        }

        $validated = $request->validate([
            'date' => 'required|date',
            'records' => 'required|array|min:1',
            'records.*.student_id' => 'required|integer|exists:students,id',
            'records.*.status' => ['required', Rule::in(StudentAttendance::STATUSES)],
        ]);

        $date = $this->sessionDate($course, $validated['date']);
        if (!$date) {
            return response()->json(['message' => 'Date invalide : elle doit correspondre au jour du cours et ne pas être future.'], 422);
        }

        $cohortIds = $this->cohort($course)->pluck('id')->all();
        foreach ($validated['records'] as $row) {
            if (!in_array((int) $row['student_id'], $cohortIds, true)) {
                return response()->json(['message' => 'Un étudiant ne fait pas partie de la cohorte de ce cours.'], 422);
            }
        }

        $absentStudents = [];
        DB::transaction(function () use ($course, $date, $validated, $request, &$absentStudents) {
            foreach ($validated['records'] as $row) {
                $existing = StudentAttendance::where('schedule_id', $course->id)
                    ->where('student_id', $row['student_id'])
                    ->whereDate('attendance_date', $date->toDateString())
                    ->first();

                // Une justification déjà acceptée n'est pas écrasée par un nouvel appel
                if ($existing && $existing->justification_status === 'accepted') {
                    $existing->update(['status' => $row['status'], 'recorded_by' => $request->user()->id]);
                    continue;
                }

                if ($existing) {
                    $existing->update(['status' => $row['status'], 'recorded_by' => $request->user()->id]);
                } else {
                    StudentAttendance::create([
                        'schedule_id' => $course->id,
                        'student_id' => $row['student_id'],
                        'attendance_date' => $date->toDateString(),
                        'status' => $row['status'],
                        'recorded_by' => $request->user()->id,
                    ]);
                }

                if ($row['status'] === 'absent') {
                    $absentStudents[] = (int) $row['student_id'];
                }
            }
        });

        foreach (Student::with('user')->whereIn('id', $absentStudents)->get() as $student) {
            if ($student->user) {
                EmailNotifier::toUser(
                    $student->user,
                    'Absence enregistrée : ' . $course->subject?->name,
                    'Vous êtes noté(e) absent(e) au cours de ' . $course->subject?->name . ' du ' . $date->toDateString() . '. Vous pouvez déposer un justificatif depuis votre espace étudiant.'
                );
            }
        }

        return response()->json(['message' => 'Appel enregistré', 'count' => count($validated['records'])]);
    }

    /** Synthèse de l'étudiant connecté : absences par matière, taux et justificatifs. */
    public function mine(): JsonResponse
    {
        $student = Student::where('user_id', auth()->id())->first();
        if (!$student) {
            return response()->json(['message' => 'Aucune fiche étudiant liée à ce compte.'], 404);
        }

        $year = AcademicYear::where('is_active', true)->first();
        $records = StudentAttendance::with('schedule.subject')
            ->where('student_id', $student->id)
            ->when($year, fn($q) => $q->whereHas('schedule', fn($s) => $s->where('academic_year_id', $year->id)))
            ->orderByDesc('attendance_date')
            ->get();

        $total = $records->count();
        $absent = $records->whereIn('status', ['absent'])->count();
        $unjustified = $records->where('status', 'absent')->whereNotIn('justification_status', ['accepted'])->count();

        $bySubject = $records->groupBy(fn($r) => $r->schedule?->subject?->name ?? '—')->map(function ($rows) {
            $n = $rows->count();
            $a = $rows->where('status', 'absent')->count();
            return ['sessions' => $n, 'absent' => $a, 'rate' => $n ? round($a * 100 / $n, 1) : 0];
        });

        return response()->json([
            'academic_year' => $year?->name,
            'summary' => [
                'sessions' => $total,
                'absent' => $absent,
                'unjustified_absent' => $unjustified,
                'rate' => $total ? round($absent * 100 / $total, 1) : 0,
            ],
            'by_subject' => $bySubject,
            'records' => $records->map(fn($r) => [
                'id' => $r->id,
                'date' => $r->attendance_date?->toDateString(),
                'subject' => $r->schedule?->subject?->name,
                'status' => $r->status,
                'justification_status' => $r->justification_status,
                'justification_note' => $r->justification_note,
                'review_note' => $r->review_note,
            ])->values(),
        ]);
    }

    /** Justificatif déposé par l'étudiant pour une absence. */
    public function justify(Request $request, StudentAttendance $absence): JsonResponse
    {
        $student = Student::where('user_id', $request->user()->id)->first();
        if (!$student || $absence->student_id !== $student->id) {
            return response()->json(['message' => 'Absence introuvable.'], 404);
        }
        if ($absence->status !== 'absent') {
            return response()->json(['message' => 'Seule une absence peut être justifiée.'], 422);
        }
        if (in_array($absence->justification_status, ['pending', 'accepted'], true)) {
            return response()->json(['message' => 'Cette absence a déjà un justificatif en cours ou accepté.'], 422);
        }

        $validated = $request->validate(['note' => 'required|string|min:5|max:1000']);
        $absence->update([
            'justification_status' => 'pending',
            'justification_note' => $validated['note'],
            'review_note' => null,
            'justified_at' => now(),
        ]);

        return response()->json(['message' => 'Justificatif transmis à la scolarité']);
    }

    /** Validation ou refus du justificatif (scolarité, chef d'UFR, administrateur). */
    public function reviewJustification(Request $request, StudentAttendance $absence): JsonResponse
    {
        if ($absence->justification_status !== 'pending') {
            return response()->json(['message' => 'Aucun justificatif en attente pour cette absence.'], 422);
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'review_note' => 'required_if:decision,reject|nullable|string|max:500',
        ]);

        $accepted = $validated['decision'] === 'accept';
        $absence->update([
            'justification_status' => $accepted ? 'accepted' : 'rejected',
            'review_note' => $validated['review_note'] ?? null,
        ]);

        $student = $absence->student()->with('user')->first();
        if ($student?->user) {
            EmailNotifier::toUser(
                $student->user,
                $accepted ? 'Justificatif accepté' : 'Justificatif refusé',
                ($accepted ? 'Votre justificatif d\'absence du ' : 'Votre justificatif d\'absence du ') . $absence->attendance_date?->toDateString()
                . ($accepted ? ' a été accepté.' : ' a été refusé. Motif : ' . ($validated['review_note'] ?? '—'))
            );
        }

        return response()->json(['message' => $accepted ? 'Justificatif accepté' : 'Justificatif refusé']);
    }
}

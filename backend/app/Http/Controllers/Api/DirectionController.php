<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\CourseGrade;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Ufr;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Tableau de bord décisionnel (présidence, vice-présidence, doyens).
 * Indicateurs agrégés uniquement : aucune donnée nominative n'est renvoyée.
 */
class DirectionController extends Controller
{
    private const PASS_MARK = 10;

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:7|max:365',
        ]);
        $days = $validated['days'] ?? 30;
        $to = Carbon::today();
        $from = Carbon::today()->subDays($days);
        $year = AcademicYear::where('is_active', true)->first();

        // ── Absentéisme (enseignants uniquement) ──
        $attendanceRows = DB::table('attendances')
            ->leftJoin('teachers', 'teachers.id', '=', 'attendances.teacher_id')
            ->whereNotNull('attendances.teacher_id')
            ->whereNull('attendances.deleted_at')
            ->whereBetween('attendances.attendance_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('attendances.status', ['present', 'late', 'absent', 'half_day'])
            ->selectRaw('teachers.ufr_id as ufr_id, attendances.status as status, count(*) as c')
            ->groupBy('teachers.ufr_id', 'attendances.status')
            ->get();

        $totalAttendance = $attendanceRows->sum('c');
        $absentAttendance = $attendanceRows->where('status', 'absent')->sum('c');
        $absenteeByUfr = [];
        foreach ($attendanceRows->groupBy('ufr_id') as $ufrId => $rows) {
            $total = $rows->sum('c');
            $absenteeByUfr[$ufrId] = [
                'total' => $total,
                'rate' => $total > 0 ? round($rows->where('status', 'absent')->sum('c') * 100 / $total, 1) : null,
            ];
        }

        // ── Réussite (moyenne pondérée par les crédits, année active, notes publiées) ──
        $successByUfr = [];
        $studentsWithGrades = 0;
        $passing = 0;
        if ($year) {
            $grades = CourseGrade::with(['student:id,ufr_id', 'subject:id,credit_hours'])
                ->where('academic_year_id', $year->id)
                ->where('status', 'published')
                ->get()
                ->groupBy('student_id');

            foreach ($grades as $studentGrades) {
                $weighted = 0;
                $credits = 0;
                foreach ($studentGrades as $g) {
                    $weight = max(1, (int) ($g->subject?->credit_hours ?? 1));
                    $weighted += (float) $g->score * $weight;
                    $credits += $weight;
                }
                if ($credits === 0) {
                    continue;
                }
                $average = $weighted / $credits;
                $ufrId = $studentGrades->first()->student?->ufr_id;
                $studentsWithGrades++;
                $isPassing = $average >= self::PASS_MARK;
                $passing += $isPassing ? 1 : 0;

                $successByUfr[$ufrId]['total'] = ($successByUfr[$ufrId]['total'] ?? 0) + 1;
                $successByUfr[$ufrId]['passing'] = ($successByUfr[$ufrId]['passing'] ?? 0) + ($isPassing ? 1 : 0);
            }
        }

        // ── Effectifs et réinscriptions ──
        $reenrollments = ['submitted' => 0, 'approved' => 0, 'rejected' => 0];
        if ($year) {
            $reenrollments = array_merge($reenrollments, ReenrollmentRequest::where('academic_year_id', $year->id)
                ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->all());
        }

        $financial = Student::where('status', 'active')
            ->selectRaw('financial_status, count(*) as c')
            ->groupBy('financial_status')
            ->pluck('c', 'financial_status')
            ->all();

        $studentsByUfr = Student::where('status', 'active')->selectRaw('ufr_id, count(*) as c')->groupBy('ufr_id')->pluck('c', 'ufr_id')->all();
        $teachersByUfr = Teacher::where('status', 'active')->selectRaw('ufr_id, count(*) as c')->groupBy('ufr_id')->pluck('c', 'ufr_id')->all();

        $ufrs = Ufr::orderBy('name')->get()->map(function (Ufr $ufr) use ($absenteeByUfr, $successByUfr, $studentsByUfr, $teachersByUfr) {
            $success = $successByUfr[$ufr->id] ?? null;
            return [
                'id' => $ufr->id,
                'name' => $ufr->name,
                'students' => (int) ($studentsByUfr[$ufr->id] ?? 0),
                'teachers' => (int) ($teachersByUfr[$ufr->id] ?? 0),
                'absenteeism_rate' => $absenteeByUfr[$ufr->id]['rate'] ?? null,
                'success_rate' => $success ? round($success['passing'] * 100 / $success['total'], 1) : null,
            ];
        })->values();

        return response()->json([
            'generated_at' => now()->toDateTimeString(),
            'academic_year' => $year?->name,
            'period_days' => $days,
            'kpis' => [
                'students' => Student::where('status', 'active')->count(),
                'teachers' => Teacher::where('status', 'active')->count(),
                'ufrs' => Ufr::count(),
                'absenteeism_rate' => $totalAttendance > 0 ? round($absentAttendance * 100 / $totalAttendance, 1) : null,
                'attendance_records' => $totalAttendance,
                'success_rate' => $studentsWithGrades > 0 ? round($passing * 100 / $studentsWithGrades, 1) : null,
                'students_with_grades' => $studentsWithGrades,
            ],
            'reenrollments' => $reenrollments,
            'financial' => [
                'a_jour' => (int) ($financial['a_jour'] ?? 0),
                'partiel' => (int) ($financial['partiel'] ?? 0),
                'impaye' => (int) ($financial['impaye'] ?? 0),
                'non_renseigne' => (int) ($financial['non_renseigne'] ?? 0),
            ],
            'ufrs' => $ufrs,
        ]);
    }
}

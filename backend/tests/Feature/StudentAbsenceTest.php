<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentAttendance;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Appel par séance, absences étudiantes, justificatifs.
 */
class StudentAbsenceTest extends TestCase
{
    use RefreshDatabase;

    private Schedule $course;
    private Student $student;
    private Student $outsider;
    private array $teacherHeaders;
    private array $otherTeacherHeaders;
    private array $adminHeaders;
    private array $studentHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $ufr = Ufr::first();
        $teacherUser = User::where('email', 'prof@sirh.local')->firstOrFail();
        $teacher = Teacher::where('user_id', $teacherUser->id)->firstOrFail();
        $teacher->update(['ufr_id' => $ufr->id]);

        $subject = Subject::create(['ufr_id' => $ufr->id, 'name' => 'Absences test', 'code' => 'ABS-1', 'level' => 'L1', 'credit_hours' => 2]);
        $this->course = Schedule::create([
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'classroom_id' => Classroom::firstOrFail()->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'level' => 'L1',
            'semester' => 'S1',
            'type' => 'course',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'day_of_week' => $this->dayName(Carbon::yesterday()),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'status' => 'scheduled',
            'is_archived' => false,
        ]);

        $this->student = $this->makeStudent('ABS-01', 'L1', $ufr->id);
        $this->outsider = $this->makeStudent('ABS-02', 'L2', $ufr->id);

        $this->teacherHeaders = $this->headersFor($teacherUser);
        $this->otherTeacherHeaders = $this->headersFor(User::where('email', 'diop@sirh.local')->firstOrFail());
        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->studentHeaders = $this->headersFor($this->student->user);
    }

    private function dayName(Carbon $d): string
    {
        return ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][$d->dayOfWeekIso];
    }

    private function makeStudent(string $matricule, string $level, int $ufrId): Student
    {
        $user = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $user->assignRole('student');

        return Student::create([
            'user_id' => $user->id,
            'matricule' => $matricule,
            'level' => $level,
            'ufr_id' => $ufrId,
            'status' => 'active',
            'financial_status' => 'non_renseigne',
        ]);
    }

    private function headersFor(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('t')->plainTextToken];
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    private function yesterday(): string
    {
        return Carbon::yesterday()->toDateString();
    }

    public function test_teacher_records_roll_call_for_own_course(): void
    {
        $this->as($this->teacherHeaders)->putJson("/api/attendance-calls/{$this->course->id}", [
            'date' => $this->yesterday(),
            'records' => [['student_id' => $this->student->id, 'status' => 'absent']],
        ])->assertOk();

        $roster = $this->as($this->teacherHeaders)->getJson("/api/attendance-calls/{$this->course->id}?date=" . $this->yesterday());
        $roster->assertOk();
        $this->assertSame('absent', collect($roster->json('students'))->firstWhere('student_id', $this->student->id)['status']);
    }

    public function test_other_teacher_cannot_record_and_future_dates_are_refused(): void
    {
        $this->as($this->otherTeacherHeaders)->putJson("/api/attendance-calls/{$this->course->id}", [
            'date' => $this->yesterday(),
            'records' => [['student_id' => $this->student->id, 'status' => 'absent']],
        ])->assertStatus(403);

        $future = Carbon::today()->addWeek()->toDateString();
        $this->as($this->teacherHeaders)->putJson("/api/attendance-calls/{$this->course->id}", [
            'date' => $future,
            'records' => [['student_id' => $this->student->id, 'status' => 'absent']],
        ])->assertStatus(422);
    }

    public function test_student_outside_cohort_cannot_be_marked(): void
    {
        $this->as($this->teacherHeaders)->putJson("/api/attendance-calls/{$this->course->id}", [
            'date' => $this->yesterday(),
            'records' => [['student_id' => $this->outsider->id, 'status' => 'absent']],
        ])->assertStatus(422);
    }

    public function test_student_sees_absences_and_justification_cycle(): void
    {
        $this->as($this->teacherHeaders)->putJson("/api/attendance-calls/{$this->course->id}", [
            'date' => $this->yesterday(),
            'records' => [['student_id' => $this->student->id, 'status' => 'absent']],
        ])->assertOk();

        $summary = $this->as($this->studentHeaders)->getJson('/api/student/absences');
        $summary->assertOk();
        $this->assertSame(1, $summary->json('summary.unjustified_absent'));
        $absenceId = $summary->json('records.0.id');

        $this->as($this->studentHeaders)->postJson("/api/student/absences/{$absenceId}/justify", ['note' => 'Rendez-vous médical'])
            ->assertOk();
        $this->as($this->studentHeaders)->postJson("/api/student/absences/{$absenceId}/justify", ['note' => 'Encore une fois'])
            ->assertStatus(422);

        // Un étudiant ne valide pas son propre justificatif
        $this->as($this->studentHeaders)->patchJson("/api/student-absences/{$absenceId}/justification", ['decision' => 'accept'])
            ->assertStatus(403);

        $this->as($this->adminHeaders)->patchJson("/api/student-absences/{$absenceId}/justification", ['decision' => 'accept'])
            ->assertOk();

        $after = $this->as($this->studentHeaders)->getJson('/api/student/absences');
        $this->assertSame(0, $after->json('summary.unjustified_absent'));
        $this->assertSame('accepted', $after->json('records.0.justification_status'));
    }

    public function test_accepted_justification_is_kept_on_new_roll_call(): void
    {
        StudentAttendance::create([
            'schedule_id' => $this->course->id,
            'student_id' => $this->student->id,
            'attendance_date' => $this->yesterday(),
            'status' => 'absent',
            'justification_status' => 'accepted',
        ]);

        $this->as($this->teacherHeaders)->putJson("/api/attendance-calls/{$this->course->id}", [
            'date' => $this->yesterday(),
            'records' => [['student_id' => $this->student->id, 'status' => 'present']],
        ])->assertOk();

        $row = StudentAttendance::where('student_id', $this->student->id)->firstOrFail();
        $this->assertSame('present', $row->status);
        $this->assertSame('accepted', $row->justification_status);
    }
}

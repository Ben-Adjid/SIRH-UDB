<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ExamSeat;
use App\Models\ReenrollmentRequest;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Plan de salle, surveillants et convocations.
 */
class ExamPlanningTest extends TestCase
{
    use RefreshDatabase;

    private Schedule $exam;
    private Classroom $room;
    private Student $goodStudent;
    private Student $otherGoodStudent;
    private Student $badStudent;
    private User $examTeacherUser;
    private array $adminHeaders;
    private array $teacherHeaders;
    private array $studentHeaders;
    private User $hrUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $ufr = Ufr::first();
        $year = AcademicYear::where('is_active', true)->firstOrFail();
        $this->examTeacherUser = User::where('email', 'prof@sirh.local')->firstOrFail();
        $examTeacher = Teacher::where('user_id', $this->examTeacherUser->id)->firstOrFail();
        $examTeacher->update(['ufr_id' => $ufr->id]);

        $subject = Subject::create([
            'ufr_id' => $ufr->id, 'name' => 'Physique test', 'code' => 'PHY-EX1', 'level' => 'L1', 'credit_hours' => 3,
        ]);

        $this->room = Classroom::firstOrFail();
        $this->room->update(['capacity' => 2]);

        DB::table('schedules')->where('teacher_id', $examTeacher->id)->delete();
        $this->exam = Schedule::create([
            'teacher_id' => $examTeacher->id,
            'subject_id' => $subject->id,
            'classroom_id' => $this->room->id,
            'academic_year_id' => $year->id,
            'level' => 'L1',
            'semester' => 'S1',
            'type' => 'exam',
            'exam_type' => 'Examen',
            'start_date' => Carbon::today()->addDays(7)->toDateString(),
            'end_date' => Carbon::today()->addDays(7)->toDateString(),
            'day_of_week' => $this->dayName(Carbon::today()->addDays(7)),
            'start_time' => '09:00:00',
            'end_time' => '11:00:00',
            'status' => 'scheduled',
            'is_archived' => false,
        ]);

        $this->goodStudent = $this->student('ETU-E001', $ufr->id, true);
        $this->otherGoodStudent = $this->student('ETU-E002', $ufr->id, true);
        $this->badStudent = $this->student('ETU-E003', $ufr->id, false);

        $head = User::where('email', 'academic@sirh.local')->firstOrFail();
        $ufr->update(['head_id' => $head->id]);

        $this->hrUser = User::where('email', 'rh@sirh.local')->firstOrFail();
        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->teacherHeaders = $this->headersFor($this->examTeacherUser);
        $viewer = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $viewer->assignRole('student');
        Student::create(['user_id' => $viewer->id, 'matricule' => 'ETU-E004', 'level' => 'M2', 'status' => 'active', 'financial_status' => 'non_renseigne']);
        $this->studentHeaders = $this->headersFor($viewer);
    }

    private function dayName(Carbon $date): string
    {
        return ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][$date->dayOfWeekIso];
    }

    private function headersFor(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('test')->plainTextToken];
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    /** Étudiant de L1 ; en règle si scolarité à jour et réinscription validée. */
    private function student(string $matricule, int $ufrId, bool $inGood): Student
    {
        $user = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $user->assignRole('student');
        $student = Student::create([
            'user_id' => $user->id,
            'matricule' => $matricule,
            'level' => 'L1',
            'ufr_id' => $ufrId,
            'status' => 'active',
            'financial_status' => $inGood ? 'a_jour' : 'impaye',
        ]);
        if ($inGood) {
            ReenrollmentRequest::create([
                'student_id' => $student->id,
                'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
                'level' => 'L1',
                'status' => 'approved',
                'submitted_at' => now(),
            ]);
        }
        return $student;
    }

    public function test_seat_plan_only_includes_students_in_good_standing(): void
    {
        $response = $this->as($this->adminHeaders)->postJson("/api/exam-planning/{$this->exam->id}/seats", []);

        $response->assertOk();
        $this->assertSame(2, $response->json('seated'));
        $this->assertSame(1, $response->json('not_in_good_standing'));
        $this->assertDatabaseMissing('exam_seats', ['student_id' => $this->badStudent->id]);
        $this->assertSame(2, ExamSeat::where('schedule_id', $this->exam->id)->count());
    }

    public function test_seat_plan_refused_when_capacity_is_insufficient(): void
    {
        $this->room->update(['capacity' => 1]);

        $this->as($this->adminHeaders)->postJson("/api/exam-planning/{$this->exam->id}/seats", [])
            ->assertStatus(422);
    }

    public function test_exam_teacher_cannot_invigilate_own_exam(): void
    {
        $this->as($this->adminHeaders)->putJson("/api/exam-planning/{$this->exam->id}/invigilators", [
            'user_ids' => [$this->examTeacherUser->id],
        ])->assertStatus(422);
    }

    public function test_invigilator_with_overlapping_course_is_refused(): void
    {
        $other = Teacher::where('user_id', '!=', $this->examTeacherUser->id)->firstOrFail();
        Schedule::create([
            'teacher_id' => $other->id,
            'subject_id' => $this->exam->subject_id,
            'classroom_id' => $this->room->id,
            'academic_year_id' => $this->exam->academic_year_id,
            'level' => 'L1',
            'semester' => 'S1',
            'type' => 'course',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'day_of_week' => $this->exam->day_of_week,
            'start_time' => '10:00:00',
            'end_time' => '12:00:00',
            'status' => 'scheduled',
            'is_archived' => false,
        ]);

        $this->as($this->adminHeaders)->putJson("/api/exam-planning/{$this->exam->id}/invigilators", [
            'user_ids' => [$other->user_id],
        ])->assertStatus(422);
    }

    public function test_invigilators_are_assigned_and_appear_in_their_list(): void
    {
        $this->as($this->adminHeaders)->putJson("/api/exam-planning/{$this->exam->id}/invigilators", [
            'user_ids' => [$this->hrUser->id],
        ])->assertOk();

        $mine = $this->as($this->headersFor($this->hrUser)) ->getJson('/api/exam-planning/mine');
        $mine->assertOk();
        $this->assertCount(1, $mine->json('data'));
        $this->assertSame($this->exam->start_date->toDateString(), $mine->json('data.0.date'));
    }

    public function test_student_convocation_only_when_seated_and_in_good_standing(): void
    {
        $this->as($this->adminHeaders)->postJson("/api/exam-planning/{$this->exam->id}/seats", [])->assertOk();

        // L'étudiant connecté n'est pas placé (dossier non géré dans ce test) : pas de convocation
        $none = $this->as($this->studentHeaders)->getJson('/api/student/convocations');
        $none->assertOk();
        $this->assertCount(0, $none->json('data'));

        // Étudiant placé et en règle : convocation avec salle et place
        $seated = ExamSeat::where('schedule_id', $this->exam->id)->firstOrFail();
        $holder = Student::findOrFail($seated->student_id);
        $convocation = $this->as($this->headersFor($holder->user))->getJson('/api/student/convocations');
        $convocation->assertOk();
        $this->assertTrue($convocation->json('in_good_standing'));
        $this->assertSame($this->room->name, $convocation->json('data.0.room'));
        $this->assertSame($seated->seat_number, $convocation->json('data.0.seat'));
    }

    public function test_teacher_cannot_access_planning(): void
    {
        $this->as($this->teacherHeaders)->getJson("/api/exam-planning/{$this->exam->id}")->assertStatus(403);
        $this->as($this->teacherHeaders)->postJson("/api/exam-planning/{$this->exam->id}/seats", [])->assertStatus(403);
    }
}

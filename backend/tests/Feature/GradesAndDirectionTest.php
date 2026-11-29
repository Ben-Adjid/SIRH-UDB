<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Notes par matière (saisie, publication, consultation) et tableau de bord décisionnel.
 */
class GradesAndDirectionTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;
    private Subject $subject;
    private Student $student;
    private array $teacherHeaders;
    private array $headHeaders;
    private array $adminHeaders;
    private array $studentHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $ufr = Ufr::first();
        $teacherUser = User::where('email', 'prof@sirh.local')->firstOrFail();
        $this->teacher = Teacher::where('user_id', $teacherUser->id)->firstOrFail();
        $this->teacher->update(['ufr_id' => $ufr->id]);

        $head = User::where('email', 'academic@sirh.local')->firstOrFail();
        $ufr->update(['head_id' => $head->id]);

        $this->subject = Subject::create([
            'ufr_id' => $ufr->id,
            'name' => 'Algèbre test',
            'code' => 'ALG-T1',
            'level' => 'L1',
            'credit_hours' => 3,
        ]);

        // Le prof enseigne cette matière (un cours dans son emploi du temps)
        DB::table('schedules')->where('teacher_id', $this->teacher->id)->delete();
        Schedule::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => $this->subject->id,
            'classroom_id' => Classroom::firstOrFail()->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'level' => 'L1',
            'semester' => 'S1',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'day_of_week' => 'Lundi',
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
            'status' => 'scheduled',
            'type' => 'course',
            'is_archived' => false,
        ]);

        $studentUser = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $studentUser->assignRole('student');
        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'matricule' => 'ETU-G001',
            'level' => 'L1',
            'ufr_id' => $ufr->id,
            'status' => 'active',
            'financial_status' => 'non_renseigne',
        ]);

        $this->teacherHeaders = $this->headersFor($teacherUser);
        $this->headHeaders = $this->headersFor($head);
        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->studentHeaders = $this->headersFor($studentUser);
    }

    private function headersFor(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('test')->plainTextToken];
    }

    // Sanctum garde l'utilisateur authentifié entre deux requêtes d'un même test
    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    public function test_teacher_saves_draft_and_student_does_not_see_it_yet(): void
    {
        $this->as($this->teacherHeaders)->putJson('/api/grades', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
            'grades' => [['student_id' => $this->student->id, 'score' => 14]],
        ])->assertOk();

        $response = $this->as($this->studentHeaders)->getJson('/api/student/me');
        $response->assertOk();
        $this->assertCount(0, $response->json('grades.semesters.S1.subjects'));
        $this->assertNull($response->json('grades.overall'));
    }

    public function test_teacher_cannot_grade_a_subject_he_does_not_teach(): void
    {
        $other = Subject::create([
            'ufr_id' => $this->subject->ufr_id,
            'name' => 'Autre matière',
            'code' => 'AUT-T1',
            'level' => 'L1',
            'credit_hours' => 2,
        ]);

        $this->as($this->teacherHeaders)->putJson('/api/grades', [
            'subject_id' => $other->id,
            'semester' => 'S1',
            'grades' => [['student_id' => $this->student->id, 'score' => 12]],
        ])->assertStatus(403);
    }

    public function test_publication_by_academic_manager_makes_grades_visible_and_locks_them(): void
    {
        $this->as($this->teacherHeaders)->putJson('/api/grades', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
            'grades' => [['student_id' => $this->student->id, 'score' => 15]],
        ])->assertOk();

        // Un enseignant ne peut pas publier
        $this->as($this->teacherHeaders)->postJson('/api/grades/publish', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
        ])->assertStatus(403);

        $this->as($this->headHeaders)->postJson('/api/grades/publish', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
        ])->assertOk();

        $me = $this->as($this->studentHeaders)->getJson('/api/student/me');
        $this->assertEquals(15.0, $me->json('grades.semesters.S1.subjects.0.score'));
        $this->assertEquals(15.0, $me->json('grades.overall'));

        // Une note publiée ne peut plus être modifiée
        $this->as($this->teacherHeaders)->putJson('/api/grades', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
            'grades' => [['student_id' => $this->student->id, 'score' => 3]],
        ])->assertStatus(422);
    }

    public function test_student_outside_the_cohort_cannot_be_graded(): void
    {
        $outsider = Student::create([
            'user_id' => User::factory()->create()->id,
            'matricule' => 'ETU-G002',
            'level' => 'M2',
            'status' => 'active',
            'financial_status' => 'non_renseigne',
        ]);

        $this->as($this->teacherHeaders)->putJson('/api/grades', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
            'grades' => [['student_id' => $outsider->id, 'score' => 10]],
        ])->assertStatus(422);
    }

    public function test_executive_dashboard_reports_success_rate_and_is_admin_or_direction_only(): void
    {
        $this->as($this->teacherHeaders)->putJson('/api/grades', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
            'grades' => [['student_id' => $this->student->id, 'score' => 15]],
        ])->assertOk();
        $this->as($this->headHeaders)->postJson('/api/grades/publish', [
            'subject_id' => $this->subject->id,
            'semester' => 'S1',
        ])->assertOk();

        $response = $this->as($this->adminHeaders)->getJson('/api/dashboards/executive?days=30');
        $response->assertOk();
        $this->assertEquals(100.0, $response->json('kpis.success_rate'));
        $this->assertSame(1, $response->json('kpis.students_with_grades'));
        $this->assertArrayHasKey('ufrs', $response->json());

        $this->as($this->studentHeaders)->getJson('/api/dashboards/executive')->assertStatus(403);
        $this->as($this->teacherHeaders)->getJson('/api/dashboards/executive')->assertStatus(403);
    }
}

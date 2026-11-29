<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ReenrollmentRequest;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Emploi du temps de l'étudiant et attestation de scolarité.
 */
class StudentDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private array $headers;
    private int $yearId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $ufr = Ufr::first();
        $this->yearId = AcademicYear::where('is_active', true)->value('id');
        $user = User::factory()->create(['status' => 'active', 'is_activated' => true, 'name' => 'Étudiant Docs']);
        $user->assignRole('student');
        $this->student = Student::create([
            'user_id' => $user->id, 'matricule' => 'DOC-001', 'level' => 'L1', 'ufr_id' => $ufr->id,
            'status' => 'active', 'financial_status' => 'a_jour',
        ]);
        $this->headers = ['Authorization' => 'Bearer ' . $user->createToken('t')->plainTextToken];

        $teacher = Teacher::where('user_id', User::where('email', 'prof@sirh.local')->value('id'))->firstOrFail();
        $teacher->update(['ufr_id' => $ufr->id]);

        $own = Subject::create(['ufr_id' => $ufr->id, 'name' => 'Maths L1', 'code' => 'TT-L1', 'level' => 'L1', 'credit_hours' => 3]);
        $other = Subject::create(['ufr_id' => $ufr->id, 'name' => 'Maths L2', 'code' => 'TT-L2', 'level' => 'L2', 'credit_hours' => 3]);

        foreach ([[$own, 'L1', 'Mardi', '08:00:00'], [$other, 'L2', 'Mardi', '10:00:00']] as [$subject, $level, $day, $start]) {
            Schedule::create([
                'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'classroom_id' => Classroom::firstOrFail()->id,
                'academic_year_id' => $this->yearId, 'level' => $level, 'semester' => 'S1', 'type' => 'course',
                'start_date' => Carbon::today()->subMonth()->toDateString(), 'end_date' => Carbon::today()->addMonth()->toDateString(),
                'day_of_week' => $day, 'start_time' => $start, 'end_time' => '11:00:00', 'status' => 'scheduled', 'is_archived' => false,
            ]);
        }
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    public function test_timetable_contains_only_own_level_courses(): void
    {
        $response = $this->as($this->headers)->getJson('/api/student/timetable');
        $response->assertOk();

        $subjects = collect($response->json('data'))->pluck('subject')->all();
        $this->assertSame(['Maths L1'], $subjects);
        $this->assertSame('08:00', $response->json('data.0.start_time'));
    }

    public function test_certificate_only_after_approved_reenrollment(): void
    {
        $this->as($this->headers)->getJson('/api/student/documents/enrollment-certificate')->assertStatus(422);

        ReenrollmentRequest::create([
            'student_id' => $this->student->id, 'academic_year_id' => $this->yearId, 'level' => 'L1',
            'status' => 'approved', 'submitted_at' => now(),
        ]);

        $response = $this->as($this->headers)->getJson('/api/student/documents/enrollment-certificate');
        $response->assertOk();
        $this->assertSame('DOC-001', $response->json('student.matricule'));
    }

    public function test_non_student_cannot_access_student_documents(): void
    {
        $admin = ['Authorization' => 'Bearer ' . User::where('email', 'admin@sirh.local')->firstOrFail()->createToken('t')->plainTextToken];
        $this->as($admin)->getJson('/api/student/timetable')->assertStatus(403);
    }
}

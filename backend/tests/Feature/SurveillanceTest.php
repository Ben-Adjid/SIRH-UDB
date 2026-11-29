<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\ExamIncident;
use App\Models\ExamInvigilator;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Surveillance sur site : pointage d'arrivée, incidents, notifications.
 */
class SurveillanceTest extends TestCase
{
    use RefreshDatabase;

    private Schedule $exam;
    private User $invigilator;
    private array $invigilatorHeaders;
    private array $outsiderHeaders;
    private array $adminHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $ufr = Ufr::first();
        $examTeacher = Teacher::where('user_id', User::where('email', 'prof@sirh.local')->value('id'))->firstOrFail();
        $subject = Subject::create([
            'ufr_id' => $ufr->id, 'name' => 'Surveillance test', 'code' => 'SRV-1', 'level' => 'L1', 'credit_hours' => 2,
        ]);

        $this->exam = Schedule::create([
            'teacher_id' => $examTeacher->id,
            'subject_id' => $subject->id,
            'classroom_id' => Classroom::firstOrFail()->id,
            'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'level' => 'L1',
            'semester' => 'S1',
            'type' => 'exam',
            'exam_type' => 'Examen',
            'start_date' => Carbon::today()->toDateString(),
            'end_date' => Carbon::today()->toDateString(),
            'day_of_week' => 'Lundi',
            'start_time' => '09:30:00',
            'end_time' => '11:00:00',
            'status' => 'scheduled',
            'is_archived' => false,
        ]);

        $this->invigilator = User::where('email', 'rh@sirh.local')->firstOrFail();
        ExamInvigilator::create(['schedule_id' => $this->exam->id, 'user_id' => $this->invigilator->id]);

        $this->invigilatorHeaders = $this->headersFor($this->invigilator);
        $this->outsiderHeaders = $this->headersFor(User::where('email', 'diop@sirh.local')->firstOrFail());
        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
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

    public function test_invigilator_checks_in_during_the_window_only_once(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(9, 15));

        $this->as($this->invigilatorHeaders)->postJson("/api/surveillance/exams/{$this->exam->id}/check-in")->assertOk();
        $this->as($this->invigilatorHeaders)->postJson("/api/surveillance/exams/{$this->exam->id}/check-in")
            ->assertOk()
            ->assertJson(['message' => 'Arrivée déjà enregistrée']);

        $mine = $this->as($this->invigilatorHeaders)->getJson('/api/surveillance/mine');
        $this->assertNotNull($mine->json('data.0.checked_in_at'));
    }

    public function test_check_in_refused_before_window_and_for_non_invigilators(): void
    {
        Carbon::setTestNow(Carbon::today()->setTime(8, 0));
        $this->as($this->invigilatorHeaders)->postJson("/api/surveillance/exams/{$this->exam->id}/check-in")
            ->assertStatus(422);

        Carbon::setTestNow(Carbon::today()->setTime(9, 15));
        $this->as($this->outsiderHeaders)->postJson("/api/surveillance/exams/{$this->exam->id}/check-in")
            ->assertStatus(403);
    }

    public function test_warning_incident_is_recorded_without_notifying_admins(): void
    {
        $before = Notification::count();

        $this->as($this->invigilatorHeaders)->postJson("/api/surveillance/exams/{$this->exam->id}/incidents", [
            'severity' => 'warning',
            'description' => 'Un étudiant consulte son téléphone.',
        ])->assertStatus(201);

        $this->assertSame(1, ExamIncident::count());
        $this->assertSame($before, Notification::count());
    }

    public function test_critical_incident_notifies_administrators(): void
    {
        $this->as($this->invigilatorHeaders)->postJson("/api/surveillance/exams/{$this->exam->id}/incidents", [
            'severity' => 'critical',
            'description' => 'Tentative de fraude signalée.',
        ])->assertStatus(201);

        $adminId = User::where('email', 'admin@sirh.local')->value('id');
        $this->assertTrue(Notification::where('user_id', $adminId)->where('type', 'error')->exists());
    }

    public function test_incident_list_refused_to_unrelated_teacher(): void
    {
        $this->as($this->outsiderHeaders)->getJson("/api/surveillance/exams/{$this->exam->id}/incidents")
            ->assertStatus(403);
        $this->as($this->adminHeaders)->getJson("/api/surveillance/exams/{$this->exam->id}/incidents")
            ->assertOk();
    }
}

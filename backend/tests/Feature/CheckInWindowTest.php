<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Ufr;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Règle de pointage : autorisé de (début - 15 min) à (fin + 15 min), le jour du cours uniquement.
 */
class CheckInWindowTest extends TestCase
{
    use RefreshDatabase;

    private User $teacherUser;
    private Teacher $teacher;
    private array $headers;
    private string $pin = '1001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $this->teacherUser = User::where('email', 'prof@sirh.local')->firstOrFail();
        $this->teacher = Teacher::where('user_id', $this->teacherUser->id)->firstOrFail();
        $this->headers = ['Authorization' => 'Bearer ' . $this->teacherUser->createToken('test')->plainTextToken];

        // Emploi du temps vide : chaque test crée son propre cours
        DB::table('schedules')->where('teacher_id', $this->teacher->id)->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function todayName(): string
    {
        return ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][Carbon::now()->dayOfWeekIso];
    }

    private function courseToday(string $start, string $end): Schedule
    {
        return Schedule::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => Subject::firstOrFail()->id,
            'classroom_id' => Classroom::firstOrFail()->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'level' => 'L1',
            'semester' => 'S1',
            'day_of_week' => $this->todayName(),
            'start_time' => $start,
            'end_time' => $end,
            'status' => 'scheduled',
            'type' => 'course',
            'is_archived' => false,
        ]);
    }

    private function freezeAt(string $time): void
    {
        Carbon::setTestNow(Carbon::today()->setTimeFromTimeString($time));
    }

    public function test_check_in_refused_more_than_15_minutes_before_course(): void
    {
        $this->courseToday('10:00:00', '12:00:00');
        $this->freezeAt('09:30:00');

        $response = $this->withHeaders($this->headers)->postJson('/api/attendance/check-in', ['pin' => $this->pin]);

        $response->assertStatus(422)->assertJson(['error' => 'outside_time_window']);
    }

    public function test_check_in_accepted_within_15_minutes_before_course(): void
    {
        $this->courseToday('10:00:00', '12:00:00');
        $this->freezeAt('09:50:00');

        $response = $this->withHeaders($this->headers)->postJson('/api/attendance/check-in', ['pin' => $this->pin]);

        $this->assertTrue($response->status() < 300, 'Pointage attendu accepté, reçu : ' . $response->status());
    }

    public function test_check_in_refused_when_no_course_today(): void
    {
        $this->freezeAt('10:00:00');

        $response = $this->withHeaders($this->headers)->postJson('/api/attendance/check-in', ['pin' => $this->pin]);

        $response->assertStatus(422)->assertJson(['error' => 'no_courses_today']);
    }

    public function test_today_schedules_expose_server_side_check_in_window(): void
    {
        $this->courseToday('10:00:00', '12:00:00');
        $this->freezeAt('09:00:00');

        $response = $this->withHeaders($this->headers)->getJson('/api/attendance');

        $response->assertOk();
        $schedule = collect($response->json('today_schedules'))->first();
        $this->assertSame('09:45', $schedule['check_in_from']);
        $this->assertSame('12:15', $schedule['check_in_until']);
    }

    public function test_head_of_ufr_is_notified_only_once_per_day(): void
    {
        $head = User::where('email', 'admin@sirh.local')->firstOrFail();
        Ufr::find($this->teacher->ufr_id)->update(['head_id' => $head->id]);

        $this->courseToday('10:00:00', '12:00:00');
        $this->freezeAt('08:00:00');

        $this->withHeaders($this->headers)->postJson('/api/attendance/check-in', ['pin' => $this->pin]);
        $this->withHeaders($this->headers)->postJson('/api/attendance/check-in', ['pin' => $this->pin]);

        $alerts = Notification::where('user_id', $head->id)
            ->where('title', 'Tentative pointage hors fenetre')
            ->count();
        $this->assertSame(1, $alerts);
    }
}

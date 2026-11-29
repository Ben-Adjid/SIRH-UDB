<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Classroom;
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
 * Vue du jour du chef d'UFR : statut de pointage des cours du jour.
 */
class UfrTodayTest extends TestCase
{
    use RefreshDatabase;

    private Teacher $teacher;
    private User $head;
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $teacherUser = User::where('email', 'prof@sirh.local')->firstOrFail();
        $this->teacher = Teacher::where('user_id', $teacherUser->id)->firstOrFail();

        // Chef de l'UFR du prof
        $this->head = User::where('email', 'academic@sirh.local')->firstOrFail();
        Ufr::find($this->teacher->ufr_id)->update(['head_id' => $this->head->id]);
        $this->headers = ['Authorization' => 'Bearer ' . $this->head->createToken('test')->plainTextToken];

        // Emploi du temps du prof vidé, les cours de test sont créés ensuite
        DB::table('schedules')->where('teacher_id', $this->teacher->id)->delete();
        Carbon::setTestNow(Carbon::today()->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function course(string $start, string $end): Schedule
    {
        return Schedule::create([
            'teacher_id' => $this->teacher->id,
            'subject_id' => Subject::firstOrFail()->id,
            'classroom_id' => Classroom::firstOrFail()->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'level' => 'L1',
            'semester' => 'S1',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'day_of_week' => ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][Carbon::now()->dayOfWeekIso],
            'start_time' => $start,
            'end_time' => $end,
            'status' => 'scheduled',
            'type' => 'course',
            'is_archived' => false,
        ]);
    }

    public function test_courses_are_classified_by_attendance_status(): void
    {
        $finished = $this->course('10:00:00', '11:00:00');   // terminé, personne pointé -> absent
        $upcoming = $this->course('13:00:00', '14:00:00');   // à venir -> pending
        $present = $this->course('09:00:00', '13:30:00');    // pointé à l'heure -> present

        Attendance::create([
            'user_id' => $this->teacher->user_id,
            'teacher_id' => $this->teacher->id,
            'schedule_id' => $present->id,
            'attendance_date' => Carbon::today(),
            'check_in_time' => '09:02:00',
            'status' => 'present',
        ]);

        $response = $this->withHeaders($this->headers)->getJson('/api/attendance/ufr-today');

        $response->assertOk();
        $courses = collect($response->json('courses'))->keyBy('schedule_id');

        $this->assertSame('absent', $courses[$finished->id]['status']);
        $this->assertSame('pending', $courses[$upcoming->id]['status']);
        $this->assertSame('present', $courses[$present->id]['status']);
        $this->assertSame('09:02', $courses[$present->id]['check_in_time']);
        $this->assertCount(3, collect($response->json('courses'))->whereIn('schedule_id', [$finished->id, $upcoming->id, $present->id]));
    }

    public function test_head_only_sees_teachers_of_own_ufr(): void
    {
        $other = Ufr::create(['name' => 'UFR Test', 'code' => 'UFR-TEST', 'head_id' => null]);
        $outsider = Teacher::where('id', '!=', $this->teacher->id)->firstOrFail();
        $outsider->update(['ufr_id' => $other->id]);
        Schedule::create([
            'teacher_id' => $outsider->id,
            'subject_id' => Subject::firstOrFail()->id,
            'classroom_id' => Classroom::firstOrFail()->id,
            'academic_year_id' => AcademicYear::firstOrFail()->id,
            'level' => 'L1',
            'semester' => 'S1',
            'start_date' => Carbon::today()->subMonth()->toDateString(),
            'end_date' => Carbon::today()->addMonth()->toDateString(),
            'day_of_week' => ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][Carbon::now()->dayOfWeekIso],
            'start_time' => '15:00:00',
            'end_time' => '16:00:00',
            'status' => 'scheduled',
            'type' => 'course',
            'is_archived' => false,
        ]);

        $response = $this->withHeaders($this->headers)->getJson('/api/attendance/ufr-today');

        $response->assertOk();
        $this->assertSame(0, collect($response->json('courses'))->where('start_time', '15:00')->count());
    }
}

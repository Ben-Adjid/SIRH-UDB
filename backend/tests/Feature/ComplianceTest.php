<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Conformité : alertes d'absentéisme, export d'audit, données personnelles, conservation.
 */
class ComplianceTest extends TestCase
{
    use RefreshDatabase;

    private array $adminHeaders;
    private array $execHeaders;
    private array $teacherHeaders;
    private User $teacherUser;
    private User $otherTeacherUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $this->teacherUser = User::where('email', 'prof@sirh.local')->firstOrFail();
        $this->otherTeacherUser = User::where('email', 'diop@sirh.local')->firstOrFail();

        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->teacherHeaders = $this->headersFor($this->teacherUser);

        $exec = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $exec->assignRole('executive');
        $this->execHeaders = $this->headersFor($exec);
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

    /** Crée $total pointages sur des jours distincts, dont $absent absences. */
    private function records(User $user, int $total, int $absent): void
    {
        $teacher = Teacher::where('user_id', $user->id)->firstOrFail();
        for ($i = 1; $i <= $total; $i++) {
            Attendance::create([
                'user_id' => $user->id,
                'teacher_id' => $teacher->id,
                'attendance_date' => Carbon::today()->subDays($i)->toDateString(),
                'status' => $i <= $absent ? 'absent' : 'present',
            ]);
        }
    }

    public function test_absenteeism_alert_flags_only_teachers_above_threshold(): void
    {
        $this->records($this->teacherUser, 6, 4);       // 66,7 % : alerte
        $this->records($this->otherTeacherUser, 6, 0);  // 0 % : pas d'alerte

        $response = $this->as($this->execHeaders)->getJson('/api/compliance/absenteeism-alerts?days=30&threshold=20');
        $response->assertOk();

        $names = collect($response->json('data'))->pluck('name');
        $this->assertContains($this->teacherUser->name, $names);
        $this->assertNotContains($this->otherTeacherUser->name, $names);
    }

    public function test_absenteeism_alert_is_refused_to_teachers(): void
    {
        $this->as($this->teacherHeaders)->getJson('/api/compliance/absenteeism-alerts')->assertStatus(403);
    }

    public function test_absenteeism_command_runs_and_is_deduplicated_per_week(): void
    {
        $this->records($this->teacherUser, 6, 5);

        $this->artisan('sirh:absenteeism-alerts')->assertExitCode(0);
        $first = \App\Models\Notification::where('title', 'Alerte d\'absentéisme')->count();
        $this->artisan('sirh:absenteeism-alerts')->assertExitCode(0);
        $second = \App\Models\Notification::where('title', 'Alerte d\'absentéisme')->count();

        $this->assertGreaterThan(0, $first);
        $this->assertSame($first, $second);
    }

    public function test_audit_export_is_csv_and_admin_only(): void
    {
        AuditLog::create(['user_id' => $this->teacherUser->id, 'action' => 'create', 'model' => 'test', 'model_id' => 1]);
        $from = Carbon::today()->subDay()->toDateString();
        $to = Carbon::today()->toDateString();

        $response = $this->as($this->adminHeaders)->get("/api/compliance/audit-export?from={$from}&to={$to}");
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('action', $response->streamedContent());

        $this->as($this->teacherHeaders)->get("/api/compliance/audit-export?from={$from}&to={$to}")->assertStatus(403);
    }

    public function test_personal_data_export_contains_own_profile_and_student_record(): void
    {
        $student = User::factory()->create(['status' => 'active', 'is_activated' => true, 'email' => 'etudiant.rgpd@example.com']);
        $student->assignRole('student');
        Student::create([
            'user_id' => $student->id,
            'matricule' => 'RGPD-001',
            'level' => 'L1',
            'status' => 'active',
            'financial_status' => 'a_jour',
        ]);

        $response = $this->as($this->headersFor($student))->getJson('/api/me/personal-data');
        $response->assertOk();
        $this->assertSame('etudiant.rgpd@example.com', $response->json('profile.email'));
        $this->assertSame('RGPD-001', $response->json('student.matricule'));

        $admin = $this->as($this->adminHeaders)->getJson('/api/me/personal-data');
        $this->assertNull($admin->json('student'));
    }

    public function test_purge_removes_only_old_rejected_applications(): void
    {
        $offer = JobOffer::create([
            'title' => 'Poste conservation', 'contract_type' => 'vacation', 'status' => 'open', 'created_by' => $this->teacherUser->id,
        ]);
        $old = JobApplication::create([
            'reference' => 'REC-OLD-1', 'job_offer_id' => $offer->id, 'full_name' => 'Ancien', 'email' => 'old@example.com',
            'status' => 'rejected', 'consent_at' => now(), 'decided_at' => now()->subMonths(13),
        ]);
        $recent = JobApplication::create([
            'reference' => 'REC-NEW-1', 'job_offer_id' => $offer->id, 'full_name' => 'Recent', 'email' => 'new@example.com',
            'status' => 'rejected', 'consent_at' => now(), 'decided_at' => now()->subMonths(2),
        ]);

        $this->artisan('sirh:purge-recruitment')->assertExitCode(0);

        $this->assertNull(JobApplication::find($old->id));
        $this->assertNotNull(JobApplication::find($recent->id));
    }
}

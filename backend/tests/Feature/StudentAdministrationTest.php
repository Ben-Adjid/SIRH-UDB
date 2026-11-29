<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Espace étudiant, demandes de réinscription et statut administratif.
 */
class StudentAdministrationTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\CompletesDossier;

    private array $studentHeaders;
    private array $adminHeaders;
    private array $accountantHeaders;
    private array $teacherHeaders;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $studentUser = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $studentUser->assignRole('student');
        $this->student = Student::create([
            'user_id' => $studentUser->id,
            'matricule' => 'ETU-0001',
            'level' => 'L1',
            'status' => 'active',
            'financial_status' => 'non_renseigne',
        ]);
        $this->studentHeaders = $this->headersFor($studentUser);
        $this->completeDossier($this->student);

        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->accountantHeaders = $this->headersFor(User::where('email', 'compta@sirh.local')->firstOrFail());
        $this->teacherHeaders = $this->headersFor(User::where('email', 'prof@sirh.local')->firstOrFail());
    }

    // Sanctum garde l'utilisateur authentifié entre deux requêtes d'un même test : on réinitialise le guard
    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    private function headersFor(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('test')->plainTextToken];
    }

    private function requestReenrollment(): int
    {
        $response = $this->as($this->studentHeaders)
            ->postJson('/api/student/reenrollments', ['level' => 'L2']);
        $response->assertStatus(201);

        return $response->json('id');
    }

    public function test_student_can_request_reenrollment_only_once_per_year(): void
    {
        $this->requestReenrollment();

        $this->as($this->studentHeaders)
            ->postJson('/api/student/reenrollments', ['level' => 'L2'])
            ->assertStatus(422);
    }

    public function test_student_is_not_in_good_standing_without_payment_and_approval(): void
    {
        $response = $this->as($this->studentHeaders)->getJson('/api/student/me');

        $response->assertOk();
        $this->assertFalse($response->json('student.administrative_status.in_good_standing'));
        $this->assertCount(2, $response->json('student.administrative_status.reasons'));
    }

    public function test_student_becomes_in_good_standing_after_approval_and_payment(): void
    {
        $id = $this->requestReenrollment();

        $this->as($this->adminHeaders)
            ->patchJson("/api/reenrollments/{$id}/review", ['decision' => 'approve'])
            ->assertOk();

        $this->as($this->accountantHeaders)
            ->patchJson("/api/students/{$this->student->id}/financial-status", ['financial_status' => 'a_jour'])
            ->assertOk();

        $response = $this->as($this->studentHeaders)->getJson('/api/student/me');
        $this->assertTrue($response->json('student.administrative_status.in_good_standing'));
        $this->assertSame('approved', $response->json('reenrollments.0.status'));
    }

    public function test_rejection_requires_a_reason(): void
    {
        $id = $this->requestReenrollment();

        $this->as($this->adminHeaders)
            ->patchJson("/api/reenrollments/{$id}/review", ['decision' => 'reject'])
            ->assertStatus(422);

        $this->as($this->adminHeaders)
            ->patchJson("/api/reenrollments/{$id}/review", ['decision' => 'reject', 'review_note' => 'Dossier incomplet'])
            ->assertOk();
    }

    public function test_teacher_cannot_review_reenrollments(): void
    {
        $this->requestReenrollment();

        $this->as($this->teacherHeaders)->getJson('/api/reenrollments')->assertStatus(403);
    }

    public function test_student_cannot_list_students(): void
    {
        $this->as($this->studentHeaders)->getJson('/api/students')->assertStatus(403);
    }

    public function test_admin_creates_student_with_file(): void
    {
        $response = $this->as($this->adminHeaders)->postJson('/api/students', [
            'name' => 'Awa Diop',
            'email' => 'awa.diop@example.com',
            'matricule' => 'ETU-0002',
            'level' => 'M1',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('students', ['matricule' => 'ETU-0002', 'level' => 'M1', 'financial_status' => 'non_renseigne']);
    }
}

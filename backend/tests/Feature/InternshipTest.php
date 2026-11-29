<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\InternshipAgreement;
use App\Models\InternshipApplication;
use App\Models\InternshipOffer;
use App\Models\PartnerCompany;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Partenaires, offres de stage, candidatures étudiantes, décisions et conventions.
 */
class InternshipTest extends TestCase
{
    use RefreshDatabase;

    private InternshipOffer $offer;
    private Student $goodStudent;
    private Student $badStudent;
    private array $adminHeaders;
    private array $goodHeaders;
    private array $badHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $company = PartnerCompany::create(['name' => 'Entreprise Test', 'status' => 'active']);
        $this->offer = InternshipOffer::create([
            'company_id' => $company->id,
            'title' => 'Stage développement',
            'duration_weeks' => 8,
            'level' => 'L1',
            'status' => 'open',
            'deadline' => now()->addMonth()->toDateString(),
        ]);

        $this->goodStudent = $this->student('STG-001', true);
        $this->badStudent = $this->student('STG-002', false);

        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->goodHeaders = $this->headersFor($this->goodStudent->user);
        $this->badHeaders = $this->headersFor($this->badStudent->user);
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

    private function student(string $matricule, bool $inGood): Student
    {
        $user = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $user->assignRole('student');
        $student = Student::create([
            'user_id' => $user->id,
            'matricule' => $matricule,
            'level' => 'L1',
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

    public function test_student_in_good_standing_can_apply_once(): void
    {
        $this->as($this->goodHeaders)->postJson("/api/student/internships/{$this->offer->id}/apply", ['motivation' => 'Motivé'])
            ->assertStatus(201);
        $this->as($this->goodHeaders)->postJson("/api/student/internships/{$this->offer->id}/apply")
            ->assertStatus(422);
    }

    public function test_student_not_in_good_standing_cannot_apply(): void
    {
        $this->as($this->badHeaders)->postJson("/api/student/internships/{$this->offer->id}/apply")
            ->assertStatus(403);
    }

    public function test_offer_level_is_enforced(): void
    {
        $this->offer->update(['level' => 'M2']);

        $this->as($this->goodHeaders)->postJson("/api/student/internships/{$this->offer->id}/apply")
            ->assertStatus(422);
    }

    public function test_full_lifecycle_decision_agreement_and_signature(): void
    {
        $this->as($this->goodHeaders)->postJson("/api/student/internships/{$this->offer->id}/apply")->assertStatus(201);
        $application = InternshipApplication::firstOrFail();

        // Pas de convention tant que le stage n'est pas accepté
        $this->as($this->adminHeaders)->postJson("/api/internships/applications/{$application->id}/agreement")
            ->assertStatus(422);

        $this->as($this->adminHeaders)->patchJson("/api/internships/applications/{$application->id}/decision", ['decision' => 'accepted'])
            ->assertOk();

        $agreement = $this->as($this->adminHeaders)->postJson("/api/internships/applications/{$application->id}/agreement");
        $agreement->assertStatus(201);
        $record = InternshipAgreement::firstOrFail();
        $this->assertSame('requested', $record->status);

        $this->as($this->adminHeaders)->patchJson("/api/internships/agreements/{$record->id}/sign")->assertOk();
        $this->assertSame('signed', $record->fresh()->status);

        // Une convention déjà signée ne peut pas être resignée
        $this->as($this->adminHeaders)->patchJson("/api/internships/agreements/{$record->id}/sign")->assertStatus(422);
    }

    public function test_student_sees_own_application_status(): void
    {
        $this->as($this->goodHeaders)->postJson("/api/student/internships/{$this->offer->id}/apply")->assertStatus(201);

        $response = $this->as($this->goodHeaders)->getJson('/api/student/internships');
        $response->assertOk();
        $this->assertTrue($response->json('in_good_standing'));
        $this->assertSame('submitted', $response->json('data.0.my_status'));
    }

    public function test_teacher_cannot_manage_internships(): void
    {
        $teacher = $this->headersFor(User::where('email', 'prof@sirh.local')->firstOrFail());
        $this->as($teacher)->getJson('/api/internships/offers')->assertStatus(403);
    }
}

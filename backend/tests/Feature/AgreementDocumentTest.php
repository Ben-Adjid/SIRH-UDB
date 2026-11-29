<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\InternshipApplication;
use App\Models\InternshipOffer;
use App\Models\PartnerCompany;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La liste des candidatures expose l'identifiant de la convention (nécessaire à la signature),
 * et le document n'est accessible qu'à la scolarité et à l'étudiant concerné.
 */
class AgreementDocumentTest extends TestCase
{
    use RefreshDatabase;

    private array $adminHeaders;
    private array $ownerHeaders;
    private array $otherStudentHeaders;
    private int $applicationId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $company = PartnerCompany::create(['name' => 'Entreprise Doc', 'status' => 'active']);
        $offer = InternshipOffer::create([
            'company_id' => $company->id, 'title' => 'Stage Doc', 'duration_weeks' => 6, 'level' => 'L1',
            'status' => 'open', 'deadline' => now()->addMonth()->toDateString(),
        ]);

        $owner = $this->student('DOC-OWN', true);
        $other = $this->student('DOC-OTH', true);
        $application = InternshipApplication::create([
            'internship_offer_id' => $offer->id, 'student_id' => $owner->id, 'status' => 'accepted', 'decided_at' => now(),
        ]);
        $this->applicationId = $application->id;

        $this->adminHeaders = $this->headersFor(User::where('email', 'admin@sirh.local')->firstOrFail());
        $this->ownerHeaders = $this->headersFor($owner->user);
        $this->otherStudentHeaders = $this->headersFor($other->user);
    }

    private function student(string $matricule, bool $inGood): Student
    {
        $user = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $user->assignRole('student');
        $student = Student::create([
            'user_id' => $user->id, 'matricule' => $matricule, 'level' => 'L1', 'status' => 'active',
            'financial_status' => $inGood ? 'a_jour' : 'impaye',
        ]);
        if ($inGood) {
            ReenrollmentRequest::create([
                'student_id' => $student->id, 'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
                'level' => 'L1', 'status' => 'approved', 'submitted_at' => now(),
            ]);
        }
        return $student;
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

    public function test_application_listing_exposes_agreement_id_for_signature(): void
    {
        $this->as($this->adminHeaders)->postJson("/api/internships/applications/{$this->applicationId}/agreement")->assertStatus(201);

        $offerId = InternshipApplication::find($this->applicationId)->internship_offer_id;
        $response = $this->as($this->adminHeaders)->getJson("/api/internships/offers/{$offerId}/applications");
        $response->assertOk();
        $agreementId = $response->json('data.0.agreement.id');
        $this->assertNotNull($agreementId);

        $this->as($this->adminHeaders)->patchJson("/api/internships/agreements/{$agreementId}/sign")->assertOk();
        $this->as($this->adminHeaders)->getJson("/api/internships/agreements/{$agreementId}/document")
            ->assertOk()
            ->assertJson(['status' => 'signed', 'company' => ['name' => 'Entreprise Doc']]);
    }

    public function test_document_only_for_managers_and_owner(): void
    {
        $this->as($this->adminHeaders)->postJson("/api/internships/applications/{$this->applicationId}/agreement")->assertStatus(201);
        $agreementId = \App\Models\InternshipAgreement::where('internship_application_id', $this->applicationId)->value('id');

        $this->as($this->ownerHeaders)->getJson("/api/internships/agreements/{$agreementId}/document")->assertOk();
        $this->as($this->otherStudentHeaders)->getJson("/api/internships/agreements/{$agreementId}/document")->assertStatus(403);
        $this->as($this->ownerHeaders)->getJson('/api/student/agreements')
            ->assertOk()
            ->assertJsonPath('data.0.id', $agreementId);
    }
}

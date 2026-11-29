<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobCriterion;
use App\Models\JobOffer;
use App\Models\Ufr;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Recrutement : offres, candidature publique, grille, notes pondérées, embauche.
 */
class RecruitmentTest extends TestCase
{
    use RefreshDatabase;

    private array $adminHeaders;
    private array $rhHeaders;
    private array $teacherHeaders;
    private User $rhUser;
    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $this->adminUser = User::where('email', 'admin@sirh.local')->firstOrFail();
        $this->rhUser = User::where('email', 'rh@sirh.local')->firstOrFail();
        $this->adminHeaders = $this->headersFor($this->adminUser);
        $this->rhHeaders = $this->headersFor($this->rhUser);
        $this->teacherHeaders = $this->headersFor(User::where('email', 'prof@sirh.local')->firstOrFail());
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

    private function openOffer(array $attrs = []): JobOffer
    {
        return JobOffer::create(array_merge([
            'title' => 'Enseignant-chercheur en informatique',
            'contract_type' => 'contrat_enseignant',
            'ufr_id' => Ufr::first()->id,
            'status' => 'open',
            'deadline' => now()->addMonth()->toDateString(),
            'created_by' => $this->adminUser->id,
        ], $attrs));
    }

    private function candidate(JobOffer $offer, array $attrs = []): JobApplication
    {
        return JobApplication::create(array_merge([
            'reference' => 'REC-TEST-' . uniqid(),
            'job_offer_id' => $offer->id,
            'full_name' => 'Candidat Test',
            'email' => uniqid() . '@example.com',
            'status' => 'received',
            'consent_at' => now(),
        ], $attrs));
    }

    public function test_public_sees_only_open_offers_not_past_deadline(): void
    {
        $open = $this->openOffer();
        $this->openOffer(['status' => 'draft']);
        $this->openOffer(['deadline' => now()->subDay()->toDateString()]);

        $response = $this->getJson('/api/public/job-offers');
        $response->assertOk();
        $this->assertSame([$open->id], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_application_requires_consent_and_is_refused_twice(): void
    {
        $offer = $this->openOffer();
        $payload = ['full_name' => 'Awa Diop', 'email' => 'awa@example.com'];

        $this->postJson("/api/public/job-offers/{$offer->id}/applications", $payload)->assertStatus(422);

        $ok = $this->postJson("/api/public/job-offers/{$offer->id}/applications", $payload + ['consent' => true]);
        $ok->assertStatus(201);
        $this->assertStringStartsWith('REC-', $ok->json('reference'));

        $this->postJson("/api/public/job-offers/{$offer->id}/applications", $payload + ['consent' => true])
            ->assertStatus(422);
    }

    public function test_closed_offer_refuses_applications(): void
    {
        $offer = $this->openOffer(['status' => 'closed']);

        $this->postJson("/api/public/job-offers/{$offer->id}/applications", [
            'full_name' => 'Retard', 'email' => 'retard@example.com', 'consent' => true,
        ])->assertStatus(422);
    }

    public function test_offer_cannot_be_published_without_evaluation_grid(): void
    {
        $offer = JobOffer::create([
            'title' => 'Poste test', 'contract_type' => 'vacation', 'status' => 'draft', 'created_by' => $this->rhUser->id,
        ]);

        $this->as($this->rhHeaders)->putJson("/api/recruitment/offers/{$offer->id}", ['status' => 'open'])
            ->assertStatus(422);

        $this->as($this->rhHeaders)->putJson("/api/recruitment/offers/{$offer->id}/criteria", [
            'criteria' => [['label' => 'Expérience', 'weight' => 2]],
        ])->assertOk();

        $this->as($this->rhHeaders)->putJson("/api/recruitment/offers/{$offer->id}", ['status' => 'open'])
            ->assertOk();
    }

    public function test_weighted_score_combines_evaluators_and_criteria(): void
    {
        $offer = $this->openOffer();
        $experience = JobCriterion::create(['job_offer_id' => $offer->id, 'label' => 'Expérience', 'weight' => 2]);
        $motivation = JobCriterion::create(['job_offer_id' => $offer->id, 'label' => 'Motivation', 'weight' => 1]);
        $application = $this->candidate($offer);

        $this->as($this->adminHeaders)->putJson("/api/recruitment/applications/{$application->id}/scores", [
            'scores' => [
                ['criterion_id' => $experience->id, 'score' => 5],
                ['criterion_id' => $motivation->id, 'score' => 0],
            ],
        ])->assertOk();

        $list = $this->as($this->rhHeaders)->getJson("/api/recruitment/offers/{$offer->id}/applications");
        $list->assertOk();
        // Expérience 5/5 (poids 2) et motivation 0/5 (poids 1) : (100*2 + 0*1) / 3 = 66.7
        $this->assertEquals(66.7, $list->json('data.0.score'));
    }

    public function test_only_shortlisted_candidate_can_be_hired_and_gets_an_account(): void
    {
        $offer = $this->openOffer();
        $application = $this->candidate($offer, ['email' => 'recrue@example.com', 'full_name' => 'Recrue Test']);

        $this->as($this->rhHeaders)->postJson("/api/recruitment/applications/{$application->id}/hire", [
            'role' => 'accountant',
        ])->assertStatus(422);

        $this->as($this->rhHeaders)->patchJson("/api/recruitment/applications/{$application->id}/status", [
            'status' => 'shortlisted',
        ])->assertOk();

        $this->as($this->rhHeaders)->postJson("/api/recruitment/applications/{$application->id}/hire", [
            'role' => 'accountant',
        ])->assertStatus(201);

        $hired = User::where('email', 'recrue@example.com')->firstOrFail();
        $this->assertTrue($hired->hasRole('accountant'));
        $this->assertSame('hired', $application->fresh()->status);
    }

    public function test_teacher_hire_requires_ufr(): void
    {
        $offer = $this->openOffer();
        $application = $this->candidate($offer, ['status' => 'interview', 'email' => 'prof.new@example.com']);

        $this->as($this->adminHeaders)->postJson("/api/recruitment/applications/{$application->id}/hire", [
            'role' => 'teacher',
        ])->assertStatus(422);
    }

    public function test_teacher_cannot_manage_recruitment(): void
    {
        $this->as($this->teacherHeaders)->getJson('/api/recruitment/offers')->assertStatus(403);
    }
}

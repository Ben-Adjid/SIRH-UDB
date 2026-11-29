<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * CV téléversé : stockage privé, téléchargement réservé à la RH, suppression à la purge.
 */
class RecruitmentCvTest extends TestCase
{
    use RefreshDatabase;

    private JobOffer $offer;
    private array $rhHeaders;
    private array $teacherHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);
        Storage::fake('local');

        $admin = User::where('email', 'admin@sirh.local')->firstOrFail();
        $this->offer = JobOffer::create([
            'title' => 'Poste CV', 'contract_type' => 'vacation', 'status' => 'open',
            'deadline' => now()->addMonth()->toDateString(), 'created_by' => $admin->id,
        ]);
        $this->rhHeaders = ['Authorization' => 'Bearer ' . User::where('email', 'rh@sirh.local')->firstOrFail()->createToken('t')->plainTextToken];
        $this->teacherHeaders = ['Authorization' => 'Bearer ' . User::where('email', 'prof@sirh.local')->firstOrFail()->createToken('t')->plainTextToken];
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    public function test_candidate_uploads_pdf_cv_stored_privately(): void
    {
        $file = UploadedFile::fake()->create('cv.pdf', 200, 'application/pdf');

        $response = $this->post("/api/public/job-offers/{$this->offer->id}/applications", [
            'full_name' => 'Candidat Fichier', 'email' => 'fichier@example.com', 'consent' => '1', 'cv' => $file,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201);
        $application = JobApplication::where('email', 'fichier@example.com')->firstOrFail();
        $this->assertNotNull($application->cv_path);
        Storage::disk('local')->assertExists($application->cv_path);
    }

    public function test_cv_must_be_pdf_or_word_and_under_5mb(): void
    {
        $this->post("/api/public/job-offers/{$this->offer->id}/applications", [
            'full_name' => 'Mauvais Fichier', 'email' => 'mauvais@example.com', 'consent' => '1',
            'cv' => UploadedFile::fake()->create('photo.png', 10, 'image/png'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post("/api/public/job-offers/{$this->offer->id}/applications", [
            'full_name' => 'Trop Gros', 'email' => 'gros@example.com', 'consent' => '1',
            'cv' => UploadedFile::fake()->create('gros.pdf', 6000, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_hr_downloads_cv_and_teacher_cannot(): void
    {
        $path = Storage::disk('local')->putFile('cv', UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf'));
        $application = JobApplication::create([
            'reference' => 'REC-CV-1', 'job_offer_id' => $this->offer->id, 'full_name' => 'Avec CV',
            'email' => 'avec.cv@example.com', 'status' => 'received', 'consent_at' => now(), 'cv_path' => $path,
        ]);

        $this->as($this->rhHeaders)->get("/api/recruitment/applications/{$application->id}/cv")
            ->assertOk()
            ->assertHeader('content-disposition');

        $this->as($this->teacherHeaders)->get("/api/recruitment/applications/{$application->id}/cv")
            ->assertStatus(403);
    }

    public function test_purge_deletes_cv_file_with_application(): void
    {
        $path = Storage::disk('local')->putFile('cv', UploadedFile::fake()->create('ancien.pdf', 10, 'application/pdf'));
        $application = JobApplication::create([
            'reference' => 'REC-OLD-CV', 'job_offer_id' => $this->offer->id, 'full_name' => 'Ancien CV',
            'email' => 'ancien.cv@example.com', 'status' => 'rejected', 'consent_at' => now(),
            'decided_at' => now()->subMonths(13), 'cv_path' => $path,
        ]);

        $this->artisan('sirh:purge-recruitment')->assertExitCode(0);

        $this->assertNull(JobApplication::find($application->id));
        Storage::disk('local')->assertMissing($path);
    }
}

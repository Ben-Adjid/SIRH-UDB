<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\JobApplication;
use App\Models\JobOffer;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Models\User;
use App\Services\EmailNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Notifications par e-mail : envoi, préférence utilisateur, tolérance aux pannes.
 */
class EmailNotificationsTest extends TestCase
{
    use RefreshDatabase, \Tests\Concerns\CompletesDossier;

    private array $adminHeaders;
    private User $studentUser;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);
        config(['mail.default' => 'array']);
        Mail::purge();

        $this->adminHeaders = ['Authorization' => 'Bearer ' . User::where('email', 'admin@sirh.local')->firstOrFail()->createToken('t')->plainTextToken];

        $this->studentUser = User::factory()->create(['status' => 'active', 'is_activated' => true, 'email' => 'etudiant.mail@example.com']);
        $this->studentUser->assignRole('student');
        $this->student = Student::create([
            'user_id' => $this->studentUser->id, 'matricule' => 'MAIL-001', 'level' => 'L1', 'status' => 'active',
            'financial_status' => 'non_renseigne',
        ]);
        $this->completeDossier($this->student);
        ReenrollmentRequest::create([
            'student_id' => $this->student->id, 'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'level' => 'L1', 'status' => 'submitted', 'submitted_at' => now(),
        ]);
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    /** Destinataires des e-mails envoyés pendant le test (transport « array »). */
    private function sentTo(): array
    {
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();
        return collect($transport->messages())->flatMap(fn($m) => collect($m->getOriginalMessage()->getTo())->map(fn($a) => $a->getAddress()))->all();
    }

    public function test_reenrollment_decision_sends_email_to_student(): void
    {
        $id = ReenrollmentRequest::where('student_id', $this->student->id)->value('id');

        $this->as($this->adminHeaders)->patchJson("/api/reenrollments/{$id}/review", ['decision' => 'approve'])->assertOk();

        $this->assertContains('etudiant.mail@example.com', $this->sentTo());
    }

    public function test_student_who_disabled_emails_receives_none(): void
    {
        $this->studentUser->update(['email_notifications' => false]);
        $id = ReenrollmentRequest::where('student_id', $this->student->id)->value('id');

        $this->as($this->adminHeaders)->patchJson("/api/reenrollments/{$id}/review", ['decision' => 'approve'])->assertOk();

        $this->assertNotContains('etudiant.mail@example.com', $this->sentTo());
    }

    public function test_student_can_update_email_preference(): void
    {
        $headers = ['Authorization' => 'Bearer ' . $this->studentUser->createToken('t')->plainTextToken];

        $this->as($headers)->putJson('/api/me/notification-preferences', ['email_notifications' => false])->assertOk();
        $this->assertFalse($this->studentUser->fresh()->email_notifications);

        $this->as($headers)->getJson('/api/me/notification-preferences')
            ->assertOk()
            ->assertJson(['email_notifications' => false]);
    }

    public function test_mail_failure_never_blocks_the_business_action(): void
    {
        config(['mail.mailers.array' => ['transport' => 'array'], 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        app('mail.manager')->forgetMailers();

        $id = ReenrollmentRequest::where('student_id', $this->student->id)->value('id');
        $this->as($this->adminHeaders)->patchJson("/api/reenrollments/{$id}/review", ['decision' => 'approve'])
            ->assertOk();

        $this->assertSame('approved', ReenrollmentRequest::find($id)->status);
        $this->assertFalse(EmailNotifier::toAddress('nobody@example.com', 'Test', 'Message'));
    }

    public function test_candidate_receives_interview_invitation(): void
    {
        $offer = JobOffer::create(['title' => 'Poste mail', 'contract_type' => 'vacation', 'status' => 'open', 'created_by' => $this->studentUser->id]);
        $candidate = JobApplication::create([
            'reference' => 'REC-MAIL-1', 'job_offer_id' => $offer->id, 'full_name' => 'Candidat Mail',
            'email' => 'candidat.mail@example.com', 'status' => 'received', 'consent_at' => now(),
        ]);

        $this->as($this->adminHeaders)->patchJson("/api/recruitment/applications/{$candidate->id}/status", ['status' => 'interview'])
            ->assertOk();

        $this->assertContains('candidat.mail@example.com', $this->sentTo());
    }
}

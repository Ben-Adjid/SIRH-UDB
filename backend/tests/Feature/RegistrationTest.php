<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AppSetting;
use App\Models\ReenrollmentRequest;
use App\Models\Student;
use App\Models\StudentAppointment;
use App\Models\StudentDocument;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Dossier d'inscription, paiement au guichet, rendez-vous et validation de la réinscription.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;
    private array $studentHeaders;
    private array $rhHeaders;
    private array $accountantHeaders;
    private array $teacherHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);
        Storage::fake('local');

        $user = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $user->assignRole('student');
        $this->student = Student::create([
            'user_id' => $user->id, 'matricule' => 'REG-001', 'level' => 'L1', 'ufr_id' => 1,
            'status' => 'active', 'financial_status' => 'non_renseigne',
        ]);
        ReenrollmentRequest::create([
            'student_id' => $this->student->id, 'academic_year_id' => AcademicYear::where('is_active', true)->value('id'),
            'level' => 'L1', 'status' => 'submitted', 'submitted_at' => now(),
        ]);

        $this->studentHeaders = $this->headersFor($user);
        $this->rhHeaders = $this->headersFor(User::where('email', 'rh@sirh.local')->firstOrFail());
        $this->accountantHeaders = $this->headersFor(User::where('email', 'compta@sirh.local')->firstOrFail());
        $this->teacherHeaders = $this->headersFor(User::where('email', 'prof@sirh.local')->firstOrFail());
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

    private function upload(string $type, string $name = 'piece.pdf', int $kb = 50)
    {
        return $this->as($this->studentHeaders)->post('/api/student/dossier/documents', [
            'type' => $type,
            'file' => UploadedFile::fake()->create($name, $kb, 'application/pdf'),
        ], ['Accept' => 'application/json']);
    }

    private function validateAllDocuments(): void
    {
        foreach (StudentDocument::REQUIRED as $type) {
            $doc = $this->upload($type)->assertStatus(201);
            $id = $doc->json('document.id');
            $this->as($this->rhHeaders)->patchJson("/api/student-documents/{$id}/review", ['decision' => 'validate'])->assertOk();
        }
    }

    private function reenrollmentId(): int
    {
        return ReenrollmentRequest::where('student_id', $this->student->id)->value('id');
    }

    public function test_student_uploads_a_document_stored_privately(): void
    {
        $response = $this->upload(StudentDocument::REQUIRED[0]);

        $response->assertStatus(201)->assertJsonPath('document.status', 'submitted');
        Storage::disk('local')->assertExists(StudentDocument::first()->file_path);
    }

    public function test_upload_refuses_unsupported_file_type(): void
    {
        $this->as($this->studentHeaders)->post('/api/student/dossier/documents', [
            'type' => 'photo',
            'file' => UploadedFile::fake()->create('script.exe', 10, 'application/octet-stream'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_approval_refused_while_dossier_is_incomplete(): void
    {
        $this->upload('photo')->assertStatus(201);

        $this->as($this->rhHeaders)->patchJson('/api/reenrollments/' . $this->reenrollmentId() . '/review', ['decision' => 'approve'])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Dossier incomplet : Pièce d\'identité, Acte de naissance, Diplôme ou attestation du niveau précédent, Photo d\'identité.']);
    }

    public function test_complete_validated_dossier_allows_approval(): void
    {
        $this->validateAllDocuments();

        $this->as($this->rhHeaders)->patchJson('/api/reenrollments/' . $this->reenrollmentId() . '/review', ['decision' => 'approve'])
            ->assertOk();
    }

    public function test_rejected_document_must_be_replaced_before_approval(): void
    {
        $this->validateAllDocuments();
        $photo = StudentDocument::where('type', 'photo')->firstOrFail();
        $this->as($this->rhHeaders)->patchJson("/api/student-documents/{$photo->id}/review", ['decision' => 'reject', 'note' => 'Photo floue'])->assertOk();

        $this->as($this->rhHeaders)->patchJson('/api/reenrollments/' . $this->reenrollmentId() . '/review', ['decision' => 'approve'])
            ->assertStatus(422);
    }

    public function test_payment_required_before_approval_when_fee_is_configured(): void
    {
        AppSetting::put('tuition.fee.L1', '100000');
        $this->validateAllDocuments();

        $this->as($this->rhHeaders)->patchJson('/api/reenrollments/' . $this->reenrollmentId() . '/review', ['decision' => 'approve'])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Aucun paiement enregistré : le paiement doit être fait au guichet avant la validation.']);

        $this->as($this->accountantHeaders)->postJson("/api/students/{$this->student->id}/payments", [
            'amount' => 40000, 'method' => 'cash', 'paid_at' => now()->toDateString(),
        ])->assertStatus(200)->assertJsonPath('payments.balance', 60000);

        $this->assertSame('partiel', $this->student->fresh()->financial_status);

        $this->as($this->accountantHeaders)->postJson("/api/students/{$this->student->id}/payments", [
            'amount' => 60000, 'method' => 'bank_transfer', 'reference' => 'VIR-1', 'paid_at' => now()->toDateString(),
        ])->assertOk();

        $this->assertSame('a_jour', $this->student->fresh()->financial_status);
        $this->as($this->rhHeaders)->patchJson('/api/reenrollments/' . $this->reenrollmentId() . '/review', ['decision' => 'approve'])
            ->assertOk();
    }

    public function test_manual_financial_status_is_locked_when_fee_is_configured(): void
    {
        AppSetting::put('tuition.fee.L1', '100000');

        $this->as($this->accountantHeaders)->patchJson("/api/students/{$this->student->id}/financial-status", ['financial_status' => 'a_jour'])
            ->assertStatus(422);
    }

    public function test_only_accountant_or_admin_records_payments(): void
    {
        $this->as($this->teacherHeaders)->postJson("/api/students/{$this->student->id}/payments", [
            'amount' => 1000, 'method' => 'cash', 'paid_at' => now()->toDateString(),
        ])->assertStatus(403);
    }

    public function test_appointment_request_is_scheduled_then_closed(): void
    {
        $date = now()->addDays(3)->toDateString();
        $this->as($this->studentHeaders)->postJson('/api/student/appointments', ['purpose' => 'reenrollment', 'requested_date' => $date])
            ->assertStatus(201);
        $this->as($this->studentHeaders)->postJson('/api/student/appointments', ['purpose' => 'payment', 'requested_date' => $date])
            ->assertStatus(422);

        $appointment = StudentAppointment::firstOrFail();
        $this->as($this->rhHeaders)->patchJson("/api/appointments/{$appointment->id}", [
            'action' => 'schedule', 'slot_at' => now()->addDays(3)->setTime(10, 30)->toDateTimeString(),
        ])->assertOk()->assertJsonPath('status', 'scheduled');

        $this->as($this->rhHeaders)->patchJson("/api/appointments/{$appointment->id}", ['action' => 'done'])
            ->assertOk()->assertJsonPath('status', 'done');
    }

    public function test_document_file_visible_to_staff_only(): void
    {
        $id = $this->upload('photo')->json('document.id');

        $this->as($this->rhHeaders)->get("/api/student-documents/{$id}/file")->assertOk();
        $this->as($this->studentHeaders)->get("/api/student-documents/{$id}/file")->assertStatus(403);
    }

    public function test_student_dossier_shows_balance_and_documents(): void
    {
        AppSetting::put('tuition.fee.L1', '50000');
        $this->upload('photo')->assertStatus(201);

        $response = $this->as($this->studentHeaders)->getJson('/api/student/dossier');
        $response->assertOk()
            ->assertJsonPath('payments.fee', 50000)
            ->assertJsonPath('payments.balance', 50000);
        $this->assertNotEmpty($response->json('dossier.items'));
    }
}

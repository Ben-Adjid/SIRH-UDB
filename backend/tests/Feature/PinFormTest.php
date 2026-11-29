<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Formulaire de PIN du pointage : un PIN faux doit renvoyer une erreur de validation,
 * jamais une erreur serveur, qu'il soit stocké en clair ou haché.
 */
class PinFormTest extends TestCase
{
    use RefreshDatabase;

    private array $headers;
    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $user = User::where('email', 'prof@sirh.local')->firstOrFail();
        $this->teacher = Teacher::where('user_id', $user->id)->firstOrFail();
        $this->headers = ['Authorization' => 'Bearer ' . $user->createToken('t')->plainTextToken];
    }

    private function checkIn(string $pin)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($this->headers)->postJson('/api/attendance/check-in', ['pin' => $pin]);
    }

    public function test_wrong_pin_with_plain_stored_value_is_refused_cleanly(): void
    {
        $this->teacher->update(['pin_code' => '4889']);

        $response = $this->checkIn('0000');

        $response->assertStatus(422)->assertJson(['message' => 'Code PIN invalide']);
    }

    public function test_wrong_pin_with_hashed_stored_value_is_refused_cleanly(): void
    {
        $this->teacher->update(['pin_code' => Hash::make('4889')]);

        $this->checkIn('0000')->assertStatus(422)->assertJson(['message' => 'Code PIN invalide']);
        $this->assertNotSame(500, $this->checkIn('0000')->status());
    }

    public function test_correct_pin_is_accepted_past_pin_validation(): void
    {
        $this->teacher->update(['pin_code' => '4889']);

        $response = $this->checkIn('4889');

        $this->assertNotSame('Code PIN invalide', $response->json('message'));
    }
}

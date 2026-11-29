<?php

namespace Tests\Feature;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Régressions relevées au balayage des points d'accès : pas d'erreur 500 sur des refus d'accès.
 */
class RegressionFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_factor_secret_is_available_to_authenticated_users(): void
    {
        $this->seed(\Database\Seeders\CompleteSeeder::class);
        $admin = User::where('email', 'admin@sirh.local')->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer ' . $admin->createToken('t')->plainTextToken])
            ->getJson('/api/auth/2fa/secret')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->getJson('/api/auth/2fa/secret')->assertStatus(401);
    }

    public function test_teacher_cannot_list_documents_of_another_teacher_and_gets_403_not_500(): void
    {
        $this->seed(\Database\Seeders\CompleteSeeder::class);
        $prof = User::where('email', 'prof@sirh.local')->firstOrFail();
        $other = Teacher::where('user_id', '!=', $prof->id)->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer ' . $prof->createToken('t')->plainTextToken])
            ->getJson('/api/teachers/' . $other->id . '/documents')
            ->assertStatus(403);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Console plateforme : identité de l'établissement, comptes administrateurs, droits.
 */
class PlatformTest extends TestCase
{
    use RefreshDatabase;

    private array $superHeaders;
    private array $adminHeaders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CompleteSeeder::class);

        $super = User::factory()->create(['status' => 'active', 'is_activated' => true]);
        $super->assignRole('super_admin');
        $this->superHeaders = ['Authorization' => 'Bearer ' . $super->createToken('test')->plainTextToken];

        $this->adminHeaders = ['Authorization' => 'Bearer ' . User::where('email', 'admin@sirh.local')->firstOrFail()->createToken('test')->plainTextToken];
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    public function test_public_establishment_is_available_without_login(): void
    {
        $this->getJson('/api/public/establishment')
            ->assertOk()
            ->assertJsonStructure(['name', 'short_name']);
    }

    public function test_only_super_admin_accesses_the_platform_console(): void
    {
        $this->as($this->superHeaders)->getJson('/api/platform/overview')->assertOk()->assertJsonStructure(['users', 'students_active']);
        $this->as($this->adminHeaders)->getJson('/api/platform/overview')->assertStatus(403);
        $this->as($this->adminHeaders)->putJson('/api/platform/establishment', ['name' => 'X', 'short_name' => 'X'])->assertStatus(403);
    }

    public function test_super_admin_changes_establishment_identity(): void
    {
        $this->as($this->superHeaders)->putJson('/api/platform/establishment', [
            'name' => 'Institut Supérieur Test',
            'short_name' => 'IST',
            'support_email' => 'support@ist.example',
        ])->assertOk();

        $this->getJson('/api/public/establishment')
            ->assertOk()
            ->assertJson(['name' => 'Institut Supérieur Test', 'short_name' => 'IST']);
    }

    public function test_super_admin_creates_establishment_admin_account(): void
    {
        $this->as($this->superHeaders)->postJson('/api/platform/admins', [
            'name' => 'Directeur Test',
            'email' => 'directeur@example.com',
        ])->assertStatus(201);

        $created = User::where('email', 'directeur@example.com')->firstOrFail();
        $this->assertTrue($created->hasRole('admin'));
        $this->assertFalse($created->hasRole('super_admin'));
    }

    public function test_last_active_admin_cannot_be_deactivated(): void
    {
        $seeded = User::where('email', 'admin@sirh.local')->firstOrFail();

        $this->as($this->superHeaders)->patchJson("/api/platform/admins/{$seeded->id}/toggle")
            ->assertStatus(422);
    }

    public function test_admin_can_be_deactivated_when_another_admin_is_active(): void
    {
        $this->as($this->superHeaders)->postJson('/api/platform/admins', [
            'name' => 'Second Admin',
            'email' => 'second@example.com',
        ])->assertStatus(201);
        $second = User::where('email', 'second@example.com')->firstOrFail();
        $second->update(['status' => 'active']);

        $this->as($this->superHeaders)->patchJson("/api/platform/admins/{$second->id}/toggle")
            ->assertOk()
            ->assertJson(['status' => 'inactive']);
        $this->assertSame('inactive', $second->fresh()->status);
    }


    public function test_create_super_admin_command_refuses_when_one_exists_and_creates_when_none(): void
    {
        // Le setUp a déjà créé un super-administrateur : la commande doit refuser
        $this->artisan('sirh:create-super-admin', ['email' => 'owner@example.com', 'name' => 'Propriétaire'])->assertExitCode(1);

        // Sans super-administrateur, la commande crée le compte
        User::whereHas('roles', fn($q) => $q->where('name', 'super_admin'))->get()->each->removeRole('super_admin');
        $this->artisan('sirh:create-super-admin', ['email' => 'owner@example.com', 'name' => 'Propriétaire'])->assertExitCode(0);
        $this->assertTrue(User::where('email', 'owner@example.com')->firstOrFail()->hasRole('super_admin'));
    }
}

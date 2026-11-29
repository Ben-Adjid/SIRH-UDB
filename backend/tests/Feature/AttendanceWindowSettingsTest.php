<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fenêtres de pointage paramétrables depuis la console plateforme.
 */
class AttendanceWindowSettingsTest extends TestCase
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
        $this->superHeaders = ['Authorization' => 'Bearer ' . $super->createToken('t')->plainTextToken];
        $this->adminHeaders = ['Authorization' => 'Bearer ' . User::where('email', 'admin@sirh.local')->firstOrFail()->createToken('t')->plainTextToken];
    }

    private function as(array $headers)
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders($headers);
    }

    public function test_defaults_are_fifteen_minutes(): void
    {
        $this->as($this->superHeaders)->getJson('/api/platform/attendance-window')
            ->assertOk()
            ->assertJson(['check_in_early_minutes' => 15, 'late_threshold_minutes' => 15]);
    }

    public function test_super_admin_changes_window_and_it_applies_to_schedules(): void
    {
        $this->as($this->superHeaders)->putJson('/api/platform/attendance-window', [
            'check_in_early_minutes' => 30,
            'late_threshold_minutes' => 10,
        ])->assertOk();

        $this->assertSame('30', AppSetting::get('attendance.check_in_early_minutes'));
        $this->assertSame('10', AppSetting::get('attendance.late_threshold_minutes'));
    }

    public function test_admin_cannot_change_attendance_window(): void
    {
        $this->as($this->adminHeaders)->putJson('/api/platform/attendance-window', [
            'check_in_early_minutes' => 5,
            'late_threshold_minutes' => 5,
        ])->assertStatus(403);
    }
}

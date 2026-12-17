<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 0 smoke test: the app boots, migrations run, auth pages render,
 * and the database connection is genuinely MySQL (per POS_DEVELOPMENT_PLAN.md §0.1/§1).
 */
class Phase0FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_connection_is_mysql(): void
    {
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('mysql', DB::connection()->getDriverName());

        DB::connection()->getPdo();
    }

    public function test_settings_table_has_its_single_seeded_row(): void
    {
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $this->assertDatabaseHas('settings', [
            'id' => 1,
            'allow_negative_stock' => false,
            'allow_negative_account_balance' => false,
        ]);
    }

    public function test_welcome_page_renders(): void
    {
        $this->get('/')->assertStatus(200);
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertStatus(200)->assertSee('Log in');
    }

    public function test_forgot_password_page_renders(): void
    {
        $this->get('/forgot-password')->assertStatus(200);
    }

    public function test_guest_cannot_see_dashboard(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    /**
     * Public self-registration is intentionally disabled (Phase 1 security
     * correction) — this is an internal business app, staff accounts are
     * created only by an Admin via User Management.
     */
    public function test_public_registration_route_does_not_exist(): void
    {
        $this->get('/register')->assertStatus(404);
        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertStatus(404);

        $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = \App\Models\User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }
}

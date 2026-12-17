<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression tests for the Phase 1 security correction:
 * public self-registration disabled, role/permission mapping verified,
 * bootstrap admin hardened.
 */
class Phase1SecurityCorrectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function cashier(): User
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');

        return $user;
    }

    public function test_guest_cannot_register(): void
    {
        $this->get('/register')->assertStatus(404);
        $this->post('/register', [
            'name' => 'Anyone',
            'email' => 'anyone@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertStatus(404);

        $this->assertDatabaseMissing('users', ['email' => 'anyone@example.com']);
        $this->assertGuest();
    }

    public function test_no_alternate_public_registration_endpoint_exists(): void
    {
        foreach (['/register', '/signup', '/sign-up', '/users/create', '/users'] as $path) {
            if (in_array($path, ['/users/create', '/users'], true)) {
                // These exist, but only behind auth — guest must be redirected, not allowed through.
                $this->get($path)->assertRedirect('/login');
                continue;
            }

            $this->get($path)->assertStatus(404);
        }
    }

    public function test_guest_cannot_access_user_management(): void
    {
        $this->get('/users')->assertRedirect('/login');
        $this->get('/users/create')->assertRedirect('/login');
        $this->post('/users', [])->assertRedirect('/login');
    }

    public function test_admin_can_create_users(): void
    {
        $response = $this->actingAs($this->admin())->post('/users', [
            'name' => 'New Staff',
            'email' => 'new-staff@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'cashier',
        ]);

        $response->assertRedirect('/users');
        $this->assertDatabaseHas('users', ['email' => 'new-staff@example.com']);
    }

    public function test_admin_can_assign_any_permitted_role(): void
    {
        $admin = $this->admin();

        foreach (['admin', 'manager', 'cashier'] as $role) {
            $response = $this->actingAs($admin)->post('/users', [
                'name' => "Staff {$role}",
                'email' => "{$role}@example.com",
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => $role,
            ]);

            $response->assertRedirect('/users');
            $created = User::where('email', "{$role}@example.com")->first();
            $this->assertTrue($created->hasRole($role));
        }
    }

    public function test_cashier_cannot_assign_roles(): void
    {
        $cashier = $this->cashier();
        $target = $this->cashier();

        // Cannot create a user with any role at all.
        $this->actingAs($cashier)->post('/users', [
            'name' => 'Attempt',
            'email' => 'attempt@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin',
        ])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'attempt@example.com']);

        // Cannot change an existing user's role either.
        $this->actingAs($cashier)->put("/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => 'admin',
        ])->assertForbidden();
        $this->assertFalse($target->fresh()->hasRole('admin'));
    }

    public function test_no_public_endpoint_can_assign_the_admin_role(): void
    {
        // Every route that can assign a role requires auth; confirm the unauthenticated
        // path is rejected outright (not merely validated) before any role logic runs.
        $this->post('/users', ['role' => 'admin'])->assertRedirect('/login');

        $this->assertSame(1, User::role('admin')->count()); // only the seeded bootstrap admin
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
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

    private function manager(): User
    {
        $user = User::factory()->create();
        $user->assignRole('manager');

        return $user;
    }

    private function cashier(): User
    {
        $user = User::factory()->create();
        $user->assignRole('cashier');

        return $user;
    }

    // --- Unauthorized access (guest) ---

    public function test_guest_is_redirected_from_user_management(): void
    {
        $this->get('/users')->assertRedirect('/login');
        $this->get('/users/create')->assertRedirect('/login');
    }

    // --- Admin permissions ---

    public function test_admin_can_view_user_list(): void
    {
        $this->actingAs($this->admin())->get('/users')->assertOk();
    }

    public function test_admin_can_create_a_user_with_a_role(): void
    {
        $response = $this->actingAs($this->admin())->post('/users', [
            'name' => 'New Cashier',
            'email' => 'new-cashier@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'cashier',
        ]);

        $response->assertRedirect('/users');
        $this->assertDatabaseHas('users', ['email' => 'new-cashier@example.com']);

        $created = User::where('email', 'new-cashier@example.com')->first();
        $this->assertTrue($created->hasRole('cashier'));
    }

    public function test_admin_can_update_a_users_role(): void
    {
        $target = $this->cashier();
        $admin = $this->admin();

        $response = $this->actingAs($admin)->put("/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => 'manager',
        ]);

        $response->assertRedirect('/users');
        $this->assertTrue($target->fresh()->hasRole('manager'));
        $this->assertFalse($target->fresh()->hasRole('cashier'));
    }

    public function test_admin_can_deactivate_another_user(): void
    {
        $target = $this->cashier();

        $this->actingAs($this->admin())
            ->delete("/users/{$target->id}")
            ->assertRedirect('/users');

        $target->refresh();
        $this->assertFalse($target->is_active);
        $this->assertSoftDeleted($target);
    }

    public function test_admin_cannot_deactivate_themselves(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->delete("/users/{$admin->id}")
            ->assertForbidden();

        $this->assertNotSoftDeleted($admin);
    }

    public function test_admin_can_reactivate_a_deactivated_user(): void
    {
        $target = $this->cashier();
        $admin = $this->admin();

        $this->actingAs($admin)->delete("/users/{$target->id}");
        $target->refresh();
        $this->assertTrue($target->trashed());

        $this->actingAs($admin)
            ->post("/users/{$target->id}/reactivate")
            ->assertRedirect('/users');

        $target->refresh();
        $this->assertFalse($target->trashed());
        $this->assertTrue($target->is_active);
    }

    public function test_admin_can_view_roles_and_permissions_page(): void
    {
        $this->actingAs($this->admin())->get('/roles')->assertOk();
    }

    // --- Manager permissions ---

    public function test_manager_can_view_user_list_but_not_create(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)->get('/users')->assertOk();
        $this->actingAs($manager)->get('/users/create')->assertForbidden();
    }

    public function test_manager_cannot_update_or_deactivate_users(): void
    {
        $manager = $this->manager();
        $target = $this->cashier();

        $this->actingAs($manager)->get("/users/{$target->id}/edit")->assertForbidden();
        $this->actingAs($manager)->delete("/users/{$target->id}")->assertForbidden();
    }

    public function test_manager_cannot_view_roles_page(): void
    {
        $this->actingAs($this->manager())->get('/roles')->assertForbidden();
    }

    // --- Cashier permissions ---

    public function test_cashier_cannot_view_user_list(): void
    {
        $this->actingAs($this->cashier())->get('/users')->assertForbidden();
    }

    public function test_cashier_cannot_create_users(): void
    {
        $cashier = $this->cashier();

        $this->actingAs($cashier)->get('/users/create')->assertForbidden();
        $this->actingAs($cashier)->post('/users', [
            'name' => 'X',
            'email' => 'x@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'cashier',
        ])->assertForbidden();
    }

    public function test_cashier_cannot_view_roles_page(): void
    {
        $this->actingAs($this->cashier())->get('/roles')->assertForbidden();
    }

    // --- Permission enforcement at server level (not just hidden UI) ---

    public function test_server_rejects_update_even_when_route_is_called_directly(): void
    {
        $cashier = $this->cashier();
        $target = $this->manager();

        $this->actingAs($cashier)->put("/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => 'admin',
        ])->assertForbidden();

        $this->assertFalse($target->fresh()->hasRole('admin'));
    }

    // --- Validation ---

    public function test_user_creation_requires_a_valid_role(): void
    {
        $this->actingAs($this->admin())->post('/users', [
            'name' => 'Bad Role',
            'email' => 'bad-role@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'superuser',
        ])->assertSessionHasErrors('role');
    }

    public function test_user_creation_requires_unique_email(): void
    {
        $existing = $this->cashier();

        $this->actingAs($this->admin())->post('/users', [
            'name' => 'Dup',
            'email' => $existing->email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'cashier',
        ])->assertSessionHasErrors('email');
    }
}

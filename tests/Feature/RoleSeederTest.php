<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_exactly_three_roles_and_three_permissions(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertSame(3, Role::count());
        $this->assertSame(3, Permission::count());
    }

    public function test_it_is_idempotent_when_run_multiple_times(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertSame(3, Role::count());
        $this->assertSame(3, Permission::count());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_role_has_manage_users_and_manage_roles_permissions(): void
    {
        $this->seed(RoleSeeder::class);

        $admin = Role::findByName('admin');

        $this->assertTrue($admin->hasPermissionTo('manage-users'));
        $this->assertTrue($admin->hasPermissionTo('manage-roles'));
        $this->assertTrue($admin->hasPermissionTo('view-users'));
    }

    public function test_manager_role_can_only_view_users(): void
    {
        $this->seed(RoleSeeder::class);

        $manager = Role::findByName('manager');

        $this->assertTrue($manager->hasPermissionTo('view-users'));
        $this->assertFalse($manager->hasPermissionTo('manage-users'));
        $this->assertFalse($manager->hasPermissionTo('manage-roles'));
    }

    public function test_cashier_role_has_no_user_management_permissions(): void
    {
        $this->seed(RoleSeeder::class);

        $cashier = Role::findByName('cashier');

        $this->assertCount(0, $cashier->permissions);
    }

    public function test_it_seeds_a_bootstrap_admin_user(): void
    {
        $this->seed(RoleSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@pos-software.test', 'is_active' => true]);

        $admin = User::where('email', 'admin@pos-software.test')->first();
        $this->assertTrue($admin->hasRole('admin'));
    }

    public function test_bootstrap_admin_password_is_not_a_hardcoded_literal(): void
    {
        $this->seed(RoleSeeder::class);

        $admin = User::where('email', 'admin@pos-software.test')->first();

        $this->assertFalse(Hash::check('password', $admin->password));
        $this->assertFalse(Hash::check('admin', $admin->password));
        $this->assertFalse(Hash::check('secret', $admin->password));
    }

    public function test_rerunning_seeder_does_not_reset_existing_admin_password(): void
    {
        $this->seed(RoleSeeder::class);

        $admin = User::where('email', 'admin@pos-software.test')->first();
        $originalHash = $admin->password;

        // Simulate an operator manually changing the generated password.
        $admin->forceFill(['password' => Hash::make('a-real-chosen-password')])->save();

        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $admin->refresh();
        $this->assertNotSame($originalHash, $admin->password);
        $this->assertTrue(Hash::check('a-real-chosen-password', $admin->password));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_seeder_never_creates_a_second_admin_if_one_already_exists_under_another_email(): void
    {
        $this->seed(RoleSeeder::class);

        $firstAdmin = User::where('email', 'admin@pos-software.test')->first();
        $firstAdmin->update(['email' => 'owner@example.com']);

        $this->seed(RoleSeeder::class);

        $this->assertSame(1, User::role('admin')->withTrashed()->count());
        $this->assertDatabaseMissing('users', ['email' => 'admin@pos-software.test']);
    }
}

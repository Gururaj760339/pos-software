<?php

namespace Tests\Feature;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
    }
}

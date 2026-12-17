<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Permissions this phase needs, grouped by the role(s) that hold them.
     * Future phases add their own permissions here as their modules are built.
     */
    private const ROLE_PERMISSIONS = [
        'admin' => ['view-users', 'manage-users', 'manage-roles'],
        'manager' => ['view-users'],
        'cashier' => [],
    ];

    /**
     * Safe to run more than once: every permission/role is created with
     * firstOrCreate, and sync (not attach) is used for the permission map,
     * so re-running never produces duplicates (Phase 1 §9 "RoleSeeder idempotency test").
     */
    public function run(): void
    {
        $permissionNames = collect(self::ROLE_PERMISSIONS)->flatten()->unique()->values();

        $permissionNames->each(fn (string $name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));

        foreach (self::ROLE_PERMISSIONS as $roleName => $permissions) {
            $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
        }

        $admin = User::withTrashed()->firstOrCreate(
            ['email' => 'admin@pos-software.test'],
            [
                'name' => 'Administrator',
                'password' => bcrypt('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        if (! $admin->hasRole('admin')) {
            $admin->syncRoles(['admin']);
        }
    }
}

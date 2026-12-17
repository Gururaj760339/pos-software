<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Permissions this phase needs, grouped by the role(s) that hold them.
     * Future phases add their own permissions here as their modules are built.
     */
    private const ROLE_PERMISSIONS = [
        'admin' => ['view-users', 'manage-users', 'manage-roles', 'view-products', 'manage-products', 'manage-categories', 'view-accounts', 'manage-accounts', 'view-stock', 'manage-stock'],
        'manager' => ['view-users', 'view-products', 'manage-products', 'view-accounts', 'manage-accounts', 'view-stock', 'manage-stock'],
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

        $this->seedBootstrapAdmin();
    }

    /**
     * Creates the one-time bootstrap admin needed to use User Management at all
     * (no public registration exists, per the Phase 1 security correction).
     *
     * Never runs more than once in practice:
     *  - skipped entirely if any user already holds the admin role (any email)
     *  - skipped entirely if the target email already belongs to a user
     * so re-running this seeder can never reset an existing admin's password.
     *
     * No password is ever hardcoded into source: ADMIN_DEFAULT_PASSWORD may be
     * set for a controlled first deploy; otherwise a random one is generated
     * and printed once (never logged, never persisted anywhere but the hash).
     */
    private function seedBootstrapAdmin(): void
    {
        if (User::role('admin')->withTrashed()->exists()) {
            return;
        }

        $email = env('ADMIN_DEFAULT_EMAIL', 'admin@pos-software.test');

        if (User::withTrashed()->where('email', $email)->exists()) {
            return;
        }

        $envPassword = env('ADMIN_DEFAULT_PASSWORD');
        $password = $envPassword ?: Str::random(20);

        $admin = User::create([
            'name' => 'Administrator',
            'email' => $email,
            'password' => bcrypt($password),
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $admin->assignRole('admin');

        if (! $envPassword) {
            $this->command?->warn("Bootstrap admin created: {$email}");
            $this->command?->warn("One-time generated password: {$password}");
            $this->command?->warn('This password is shown only once and is not stored anywhere in plaintext. Log in and change it immediately.');
        }
    }
}

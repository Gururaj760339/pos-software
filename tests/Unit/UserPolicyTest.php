<?php

namespace Tests\Unit;

use App\Models\User;
use App\Policies\UserPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    private UserPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->policy = new UserPolicy();
    }

    private function withRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_admin_can_do_everything_except_delete_self(): void
    {
        $admin = $this->withRole('admin');
        $other = $this->withRole('cashier');

        $this->assertTrue($this->policy->viewAny($admin));
        $this->assertTrue($this->policy->create($admin));
        $this->assertTrue($this->policy->update($admin, $other));
        $this->assertTrue($this->policy->delete($admin, $other));
        $this->assertFalse($this->policy->delete($admin, $admin));
        $this->assertFalse($this->policy->forceDelete($admin, $other));
    }

    public function test_manager_can_only_view(): void
    {
        $manager = $this->withRole('manager');
        $other = $this->withRole('cashier');

        $this->assertTrue($this->policy->viewAny($manager));
        $this->assertFalse($this->policy->create($manager));
        $this->assertFalse($this->policy->update($manager, $other));
        $this->assertFalse($this->policy->delete($manager, $other));
    }

    public function test_cashier_has_no_user_management_access(): void
    {
        $cashier = $this->withRole('cashier');
        $other = $this->withRole('cashier');

        $this->assertFalse($this->policy->viewAny($cashier));
        $this->assertFalse($this->policy->create($cashier));
        $this->assertFalse($this->policy->update($cashier, $other));
        $this->assertFalse($this->policy->delete($cashier, $other));
    }

    public function test_force_delete_is_always_denied(): void
    {
        $admin = $this->withRole('admin');
        $other = $this->withRole('cashier');

        $this->assertFalse($this->policy->forceDelete($admin, $other));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountManagementTest extends TestCase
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

    public function test_guest_is_redirected_from_accounts(): void
    {
        $this->get('/accounts')->assertRedirect('/login');
    }

    public function test_cashier_cannot_view_accounts(): void
    {
        $this->actingAs($this->cashier())->get('/accounts')->assertForbidden();
    }

    public function test_admin_can_create_update_deactivate_and_reactivate_an_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/accounts')->assertOk();

        $this->actingAs($admin)->post('/accounts', [
            'name' => 'Main Cash',
            'type' => 'cash',
            'opening_balance' => 0,
        ])->assertRedirect('/accounts');

        $account = Account::where('name', 'Main Cash')->firstOrFail();

        $this->actingAs($admin)->put("/accounts/{$account->id}", [
            'name' => 'Main Cash Drawer',
            'type' => 'cash',
        ])->assertRedirect('/accounts');

        $this->assertSame('Main Cash Drawer', $account->fresh()->name);

        $this->actingAs($admin)->delete("/accounts/{$account->id}")->assertRedirect('/accounts');
        $account->refresh();
        $this->assertTrue($account->trashed());
        $this->assertFalse($account->is_active);

        $this->actingAs($admin)->post("/accounts/{$account->id}/reactivate")->assertRedirect('/accounts');
        $account->refresh();
        $this->assertFalse($account->trashed());
        $this->assertTrue($account->is_active);
    }

    public function test_manager_can_manage_accounts_the_same_as_admin(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)->get('/accounts')->assertOk();
        $this->actingAs($manager)->post('/accounts', [
            'name' => 'Bank Account',
            'type' => 'bank',
        ])->assertRedirect('/accounts');

        $this->assertDatabaseHas('accounts', ['name' => 'Bank Account']);
    }

    public function test_an_account_is_never_hard_deleted(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/accounts', ['name' => 'Cash', 'type' => 'cash']);
        $account = Account::where('name', 'Cash')->firstOrFail();

        $this->actingAs($admin)->delete("/accounts/{$account->id}");

        $this->assertDatabaseHas('accounts', ['id' => $account->id]);
        $this->assertNotNull($account->fresh()->deleted_at);
    }

    public function test_opening_balance_cannot_be_changed_via_update(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/accounts', [
            'name' => 'Cash',
            'type' => 'cash',
            'opening_balance' => 100,
        ]);
        $account = Account::where('name', 'Cash')->firstOrFail();

        $this->actingAs($admin)->put("/accounts/{$account->id}", [
            'name' => 'Cash Renamed',
            'type' => 'cash',
            'opening_balance' => 9999,
        ])->assertRedirect('/accounts');

        $account->refresh();
        $this->assertSame('100.00', (string) $account->opening_balance);
        $this->assertSame('Cash Renamed', $account->name);
    }

    public function test_admin_can_view_the_cash_flow_report(): void
    {
        $this->actingAs($this->admin())->get('/accounts/cash-flow')->assertOk();
    }

    public function test_cashier_cannot_view_the_cash_flow_report(): void
    {
        $this->actingAs($this->cashier())->get('/accounts/cash-flow')->assertForbidden();
    }

    public function test_a_negative_opening_balance_is_rejected(): void
    {
        $this->actingAs($this->admin())->post('/accounts', [
            'name' => 'Cash',
            'type' => 'cash',
            'opening_balance' => -50,
        ])->assertSessionHasErrors('opening_balance');

        $this->assertDatabaseMissing('accounts', ['name' => 'Cash']);
    }
}

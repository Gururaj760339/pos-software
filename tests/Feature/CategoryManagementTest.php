<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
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

    public function test_guest_is_redirected_from_categories(): void
    {
        $this->get('/categories')->assertRedirect('/login');
    }

    public function test_admin_can_view_create_update_and_delete_a_category(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/categories')->assertOk();

        $this->actingAs($admin)->post('/categories', ['name' => 'Beverages'])
            ->assertRedirect('/categories');
        $this->assertDatabaseHas('categories', ['name' => 'Beverages']);

        $category = Category::where('name', 'Beverages')->firstOrFail();

        $this->actingAs($admin)->put("/categories/{$category->id}", ['name' => 'Drinks'])
            ->assertRedirect('/categories');
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'name' => 'Drinks']);

        $this->actingAs($admin)->delete("/categories/{$category->id}")
            ->assertRedirect('/categories');
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_manager_can_view_but_not_create_categories(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)->get('/categories')->assertOk();
        $this->actingAs($manager)->post('/categories', ['name' => 'Snacks'])->assertForbidden();
    }

    public function test_cashier_cannot_view_categories(): void
    {
        $this->actingAs($this->cashier())->get('/categories')->assertForbidden();
    }
}

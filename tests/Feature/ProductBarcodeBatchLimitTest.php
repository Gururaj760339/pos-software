<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Final Integrity Fixes §4: the batch barcode PDF endpoint must
 * reject an oversized catalog with a clear validation response instead of
 * trying to render an unbounded number of products into one PDF.
 */
class ProductBarcodeBatchLimitTest extends TestCase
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

    public function test_a_request_within_the_limit_succeeds(): void
    {
        Product::factory()->count(5)->create(['is_active' => true]);

        $this->actingAs($this->admin())
            ->get('/products/barcode-labels/batch')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_request_exceeding_the_limit_is_rejected_with_a_422(): void
    {
        Product::factory()->count(101)->create(['is_active' => true]);

        $this->actingAs($this->admin())
            ->get('/products/barcode-labels/batch')
            ->assertStatus(422);
    }

    public function test_inactive_products_are_not_counted_against_the_limit(): void
    {
        Product::factory()->count(5)->create(['is_active' => true]);
        Product::factory()->count(150)->create(['is_active' => false]);

        $this->actingAs($this->admin())
            ->get('/products/barcode-labels/batch')
            ->assertOk();
    }

    public function test_guest_cannot_reach_the_batch_endpoint(): void
    {
        Product::factory()->count(5)->create(['is_active' => true]);

        $this->get('/products/barcode-labels/batch')->assertRedirect('/login');
    }

    public function test_cashier_cannot_reach_the_batch_endpoint(): void
    {
        $cashier = User::factory()->create();
        $cashier->assignRole('cashier');

        Product::factory()->count(5)->create(['is_active' => true]);

        $this->actingAs($cashier)->get('/products/barcode-labels/batch')->assertForbidden();
    }
}

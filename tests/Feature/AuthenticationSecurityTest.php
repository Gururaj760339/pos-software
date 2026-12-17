<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuthenticationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_is_stored_hashed_not_plaintext(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->assertNotSame('password123', $user->password);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_active_user_can_log_in(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_deactivated_user_cannot_log_in_even_with_correct_password(): void
    {
        $user = User::factory()->inactive()->create(['password' => Hash::make('password123')]);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected_and_logged(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'description' => 'login_failed',
        ]);
    }

    public function test_successful_login_is_logged(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'description' => 'login',
            'causer_id' => $user->id,
        ]);
    }

    public function test_logout_is_logged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout');

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'description' => 'logout',
            'causer_id' => $user->id,
        ]);
    }

    public function test_blocked_login_for_inactive_user_is_logged(): void
    {
        $user = User::factory()->inactive()->create(['password' => Hash::make('password123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'description' => 'login_blocked_inactive',
            'causer_id' => $user->id,
        ]);
    }

    public function test_password_is_never_logged_in_activity_properties(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        Activity::all()->each(function (Activity $activity) {
            $this->assertStringNotContainsString('password123', json_encode($activity->properties));
        });
    }
}

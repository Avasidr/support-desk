<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();

        // Do not use RefreshDatabase here: verify the target before any writes.
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'pgsql'
            || DB::selectOne('SELECT current_database() AS name')->name !== 'support_desk_test') {
            throw new \RuntimeException('Authentication tests require the separate support_desk_test PostgreSQL database.');
        }

        config([
            'sanctum.stateful' => ['127.0.0.1:5173'],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        $this->withHeader('Origin', 'http://127.0.0.1:5173');

        DB::beginTransaction();
        $this->transactionStarted = true;
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_active_user_can_log_in_with_normalized_email(): void
    {
        $user = User::factory()->create(['email' => 'login@example.test']);
        $response = $this->postJson('/api/auth/login', [
            'email' => ' LOGIN@example.test ',
            'password' => 'factory-only-password',
        ]);
        $response->assertOk()->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'login@example.test')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest('web');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->inactive()->create();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'factory-only-password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest('web');
    }

    public function test_guest_cannot_access_me(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_authenticated_user_can_access_me(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->getJson('/api/auth/me')
            ->assertOk()->assertJsonPath('data.id', $user->id)
            ->assertJsonMissingPath('data.password');
    }

    public function test_inactive_authenticated_user_is_rejected(): void
    {
        $user = User::factory()->inactive()->create();
        $this->actingAs($user, 'web')->getJson('/api/auth/me')->assertForbidden();
        $this->assertGuest('web');
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->postJson('/api/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_repeated_failed_logins_are_rate_limited(): void
    {
        $credentials = ['email' => 'missing@example.test', 'password' => 'incorrect'];
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/auth/login', $credentials)->assertUnprocessable();
        }
        $this->postJson('/api/auth/login', $credentials)->assertStatus(429)->assertHeader('Retry-After');
    }
}

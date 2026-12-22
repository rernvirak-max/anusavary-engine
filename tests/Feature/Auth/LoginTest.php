<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_credentials_start_a_session_and_return_the_current_user(): void
    {
        $user = User::factory()->admin()->create([
            'email' => 'owner@example.test',
            'password' => 'secret-password',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'owner@example.test',
            'password' => 'secret-password',
        ]);

        $login->assertOk()
            ->assertJsonPath('data.email', 'owner@example.test')
            ->assertJsonPath('data.role', 'admin');

        $this->assertAuthenticatedAs($user);

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        User::factory()->create([
            'email' => 'member@example.test',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'member@example.test',
            'password' => 'wrong-password',
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_logout_ends_the_session(): void
    {
        User::factory()->create([
            'email' => 'member@example.test',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'member@example.test',
            'password' => 'secret-password',
        ])->assertOk();

        $this->postJson('/api/logout')->assertOk();

        $this->assertGuest('web');

        // Sanctum caches the user on the guard between requests in the test app.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_removed_accounts_cannot_sign_in(): void
    {
        User::factory()->removed()->create([
            'email' => 'removed@example.test',
            'password' => 'secret-password',
        ]);

        $this->postJson('/api/login', [
            'email' => 'removed@example.test',
            'password' => 'secret-password',
        ])->assertForbidden();

        $this->assertGuest();
    }
}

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

    public function test_login_sets_a_remember_cookie_and_a_ninety_day_session_cookie(): void
    {
        User::factory()->admin()->create([
            'email' => 'owner@example.test',
            'password' => 'secret-password',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'owner@example.test',
            'password' => 'secret-password',
        ])->assertOk();

        $cookies = collect($login->headers->getCookies());
        $remember = $cookies->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));
        $session = $cookies->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($remember, 'Login should set a remember_web_* cookie.');
        $this->assertNotNull($session, 'Login should set the session cookie.');

        $ninetyDays = 90 * 24 * 60 * 60;
        $rememberLifetime = $remember->getMaxAge() > 0
            ? $remember->getMaxAge()
            : $remember->getExpiresTime() - time();
        $sessionLifetime = $session->getMaxAge() > 0
            ? $session->getMaxAge()
            : $session->getExpiresTime() - time();

        $this->assertGreaterThanOrEqual($ninetyDays, $rememberLifetime);
        $this->assertEqualsWithDelta($ninetyDays, $sessionLifetime, 120);
        $this->assertFalse((bool) config('session.expire_on_close'));
        $this->assertSame(129600, (int) config('session.lifetime'));
    }

    public function test_logout_clears_the_remember_token(): void
    {
        $user = User::factory()->create([
            'email' => 'member@example.test',
            'password' => 'secret-password',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'member@example.test',
            'password' => 'secret-password',
        ])->assertOk();

        $this->assertNotNull($user->fresh()->remember_token);

        $remember = collect($login->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

        $this->assertNotNull($remember);

        $logout = $this->withUnencryptedCookie($remember->getName(), $remember->getValue())
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertNull($user->fresh()->remember_token);

        $forgotten = collect($logout->headers->getCookies())
            ->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

        $this->assertNotNull($forgotten);
        $this->assertTrue($forgotten->getExpiresTime() < time());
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

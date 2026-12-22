<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_routes_do_not_exist(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New Person',
            'email' => 'new@example.test',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertNotFound();

        $this->postJson('/register', [
            'name' => 'New Person',
            'email' => 'new@example.test',
            'password' => 'secret-password',
        ])->assertNotFound();

        $this->get('/register')->assertNotFound();
    }
}

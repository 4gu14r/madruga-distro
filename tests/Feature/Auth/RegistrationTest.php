<?php

namespace Tests\\Feature\\Auth;

use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register_after_migrations_without_manual_seeding(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->hasRole('admin'));
        $this->assertTrue(auth()->user()->hasPermissionTo('permissions.user.list'));
        $this->assertTrue(auth()->user()->hasPermissionTo('product.action.list'));

        // The email must be verified before the user can access the application.
        $this->assertFalse(auth()->user()->hasVerifiedEmail());
        $response->assertRedirect(route('verification.notice', absolute: false));
    }

    public function test_following_registrations_receive_the_regular_user_role(): void
    {
        $this->post('/register', [
            'name' => 'Business Owner',
            'email' => 'owner@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->post('/logout');

        $response = $this->post('/register', [
            'name' => 'Team Member',
            'email' => 'member@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticatedAs(User::query()->where('email', 'member@example.com')->firstOrFail());
        $this->assertTrue(auth()->user()->hasRole('user'));
        $this->assertFalse(auth()->user()->can('permissions.user.list'));
        $this->assertFalse(auth()->user()->can('product.action.list'));
        $response->assertRedirect(route('verification.notice', absolute: false));
    }
}

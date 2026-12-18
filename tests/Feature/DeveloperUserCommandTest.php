<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DeveloperUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_developer_with_the_internal_super_admin_role(): void
    {
        $this->seed(RoleAndPermissionSeeder::class);

        $this->artisan('developer:create-user')
            ->expectsQuestion('Email', 'dev@example.com')
            ->expectsQuestion('Password', 'developer-password')
            ->expectsOutput('Developer user dev@example.com created successfully.')
            ->assertExitCode(0);

        $user = User::where('email', 'dev@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('developer-password', $user->password));
        $this->assertSame('Dev', $user->name);
        $this->assertTrue($user->hasRole('Super Admin'));
        $this->assertFalse($user->hasRole('admin'));
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_it_is_disabled_outside_local_and_testing_environments(): void
    {
        config(['app.env' => 'production']);

        $this->artisan('developer:create-user')
            ->expectsOutput('This command is available only in local and testing environments.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);
    }
}

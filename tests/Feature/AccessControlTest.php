<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Inertia\\Testing\\AssertableInertia as Assert;
use Spatie\\Permission\\Models\\Role;
use Tests\\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_permission_manager_with_complete_catalog(): void
    {
        $admin = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.permissions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Permissions/Index')
                ->has('roles', 2)
                ->has('allPermissions', 24)
                ->where('auth.user.can_manage_permissions', true)
                ->where('auth.user.is_super_admin', false)
            );
    }

    public function test_admin_can_update_another_users_roles(): void
    {
        $admin = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $member = User::factory()->create();
        $member->assignRole('user');

        $adminRole = Role::query()
            ->where('name', 'admin')
            ->where('guard_name', 'web')
            ->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $member), [
                'roles' => [$adminRole->id],
            ])
            ->assertRedirect();

        $this->assertTrue($member->fresh()->hasRole('admin'));
        $this->assertFalse($member->fresh()->hasRole('user'));
    }

    public function test_admin_cannot_assign_the_reserved_super_admin_role(): void
    {
        $admin = User::factory()->create([
            'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $member = User::factory()->create();
        $member->assignRole('user');

        $superAdminRole = Role::query()
            ->where('name', 'Super Admin')
            ->where('guard_name', 'web')
            ->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $member), [
                'roles' => [$superAdminRole->id],
            ])
            ->assertSessionHasErrors('roles.0');

        $this->assertTrue($member->fresh()->hasRole('user'));
        $this->assertFalse($member->fresh()->hasRole('Super Admin'));
    }
}

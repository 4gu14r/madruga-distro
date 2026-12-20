<?php

use Illuminate\\Database\\Migrations\\Migration;
use Spatie\\Permission\\Models\\Permission;
use Spatie\\Permission\\Models\\Role;
use Spatie\\Permission\\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Bootstrap the roles and permissions required by the application.
     *
     * Registration must work after migrations on a fresh database; it must not
     * depend on an operator remembering to run the seeders first.
     */
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Super Admin', 'admin', 'user'] as $roleName) {
            Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }

        $permissionNames = [
            'permissions.user.list',
            'permissions.user.create',
            'permissions.user.edit',
            'permissions.user.delete',
            'category.action.list',
            'category.action.create',
            'category.action.edit',
            'category.action.delete',
            'supplier.action.list',
            'supplier.action.create',
            'supplier.action.edit',
            'supplier.action.delete',
            'product.action.list',
            'product.action.create',
            'product.action.edit',
            'product.action.delete',
            'stock.action.list',
            'stock.action.create',
            'stock.action.edit',
            'stock.action.delete',
            'transition.action.list',
            'transition.action.create',
            'transition.action.edit',
            'transition.action.delete',
        ];

        foreach ($permissionNames as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        $adminRole = Role::query()
            ->where('name', 'admin')
            ->where('guard_name', 'web')
            ->firstOrFail();

        $adminRole->givePermissionTo(
            Permission::query()->where('guard_name', 'web')->get()
        );

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Keep the access-control catalog on rollback: removing roles or permissions
     * could revoke access configured after this migration was applied.
     */
    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};

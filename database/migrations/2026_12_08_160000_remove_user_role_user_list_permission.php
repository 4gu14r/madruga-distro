<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $role = Role::query()->where('name', 'user')->first();
        $permission = Permission::query()->where('name', 'permissions.user.list')->first();

        if ($role && $permission) {
            $role->revokePermissionTo($permission);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $role = Role::query()->where('name', 'user')->first();
        $permission = Permission::query()->where('name', 'permissions.user.list')->first();

        if ($role && $permission) {
            $role->givePermissionTo($permission);
        }
    }
};

<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use \Spatie\Permission\PermissionRegistrar;
use App\Models\User;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::create(['name' => 'permissions.user.list']);
        Permission::create(['name' => 'permissions.user.create']);
        Permission::create(['name' => 'permissions.user.edit']);
        Permission::create(['name' => 'permissions.user.delete']);

        $superAdminRole = Role::create(['name' => 'Super Admin']);
        $adminRole = Role::create(['name' => 'admin']);
        $userRole = Role::create(['name' => 'user']);

        $adminRole->givePermissionTo(Permission::all());
        $userRole->givePermissionTo('permissions.user.list');

        $firstUser = User::find(1);
        if ($firstUser) {
            $firstUser->roles()->detach(); 
            $firstUser->assignRole($superAdminRole);
        }
    }
}
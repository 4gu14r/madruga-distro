<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Illuminate\Support\Facades\Gate;

class PermissionController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('permissions.user.list'); 

        return Inertia::render('Admin/Permissions/Index', [
            'roles' => Role::where('name', '!=', 'Super Admin')->with('permissions')->get(),
            'allPermissions' => Permission::all(),
        ]);
    }

    public function sync(Request $request)
    {
        Gate::authorize('permissions.user.edit');

        $request->validate([
            'role_id' => 'required|exists:roles,id',
            'permissions' => 'nullable|array'
        ]);

        $role = Role::findById($request->role_id);
        
        $role->syncPermissions($request->permissions ?? []); 

        return back()->with('success', 'permissions.updated_success');
    }
}
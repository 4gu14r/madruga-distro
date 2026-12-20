<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Gate;
use Illuminate\\Validation\\Rule;
use Inertia\\Inertia;
use Inertia\\Response;
use Spatie\\Permission\\Models\\Permission;
use Spatie\\Permission\\Models\\Role;

class PermissionController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('permissions.user.list');

        return Inertia::render('Admin/Permissions/Index', [
            'roles' => Role::query()
                ->where('guard_name', 'web')
                ->where('name', '!=', 'Super Admin')
                ->with('permissions')
                ->get(),
            'allPermissions' => Permission::query()
                ->where('guard_name', 'web')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function sync(Request $request)
    {
        Gate::authorize('permissions.user.edit');

        $validated = $request->validate([
            'role_id' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')->where(
                    fn ($query) => $query
                        ->where('guard_name', 'web')
                        ->where('name', '!=', 'Super Admin')
                ),
            ],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => [
                'string',
                Rule::exists('permissions', 'name')->where('guard_name', 'web'),
            ],
        ]);

        $role = Role::query()
            ->where('guard_name', 'web')
            ->where('name', '!=', 'Super Admin')
            ->findOrFail($validated['role_id']);

        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('success', 'permissions.updated_success');
    }
}

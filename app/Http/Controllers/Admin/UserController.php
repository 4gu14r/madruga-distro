<?php

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\Gate;
use Illuminate\\Validation\\Rule;
use Inertia\\Inertia;
use Spatie\\Permission\\Models\\Role;

class UserController extends Controller
{
    public function index()
    {
        Gate::authorize('permissions.user.list');

        $users = User::with('roles')
            ->paginate(10)
            ->withQueryString();

        $roles = Role::query()
            ->where('guard_name', 'web')
            ->where('name', '!=', 'Super Admin')
            ->get(['id', 'name']);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function update(Request $request, User $user)
    {
        Gate::authorize('permissions.user.edit');

        $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => [
                'integer',
                Rule::exists('roles', 'id')->where('guard_name', 'web'),
                function ($attribute, $value, $fail): void {
                    $role = Role::query()->find($value);

                    if ($role && $role->name === 'Super Admin') {
                        $fail(__('user.validation.super.admin.restriction'));
                    }
                },
            ],
        ]);

        $roleIds = $request->input('roles') ?? [];
        $roles = Role::query()
            ->where('guard_name', 'web')
            ->whereIn('id', $roleIds)
            ->get();

        $user->syncRoles($roles);

        return redirect()->back()->with('success', 'user.message.update.success');
    }
}

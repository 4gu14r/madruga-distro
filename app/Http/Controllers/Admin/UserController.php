<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    public function index()
    {

        Gate::authorize('permissions.user.list');

        $users = User::with('roles') 
            ->paginate(10)
            ->withQueryString();

        $roles = Role::where('name', '!=', 'Super Admin')
            ->get(['id', 'name']);


        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => $roles,
        ]);
    }

    public function update(Request $request, User $user)
    {
        Gate::authorize('permissions.user.action.edit');

        $request->validate([
            'roles' => 'nullable|array',
            'roles.*' => [
                'exists:roles,id',
                function ($attribute, $value, $fail) {
                    $role = Role::find($value);
                    if ($role && $role->name === 'Super Admin') {
                        $fail(__('user.validation.super.admin.restriction'));
                    }
                },
            ],
        ]);

        $user->roles()->sync($request->roles);
        return redirect()->back()->with('success', 'user.message.update.success');
    }
}
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Throwable;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($request): User {
            // Serializing registrations on the admin role prevents concurrent first sign-ups
            // from both receiving owner privileges.
            $adminRole = Role::query()
                ->where('name', 'admin')
                ->where('guard_name', 'web')
                ->lockForUpdate()
                ->firstOrFail();

            $userRole = Role::query()
                ->where('name', 'user')
                ->where('guard_name', 'web')
                ->firstOrFail();

            // Developer accounts are technical accounts, not business owners. They must not
            // consume the first-owner slot in local development databases.
            $hasBusinessOwner = User::query()
                ->whereDoesntHave('roles', function ($query): void {
                    $query->where('name', 'Super Admin');
                })
                ->exists();

            $newUser = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            $newUser->assignRole($hasBusinessOwner ? $userRole : $adminRole);

            return $newUser;
        });

        Auth::login($user);

        // The Registered event sends the verification email. If the provider is unavailable,
        // the account remains created and the user can request the email again.
        try {
            event(new Registered($user));
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('verification.notice')->with('status', 'verification-link-failed');
        }

        return redirect()->route('verification.notice');
    }
}

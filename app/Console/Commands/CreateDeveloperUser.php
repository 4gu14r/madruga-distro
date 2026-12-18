<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class CreateDeveloperUser extends Command
{
    protected $signature = 'developer:create-user';

    protected $description = 'Create a local developer user interactively';

    protected $hidden = true;

    public function handle(): int
    {
        if (! in_array(config('app.env'), ['local', 'testing'], true)) {
            $this->error('This command is available only in local and testing environments.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->ask('Email')));
        $emailValidator = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);

        if ($emailValidator->fails()) {
            $this->error($emailValidator->errors()->first('email'));

            return self::FAILURE;
        }

        $password = $this->secret('Password');
        $passwordValidator = Validator::make(['password' => $password], [
            'password' => ['required', 'string', Password::defaults()],
        ]);

        if ($passwordValidator->fails()) {
            $this->error($passwordValidator->errors()->first('password'));

            return self::FAILURE;
        }

        $developerRole = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        $user = User::create([
            'name' => Str::headline(Str::before($email, '@')),
            'email' => $email,
            'password' => Hash::make($password),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->assignRole($developerRole);

        $this->info("Developer user {$email} created successfully.");

        return self::SUCCESS;
    }
}

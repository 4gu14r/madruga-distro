<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use App\Traits\ResolvesClientIp;

class LogAuthenticationAttempts
{
    protected $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    use ResolvesClientIp;

    public function handle(object $event): void
    {
        $ipAddress = $this->resolveClientIp($this->request);

        if ($event instanceof Login) {
            activity('auth')
                ->causedBy($event->user)
                ->event('login')
                ->withProperties([
                    'ip_address' => $ipAddress, 
                    'user_name' => $event->user->name
                ])
                ->log('user.login.success');
        }

        if ($event instanceof Failed) {
            $credentials = $event->credentials;
            $attemptedEmail = $credentials['email'] ?? 'N/A';

            activity('auth')
                ->event('failed_login')
                ->withProperties([
                    'ip_address' => $ipAddress, 
                    'user_name' => 'System',
                    'email_attempted' => $attemptedEmail
                ])
                ->log('user.login.failed');
        }

        if ($event instanceof Logout) {
            if ($event->user) {
                activity('auth')
                    ->causedBy($event->user)
                    ->event('logout')
                    ->withProperties([
                        'ip_address' => $ipAddress, 
                        'user_name' => $event->user->name
                    ])
                    ->log('user.logout');
            }
        }
    }
}
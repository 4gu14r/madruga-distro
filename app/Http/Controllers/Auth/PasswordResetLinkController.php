<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        // Resposta SEMPRE neutra (enviado, e-mail inexistente ou pedido repetido em menos de 60 s):
        // assim ninguém descobre quais e-mails têm conta no sistema. Só uma falha real de envio
        // (provedor de e-mail fora do ar ou mal configurado) é informada ao usuário.
        try {
            Password::sendResetLink($request->only('email'));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'email' => ['auth.forgot_password.send_failed'],
            ]);
        }

        return back()->with('status', 'auth.forgot_password.sent');
    }
}

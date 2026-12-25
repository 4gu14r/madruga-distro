<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\TelegramConnection;
use App\Models\TelegramLinkToken;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $canManageTelegram = $user->canManageTelegramIntegration();

        $pendingLink = $canManageTelegram
            ? TelegramLinkToken::query()
                ->where('requested_by_user_id', $user->id)
                ->whereNotNull('pending_chat_id')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->first()
            : null;

        $latestLink = $canManageTelegram
            ? TelegramLinkToken::query()
                ->where('requested_by_user_id', $user->id)
                ->latest('id')
                ->first()
            : null;

        $linkExpired = $latestLink !== null && $latestLink->expires_at->isPast();

        $connected = $canManageTelegram && TelegramConnection::query()
            ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
            ->whereNotNull('chat_id')
            ->whereNotNull('connected_at')
            ->exists();

        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => session('status'),
            'telegram' => [
                'can_manage' => $canManageTelegram,
                'connected' => $connected,
                'pending_link_token_id' => $pendingLink?->id,
                'link_expired' => $linkExpired,
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        $emailChanged = $request->user()->isDirty('email');

        if ($emailChanged) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        // Com o novo e-mail ainda não verificado, o usuário fica retido na tela de verificação:
        // já enviamos o link para o novo endereço (se falhar, ele pode pedir o reenvio lá).
        if ($emailChanged && $request->user() instanceof MustVerifyEmail) {
            try {
                $request->user()->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return Redirect::route('profile.edit');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}

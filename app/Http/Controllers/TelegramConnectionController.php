<?php

namespace App\Http\Controllers;

use App\Models\TelegramConnection;
use App\Models\TelegramLinkToken;
use App\Services\Stock\LowStockService;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TelegramConnectionController extends Controller
{
    public function start(Request $request, TelegramBotService $telegram): RedirectResponse
    {
        $this->authorizeAdministrator($request);

        if (! $telegram->isConfigured()) {
            return back()->with('error', 'telegram.error.not_configured');
        }

        $username = $telegram->botUsername();

        if ($username === null) {
            return back()->with('error', 'telegram.error.bot_unavailable');
        }

        // There is only one destination. Starting a new link invalidates any older
        // outstanding or pending link, including links requested by another admin.
        TelegramLinkToken::query()->delete();

        $plainToken = Str::random(48);

        $linkToken = TelegramLinkToken::query()->create([
            'token_hash' => hash('sha256', $plainToken),
            'requested_by_user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(5),
        ]);

        $url = 'https://t.me/' . $username . '?start=' . $plainToken;

        return back()
            ->with('success', 'telegram.message.link_created')
            ->with('telegram_link_url', $url);
    }

    public function confirm(Request $request, int $linkToken, LowStockService $lowStock, TelegramBotService $telegram): RedirectResponse
    {
        $this->authorizeAdministrator($request);

        $token = TelegramLinkToken::query()
            ->whereKey($linkToken)
            ->where('requested_by_user_id', $request->user()->id)
            ->whereNotNull('used_at')
            ->whereNotNull('pending_chat_id')
            ->where('expires_at', '>', now())
            ->first();

        if ($token === null) {
            return back()->with('error', 'telegram.error.pending_link_expired');
        }

        DB::transaction(function () use ($token, $request): void {
            $connection = TelegramConnection::query()->firstOrNew([
                'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            ]);

            $connection->chat_id = $token->pending_chat_id;
            $connection->linked_by_user_id = $request->user()->id;
            $connection->connected_at = now();
            $connection->save();

            // Confirmation consumes every outstanding link so no stale token can
            // replace the active recipient later.
            TelegramLinkToken::query()->delete();
        });

        $lowStock->initializeAlertStates();
        $telegram->sendInitialLowStockSnapshot();

        return back()->with('success', 'telegram.message.connected');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->authorizeAdministrator($request);

        DB::transaction(function (): void {
            TelegramConnection::query()
                ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
                ->delete();

            TelegramLinkToken::query()->delete();
        });

        return back()->with('success', 'telegram.message.disconnected');
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless(
            $request->user()?->hasRole('admin') || $request->user()?->hasRole('Super Admin'),
            403,
        );
    }
}

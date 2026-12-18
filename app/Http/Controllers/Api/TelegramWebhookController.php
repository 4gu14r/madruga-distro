<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TelegramLinkToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if (strlen($request->getContent()) > 65536) {
            return response()->json(['ok' => false], 413);
        }

        $configuredSecret = (string) config('services.telegram.webhook_secret');
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if (
            $configuredSecret === ''
            || $providedSecret === ''
            || ! hash_equals($configuredSecret, $providedSecret)
        ) {
            return response()->json(['ok' => false], 403);
        }

        $message = $request->input('message');

        if (! is_array($message) || data_get($message, 'chat.type') !== 'private') {
            return response()->json(['ok' => true]);
        }

        $text = trim((string) ($message['text'] ?? ''));

        if (! preg_match('/^\/start\s+([A-Za-z0-9_-]{32,64})$/D', $text, $matches)) {
            return response()->json(['ok' => true]);
        }

        $chatId = (string) data_get($message, 'chat.id', '');

        if (! preg_match('/^[1-9][0-9]{0,19}$/D', $chatId)) {
            return response()->json(['ok' => true]);
        }

        $tokenHash = hash('sha256', $matches[1]);

        DB::transaction(function () use ($tokenHash, $chatId): void {
            $token = TelegramLinkToken::query()
                ->where('token_hash', $tokenHash)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            if ($token === null) {
                return;
            }

            $token->pending_chat_id = $chatId;
            $token->pending_at = now();
            $token->used_at = now();
            $token->save();
        });

        // Unknown, expired and already-used tokens are intentionally acknowledged.
        // Telegram should not retry irrelevant or stale updates.
        return response()->json(['ok' => true]);
    }
}

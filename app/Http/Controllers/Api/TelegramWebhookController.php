<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TelegramLinkToken;
use App\Services\Telegram\TelegramBotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramBotService $telegram): JsonResponse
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
        $chatId = (string) data_get($message, 'chat.id', '');

        $checkButtonTexts = [
            __('telegram.bot.buttons.check'),
            __('telegram.bot.buttons.check', [], 'pt_BR'),
            __('telegram.bot.buttons.check', [], 'en'),
        ];

        if (
            in_array($text, $checkButtonTexts, true)
            || preg_match('/^\/check(?:@[A-Za-z0-9_]+)?$/D', $text)
        ) {
            if (preg_match('/^[1-9][0-9]{0,19}$/D', $chatId)) {
                $telegram->sendManualLowStockCheck($chatId);
            }

            return response()->json(['ok' => true]);
        }

        if (preg_match('/^\/help(?:@[A-Za-z0-9_]+)?$/D', $text)) {
            if (preg_match('/^[1-9][0-9]{0,19}$/D', $chatId)) {
                $telegram->sendHelpMessage($chatId);
            }

            return response()->json(['ok' => true]);
        }

        if (! preg_match('/^\/start(?:@[A-Za-z0-9_]+)?(?:\s+([A-Za-z0-9_-]{1,64}))?$/D', $text, $matches)) {
            return response()->json(['ok' => true]);
        }

        if (! preg_match('/^[1-9][0-9]{0,19}$/D', $chatId)) {
            return response()->json(['ok' => true]);
        }

        if (! isset($matches[1]) || $matches[1] === '') {
            $telegram->sendStartInstructions($chatId);

            return response()->json(['ok' => true]);
        }

        $tokenHash = hash('sha256', $matches[1]);

        $pending = DB::transaction(function () use ($tokenHash, $chatId): bool {
            $token = TelegramLinkToken::query()
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if ($token === null || $token->expires_at->isPast()) {
                return false;
            }

            if ($token->used_at !== null) {
                // Allow the same private chat to request the onboarding guidance again,
                // but never allow another chat to claim an already-used token.
                return is_string($token->pending_chat_id)
                    && hash_equals($token->pending_chat_id, $chatId);
            }

            $token->pending_chat_id = $chatId;
            $token->pending_at = now();
            $token->used_at = now();
            $token->save();

            return true;
        });

        if ($pending) {
            $telegram->sendStartWelcomeMessage($chatId);
        } else {
            $telegram->sendInvalidStartLinkMessage($chatId);
        }

        // Telegram delivery failures are logged by TelegramBotService. The webhook
        // is acknowledged so Telegram does not retry an update indefinitely.
        return response()->json(['ok' => true]);
    }
}

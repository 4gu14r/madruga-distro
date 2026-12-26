<?php

namespace App\Services\Telegram;

use App\Models\TelegramConnection;
use App\Services\Stock\LowStockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramBotService
{
    private const MESSAGE_LIMIT = 3900;

    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'))
            && filled(config('services.telegram.webhook_secret'));
    }

    public function botUsername(): ?string
    {
        $result = $this->request('getMe');

        $username = is_array($result) ? ($result['username'] ?? null) : null;

        return is_string($username) && $username !== '' ? $username : null;
    }

    public function registerWebhook(string $url): bool
    {
        $secret = (string) config('services.telegram.webhook_secret');

        if (! $this->isConfigured() || $secret === '') {
            return false;
        }

        return $this->request('setWebhook', [
            'url' => $url,
            'secret_token' => $secret,
            'allowed_updates' => ['message'],
            'drop_pending_updates' => true,
        ]) !== null;
    }

    public function clearCommands(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        return $this->request('deleteMyCommands') !== null;
    }

    public function sendCheckButtonToConnectedChat(): bool
    {
        $connection = TelegramConnection::query()
            ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
            ->whereNotNull('chat_id')
            ->whereNotNull('connected_at')
            ->first();

        $chatId = $connection?->chat_id;

        if (! is_string($chatId) || $chatId === '') {
            return true;
        }

        return $this->sendPrivateMessage($chatId, __('telegram.bot.menu.ready'));
    }

    public function sendStartWelcomeMessage(string $chatId): bool
    {
        return $this->sendPrivateMessage($chatId, __('telegram.bot.start.welcome'));
    }

    public function sendStartInstructions(string $chatId): bool
    {
        return $this->sendPrivateMessage($chatId, __('telegram.bot.start.instructions'));
    }

    public function sendHelpMessage(string $chatId): bool
    {
        return $this->sendPrivateMessage($chatId, __('telegram.bot.help.message'));
    }

    public function sendInvalidStartLinkMessage(string $chatId): bool
    {
        return $this->sendPrivateMessage($chatId, __('telegram.bot.start.invalid_link'));
    }

    public function sendManualLowStockCheck(string $chatId): bool
    {
        if (! preg_match('/^[1-9][0-9]{0,19}$/D', $chatId)) {
            return false;
        }

        try {
            $connection = TelegramConnection::query()
                ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
                ->whereNotNull('connected_at')
                ->first();

            $connectedChatId = $connection?->chat_id;

            // Only the currently confirmed private chat may request inventory data.
            if (! is_string($connectedChatId) || ! hash_equals($connectedChatId, $chatId)) {
                return $this->sendPrivateMessage($chatId, __('telegram.bot.check.not_connected'));
            }

            $items = app(LowStockService::class)->items();

            if ($items->isEmpty()) {
                return $this->sendPrivateMessage($chatId, __('telegram.bot.check.empty'));
            }

            $header = '🔎 VERIFICAÇÃO MANUAL DE ESTOQUE' . "\n"
                . 'Itens com quantidade igual ou inferior a ' . LowStockService::THRESHOLD . ':';

            $footer = 'Total: ' . $items->count() . ' item(ns)'
                . "\n" . 'Verificado em ' . now()->format('d/m/Y H:i');

            return $this->sendStockListToChat($chatId, $items, $header, $footer);
        } catch (Throwable $exception) {
            Log::warning('Telegram manual low-stock check could not be prepared.', [
                'exception' => class_basename($exception),
            ]);

            return $this->sendPrivateMessage($chatId, __('telegram.bot.check.error'));
        }
    }

    private function sendPrivateMessage(string $chatId, string $message): bool
    {
        if (! preg_match('/^[1-9][0-9]{0,19}$/D', $chatId)) {
            return false;
        }

        return $this->request('sendMessage', [
            'chat_id' => $chatId,
            'text' => $message,
            'disable_web_page_preview' => true,
            'reply_markup' => [
                'keyboard' => [[__('telegram.bot.buttons.check')]],
                'is_persistent' => true,
                'resize_keyboard' => true,
                'input_field_placeholder' => __('telegram.bot.buttons.placeholder'),
            ],
        ]) !== null;
    }

    public function sendCurrentLowStockAlert(): bool
    {
        try {
            // Every alert shows the current canonical low-stock list, not only
            // the stock row that triggered the transition.
            $items = app(LowStockService::class)->items();

            return $this->sendLowStockItems($items);
        } catch (Throwable $exception) {
            Log::warning('Telegram low-stock notification could not be prepared.', [
                'exception' => class_basename($exception),
            ]);

            return false;
        }
    }

    public function sendInitialLowStockSnapshot(): bool
    {
        try {
            $items = app(LowStockService::class)->items();

            if ($items->isEmpty()) {
                return true;
            }

            return $this->sendLowStockItems($items);
        } catch (Throwable $exception) {
            Log::warning('Telegram initial low-stock snapshot could not be prepared.', [
                'exception' => class_basename($exception),
            ]);

            return false;
        }
    }

    /**
     * @param Collection<int, \App\Models\Stock> $items
     */
    private function sendLowStockItems(Collection $items): bool
    {
        $connection = TelegramConnection::query()
            ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
            ->whereNotNull('chat_id')
            ->whereNotNull('connected_at')
            ->first();

        if ($connection === null || $items->isEmpty()) {
            return true;
        }

        $chatId = $connection->chat_id;

        if (! is_string($chatId) || $chatId === '') {
            return true;
        }

        $header = '⚠️ ESTOQUE BAIXO' . "\n"
            . 'Itens com quantidade igual ou inferior a ' . LowStockService::THRESHOLD . ':';

        $footer = 'Atualizado em ' . now()->format('d/m/Y H:i');

        return $this->sendStockListToChat($chatId, $items, $header, $footer);
    }

    /**
     * @param Collection<int, \App\Models\Stock> $items
     */
    private function sendStockListToChat(
        string $chatId,
        Collection $items,
        string $header,
        string $footer,
    ): bool {
        foreach ($this->buildLowStockMessages($items, $header, $footer) as $message) {
            if (! $this->sendPrivateMessage($chatId, $message)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param Collection<int, \App\Models\Stock> $items
     * @return array<int, string>
     */
    private function buildLowStockMessages(Collection $items, string $header, string $footer): array
    {
        $messages = [];
        $currentLines = [];

        foreach ($items as $item) {
            $name = trim((string) ($item->product?->name ?? 'Produto indisponível'));
            $line = '• ' . $name . ': ' . (int) $item->quantity;

            if (mb_strlen($line) > 3500) {
                $line = mb_substr($line, 0, 3497) . '...';
            }

            $candidate = implode("\n", [...$currentLines, $line]);
            $candidateMessage = $header . "\n\n" . $candidate . "\n\n" . $footer;

            if ($currentLines !== [] && mb_strlen($candidateMessage) > self::MESSAGE_LIMIT) {
                $messages[] = $header . "\n\n" . implode("\n", $currentLines) . "\n\n" . $footer;
                $currentLines = [$line];
                continue;
            }

            $currentLines[] = $line;
        }

        if ($currentLines !== []) {
            $messages[] = $header . "\n\n" . implode("\n", $currentLines) . "\n\n" . $footer;
        }

        return $messages;
    }

    /**
     * Telegram API requests are deliberately sanitized: neither the API URL (which
     * contains the bot token) nor response bodies are written to application logs.
     */
    private function request(string $method, array $payload = []): ?array
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            return null;
        }

        $url = 'https://api.telegram.org/bot' . $token . '/' . $method;

        try {
            $response = Http::connectTimeout(3)
                ->timeout(8)
                ->retry(2, 250, throw: false)
                ->post($url, $payload);

            if (! $response->successful()) {
                Log::warning('Telegram API request failed.', [
                    'method' => $method,
                    'status' => $response->status(),
                ]);

                return null;
            }

            $data = $response->json();

            if (! is_array($data) || ($data['ok'] ?? false) !== true) {
                Log::warning('Telegram API rejected a request.', [
                    'method' => $method,
                ]);

                return null;
            }

            $result = $data['result'] ?? null;

            return is_array($result) ? $result : [];
        } catch (Throwable $exception) {
            Log::warning('Telegram API is unavailable.', [
                'method' => $method,
                'exception' => class_basename($exception),
            ]);

            return null;
        }
    }
}

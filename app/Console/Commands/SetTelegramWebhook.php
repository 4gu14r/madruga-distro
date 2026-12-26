<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramBotService;
use Illuminate\Console\Command;

class SetTelegramWebhook extends Command
{
    protected $signature = 'telegram:webhook:set';

    protected $description = 'Register the Telegram webhook and stock-check button';

    public function handle(TelegramBotService $telegram): int
    {
        if (! $telegram->isConfigured()) {
            $this->error('Telegram is not configured. Set TELEGRAM_BOT_TOKEN and TELEGRAM_WEBHOOK_SECRET.');

            return self::FAILURE;
        }

        $appUrl = rtrim((string) config('app.url'), '/');

        if ($appUrl === '' || ! str_starts_with($appUrl, 'https://')) {
            $this->error('APP_URL must be a public HTTPS URL before registering the Telegram webhook.');

            return self::FAILURE;
        }

        $webhookUrl = $appUrl . '/api/telegram/webhook';

        if (! $telegram->registerWebhook($webhookUrl)) {
            $this->error('Telegram rejected the webhook registration or is temporarily unavailable.');

            return self::FAILURE;
        }

        if (! $telegram->clearCommands()) {
            $this->error('The webhook was registered, but Telegram could not clear the bot command menu.');

            return self::FAILURE;
        }

        if (! $telegram->sendCheckButtonToConnectedChat()) {
            $this->warn('The connected chat could not be refreshed. Send /start once to display the stock-check button.');
        }

        $this->info('Telegram webhook and stock-check button configured successfully.');

        return self::SUCCESS;
    }
}

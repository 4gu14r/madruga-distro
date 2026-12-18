# Telegram low-stock alerts

This integration sends low-stock notifications from the Madruga Distro application to one confirmed private Telegram chat. The bot is notification-only: it only responds to `/start` to guide the connection flow and does not expose stock queries, reports, or management actions.

## Telegram bot setup

1. Open Telegram and start a conversation with **@BotFather**.
2. Run `/newbot` and follow the prompts.
3. Save the bot token as a server-side secret. Never commit it, expose it in Vue/Inertia props, or write it to application logs.
4. Keep the bot private to the responsible person. The application accepts linking only from private chats.

## Server environment

Configure these environment variables in Render for the existing `madruga-distro` web service:

- `TELEGRAM_BOT_TOKEN`: token returned by BotFather.
- `TELEGRAM_WEBHOOK_SECRET`: a random secret of 1-256 characters using Telegram's supported characters (`A-Z`, `a-z`, `0-9`, underscore, and hyphen).

Do not add a separate Render worker or service. The application sends notifications synchronously after the database transaction commits; Telegram API failures are logged without logging credentials and do not roll back stock changes.

After saving the environment variables, open the Render Shell for the existing web service and run:

```bash
php artisan config:clear
php artisan telegram:webhook:set
```

The command registers `https://<APP_URL>/api/telegram/webhook` with Telegram, configures the webhook secret header, and subscribes only to message updates. It requires `APP_URL` to be the public HTTPS URL of the deployed application.

## Link the responsible person's chat

1. Sign in to Madruga Distro with an account that has the `admin` role.
2. Open **Profile** and find **Telegram low-stock alerts**.
3. Select **Connect Telegram**. The application creates a one-time token that expires after five minutes; only its SHA-256 hash is stored.
4. Open the generated Telegram link using the responsible person's Telegram account and press **Start** in the private conversation with the bot. The bot replies with a message confirming that the chat was identified and explaining the next step.
5. Return to the profile page and refresh the Telegram status.
6. Confirm the pending connection in Madruga Distro.

The webhook only records a pending private chat. It cannot activate or replace the destination by itself. The same administrator who generated the link must confirm it while authenticated in the application. Only one destination can be active. Disconnecting removes it immediately and invalidates outstanding link tokens.

## Telegram `/start` messages

- When a user opens a valid, unused connection link and presses **Start**, the bot confirms that the private Telegram chat was identified and asks the user to return to the profile page, refresh the status, and confirm the pending connection.
- Pressing **Start** without a connection token explains how to generate a link from Madruga Distro > Profile.
- Invalid, expired, or already-used links receive a generic message asking the user to generate a new link. The bot does not reveal token or account details.
- Repeating the same valid token from the same private chat can display the onboarding instructions again. A different chat cannot claim that token.
- Other messages and commands remain ignored. The bot does not provide stock queries or management actions.
- Sending an onboarding message happens after the pending link transaction commits. Telegram API failures do not undo the pending connection.

## Alert behavior

- Low stock is defined as an individual stock row with `quantity <= 5`, matching the existing stock listing filter and dashboard KPI. Rows are not aggregated by product.
- A notification is sent when a row enters the low-stock state.
- Each entry notification is built from the canonical service's complete current low-stock list, matching the application list rather than calculating a separate Telegram-only list.
- No additional alert is sent while that row remains low.
- If the row recovers above five and later enters the low-stock state again, a new alert is sent.
- On initial confirmation, the responsible person receives a snapshot of all currently low-stock rows. Existing rows are initialized as already low to avoid sending duplicate entry alerts.
- Telegram errors never roll back inventory transactions. Failed notifications are logged with the API method and HTTP status only; bot tokens, webhook secrets, chat IDs, request URLs, and response bodies are not logged.

## Local HTTPS testing

Telegram requires a publicly reachable HTTPS webhook. For local development:

1. Start the application using the normal local development workflow.
2. Start an HTTPS tunnel to the application's HTTP port (for example, with a developer-controlled tunnel such as ngrok).
3. Temporarily set `APP_URL` to the tunnel's HTTPS URL and configure `TELEGRAM_BOT_TOKEN` and `TELEGRAM_WEBHOOK_SECRET` in the local server environment.
4. Clear cached configuration and register the webhook:

```bash
php artisan config:clear
php artisan telegram:webhook:set
```

5. Use the profile flow above to link a private chat and confirm it.
6. Change a stock row from quantity six to five to test the entry notification. Change it to six and then five again to test recovery and re-entry.
7. When local testing is complete, restore the normal local `APP_URL` and register the production webhook again from the Render Shell.

Do not share tunnel URLs or bot credentials publicly. Only one webhook can be configured per Telegram bot, so registering the local webhook temporarily replaces the production webhook until it is registered again.

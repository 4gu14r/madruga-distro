# Telegram low-stock alerts

Madruga Distro uses one official Telegram bot only to notify the responsible person at Distribuidora Madruga when a stock row enters the application's existing low-stock condition.

The integration does not provide commands, stock queries, reports, product management, groups, channels, multiple recipients, or general chatbot behavior.

## Low-stock rule

The application treats each stock record independently. A row is low when its quantity is less than or equal to **5**. The application currently counts stock rows; it does not aggregate quantities by product. The dashboard, stock listing shortcut, and Telegram alerts use the same definition.

An alert is sent when a stock row enters that condition. Further quantity changes while the row remains low do not generate additional alerts. If it recovers above 5 and later returns to 5 or less, a new alert is sent.

## Required environment variables

Configure these values as secrets in the existing Render web service. Do not commit real values:

- \`TELEGRAM_BOT_TOKEN\`: token provided by BotFather.
- \`TELEGRAM_WEBHOOK_SECRET\`: a random secret of 1–256 characters used to validate Telegram webhook requests.

The token and webhook secret stay server-side. They are never sent to the browser or written into application logs. \`APP_URL\` must be the public HTTPS URL of the deployed Madruga Distro application.

The Render service template includes both Telegram environment variables with \`sync: false\`; set their values in the Render dashboard.

## Create the official bot

1. Open Telegram and start a conversation with the verified **@BotFather** account.
2. Use \`/newbot\` and follow its prompts to choose the official Distribuidora Madruga bot name and username.
3. Copy the bot token into the Render secret \`TELEGRAM_BOT_TOKEN\`.
4. Generate a long random secret and configure it as \`TELEGRAM_WEBHOOK_SECRET\`.
5. Deploy the application with these environment variables and a public HTTPS \`APP_URL\`.

Do not send the bot token or webhook secret to the responsible person or place them in GitHub, frontend settings, chat messages, or screenshots.

## Register the webhook

After deployment and secret configuration, run this command in the application environment:

\`\`\`bash
php artisan telegram:webhook:set
\`\`\`

The command registers \`https://YOUR-APP-URL/api/telegram/webhook\` and subscribes only to Telegram \`message\` updates. It never prints the token or webhook secret. No polling process, additional Render service, or worker is required.

## Connect the responsible person's Telegram account

1. Sign in to Madruga Distro using the business administrator account.
2. Open **Profile** and find the **Telegram low-stock alerts** section.
3. Select **Connect Telegram** and open the generated Telegram link on the responsible person's own phone.
4. In the private conversation with the official bot, press **Start**.
5. Return to Madruga Distro, refresh the Telegram section, and confirm the pending connection.
6. Once confirmed, the application sends one initial snapshot when low-stock rows already exist.

The link is single-use, stored only as a SHA-256 hash, tied to the administrator who requested it, and expires after five minutes. Starting a new link invalidates previous outstanding links. The Telegram webhook accepts only a private-chat \`/start <token>\` handshake and validates Telegram's \`X-Telegram-Bot-Api-Secret-Token\` header. The same authenticated administrator must confirm the pending connection in the panel before it becomes active.

Only one private chat can be active. The application never accepts a chat ID from a browser form.

## Disconnect

An authorized administrator can disconnect the integration from the same Profile section. The active destination is removed immediately, so subsequent stock changes do not send Telegram messages. A new connection can be created later.

## Local development

Use a separate test bot created with BotFather. Configure the two Telegram variables in the local \`.env\` file and expose the local app through a temporary HTTPS tunnel, such as ngrok or Cloudflare Tunnel. Set \`APP_URL\` to that HTTPS tunnel URL and run \`php artisan telegram:webhook:set\`.

Never use the production bot token in local development and never commit local credentials. The integration has no polling mode.

## Troubleshooting

- **Connect Telegram reports that the bot is unavailable:** verify the token in the server environment and check application logs for the sanitized Telegram API method/status.
- **Webhook registration fails:** verify \`APP_URL\` is public HTTPS and both secrets are configured.
- **No pending confirmation appears:** the responsible person must press **Start** in the bot's private chat, then refresh the Profile page. The link may have expired after five minutes; generate a new one.
- **No alert is sent:** verify the connection is active and the stock row has crossed from above 5 to 5 or less. Repeated updates while it stays low are intentionally suppressed.
- **Telegram is temporarily unavailable:** the stock operation still succeeds. The application logs only a sanitized method/status and never logs the bot token, webhook secret, link token, or private chat ID.

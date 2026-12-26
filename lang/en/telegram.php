<?php

return [
    'bot' => [
        'commands' => [
            'start' => 'Start the bot and get connection instructions.',
            'check' => 'Manually check for low stock.',
            'help' => 'List the available commands.',
        ],
        'buttons' => [
            'check' => '🔎 Check stock',
            'placeholder' => 'Tap Check stock',
        ],
        'menu' => [
            'ready' => "Ready! Use the button below to manually check for low-stock products.",
        ],
        'start' => [
            'welcome' => "Hello! 👋 You started connecting to Estoque Madruga.\n\nYour Telegram account was identified successfully. To finish connecting:\n1. Return to Madruga Distro.\n2. Open Profile > Telegram low-stock alerts.\n3. Refresh the connection status.\n4. Click “Confirm connection”.\n\nAfter confirmation, you will start receiving low-stock alerts. To check stock manually, tap the “🔎 Check stock” button below.",
            'instructions' => "Hello! 👋 I am Estoque Madruga, the low-stock notification bot for Distribuidora Madruga.\n\nTo connect your Telegram:\n1. Sign in to Madruga Distro.\n2. Open Profile > Telegram low-stock alerts and click “Connect Telegram”.\n3. Open the link generated in this conversation and press Start.\n4. Return to the application, refresh the status, and click “Confirm connection”.\n\nYou will start receiving alerts after confirmation. The “🔎 Check stock” button will be available here for manual checks.",
            'invalid_link' => "This connection link could not be validated. It may have expired, already been used, or be invalid.\n\nReturn to Madruga Distro, open Profile > Telegram low-stock alerts, and create a new link.",
        ],
        'check' => [
            'empty' => "✅ Check completed!\n\nNo products currently have low stock.",
            'not_connected' => "🔒 To check inventory, first connect and confirm this Telegram chat in Madruga Distro.\n\nOpen Profile > Telegram low-stock alerts, click “Connect Telegram”, open the generated link, and then confirm the connection in the application.\n\nAfter confirmation, tap the “🔎 Check stock” button below.",
            'error' => "⚠️ The stock check could not be completed right now. Please try again shortly.",
        ],
        'help' => [
            'message' => "🤖 AVAILABLE COMMANDS\n\n/start — Start the bot and get Telegram connection instructions.\n/check — Manually check products with low stock (after connecting).\n/help — Display this command list.",
        ],
    ],
];

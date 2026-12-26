<?php

return [
    'bot' => [
        'commands' => [
            'start' => 'Start the Madruga Distro connection.',
            'check' => 'Manually check for low stock.',
        ],
        'start' => [
            'welcome' => "Hello! 👋 You started connecting to Estoque Madruga.\n\nYour Telegram account was identified successfully. To finish connecting:\n1. Return to Madruga Distro.\n2. Open Profile > Telegram low-stock alerts.\n3. Refresh the connection status.\n4. Click “Confirm connection”.\n\nYou will only start receiving alerts after confirming the connection in the application.",
            'instructions' => "Hello! 👋 I am Estoque Madruga, the low-stock notification bot for Distribuidora Madruga.\n\nTo connect your Telegram, sign in to Madruga Distro, open Profile > Telegram low-stock alerts, and click “Connect Telegram”. Then open the generated link here and press Start.",
            'invalid_link' => "This connection link could not be validated. It may have expired, already been used, or be invalid.\n\nReturn to Madruga Distro, open Profile > Telegram low-stock alerts, and create a new link.",
        ],
        'check' => [
            'empty' => "✅ Check completed!\n\nNo products currently have low stock.",
        ],
    ],
];

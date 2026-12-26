<?php

return [
    'bot' => [
        'commands' => [
            'start' => 'Iniciar o bot e orientar a conexão.',
            'check' => 'Verificar manualmente o estoque baixo.',
            'help' => 'Listar os comandos disponíveis.',
        ],
        'buttons' => [
            'check' => '🔎 Verificar estoque',
            'placeholder' => 'Toque em Verificar estoque',
        ],
        'menu' => [
            'ready' => "Pronto! Use o botão abaixo para consultar manualmente os produtos com estoque baixo.",
        ],
        'start' => [
            'welcome' => "Olá! 👋 Você iniciou a conexão com o Estoque Madruga.\n\nSeu Telegram foi identificado com sucesso. Para concluir a conexão:\n1. Volte ao Madruga Distro.\n2. Acesse Perfil > Alertas de estoque baixo pelo Telegram.\n3. Atualize o status da conexão.\n4. Clique em “Confirmar conexão”.\n\nDepois da confirmação, você começará a receber os alertas de estoque baixo. Para consultar manualmente, toque no botão “🔎 Verificar estoque” abaixo.",
            'instructions' => "Olá! 👋 Eu sou o Estoque Madruga, o bot de notificações da Distribuidora Madruga.\n\nPara conectar seu Telegram:\n1. Entre no Madruga Distro.\n2. Acesse Perfil > Alertas de estoque baixo pelo Telegram e clique em “Conectar Telegram”.\n3. Abra o link gerado nesta conversa e pressione Iniciar.\n4. Volte ao sistema, atualize o status e clique em “Confirmar conexão”.\n\nVocê começará a receber alertas após a confirmação. O botão “🔎 Verificar estoque” ficará disponível aqui para consultar o estoque manualmente.",
            'invalid_link' => "Não foi possível validar este link de conexão. Ele pode ter expirado, já ter sido utilizado ou ser inválido.\n\nVolte ao Madruga Distro, acesse Perfil > Alertas de estoque baixo pelo Telegram e gere um novo link.",
        ],
        'check' => [
            'empty' => "✅ Verificação concluída!\n\nNenhum produto está com estoque baixo no momento.",
            'not_connected' => "🔒 Para consultar o estoque, primeiro conecte e confirme este Telegram no Madruga Distro.\n\nAcesse Perfil > Alertas de estoque baixo pelo Telegram, clique em “Conectar Telegram”, abra o link gerado e depois confirme a conexão no sistema.\n\nDepois da confirmação, toque no botão “🔎 Verificar estoque” abaixo.",
            'error' => "⚠️ Não foi possível consultar o estoque agora. Tente novamente em instantes.",
        ],
        'help' => [
            'message' => "🤖 COMANDOS DISPONÍVEIS\n\n/start — Iniciar o bot e receber orientações para conectar o Telegram.\n/check — Consultar manualmente os produtos com estoque baixo (após a conexão).\n/help — Exibir esta lista de comandos.",
        ],
    ],
];

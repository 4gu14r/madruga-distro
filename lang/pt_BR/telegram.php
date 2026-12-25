<?php

return [
    'bot' => [
        'commands' => [
            'start' => 'Iniciar a conexão com o Madruga Distro.',
            'check' => 'Verificar manualmente o estoque baixo.',
        ],
        'start' => [
            'welcome' => "Olá! 👋 Você iniciou a conexão com o Estoque Madruga.\n\nSeu Telegram foi identificado com sucesso. Para concluir a conexão:\n1. Volte ao Madruga Distro.\n2. Acesse Perfil > Alertas de estoque baixo pelo Telegram.\n3. Atualize o status da conexão.\n4. Clique em “Confirmar conexão”.\n\nVocê só começará a receber alertas depois dessa confirmação no sistema.",
            'instructions' => "Olá! 👋 Eu sou o Estoque Madruga, o bot de notificações da Distribuidora Madruga.\n\nPara conectar seu Telegram, entre no Madruga Distro, acesse Perfil > Alertas de estoque baixo pelo Telegram e clique em “Conectar Telegram”. Depois, abra o link gerado aqui e pressione Iniciar.",
            'invalid_link' => "Não foi possível validar este link de conexão. Ele pode ter expirado, já ter sido utilizado ou ser inválido.\n\nVolte ao Madruga Distro, acesse Perfil > Alertas de estoque baixo pelo Telegram e gere um novo link.",
        ],
        'check' => [
            'empty' => "✅ Verificação concluída!\n\nNenhum produto está com estoque baixo no momento.",
        ],
    ],
];

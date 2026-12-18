# Integrações

## Madruga SmartPOS (Android)

O repositório principal contém o submódulo Android **madruga-smartpos**, mantido em repositório Git independente. O aplicativo Android conversa com a API REST do Laravel; a aplicação Laravel é a fonte autoritativa de produtos, preços e estoque.

Documentos e artefatos:

- [Guia da API](SMARTAPP_PDV_API.md)
- [Especificação OpenAPI 3.1](api/openapi.yaml)
- [Collection Postman](api/postman/SmartApp-PDV.postman_collection.json)
- [Environment Postman local](api/postman/SmartApp-PDV.local.postman_environment.json)

### Autenticação

A API usa Laravel Sanctum com token por terminal. O comando abaixo cria um token com as abilities **catalog:read** e **sales:write**. O padrão é 90 dias; a validade aceita valores de 1 a 365 dias.

~~~bash
php artisan pdv:issue-token caixa@exemplo.com --name="Point Smart 2 - Caixa 01" --days=90
~~~

O token completo é exibido uma única vez. Armazene-o com segurança no terminal (por exemplo, Android Keystore). Não o coloque no código-fonte, em variáveis versionadas ou em logs.

### Endpoints disponíveis

| Método | Endpoint | Ability | Uso |
| --- | --- | --- | --- |
| GET | /api/v1/catalog/categories | catalog:read | Categorias que possuem produtos ativos. |
| GET | /api/v1/catalog/products | catalog:read | Catálogo paginado com preço e disponibilidade calculados pelo servidor. |
| POST | /api/v1/sales/orders | sales:write | Cria pedido pendente e reserva estoque. |

O catálogo mantém produtos sem disponibilidade na resposta e informa **is_available=false**. O app deve desabilitar a compra sem remover o produto do catálogo.

A criação de pedido requer o header **Idempotency-Key**. Repetir uma solicitação com a mesma chave e token retorna o pedido já criado, sem duplicar pedido ou reserva. O replay não compara o corpo recebido com o original; nunca reutilize a chave para um checkout diferente.

### Estado atual e limite do fluxo de pagamento

O backend atual cria pedidos **awaiting_payment**, calcula o valor no servidor, grava os itens e cria reservas com expiração. A resposta oferece **public_id**, **amount**, **expires_at** e os identificadores de referência que podem ser usados pelo fluxo de pagamento.

Ainda não estão implementados nesse fluxo:

- Confirmação/validação do pagamento.
- Integração de retorno de status com o Mercado Pago.
- Criação automática da movimentação SALE final.
- Baixa física do estoque na finalização do pagamento.
- Liberação transacional das reservas como parte de um processo de pagamento concluído.

Pedidos vencidos deixam de reservar disponibilidade pelo campo **expires_at**. O status passa a **expired** quando ocorre replay da mesma chave após o prazo. Não presuma que exista um worker ou webhook de pagamento que conclua o pedido.

## E-mail transacional (Brevo SMTP)

O Laravel envia os e-mails de verificação de conta, recuperação de senha e teste. O provedor SMTP configurado para produção é o Brevo.

Com **MAIL_MAILER=log**, o envio é simulado por log e não chega à caixa de entrada. Com SMTP, o envio atual é síncrono durante a requisição. A falha do provedor não remove a conta recém-criada: o usuário pode solicitar novo link.

Configuração completa, validação do remetente e comandos de diagnóstico: [E-mail com Brevo](email-brevo.md).

Comando para teste:

~~~bash
php artisan mail:test destino@exemplo.com
~~~

O comando mostra a configuração ativa sem revelar a senha SMTP.

## Telegram: alertas de estoque baixo

A integração usa a Telegram Bot API para alertas direcionados a uma única conversa privada confirmada. O bot é somente notificações e orientações de conexão: não fornece consulta de estoque, relatórios nem ações administrativas.

### Configuração resumida

1. Criar um bot via BotFather.
2. Configurar **TELEGRAM_BOT_TOKEN** e **TELEGRAM_WEBHOOK_SECRET** como segredos no ambiente do servidor.
3. Configurar **APP_URL** com a URL pública HTTPS.
4. Executar **php artisan telegram:webhook:set**.
5. Um usuário com papel admin gera um link temporário na tela Profile, abre o bot pelo link, pressiona Start e confirma o chat na aplicação.

O token de vinculação expira em cinco minutos; somente o administrador que iniciou o fluxo pode confirmar. Conectar um novo destino substitui o destino anterior. O webhook valida o header secreto e processa somente mensagens em chats privados.

### Comportamento das notificações

- A conexão inicial envia um snapshot das linhas que já estão com quantidade <= 5.
- Depois, uma notificação é disparada quando uma linha de estoque entra no estado de estoque baixo.
- Não há alerta repetido enquanto a mesma linha continuar baixa.
- Quando a linha recupera quantidade acima de cinco e volta a cinco ou menos, um novo alerta é enviado.
- Cada mensagem contém a lista atual completa de linhas em estoque baixo, não apenas a linha que disparou o evento.
- Falhas da Telegram API são registradas sem credenciais e não desfazem a transação de estoque.

Guia completo, inclusive teste com HTTPS local: [Alertas de estoque baixo no Telegram](telegram-low-stock-alerts.md).

## Segredos e segurança

Nunca versione:

- Tokens do Telegram ou tokens Sanctum.
- Senhas/chaves SMTP.
- URI de conexão do Supabase.
- APP_KEY ou qualquer outra credencial de produção.

As credenciais devem ser fornecidas pelo ambiente de execução (por exemplo, Render Environment). O backend não deve enviar segredos ao frontend por props Inertia nem registrá-los em logs.
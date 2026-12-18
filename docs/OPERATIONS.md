# Operação e produção

## Topologia de produção

A configuração atual usa:

- **Render Web Service**, com runtime Docker e build pelo **Dockerfile** na raiz.
- **Supabase PostgreSQL**, conectado pelo Session Pooler.
- **Brevo SMTP**, para mensagens transacionais.
- **Telegram Bot API**, opcional, para alertas de estoque baixo.

O blueprint **render.yaml** acompanha a branch **main**, usa **/up** como health check e constrói o target de produção do Dockerfile. O container de produção executa Nginx e PHP-FPM sob Supervisor, com usuário não privilegiado. O Nginx utiliza a porta informada por **PORT** (padrão 10000).

A aplicação não aplica migrations nem seeders no startup do container. Isso é deliberado: alterações de banco precisam ser aplicadas como uma etapa operacional controlada.

## Criar o banco Supabase

1. Crie o projeto PostgreSQL no Supabase.
2. Na área **SQL Editor**, crie o schema usado pela aplicação:

~~~sql
CREATE SCHEMA IF NOT EXISTS app;
~~~

3. Abra **Connect** no Supabase e copie a URI do **Session Pooler**.
4. Configure a URI em **DB_URL** no Render. Use os valores exatos de host, porta, database, usuário e senha fornecidos pelo Supabase.
5. Se a senha tiver caracteres reservados de URL, faça URL encoding antes de inserir na URI.
6. Mantenha **DB_SSLMODE=require** e **DB_SCHEMA=app**.

**DB_SCHEMA** define o search path PostgreSQL da aplicação. Não é um identificador de distribuidora e não implementa multi-tenancy.

## Variáveis de ambiente

Configure os valores no painel Environment do serviço Render. Não coloque segredos em **render.yaml**, arquivos versionados ou documentação.

| Variável | Configuração de produção |
| --- | --- |
| APP_NAME | Madruga Distro |
| APP_ENV | production |
| APP_DEBUG | false |
| APP_KEY | Chave estável gerada uma vez; preserve entre deploys. |
| APP_URL | URL HTTPS pública do serviço/domínio. |
| APP_LOCALE | pt_BR |
| APP_FALLBACK_LOCALE | en |
| LOG_CHANNEL | stderr |
| LOG_LEVEL | warning |
| DB_CONNECTION | pgsql |
| DB_URL | URI do Supabase Session Pooler. |
| DB_SCHEMA | app |
| DB_SSLMODE | require |
| SESSION_DRIVER | database |
| CACHE_STORE | database |
| QUEUE_CONNECTION | sync |
| MAIL_MAILER | smtp |
| MAIL_HOST | smtp-relay.brevo.com |
| MAIL_PORT | 587 |
| MAIL_SCHEME | smtp |
| MAIL_USERNAME | Login SMTP fornecido pelo Brevo. |
| MAIL_PASSWORD | Chave SMTP fornecida pelo Brevo. |
| MAIL_FROM_ADDRESS | Remetente validado no Brevo. |
| MAIL_FROM_NAME | Madruga Distro |
| TELEGRAM_BOT_TOKEN | Token do bot; opcional, se Telegram for utilizado. |
| TELEGRAM_WEBHOOK_SECRET | Segredo do webhook; obrigatório junto do token para habilitar a integração. |
| SMARTAPP_ORDER_RESERVATION_MINUTES | Opcional; duração da reserva do SmartPOS em minutos. Padrão no código: 10. |

O blueprint declara variáveis sensíveis com **sync: false** para que os valores sejam configurados fora do Git. A lista de variáveis-base está em **render.yaml** e **.env.example**.

## Primeiro deploy em um banco vazio

Depois de configurar as variáveis e confirmar que a conexão com Supabase funciona, abra o Shell do serviço Render ou um ambiente controlado com as mesmas variáveis e execute:

~~~bash
php artisan migrate --force
php artisan db:seed --force
~~~

O seeder chama os seeders de papéis/permissões e os seeders de categoria, fornecedor, produto, estoque e movimentação. No estado atual, os factories de negócio são executados com quantidade zero; nenhum produto, estoque, fornecedor ou usuário de demonstração é criado. O primeiro usuário de negócio que se cadastrar pela aplicação recebe **admin**.

Em uma instalação já populada, avalie o efeito dos seeders antes de executá-los novamente. Eles usam operações idempotentes para papéis/permissões e não substituem os cadastros reais; ainda assim, devem fazer parte de uma implantação controlada.

Para consultar o estado das migrations:

~~~bash
php artisan migrate:status
~~~

Antes de migrations com risco de alteração de dados, faça backup do banco pelo procedimento de backup do Supabase e valide a restauração. Nunca execute **migrate:fresh**, **migrate:refresh** ou **db:wipe** em produção.

## Deploys seguintes

1. Integre e teste as alterações em **dev** por pull request.
2. Confirme que todos os checks aplicáveis do CI passaram.
3. Promova explicitamente a versão validada de **dev** para **main**.
4. O Render acompanha **main** e inicia o build/deploy Docker.
5. Aplique as migrations necessárias como etapa controlada no serviço, usando **php artisan migrate --force**.
6. Verifique o health check **/up**, os logs e os fluxos críticos após o deploy.

O entrypoint de produção exige APP_KEY, prepara o cache de configuração e configura o Nginx. Ele não aplica migrations nem executa seeders automaticamente.

## Filas e execução síncrona

O ambiente local usa **QUEUE_CONNECTION=database** e o comando **composer run dev** inicia um worker de fila.

O blueprint Render configura **QUEUE_CONNECTION=sync** e não declara um worker separado. Portanto, jobs que forem enviados à fila são processados de forma síncrona na requisição. O envio de e-mail SMTP atual também acontece durante a requisição. As notificações Telegram são enviadas após o commit da transação de estoque, e falhas de entrega não desfazem a alteração do estoque.

Não assuma que exista um worker de produção dedicado. Se futuramente for necessário processar tarefas longas ou assíncronas, provisionar e monitorar um worker será uma mudança de infraestrutura e configuração.

## Logs, saúde e filesystem

- O health check configurado é **/up**.
- Os logs de aplicação e do Nginx são enviados para stdout/stderr e devem ser consultados no painel Render.
- Não registre tokens, senhas, URI de banco ou chaves secretas em logs.
- O filesystem do container Render é efêmero. Arquivos locais podem desaparecer em um novo deploy ou reinicialização.
- Não dependa de **storage/app** para uploads ou arquivos que precisem persistir. Configure Supabase Storage ou outro object storage antes de adicionar esse requisito.

## Comandos de diagnóstico

Execute no Shell do serviço Render:

~~~bash
php artisan about
php artisan migrate:status
php artisan config:clear
php artisan mail:test destino@exemplo.com
php artisan telegram:webhook:set
php artisan packs:check
~~~

Use somente os comandos pertinentes ao problema. **config:clear** remove o cache de configuração; o container reconstrói o cache no próximo startup de produção. O comando de webhook requer token e segredo Telegram, além de APP_URL público com HTTPS.

## Segurança operacional

- Preserve APP_KEY entre implantações. Uma rotação inesperada pode invalidar sessões e dados criptografados.
- Mantenha APP_DEBUG=false em produção.
- Use credenciais Supabase e SMTP exclusivamente como variáveis de ambiente.
- Restrinja o acesso ao Render Shell e ao painel Supabase.
- Faça backup antes de alterações estruturais de dados e tenha procedimento de restauração conhecido.
- Não use as credenciais locais do Docker Compose em produção.
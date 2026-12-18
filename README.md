# Madruga Distro

Sistema de gestão de estoque com dashboard gerencial, controle de acesso por papéis, auditoria e integração com o Madruga SmartPOS.

Desenvolvido com Laravel 13, PHP 8.4, Inertia.js, Vue 3, TypeScript e PostgreSQL.

## Funcionalidades

- Autenticação, recuperação de senha e verificação de e-mail.
- Controle de acesso por papéis e permissões.
- Auditoria de alterações e tentativas de login.
- Dashboard com KPIs, tendências, faturamento, gastos, fornecedores e produtos mais/menos vendidos.
- Cadastro e gerenciamento de produtos, categorias, fornecedores e estoque.
- Movimentações de compra, venda, devolução, transferência e ajuste.
- Combos com composição de produtos e conversão de embalagens.
- API do SmartPOS com catálogo, pedidos, reserva de estoque e idempotência.
- Interface em português e inglês.

## Stack

| Camada | Tecnologia |
| --- | --- |
| Backend | PHP 8.4, Laravel 13 |
| Frontend | Vue 3, TypeScript, Inertia.js, Vite |
| Database | PostgreSQL (Supabase em produção; PostgreSQL local no Dev Container) |
| Tests | PHPUnit, SQLite e PostgreSQL |
| Runtime | Docker multi-stage, Nginx, PHP-FPM |
| Development | Docker Compose e VS Code Dev Containers |
| Production | Render Web Service + Supabase PostgreSQL |

## Desenvolvimento

Antes de trocar o ambiente local, faça backup do banco MySQL atual se ele contiver dados que você deseja manter. O Compose novo usa o volume `postgres_data`; o volume legado `db_data` não é montado nem apagado por esta alteração, mas os dados não são copiados automaticamente para PostgreSQL. Não execute `docker compose down -v` durante essa transição.

O Dev Container é o único ambiente de desenvolvimento em Docker. A imagem é construída com dependências em cache, mas o código continua montado do host para manter o hot reload.

1. Clone o repositório e entre na pasta.
2. Copie o arquivo .env.example para .env antes de abrir o Dev Container. Se o arquivo estiver ausente, o entrypoint de desenvolvimento cria uma cópia.
3. Abra a pasta no VS Code e selecione **Reopen in Container**.
4. Execute as migrations locais uma única vez:

~~~bash
docker compose exec app php artisan migrate
~~~

Inicialize os papéis e as permissões necessárias para o primeiro cadastro. O seeder não cria usuário padrão nem registros fictícios de produtos/estoque:

~~~bash
docker compose exec app php artisan db:seed
~~~

O comando composer run dev inicia o servidor Laravel, o worker local, o Pail e o Vite. Ele não apaga nem recria o banco.

A aplicação fica em http://localhost:8000; o Vite usa http://localhost:5173.

## Comandos úteis

~~~bash
docker compose ps
docker compose logs -f app
docker compose logs -f db
docker compose exec app php artisan migrate:status
docker compose exec app php artisan migrate
docker compose exec app php artisan tinker
docker compose exec app composer install
docker compose exec app npm ci
docker compose exec app php artisan test
docker compose down
~~~

Não use docker compose down -v para uma parada comum: a opção -v remove o volume persistente do PostgreSQL local.

## Deploy

O deploy de produção usa o Dockerfile diretamente pelo Render. O serviço web executa Nginx e PHP-FPM no mesmo container e atende na porta fornecida pelo Render.

O banco de produção é PostgreSQL no Supabase. A fila de produção usa `sync` para não acumular jobs sem um worker dedicado; o Dev Container mantém a fila `database` com worker local. Configure no Render as variáveis secretas APP_KEY, DB_URL, APP_URL e as credenciais SMTP do Brevo. Use a URI de conexão do Supabase no **Session pooler**, com SSL obrigatório; configure também DB_SCHEMA=app e DB_SSLMODE=require.

Antes do primeiro deploy, crie o schema app no SQL Editor do Supabase:

~~~sql
CREATE SCHEMA IF NOT EXISTS app;
~~~

Depois de configurar as variáveis, inicialize o banco novo de forma controlada:

~~~bash
php artisan migrate --force
php artisan db:seed --force
~~~

Execute os comandos no contexto do serviço Render antes de liberar a aplicação. O seeder inicializa somente papéis e permissões; ele não cria contas padrão nem registros fictícios de negócio. Não execute migrate:fresh, migrate:refresh ou db:wipe em produção. O entrypoint não executa migrations nem seeders automaticamente.

O blueprint render.yaml cria o Web Service a partir da branch main. Integre e valide as mudanças na branch dev; publique em produção quando dev for promovida para main.

O filesystem do container Render é efêmero. Não use o disco local do serviço para guardar arquivos que precisem sobreviver a um novo deploy; configure um storage externo antes de introduzir uploads persistentes.

## Testes

A GitHub Actions executa a suíte backend contra SQLite e PostgreSQL e verifica o build de produção do frontend.

~~~bash
composer run test
npm ci
npm run build
~~~

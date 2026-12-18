# Docker e ambientes de execução

Este documento concentra as particularidades do Docker no Madruga Distro. Para o passo a passo completo do ambiente local, consulte [Desenvolvimento local](docs/DEVELOPMENT.md). Para Render e Supabase, consulte [Operação e produção](docs/OPERATIONS.md).

## Estratégia de containers

Há dois targets no Dockerfile:

| Target | Uso | Processos |
| --- | --- | --- |
| development | Docker Compose e VS Code Dev Container | PHP/Laravel, worker local, Pail e Vite. |
| production | Render | Nginx, PHP-FPM e Supervisor no mesmo container. |

O Docker Compose é reservado ao desenvolvimento local. A produção é construída pelo Dockerfile diretamente no Render; não há uma stack Docker Compose de produção.

A imagem é multi-stage e utiliza caches BuildKit para dependências Composer e npm. O build falha quando a compilação do frontend falha, em vez de ignorar o erro.

## Desenvolvimento local

Crie o arquivo de ambiente:

~~~bash
cp .env.example .env
~~~

Suba os serviços:

~~~bash
docker compose up --build -d
docker compose ps
~~~

O Compose inicia:

- **db**: PostgreSQL 17 Alpine, com volume persistente **postgres_data**.
- **app**: imagem target development, código montado em **/workspace**, volumes nomeados para **vendor** e **node_modules**.

Portas locais:

| Serviço | Porta |
| --- | --- |
| Laravel | 8000 |
| Vite | 5173 |
| PostgreSQL | 5432, exposta somente em 127.0.0.1 |

O container app executa **composer run dev** como comando padrão. Esse script mantém servidor Laravel, worker de fila, Pail e Vite ativos.

Depois que o banco estiver saudável, execute:

~~~bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
~~~

O entrypoint de desenvolvimento cria **.env** se estiver ausente, gera APP_KEY somente quando estiver vazia e executa a descoberta de pacotes. Ele não executa migrations ou seeders.

O DatabaseSeeder chama RoleAndPermissionSeeder e os seeders de categoria, fornecedor, produto, estoque e movimentação. Os factories de negócio usam quantidade zero; nenhum usuário padrão ou conjunto de dados fictícios é criado.

## Dependências

Os volumes Composer e npm ficam fora do bind mount do código. Depois de modificar os lockfiles, atualize as dependências dentro do container:

~~~bash
docker compose exec app composer install
docker compose exec app npm ci
~~~

O script **composer run setup** também instala dependências, garante APP_KEY e gera assets. Ele não modifica o banco.

## Persistência e parada

O volume **postgres_data** mantém o banco local entre reinicializações. Para parar sem apagar os dados:

~~~bash
docker compose down
~~~

**Não use docker compose down -v** como comando de parada normal: a opção remove os volumes nomeados e pode apagar o banco local.

O ambiente Compose atual utiliza PostgreSQL. Caso exista um banco MySQL legado com dados importantes, faça backup antes de trocar de ambiente. O projeto não copia nem converte esses dados automaticamente.

## Dev Container

O arquivo **.devcontainer/devcontainer.json** aponta para o serviço **app** do Compose, usa o diretório **/workspace** e o usuário **laravel**. As portas encaminhadas são 8000, 5173 e 5432. A configuração instala extensões de PHP, Laravel e Vue no VS Code.

Fluxo recomendado:

1. Copie **.env.example** para **.env**.
2. Abra a raiz do repositório no VS Code.
3. Execute **Dev Containers: Reopen in Container**.
4. Execute migrations e seeders quando o banco local estiver vazio.
5. Acesse a aplicação em http://localhost:8000.

## Render e Supabase

O Render constrói o target **production** do Dockerfile. Nginx atende na porta **PORT** (padrão 10000) e encaminha as requisições PHP para PHP-FPM.

O banco de produção é PostgreSQL no Supabase, com schema **app**, SSL obrigatório e URI do Session Pooler em **DB_URL**. O blueprint usa **/up** como health check.

Antes do primeiro deploy em banco vazio, crie o schema no Supabase e execute migrations/seeders de forma controlada:

~~~sql
CREATE SCHEMA IF NOT EXISTS app;
~~~

~~~bash
php artisan migrate --force
php artisan db:seed --force
~~~

O entrypoint de produção exige APP_KEY, prepara o cache de configuração e inicia os processos do container. Não executa migrations nem seeders automaticamente.

A fila no Render usa **sync**, enquanto o ambiente local usa **database** com worker iniciado pelo comando de desenvolvimento. O filesystem do container Render é efêmero; configure object storage externo antes de depender de uploads persistentes.

Detalhes das variáveis, segredos, migrações, logs e procedimentos operacionais: [docs/OPERATIONS.md](docs/OPERATIONS.md).
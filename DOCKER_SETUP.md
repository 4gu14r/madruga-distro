# Docker and deployment

## One Docker workflow

Docker Compose is reserved for the local development environment and the VS Code Dev Container. Production is deployed directly from the repository Dockerfile on Render; there is no separate production Compose stack.

The local Dev Container uses PostgreSQL 17, matching the production database family. Its database runs in the persistent Docker volume postgres_data.

## Local development

Antes de trocar o ambiente local, faça backup do banco MySQL atual se ele contiver dados que você deseja manter. O Compose novo usa o volume `postgres_data`; o volume legado `db_data` não é montado nem apagado por esta alteração, mas os dados não são copiados automaticamente para PostgreSQL. Não execute `docker compose down -v` durante essa transição.

Create the local environment file:

~~~bash
cp .env.example .env
~~~

Open the repository in VS Code and choose **Reopen in Container**. Alternatively, start it with:

~~~bash
docker compose up --build
~~~

The application container runs as the laravel user. The Dev Container sets updateRemoteUserUID so the container account matches the host user's UID/GID. The repository is not recursively changed to root ownership during builds.

The Compose file exposes the application, Vite and local PostgreSQL on localhost only. PostgreSQL credentials in .env.example are local development placeholders and must never be reused in production.

Run migrations explicitly after the local database is available:

~~~bash
docker compose exec app php artisan migrate
~~~

Initialize the roles and permissions required for registration on a new local database. This does not create a shared default account or demo business records:

~~~bash
docker compose exec app php artisan db:seed
~~~

composer run dev does not migrate, seed, drop or recreate tables. composer run setup installs locked dependencies, creates .env when missing, generates APP_KEY only when it is empty, and builds assets. It does not touch database contents.

Stop the stack without removing data:

~~~bash
docker compose down
~~~

Do not use docker compose down -v unless you intentionally want to delete the local PostgreSQL volume.

### Dependency volumes

The Dev Container stores Composer and NPM dependencies in named volumes so they do not get mixed with host files. After changing composer.lock or package-lock.json, run:

~~~bash
docker compose exec app composer install
docker compose exec app npm ci
~~~

The Docker build uses BuildKit cache mounts for Composer and NPM. Frontend assets are built with npm ci and a failed frontend build now fails the image build instead of being ignored.

## Render and Supabase

Render builds the production target from the root Dockerfile. Nginx listens on PORT (default 10000) and forwards PHP requests to PHP-FPM over localhost. Both processes run as the unprivileged laravel user.

Create a PostgreSQL database project in Supabase. In its SQL Editor, create the application schema:

~~~sql
CREATE SCHEMA IF NOT EXISTS app;
~~~

Copy the **Session pooler** connection URI from Supabase's Connect panel. Use the exact host, port, database, username and password supplied there. Do not commit the URI. If its password contains reserved URI characters, URL-encode the password before placing it in the connection string.

Configure these Render environment variables:

| Variable | Value |
| --- | --- |
| APP_ENV | production |
| APP_DEBUG | false |
| APP_KEY | A stable key generated once with php artisan key:generate --show |
| APP_URL | The public Render URL or custom domain |
| DB_CONNECTION | pgsql |
| DB_URL | Supabase Session pooler URI |
| DB_SCHEMA | app |
| DB_SSLMODE | require |
| SESSION_DRIVER | database |
| CACHE_STORE | database |
| QUEUE_CONNECTION | sync |
| MAIL_MAILER | smtp |
| MAIL_HOST | smtp-relay.brevo.com |
| MAIL_PORT | 587 |
| MAIL_SCHEME | smtp |
| MAIL_USERNAME / MAIL_PASSWORD | Brevo SMTP credentials |
| MAIL_FROM_ADDRESS | A verified sender address |

Keep secrets in Render's environment settings, not in render.yaml or Git. The blueprint declares secret variables with sync: false so Render prompts for them.

### First database deployment

The production queue uses the synchronous driver until a dedicated Render worker is provisioned; this prevents jobs from silently accumulating without a consumer. The development container retains the database queue and local worker.

The production entrypoint deliberately does not run migrations or seeders. On a new Supabase database, apply migrations and initialize access-control roles and permissions as a controlled first-deployment step:

~~~bash
php artisan migrate --force
php artisan db:seed --force
~~~

Run these commands through the Render Shell or a controlled one-off environment with the same Render environment variables. The current DatabaseSeeder creates roles and permissions only; it does not create a default login or demo business records. Run it during initial database setup, not as a routine deployment step. Do not run migrate:fresh, migrate:refresh or db:wipe in production.

The /up health endpoint is configured in the Render blueprint. The production container writes application and web-server logs to standard output/error.

Render's container filesystem is ephemeral. If the application starts storing user uploads or other persistent files, configure Supabase Storage or another object-storage provider before relying on those files in production.

## Database compatibility

SQLite remains the default test database for fast local tests. PostgreSQL is the local Dev Container and production database. Dashboard date aggregation and text filters explicitly support PostgreSQL and SQLite; MySQL-compatible branches remain available in the query helper and database configuration for legacy use.

CI executes the backend suite against both SQLite and PostgreSQL to catch SQL dialect differences.

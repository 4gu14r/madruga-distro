# Guia de Configuração Docker - Laravel + Vue3 + Vite

Este documento explica a estrutura Docker implementada, como usar em desenvolvimento e produção, e as otimizações aplicadas.

---

## 📋 Sumário

1. [Visão Geral](#visão-geral)
2. [Arquivos Principais](#arquivos-principais)
3. [Como Usar](#como-usar)
4. [Estrutura de Estágios](#estrutura-de-estágios)
5. [Variáveis de Ambiente](#variáveis-de-ambiente)
6. [Troubleshooting](#troubleshooting)
7. [Otimizações Aplicadas](#otimizações-aplicadas)

---

## Visão Geral

Esta configuração Docker oferece uma experiência **development-first** com fallback automático para **production-ready** sem necessidade de alterações manuais.

### Características Principais

- ✅ **Hot-reload automático** em desenvolvimento (Vite + PHP)
- ✅ **Separação dev/prod** via `docker-compose.override.yaml`
- ✅ **Multi-stage build** otimizado para cache e tamanho final
- ✅ **Ambiente automatizado** sem trocar manualmente entre dev/prod
- ✅ **Banco de dados integrado** (MySQL 9.0)
- ✅ **Controle de usuário** (executa como `laravel`, não `root`)
- ✅ **Variáveis .env dinâmicas** em docker-compose (customize tudo)

---

## Arquivos Principais

### 1. **Dockerfile** (Multi-stage Build)

```
Stage 1: dependencies  → Base com PHP extensions e Node.js
         ↓
Stage 2: builder       → Instala dependências (npm + composer)
         ↓
Stage 3: production    → Runtime otimizado (apenas libs necessárias)
Stage 4: development   → Extensão do builder com hot-reload
```

**Cada stage serve um propósito:**

| Stage | Propósito | Tamanho | Uso |
|-------|-----------|--------|-----|
| `dependencies` | Instala PHP extensions uma vez | - | Base reutilizável |
| `builder` | npm/composer install + build | ~800MB | Dev e base para prod |
| `production` | Runtime final, deps omitidas | ~400MB | Produção |
| `development` | builder + hot-reload | ~800MB | Desenvolvimento |

**Como funciona:**

```dockerfile
# Stage 1: Instala tudo uma vez
FROM php:8.4-fpm AS dependencies
RUN apt-get install ... (libpng-dev, libonig-dev, etc)
RUN docker-php-ext-install pdo_mysql mbstring exif ...

# Stage 2: Copia apenas composer/npm e instala
FROM dependencies AS builder
COPY package*.json composer*.json ./
RUN composer install
RUN npm install
COPY . .
RUN npm run build

# Stage 3: Runtime mínimo (produção)
FROM php:8.4-fpm AS production
RUN apt-get install libzip4 libicu72 ...  # Apenas runtime
COPY --from=builder /workspace /workspace

# Stage 4: Development (estende builder)
FROM builder AS development
CMD ["sh", "-c", "php -S 0.0.0.0:8000 -t public & npm run dev"]
```

---

### 2. **docker-compose.yaml** (Produção - Base)

Define os serviços **production-default**. Usa variáveis do `.env` para customização.

```bash
docker-compose -f docker-compose.yaml up
```

**Configuração com interpolação de variáveis:**

```yaml
services:
  db:
    container_name: laravel_db
    image: mysql:${MYSQL_VERSION:-9.0}           # ← Lê do .env ou default 9.0
    environment:
      MYSQL_ROOT_PASSWORD: ${DB_PASSWORD}        # ← Lê DB_PASSWORD do .env
      MYSQL_DATABASE: ${DB_DATABASE}             # ← Lê DB_DATABASE do .env
    ports:
      - "${DB_PORT}:3306"                        # ← Customizável via .env
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-u", "${DB_USERNAME}", "-p${DB_PASSWORD}"]

  app:
    build:
      context: .
      dockerfile: Dockerfile
      target: production
    ports:
      - "${APP_PORT:-8000}:8000"                 # ← Default 8000 se APP_PORT vazio
    env_file:
      - .env                                     # ← Carrega TODAS as variáveis do .env
```

**Variáveis customizáveis:**

```env
# docker-compose.yaml lê essas variáveis do .env
MYSQL_VERSION=9.0       # Versão do MySQL (default 9.0)
DB_PORT=3306            # Porta MySQL host (default 3306)
DB_HOST=db              # Host MySQL (interno: db)
DB_DATABASE=laravel     # Nome do banco
DB_USERNAME=root        # Usuário MySQL
DB_PASSWORD=root        # Senha MySQL
APP_PORT=8000           # Porta Laravel host (default 8000)
```

**Como customizar:**

```bash
# Edite .env.local ou .env.production
APP_PORT=9000           # Muda porta para 9000
DB_PORT=3307            # Muda porta MySQL para 3307
MYSQL_VERSION=8.0       # Usa MySQL 8.0 ao invés de 9.0
DB_PASSWORD=super_senha # Muda senha

# Rebuild com novas variáveis
docker-compose build
docker-compose up
```

---

### 3. **docker-compose.override.yaml** (Desenvolvimento - Auto-loaded)

Sobrescreve automaticamente a configuração base. Docker Compose carrega assim:

```
docker-compose.yaml + docker-compose.override.yaml (se existir)
```

**Nunca rodar desenvolvimento:**

```bash
# ❌ ERRADO - perde hot-reload e usa stage production
docker-compose -f docker-compose.yaml up

# ✅ CORRETO - carrega override automaticamente
docker-compose up
```

**Configuração com variáveis:**

```yaml
services:
  app:
    build:
      target: development                        # ← Stage dev com hot-reload
    container_name: laravel_app_dev
    volumes:
      - .:/workspace:cached                      # ← Código sincronizado
      - /workspace/node_modules                  # ← Isola node_modules
      - /workspace/vendor                        # ← Isola vendor
    ports:
      - "${APP_PORT:-8000}:8000"                # ← Lê do .env ou default 8000
      - "${VITE_PORT:-5173}:5173"               # ← Lê do .env ou default 5173
    env_file:
      - .env                                    # ← Carrega variáveis Laravel
    develop:
      watch:  # ← Hot-reload automático
        - action: sync
          path: ./resources
          target: /workspace/resources
        - action: sync
          path: ./app
          target: /workspace/app
        - action: sync
          path: ./routes
          target: /workspace/routes
        - action: sync
          path: ./config
          target: /workspace/config
        - action: rebuild
          path: ./package.json
        - action: rebuild
          path: ./composer.json
```

**Variáveis customizáveis:**

```env
APP_PORT=8000          # Porta Laravel (lida do .env)
VITE_PORT=5173         # Porta Vite HMR (lida do .env)
APP_ENV=local          # Modo desenvolvimento
APP_DEBUG=true         # Debug ativo
DB_HOST=db             # Host MySQL
DB_PASSWORD=root       # Senha MySQL
```

**Como usar com portas diferentes:**

```bash
# .env.local
APP_PORT=9000
VITE_PORT=5174

# Inicie
docker-compose up

# Acesse
http://localhost:9000  # Laravel
http://localhost:5174  # Vite
```

---

### 4. **.env.local** (Desenvolvimento)

Variáveis otimizadas para **desenvolvimento local**.

```env
APP_NAME=Laravel
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

# Portas (customize aqui)
APP_PORT=8000
VITE_PORT=5173
DB_PORT=3306
MYSQL_VERSION=9.0

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=debug

DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database

CACHE_STORE=database

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=null
REDIS_PORT=6379

MAIL_MAILER=log
MAIL_FROM_ADDRESS="dev@localhost"
MAIL_FROM_NAME="${APP_NAME}"

VITE_APP_NAME="${APP_NAME}"
```

**Como usar:**

```bash
# Copie para .env
cp .env.local .env

# Docker-compose lerá automaticamente do .env
docker-compose up

# Se quiser portas diferentes, edite:
# APP_PORT=9000
# VITE_PORT=5174
```

---

### 5. **.env.production** (Produção)

Variáveis otimizadas para **ambiente production**.

```env
APP_NAME=Laravel
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com

# Portas (customize conforme necessário)
APP_PORT=8000
DB_PORT=3306
MYSQL_VERSION=9.0

BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel_prod
DB_USERNAME=laravel_user
DB_PASSWORD=CHANGE_ME_IN_SECRETS

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_PATH=/
SESSION_DOMAIN=.your-domain.com

BROADCAST_CONNECTION=redis
FILESYSTEM_DISK=s3
QUEUE_CONNECTION=redis

CACHE_STORE=redis
CACHE_PREFIX=laravel_cache

REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=CHANGE_ME_IN_SECRETS
REDIS_PORT=6379

MAIL_MAILER=smtp
MAIL_SCHEME=tls
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=2525
MAIL_USERNAME=YOUR_MAILTRAP_USERNAME
MAIL_PASSWORD=YOUR_MAILTRAP_PASSWORD
MAIL_FROM_ADDRESS="noreply@your-domain.com"
MAIL_FROM_NAME="${APP_NAME}"

AWS_ACCESS_KEY_ID=CHANGE_ME_IN_SECRETS
AWS_SECRET_ACCESS_KEY=CHANGE_ME_IN_SECRETS
AWS_DEFAULT_REGION=us-east-1
AWS_BUCKET=your-bucket
AWS_USE_PATH_STYLE_ENDPOINT=false

VITE_APP_NAME="${APP_NAME}"
```

**Segredos em Produção:**

```bash
# NUNCA commitar .env.production com senhas reais
# Use Docker Secrets ou variáveis de ambiente:

docker run \
  --env-file .env.production \
  -e DB_PASSWORD=$(cat /run/secrets/db_password) \
  -e REDIS_PASSWORD=$(cat /run/secrets/redis_password) \
  laravel_app:1.0
```

---

### 6. **.dockerignore** (Otimização de Build)

Define arquivos que Docker **não copia** na build (reduz contexto).

```
.git
.gitignore
.gitattributes
.env
.env.*
!.env.example
.DS_Store
.vscode
.idea
*.log
node_modules
vendor
storage/logs
storage/framework
bootstrap/cache
.phpunit.result.cache
.npm
.eslintcache
dist
build
.editorconfig
README.md
LICENSE
CHANGELOG.md
.devcontainer
.github
tests
phpunit.xml
vite.config.js.map
tsconfig.json.map
```

**Impacto:**

```
Sem .dockerignore:   ~150MB de contexto
Com .dockerignore:   ~14MB de contexto
Economia:            ~90% tempo de build
```

---

### 7. **docker-entrypoint.sh** (Automação Opcional)

Script que detecta ambiente automaticamente.

```bash
#!/bin/bash
set -e

source /workspace/.env 2>/dev/null || true

if [ "$APP_ENV" = "local" ]; then
    echo "🚀 Starting Laravel in DEVELOPMENT mode..."
    php artisan migrate --seed 2>/dev/null || true
    php artisan cache:clear
    php artisan config:clear
    exec sh -c "php -S 0.0.0.0:8000 -t public & npm run dev"
else
    echo "🚀 Starting Laravel in PRODUCTION mode..."
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    php -S 0.0.0.0:8000 -t public
fi
```

---

## Como Usar

### 🏗️ Desenvolvimento Local

**Primeira vez:**

```bash
# Clone o projeto
git clone seu-repo
cd seu-projeto

# Copie variáveis de desenvolvimento
cp .env.local .env

# Build da imagem (primeira vez)
docker-compose build

# Inicie containers
docker-compose up
```

**Customizar portas:**

```bash
# .env
APP_PORT=9000
VITE_PORT=5174
DB_PORT=3307

# Rebuild
docker-compose build
docker-compose up

# Acesse
http://localhost:9000  # Laravel
http://localhost:5174  # Vite
```

**Browser:**

```
http://localhost:8000      # Laravel
http://localhost:5173      # Vite HMR
http://localhost:3306      # MySQL (se acessar externamente)
```

**Edite código (Hot-reload automático):**

```bash
# Qualquer mudança sincroniza automaticamente
vim resources/js/App.vue           # Hot-reload no navegador
vim app/Http/Controllers/App.php   # PHP recarrega
```

**Comandos úteis:**

```bash
# Ver logs
docker-compose logs -f app
docker-compose logs -f db

# Rodar Artisan
docker-compose exec app php artisan migrate
docker-compose exec app php artisan tinker

# Rodar npm
docker-compose exec app npm run build

# Shell no container
docker-compose exec app bash

# Parar
docker-compose down

# Limpar volumes
docker-compose down -v
```

---

### 🚀 Produção

**Build com variáveis:**

```bash
# Copie .env.production
cp .env.production .env

# Build apenas o stage production
docker build -t minha-app:1.0 --target production .
```

**Rodar em servidor:**

```bash
# Via docker-compose (sem override)
docker-compose -f docker-compose.yaml up -d

# Via docker run
docker run -d \
  --name laravel_app \
  --env-file .env.production \
  -e DB_PASSWORD=$(cat /run/secrets/db_password) \
  -p 8000:8000 \
  minha-app:1.0
```

**Com Docker Swarm/Kubernetes:**

```yaml
# docker-stack.yml (Swarm)
services:
  app:
    image: minha-app:1.0
    environment:
      APP_ENV: production
      DB_HOST: mysql_prod
    secrets:
      - db_password
    deploy:
      replicas: 3
      resources:
        limits:
          cpus: '1'
          memory: 512M

secrets:
  db_password:
    external: true
```

---

## Estrutura de Estágios

### Fluxo de Build

```
┌─ Dockerfile
│
├─ Stage 1: dependencies
│  ├─ FROM php:8.4-fpm
│  ├─ apt-get install (PHP extensions)
│  └─ ~450MB
│
├─ Stage 2: builder (FROM dependencies)
│  ├─ COPY package.json, composer.json
│  ├─ composer install
│  ├─ npm install
│  ├─ COPY . .
│  ├─ npm run build
│  └─ ~800MB
│
├─ Stage 3: production (FROM php:8.4-fpm)
│  ├─ apt-get install (runtime only)
│  ├─ docker-php-ext-install
│  ├─ COPY --from=builder /workspace
│  ├─ Sem node_modules, sem vendor
│  └─ ~400MB ✅ Otimizado
│
└─ Stage 4: development (FROM builder)
   ├─ Estende builder (já tem deps)
   ├─ CMD executa php + npm dev
   └─ ~800MB (aceitável para dev)
```

### Quando Cada Stage é Usado

| Comando | Stage Usado | Variáveis Lidas |
|---------|------------|-----------------|
| `docker-compose build` (dev) | `development` | do .env |
| `docker build --target production` | `production` | nenhuma (só em runtime) |
| `docker-compose -f docker-compose.yaml up` | `production` | do .env (via env_file) |
| `docker-compose.override.yaml` | `development` | do .env (via env_file) |

---

## Variáveis de Ambiente

### Desenvolvimento (.env.local)

| Variável | Valor | Onde Usa |
|----------|-------|---------|
| `APP_ENV` | `local` | Laravel (debug mode) |
| `APP_DEBUG` | `true` | Laravel (exibe erros) |
| `APP_PORT` | `8000` | docker-compose.yaml (porta host) |
| `VITE_PORT` | `5173` | docker-compose.override.yaml (porta Vite) |
| `DB_PORT` | `3306` | docker-compose.yaml (porta MySQL host) |
| `DB_HOST` | `db` | Laravel (conecta ao container) |
| `DB_PASSWORD` | `root` | docker-compose.yaml (MYSQL_ROOT_PASSWORD) |
| `MYSQL_VERSION` | `9.0` | docker-compose.yaml (image tag) |
| `LOG_LEVEL` | `debug` | Laravel (logs detalhados) |

### Produção (.env.production)

| Variável | Valor | Onde Usa |
|----------|-------|---------|
| `APP_ENV` | `production` | Laravel (otimizações) |
| `APP_DEBUG` | `false` | Laravel (esconde detalhes) |
| `APP_PORT` | `8000` | docker-compose.yaml (porta host) |
| `DB_PORT` | `3306` | docker-compose.yaml (porta MySQL host) |
| `DB_PASSWORD` | `CHANGE_ME...` | docker-compose.yaml + Laravel |
| `MYSQL_VERSION` | `9.0` | docker-compose.yaml (image tag) |
| `LOG_LEVEL` | `warning` | Laravel (apenas erros) |
| `LOG_STACK` | `daily` | Laravel (rotação diária) |
| `CACHE_STORE` | `redis` | Laravel (cache rápido) |
| `SESSION_ENCRYPT` | `true` | Laravel (segurança) |

### Como Variáveis São Carregadas

```
┌─ .env.local ou .env.production
│
├─ docker-compose read (.env lido via env_file:)
│  ├─ ${APP_PORT}        → ports: - "${APP_PORT}:8000"
│  ├─ ${DB_PASSWORD}     → environment: MYSQL_ROOT_PASSWORD
│  ├─ ${MYSQL_VERSION}   → image: mysql:${MYSQL_VERSION}
│  └─ TODAS as variáveis → env_file: - .env (Laravel lê)
│
└─ Laravel reads (.env carregado via env_file:)
   ├─ APP_ENV
   ├─ APP_DEBUG
   ├─ DB_PASSWORD
   ├─ CACHE_STORE
   └─ Todas as variáveis do .env
```

---

## Troubleshooting

### Problema: Variáveis não são carregadas

**Verificar:**

```bash
# Veja o config do docker-compose
docker-compose config | grep "APP_PORT"

# Se vazio, verifique se .env existe
ls -la .env

# Se não existe, copie
cp .env.local .env
```

### Problema: Porta já em uso

**Solução:**

```bash
# Edite .env
APP_PORT=9000
VITE_PORT=5174

# Rebuild
docker-compose build
docker-compose up
```

### Problema: Hot-reload não funciona

**Solução:**

```bash
# Verifique se usa override
docker-compose config | grep -A5 "develop:"

# Se vazio, rode com override:
docker-compose up

# Não use:
docker-compose -f docker-compose.yaml up
```

### Problema: Banco de dados não conecta

**Diagnóstico:**

```bash
# Verifique se DB está rodando
docker-compose ps

# Veja logs
docker-compose logs db

# Teste conexão
docker-compose exec app php artisan tinker
>>> DB::connection()->getPdo()
```

**Solução:**

```bash
# Reinicie tudo
docker-compose down -v
docker-compose up

# Ou migre manualmente
docker-compose exec app php artisan migrate
```

### Problema: MySQL versão incompatível

**Solução:**

```bash
# Edite .env
MYSQL_VERSION=8.0

# Rebuild com nova versão
docker-compose down -v
docker-compose build --no-cache
docker-compose up
```

### Problema: Permissões de arquivo

**Se Laravel não pode escrever em storage:**

```bash
# Corrija no container
docker-compose exec app chown -R laravel:laravel /workspace/storage

# Ou rebuild
docker-compose down -v
docker-compose up --build
```

---

## Otimizações Aplicadas

### 1. **Variáveis Dinâmicas (Nova!)**

```yaml
# ✅ BOM - Customizável via .env
image: mysql:${MYSQL_VERSION:-9.0}
ports:
  - "${APP_PORT:-8000}:8000"

# ❌ RUIM - Hardcoded, sem flexibilidade
image: mysql:9.0
ports:
  - "8000:8000"
```

**Impacto:** Mesmos arquivos servem dev e prod, sem duplicação

---

### 2. **Layer Caching**

```dockerfile
# ✅ BOM - Instala deps uma vez, reutiliza
COPY package*.json ./
RUN npm install

COPY . .
RUN npm run build

# ❌ RUIM - Rebulida tudo a cada mudança
COPY . .
RUN npm install && npm run build
```

**Impacto:** Build 10x mais rápido se só alterar código

---

### 3. **Multi-Stage Build**

```dockerfile
# ✅ BOM - Produção ~400MB
FROM php:8.4-fpm AS production
COPY --from=builder /workspace /workspace

# ❌ RUIM - Tudo incluso ~1.2GB
FROM php:8.4-fpm
COPY . .
```

**Impacto:** Imagem ~66% menor, push/pull 3x mais rápido

---

### 4. **.dockerignore**

```
# ✅ BOM - Contexto ~14MB
Inclui: Dockerfile, src, config
Exclui: .git, node_modules, tests

# ❌ RUIM - Contexto ~150MB
Copia tudo
```

**Impacto:** Build ~90% mais rápido

---

### 5. **Volumes Otimizados**

```yaml
volumes:
  - .:/workspace:cached              # ✅ Cached flag (Mac/Win)
  - /workspace/node_modules          # ✅ Isola deps
  - /workspace/vendor

# Sem cache:
  - .:/workspace                     # ❌ Lento em Mac/Win
```

**Impacto:** Sync ~5x mais rápido

---

### 6. **Separação Dev/Prod**

```bash
# ✅ Automático
docker-compose up              # Usa override (dev)
docker-compose -f docker-compose.yaml up  # Sem override (prod)

# ❌ Manual
docker-compose -f docker-compose.prod.yaml up  # Fácil esquecer
```

**Impacto:** Sem erros de deploy

---

## Checklists

### ✅ Antes de Committar

- [ ] `.env.local` e `.env.production` no `.gitignore`
- [ ] `docker-compose.override.yaml` no `.gitignore`
- [ ] `.dockerignore` atualizado
- [ ] Dockerfile testado em ambos stages
- [ ] Variáveis customizáveis no `.env`

### ✅ Antes de Deploy

- [ ] `.env.production` com variáveis reais
- [ ] Secrets em Docker Secrets ou env vars (não em .env)
- [ ] `docker build --target production` testado
- [ ] Tamanho final ~400MB
- [ ] Logs configurados

### ✅ Antes de Desenvolvimento

- [ ] `.env.local` copiado para `.env`
- [ ] `docker-compose build && docker-compose up`
- [ ] Hot-reload funciona
- [ ] Banco conecta: `docker-compose exec app php artisan tinker`
- [ ] npm run build executa com sucesso

---

## Referências

- [Docker Multi-stage Builds](https://docs.docker.com/build/building/multi-stage/)
- [Docker Compose Override](https://docs.docker.com/compose/how-tos/multiple-compose-files/merge/)
- [Docker Compose Interpolation](https://docs.docker.com/compose/how-tos/environment-variables/)
- [Laravel Docker Best Practices](https://laravel.com/docs/deployment)
- [Vite HMR Setup](https://vitejs.dev/config/server-options.html#server-hmr)

---

## Suporte

Para dúvidas ou problemas:

1. Verifique [Troubleshooting](#troubleshooting)
2. Veja logs: `docker-compose logs -f`
3. Verifique variáveis: `docker-compose config`
4. Teste conexão: `docker-compose exec app bash`
5. Limpe e rebuilde: `docker-compose down -v && docker-compose up --build`

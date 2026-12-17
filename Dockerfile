# syntax=docker/dockerfile:1.7

FROM php:8.4-fpm-bookworm AS php-build

ARG USERNAME=laravel
ARG USER_UID=1000
ARG USER_GID=1000

RUN apt-get update && apt-get install -y --no-install-recommends \
    $PHPIZE_DEPS ca-certificates curl git unzip zip \
    libfreetype6-dev libjpeg62-turbo-dev libpng-dev \
    libonig-dev libxml2-dev libzip-dev libicu-dev libpq-dev \
    libcurl4-openssl-dev libssl-dev nginx supervisor gettext-base \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath curl exif gd intl mbstring opcache pcntl pdo_mysql pdo_pgsql zip

RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get update \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN groupadd --gid "$USER_GID" "$USERNAME" \
    && useradd --uid "$USER_UID" --gid "$USER_GID" --create-home --shell /bin/bash "$USERNAME"

WORKDIR /workspace

FROM php-build AS composer-dev

COPY composer.json composer.lock ./

RUN --mount=type=cache,id=composer-dev-cache,target=/root/.composer/cache \
    composer install --no-interaction --prefer-dist --no-progress --no-scripts

FROM php-build AS composer-prod

COPY composer.json composer.lock ./

RUN --mount=type=cache,id=composer-prod-cache,target=/root/.composer/cache \
    composer install --no-dev --no-interaction --prefer-dist --no-progress \
        --no-scripts --optimize-autoloader

FROM node:22-bookworm-slim AS frontend-build

WORKDIR /workspace

COPY --from=composer-dev /workspace/vendor ./vendor
COPY package.json package-lock.json ./

RUN --mount=type=cache,id=npm-cache,target=/root/.npm \
    npm ci --no-audit --no-fund

COPY . .

RUN npm run build

FROM php-build AS development

WORKDIR /workspace

COPY --from=composer-dev --chown=laravel:laravel /workspace/vendor ./vendor
COPY --from=frontend-build --chown=laravel:laravel /workspace/node_modules ./node_modules
COPY --chown=laravel:laravel . .

RUN mkdir -p bootstrap/cache storage/logs storage/framework/cache \
        storage/framework/sessions storage/framework/views storage/app/private \
    && chown -R laravel:laravel bootstrap/cache storage

COPY docker-entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod 0755 /usr/local/bin/entrypoint.sh

USER laravel

EXPOSE 8000 5173

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["composer", "run", "dev"]

FROM php:8.4-fpm-bookworm AS production

ENV APP_ENV=production PORT=10000

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates libcurl4 libfreetype6 libjpeg62-turbo libpng16-16 \
    libonig5 libxml2 libzip4 libicu72 libpq5 \
    nginx supervisor gettext-base \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default

ARG USERNAME=laravel
ARG USER_UID=1000
ARG USER_GID=1000

RUN groupadd --gid "$USER_GID" "$USERNAME" \
    && useradd --uid "$USER_UID" --gid "$USER_GID" --create-home --shell /usr/sbin/nologin "$USERNAME" \
    && mkdir -p /workspace /etc/nginx/conf.d /etc/supervisor/conf.d \
        /tmp/client_temp /tmp/fastcgi_temp /tmp/proxy_temp /tmp/scgi_temp /tmp/uwsgi_temp \
    && chown -R "$USERNAME:$USERNAME" /workspace /etc/nginx/conf.d /tmp

COPY --from=php-build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-build /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

COPY docker/php-fpm/php-fpm.conf /usr/local/etc/php-fpm.conf
COPY docker/php-fpm/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/supervisor/app.conf /etc/supervisor/conf.d/app.conf
COPY docker/nginx/default.conf.template /etc/nginx/default.conf.template

WORKDIR /workspace

COPY --from=composer-prod --chown=laravel:laravel /workspace/vendor ./vendor
COPY --from=frontend-build --chown=laravel:laravel /workspace/public/build ./public/build
COPY --chown=laravel:laravel . .

RUN mkdir -p bootstrap/cache storage/logs storage/framework/cache \
        storage/framework/sessions storage/framework/views storage/app/private \
    && chmod -R ug+rwX bootstrap/cache storage \
    && php artisan package:discover --ansi \
    && sed -i -e '/^user /d' -e 's|pid /run/nginx.pid;|pid /tmp/nginx.pid;|' -e 's|error_log /var/log/nginx/error.log;|error_log stderr warn;|' -e 's|access_log /var/log/nginx/access.log;|access_log /dev/stdout;|' /etc/nginx/nginx.conf \
    && chown -R laravel:laravel bootstrap/cache storage /etc/nginx/conf.d

COPY docker-entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod 0755 /usr/local/bin/entrypoint.sh

USER laravel

EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisor/conf.d/app.conf"]

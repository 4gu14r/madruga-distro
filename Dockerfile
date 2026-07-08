# Stage 1: Dependencies
FROM php:8.4-fpm AS dependencies

RUN apt-get update && apt-get install -y --no-install-recommends \
    git curl libpng-dev libonig-dev libxml2-dev zip unzip libzip-dev libicu-dev ca-certificates \
    && rm -rf /var/lib/apt/lists/*

RUN curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Stage 2: Builder
FROM dependencies AS builder

WORKDIR /workspace

COPY package*.json composer*.json ./

RUN composer install --no-interaction --no-plugins --no-scripts --prefer-dist \
    && npm install --verbose

COPY . .

RUN mkdir -p bootstrap/cache storage/logs storage/framework/views storage/framework/cache storage/framework/sessions \
    && chmod -R 775 bootstrap/cache storage

RUN npm run build || true

RUN php artisan config:cache || true \
    && php artisan route:cache || true

ARG USERNAME=laravel
ARG USER_UID=1000
ARG USER_GID=$USER_UID

RUN groupadd --gid $USER_GID $USERNAME \
    && useradd --uid $USER_UID --gid $USER_GID -m $USERNAME \
    && chown -R $USERNAME:$USERNAME /workspace

COPY docker-entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Stage 3: Production runtime
FROM php:8.4-fpm AS production

RUN apt-get update && apt-get install -y --no-install-recommends \
    libonig5 libzip5 libicu76 libpng16-16t64 \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl

ARG USERNAME=laravel
ARG USER_UID=1000
ARG USER_GID=$USER_UID

RUN groupadd --gid $USER_GID $USERNAME \
    && useradd --uid $USER_UID --gid $USER_GID -m $USERNAME

WORKDIR /workspace

COPY --from=builder --chown=$USERNAME:$USERNAME /workspace /workspace
COPY --from=builder /usr/local/bin/entrypoint.sh /usr/local/bin/entrypoint.sh

USER $USERNAME

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

# Stage 4: Development
FROM builder AS development

USER laravel

EXPOSE 8000 5173

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["composer", "run", "dev"]

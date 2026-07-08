#!/bin/bash
set -e

source /workspace/.env 2>/dev/null || true

# Gera APP_KEY automaticamente se estiver vazia
if [ -z "$APP_KEY" ]; then
    echo "🔑 APP_KEY not set, generating..."
    php artisan key:generate --force
    source /workspace/.env
fi

if [ "$APP_ENV" = "local" ]; then
    echo "🚀 Starting Laravel in DEVELOPMENT mode..."
    php artisan migrate --seed 2>/dev/null || true
    php artisan cache:clear
    php artisan config:clear
    exec composer run dev
else
    echo "🚀 Starting Laravel in PRODUCTION mode..."
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    exec php-fpm
fi

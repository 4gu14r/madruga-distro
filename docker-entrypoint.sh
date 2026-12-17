#!/usr/bin/env bash
set -Eeuo pipefail

cd /workspace

app_env="$(printenv APP_ENV 2>/dev/null || printf 'local')"

if [[ "$app_env" == "production" ]]; then
    app_key="$(printenv APP_KEY 2>/dev/null || true)"
    if [[ -z "$app_key" ]]; then
        echo "APP_KEY must be configured in the deployment environment." >&2
        exit 1
    fi

    PORT="$(printenv PORT 2>/dev/null || printf '10000')"
    export PORT

    mkdir -p /tmp/client_temp /tmp/fastcgi_temp /tmp/proxy_temp \
        /tmp/scgi_temp /tmp/uwsgi_temp

    php artisan config:cache

    envsubst '$PORT' < /etc/nginx/default.conf.template \
        > /etc/nginx/conf.d/default.conf

    exec "$@"
fi

if [[ ! -f .env ]]; then
    cp .env.example .env
fi

php scripts/ensure-app-key.php
php artisan package:discover --ansi

exec "$@"

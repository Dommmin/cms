#!/bin/sh
set -e

cd /var/www/html

echo "[start] Caching Laravel configuration..."
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

echo "[start] Starting Octane (FrankenPHP)..."
exec php artisan octane:start \
    --server=frankenphp \
    --caddyfile=/etc/caddy/Caddyfile \
    --workers="${OCTANE_WORKERS:-auto}" \
    --max-requests="${OCTANE_MAX_REQUESTS:-100}"

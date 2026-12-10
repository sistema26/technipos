#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Ensure writable temp and Laravel runtime directories exist for UID 1000
mkdir -p \
    /tmp/nginx/client_body \
    /tmp/nginx/proxy \
    /tmp/nginx/fastcgi \
    /tmp/nginx/uwsgi \
    /tmp/nginx/scgi \
    /tmp/php-fpm \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/cache/locks \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

if [ -z "${APP_KEY:-}" ]; then
    echo "[TechNiPos] WARNING: APP_KEY is not set. Configure APP_KEY in Render Environment Variables." >&2
fi

# Render runtime Nginx config with dynamic PORT (default 10000) in writable /tmp
sed "s/listen 7860;/listen ${PORT};/g" /etc/nginx/nginx-hf.conf > /tmp/nginx-runtime.conf

php artisan storage:link || true

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

rm -f /tmp/php-fpm/php-fpm.sock
php-fpm -y /etc/php-fpm-hf.conf -D
exec nginx -e /dev/stderr -c /tmp/nginx-runtime.conf -g "daemon off;"

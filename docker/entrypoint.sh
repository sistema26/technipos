#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8080}"
sed -i "s/listen 8080;/listen ${PORT};/g" /etc/nginx/http.d/default.conf
sed -i "s/listen \[::\]:8080;/listen [::]:${PORT};/g" /etc/nginx/http.d/default.conf

php artisan config:cache
php artisan route:cache
php artisan view:cache

php-fpm -D
exec nginx -g "daemon off;"

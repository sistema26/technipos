# syntax=docker/dockerfile:1.7

# Stage 1: Build frontend assets with Vite (React 19 + Inertia v3 + Tailwind v4)
# Use glibc-based bookworm-slim for TypeScript 7 / Vite 8 / Tailwind v4 native binaries
FROM node:22-bookworm-slim AS frontend-builder
WORKDIR /app

COPY package.json package-lock.json* ./
RUN npm ci

COPY resources ./resources
COPY public ./public
COPY vite.config.ts tsconfig.json ./
RUN npm run build

# Stage 2: Install PHP production dependencies
FROM composer:2 AS vendor-builder
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

COPY app ./app
COPY database ./database
RUN composer dump-autoload --no-dev --optimize --no-scripts

# Stage 3: Non-root (UID 1000) production runtime for Render / Docker (dynamic $PORT, default 10000)
FROM php:8.3-fpm-alpine AS runtime

RUN apk add --no-cache \
    nginx \
    bash \
    curl \
    libpq \
    sqlite-libs \
    libzip \
    icu-libs \
    libpng \
    libjpeg-turbo \
    freetype \
    oniguruma \
    libxml2 \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        linux-headers \
        postgresql-dev \
        sqlite-dev \
        libzip-dev \
        icu-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        oniguruma-dev \
        libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pdo_sqlite \
        bcmath \
        mbstring \
        xml \
        zip \
        intl \
        gd \
        opcache \
    && apk del --no-network .build-deps \
    && rm -rf /var/cache/apk/*

# Production PHP & OPcache configuration (tuned for 512MB / 0.1 vCPU container)
RUN { \
        echo 'expose_php = Off'; \
        echo 'memory_limit = 192M'; \
        echo 'upload_max_filesize = 16M'; \
        echo 'post_max_size = 16M'; \
        echo 'max_execution_time = 60'; \
        echo 'realpath_cache_size = 4096K'; \
        echo 'realpath_cache_ttl = 600'; \
        echo 'opcache.enable = 1'; \
        echo 'opcache.memory_consumption = 96'; \
        echo 'opcache.interned_strings_buffer = 16'; \
        echo 'opcache.max_accelerated_files = 20000'; \
        echo 'opcache.validate_timestamps = 0'; \
        echo 'opcache.enable_file_override = 1'; \
        echo 'opcache.save_comments = 1'; \
    } > /usr/local/etc/php/conf.d/zz-technipos.ini

# Create non-root UID 1000 user required by Hugging Face Spaces
RUN addgroup -g 1000 -S appuser \
    && adduser -u 1000 -S -D -G appuser -h /home/appuser -s /bin/bash appuser \
    && mkdir -p \
        /home/appuser \
        /var/www/html \
        /tmp/nginx/client_body \
        /tmp/nginx/proxy \
        /tmp/nginx/fastcgi \
        /tmp/nginx/uwsgi \
        /tmp/nginx/scgi \
        /tmp/php-fpm \
        /var/log/nginx \
        /var/lib/nginx

WORKDIR /var/www/html

COPY --chown=1000:1000 . .
COPY --from=vendor-builder --chown=1000:1000 /app/vendor ./vendor
COPY --from=frontend-builder --chown=1000:1000 /app/public/build ./public/build

COPY docker/nginx-hf.conf /etc/nginx/nginx-hf.conf
COPY docker/php-fpm-hf.conf /etc/php-fpm-hf.conf
COPY docker/entrypoint-hf.sh /usr/local/bin/entrypoint-hf.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint-hf.sh /etc/nginx/nginx-hf.conf /etc/php-fpm-hf.conf \
    && chmod 755 /usr/local/bin/entrypoint-hf.sh \
    && rm -f bootstrap/cache/*.php public/hot public/storage \
    && mkdir -p \
        storage/app/public \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/cache/data \
        storage/framework/cache/locks \
        storage/logs \
        bootstrap/cache \
    && chown -R 1000:1000 \
        /var/www/html \
        /tmp/nginx \
        /tmp/php-fpm \
        /var/log/nginx \
        /var/lib/nginx \
        /home/appuser

USER 1000

# Discover only production service providers as UID 1000
RUN php artisan package:discover --ansi

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    BCRYPT_ROUNDS=10 \
    PERMISSION_CACHE_STORE=file \
    PORT=10000 \
    HOME=/home/appuser

EXPOSE 10000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD curl -fsS "http://127.0.0.1:${PORT:-10000}/api/health" || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint-hf.sh"]

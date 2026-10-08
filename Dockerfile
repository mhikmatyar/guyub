# syntax=docker/dockerfile:1

# ---- base: FrankenPHP + ekstensi PHP ----------------------------------------
FROM dunglas/frankenphp:1-php8.4 AS base

RUN install-php-extensions pdo_mysql gd intl zip opcache pcntl

# mysqldump untuk backup harian (spatie/laravel-backup); dipakai container app dan scheduler.
RUN apt-get update \
    && apt-get install -y --no-install-recommends default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    OCTANE_SERVER=frankenphp

WORKDIR /app

# ---- dev: kode di-mount dari host (docker-compose.dev.yml) -------------------
FROM base AS dev

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

EXPOSE 8000

# Worker tetap + polling reload (lihat docker/dev-octane.sh).
CMD ["sh", "docker/dev-octane.sh"]

# ---- vendor: dependensi PHP tanpa paket dev ----------------------------------
FROM base AS vendor

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

# ---- assets: build frontend ---------------------------------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---- production ---------------------------------------------------------------
FROM base AS production

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up || exit 1

CMD ["php", "artisan", "octane:start", "--server=frankenphp", "--host=0.0.0.0", "--port=8000"]

# Images de recette et de production, construites depuis la racine du dépôt par
# deploy/docker-compose.yml. Deux cibles partagent la même construction de la SPA :
#   app  PHP-FPM + Laravel (API, file, planificateur) + index.html de la SPA (balises des pages)
#   web  nginx : fichiers de la SPA, photos, relais vers PHP-FPM

# --- SPA React (Vite) ---
FROM node:24-bookworm-slim AS frontend
WORKDIR /app
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
# Clé publique Cloudflare Turnstile, inscrite dans le bundle au build.
ARG VITE_TURNSTILE_SITE_KEY=""
ENV VITE_TURNSTILE_SITE_KEY=${VITE_TURNSTILE_SITE_KEY}
RUN npm run build

# --- Dépendances Composer (sans celles de développement) ---
FROM composer:2 AS vendor
WORKDIR /app
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY backend/ ./
RUN composer dump-autoload --optimize --no-dev --no-scripts

# --- PHP-FPM ---
FROM php:8.4-fpm-bookworm AS app

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev libicu-dev libzip-dev libpng-dev libjpeg-dev libwebp-dev libavif-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql intl zip gd bcmath pcntl exif opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY infra/docker/php/conf.d/uploads.ini "$PHP_INI_DIR/conf.d/uploads.ini"
COPY infra/docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-prod.ini"
COPY infra/docker/prod/entrypoint.sh /usr/local/bin/booking-entrypoint

WORKDIR /var/www/backend
COPY --from=vendor /app ./
# config/booking.php lit index.html dans ../frontend/dist (SPA_INDEX_PATH).
COPY --from=frontend /app/dist /var/www/frontend/dist

# storage/ part vide de l'image : il vit dans un volume (photos, logs, cache des vues),
# initialisé avec ces dossiers au premier démarrage.
RUN rm -rf storage \
    && mkdir -p storage/app/public storage/app/private storage/media-library \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENTRYPOINT ["booking-entrypoint"]
CMD ["php-fpm"]

# --- nginx ---
FROM nginx:1.28-alpine AS web
COPY infra/nginx/booking.conf /etc/nginx/conf.d/default.conf
COPY infra/nginx/security-headers.conf /etc/nginx/snippets/booking-security-headers.conf
COPY --from=frontend /app/dist /var/www/frontend/dist

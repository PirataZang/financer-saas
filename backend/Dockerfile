# syntax=docker/dockerfile:1
#
# Targets:
#   production  (default)  code + vendor --no-dev baked in, FrankenPHP as www-data, read-only friendly.
#   development            code mounted from the host (docker-compose.dev.yml), composer and `artisan serve`.
#
# Pinned: FrankenPHP 1.14 / PHP 8.3.37 (8.3.36 fixed CVE-2026-109618/109619, memory corruption → RCE).
# Bump the tag on each PHP security release and rebuild with `docker compose build --pull backend`.
ARG PHP_IMAGE=dunglas/frankenphp:1.14-php8.3.37-bookworm

# ---------------------------------------------------------------------------------------------
FROM ${PHP_IMAGE} AS base
WORKDIR /var/www/html

# gd: images (logo) in dompdf PDFs · intl: pt_BR formatting · pcntl: queue:work timeouts/signals
RUN install-php-extensions pdo_pgsql redis zip gd intl pcntl opcache

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod 0755 /usr/local/bin/entrypoint.sh

EXPOSE 8000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

# ---------------------------------------------------------------------------------------------
FROM base AS development
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
# --no-reload: otherwise `serve` hides container env vars (docker-compose `environment:`) from the app.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]

# ---------------------------------------------------------------------------------------------
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts \
    && php artisan package:discover --ansi \
    && rm -f bootstrap/cache/config.php bootstrap/cache/routes-*.php bootstrap/cache/events.php

# ---------------------------------------------------------------------------------------------
FROM base AS production
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php-production.ini "$PHP_INI_DIR/conf.d/zz-production.ini"
COPY docker/Caddyfile /etc/frankenphp/Caddyfile

# Code is owned by root (read-only for the app); www-data writes only to storage/ (volume) and /tmp.
COPY --from=vendor /var/www/html /var/www/html
RUN mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/logs \
    && chown -R www-data:www-data storage \
    # Unprivileged: drop the bind-below-1024 capability from the binary (we only listen on 8000).
    && (setcap -r /usr/local/bin/frankenphp || true)

# Config/route/event caches live in /tmp (tmpfs) so the container root can be read-only.
ENV APP_CONFIG_CACHE=/tmp/laravel-config.php \
    APP_ROUTES_CACHE=/tmp/laravel-routes.php \
    APP_EVENTS_CACHE=/tmp/laravel-events.php

USER www-data
HEALTHCHECK --interval=15s --timeout=5s --start-period=90s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8000/up > /dev/null || exit 1
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

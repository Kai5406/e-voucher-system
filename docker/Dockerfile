# syntax=docker/dockerfile:1.7
#
# SAPP II e-Voucher System — Ministry of Agriculture / IFAD.
#
# Two halves in one image: a Laravel API (app.backend) and a React SPA
# (app.frontend). nginx serves the built SPA as static files and hands /api to
# PHP-FPM, so both live behind ONE port on ONE origin — no CORS to configure,
# and the SPA's API base is simply /api.
#
# Unlike a plain web image this one also runs workers. The outbox is the
# delivery guarantee for every SMS and email the platform sends, and it only
# moves when `outbox:process` runs. A container without the scheduler looks
# perfectly healthy while no beneficiary is ever told anything — so supervisor
# runs php-fpm, nginx, a queue worker and the scheduler together.
#
# Build stages: composer vendor -> SPA bundle -> PHP 8.4-FPM + nginx runtime.
# Runtime is PostgreSQL-only (the app uses ilike and jsonb).

############################
# Stage 1 — composer deps  #
############################
FROM composer:2 AS vendor
WORKDIR /app
COPY app.backend/composer.json app.backend/composer.lock ./
RUN composer install \
        --no-dev --no-scripts --no-interaction --no-progress \
        --prefer-dist --ignore-platform-reqs
COPY app.backend/ ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-scripts --no-dev

############################
# Stage 2 — SPA bundle     #
############################
FROM node:22-bookworm-slim AS spa
WORKDIR /app
COPY app.frontend/package.json app.frontend/package-lock.json ./
# devDependencies are needed: `npm run build` is `tsc --noEmit && vite build`.
RUN npm ci
COPY app.frontend/ ./

# The SPA's own fallback is a developer's Herd host, not a relative path, so
# this cannot be left to default the way a single-origin app usually could.
# nginx serves the API on /api of this same origin.
ENV VITE_API_BASE_URL=/api
RUN npm run build

############################
# Stage 3 — runtime        #
############################
FROM php:8.4-fpm-bookworm AS app

# gd     — dompdf renders the four report PDFs
# zip    — composer, and any future archive export
# intl, bcmath — Laravel expectations
# pcntl  — the queue worker needs signals to shut down cleanly
RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx supervisor postgresql-client curl \
        libpq-dev libpng-dev libjpeg-dev libfreetype6-dev libzip-dev libicu-dev libonig-dev \
        git unzip ca-certificates \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql gd zip intl bcmath pcntl opcache \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# The API, with vendor/ already installed.
COPY --from=vendor /app /var/www/html
# The SPA bundle. nginx's document root for everything that is not /api.
COPY --from=spa /app/dist /var/www/spa

# Runtime configuration.
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-evoucher.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/nginx/default.conf /etc/nginx/sites-available/default
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

# COPY --from=vendor carries composer's /app mode (1777: world-writable +
# sticky). With fs.protected_regular=2 (the default on current kernels) even
# root may not open a file in such a directory for writing when someone else
# owns it — which is exactly the bind-mounted .env, so key:generate fails.
RUN chmod +x /usr/local/bin/entrypoint.sh \
    && rm -f /etc/nginx/sites-enabled/default \
    && ln -s /etc/nginx/sites-available/default /etc/nginx/sites-enabled/default \
    && chmod 755 /var/www/html \
    && chown -R www-data:www-data /var/www/html /var/www/spa

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=40s --retries=3 \
    CMD curl -fsS http://127.0.0.1/up > /dev/null || exit 1

ENTRYPOINT ["entrypoint.sh"]
CMD ["supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

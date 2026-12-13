# syntax=docker/dockerfile:1
# Targets: dev (bind-mounted source), production (non-root, opcache, no dev deps), web (nginx + built public/).
ARG PHP_VERSION=8.4

FROM php:${PHP_VERSION}-fpm-alpine AS base
ARG UID=1000
ARG GID=1000
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pdo_sqlite mbstring bcmath intl gd exif zip pcntl opcache redis \
    && apk add --no-cache supervisor tini curl git unzip postgresql-client \
    && addgroup -g ${GID} app && adduser -D -u ${UID} -G app app \
    && mkdir -p /var/www/html /var/log/supervisor /var/run/supervisor && chown -R app:app /var/www/html /var/log/supervisor /var/run/supervisor
WORKDIR /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

FROM base AS vendor
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/root/.composer/cache \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Wayfinder generates route helpers via `php artisan`, so the asset build needs PHP + vendor/ + Node.
FROM base AS assets
RUN apk add --no-cache nodejs npm
COPY --from=vendor /var/www/html/vendor ./vendor
COPY package.json package-lock.json ./
RUN npm ci
COPY . .
ENV APP_DOMAIN=localhost APP_URL=http://localhost DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
RUN cp .env.example .env && composer dump-autoload --no-scripts --no-interaction && php artisan package:discover --ansi && npx vp build && rm -f .env

FROM base AS dev
COPY docker/php/php-dev.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/supervisor /etc/supervisor
USER app
ENTRYPOINT ["/sbin/tini", "--", "entrypoint.sh"]
CMD ["php-fpm"]

# Vite dev server: needs PHP too (Wayfinder shells out to artisan).
FROM base AS vite
RUN apk add --no-cache nodejs npm
USER root

FROM base AS production
COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY --chown=app:app . .
COPY --from=vendor --chown=app:app /var/www/html/vendor ./vendor
COPY --from=assets --chown=app:app /var/www/html/public/build ./public/build
COPY docker/supervisor /etc/supervisor
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts \
    && APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DB_CONNECTION=sqlite DB_DATABASE=:memory: php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/public storage/app/private bootstrap/cache \
    && chown -R app:app storage bootstrap/cache && rm -f /usr/bin/composer
USER app
ENTRYPOINT ["/sbin/tini", "--", "entrypoint.sh"]
CMD ["php-fpm"]
HEALTHCHECK --interval=15s --timeout=3s --retries=5 CMD php -r 'exit(@fsockopen("127.0.0.1",9000)?0:1);'

FROM nginxinc/nginx-unprivileged:alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=production /var/www/html/public /var/www/html/public
EXPOSE 8080

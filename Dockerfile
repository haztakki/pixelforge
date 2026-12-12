# syntax=docker/dockerfile:1

# The app's image for Kamal: PHP-FPM and nginx on port 8080, running
# as www-data. https://serversideup.net/open-source/docker-php/
FROM serversideup/php:8.5-fpm-nginx AS base

# Builds the PHP dependencies and the front end. Vite needs PHP too,
# because Wayfinder runs Artisan to generate the route functions.
FROM base AS build

USER root

COPY --from=node:22-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm

USER www-data

COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY --chown=www-data:www-data package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY --chown=www-data:www-data . .

RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules

FROM base

COPY --chown=www-data:www-data --from=build /var/www/html /var/www/html

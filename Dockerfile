# ==============================================================================
# Multi-Stage Production Dockerfile: Skin-Aware Fashion Assistant
# ==============================================================================

# ------------------------------------------------------------------------------
# Stage 1: Composer Dependencies
# ------------------------------------------------------------------------------
FROM composer:2 AS composer-builder

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --no-autoloader \
    --no-scripts \
    --ignore-platform-reqs

COPY . .

RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

# ------------------------------------------------------------------------------
# Stage 2: Frontend Vite Build
# ------------------------------------------------------------------------------
FROM node:22-alpine AS frontend-builder

WORKDIR /app

COPY package.json package-lock.json* .npmrc ./

RUN npm install --ignore-scripts

COPY resources/ resources/
COPY vite.config.ts tsconfig.json components.json ./
COPY public/ public/

RUN npm run build

# ------------------------------------------------------------------------------
# Stage 3: Production Runtime (PHP 8.4-FPM + Nginx + Supervisor)
# ------------------------------------------------------------------------------
FROM php:8.4-fpm-alpine AS production

# Install system dependencies
RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    netcat-openbsd

# Install PHP extensions using extension installer
COPY --from=ghcr.io/mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    pdo_mysql \
    mbstring \
    exif \
    pcntl \
    bcmath \
    intl \
    zip \
    opcache

WORKDIR /var/www/html

# Copy source code and vendor from composer-builder
COPY --chown=www-data:www-data --from=composer-builder /app /var/www/html

# Copy compiled frontend assets from frontend-builder
COPY --chown=www-data:www-data --from=frontend-builder /app/public/build /var/www/html/public/build

# Copy configurations
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p /var/www/html/storage /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]

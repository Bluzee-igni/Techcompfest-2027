FROM dunglas/frankenphp:1-php8.4 AS builder

RUN install-php-extensions pdo_mysql mbstring exif pcntl bcmath intl zip opcache

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY --from=node:22-bookworm-slim /usr/local/bin /usr/local/bin
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --optimize-autoloader \
    --no-scripts

COPY .npmrc package.json package-lock.json* ./
RUN npm ci

COPY . .

RUN composer dump-autoload --optimize \
    && APP_KEY="base64:builddummykeyforwayfinder00000000000000=" DB_CONNECTION="sqlite" DB_DATABASE=":memory:" php artisan wayfinder:generate --with-form \
    && npm run build

FROM dunglas/frankenphp:1-php8.4 AS production

RUN install-php-extensions pdo_mysql mbstring exif pcntl bcmath intl zip opcache

WORKDIR /app

RUN echo "opcache.enable=1" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.enable_cli=1" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.memory_consumption=128" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.interned_strings_buffer=16" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.max_accelerated_files=10000" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.validate_timestamps=0" >> /usr/local/etc/php/conf.d/opcache.ini \
    && echo "opcache.save_comments=1" >> /usr/local/etc/php/conf.d/opcache.ini

ENV SERVER_NAME=":8080"
ENV CADDY_GLOBAL_OPTIONS="auto_https off"

COPY --chown=www-data:www-data --from=builder /app /app
RUN rm -rf /app/node_modules /app/.env*

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh \
    && mkdir -p /app/storage/framework/cache/data \
                /app/storage/framework/sessions \
                /app/storage/framework/views \
                /app/storage/logs \
                /app/bootstrap/cache \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache \
    && chmod -R 775 /app/storage /app/bootstrap/cache

EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

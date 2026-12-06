FROM dunglas/frankenphp:1-php8.5-alpine

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY . .
RUN composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader

ENV SERVER_NAME=:80 \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    CACHE_STORE=database \
    SESSION_DRIVER=array \
    QUEUE_CONNECTION=sync

VOLUME /app/storage
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s CMD wget -q -O /dev/null http://127.0.0.1/up || exit 1

CMD ["sh", "-c", "touch storage/database.sqlite && php artisan migrate --force && php artisan config:cache && exec frankenphp run --config /etc/frankenphp/Caddyfile"]

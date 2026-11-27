# Stock Audit App (Render). No asset build: public/app.css and public/app.js are plain files.
FROM dunglas/frankenphp:1-php8.4-bookworm
RUN install-php-extensions pdo_sqlite pdo_pgsql intl opcache pcntl
# Render drops capabilities; frankenphp must not need "bind below 1024" (we listen on 10000).
RUN (command -v setcap >/dev/null || (apt-get update && apt-get install -y --no-install-recommends libcap2-bin && rm -rf /var/lib/apt/lists/*)) \
    && setcap -r /usr/local/bin/frankenphp \
    && ! getcap /usr/local/bin/frankenphp | grep -q cap_
RUN printf '%s\n' 'opcache.enable=1' 'opcache.validate_timestamps=0' 'opcache.memory_consumption=96' 'memory_limit=256M' \
    > "$PHP_INI_DIR/conf.d/zz-audit.ini"
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
ENV APP_ENV=production APP_DEBUG=false SESSION_DRIVER=database SESSION_ENCRYPT=true SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database QUEUE_CONNECTION=sync LOG_CHANNEL=stderr TRUSTED_PROXIES=* PORT=10000
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && chmod +x deploy/start.sh
EXPOSE 10000
CMD ["/app/deploy/start.sh"]

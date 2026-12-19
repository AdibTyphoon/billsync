FROM php:8.2-apache AS php-base
WORKDIR /var/www/html

# The official image already includes mbstring, OpenSSL, cURL and OPcache.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends ca-certificates libicu-dev libzip-dev; \
    docker-php-ext-install -j2 pdo_mysql bcmath zip intl pcntl; \
    apt-mark manual $(dpkg-query -W -f='${Package}\n' | grep -E '^lib(icu|zip)[0-9]'); \
    apt-get purge -y --auto-remove libicu-dev libzip-dev; \
    rm -rf /var/lib/apt/lists/*; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    php -r 'foreach (["pdo_mysql","mbstring","openssl","curl","bcmath","zip","intl","pcntl","Zend OPcache"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: $ext\n"); exit(1); } }'

FROM php-base AS application
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .
RUN mkdir -p bootstrap/cache storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && composer check-platform-reqs --no-dev

FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
# Tailwind also scans Laravel's pagination views.
COPY --from=application /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views/ ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views/
RUN npm run build && test -s public/build/manifest.json

FROM php-base AS production
COPY --from=application /var/www/html/ ./
COPY --from=assets /app/public/build/ ./public/build/
COPY docker/start.sh /usr/local/bin/start.sh
RUN a2enmod rewrite headers \
    && printf '%s\n' '<VirtualHost *:${PORT}>' \
        'DocumentRoot /var/www/html/public' \
        '<Directory /var/www/html/public>' \
        'Options -Indexes +FollowSymLinks' 'AllowOverride All' 'Require all granted' \
        '</Directory>' \
        'ErrorLog /proc/self/fd/2' 'CustomLog /proc/self/fd/1 combined' \
        '</VirtualHost>' > /etc/apache2/sites-available/000-default.conf \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache \
    && chmod +x /usr/local/bin/start.sh

EXPOSE 8080
CMD ["/usr/local/bin/start.sh"]

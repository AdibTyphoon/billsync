#!/bin/sh
set -eu
cd /var/www/html

# Apache expands the exported PORT in the VirtualHost at startup.
export PORT="${PORT:-8080}"
case "$PORT" in
    *[!0-9]*|0*|??????*) echo 'Invalid PORT' >&2; exit 1 ;;
esac
if [ "$PORT" -gt 65535 ]; then
    echo 'Invalid PORT' >&2
    exit 1
fi
printf 'Listen %s\n' "$PORT" > /etc/apache2/ports.conf
apache2ctl configtest

# Recreate runtime paths if a volume was mounted over storage.
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ ! -e public/storage ] && [ ! -L public/storage ]; then
    php artisan storage:link
fi

# These caches are local to this container. Leave the shared application cache
# untouched and run migrations separately as the web service's pre-deploy step.
umask 027
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data bootstrap/cache storage/framework/views

exec apache2-foreground

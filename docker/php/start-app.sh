#!/bin/bash
set -e
# Setup the environment file if it doesn't exist
if [ ! -f ".env" ] ||  ! grep -q . ".env" ; then
    cp .env.example .env
    php artisan key:generate --force
fi

# Debugging
printenv

# Ensure storage exists
mkdir -p storage/framework/sessions \
    && mkdir -p storage/framework/views \
    && mkdir -p storage/framework/testing \
    && mkdir -p storage/logs \
    && mkdir -p storage/app/public \
    && chmod -R 777 storage

# Setup storage and clear caches
php artisan storage:link
php artisan config:clear

# Wait for the database to be available
while ! nc -z ${DB_HOST:-database} ${DB_PORT:-3306}; do
  >&2 echo "Database unavailable - sleeping"
  sleep 1
done

# Run migrations and seed the database if required
php artisan buddy:init-db

# Clear caches after migrations have created the database cache tables.
if ! php artisan optimize:clear; then
    echo "Warning: optimize:clear failed; continuing startup. Check the cache backend and clear optimized caches manually." >&2
fi

# Cache it all
if ! php artisan cache:clear; then
    echo "Warning: cache:clear failed; continuing startup. Check the cache backend and clear the application cache manually." >&2
fi
php artisan optimize
php artisan icons:cache
php artisan config:cache
php artisan route:cache
php artisan event:cache
if ! php artisan buddy:regenerate-price-cache; then
    echo "Warning: product price-cache rebuild failed; continuing startup. Restore cache writes and run 'php artisan buddy:regenerate-price-cache' manually." >&2
fi

# Install xdebug if running in Lando environment
if [ ! -z "${LANDO_INFO}" ]; then
    pecl install xdebug && docker-php-ext-enable xdebug
fi

# Start supervisor that handles cron and apache
supervisord -c /etc/supervisor/conf.d/supervisord.conf

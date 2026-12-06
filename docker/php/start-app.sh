#!/bin/bash

# Setup the environment file if it doesn't exist and APP_KEY is not set.
# In case APP_KEY is set, don't create a new .env file and use APP_KEY instead.
if [ -z "${APP_KEY}" ] && { [ ! -f ".env" ] || ! grep -q . ".env"; }; then
    if ! cp .env.example .env; then
        >&2 echo "ERROR: Failed to create .env file, try setting APP_KEY in the environment variables."
        exit 1
    fi
    php artisan key:generate --force
fi

# Debugging
printenv

# Ensure storage exists
mkdir -p storage/framework/sessions \
    && mkdir -p storage/framework/views \
    && mkdir -p storage/framework/testing \
    && mkdir -p storage/logs \
    && mkdir -p storage/app/public
    
# When running as root, make storage writable for everyone.
# When running as non-root (e.g. Kubernetes with runAsNonRoot), the image
# already makes www-data the owner of "storage", and non-root users cannot
# change the permissions of files they don't own, so skip this step.
if [ "$(id -u)" = "0" ]; then
    chmod -R 777 storage
fi

# Setup storage and clear caches. The public/storage link is created in the
# image, so this is a no-op unless public/ was replaced.
if [ ! -e public/storage ]; then
    php artisan storage:link
fi
php artisan config:clear

# Wait for the database to be available
while ! nc -z ${DB_HOST:-database} ${DB_PORT:-3306}; do
  >&2 echo "Database unavailable - sleeping"
  sleep 1
done

# Optimize clear once DB ready
php artisan optimize:clear

# Run migrations and seed the database if required
php artisan buddy:init-db

# Cache it all
php artisan cache:clear
php artisan optimize
php artisan icons:cache
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan buddy:regenerate-price-cache

# Install xdebug if running in Lando environment
if [ ! -z "${LANDO_INFO}" ]; then
    pecl install xdebug && docker-php-ext-enable xdebug
fi

# Start supervisor that handles the scheduler, queue worker and apache.
# When running as root, supervisord starts cron, which needs root.
# When running as non-root, it uses supervisord-rootless.conf, which runs
# `php artisan schedule:work` instead of cron.
if [ "$(id -u)" = "0" ]; then
    exec supervisord -c /etc/supervisor/conf.d/supervisord.conf
else
    exec supervisord -c /etc/supervisor/supervisord-rootless.conf
fi

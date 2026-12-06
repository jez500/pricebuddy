ARG PHP_VERSION=8.4

# Build vendor, required for build frontend
FROM jez500/pricebuddy-tests-${PHP_VERSION}:latest AS builder

COPY ../.. /app

RUN mkdir -p storage/framework/sessions \
    && mkdir -p storage/framework/views \
    && mkdir -p storage/framework/testing \
    && mkdir -p storage/logs \
    && mkdir -p storage/app/public

RUN composer install --no-dev

RUN npm install && \
    npm run build && \
    cd docs && \
    npm install && \
    npm run docs:build

FROM jez500/pricebuddy-base-${PHP_VERSION}:latest

# Refuse to publish on a stale base image. PHP below 8.4.28 is vulnerable to
# the 19 November 2026 security release CVEs, and PHP below 8.4.27 is also
# vulnerable to PHP2Shell. Rebuild the base image first.
ARG MIN_PHP_VERSION=8.4.28
RUN php -r 'if (version_compare(PHP_VERSION, $argv[1], "<")) { fwrite(STDERR, "PHP ".PHP_VERSION." is below ".$argv[1].". Rebuild the base image.\n"); exit(1); }' "${MIN_PHP_VERSION}"

ARG APP_VERSION=development
ENV APP_VERSION=${APP_VERSION}

COPY ../.. /app
COPY --from=builder /app/vendor /app/vendor
COPY --from=builder /app/public/build /app/public/build
COPY --from=builder /app/docs/docs/.vuepress/dist /app/public/docs

# Upgrade inherited OS packages on every published build so each release ships
# current Debian security point-releases, independent of when the base image
# was last rebuilt (mitigates CVEs reported against the published image).
RUN apt-get update && apt-get upgrade -y \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY ../../docker/php/php.ini /usr/local/etc/php/conf.d/zzz-php-overrides.ini
COPY ../../docker/php/schedule-cron /etc/cron.d/schedule-cron
COPY ../../docker/php/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY ../../docker/php/supervisord-rootless.conf /etc/supervisor/supervisord-rootless.conf
COPY ../../docker/php/start-app.sh /start-app.sh
COPY ../../docker/php/start-cron.sh /start-cron.sh

RUN rm -rf /var/www/html \
    && ln -s /app/public /var/www/html \
    && a2enmod rewrite \
    && chmod 0644 /etc/cron.d/schedule-cron \
    && chmod +x /start-app.sh \
    && chmod +x /start-cron.sh \
    && touch /var/log/cron.log \
    && mkdir -p storage/framework/sessions \
    && mkdir -p storage/framework/views \
    && mkdir -p storage/framework/testing \
    && mkdir -p storage/logs \
    && mkdir -p storage/app/public

RUN composer install --no-dev

# Let the user change Apache's port, so it can run as non-root. Ports below
# 1024 normally need root. Listens on 80 by default.
ENV APACHE_PORT=80
RUN sed -i 's/^Listen 80$/Listen ${APACHE_PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${APACHE_PORT}>/' /etc/apache2/sites-available/000-default.conf \
    && ln -sfn /app/storage/app/public /app/public/storage \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache \
    && chmod -R g+rwX /app/storage /app/bootstrap/cache

CMD ["/start-app.sh"]

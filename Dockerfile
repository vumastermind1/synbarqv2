# syntax=docker/dockerfile:1
# Synbarq site + contact API: nginx serving the static pages, PHP-FPM running api/ and admin/.
FROM php:8.5-fpm-alpine

RUN apk add --no-cache nginx wget \
    && docker-php-ext-install pdo_mysql opcache

WORKDIR /var/www/html

COPY nginx/default.conf /etc/nginx/http.d/default.conf
COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY . /var/www/html

RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p /run/nginx /var/log/nginx \
    && chown -R www-data:www-data /var/www/html

ENV RUN_MIGRATIONS=1 \
    DB_HOST=db \
    DB_PORT=3306 \
    DB_NAME=synbarq \
    DB_USER=synbarq \
    DB_PASSWORD=change-me \
    COOKIE_SECURE=auto

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=3s --start-period=20s --retries=3 \
  CMD wget -qO- http://127.0.0.1:8080/ >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]

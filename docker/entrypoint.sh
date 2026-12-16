#!/bin/sh
# Starts nginx + php-fpm, applying pending migrations first.
set -eu

if [ "${RUN_MIGRATIONS:-1}" = "1" ]; then
    tries=0
    until php /var/www/html/scripts/migrate.php; do
        tries=$((tries + 1))
        if [ "$tries" -ge 30 ]; then
            echo "database not reachable after 30 attempts" >&2
            exit 1
        fi
        echo "waiting for database (${tries}/30)" >&2
        sleep 2
    done
fi

php-fpm -D
exec nginx -g "daemon off;"

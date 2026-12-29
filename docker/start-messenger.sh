#!/bin/bash
set -e

until php /var/www/bin/console dbal:run-sql "SELECT 1" >/dev/null 2>&1; do
    echo "⏳ Attente DB..."
    sleep 2
done

exec /usr/bin/supervisord -n -c /etc/supervisor/rita-supervisord.conf

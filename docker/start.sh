#!/bin/sh
set -e

# Refuse to start a public site on the default admin password.
: "${ADMIN_PASSWORD:?Set the ADMIN_PASSWORD environment variable}"

# Laravel wants a "base64:" key; hosts that generate secrets omit the prefix.
case "$APP_KEY" in
    base64:*) ;;
    "") APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" ;;
    *) APP_KEY="base64:$APP_KEY" ;;
esac
export APP_KEY
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-http://localhost}}"

# Demo database: rebuilt whenever the container starts from scratch.
touch database/database.sqlite
php artisan migrate --force
php artisan db:seed --force
chown -R www-data:www-data storage bootstrap/cache database

sed -i "s/^Listen 80$/Listen ${PORT:-80}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT:-80}>/" /etc/apache2/sites-available/000-default.conf

exec apache2-foreground

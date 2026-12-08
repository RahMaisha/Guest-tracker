#!/bin/sh
set -e

# Refuse to start a public site on the default admin password.
: "${ADMIN_PASSWORD:?Set the ADMIN_PASSWORD environment variable}"

# Without an APP_KEY from the host, use the one generated when the image was built,
# so every instance of a deployment can read the same cookies.
export APP_KEY="${APP_KEY:-$(cat /etc/app_key)}"
if [ -n "$VERCEL_PROJECT_PRODUCTION_URL" ]; then
    export APP_URL="${APP_URL:-https://$VERCEL_PROJECT_PRODUCTION_URL}"
fi

# Demo database: rebuilt whenever the container starts from scratch.
touch database/database.sqlite
php artisan migrate --force
php artisan db:seed --force
chown -R www-data:www-data storage bootstrap/cache database

sed -i "s/^Listen 80$/Listen ${PORT:-80}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT:-80}>/" /etc/apache2/sites-available/000-default.conf

exec apache2-foreground

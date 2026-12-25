#!/bin/sh
# Arranque de los contenedores. Las migraciones las corre desplegar.sh.
set -e
cd /app
mkdir -p storage/logs storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views
php artisan config:cache
php artisan view:cache
exec "$@"

# Imagen de producción: el código va dentro (no se monta la carpeta).
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_pgsql pgsql bcmath zip intl opcache pcntl gd
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY despliegue/php.ini /usr/local/etc/php/conf.d/99-produccion.ini
RUN mkdir -p bootstrap/cache storage/logs storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views \
 && composer dump-autoload --optimize --no-dev \
 && php artisan storage:link \
 && chmod +x despliegue/*.sh \
 && mkdir -p /data /config \
 && chown -R www-data:www-data storage bootstrap/cache /data /config

# Sin permisos de administrador: el código queda de solo lectura para la aplicación.
USER www-data

ENTRYPOINT ["/app/despliegue/entrada.sh"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]

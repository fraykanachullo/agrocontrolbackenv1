#!/bin/bash
# Publica la versión que hay en la carpeta. Antes guarda un respaldo.
set -euo pipefail
cd "$(dirname "$0")"

if [ -n "$(docker compose ps -q --status running pgsql)" ]; then
  ./respaldar.sh
fi

docker compose build api
docker compose up -d pgsql
# Los volúmenes creados por versiones anteriores eran de root; la aplicación ya no lo es.
docker compose run --rm --no-deps --user root --entrypoint chown api -R www-data:www-data /app/storage /data /config
docker compose run --rm api php artisan migrate --force
docker compose run --rm api php artisan db:seed --class=PlanSeeder --force
docker compose up -d
docker image prune -f >/dev/null

URL="https://$(grep ^DOMINIO= .env | cut -d= -f2)/up"
echo "Esperando a $URL ..."
for _ in $(seq 1 45); do
  if curl -fsS -o /dev/null "$URL" 2>/dev/null; then echo "Listo."; exit 0; fi
  sleep 2
done
echo "No respondió. Revisa el dominio, los puertos 80/443 y: docker compose logs api" >&2
exit 1

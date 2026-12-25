#!/bin/bash
# Reemplaza la base (y los archivos, si se da el segundo) por un respaldo.
#   ./restaurar.sh bd_20261202_050000.dump [archivos_20261202_050000.tar.gz]
set -euo pipefail
cd "$(dirname "$0")"
leer() { grep "^$1=" .env | head -1 | cut -d= -f2-; }
[ -f "${1:-}" ] || { echo "Uso: $0 bd_FECHA.dump [archivos_FECHA.tar.gz]" >&2; exit 1; }

echo "Se REEMPLAZARÁ la base actual por $1."
read -rp "Escribe RESTAURAR para seguir: " ok
[ "$ok" = "RESTAURAR" ] || exit 1

./respaldar.sh   # por si acaso, lo que hay ahora
docker compose stop api tareas
docker compose exec -T pgsql pg_restore -U "$(leer DB_USERNAME)" -d "$(leer DB_DATABASE)" --clean --if-exists --no-owner --single-transaction < "$1"
if [ -f "${2:-}" ]; then
  docker compose run --rm -T --no-deps --entrypoint tar api -xzf - -C /app/storage < "$2"
fi
docker compose up -d
echo "Restaurado."

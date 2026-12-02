#!/bin/bash
# Respaldo completo: base de datos y archivos (respaldos de teléfonos, fotos,
# comprobantes). Lo sube a S3 y comprueba que el volcado se pueda leer.
set -euo pipefail
cd "$(dirname "$0")"
leer() { grep "^$1=" .env | head -1 | cut -d= -f2-; }

BUCKET="$(leer BUCKET_RESPALDOS)"
USUARIO="$(leer DB_USERNAME)"
BASE="$(leer DB_DATABASE)"
FECHA="$(date -u +%Y%m%d_%H%M%S)"
DESTINO="${DESTINO:-/var/respaldos/agrocontrol}"
umask 077
mkdir -p "$DESTINO"

BD="$DESTINO/bd_$FECHA.dump"
ARCHIVOS="$DESTINO/archivos_$FECHA.tar.gz"

docker compose exec -T pgsql pg_dump -U "$USUARIO" -Fc "$BASE" > "$BD.parcial"
docker compose exec -T pgsql pg_restore --list < "$BD.parcial" | grep -q "TABLE DATA public users"
mv "$BD.parcial" "$BD"

docker compose run --rm -T --no-deps --entrypoint tar api -czf - -C /app/storage app > "$ARCHIVOS.parcial"
tar -tzf "$ARCHIVOS.parcial" >/dev/null
mv "$ARCHIVOS.parcial" "$ARCHIVOS"

if [ -n "$BUCKET" ]; then
  aws s3 cp --only-show-errors "$BD" "s3://$BUCKET/bd/"
  aws s3 cp --only-show-errors "$ARCHIVOS" "s3://$BUCKET/archivos/"
else
  echo "AVISO: sin BUCKET_RESPALDOS el respaldo queda solo en este servidor." >&2
fi

# En el servidor quedan 3 días; en S3 decide la regla de ciclo de vida.
find "$DESTINO" -type f -mtime +3 -delete
echo "Respaldo $FECHA listo: $(du -h "$BD" | cut -f1) base, $(du -h "$ARCHIVOS" | cut -f1) archivos."

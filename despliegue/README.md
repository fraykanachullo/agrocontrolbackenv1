# Publicar AgroControl en AWS EC2

Todo corre en Docker dentro de un solo servidor: API + panel (`api`), tareas diarias (`tareas`) y PostgreSQL (`pgsql`). El HTTPS se obtiene y renueva solo.

> **Publicado en EC2 el 24-dic-2026.** Probados en el servidor: certificado HTTPS, respaldo a S3 y restauración en una base aparte. Desde el 28-dic la aplicación corre como `www-data`, sin permisos de administrador. Falta probar el correo.

## 1. En AWS (una vez)

1. **EC2:** Ubuntu 24.04 o 26.04, el tipo que tu cuenta marque como gratuito (al menos 1 GB de RAM), disco de **20 GB** gp3 (los 8 GB que vienen por defecto no alcanzan). Revisa en *Billing* los límites y la fecha en que vence tu periodo gratuito, y crea una alerta de presupuesto.
2. **Grupo de seguridad:** puertos 80 y 443 para todos; puerto 22 **solo para tu IP**. Nada más.
3. **IP elástica** asociada a la instancia.
4. **Dominio:** un registro A (`api.tu-dominio.com`) que apunte a esa IP. Para el piloto sirve un nombre gratuito de duckdns.org. Sin dominio no hay HTTPS, y la app publicada solo habla por HTTPS.
5. **S3:** un bucket privado (bloquear todo acceso público, versionado activado) con una regla de ciclo de vida que borre a los 90 días. Crea un rol de IAM con `s3:PutObject` y `s3:GetObject` sobre ese bucket y asígnalo a la instancia: así no hay claves guardadas en el servidor.
6. **Activa MFA** en tu cuenta de AWS.

## 2. En el servidor (una vez)

```bash
git clone -b RAMA https://github.com/fraykanachullo/agrocontrolbackenv1.git agrocontrol
cd agrocontrol/despliegue
sudo bash preparar-servidor.sh
cp env.ejemplo .env && chmod 600 .env && nano .env
sudo docker compose build api
sudo docker run --rm --entrypoint php agrocontrol-api artisan key:generate --show   # copiar en APP_KEY
sudo ./desplegar.sh
sudo docker compose exec api php artisan admin:crear tu@correo.com
```

Guarda una copia de `.env` en un lugar seguro fuera del servidor.

Comprueba: `https://api.tu-dominio.com/up` responde, entras a `/admin`, y `sudo ./respaldar.sh` deja archivos en S3.

## 3. Actualizar

```bash
cd agrocontrol && git pull && sudo despliegue/desplegar.sh
```

Antes de cada actualización se hace un respaldo. Si algo sale mal: `git checkout COMMIT_ANTERIOR`, `sudo despliegue/desplegar.sh` y, solo si una migración dañó datos, `sudo despliegue/restaurar.sh`.

## 4. Respaldos

| Qué | Cuándo | Dónde |
|---|---|---|
| Base de datos y archivos del servidor | Cada 6 horas y antes de actualizar | Servidor (3 días) y S3 (90 días) |
| Teléfono completo (hojas y fotos incluidas) | Una vez al día con Wi-Fi | API (5 copias por cliente) y, con lo anterior, S3 |

Restaurar: bajar los archivos con `aws s3 cp` y `sudo ./restaurar.sh bd_….dump archivos_….tar.gz`. **Haz una restauración de prueba antes de invitar clientes y una vez al mes.**

Revisa `/var/log/agrocontrol-respaldo.log` y pon un monitor gratuito (por ejemplo UptimeRobot) sobre `/up`.

## 5. Ingreso con Google

En Google Cloud Console → *Credenciales* crea dos clientes OAuth en el mismo proyecto:

1. **Aplicación web:** su ID va en `GOOGLE_CLIENT_ID` del `.env` y al compilar la app.
2. **Android:** paquete `com.agrocontrol.agrofronten` y el SHA-1 de la llave de firma (`keytool -list -v -keystore upload-keystore.jks`). Si publicas en Play, agrega también el SHA-1 de *Firma de apps de Play*.

## 6. Compilar la app

```bash
flutter build apk --release --dart-define=ENV=production \
  --dart-define=API_BASE_URL=https://api.tu-dominio.com/api \
  --dart-define=GOOGLE_CLIENT_ID=ID_WEB.apps.googleusercontent.com
```

`ENV=production` es necesario: sin él, la app escribe en el registro del teléfono los datos que envía, contraseñas incluidas. Sube el `+N` de `version` en `pubspec.yaml` en cada entrega y firma siempre con la misma llave, o los teléfonos no podrán actualizar.

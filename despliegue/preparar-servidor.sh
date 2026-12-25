#!/bin/bash
# Una sola vez, en un EC2 nuevo con Ubuntu 24.04 o 26.04:  sudo ./preparar-servidor.sh
set -euo pipefail

apt-get update && apt-get -y upgrade
apt-get -y install docker.io docker-compose-v2 docker-buildx unzip curl unattended-upgrades

# AWS CLI oficial (Ubuntu 24.04 no trae el paquete).
if ! command -v aws >/dev/null; then
  curl -fsSL "https://awscli.amazonaws.com/awscli-exe-linux-$(uname -m).zip" -o /tmp/awscli.zip
  unzip -q /tmp/awscli.zip -d /tmp && /tmp/aws/install && rm -rf /tmp/aws /tmp/awscli.zip
fi

# La instancia gratuita tiene poca memoria: 2 GB de intercambio.
if [ ! -f /swapfile ]; then
  fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile && swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

systemctl enable --now docker unattended-upgrades

# Respaldo cada 6 horas.
CARPETA="$(cd "$(dirname "$0")" && pwd)"
chmod +x "$CARPETA"/*.sh
echo "15 */6 * * * root $CARPETA/respaldar.sh >> /var/log/agrocontrol-respaldo.log 2>&1" > /etc/cron.d/agrocontrol-respaldo
echo "Servidor listo."

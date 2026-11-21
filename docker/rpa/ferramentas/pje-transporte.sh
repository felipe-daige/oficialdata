#!/usr/bin/env bash
# Instala a ponte PJe (TRF3) no container EXISTENTE. Não reinicia nem recria o RPA.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
if docker exec "$container" pgrep -f '^node /app/ferramentas/pje-transporte-atendente.mjs --executar$' >/dev/null; then
  echo 'Atendente PJe já está ativo.'
  exit 0
fi
docker exec -u root "$container" mkdir -p /app/ferramentas
docker cp "$raiz_projeto/docker/rpa/src/navegador-honesto.js" "$container:/app/src/navegador-honesto.js"
docker cp "$raiz_projeto/docker/rpa/ferramentas/pje-transporte-atendente.mjs" "$container:/app/ferramentas/pje-transporte-atendente.mjs"
docker exec -d -u www-data "$container" sh -c 'node /app/ferramentas/pje-transporte-atendente.mjs --executar >/tmp/pje-transporte.log 2>&1'
echo 'Atendente PJe iniciado; verificar batimento em rpa/pje-transporte/status.json no disco local.'

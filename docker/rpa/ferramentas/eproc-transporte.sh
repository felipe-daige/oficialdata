#!/usr/bin/env bash
# Instala a ponte no container EXISTENTE. Não reinicia nem recria o RPA.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
if docker exec "$container" pgrep -f '^node /app/ferramentas/eproc-transporte-atendente.mjs --executar$' >/dev/null; then
  echo 'Atendente eproc já está ativo.'
  exit 0
fi
docker exec -u root "$container" mkdir -p /app/ferramentas
docker cp "$raiz_projeto/docker/rpa/src/navegador-honesto.js" "$container:/app/src/navegador-honesto.js"
docker cp "$raiz_projeto/docker/rpa/ferramentas/eproc-transporte-atendente.mjs" "$container:/app/ferramentas/eproc-transporte-atendente.mjs"
docker exec -d -u www-data "$container" sh -c 'node /app/ferramentas/eproc-transporte-atendente.mjs --executar >/tmp/eproc-transporte.log 2>&1'
echo 'Atendente eproc iniciado; verificar batimento em rpa/eproc-transporte/status.json no disco local.'

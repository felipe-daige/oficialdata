#!/usr/bin/env bash
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
if docker exec "$container" pgrep -f '^node /app/tjto-atendente.mjs --executar$' >/dev/null; then
  echo 'Atendente TJTO já está ativo.'
  exit 0
fi
docker cp "$raiz_projeto/docker/rpa/ferramentas/tjto-atendente.mjs" "$container:/app/tjto-atendente.mjs"
docker exec -d -u www-data "$container" sh -c 'node /app/tjto-atendente.mjs --executar >/tmp/tjto-atendente.log 2>&1'
echo 'TJTO iniciado na sessão existente; verificar rpa/tjto/status.json.'

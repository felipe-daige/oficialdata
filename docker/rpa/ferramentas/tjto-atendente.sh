#!/usr/bin/env bash
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
if docker exec "$container" pgrep -f '^node /app/tjto-atendente.mjs --executar$' >/dev/null; then
  echo 'Atendente TJTO já está ativo.'
  exit 0
fi
# 🔴 Desde o porte de 04/11/2026 o atendente conecta pelo CDP consentido, então as dependências
# precisam estar ao lado dele em /app: sem elas o processo morre em ERR_MODULE_NOT_FOUND e o
# religador fica subindo um atendente que sai na hora. `cdp-cru` importa `cdp-browser-ws`.
for arquivo in tjto-atendente.mjs cdp-cru.mjs cdp-browser-ws.mjs cdp-espera.mjs; do
  docker cp "$raiz_projeto/docker/rpa/ferramentas/$arquivo" "$container:/app/$arquivo"
done
docker exec -d -u www-data "$container" sh -c 'node /app/tjto-atendente.mjs --executar >/tmp/tjto-atendente.log 2>&1'
echo 'TJTO iniciado na sessão existente; verificar rpa/tjto/status.json.'

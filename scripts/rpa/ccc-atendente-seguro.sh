#!/bin/bash
# Consumidor legado: só iniciar depois da adoção explícita do perfil persistente.
set -euo pipefail
repo="$(cd "$(dirname "$0")/../.." && pwd)"
container=oficialdata-rpa-1
# Cutover explícito: jamais recriar consumidor legado após adoção da fila isolada.
if docker exec "$container" test -f /estado/infra-sessoes/ccc-central-adotado; then
  if [ "$(docker inspect --format '{{.State.Running}}' rpa-ccc-atendente-central 2>/dev/null || true)" = true ]; then
    echo 'Atendente central existente preservado.'; exit 0
  fi
  echo 'CCC central requer retomada coordenada do consentimento; legado não será iniciado.' >&2
  exit 1
fi
docker exec "$container" test -f /estado/infra-sessoes/govbr-adotado || exit 0
if docker exec "$container" pgrep -f '^node /estado/ccc-atendente/atendente.mjs --atender ' >/dev/null; then
  echo 'Atendente CCC existente preservado.'; exit 0
fi
porta=$(docker exec "$container" head -1 /estado/chromes/govbr-recuperacao/perfil/DevToolsActivePort)
[[ "$porta" =~ ^[0-9]+$ ]] && [ "$porta" -ge 1024 ] && [ "$porta" -le 65535 ] || exit 1
docker exec -i -u www-data "$container" sh -c 'cat > /estado/ccc-atendente/atendente.mjs' < "$repo/docker/rpa/ferramentas/ccc-atendente.mjs"
docker exec -d -u www-data -e RPA_INFRA_CATALOGO=/estado/infra-sessoes/catalogo.json "$container" sh -c \
  'exec node /estado/ccc-atendente/atendente.mjs --atender --porta "$1" --perfil /estado/chromes/govbr-recuperacao/perfil >> /estado/ccc-atendente/atendente.log 2>&1' sh "$porta"

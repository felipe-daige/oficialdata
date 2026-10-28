#!/bin/bash
# Recuperação gradual: somente catálogo explicitamente adotado; nunca :93.
set -euo pipefail
exec 9>/run/rpa-sessoes-supervisionar.lock
flock -n 9 || exit 0
container=oficialdata-rpa-1
docker exec "$container" test -f /estado/infra-sessoes/govbr-adotado || exit 0
# Display reservado à cópia recuperada. Não remover socket nem matar outro Xvfb.
if ! docker exec "$container" pgrep -f '^Xvfb :90 ' >/dev/null; then
  docker exec -d -u www-data "$container" Xvfb :90 -screen 0 1440x900x24 -nolisten tcp
fi
docker exec -u www-data "$container" node /estado/infra-sessoes/infra/cli.mjs \
  /estado/infra-sessoes/catalogo.json govbr-recuperacao supervisionar
# Perfil original :92, explicitamente recuperado; nunca migra nem recria o volume.
if docker exec "$container" test -f /estado/infra-sessoes/eproc-processos-adotado; then
  if ! docker exec "$container" pgrep -f '^Xvfb :92 ' >/dev/null; then
    docker exec -d -u www-data "$container" Xvfb :92 -screen 0 1440x900x24 -nolisten tcp
  fi
  docker exec -u www-data "$container" node /estado/infra-sessoes/infra/cli.mjs \
    /estado/infra-sessoes/catalogo.json eproc-processos supervisionar
fi

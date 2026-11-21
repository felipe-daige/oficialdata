#!/usr/bin/env bash
# Lançador do atendente do CCC (SVRS, IE por CNPJ/CPF) no rpa-1, pela sessão gov.br do Chrome
# `govbr-recuperacao` (:90) via serviço de sessões (`CCC_SESSAO_CENTRAL=1`, lease na instância do
# catálogo). Idempotente; o religador do host chama este script quando `rpa/ccc/status.json` envelhece.
# 19/11/2026: substitui o par `rpa-humano-ccc` + `rpa-ccc-atendente-central` (parados desde 10/11,
# modo porta CDP) e o `scripts/rpa/ccc-atendente-seguro.sh`; o "Permitir" é clicado pela máquina.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
dir=/estado/ccc-atendente
if docker exec "$container" pgrep -f '^node /estado/ccc-atendente/ccc-atendente.mjs --atender' >/dev/null; then
  echo "Atendente CCC já está ativo."
  exit 0
fi
# Nunca dois consumidores na mesma fila: o central antigo, se alguém o religar, tem precedência.
if [ "$(docker inspect --format '{{.State.Running}}' rpa-ccc-atendente-central 2>/dev/null || true)" = true ]; then
  echo "rpa-ccc-atendente-central está de pé; não subo um segundo consumidor." >&2
  exit 1
fi
docker exec -u www-data "$container" mkdir -p "$dir"
# O nome `ccc-atendente.mjs` importa: `ccc-consulta-central.mjs` importa `./ccc-atendente.mjs`, e com
# outro nome o módulo carregaria duas vezes.
for arquivo in ccc-atendente.mjs ccc-consulta-central.mjs govbr-encadear.mjs govbr-garantir-sessao.mjs govbr-relogar-certificado.mjs cdp-browser-ws.mjs x11-toque.mjs; do
  docker exec -i -u www-data "$container" sh -c "cat > $dir/$arquivo" < "$raiz_projeto/docker/rpa/ferramentas/$arquivo"
done
autonomia=()
if docker exec "$container" test -f /estado/infra-sessoes/relogin-automatico-adotado; then
  autonomia=(-e RPA_CONSENTIMENTO_AUTOMATICO=1)
  # Relogin pelo certificado (20/11/2026); a chave do solver vem do `.env`, só para o processo.
  chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
  [ -n "$chave" ] && autonomia+=(-e RPA_RELOGIN_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave")
fi
docker exec -d -u www-data "${autonomia[@]}" -e CCC_SESSAO_CENTRAL=1 -e RPA_INFRA_CATALOGO=/estado/infra-sessoes/catalogo.json \
  -e RPA_INFRA_INSTANCIA=govbr-recuperacao "$container" \
  sh -c 'exec node /estado/ccc-atendente/ccc-atendente.mjs --atender >>/estado/ccc-atendente/atendente.log 2>&1'
echo "CCC iniciado; verificar rpa/ccc/status.json."

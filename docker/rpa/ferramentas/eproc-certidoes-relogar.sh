#!/usr/bin/env bash
# Lançador do vigia de relogin das certidões eproc TJSP/TJSC (19/11/2026) no rpa-1, pelo Chrome
# `govbr-recuperacao` (:90). Idempotente; o religador do host chama este script quando o batimento
# (`rpa/eproc-relogin/status.json`) envelhece. Ver eproc-certidoes-relogar.mjs.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
if docker exec "$container" pgrep -f '^node /estado/eproc-relogin/eproc-certidoes-relogar.mjs --vigiar$' >/dev/null; then
  echo 'Vigia de relogin eproc já está ativo.'
  exit 0
fi
docker exec -u www-data "$container" mkdir -p /estado/eproc-relogin
# `cat >` preserva dono e inode; nunca `docker cp` para caminho montado.
for arquivo in eproc-certidoes-relogar.mjs cdp-browser-ws.mjs x11-toque.mjs govbr-relogar-certificado.mjs; do
  docker exec -i -u www-data "$container" sh -c "cat > /estado/eproc-relogin/$arquivo" < "$raiz_projeto/docker/rpa/ferramentas/$arquivo"
done
autonomia=(-e TWOCAPTCHA_KEY=)
if docker exec "$container" test -f /estado/infra-sessoes/relogin-automatico-adotado; then
  # A chave do solver vem do `.env` da produção, só para este processo.
  chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
  autonomia=(-e RPA_CONSENTIMENTO_AUTOMATICO=1 -e RPA_RELOGIN_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave")
fi
docker exec -d -u www-data "${autonomia[@]}" "$container" sh -c 'exec node /estado/eproc-relogin/eproc-certidoes-relogar.mjs --vigiar'
echo 'Vigia de relogin eproc iniciado; verificar rpa/eproc-relogin/status.json.'

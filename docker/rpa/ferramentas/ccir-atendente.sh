#!/usr/bin/env bash
# Lançador do atendente do CCIR (SNCR/Incra) no rpa-1. Idempotente; o religador do host chama este script
# quando o batimento (`rpa/ccir/status.json`) envelhece. Não depende de sessão nem de Chrome compartilhado:
# cada pedido abre um Chrome honesto novo numa tela Xvfb própria (:87). Ver ccir-atendente.mjs.
set -euo pipefail
raiz_projeto="$(cd "$(dirname "$0")/../../.." && pwd)"
container="oficialdata-rpa-1"
dir=/estado/ccir-atendente
tela=:87
if docker exec "$container" pgrep -f '^node /estado/ccir-atendente/atendente.mjs --atender' >/dev/null; then
  echo "Atendente CCIR já está ativo."
  exit 0
fi
docker exec "$container" test -f /app/src/navegador-honesto.js \
  || { echo "rpa-1 sem /app/src/navegador-honesto.js; atendente não sobe." >&2; exit 1; }
if ! docker exec "$container" pgrep -f "^Xvfb $tela " >/dev/null; then
  docker exec -d -u www-data "$container" sh -c "exec Xvfb $tela -screen 0 1920x1080x24 -nolisten tcp"
  sleep 2
fi
docker exec -u www-data "$container" mkdir -p "$dir"
# `cat >` e não `docker cp`: preserva dono www-data. O módulo do captcha vem do src da imagem nova, com os
# imports apontados para os de /app/src (erros e log), que já existem no rpa-1.
sed "s#'./erros.js'#'/app/src/erros.js'#; s#'./log.js'#'/app/src/log.js'#" "$raiz_projeto/docker/rpa/src/hcaptcha-canvas.js" \
  | docker exec -i -u www-data "$container" sh -c "cat > $dir/hcaptcha-canvas.mjs"
docker exec -i -u www-data "$container" sh -c "cat > $dir/atendente.mjs" < "$raiz_projeto/docker/rpa/ferramentas/ccir-atendente.mjs"
# A chave do 2Captcha só para o processo (o hCaptcha costuma liberar sem desafio; ver o .mjs).
chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
docker exec -d -u www-data -e DISPLAY="$tela" -e TWOCAPTCHA_KEY="$chave" "$container" \
  sh -c 'exec node /estado/ccir-atendente/atendente.mjs --atender >>/estado/ccir-atendente/atendente.log 2>&1'
echo "CCIR iniciado; verificar rpa/ccir/status.json."

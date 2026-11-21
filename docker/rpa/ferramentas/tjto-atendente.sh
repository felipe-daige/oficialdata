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
for arquivo in tjto-atendente.mjs cdp-cru.mjs cdp-browser-ws.mjs cdp-espera.mjs x11-toque.mjs govbr-relogar-certificado.mjs; do
  docker cp "$raiz_projeto/docker/rpa/ferramentas/$arquivo" "$container:/app/$arquivo"
done
# Perfil do Chrome que o atendente usa. Enquanto o `sigef-atendente` depender da API HTTP, o `:92`
# tem de manter `--remote-debugging-port`, e um Chrome com a flag NÃO pode receber login humano do
# gov.br — então o TJTO ganha navegador próprio, sem a flag, e esta variável é a virada. O religador
# chama este script sem ambiente, então o valor vigente mora aqui, não em quem invoca.
# Virado em 04/11/2026 para o Chrome próprio do TJTO (display :96, sem a flag, pref no perfil).
# O anterior era `/tmp/login-humano-tjsp-eproc-processos/perfil`, o Chrome do eproc — que continua
# existindo, agora só para o SIGEF. Perfil em volume: o de `/tmp` não sobrevive a restart.
TJTO_PERFIL="${TJTO_PERFIL:-/estado/chromes/tjto-humano/perfil}"
# Sessão sem intervenção (Felipe, 17/11/2026): mesmo marcador do keep-alive do gov.br. Com ele o
# atendente clica "Permitir" pela tela virtual e reloga pelo certificado; sem ele, nada muda.
autonomia=()
if docker exec "$container" test -f /estado/infra-sessoes/relogin-automatico-adotado; then
  chave="$(sed -n 's/^TWOCAPTCHA_KEY=//p' "$raiz_projeto/.env" | head -1 | tr -d '"\r')"
  autonomia=(-e RPA_CONSENTIMENTO_AUTOMATICO=1 -e RPA_RELOGIN_AUTOMATICO=1 -e "TWOCAPTCHA_KEY=$chave")
fi
docker exec -d -u www-data "${autonomia[@]}" -e TJTO_PERFIL="$TJTO_PERFIL" "$container" sh -c 'node /app/tjto-atendente.mjs --executar >/tmp/tjto-atendente.log 2>&1'
echo 'TJTO iniciado na sessão existente; verificar rpa/tjto/status.json.'

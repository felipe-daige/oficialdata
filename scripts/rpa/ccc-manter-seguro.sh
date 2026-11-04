#!/bin/bash
# Mantém de pé o keep-alive do CCC, que é quem emite o sinal `ccc` do vigia.
#
# 🔴 Por que existe (04/11/2026, docs/provedores/sefaz-rs/sintegra.md): este keep-alive era um
# processo criado À MÃO em 30/10, fora de qualquer receita. Quando morreu, a fonte `ccc_ie` ficou
# SETE DIAS fora da venda e ninguém sabia como religá-la — o conhecimento estava só na linha de
# comando de quem a subiu.
#
# 🔴 As DUAS variáveis que fazem a diferença, e que a versão à mão tinha perdido:
#   RPA_INFRA_CATALOGO  — sem ela, `manter.mjs` nem cria a ponte do `infra-sessoes` e cai em
#                         `conectar({porta})`, que fala com a API HTTP `/json/*`. Num Chrome sem
#                         `--remote-debugging-port` isso é 404 ETERNO, e o relato vira `SEM_CHROME`
#                         por mais que um humano clique em "Permitir".
#   RPA_INFRA_CONSENTIDO — troca a janela de consentimento de 20 s para 180 s. Com 20 s o clique
#                         humano chega sempre tarde.
#
# Idempotente: recusa subir um segundo processo. Roda no HOST, por timer, no molde do
# `ccc-atendente-seguro.sh`.
#
# 🔴 NUNCA: reiniciar contêiner, abrir ou fechar Chrome, fazer login, chamar solver pago. O Chrome
# do CCC guarda sessão humana do gov.br — tocar nele custa um login presencial no VNC.
#
# CCC_MANTER_SIMULADO=1 só imprime a decisão.

set -euo pipefail

container=${CCC_MANTER_CONTAINER:-rpa-humano-ccc}
perfil=${CCC_MANTER_PERFIL:-/estado/sessao/perfil}
catalogo=${CCC_MANTER_CATALOGO:-/estado/infra-sessoes/catalogo.json}
instancia=${CCC_MANTER_INSTANCIA:-ccc-humano}
simulado=${CCC_MANTER_SIMULADO:-}

decidir() {
  if [ "$(docker inspect --format '{{.State.Running}}' "$container" 2>/dev/null || true)" != true ]; then
    echo 'container_parado'; return
  fi
  if docker exec "$container" pgrep -f 'manter\.mjs --manter' >/dev/null 2>&1; then
    echo 'ja_rodando'; return
  fi
  # Chrome morto é caso de humano: subir o keep-alive só produziria SEM_CHROME em laço.
  if ! docker exec "$container" pgrep -f '^/usr/bin/google-chrome' >/dev/null 2>&1; then
    echo 'sem_chrome'; return
  fi
  echo 'subir'
}

decisao=$(decidir)

case "$decisao" in
  ja_rodando)     echo 'Keep-alive do CCC existente preservado.'; exit 0 ;;
  container_parado) echo "Contêiner $container parado; nada a fazer." >&2; exit 0 ;;
  sem_chrome)     echo 'Chrome do CCC ausente: exige login humano no VNC, não religamento.' >&2; exit 1 ;;
esac

if [ -n "$simulado" ]; then
  echo "SIMULADO: subiria o keep-alive do CCC em $container"; exit 0
fi

docker exec -d -u www-data \
  -e RPA_INFRA_CATALOGO="$catalogo" \
  -e RPA_INFRA_INSTANCIA="$instancia" \
  -e RPA_INFRA_CONSENTIDO=1 \
  "$container" sh -c \
  'exec node --env-file=/estado/govbr-manter/relato-operacional.env /estado/govbr-manter/manter.mjs \
     --manter --porta 9222 --perfil "$1" --alvos ccc --intervalo 2 \
     --status-compartilhado /estado/govbr-manter/espelho-pos-reboot.json \
     >> /estado/govbr-manter/manter-ccc.log 2>&1' sh "$perfil"

echo 'Keep-alive do CCC iniciado; conferir `ccc=VIVO` no log e o sinal no painel.'

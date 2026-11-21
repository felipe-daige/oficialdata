#!/bin/sh
# Digita a senha do A1 no diálogo Swing "Informe a senha" do PJe Office.
#
# 🔴 O PJe Office pede a senha do certificado A CADA assinatura e NÃO tem chave de config para
# guardá-la (o config só tem list.a1, default.repository e auth.strategy — conferido em 06/11/2026).
# Sem este vigia, todo login do PJe TJES para num diálogo gráfico esperando pessoa.
#
# A senha vem de /estado/a1-senha.txt (modo 600, sem quebra de linha no fim). O vigia usa
# `xdotool type --file`, então a senha nunca aparece em argv nem em log.
set -eu
DISPLAY=:99
export DISPLAY
ARQ=/estado/a1-senha.txt
ultima=""

while :; do
  janela=$(xdotool search --onlyvisible --name '^Informe a senha$' 2>/dev/null | head -1 || true)
  if [ -n "$janela" ]; then
    if [ "$janela" != "$ultima" ]; then
      if [ -f "$ARQ" ]; then
        xdotool windowactivate --sync "$janela" || true
        sleep 1
        xdotool type --delay 60 --clearmodifiers --file "$ARQ"
        sleep 0.5
        xdotool key --clearmodifiers Return
        echo "$(date -Is) senha digitada na janela $janela"
        ultima="$janela"
        sleep 6
      else
        echo "$(date -Is) diálogo aberto mas $ARQ não existe — login trava aqui"
        sleep 20
      fi
    fi
  else
    ultima=""
  fi
  sleep 2
done

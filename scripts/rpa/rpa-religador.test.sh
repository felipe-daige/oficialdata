#!/bin/bash
# Testa a decisão do religador sem tocar container nenhum: `bash scripts/rpa/rpa-religador.test.sh`.
set -u
RELIGADOR_SO_FUNCOES=1 source "$(dirname "$0")/rpa-religador.sh"
falhas=0
confere() { # esperado, argumentos de decidir
  local esperado=$1; shift
  local obtido; obtido=$(decidir "$@")
  if [ "$obtido" = "$esperado" ]; then echo "ok   decidir $* = $obtido"; else echo "FALHA decidir $* = $obtido (esperado $esperado)"; falhas=$((falhas+1)); fi
}
confere ok         30      360 1 9999   # batimento recente: nada a fazer
confere religar    900     360 1 9999   # vencido, Chrome vivo, sem tentativa recente
confere sem_chrome 900     360 0 9999   # vencido, mas o Chrome de que depende está morto
confere freio      900     360 1 120    # tentou há 2 min: espera os 10 min
confere religar    ausente 180 - 9999   # nunca bateu e não depende de Chrome
confere sem_chrome ausente 360 0 9999
confere freio      ausente 360 1 700 2
confere religar    ausente 360 1 1300 2
confere circuito_aberto ausente 360 1 10000 6
confere religar    ausente 360 1 21601 6
confere ok         30      360 1 100 6
# Pausa: arquivo com o epoch de fim. Vencida ou ausente não pausa; nome específico ou geral pausa.
tmp=$(mktemp -d); ESTADO_DIR=$tmp
agora=$(date +%s)
confere_pausa() { local esperado=$1 nome=$2; local obtido; obtido=$(pausado "$nome" "$agora" && echo sim || echo nao)
  if [ "$obtido" = "$esperado" ]; then echo "ok   pausado $nome = $obtido"; else echo "FALHA pausado $nome = $obtido (esperado $esperado)"; falhas=$((falhas+1)); fi; }
confere_pausa nao tjto
echo $((agora + 600)) > "$tmp/pausa-tjto"; confere_pausa sim tjto; confere_pausa nao sigef
echo $((agora - 1)) > "$tmp/pausa-tjto"; confere_pausa nao tjto
echo $((agora + 600)) > "$tmp/pausa"; confere_pausa sim sigef
rm -rf "$tmp"
echo "falhas: $falhas"
exit $((falhas > 0))

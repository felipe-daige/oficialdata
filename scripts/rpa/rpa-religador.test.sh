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
echo "falhas: $falhas"
exit $((falhas > 0))

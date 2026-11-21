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
# Todo atendente da tabela (menos o keep-alive, que não passa pela recuperação) precisa de spec no
# `religador-processo.mjs`, senão a recuperação morre em "Atendente desconhecido" (19/11/2026).
for linha in "${ATENDENTES[@]}"; do
  IFS='|' read -r nome _ <<< "$linha"
  [ "$nome" = govbr_manter ] && continue
  if grep -Eq "^  $nome: \{" "$(dirname "$0")/../../docker/rpa/ferramentas/religador-processo.mjs"; then echo "ok   spec de recuperação $nome"
  else echo "FALHA sem spec de recuperação: $nome"; falhas=$((falhas+1)); fi
done
# Manifesto único dos Chromes (20/11/2026): todo perfil do religador e do painel está nele, e todo
# Chrome do manifesto tem o mesmo perfil no painel. Uma divergência aqui é o "4 listas" voltando.
raiz="$(dirname "$0")/../.."
manifesto="$raiz/docker/rpa/chromes.json"
perfis_manifesto=$(python3 -c 'import json,sys; [print(c["perfil"]) for c in json.load(open(sys.argv[1]))["chromes"]]' "$manifesto")
for linha in "${ATENDENTES[@]}"; do
  IFS='|' read -r nome _ _ perfil _ <<< "$linha"
  [ "$perfil" = - ] && continue
  if grep -qxF "$perfil" <<< "$perfis_manifesto"; then echo "ok   religador $nome → perfil no manifesto"
  else echo "FALHA religador $nome usa perfil fora do manifesto: $perfil"; falhas=$((falhas+1)); fi
done
perfis_painel=$(grep -oE "'perfil' => '[^']+'" "$raiz/app/Support/Rpa/CatalogoSessoes.php" | sed -E "s/'perfil' => '([^']+)'/\1/")
for p in $perfis_painel; do
  if grep -qxF "$p" <<< "$perfis_manifesto"; then echo "ok   painel $p no manifesto"
  else echo "FALHA painel usa perfil fora do manifesto: $p"; falhas=$((falhas+1)); fi
done
for p in $perfis_manifesto; do
  if grep -qxF "$p" <<< "$perfis_painel"; then echo "ok   manifesto $p no painel"
  else echo "FALHA manifesto tem perfil que o painel não mostra: $p"; falhas=$((falhas+1)); fi
done
echo "falhas: $falhas"
exit $((falhas > 0))

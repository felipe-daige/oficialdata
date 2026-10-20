#!/bin/bash
# Religador dos atendentes do rpa-1 + inventário dos Chromes (docs/plataforma/rpa/sessoes-logadas.md).
#
# Por que existe: os atendentes entram no rpa-1 por `docker exec -d`, fora da imagem, e TODO restart
# do container os mata. No reboot do host de 17/10/2026 morreram seis; ninguém os religou por 2,5
# dias e cinco fontes saíram da venda. Aprovado pelo Felipe em 19/10/2026.
#
# Roda no HOST como root via rpa-religador.timer (a cada 2 min), no molde de scripts/telemetria/.
# Para cada atendente da tabela: batimento vencido + Chrome do qual depende vivo → roda o script de
# instalação que já existe (idempotente: recusa subir um segundo processo).
#
# 🔴 NUNCA: reiniciar ou recriar container, abrir ou fechar Chrome, fazer login, chamar solver pago.
# MTE fica de fora (reiniciar pede "Permitir" humano), CCC também (sem Chrome próprio), e o
# keep-alive das juntas (`--relogar` usa 2Captcha).
#
# RELIGADOR_SIMULADO=1 só imprime as decisões; RELIGADOR_SO_FUNCOES=1 só define as funções (teste).

set -uo pipefail

CONTAINER=${RELIGADOR_CONTAINER:-oficialdata-rpa-1}
REPO=${RELIGADOR_REPO:-/var/www/html}
ESTADO_DIR=${RELIGADOR_ESTADO_DIR:-/var/lib/rpa-religador}
LOG=${RELIGADOR_LOG:-/var/log/rpa-religador.log}
SIMULADO=${RELIGADOR_SIMULADO:-}
FREIO_S=600   # 1 tentativa a cada 10 min por atendente: atendente que morre ao subir não vira laço

PERFIL_EPROC=/tmp/login-humano-tjsp-eproc-processos/perfil
# nome|status.json visto de dentro do rpa-1|idade máxima (s)|perfil do Chrome (- = não depende)|comando
ATENDENTES=(
  "tjto|/dados/app/private/rpa/tjto/status.json|360|$PERFIL_EPROC|docker/rpa/ferramentas/tjto-atendente.sh"
  "sigef|/dados/app/rpa/sigef/fila/status.json|120|$PERFIL_EPROC|docker/rpa/ferramentas/sigef-atendente.sh iniciar"
  "eproc_transporte|/dados/app/private/rpa/eproc-transporte/status.json|180|-|docker/rpa/ferramentas/eproc-transporte.sh"
)

# decidir <idade_s|ausente> <max_s> <chrome_vivo: 1|0|-> <segundos_desde_ultima_tentativa>
decidir() {
  local idade=$1 max=$2 chrome=$3 desde=$4
  if [ "$idade" != ausente ] && [ "$idade" -le "$max" ]; then echo ok; return; fi
  if [ "$chrome" = 0 ]; then echo sem_chrome; return; fi
  if [ "$desde" -lt "$FREIO_S" ]; then echo freio; return; fi
  echo religar
}

# Pausa de quem está trabalhando no atendente de propósito (parou para atualizar, testar…): sem ela o
# religador o subiria de volta em 2 min. Arquivo com o epoch de FIM, nunca pausa eterna:
#   echo $(( $(date +%s) + 3600 )) > /var/lib/rpa-religador/pausa-tjto   # só o TJTO, 1 h
#   echo $(( $(date +%s) + 3600 )) > /var/lib/rpa-religador/pausa        # todos, 1 h
# pausado <nome> <agora> → status 0 se pausado.
pausado() {
  local fim
  for arquivo in "$ESTADO_DIR/pausa-$1" "$ESTADO_DIR/pausa"; do
    fim=$(cat "$arquivo" 2>/dev/null) || continue
    [[ "$fim" =~ ^[0-9]+$ ]] && [ "$fim" -gt "$2" ] && return 0
  done
  return 1
}

if [ -n "${RELIGADOR_SO_FUNCOES:-}" ]; then return 0 2>/dev/null || exit 0; fi

registrar() { echo "$(date '+%F %T') $*" >> "$LOG"; }

exec 9>/run/rpa-religador.lock
flock -n 9 || exit 0
mkdir -p "$ESTADO_DIR" "$(dirname "$LOG")"

# 1) Inventário: grava chromes.json para o painel e devolve o mesmo JSON aqui.
INVENTARIO=$(docker exec -i -u www-data "$CONTAINER" node --input-type=module - --gravar \
  < "$REPO/docker/rpa/ferramentas/inventario-chromes.mjs" 2>/dev/null) || {
  registrar "inventário falhou (container fora?); nenhum atendente religado neste ciclo"
  exit 0
}

chrome_vivo() { # perfil → 1|0|-
  [ "$1" = - ] && { echo -; return; }
  python3 -c 'import json,sys; d=json.loads(sys.argv[1]); print(1 if any(c["perfil"]==sys.argv[2] and c["porta_escutando"] for c in d["chromes"]) else 0)' \
    "$INVENTARIO" "$1" 2>/dev/null || echo 0
}

# 2) Idade dos batimentos, numa chamada só.
PARES=()
for linha in "${ATENDENTES[@]}"; do IFS='|' read -r nome status _ _ _ <<< "$linha"; PARES+=("$nome=$status"); done
IDADES=$(docker exec -u www-data "$CONTAINER" node -e '
  const fs = require("fs");
  for (const par of process.argv.slice(1)) {
    const [nome, arquivo] = par.split("=");
    let idade = "ausente";
    try {
      const s = JSON.parse(fs.readFileSync(arquivo, "utf8"));
      const ts = typeof s.ts === "number" ? s.ts : Date.parse(s.ts);
      if (ts > 0) idade = String(Math.max(0, Math.round((Date.now() - ts) / 1000)));
    } catch {}
    console.log(nome + " " + idade);
  }' "${PARES[@]}" 2>/dev/null)

AGORA=$(date +%s)
DECISOES=()
for linha in "${ATENDENTES[@]}"; do
  IFS='|' read -r nome _ max perfil comando <<< "$linha"
  idade=$(awk -v n="$nome" '$1 == n { print $2 }' <<< "$IDADES")
  idade=${idade:-ausente}
  ultima=$(cat "$ESTADO_DIR/$nome" 2>/dev/null || echo 0)
  decisao=$(decidir "$idade" "$max" "$(chrome_vivo "$perfil")" $((AGORA - ultima)))
  if [ "$decisao" != ok ] && pausado "$nome" "$AGORA"; then decisao=pausado; fi
  DECISOES+=("$nome|$decisao|$idade|$ultima")

  if [ -n "$SIMULADO" ]; then echo "$nome: idade=$idade decisão=$decisao"; continue; fi
  case "$decisao" in
    religar)
      echo "$AGORA" > "$ESTADO_DIR/$nome"
      registrar "$nome: batimento $idade s (máx $max) → religando: $comando"
      # shellcheck disable=SC2086
      (cd "$REPO" && timeout 180 bash $comando) >> "$LOG" 2>&1 || registrar "$nome: script saiu com erro $?"
      ;;
    sem_chrome) registrar "$nome: batimento $idade s, mas o Chrome de $perfil está morto; não religado" ;;
  esac
done
[ -n "$SIMULADO" ] && exit 0

# 3) Batimento do próprio religador para o painel (lido pelo Laravel em rpa/religador/status.json).
python3 - "$AGORA" "${DECISOES[@]}" <<'PY' | docker exec -i -u www-data "$CONTAINER" sh -c \
  'mkdir -p /dados/app/private/rpa/religador && cat > /dados/app/private/rpa/religador/status.json.tmp && mv /dados/app/private/rpa/religador/status.json.tmp /dados/app/private/rpa/religador/status.json'
import json, sys, datetime
iso = lambda t: datetime.datetime.fromtimestamp(int(t), datetime.timezone.utc).isoformat() if int(t) > 0 else None
agora = sys.argv[1]
saida = {"ts": iso(agora), "atendentes": {}}
for item in sys.argv[2:]:
    nome, decisao, idade, ultima = item.split("|")
    saida["atendentes"][nome] = {"decisao": decisao, "idade_s": None if idade == "ausente" else int(idade),
                                 "ultima_tentativa": iso(agora if decisao == "religar" else ultima)}
print(json.dumps(saida))
PY

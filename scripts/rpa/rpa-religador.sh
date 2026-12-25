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
# MTE fica de fora (reiniciar pede "Permitir" humano); CCC exige perfil adotado vivo.
# Keep-alive das juntas é supervisionado em modo seguro, sem relogin nem chamadas pagas.
#
# RELIGADOR_SIMULADO=1 só imprime as decisões; RELIGADOR_SO_FUNCOES=1 só define as funções (teste).

set -uo pipefail

CONTAINER=${RELIGADOR_CONTAINER:-oficialdata-rpa-1}
REPO=${RELIGADOR_REPO:-/var/www/html/oficialdata}
ESTADO_DIR=${RELIGADOR_ESTADO_DIR:-/var/lib/rpa-religador}
LOG=${RELIGADOR_LOG:-/var/log/rpa-religador.log}
SIMULADO=${RELIGADOR_SIMULADO:-}
FREIO_S=600   # 1 tentativa a cada 10 min por atendente: atendente que morre ao subir não vira laço

# No volume desde 20/11/2026 (antes /tmp do container, perdido num recreate).
PERFIL_EPROC=/estado/chromes/eproc-processos/perfil
# nome|status.json visto de dentro do rpa-1|idade máxima (s)|perfil do Chrome (- = não depende)|comando
ATENDENTES=(
  # TJTO roda no Chrome :96 (tjto-humano), não no do eproc (corrigido 20/11/2026).
  "tjto|/dados/app/private/rpa/tjto/status.json|360|/estado/chromes/tjto-humano/perfil|docker/rpa/ferramentas/tjto-atendente.sh"
  "sigef|/dados/app/rpa/sigef/fila/status.json|120|$PERFIL_EPROC|docker/rpa/ferramentas/sigef-atendente.sh iniciar"
  "eproc_transporte|/dados/app/private/rpa/eproc-transporte/status.json|180|-|docker/rpa/ferramentas/eproc-transporte.sh"
  "pje_transporte|/dados/app/private/rpa/pje-transporte/status.json|180|-|docker/rpa/ferramentas/pje-transporte.sh"
  "govbr_manter|/estado/govbr-manter/batimento.json|1200|-|scripts/rpa/govbr-manter-seguro.sh"
  # CCC no rpa-1 pela sessão do :90 (19/11/2026); o par rpa-humano-ccc/central parou em 10/11.
  "ccc|/dados/app/private/rpa/ccc/status.json|120|/estado/chromes/govbr-recuperacao/perfil|docker/rpa/ferramentas/ccc-atendente.sh"
  "pdpj|/dados/app/private/rpa/pdpj/status.json|360|/estado/chromes/govbr-recuperacao/perfil|docker/rpa/ferramentas/pdpj-atendente.sh"
  # Segunda sessão PDPJ (19/11/2026): Chrome :97, mesma fila; o argumento escolhe a instância.
  "pdpjreserva|/dados/app/private/rpa/pdpj/status-reserva.json|360|/estado/chromes/pdpj-reserva/perfil|docker/rpa/ferramentas/pdpj-atendente.sh reserva"
  # Relogin das certidões eproc TJSP/TJSC no Chrome :90 (19/11/2026); ciclo de 5 min.
  "eproc_relogin|/dados/app/private/rpa/eproc-relogin/status.json|900|/estado/chromes/govbr-recuperacao/perfil|docker/rpa/ferramentas/eproc-certidoes-relogar.sh"
  # Certidão do MTE pelo e-CNPJ no Chrome :93 (19/11/2026, modo perfil com clique automático).
  "mte|/dados/app/private/rpa/mte/status.json|120|/estado/chromes/ecnpj/perfil|docker/rpa/ferramentas/mte-atendente.sh"
  # CIB do imóvel (Receita, Sinter) no Chrome próprio :98 (22/12/2026); reloga sozinho quando chega pedido.
  "cib|/dados/app/private/rpa/cib/status.json|120|/estado/chromes/cib/perfil|docker/rpa/ferramentas/cib-atendente.sh"
  # CCIR do Incra (25/12/2026): Chrome honesto novo por pedido, sem sessão; não depende de Chrome compartilhado.
  "ccir|/dados/app/private/rpa/ccir/status.json|120|-|docker/rpa/ferramentas/ccir-atendente.sh"
)

# decidir <idade_s|ausente> <max_s> <chrome_vivo: 1|0|-> <segundos_desde_ultima_tentativa>
decidir() {
  local idade=$1 max=$2 chrome=$3 desde=$4 falhas=${5:-0} espera=$FREIO_S
  if [ "$idade" != ausente ] && [ "$idade" -le "$max" ]; then echo ok; return; fi
  if [ "$chrome" = 0 ]; then echo sem_chrome; return; fi
  # Seis tentativas sem batimento bom: circuito aberto por 6h; sucesso zera o contador.
  if [ "$falhas" -ge 6 ] && [ "$desde" -lt 21600 ]; then echo circuito_aberto; return; fi
  if [ "$falhas" -gt 1 ]; then
    espera=$((FREIO_S * (2 ** (falhas > 4 ? 3 : falhas - 1))))
    [ "$espera" -gt 3600 ] && espera=3600
  fi
  if [ "$desde" -lt "$espera" ]; then echo freio; return; fi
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

registrar() {
  if [ -n "$SIMULADO" ]; then echo "$*" >&2; else echo "$(date '+%F %T') $*" >> "$LOG"; fi
}

if [ -z "$SIMULADO" ]; then
  exec 9>/run/rpa-religador.lock
  flock -n 9 || exit 0
  mkdir -p "$ESTADO_DIR" "$(dirname "$LOG")"
fi

# 1) Inventário: grava chromes.json para o painel e devolve o mesmo JSON aqui.
INVENTARIO_MODO=--gravar
[ -n "$SIMULADO" ] && INVENTARIO_MODO=--ler
INVENTARIO=$(timeout 30 docker exec -i -u www-data "$CONTAINER" node --input-type=module - "$INVENTARIO_MODO" \
  < "$REPO/docker/rpa/ferramentas/inventario-chromes.mjs" 2>/dev/null) || {
  registrar "inventário falhou (container fora?); nenhum atendente religado neste ciclo"
  exit 1
}

chrome_vivo() { # perfil → 1|0|-
  [ "$1" = - ] && { echo -; return; }
  python3 -c 'import json,sys; d=json.loads(sys.argv[1]); print(1 if any(c["perfil"]==sys.argv[2] and c["porta_escutando"] for c in d["chromes"]) else 0)' \
    "$INVENTARIO" "$1" 2>/dev/null || echo 0
}

# 2) Idade dos batimentos, numa chamada só.
PARES=()
for linha in "${ATENDENTES[@]}"; do IFS='|' read -r nome status _ _ _ <<< "$linha"; PARES+=("$nome=$status"); done
IDADES=$(timeout 30 docker exec -u www-data "$CONTAINER" node -e '
  const fs = require("fs");
  for (const par of process.argv.slice(1)) {
    const [nome, arquivo] = par.split("=");
    let idade = "ausente";
    try {
      const s = JSON.parse(fs.readFileSync(arquivo, "utf8"));
      const ts = typeof s.ts === "number" ? s.ts : Date.parse(s.ts);
      if (ts > 0 && ts <= Date.now()) idade = String(Math.round((Date.now() - ts) / 1000));
    } catch {}
    console.log(nome + " " + idade);
  }' "${PARES[@]}" 2>/dev/null) || { registrar "leitura de batimentos falhou; nada reiniciado"; exit 1; }

AGORA=$(date +%s)
DECISOES=()
for linha in "${ATENDENTES[@]}"; do
  IFS='|' read -r nome _ max perfil comando <<< "$linha"
  idade=$(awk -v n="$nome" '$1 == n { print $2 }' <<< "$IDADES")
  idade=${idade:-ausente}
  ultima=$(cat "$ESTADO_DIR/$nome" 2>/dev/null || echo 0)
  [[ "$ultima" =~ ^[0-9]+$ ]] || ultima=0
  falhas=$(cat "$ESTADO_DIR/$nome.falhas" 2>/dev/null || echo 0)
  [[ "$falhas" =~ ^[0-9]{1,6}$ ]] || falhas=0
  decisao=$(decidir "$idade" "$max" "$(chrome_vivo "$perfil")" $((AGORA - ultima)) "$falhas")
  if [ "$decisao" != ok ] && pausado "$nome" "$AGORA"; then decisao=pausado; fi

  if [ -n "$SIMULADO" ]; then echo "$nome: idade=$idade decisão=$decisao"; continue; fi
  case "$decisao" in
    religar)
      echo "$AGORA" > "$ESTADO_DIR/$nome"
      echo "$((falhas + 1))" > "$ESTADO_DIR/$nome.falhas"
      # O lançador idempotente sozinho não recupera processo vivo travado. Revalida fila/identidade,
      # solicita SIGTERM e só relança depois de sair. Nunca SIGKILL nem navegador compartilhado.
      if [ "$nome" = govbr_manter ]; then
        # Supervisor sem restart: o lançador recusa duplicata; sessão humana não é interrompida.
        recuperacao=ausente
      else
        recuperacao=$(timeout 30 docker exec -i "$CONTAINER" node --input-type=module - --recuperar "$nome" \
          < "$REPO/docker/rpa/ferramentas/religador-processo.mjs") || recuperacao=erro_inspecao
      fi
      case "$recuperacao" in
        ausente|parado) ;;
        *) decisao="$recuperacao"; registrar "$nome: recuperação adiada: $recuperacao";
           DECISOES+=("$nome|$decisao|$idade|$AGORA"); continue ;;
      esac
      registrar "$nome: batimento $idade s (máx $max) → religando: $comando"
      # shellcheck disable=SC2086
      if (cd "$REPO" && timeout 180 bash $comando) >> "$LOG" 2>&1; then
        registrar "$nome: lançador terminou; aguardando batimento e prova funcional do vigia"
      else
        registrar "$nome: script saiu com erro $?"
        decisao=erro_lancador
      fi
      ultima=$AGORA
      ;;
    ok) echo 0 > "$ESTADO_DIR/$nome.falhas" ;;
    sem_chrome)
      # 20/11/2026: Chrome consentido morto (restart do rpa-1, crash) é relançado no MESMO perfil por
      # `chrome-perfil.sh`; perfis fora da tabela dele saem 3 e seguem só registrados. Freio de 10 min
      # por perfil (vários atendentes dividem o :90). O atendente volta no ciclo seguinte.
      chave_chrome="$ESTADO_DIR/chrome-$(printf '%s' "$perfil" | tr -c 'A-Za-z0-9' '_')"
      ultima_chrome=$(cat "$chave_chrome" 2>/dev/null || echo 0)
      [[ "$ultima_chrome" =~ ^[0-9]+$ ]] || ultima_chrome=0
      if [ $((AGORA - ultima_chrome)) -ge "$FREIO_S" ]; then
        echo "$AGORA" > "$chave_chrome"
        if (cd "$REPO" && timeout 60 bash docker/rpa/ferramentas/chrome-perfil.sh "$perfil") >> "$LOG" 2>&1; then
          registrar "$nome: Chrome de $perfil relançado; atendente no próximo ciclo"
        else
          registrar "$nome: batimento $idade s, Chrome de $perfil morto e não relançado (código $?)"
        fi
      else
        registrar "$nome: Chrome de $perfil morto; relançamento no freio"
      fi ;;
  esac
  DECISOES+=("$nome|$decisao|$idade|$ultima")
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

#!/bin/bash
# Alerta ativo da VPS — avisa por e-mail quando a máquina entra no padrão que já a travou.
#
# Roda no HOST de propósito, não dentro de container: durante pressão de memória o `docker exec`
# é justamente o que engasga. Depende só de bash + curl.
#
# A senha do SMTP NÃO é copiada para cá — é lida do .env de produção a cada execução, para que
# rotação de senha não deixe o alerta mudo em silêncio.

set -uo pipefail

ENV_PROD=/var/www/html/.env
ESTADO_DIR=/var/lib/telemetria
ESTADO=$ESTADO_DIR/alerta.state
DESTINO=felipedaige@gmail.com
# Condição persistente avisa imediatamente e, se continuar aberta, relembra a cada 6 h.
# Trinta minutos transformava indisponibilidade longa em spam e enterrava eventos mais úteis.
COOLDOWN=21600
LOG=/var/log/telemetria/alerta.log

# --- Limiares ---------------------------------------------------------------
# Derivados do incidente medido em 2026-08-14, não de default de manual.
LIM_MEM_FULL=5.0         # PSI memory full avg60 (%) — máquina literalmente parada
LIM_DISPONIVEL_MB=700    # MemAvailable
LIM_SWAP_PCT=75          # swap em uso
LIM_LOAD1=16             # 4 vCPU; 16 = 4x oversubscrito
LIM_DISCO_PCT=90         # / cheio
COMPOSE_PROJECT=oficialdata
SERVICOS_COMPOSE_CRITICOS="app worker scheduler rpa"
CONTAINERS_EXTERNOS_CRITICOS="postgres traefik"

mkdir -p "$ESTADO_DIR"
touch "$ESTADO"

agora=$(date +%s)
carimbo=$(date -Is)

# --- Coleta -----------------------------------------------------------------
mem_full60=$(awk '/^full/{print $3}' /proc/pressure/memory | cut -d= -f2)
cpu_some60=$(awk '/^some/{print $3}' /proc/pressure/cpu | cut -d= -f2)
io_full60=$(awk '/^full/{print $3}' /proc/pressure/io | cut -d= -f2)

disponivel_mb=$(awk '/^MemAvailable:/{printf "%d",$2/1024}' /proc/meminfo)
swap_total=$(awk '/^SwapTotal:/{print $2}' /proc/meminfo)
swap_livre=$(awk '/^SwapFree:/{print $2}' /proc/meminfo)
swap_pct=0
[ "$swap_total" -gt 0 ] && swap_pct=$(( (swap_total - swap_livre) * 100 / swap_total ))
swap_usado_mb=$(( (swap_total - swap_livre) / 1024 ))

load1=$(cut -d' ' -f1 /proc/loadavg)
disco_pct=$(df --output=pcent / | tail -1 | tr -dc '0-9')

sys_gb=$(awk '{printf "%.2f",$1/1073741824}' /sys/fs/cgroup/system.slice/memory.current 2>/dev/null)
usr_gb=$(awk '{printf "%.2f",$1/1073741824}' /sys/fs/cgroup/user.slice/user-0.slice/memory.current 2>/dev/null)
usr_max_hits=$(awk '/^max /{print $2}' /sys/fs/cgroup/user.slice/user-0.slice/memory.events 2>/dev/null || echo 0)
usr_oom_kills=$(awk '/^oom_kill /{print $2}' /sys/fs/cgroup/user.slice/user-0.slice/memory.events 2>/dev/null || echo 0)
oom_global_kills=$(awk '$1=="oom_kill"{print $2}' /proc/vmstat 2>/dev/null || echo 0)

caidos=""
docker_disponivel=true
if ! timeout 10 docker info >/dev/null 2>&1; then
    docker_disponivel=false
else
    # Usa labels estáveis do Compose. Renomear projeto/container não pode virar falso positivo.
    for servico in $SERVICOS_COMPOSE_CRITICOS; do
        ids=$(docker ps -q \
            --filter "label=com.docker.compose.project=$COMPOSE_PROJECT" \
            --filter "label=com.docker.compose.service=$servico" \
            --filter status=running 2>/dev/null)
        servico_ok=false
        for id in $ids; do
            saude=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}sem-healthcheck{{end}}' "$id" 2>/dev/null || true)
            [ "$saude" != "unhealthy" ] && servico_ok=true
        done
        [ "$servico_ok" = "true" ] || caidos="$caidos $servico"
    done

    for container in $CONTAINERS_EXTERNOS_CRITICOS; do
        estado=$(docker inspect -f '{{.State.Running}}' "$container" 2>/dev/null || true)
        saude=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}sem-healthcheck{{end}}' "$container" 2>/dev/null || true)
        if [ "$estado" != "true" ] || [ "$saude" = "unhealthy" ]; then
            caidos="$caidos $container"
        fi
    done
    caidos=${caidos# }
fi

# --- Avaliação --------------------------------------------------------------
# Cada disparo vira uma chave estável, para o cooldown e o aviso de normalização
# conseguirem casar leitura com leitura.
declare -A disparos
declare -A eventos
declare -A valores_eventos
declare -A arquivos_eventos

maior() { awk -v a="$1" -v b="$2" 'BEGIN{exit !(a+0 > b+0)}'; }

if maior "$mem_full60" "$LIM_MEM_FULL"; then
    disparos[psi_memoria]="CRITICO: máquina parada esperando memória — PSI memory full avg60 = ${mem_full60}% (limiar ${LIM_MEM_FULL}%)"
fi
if [ "$disponivel_mb" -lt "$LIM_DISPONIVEL_MB" ]; then
    disparos[memoria_baixa]="CRITICO: só ${disponivel_mb} MB de RAM disponível (limiar ${LIM_DISPONIVEL_MB} MB)"
fi
if [ "$swap_pct" -gt "$LIM_SWAP_PCT" ]; then
    disparos[swap_alto]="AVISO: swap em ${swap_pct}% (${swap_usado_mb} MB) — precursor de thrash"
fi
if maior "$load1" "$LIM_LOAD1"; then
    disparos[load_alto]="AVISO: load 1 min = ${load1} em 4 vCPU"
fi
if [ "${disco_pct:-0}" -gt "$LIM_DISCO_PCT" ]; then
    disparos[disco_cheio]="CRITICO: raiz em ${disco_pct}% de uso"
fi
if [ "$docker_disponivel" != "true" ]; then
    disparos[docker_indisponivel]="CRITICO: Docker não respondeu em 10s; saúde dos containers não pôde ser aferida"
elif [ -n "$caidos" ]; then
    disparos[container_fora]="CRITICO: serviço/container crítico fora do ar ou sem instância rodando: $caidos"
fi

# Contadores representam EVENTOS, não condições abertas. Não geram um falso "normalizou" no
# minuto seguinte: uma morte por OOM não se desfaz.
verifica_evento() {
    local chave=$1 valor=$2 texto=$3
    local arquivo=$ESTADO_DIR/contador.$chave
    local anterior
    if [ ! -f "$arquivo" ]; then
        echo "$valor" > "$arquivo"
        return
    fi
    anterior=$(cat "$arquivo" 2>/dev/null || echo "$valor")
    if [ "$valor" -lt "$anterior" ]; then
        # Contadores reiniciam no reboot/recriação do cgroup; isso não é evento novo.
        echo "$valor" > "$arquivo"
        return
    fi
    if [ "$valor" -gt "$anterior" ]; then
        eventos[$chave]="$texto (de $anterior para $valor)"
        valores_eventos[$chave]=$valor
        arquivos_eventos[$chave]=$arquivo
    fi
}
verifica_evento oom_global "$oom_global_kills" "CRITICO: OOM matou processo na VPS; user-0.slice acumula ${usr_oom_kills} mortes"
verifica_evento teto_slice "$usr_max_hits" "CRITICO: user-0.slice bateu no MemoryMax (teto duro)"

# --- Envio ------------------------------------------------------------------
le_env() { grep -m1 "^$1=" "$ENV_PROD" | cut -d= -f2- | sed 's/^"//; s/"$//'; }

envia() {
    local assunto=$1 corpo=$2
    local usuario senha remetente msg rc
    usuario=$(le_env MAIL_USERNAME)
    senha=$(le_env MAIL_PASSWORD)
    remetente=$(le_env MAIL_FROM_ADDRESS)
    if [ -z "$usuario" ] || [ -z "$senha" ]; then
        echo "$carimbo	ERRO	credencial SMTP ausente em $ENV_PROD" >> "$LOG"
        return 1
    fi

    msg=$(mktemp) || return 1
    chmod 600 "$msg"
    {
        echo "From: Telemetria OficialData <$remetente>"
        echo "To: $DESTINO"
        echo "Subject: $assunto"
        echo "Date: $(date -R)"
        echo "Content-Type: text/plain; charset=UTF-8"
        echo
        echo "$corpo"
    } > "$msg"

    curl --silent --show-error --ssl-reqd \
         --url "smtp://smtp.hostinger.com:587" \
         --user "$usuario:$senha" \
         --mail-from "$remetente" \
         --mail-rcpt "$DESTINO" \
         --upload-file "$msg" \
         --max-time 45 >> "$LOG" 2>&1
    rc=$?
    rm -f "$msg"
    echo "$carimbo	ENVIO	rc=$rc	$assunto" >> "$LOG"
    return $rc
}

# Retrato do momento: o e-mail já chega com a autópsia, sem precisar entrar na máquina.
retrato() {
    echo "Quando: $carimbo"
    echo
    echo "MEMÓRIA"
    echo "  disponível: ${disponivel_mb} MB    swap: ${swap_usado_mb} MB (${swap_pct}%)"
    echo "  system.slice (produção): ${sys_gb} GB    user-0.slice (sessões/SSH): ${usr_gb} GB"
    echo "  user-0.slice: ${usr_max_hits} batidas no teto duro, ${usr_oom_kills} processos mortos por OOM"
    echo
    echo "PRESSÃO (% do tempo parado, média 60s)"
    echo "  memória full: ${mem_full60}%    io full: ${io_full60}%    cpu some: ${cpu_some60}%"
    echo "  load 1 min: ${load1}    disco /: ${disco_pct}%"
    echo
    echo "TOP 10 MEMÓRIA (nome, pid, RSS MB, swap MB)"
    tail -10 /var/log/telemetria/topmem.tsv 2>/dev/null | cut -f2- | sed 's/^/  /'
    echo
    echo "CONTAINERS"
    timeout 15 docker stats --no-stream --format '  {{.Name}}  {{.MemUsage}}  {{.CPUPerc}}' 2>/dev/null \
        || echo "  (docker não respondeu em 15s — sinal ruim por si só)"
    echo
    echo "Histórico completo: /var/log/telemetria/*.tsv e sar -f /var/log/sysstat/sa$(date +%Y%m%d)"
    echo "Manual: /var/www/html/docs/operacao/observabilidade.md"
}

# Diagnóstico seguro: avalia tudo, mas não envia e-mail nem altera o estado de cooldown.
if [ "${1:-}" = "--seco" ]; then
    mostrou=false
    echo "EVENTOS NOVOS"
    for chave in "${!eventos[@]}"; do echo "  $chave: ${eventos[$chave]}"; mostrou=true; done
    echo "CONDICOES ATIVAS"
    for chave in "${!disparos[@]}"; do echo "  $chave: ${disparos[$chave]}"; mostrou=true; done
    [ "$mostrou" = "false" ] && echo "  nenhuma"
    echo
    retrato
    exit 0
fi

# `--teste` manda um e-mail agora, ignorando limiar e cooldown: é como conferir se o canal
# ainda está de pé sem esperar a máquina apertar.
if [ "${1:-}" = "--teste" ]; then
    envia "[TESTE] VPS OficialData: canal de alerta" \
        "$(printf 'Disparo manual. Nada de errado com a máquina.\nSe este e-mail chegou, o alerta funciona.\n\n%s\n' "$(retrato)")"
    rc=$?
    [ $rc -eq 0 ] && echo "enviado para $DESTINO" || echo "FALHOU (rc=$rc) — ver $LOG"
    exit $rc
fi

# Eventos novos são enviados uma vez e nunca entram no estado de condições persistentes.
for chave in "${!eventos[@]}"; do
    if envia "[CRITICO] VPS OficialData: $chave" \
        "$(printf '%s\n\n%s\n' "${eventos[$chave]}" "$(retrato)")"; then
        echo "${valores_eventos[$chave]}" > "${arquivos_eventos[$chave]}"
    fi
done

ativos_agora=""
for chave in "${!disparos[@]}"; do
    ativos_agora="$ativos_agora $chave"

    ultimo=$(awk -v k="$chave" '$1==k{print $2}' "$ESTADO")
    if [ -n "$ultimo" ] && [ $(( agora - ultimo )) -lt "$COOLDOWN" ]; then
        continue    # já avisou há pouco; silencia para não virar ruído
    fi

    nivel=CRITICO
    [[ "${disparos[$chave]}" == AVISO* ]] && nivel=AVISO

    if envia "[$nivel] VPS OficialData: $chave" "$(printf '%s\n\n%s\n' "${disparos[$chave]}" "$(retrato)")"; then
        grep -v "^$chave	" "$ESTADO" > "$ESTADO.tmp" 2>/dev/null
        echo "$chave	$agora" >> "$ESTADO.tmp"
        mv "$ESTADO.tmp" "$ESTADO"
    fi
done

# Normalizou: o que estava no estado e não disparou nesta leitura fecha o ciclo com um aviso.
while IFS=$'\t' read -r chave quando; do
    [ -z "$chave" ] && continue
    case " $ativos_agora " in *" $chave "*) continue ;; esac
    assunto="[OK] VPS OficialData: $chave normalizou"
    mensagem="A condição \"$chave\" saiu do limiar."
    if [ "$chave" = "container_fora" ]; then
        # Sem resposta do Docker, não é possível confirmar que os serviços voltaram.
        [ "$docker_disponivel" = "true" ] || continue
        assunto="[OK] VPS OficialData: servidor voltou a operar"
        mensagem="O servidor voltou a operar: todos os serviços críticos monitorados estão em execução e nenhum está marcado como unhealthy pelo Docker."
    fi
    if envia "$assunto" \
        "$(printf '%s\nAlerta registrado desde %s.\n\n%s\n' \
            "$mensagem" "$(date -d "@$quando" -Is)" "$(retrato)")"; then
        grep -v "^$chave	" "$ESTADO" > "$ESTADO.tmp" 2>/dev/null
        mv "$ESTADO.tmp" "$ESTADO"
    fi
done < "$ESTADO"

exit 0

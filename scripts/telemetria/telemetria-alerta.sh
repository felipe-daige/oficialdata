#!/bin/bash
# Alerta ativo da VPS — avisa por e-mail quando a máquina entra no padrão que já a travou.
#
# Roda no HOST de propósito, não dentro de container: durante pressão de memória o `docker exec`
# é justamente o que engasga. Depende só de bash + curl.
#
# A senha do SMTP NÃO é copiada para cá — é lida do .env de produção a cada execução, para que
# rotação de senha não deixe o alerta mudo em silêncio.

set -uo pipefail

ENV_PROD=/var/www/html/oficialdata/.env
# Os TELEMETRIA_* só existem para ensaiar com dados simulados (ver observabilidade.md); o timer
# do systemd não define nenhum deles. TELEMETRIA_ENVIO_SIMULADO troca o SMTP por um arquivo.
DIR_TSV=${TELEMETRIA_DIR:-/var/log/telemetria}
ESTADO_DIR=${TELEMETRIA_ESTADO_DIR:-/var/lib/telemetria}
PROC_STAT=${TELEMETRIA_PROC_STAT:-/proc/stat}
BATIMENTO_SCHEDULER=${TELEMETRIA_BATIMENTO_SCHEDULER:-/var/www/html/oficialdata/storage/logs/saude-scheduler.timestamp}
ENVIO_SIMULADO=${TELEMETRIA_ENVIO_SIMULADO:-}
ESTADO=$ESTADO_DIR/alerta.state
DESTINO=felipedaige@gmail.com
# Condição persistente avisa imediatamente e, se continuar aberta, relembra a cada 6 h.
# Trinta minutos transformava indisponibilidade longa em spam e enterrava eventos mais úteis.
COOLDOWN=21600
LOG=$DIR_TSV/alerta.log

# --- Limiares ---------------------------------------------------------------
# Derivados do incidente medido em 2026-08-14, não de default de manual.
LIM_MEM_FULL=5.0         # PSI memory full avg60 (%) — máquina literalmente parada
LIM_DISPONIVEL_MB=700    # MemAvailable
LIM_SWAP_PCT=75          # swap em uso
LIM_LOAD1=16             # 4 vCPU; 16 = 4x oversubscrito
LIM_DISCO_PCT=90         # / cheio
# Incidente de 2026-10-09: o rpa-1 ficou 9 h a ~200% (GPU process do Chrome) sem alerta nenhum, e a
# Hostinger limitou a VPS a 40% de CPU. Load 16 nunca chegou; estes três cobrem o padrão.
LIM_CPU_CONTAINER=150    # % do `docker stats` (100% = 1 núcleo), em TODAS as amostras da janela
LIM_CPU_TETO_FRAC=90     # container com teto próprio (`--cpus`) nunca passa do teto: usa 90% dele
JANELA_CPU_MIN=30
# Steal = tempo em que a vCPU queria rodar e o hipervisor não deixou: é o limite da Hostinger visto
# de dentro. Base medida em 2026-10-09: ~3,8% (10 s) e 7,2% de média desde o boot de 04/09. Sem
# `sar` não há medição DURANTE um limite; 20% em 10 min é estimativa a recalibrar no próximo.
LIM_STEAL_PCT=20
JANELA_STEAL_MIN=10
# A coleta roda todo minuto. `docker stats` sem resposta não grava linha nenhuma: em 2026-10-09 o
# containers.tsv ficou sem dado das 06:57 às 09:45, justamente durante o limite.
LIM_COLETA_CONTAINERS_MIN=10
LIM_COLETA_MIN=5
LIM_SCHEDULER_SEG=300
COMPOSE_PROJECT=oficialdata
SERVICOS_COMPOSE_CRITICOS="app worker worker-api scheduler rpa rpa-onr rpa-sigef rpa-ceat rpa-cjf rpa-crf telegram"
CONTAINERS_EXTERNOS_CRITICOS="postgres traefik"

mkdir -p "$ESTADO_DIR"
touch "$ESTADO"

agora=${TELEMETRIA_AGORA:-$(date +%s)}
carimbo=$(date -Is -d "@$agora")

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
# Teste que passa do teto morre dentro da testes.slice, de propósito: não é falta de memória da VPS.
testes_oom_kills=$(awk '/^oom_kill /{print $2}' /sys/fs/cgroup/testes.slice/memory.events 2>/dev/null)
oom_global_kills=$(( oom_global_kills - ${testes_oom_kills:-0} ))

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

    # Teto de CPU por container, guardado para a leitura em que o Docker não responder.
    timeout 10 docker ps -q 2>/dev/null | xargs -r timeout 10 docker inspect -f '{{.Name}} {{.HostConfig.NanoCpus}}' 2>/dev/null \
        | sed 's#^/##' > "$ESTADO_DIR/cpu_tetos.tmp" && [ -s "$ESTADO_DIR/cpu_tetos.tmp" ] \
        && mv "$ESTADO_DIR/cpu_tetos.tmp" "$ESTADO_DIR/cpu_tetos"
    rm -f "$ESTADO_DIR/cpu_tetos.tmp"
fi

# Containers com CPU acima do limiar em TODAS as amostras da janela, e janela coberta (>= 80% dos
# minutos): buraco na coleta não vira "sustentado". Sai: nome, mínimo, média, limiar aplicado.
corte_cpu=$(date -Is -d "@$(( agora - JANELA_CPU_MIN * 60 ))")
cpu_sustentada=$(tail -n 4000 "$DIR_TSV/containers.tsv" 2>/dev/null | awk -F'\t' \
    -v corte="$corte_cpu" -v lim="$LIM_CPU_CONTAINER" -v frac="$LIM_CPU_TETO_FRAC" \
    -v minimo=$(( JANELA_CPU_MIN * 8 / 10 )) -v tetos="$ESTADO_DIR/cpu_tetos" '
    BEGIN { while ((getline l < tetos) > 0) { split(l, a, " "); if (a[2] + 0 > 0) teto[a[1]] = a[2] / 1e7 * frac / 100 } }
    $1 >= corte {
        c = $4; sub(/%$/, "", c); c += 0
        n[$2]++; soma[$2] += c
        if (!($2 in mn) || c < mn[$2]) mn[$2] = c
    }
    END {
        for (k in n) {
            l = lim; if ((k in teto) && teto[k] < l) l = teto[k]
            if (n[k] >= minimo && mn[k] > l) printf "%s %.0f %.0f %.0f\n", k, mn[k], soma[k] / n[k], l
        }
    }')

# Steal: delta entre esta leitura e a amostra mais recente com pelo menos JANELA_STEAL_MIN de idade.
AMOSTRAS_STEAL=$ESTADO_DIR/steal.amostras
touch "$AMOSTRAS_STEAL"
read -r _ c_usr c_nice c_sys c_idle c_iow c_irq c_sirq c_steal _ < "$PROC_STAT"
cpu_total=$(( c_usr + c_nice + c_sys + c_idle + c_iow + c_irq + c_sirq + c_steal ))
steal_pct=""
steal_janela_min=""
base_steal=$(awk -v lim=$(( agora - JANELA_STEAL_MIN * 60 )) '$1 <= lim {l = $0} END {print l}' "$AMOSTRAS_STEAL")
if [ -n "$base_steal" ]; then
    read -r b_quando b_total b_steal <<< "$base_steal"
    # Base velha demais (alerta ficou parado) não mede "agora"; total menor = reboot.
    if [ $(( agora - b_quando )) -le $(( JANELA_STEAL_MIN * 60 * 3 )) ] && [ "$cpu_total" -gt "$b_total" ]; then
        steal_pct=$(awk -v s=$(( c_steal - b_steal )) -v t=$(( cpu_total - b_total )) 'BEGIN{printf "%.1f", 100 * s / t}')
        steal_janela_min=$(( (agora - b_quando) / 60 ))
    fi
fi

# Frescor da coleta (mtime): o coletor só anexa, então arquivo parado = minutos sem linha.
idade_min() { echo $(( (agora - $(stat -c %Y "$1" 2>/dev/null || echo 0)) / 60 )); }
coleta_min=$(idade_min "$DIR_TSV/pressure.tsv")
coleta_containers_min=$(idade_min "$DIR_TSV/containers.tsv")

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

# Container rodando não prova que schedule:work dispara comandos. O tick escreve um epoch
# atômico no bind de logs; nenhum docker exec/HTTP/fila é necessário para detectar sua parada.
scheduler_ts=$(head -c 32 "$BATIMENTO_SCHEDULER" 2>/dev/null || true)
scheduler_ok=false
if [[ "$scheduler_ts" =~ ^[0-9]{10}$ ]] && [ "$scheduler_ts" -le "$agora" ]; then
    scheduler_idade=$(( agora - scheduler_ts ))
    if [ "$scheduler_idade" -lt "$LIM_SCHEDULER_SEG" ]; then
        scheduler_ok=true
    fi
fi
if [ "$scheduler_ok" != "true" ]; then
    disparos[scheduler_sem_batimento]="CRITICO: scheduler sem batimento válido há pelo menos 5 min, ou sinal ausente/ilegível/futuro; vigias e canários agendados podem estar parados. Conferir schedule:work e logs, preservando sessões."
fi

while read -r nome cpu_min cpu_media cpu_lim; do
    [ -z "$nome" ] && continue
    disparos[cpu_sustentada_$nome]="AVISO: $nome acima de ${cpu_lim}% de CPU em todas as amostras dos últimos ${JANELA_CPU_MIN} min (mínimo ${cpu_min}%, média ${cpu_media}%) — padrão que levou a Hostinger a limitar a VPS em 2026-10-09"
done <<< "$cpu_sustentada"
if [ -n "$steal_pct" ] && maior "$steal_pct" "$LIM_STEAL_PCT"; then
    disparos[steal_alto]="CRITICO: steal de CPU em ${steal_pct}% nos últimos ${steal_janela_min} min (limiar ${LIM_STEAL_PCT}%) — o hipervisor está segurando a VPS; sinal do limite de CPU da Hostinger"
fi
if [ "$coleta_min" -ge "$LIM_COLETA_MIN" ]; then
    disparos[coleta_parada]="CRITICO: coleta forense parada — pressure.tsv sem linha há ${coleta_min} min (telemetria-coleta.timer)"
elif [ "$coleta_containers_min" -ge "$LIM_COLETA_CONTAINERS_MIN" ]; then
    disparos[coleta_containers_falhando]="AVISO: docker stats sem resposta há ${coleta_containers_min} min — CPU/memória por container não está sendo medida (buraco no containers.tsv)"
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
    if [ -n "$ENVIO_SIMULADO" ]; then
        printf '=== %s\n%s\n' "$assunto" "$corpo" >> "$ENVIO_SIMULADO"
        echo "$carimbo	SIMULADO	$assunto" >> "$LOG"
        return 0
    fi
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
    if [ -n "$steal_pct" ]; then steal_txt="${steal_pct}% em ${steal_janela_min} min"; else steal_txt="sem base ainda (amostra de ${JANELA_STEAL_MIN} min)"; fi
    echo "  steal: ${steal_txt}    última coleta por container: há ${coleta_containers_min} min"
    echo
    echo "TOP 10 MEMÓRIA (nome, pid, RSS MB, swap MB)"
    tail -10 "$DIR_TSV/topmem.tsv" 2>/dev/null | cut -f2- | sed 's/^/  /'
    echo
    echo "CONTAINERS"
    timeout 15 docker stats --no-stream --format '  {{.Name}}  {{.MemUsage}}  {{.CPUPerc}}' 2>/dev/null \
        || echo "  (docker não respondeu em 15s — sinal ruim por si só)"
    echo
    echo "Histórico completo: $DIR_TSV/*.tsv e sar -f /var/log/sysstat/sa$(date +%Y%m%d)"
    echo "Manual: /var/www/html/oficialdata/docs/operacao/observabilidade.md"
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

# Amostra de steal desta leitura; guarda 1 h.
{ awk -v lim=$(( agora - 3600 )) '$1 > lim' "$AMOSTRAS_STEAL"; echo "$agora $cpu_total $c_steal"; } > "$AMOSTRAS_STEAL.tmp" \
    && mv "$AMOSTRAS_STEAL.tmp" "$AMOSTRAS_STEAL"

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
    case "$chave" in
        # Sem coleta fresca não há como dizer que a CPU baixou: sem dado não é "normalizou".
        cpu_sustentada_*) [ "$coleta_containers_min" -lt "$LIM_COLETA_CONTAINERS_MIN" ] || continue ;;
        steal_alto) [ -n "$steal_pct" ] || continue ;;
    esac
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

#!/bin/bash
# Coleta forense por minuto. Complementa o sysstat: o `sar` diz QUANTO a máquina sofreu,
# estes três arquivos dizem QUEM causou — foi exatamente essa a lacuna que impediu explicar
# o travamento de 2026-08-01.
#
# Roda como root via telemetria-coleta.timer. Custo: ~1s de CPU por minuto, ~0 de RAM.
# Rotação: /etc/logrotate.d/telemetria.
set -uo pipefail

DIR=/var/log/telemetria
TS=$(date -Is)
mkdir -p "$DIR"

# 1) Pressure Stall Information: % do tempo em que tarefas ficaram PARADAS esperando recurso.
#    `full` = a máquina inteira congelada. É a métrica que descreve o downtime de poucos
#    minutos melhor que load average, e o kernel já a mantém de graça.
psi() { awk -v k="$1" '$1==k {for(i=2;i<=NF;i++){split($i,a,"=");printf "%s\t",a[2]}}' "/proc/pressure/$2"; }
{
    printf '%s\t' "$TS"
    psi some cpu; psi some memory; psi full memory; psi some io; psi full io
    printf '\n'
} >> "$DIR/pressure.tsv"

# 2) Memória e swap por processo — top 10 por RSS. Sem isto não dá para dizer se quem
#    afundou a caixa foi a produção, o worker, a suíte de teste ou uma sessão de agente.
{
    for p in /proc/[0-9]*; do
        [ -r "$p/status" ] || continue
        awk -v pid="${p#/proc/}" '
            /^Name:/    {n=$2}
            /^VmRSS:/   {r=$2}
            /^VmSwap:/  {s=$2}
            END {if (r != "") printf "%d\t%s\t%d\t%d\n", r, n, pid, s+0}
        ' "$p/status"
    done | sort -rn | head -10 | while IFS=$'\t' read -r rss nome pid swap; do
        printf '%s\t%s\t%s\t%d\t%d\n' "$TS" "$nome" "$pid" "$((rss / 1024))" "$((swap / 1024))"
    done
} >> "$DIR/topmem.tsv"

# 3) Por container. `docker stats` é a única fonte do consumo real de cada serviço;
#    o cgroup cru não casa nome com container sem esta tradução.
timeout 20 docker stats --no-stream --format '{{.Name}}\t{{.MemUsage}}\t{{.CPUPerc}}\t{{.NetIO}}\t{{.BlockIO}}' 2>/dev/null \
    | sed "s|^|${TS}\t|" >> "$DIR/containers.tsv"

# 4) Total por slice. Adicionado em 2026-08-14, ao perceber que o top-10 de RSS nao serve
#    para calibrar cgroup: ignora do 11o processo para baixo, conta pagina compartilhada duas
#    vezes e nao enxerga o page cache atribuido a cgroup. Sem esta linha a Fase 2 (apertar o
#    MemoryHigh) seria chute. Colunas:
#    ts, sys_mem_mb, sys_swap_mb, usr_mem_mb, usr_swap_mb, usr_high_hits, usr_max_hits,
#    usr_oom_kills, mem_disponivel_mb, swap_usado_mb, global_oom_kills
le_cg() { cat "$1" 2>/dev/null || echo 0; }
ev() { awk -v k="$1" '$1==k{print $2}' "$2" 2>/dev/null || echo 0; }
{
    SYS=/sys/fs/cgroup/system.slice
    USR=/sys/fs/cgroup/user.slice/user-0.slice
    printf '%s\t%d\t%d\t%d\t%d\t%s\t%s\t%s\t%d\t%d\t%s\n' "$TS" \
        "$(( $(le_cg $SYS/memory.current) / 1048576 ))" \
        "$(( $(le_cg $SYS/memory.swap.current) / 1048576 ))" \
        "$(( $(le_cg $USR/memory.current) / 1048576 ))" \
        "$(( $(le_cg $USR/memory.swap.current) / 1048576 ))" \
        "$(ev high $USR/memory.events)" \
        "$(ev max $USR/memory.events)" \
        "$(ev oom_kill $USR/memory.events)" \
        "$(awk '/^MemAvailable:/{printf "%d",$2/1024}' /proc/meminfo)" \
        "$(awk '/^SwapTotal:/{t=$2} /^SwapFree:/{f=$2} END{printf "%d",(t-f)/1024}' /proc/meminfo)" \
        "$(awk '$1=="oom_kill"{print $2}' /proc/vmstat 2>/dev/null || echo 0)"
} >> "$DIR/slices.tsv"

exit 0

#!/bin/bash
# Inventário da FROTA de RPA para o auditor `rpa:auditar-frota`
# (docs/plataforma/rpa/organizacao-da-frota.md §5, dente 2).
#
# Por que no host: o `app-1` NÃO tem o socket do Docker montado, de propósito — contêiner de
# aplicação que fala com o Docker é dono da máquina. Quem enxerga contêiner é o host.
#
# 🔴 SOMENTE LEITURA. Nunca reinicia, recria, para nem sobe nada; nunca abre ou fecha Chrome;
# nunca chama solver pago. Os únicos verbos são `docker ps`, `docker inspect`, `ps` e `md5sum`.
#
# Saída: `frota.json` no volume compartilhado, lido por `App\Services\Rpa\InventarioFrota`:
#   /dados/app/private/rpa/inventario/frota.json  (= storage/app/private/... visto do app)
# Gravação atômica (`.tmp` + `mv`): um JSON pela metade faria o auditor acusar a frota inteira.
#
# Uso:  scripts/rpa/rpa-frota-inventario.sh            # grava e imprime
#       FROTA_SIMULADO=1 scripts/rpa/rpa-frota-inventario.sh   # só imprime, não grava

set -uo pipefail

CONTAINER=${FROTA_CONTAINER:-oficialdata-rpa-1}
REPO=${FROTA_REPO:-/var/www/html/oficialdata}
PADRAO=${FROTA_PADRAO:-rpa}
DESTINO=/dados/app/private/rpa/inventario/frota.json
SIMULADO=${FROTA_SIMULADO:-}

# `container:<id>` → nome do contêiner; vazio para `host`, `bridge`, `none` e afins.
nome_do_namespace() {
  case "${1:-}" in
    container:*) docker inspect "${1#container:}" --format '{{.Name}}' 2>/dev/null | sed 's#^/##' ;;
    *) echo '' ;;
  esac
}

# --- contêineres da frota: nome, serviço do compose, política de restart, volumes de PERFIL ------
# O filtro de perfil é deliberado: `rpa_estado` e `app_storage` são volumes COMPARTILHADOS por
# desenho, e listá-los faria "dois donos no mesmo perfil" acusar a frota toda. Perfil é o que tem
# `perfil` no nome do volume ou no destino da montagem.
conteineres() {
  local primeiro=1 nome servico restart perfis
  echo -n '['
  while read -r nome; do
    [ -z "$nome" ] && continue
    servico=$(docker inspect "$nome" --format '{{index .Config.Labels "com.docker.compose.service"}}' 2>/dev/null)
    restart=$(docker inspect "$nome" --format '{{.HostConfig.RestartPolicy.Name}}' 2>/dev/null)
    perfis=$(docker inspect "$nome" --format '{{range .Mounts}}{{.Name}}|{{.Destination}}{{"\n"}}{{end}}' 2>/dev/null \
      | awk -F'|' '$1 ~ /perfil/ || $2 ~ /perfil/ {if ($1 != "") print $1; else print $2}' \
      | sort -u | awk 'BEGIN{ORS=""}{if(NR>1)printf ",";printf "\"%s\"",$0}')
    # 🔴 Namespace compartilhado: contêiner que divide PID ou rede com outro NÃO abre um segundo
    # Chrome — dirige o primeiro por CDP em 127.0.0.1. Sem isto o auditor lê sidecar como "dois
    # donos no mesmo perfil" e a correção proposta quebraria o CDP (medido no CCC em 03/11).
    # O `inspect` devolve `container:<id>`; aqui o id vira NOME, que é o que o auditor compara.
    pid_de=$(nome_do_namespace "$(docker inspect "$nome" --format '{{.HostConfig.PidMode}}' 2>/dev/null)")
    rede_de=$(nome_do_namespace "$(docker inspect "$nome" --format '{{.HostConfig.NetworkMode}}' 2>/dev/null)")
    [ "$primeiro" = 1 ] || echo -n ','
    primeiro=0
    printf '{"nome":"%s","servico":%s,"restart":"%s","perfis":[%s],"pid_de":%s,"rede_de":%s}' \
      "$nome" "$([ -n "$servico" ] && printf '"%s"' "$servico" || echo null)" "${restart:-?}" "$perfis" \
      "$([ -n "$pid_de" ] && printf '"%s"' "$pid_de" || echo null)" \
      "$([ -n "$rede_de" ] && printf '"%s"' "$rede_de" || echo null)"
  done < <(docker ps --format '{{.Names}}' | grep -i "$PADRAO")
  echo -n ']'
}

# --- scripts que rodam em produção: os `.mjs` soltos em /app MAIS os que estão em EXECUÇÃO -------
# Os em execução são o sinal mais afiado: foi assim que apareceu o `node /tmp/es-pa.mjs` rodando
# com o arquivo já APAGADO do disco (md5 nulo = não há mais o que commitar).
scripts() {
  # 🔴 A lista de EM EXECUÇÃO vem primeiro e o `awk` mantém a primeira aparição de cada caminho:
  # o mesmo arquivo aparece nas duas varreduras (`/app/tjto-atendente.mjs` roda E está solto em
  # /app), e deduplicar na ordem contrária o marcaria "parado" — mentira num campo que o auditor lê.
  docker exec "$CONTAINER" sh -c '
    ps -eo args | tr " " "\n" | grep -E "^/.*\.mjs$" | sort -u | sed "s/^/rodando /"
    for f in /app/*.mjs; do [ -f "$f" ] && echo "parado $f"; done
  ' 2>/dev/null | awk '!visto[$2]++' | while read -r estado caminho; do
    md5=$(docker exec "$CONTAINER" md5sum "$caminho" 2>/dev/null | cut -d' ' -f1)
    printf '{"caminho":"%s","md5":%s,"rodando":%s}\n' \
      "$caminho" "$([ -n "$md5" ] && printf '"%s"' "$md5" || echo null)" \
      "$([ "$estado" = rodando ] && echo true || echo false)"
  done | awk 'BEGIN{ORS="";print "["}{if(NR>1)print ",";print}END{print "]"}'
}

# --- referências que o auditor NÃO alcança de dentro do app-1 -----------------------------------
# 🔴 O `app-1` monta app/, config/, routes/, resources/, database/ e public/*; NÃO monta
# `docker/rpa/{ferramentas,src,testes}` nem o `docker-compose.yml`. Lendo os dois do disco de lá, a
# primeira versão do auditor acusou 33 scripts "fora do repositório" e os 10 contêineres "fora do
# compose" — todos falsos. Então as duas referências viajam NO INVENTÁRIO, colhidas aqui, onde o
# repositório existe.

# Serviços do compose: pelos PERFIS também, senão `docker compose config --services` devolve só os
# três sem perfil (rpa, worker, test e telegram ficariam de fora e pareceriam contêiner à mão).
servicos_compose() {
  python3 -c '
import json, yaml, sys
with open(sys.argv[1]) as f:
    print(json.dumps(list((yaml.safe_load(f) or {}).get("services", {}).keys())))
' "$REPO/docker-compose.yml" 2>/dev/null || echo '[]'
}

# Índice md5 dos `.mjs` versionados, por NOME de arquivo — e por nome porque o arquivo chega ao
# contêiner por `docker cp` para `/app/<nome>.mjs`: o caminho de execução nunca bate com o do repo.
repo_md5() {
  python3 -c '
import glob, hashlib, json, os, sys
raiz = sys.argv[1]
indice = {}
for padrao in ("ferramentas/*.mjs", "src/*.mjs", "src/*/*.mjs", "testes/*.mjs"):
    for caminho in glob.glob(os.path.join(raiz, "docker/rpa", padrao)):
        with open(caminho, "rb") as f:
            indice[os.path.basename(caminho)] = hashlib.md5(f.read()).hexdigest()
print(json.dumps(indice, sort_keys=True))
' "$REPO" 2>/dev/null || echo '{}'
}

json="{\"gerado_em\":\"$(date -u +%Y-%m-%dT%H:%M:%SZ)\",\"conteineres\":$(conteineres),\"scripts\":$(scripts),\"servicos_compose\":$(servicos_compose),\"repo\":$(repo_md5)}"

if ! echo "$json" | python3 -c 'import json,sys; json.load(sys.stdin)' 2>/dev/null; then
  echo "frota-inventario: JSON inválido, nada gravado" >&2
  echo "$json" >&2
  exit 1
fi

echo "$json"

[ -n "$SIMULADO" ] && exit 0

printf '%s' "$json" | docker exec -i -u www-data "$CONTAINER" sh -c "mkdir -p \$(dirname $DESTINO) && cat > $DESTINO.tmp && mv $DESTINO.tmp $DESTINO" \
  && echo "frota-inventario: gravado em $DESTINO" >&2

#!/usr/bin/env bash
set -euo pipefail

# Só instala/inicia o atendente. Nunca reinicia container, Chrome ou gov.br.
SIGEF_REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
SIGEF_CONTAINER="${SIGEF_CONTAINER:-oficialdata-rpa-1}"
SIGEF_DESTINO=/estado/sigef-atendente

if [[ "${1:-status}" == status ]]; then
  docker exec "$SIGEF_CONTAINER" node -e 'const fs=require("fs");const p="/dados/app/rpa/sigef/fila/status.json";if(!fs.existsSync(p))process.exit(1);const s=JSON.parse(fs.readFileSync(p));console.log(JSON.stringify(s));process.exit(Date.now()-s.ts<45000?0:1);'
  exit
fi
if [[ "${1:-}" != iniciar && "${1:-}" != atualizar ]]; then
  echo 'Uso: sigef-atendente.sh status|iniciar|atualizar' >&2
  exit 2
fi

if [[ "${1:-}" == atualizar ]]; then
  docker exec "$SIGEF_CONTAINER" node -e 'const fs=require("fs");const base="/dados/app/rpa/sigef/fila/";try{const s=JSON.parse(fs.readFileSync(base+"status.json"));if(s.ocupado||fs.readdirSync(base+"pedidos").length)throw Error("SIGEF ocupado; aguarde a consulta terminar");const pid=Number(fs.readFileSync(base+"atendente.lock"));if(pid!==s.pid||!fs.readFileSync("/proc/"+pid+"/cmdline","utf8").includes("sigef/atendente.mjs"))throw Error("PID do atendente não conferido");process.kill(pid,"SIGTERM");}catch(e){if(e.code!=="ENOENT"&&e.code!=="ESRCH")throw e;}'
  for SIGEF_ESPERA in {1..30}; do
    if docker exec "$SIGEF_CONTAINER" test ! -e /dados/app/rpa/sigef/fila/atendente.lock; then break; fi
    sleep 0.5
  done
  if ! docker exec "$SIGEF_CONTAINER" test ! -e /dados/app/rpa/sigef/fila/atendente.lock; then
    echo 'Atendente ainda encerrando; nenhum arquivo substituído.' >&2
    exit 1
  fi
fi

if docker exec "$SIGEF_CONTAINER" node -e 'const fs=require("fs");try{const p=Number(fs.readFileSync("/dados/app/rpa/sigef/fila/atendente.lock"));process.kill(p,0);process.exit(0);}catch{process.exit(1);}' ; then
  echo 'Atendente SIGEF já ativo; não iniciar um segundo processo.'
  exit 0
fi
docker exec "$SIGEF_CONTAINER" mkdir -p "$SIGEF_DESTINO/src" "$SIGEF_DESTINO/ferramentas"
docker cp "$SIGEF_REPO_ROOT/docker/rpa/src/sigef" "$SIGEF_CONTAINER:$SIGEF_DESTINO/src/"
docker cp "$SIGEF_REPO_ROOT/docker/rpa/ferramentas/cdp-cru.mjs" "$SIGEF_CONTAINER:$SIGEF_DESTINO/ferramentas/cdp-cru.mjs"
# Relogin sob demanda (21/11/2026): o atendente chama `/estado/sigef-relogin/sigef-relogar.mjs --uma`
# quando um pedido volta SESSAO_EXPIRADA. `cat >` preserva dono e inode.
docker exec -u www-data "$SIGEF_CONTAINER" mkdir -p /estado/sigef-relogin
for arquivo in sigef-relogar.mjs govbr-garantir-sessao.mjs govbr-encadear.mjs govbr-relogar-certificado.mjs cdp-browser-ws.mjs cdp-cru.mjs x11-toque.mjs; do
  docker exec -i -u www-data "$SIGEF_CONTAINER" sh -c "cat > /estado/sigef-relogin/$arquivo" < "$SIGEF_REPO_ROOT/docker/rpa/ferramentas/$arquivo"
done

SIGEF_ENV_TEMP="$(mktemp /tmp/sigef-atendente-env.XXXXXX)"
trap 'rm -f "$SIGEF_ENV_TEMP"' EXIT
python3 - "$SIGEF_REPO_ROOT/.env" "$SIGEF_ENV_TEMP" <<'PY'
import os, sys
from pathlib import Path
key = None
for line in Path(sys.argv[1]).read_text().splitlines():
    if line.startswith('TWOCAPTCHA_KEY='):
        key = line.split('=', 1)[1].strip().strip('"').strip("'")
        break
if not key:
    raise SystemExit('TWOCAPTCHA_KEY ausente; nada iniciado')
os.chmod(sys.argv[2], 0o600)
Path(sys.argv[2]).write_text('TWOCAPTCHA_KEY=' + key + '\n')
PY
docker exec --env-file "$SIGEF_ENV_TEMP" -d "$SIGEF_CONTAINER" sh -c 'exec node /estado/sigef-atendente/src/sigef/atendente.mjs >> /estado/sigef-atendente/atendente.log 2>&1'
echo 'Atendente iniciado; conferir status antes do smoke.'

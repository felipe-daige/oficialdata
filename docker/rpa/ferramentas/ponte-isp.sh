#!/usr/bin/env bash
# Garante a ponte do proxy ISP no rpa-1 (127.0.0.1:18098), usada pelos Chromes com `"proxy": "isp"` no
# `docker/rpa/chromes.json`. Porta já escutando (a ponte do CIB de 24/12, ou esta): sai 0 sem tocar em nada.
# Senão grava a credencial do `.env` (RPA_PROXY_ISP_*) em /estado/ponte-isp/isp.json (0600, www-data) e sobe a ponte.
#
#   ponte-isp.sh garantir
set -euo pipefail
[ "${1:-}" = garantir ] || { echo 'uso: ponte-isp.sh garantir' >&2; exit 2; }
container="${PONTE_ISP_CONTAINER:-oficialdata-rpa-1}"
porta=18098
raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
escutando() { docker exec "$container" node -e "require('net').connect($porta,'127.0.0.1').on('connect',()=>process.exit(0)).on('error',()=>process.exit(1))"; }
if escutando; then exit 0; fi

temp="$(mktemp /tmp/ponte-isp.XXXXXX)"; trap 'rm -f "$temp"' EXIT
python3 - "$raiz/.env" "$temp" <<'PY'
import json, os, sys
from pathlib import Path
env = {}
for linha in Path(sys.argv[1]).read_text().splitlines():
    if linha.startswith('RPA_PROXY_ISP_') and '=' in linha:
        k, v = linha.split('=', 1); env[k] = v.strip().strip('"').strip("'")
faltam = [k for k in ('HOST', 'PORTA', 'USUARIO', 'SENHA') if not env.get('RPA_PROXY_ISP_' + k)]
if faltam: raise SystemExit('RPA_PROXY_ISP_' + '/'.join(faltam) + ' ausente; ponte não subiu')
os.chmod(sys.argv[2], 0o600)
Path(sys.argv[2]).write_text(json.dumps({'host': env['RPA_PROXY_ISP_HOST'], 'porta': int(env['RPA_PROXY_ISP_PORTA']),
    'usuario': env['RPA_PROXY_ISP_USUARIO'], 'senha': env['RPA_PROXY_ISP_SENHA']}))
PY
docker exec -u www-data "$container" mkdir -p /estado/ponte-isp
docker exec -i -u www-data "$container" sh -c 'umask 077; cat > /estado/ponte-isp/isp.json' < "$temp"
docker exec -i -u www-data "$container" sh -c 'cat > /estado/ponte-isp/ponte-isp.mjs' < "$raiz/docker/rpa/ferramentas/ponte-isp.mjs"
docker exec -d -u www-data "$container" sh -c "exec node /estado/ponte-isp/ponte-isp.mjs $porta /estado/ponte-isp/isp.json"
for _ in 1 2 3 4 5 6; do sleep 1; if escutando; then echo "ponte ISP em 127.0.0.1:$porta"; exit 0; fi; done
echo 'ponte ISP não subiu; ver /estado/ponte-isp/ponte-isp.log no rpa-1' >&2; exit 1

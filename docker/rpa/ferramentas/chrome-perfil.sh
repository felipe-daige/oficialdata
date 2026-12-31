#!/usr/bin/env bash
# Relança no MESMO perfil um Chrome de sessão que MORREU (restart do rpa-1, crash). Nunca fecha nem
# recria Chrome vivo: com o perfil em uso, sai 0 sem tocar em nada. O religador do host chama este
# script quando um atendente cai em `sem_chrome` (20/11/2026).
#
#   chrome-perfil.sh <perfil>
#
# Só perfis com `relanca: true` no manifesto (Chromes consentidos, sem porta CDP). O resto sai 3: :92 (eproc, porta
# dinâmica) e :96 (TJTO) têm ritual próprio. Antes de lançar, liga "continuar de onde parou"
# (`session.restore_on_startup=1`): é o que faz o Chrome guardar e restaurar os cookies de sessão, então
# o próximo relançamento volta logado em vez de cair no gov.br.
set -euo pipefail
container="oficialdata-rpa-1"
perfil="${1:?uso: chrome-perfil.sh <perfil>}"
# Tabela no manifesto único `docker/rpa/chromes.json` (só entradas `relanca: true` deste container).
manifesto="$(cd "$(dirname "$0")/.." && pwd)/chromes.json"
read -r display url cdp proxy < <(python3 - "$manifesto" "$perfil" "$container" <<'PY'
import json, sys
for c in json.load(open(sys.argv[1]))["chromes"]:
    if c["perfil"] == sys.argv[2] and c["container"] == sys.argv[3] and c.get("relanca"):
        print(c["display"], c["url"], c.get("cdp", "consentido"), c.get("proxy", "direto")); break
PY
) || true
[ -n "${display:-}" ] || { echo "perfil fora da tabela de relançamento: $perfil" >&2; exit 3; }

if docker exec "$container" sh -c "ps -eo args | grep -q '^/usr/bin/google-chrome .*--user-data-dir=$perfil '"; then
  echo "Chrome de $perfil já está vivo; nada a fazer."
  exit 0
fi
docker exec "$container" test -d "$perfil" || { echo "perfil não existe: $perfil" >&2; exit 1; }

if ! docker exec "$container" pgrep -f "^Xvfb :$display " >/dev/null; then
  # O /tmp sobrevive ao restart do container: trava de Xvfb morto faz o novo recusar o display (21/11/2026).
  docker exec -u www-data "$container" rm -f "/tmp/.X$display-lock" "/tmp/.X11-unix/X$display"
  docker exec -d -u www-data "$container" sh -c "Xvfb :$display -screen 0 1440x900x24 -nolisten tcp >/tmp/xvfb-$display.log 2>&1"
  sleep 2
fi
# `"proxy": "isp"` no manifesto (25/12/2026): o Chrome sai pela ponte local do proxy ISP, e não pelo IP da VPS.
extras=""
if [ "${proxy:-direto}" = isp ]; then
  "$(dirname "$0")/ponte-isp.sh" garantir
  extras=" --proxy-server=http://127.0.0.1:18098 --force-webrtc-ip-handling-policy=disable_non_proxied_udp"
fi
# Trava de outro processo que já morreu (o Chrome recusaria o perfil "em uso por outro computador").
docker exec -u www-data "$container" sh -c "rm -f '$perfil'/Singleton*"
docker exec -u www-data -e PERFIL="$perfil" "$container" node -e '
  const fs = require("fs"); const f = process.env.PERFIL + "/Default/Preferences";
  try {
    const p = JSON.parse(fs.readFileSync(f, "utf8"));
    p.session = { ...(p.session || {}), restore_on_startup: 1 };
    fs.writeFileSync(f + ".tmp", JSON.stringify(p)); fs.renameSync(f + ".tmp", f);
  } catch (e) { console.error("Preferences não ajustado: " + e.message); }'
# `cdp: porta` (Chrome do eproc/SIGEF, 20/11/2026): as flags de sempre dele, com porta de depuração
# efêmera no loopback (o SIGEF lê `DevToolsActivePort` do perfil). O resto: Chrome consentido, sem porta.
# WebGL por swiftshader nos dois: sem ele o captcha do gov.br recusa até resposta certa (20/11/2026).
if [ "${cdp:-}" = porta ]; then
  docker exec -d -u www-data "$container" sh -c "DISPLAY=:$display /usr/bin/google-chrome --user-data-dir=$perfil --remote-debugging-address=127.0.0.1 --remote-debugging-port=0 --no-first-run --no-default-browser-check --disable-background-networking --no-sandbox --disable-setuid-sandbox --disable-dev-shm-usage --disable-blink-features=AutomationControlled --window-size=1440,900 --lang=pt-BR --use-gl=angle --use-angle=swiftshader --enable-unsafe-swiftshader$extras '$url' >/tmp/chrome-$display.log 2>&1"
else
docker exec -d -u www-data "$container" sh -c "DISPLAY=:$display /usr/bin/google-chrome --no-sandbox --disable-dev-shm-usage --no-first-run --no-default-browser-check --disable-blink-features=AutomationControlled --user-data-dir=$perfil --window-size=1440,900 --lang=pt-BR --use-gl=angle --use-angle=swiftshader --enable-unsafe-swiftshader$extras '$url' >/tmp/chrome-$display.log 2>&1"
fi
sleep 5
if docker exec "$container" sh -c "ps -eo args | grep -q '^/usr/bin/google-chrome .*--user-data-dir=$perfil '"; then
  echo "Chrome de $perfil relançado no display :$display."
else
  echo "Chrome de $perfil não subiu; ver /tmp/chrome-$display.log no rpa-1." >&2
  exit 1
fi

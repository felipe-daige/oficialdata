#!/usr/bin/env bash
# Perfil persistente e recursos limitados por fonte. Não autentica nem publica portas.
# Uso: bash preparar-login-isolado.sh identificador https://portal.oficial/
set -euo pipefail
fonte=${1:-}
url=${2:-}
[[ "$fonte" =~ ^[a-z][a-z0-9-]{1,39}$ ]] || { echo 'Identificador inválido' >&2; exit 2; }
[[ "$url" =~ ^https://[a-zA-Z0-9.-]+(/[a-zA-Z0-9_./-]*)?$ ]] || { echo 'URL oficial HTTPS sem parâmetros exigida' >&2; exit 2; }
nome="rpa-humano-$fonte"
volume="rpa-perfil-$fonte"
imagem=felipedaige/oficialdata:rpa-20260923-a-amostra-amd64
# Recusar colisão: não reaproveitar ou sobrescrever sessão já existente.
if docker container inspect "$nome" >/dev/null 2>&1; then
  echo "Container existente: $nome; preservar e inspecionar antes de agir." >&2; exit 3
fi
if docker volume inspect "$volume" >/dev/null 2>&1; then
  echo "Volume existente: $volume; recuperação exige revisão explícita." >&2; exit 3
fi
docker image inspect "$imagem" >/dev/null
docker volume create --label oficialdata.rpa.fonte="$fonte" "$volume" >/dev/null
docker run -d --name "$nome" --label oficialdata.rpa.fonte="$fonte" \
  --label oficialdata.rpa.modo=humano-isolado \
  --network bridge --memory 1g --cpus 1 --pids-limit 256 --shm-size 256m \
  --mount "type=volume,src=$volume,dst=/estado" \
  --entrypoint /bin/sh "$imagem" -c 'sleep infinity' >/dev/null
docker exec -u root "$nome" sh -c 'mkdir -p /estado/sessao; chown www-data:www-data /estado/sessao; chmod 700 /estado/sessao'
docker exec -d -u www-data "$nome" Xvfb :94 -screen 0 1440x900x24 -nolisten tcp
for tentativa in {1..20}; do
  if docker exec "$nome" test -S /tmp/.X11-unix/X94; then break; fi
  sleep 0.25
done
docker exec "$nome" test -S /tmp/.X11-unix/X94
docker exec -d -u www-data -e DISPLAY=:94 "$nome" sh -c \
  'exec google-chrome --no-sandbox --no-first-run --no-default-browser-check --user-data-dir=/estado/sessao/perfil --window-size=1440,900 --lang=pt-BR "$1" > /estado/sessao/chrome.log 2>&1' sh "$url"
echo "Preparado: $nome; perfil persistente: $volume; sem CDP, proxy, VNC ou porta publicada."
echo 'Limites: 1 CPU e 1GiB; não representam reserva exclusiva. Sem reinício automático nesta fase humana.'

#!/bin/sh
# Sobe UMA tela virtual fixa (:99) para o contêiner inteiro, e não só para o processo do CMD.
#
# 🔴 Por que não `xvfb-run`: ele sorteia um display e o exporta apenas para o comando que embrulha.
# Qualquer `docker exec` posterior — sonda, teste, depuração — nasce sem `DISPLAY` e o chromium
# morre com "Missing X server", que parece bug de código e não é. Com display fixo + `ENV DISPLAY`,
# todo processo do contêiner enxerga a mesma tela.
#
# Headful sob Xvfb não é preferência: headless entrega `screen` 800×600 e contexto WebGL nulo — as
# duas marcas de maior peso da escada anti-detecção (docs/plataforma/rpa/README.md).
set -e

# 🔴 O teste é o PROCESSO vivo, não o socket no disco.
#
# `docker stop` + `docker start` mata o Xvfb mas PRESERVA o filesystem do container — e
# `/tmp/.X11-unix/X99` continua lá, órfão. Com o teste antigo (`[ ! -e ... ]`) o entrypoint concluía
# "a tela já existe", pulava o Xvfb, e todo chromium subia com
# `Missing X server or $DISPLAY` / `The platform failed to initialize`.
#
# Medido em 2026-09-03 no nó da CND Federal, mas vale para o contêiner de produção do mesmo jeito:
# um `docker stop`/`start` do `oficialdata-rpa-1` deixaria ONR e JUCER cegos, com um erro que parece
# defeito do puppeteer e é falta de tela. `docker run` novo não reproduzia — só o restart.
#
# `pgrep -f "Xvfb :99"` responde a pergunta certa. O socket órfão é removido antes, senão o Xvfb
# recusa subir alegando que o display já está em uso.
if ! pgrep -f "Xvfb :99" >/dev/null 2>&1; then
  rm -f /tmp/.X11-unix/X99 /tmp/.X99-lock
  Xvfb :99 -screen 0 1920x1080x24 -nolisten tcp >/dev/null 2>&1 &
  # A tela leva alguns décimos para existir; o chromium que chega antes falha no lançamento.
  for _ in 1 2 3 4 5 6 7 8 9 10; do
    [ -e /tmp/.X11-unix/X99 ] && break
    sleep 0.3
  done
fi

exec "$@"

#!/usr/bin/env bash
#
# Login humano via VNC — mecanismo REUSÁVEL, não é só do TJSP.
#
# Todo alvo atrás do GOV.BR (ou de qualquer login que a gente não deve automatizar) precisa do
# MESMO ritual: Chrome honesto num display isolado do de produção, x11vnc pra um humano ver e
# clicar, porta aberta só pro IP de quem vai logar. Documentado (a mão, sujeito a erro) em
# docs/plataforma/rpa/playbook-rpa-novo.md §1.1.1 — este script é essa receita, executável.
#
# Roda no HOST (onde o `docker exec` já alcança o container do RPA), nunca dentro do container.
#
# Uso:
#   ./login-humano-vnc.sh abrir  --rotulo tjsp-eproc --url https://certidoes.tjsp.jus.br [--container oficialdata-rpa-1]
#   ./login-humano-vnc.sh fechar --rotulo tjsp-eproc [--container oficialdata-rpa-1]
#
# `abrir` imprime o IP do container, a porta VNC e a senha, MAIS os dois comandos iptables prontos
# pra colar (DNAT + regra em DOCKER-USER) — mas NÃO os executa: abrir porta de entrada é bloqueado
# pelo classificador de permissão do Claude Code ("External Ingress Tunnel"), de propósito. Quem
# roda esses dois comandos é sempre um humano com shell no host.
#
# ⚠️ Só GET/leitura, nunca protocola nada. É o operador que decide o que fazer depois de logado.

set -euo pipefail

ACAO="${1:-}"
CONTAINER="oficialdata-rpa-1"
ROTULO=""
URL_ALVO=""
PORTA_VNC=""

uso() {
  echo "uso: $0 {abrir|fechar} --rotulo NOME [--url URL] [--container NOME] [--porta PORTA_VNC]" >&2
  exit 1
}

[ -n "$ACAO" ] || uso
shift || true

while [ $# -gt 0 ]; do
  case "$1" in
    --rotulo) ROTULO="$2"; shift 2 ;;
    --url) URL_ALVO="$2"; shift 2 ;;
    --container) CONTAINER="$2"; shift 2 ;;
    --porta) PORTA_VNC="$2"; shift 2 ;;
    *) echo "opção desconhecida: $1" >&2; uso ;;
  esac
done

[ -n "$ROTULO" ] || uso
# Só [a-z0-9-]: o rótulo vira nome de diretório e de display — nunca aceitar o que o operador
# digitar sem filtrar.
[[ "$ROTULO" =~ ^[a-z0-9-]+$ ]] || { echo "rótulo deve ser [a-z0-9-]" >&2; exit 1; }

DIR_ESTADO="/tmp/login-humano-${ROTULO}"

abrir() {
  [ -n "$URL_ALVO" ] || { echo "--url é obrigatório em 'abrir'" >&2; exit 1; }

  echo "== instalando x11vnc (idempotente, efêmero — some no próximo recreate do container) ==" >&2
  docker exec -u root "$CONTAINER" sh -c '
    command -v x11vnc >/dev/null 2>&1 || { apt-get update -qq && apt-get install -y --no-install-recommends x11vnc; }
  ' >&2

  # Display isolado: varre :90..:99 pegando o primeiro livre. Nunca reusa o :99 de produção.
  DISPLAY_NUM=$(docker exec "$CONTAINER" sh -c '
    for n in 90 91 92 93 94 95 96 97 98; do
      if ! pgrep -f "Xvfb :$n " >/dev/null 2>&1; then echo "$n"; break; fi
    done
  ')
  [ -n "$DISPLAY_NUM" ] || { echo "nenhum display livre entre :90-:98" >&2; exit 1; }

  # Porta VNC: usa a informada, ou escolhe a partir de 5901 evitando as já ocupadas.
  if [ -z "$PORTA_VNC" ]; then
    PORTA_VNC=$(docker exec "$CONTAINER" sh -c '
      for p in 5901 5902 5903 5904 5905; do
        if ! pgrep -f "x11vnc.*-rfbport $p" >/dev/null 2>&1; then echo "$p"; break; fi
      done
    ')
  fi
  [ -n "$PORTA_VNC" ] || { echo "nenhuma porta VNC livre" >&2; exit 1; }

  SENHA=$(docker exec "$CONTAINER" sh -c "tr -dc 'A-Za-z0-9' </dev/urandom | head -c14" 2>/dev/null)

  echo "== subindo Xvfb :$DISPLAY_NUM isolado ==" >&2
  docker exec -d -u www-data "$CONTAINER" sh -c "Xvfb :$DISPLAY_NUM -screen 0 1440x900x24 -nolisten tcp"
  sleep 1

  echo "== abrindo Chrome honesto (spawn puro, sem puppeteer.launch) em $URL_ALVO ==" >&2
  # Mesma receita anti-detecção do docker/rpa/src/cnd-federal/emissao.js: sem --enable-automation,
  # WebGL via swiftshader (senão getContext('webgl') vem NULL sob Xvfb), --enable-automation FORA.
  docker exec -d -u www-data "$CONTAINER" sh -c "
    mkdir -p ${DIR_ESTADO}
    DISPLAY=:${DISPLAY_NUM} /usr/bin/google-chrome \
      --no-sandbox --disable-dev-shm-usage --no-first-run --no-default-browser-check \
      --disable-blink-features=AutomationControlled \
      --remote-debugging-address=127.0.0.1 --remote-debugging-port=0 \
      --user-data-dir=${DIR_ESTADO}/perfil --window-size=1440,900 --lang=pt-BR \
      --use-gl=angle --use-angle=swiftshader --enable-unsafe-swiftshader \
      '${URL_ALVO}'
  "
  sleep 2

  echo "== configurando senha do VNC ==" >&2
  docker exec -u root "$CONTAINER" sh -c "mkdir -p ${DIR_ESTADO} && x11vnc -storepasswd '${SENHA}' ${DIR_ESTADO}/senha" >&2

  echo "== subindo x11vnc na porta $PORTA_VNC (-noshm: MIT-SHM falha em container) ==" >&2
  docker exec -u root "$CONTAINER" sh -c "
    x11vnc -display :${DISPLAY_NUM} -noshm -rfbauth ${DIR_ESTADO}/senha -rfbport ${PORTA_VNC} \
      -listen 0.0.0.0 -forever -shared -o ${DIR_ESTADO}/vnc.log -bg
  " >&2

  # Grava o display usado NESTE rótulo — `fechar` lê daqui em vez de adivinhar, essencial quando
  # dois logins (TJSP + TJSC, por exemplo) correm em paralelo em displays diferentes.
  docker exec "$CONTAINER" sh -c "echo ${DISPLAY_NUM} > ${DIR_ESTADO}/display"

  IP_CONTAINER=$(docker inspect "$CONTAINER" --format '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}')
  PORTA_CDP=$(docker exec "$CONTAINER" sh -c "cat ${DIR_ESTADO}/perfil/DevToolsActivePort 2>/dev/null | head -1")

  cat <<RESUMO

=== Pronto. Repasse isto pra quem vai logar (nunca pro chat público) ===

Rótulo:        $ROTULO
Container:     $CONTAINER ($IP_CONTAINER)
Display:       :$DISPLAY_NUM
Porta VNC:     $PORTA_VNC
Senha VNC:     $SENHA
Porta CDP:     $PORTA_CDP   (uso interno, pra extrair cookies depois — não repassar)

Regras de firewall (rode você mesmo — abrir porta de entrada é bloqueado pro agente):

  iptables -t nat -I PREROUTING -i eth0 -p tcp -s <SEU_IP> --dport $PORTA_VNC -j DNAT --to-destination $IP_CONTAINER:$PORTA_VNC
  iptables -I DOCKER-USER -p tcp -s <SEU_IP> -d $IP_CONTAINER --dport $PORTA_VNC -j ACCEPT

No TightVNC/RealVNC Viewer: Remote Host = <IP_PUBLICO_DO_SERVIDOR>:$PORTA_VNC
(Se o túnel SSH -L do Windows falhar de forma estranha, é sabido — pule direto pra abrir a porta
acima, é o caminho que sempre funcionou até aqui.)

Depois de logar, encerre com:
  ./login-humano-vnc.sh fechar --rotulo $ROTULO --container $CONTAINER
RESUMO
}

fechar() {
  echo "== derrubando x11vnc, Chrome e Xvfb de '$ROTULO' ==" >&2
  DISPLAY_NUM=$(docker exec "$CONTAINER" sh -c "cat ${DIR_ESTADO}/display 2>/dev/null" || true)

  docker exec -u root "$CONTAINER" sh -c "
    pkill -f 'x11vnc.*${DIR_ESTADO}' 2>/dev/null || true
    pkill -f \"user-data-dir=${DIR_ESTADO}/perfil\" 2>/dev/null || true
  "
  sleep 1

  if [ -n "$DISPLAY_NUM" ]; then
    # Lido do arquivo gravado em 'abrir' — nunca adivinha, essencial com logins em paralelo
    # (TJSP e TJSC, por exemplo) em displays diferentes.
    docker exec -u root "$CONTAINER" sh -c "
      pid=\$(pgrep -f 'Xvfb :${DISPLAY_NUM} ' || true)
      [ -n \"\$pid\" ] && kill -9 \"\$pid\" 2>/dev/null || true
    "
  else
    echo "aviso: ${DIR_ESTADO}/display não encontrado — Xvfb isolado NÃO foi derrubado, confira manualmente" >&2
  fi

  echo "Lembrete: remova a regra de iptables que você adicionou na abertura (DNAT + DOCKER-USER)." >&2
}

case "$ACAO" in
  abrir) abrir ;;
  fechar) fechar ;;
  *) uso ;;
esac

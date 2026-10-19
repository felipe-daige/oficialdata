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
#   ./login-humano-vnc.sh encadear --rotulo tjsp-eproc --alvos eproc,juntas [--espera 180]
#   ./login-humano-vnc.sh fechar --rotulo tjsp-eproc [--so-vnc] [--container oficialdata-rpa-1]
#   ./login-humano-vnc.sh sonda  --rotulo govbr [--intervalo 10]      # inicia (arquiva medição anterior)
#   ./login-humano-vnc.sh sonda-status --rotulo govbr                  # resumo + últimas leituras
#   ./login-humano-vnc.sh sonda-parar  --rotulo govbr
#   ./login-humano-vnc.sh manter --rotulo govbr --alvos jucees,jucemg [--intervalo 5] [--relogar jucees]   # keep-alive das juntas
#   ./login-humano-vnc.sh manter-status --rotulo govbr
#   ./login-humano-vnc.sh manter-parar  --rotulo govbr
#   ./login-humano-vnc.sh atendente --rotulo govbr         # consulta IE no CCC a pedido do Laravel
#   ./login-humano-vnc.sh atendente-status --rotulo govbr
#   ./login-humano-vnc.sh atendente-parar  --rotulo govbr
#   ./login-humano-vnc.sh atendente --rotulo govbr --qual mte   # certidão do MTE (eProcesso SIT)
#
# `atendente` (2026-09-24): consome `storage/app/private/rpa/ccc/pedidos` e consulta o CCC na aba
# logada do Chrome de `abrir` — o cookie nunca sai do Chrome. Pré-requisito: `encadear --alvos ccc`
# e o `ccc` no `manter`. Lógica em `ccc-atendente.mjs`; doc em docs/provedores/sefaz-rs/sintegra.md.
#
# `manter` (2026-09-24): o gov.br morre em ~90 min e ping não o renova; o que dura é a sessão da
# APLICAÇÃO mantida viva. Visita a tela de certidão de cada junta a cada N min no Chrome de `abrir`,
# reentra sozinho pelo Keycloak/SSO da junta quando dá, e marca CAIU quando só o gov.br resolveria.
# Lógica em `govbr-manter.mjs` (+ catálogo de `govbr-encadear.mjs`); estado em
# `/estado/govbr-manter/status.json`. Eproc fica de fora: tem `tjsp-eproc:sessao-manter`.
#
# `sonda` (2026-09-23): mede quanto a sessão do gov.br do Chrome de `abrir` sobrevive — visita
# `contas.acesso.gov.br` a cada N min numa aba própria, sem tocar tribunal. Lógica em
# `govbr-sonda.mjs`; medições em `/estado/govbr-sonda/medicoes.jsonl` (volume do rpa-1). Para ela
# seguir medindo depois do login, feche SÓ o VNC: `fechar --so-vnc` mantém Chrome e Xvfb de pé.
#
# `encadear` (2026-09-23): com o Chrome de `abrir` logado no gov.br, percorre os alvos na MESMA aba
# e aproveita o SSO — um login humano abre todos. Lógica e catálogo de alvos em
# `govbr-encadear.mjs`, enviado ao container por STDIN (sem rebuild nem restart do rpa-1). Ele nunca
# mexe na tela do gov.br: quando um alvo pede login, 2FA ou o "Autorizar" do 1º acesso, avisa e
# espera o humano agir no VNC. Alvos com manutenção de sessão (eproc TJSP/TJSC) têm o jar importado.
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
ALVOS=""
ESPERA="180"
INTERVALO="10"
RELOGAR=""
SO_VNC=""
QUAL="ccc"
BROWSER_WS_PERFIL=""

uso() {
  echo "uso: $0 {abrir|encadear|sonda|sonda-status|sonda-parar|manter|manter-status|manter-parar|atendente|atendente-status|atendente-parar|fechar} --rotulo NOME [--url URL] [--alvos LISTA] [--espera SEG] [--container NOME] [--porta PORTA_VNC]" >&2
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
    --alvos) ALVOS="$2"; shift 2 ;;
    --espera) ESPERA="$2"; shift 2 ;;
    --intervalo) INTERVALO="$2"; shift 2 ;;
    --relogar) RELOGAR="$2"; shift 2 ;;
    --so-vnc) SO_VNC=1; shift ;;
    --qual) QUAL="$2"; shift 2 ;;
    --browser-ws-perfil) BROWSER_WS_PERFIL="$2"; shift 2 ;;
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

encadear() {
  [ -n "$ALVOS" ] || { echo "--alvos é obrigatório em 'encadear' (ex.: eproc,juntas ou tjsp,jucees,jucemg)" >&2; exit 1; }
  [[ "$ALVOS" =~ ^[a-z0-9,-]+$ ]] || { echo "--alvos deve ser [a-z0-9,-]" >&2; exit 1; }
  [[ "$ESPERA" =~ ^[0-9]+$ ]] || { echo "--espera deve ser número de segundos" >&2; exit 1; }

  PORTA_CDP=$(docker exec "$CONTAINER" sh -c "head -1 ${DIR_ESTADO}/perfil/DevToolsActivePort 2>/dev/null" || true)
  [ -n "$PORTA_CDP" ] || { echo "Chrome de '$ROTULO' não encontrado — rode 'abrir' antes" >&2; exit 1; }

  copiar_ferramentas
  echo "== encadeando SSO em: $ALVOS (acompanhe no VNC; espera até ${ESPERA}s por alvo) ==" >&2
  docker exec -u www-data -w /app "$CONTAINER" \
    node "${DIR_MANTER}/govbr-encadear.mjs" --encadear --porta "$PORTA_CDP" --alvos "$ALVOS" --espera "$ESPERA"
}

DIR_SONDA="/estado/govbr-sonda"
# `[s]onda.mjs` casa o node da sonda e NUNCA a linha do próprio `sh -c` que carrega o padrão —
# sem o colchete o pkill mataria o shell antes de ele copiar o script.
PADRAO_SONDA="govbr-sonda/[s]onda.mjs"

sonda() {
  [[ "$INTERVALO" =~ ^[0-9]+$ ]] || { echo "--intervalo deve ser minutos" >&2; exit 1; }
  PORTA_CDP=$(docker exec "$CONTAINER" sh -c "head -1 ${DIR_ESTADO}/perfil/DevToolsActivePort 2>/dev/null" || true)
  [ -n "$PORTA_CDP" ] || { echo "Chrome de '$ROTULO' não encontrado — rode 'abrir' e faça o login antes" >&2; exit 1; }

  SCRIPT="$(cd "$(dirname "$0")" && pwd)/govbr-sonda.mjs"
  # Uma sonda por vez; a medição anterior é arquivada com carimbo, nunca apagada.
  # O pkill vai SOZINHO: a chamada seguinte carrega o caminho do script, e casaria com o padrão.
  docker exec -u www-data "$CONTAINER" sh -c "pkill -f '${PADRAO_SONDA}' 2>/dev/null || true"
  docker exec -i -u www-data "$CONTAINER" sh -c "
    mkdir -p ${DIR_SONDA}
    [ -f ${DIR_SONDA}/medicoes.jsonl ] && mv ${DIR_SONDA}/medicoes.jsonl ${DIR_SONDA}/medicoes-\$(date +%Y%m%d-%H%M%S).jsonl
    cat > ${DIR_SONDA}/sonda.mjs
    [ -s ${DIR_SONDA}/sonda.mjs ] || { echo 'script da sonda chegou vazio' >&2; exit 1; }
  " < "$SCRIPT"
  docker exec -d -u www-data -w /app "$CONTAINER" sh -c \
    "node ${DIR_SONDA}/sonda.mjs --executar --porta ${PORTA_CDP} --intervalo ${INTERVALO} >> ${DIR_SONDA}/sonda.log 2>&1"
  sleep 3
  docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_SONDA}' >/dev/null" \
    && echo "sonda rodando a cada ${INTERVALO} min; acompanhe com: $0 sonda-status --rotulo $ROTULO" >&2 \
    || { echo "sonda não subiu — veja ${DIR_SONDA}/sonda.log no container" >&2; exit 1; }
}

sonda_status() {
  docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_SONDA}' >/dev/null && echo 'processo: rodando' || echo 'processo: parado'"
  docker exec -w /app "$CONTAINER" sh -c "[ -f ${DIR_SONDA}/sonda.mjs ] && node ${DIR_SONDA}/sonda.mjs --resumo || echo 'nenhuma sonda instalada'"
  echo "-- últimas leituras --"
  docker exec "$CONTAINER" sh -c "tail -5 ${DIR_SONDA}/medicoes.jsonl 2>/dev/null | cut -c1-200"
}

sonda_parar() {
  docker exec -u www-data "$CONTAINER" sh -c "pkill -f '${PADRAO_SONDA}' 2>/dev/null && echo 'sonda parada' || echo 'nenhuma sonda rodando'"
}

DIR_MANTER="/estado/govbr-manter"

# As ferramentas moram lado a lado em /estado (volume): `manter.mjs` e o encadeamento importam o
# catálogo e o `cdp-cru.mjs` por caminho relativo. Copiadas a cada uso, então editar no host basta.
copiar_ferramentas() {
  AQUI="$(cd "$(dirname "$0")" && pwd)"
  docker exec -u www-data "$CONTAINER" sh -c "mkdir -p ${DIR_MANTER}"
  for f in govbr-encadear.mjs govbr-manter.mjs cdp-cru.mjs govbr-relogar.mjs jucees-pedido.mjs; do
    destino=$([ "$f" = govbr-manter.mjs ] && echo manter.mjs || echo "$f")
    docker exec -i -u www-data "$CONTAINER" sh -c "cat > ${DIR_MANTER}/${destino} && [ -s ${DIR_MANTER}/${destino} ]" < "$AQUI/$f" \
      || { echo "falha ao copiar $f" >&2; exit 1; }
  done
}
PADRAO_MANTER="govbr-manter/[m]anter.mjs"

manter() {
  [ -n "$ALVOS" ] || { echo "--alvos é obrigatório em 'manter' (ex.: jucees,jucemg ou juntas)" >&2; exit 1; }
  [[ "$ALVOS" =~ ^[a-z0-9,-]+$ ]] || { echo "--alvos deve ser [a-z0-9,-]" >&2; exit 1; }
  [[ "$INTERVALO" =~ ^[0-9]+$ ]] || { echo "--intervalo deve ser minutos" >&2; exit 1; }
  PORTA_CDP=$(docker exec "$CONTAINER" sh -c "head -1 ${DIR_ESTADO}/perfil/DevToolsActivePort 2>/dev/null" || true)
  [ -n "$PORTA_CDP" ] || { echo "Chrome de '$ROTULO' não encontrado — rode 'abrir', logue e 'encadear' antes" >&2; exit 1; }

  # Não substituir manutenção de outra tarefa/perfil silenciosamente.
  if docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_MANTER}' >/dev/null"; then
    echo "keep-alive já está rodando; confira manter-status e coordene qualquer alteração antes de parar" >&2
    exit 1
  fi
  copiar_ferramentas
  # --relogar (2026-10-05): alvo que cai reloga o gov.br sozinho pelo e-CNPJ (govbr-relogar.mjs).
  # A chave do 2Captcha sai do .env do projeto e vai só para o ambiente deste processo.
  [[ "$RELOGAR" =~ ^[a-z0-9,]*$ ]] || { echo "--relogar deve ser [a-z0-9,]" >&2; exit 1; }
  CHAVE_2C=""
  if [ -n "$RELOGAR" ]; then
    CHAVE_2C=$(grep '^TWOCAPTCHA_KEY=' "$(cd "$(dirname "$0")/../../.." && pwd)/.env" | cut -d= -f2- | tr -d "\"'")
    [ -n "$CHAVE_2C" ] || { echo "--relogar exige TWOCAPTCHA_KEY no .env" >&2; exit 1; }
  fi
  docker exec -d -u www-data -w /app -e TWOCAPTCHA_KEY="$CHAVE_2C" "$CONTAINER" sh -c \
    "node ${DIR_MANTER}/manter.mjs --manter --porta ${PORTA_CDP} --perfil ${DIR_ESTADO}/perfil --alvos ${ALVOS} --intervalo ${INTERVALO}${RELOGAR:+ --relogar ${RELOGAR}} >> ${DIR_MANTER}/manter.log 2>&1"
  sleep 3
  docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_MANTER}' >/dev/null" \
    && echo "keep-alive rodando a cada ${INTERVALO} min em: ${ALVOS}; acompanhe com: $0 manter-status --rotulo $ROTULO" >&2 \
    || { echo "keep-alive não subiu — veja ${DIR_MANTER}/manter.log no container" >&2; exit 1; }
}

manter_status() {
  docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_MANTER}' >/dev/null && echo 'processo: rodando' || echo 'processo: parado'"
  docker exec "$CONTAINER" sh -c "cat ${DIR_MANTER}/status.json 2>/dev/null || echo 'sem medição ainda'"
  echo "-- log --"
  docker exec "$CONTAINER" sh -c "tail -5 ${DIR_MANTER}/manter.log 2>/dev/null"
}

manter_parar() {
  docker exec -u www-data "$CONTAINER" sh -c "pkill -f '${PADRAO_MANTER}' 2>/dev/null && echo 'keep-alive parado' || echo 'nenhum keep-alive rodando'"
}

# `--qual` escolhe o atendente (2026-09-28): `ccc` (padrão) ou `mte` (certidão do MTE, eProcesso da
# SIT — docs/provedores/mte/mte-certidao.md). Cada um tem diretório, processo e fila próprios.
case "$QUAL" in
  ccc|mte) ;;
  *) echo "--qual deve ser ccc ou mte" >&2; exit 1 ;;
esac
DIR_ATENDENTE="/estado/${QUAL}-atendente"
PADRAO_ATENDENTE="${QUAL}-atendente/[a]tendente.mjs"

# `--browser-ws-perfil DIR` (2026-10-19): Chrome aberto SEM porta de automação, com a depuração
# remota ligada à mão em `chrome://inspect` (só o websocket do browser; `/json/*` dá 404). O
# atendente fala com ele por `cdp-browser-ws.mjs` e cada conexão nova pede o "Permitir" humano no
# próprio Chrome. Usado com o perfil logado em 19/10 (`/tmp/govbr-diagnostico-20261019/perfil`).
atendente() {
  PERFIL_CDP="${BROWSER_WS_PERFIL:-${DIR_ESTADO}/perfil}"
  [[ "$PERFIL_CDP" =~ ^/[A-Za-z0-9._/-]+$ ]] || { echo "perfil inválido" >&2; exit 1; }
  PORTA_CDP=$(docker exec "$CONTAINER" sh -c "head -1 ${PERFIL_CDP}/DevToolsActivePort 2>/dev/null" || true)
  [ -n "$PORTA_CDP" ] || { echo "Chrome de '$ROTULO' não encontrado — rode 'abrir', logue e 'encadear --alvos ${QUAL}' antes" >&2; exit 1; }
  AQUI="$(cd "$(dirname "$0")" && pwd)"
  docker exec -u www-data "$CONTAINER" sh -c "pkill -f '${PADRAO_ATENDENTE}' 2>/dev/null || true"
  docker exec -u www-data "$CONTAINER" sh -c "mkdir -p ${DIR_ATENDENTE}"
  docker exec -i -u www-data "$CONTAINER" sh -c "cat > ${DIR_ATENDENTE}/atendente.mjs && [ -s ${DIR_ATENDENTE}/atendente.mjs ]" < "$AQUI/${QUAL}-atendente.mjs" \
    || { echo "falha ao copiar ${QUAL}-atendente.mjs" >&2; exit 1; }
  # O do MTE fala CDP cru (o `puppeteer.connect` trava no Chrome 153): vai junto o cliente.
  docker exec -i -u www-data "$CONTAINER" sh -c "cat > ${DIR_ATENDENTE}/cdp-cru.mjs" < "$AQUI/cdp-cru.mjs" \
    || { echo "falha ao copiar cdp-cru.mjs" >&2; exit 1; }
  docker exec -i -u www-data "$CONTAINER" sh -c "cat > ${DIR_ATENDENTE}/cdp-browser-ws.mjs" < "$AQUI/cdp-browser-ws.mjs" \
    || { echo "falha ao copiar cdp-browser-ws.mjs" >&2; exit 1; }
  EXTRA_WS=""
  [ -n "$BROWSER_WS_PERFIL" ] && EXTRA_WS="--browser-ws-perfil ${BROWSER_WS_PERFIL}"
  docker exec -d -u www-data -w /app "$CONTAINER" sh -c \
    "node ${DIR_ATENDENTE}/atendente.mjs --atender --porta ${PORTA_CDP} ${EXTRA_WS} >> ${DIR_ATENDENTE}/atendente.log 2>&1"
  sleep 3
  docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_ATENDENTE}' >/dev/null" \
    && echo "atendente ${QUAL} rodando; acompanhe com: $0 atendente-status --rotulo $ROTULO --qual ${QUAL}" >&2 \
    || { echo "atendente não subiu — veja ${DIR_ATENDENTE}/atendente.log no container" >&2; exit 1; }
}

atendente_status() {
  docker exec "$CONTAINER" sh -c "pgrep -f '${PADRAO_ATENDENTE}' >/dev/null && echo 'processo: rodando' || echo 'processo: parado'"
  docker exec "$CONTAINER" sh -c "cat ${DIR_ATENDENTE}/status.json 2>/dev/null || echo 'sem batimento ainda'"
  echo; echo "-- log --"
  docker exec "$CONTAINER" sh -c "tail -5 ${DIR_ATENDENTE}/atendente.log 2>/dev/null"
}

atendente_parar() {
  docker exec -u www-data "$CONTAINER" sh -c "pkill -f '${PADRAO_ATENDENTE}' 2>/dev/null && echo 'atendente parado' || echo 'nenhum atendente rodando'"
}

fechar() {
  if [ -n "$SO_VNC" ]; then
    # Só a porta de entrada do humano. Chrome e Xvfb ficam — a sonda e o encadeamento usam o CDP.
    echo "== derrubando SÓ o x11vnc de '$ROTULO' (Chrome e Xvfb seguem de pé) ==" >&2
    docker exec -u root "$CONTAINER" sh -c "pkill -f '[x]11vnc.*${DIR_ESTADO}' 2>/dev/null || true"
    echo "Lembrete: remova a regra de iptables que você adicionou na abertura (DNAT + DOCKER-USER)." >&2
    return
  fi
  echo "== derrubando x11vnc, Chrome e Xvfb de '$ROTULO' ==" >&2
  DISPLAY_NUM=$(docker exec "$CONTAINER" sh -c "cat ${DIR_ESTADO}/display 2>/dev/null" || true)

  docker exec -u root "$CONTAINER" sh -c "
    # Colchete no 1º caractere: o padrão casa o processo-alvo e nunca a linha deste próprio sh -c
    # (sem ele o 1º pkill matava o shell e o Chrome ficava de pé).
    pkill -f '[x]11vnc.*${DIR_ESTADO}' 2>/dev/null || true
    pkill -f \"[u]ser-data-dir=${DIR_ESTADO}/perfil\" 2>/dev/null || true
  "
  sleep 1

  if [ -n "$DISPLAY_NUM" ]; then
    # Lido do arquivo gravado em 'abrir' — nunca adivinha, essencial com logins em paralelo
    # (TJSP e TJSC, por exemplo) em displays diferentes.
    docker exec -u root "$CONTAINER" sh -c "
      pid=\$(pgrep -f '[X]vfb :${DISPLAY_NUM} ' || true)
      [ -n \"\$pid\" ] && kill -9 \"\$pid\" 2>/dev/null || true
    "
  else
    echo "aviso: ${DIR_ESTADO}/display não encontrado — Xvfb isolado NÃO foi derrubado, confira manualmente" >&2
  fi

  echo "Lembrete: remova a regra de iptables que você adicionou na abertura (DNAT + DOCKER-USER)." >&2
}

case "$ACAO" in
  abrir) abrir ;;
  encadear) encadear ;;
  sonda) sonda ;;
  sonda-status) sonda_status ;;
  sonda-parar) sonda_parar ;;
  manter) manter ;;
  manter-status) manter_status ;;
  manter-parar) manter_parar ;;
  atendente) atendente ;;
  atendente-status) atendente_status ;;
  atendente-parar) atendente_parar ;;
  fechar) fechar ;;
  *) uso ;;
esac

#!/usr/bin/env bash
#
# Refotografa as telas do produto que a home usa: os três banners de "Uma base, três operações" e
# o recorte de celular da vitrine de consultas.
#
# Roda no HOST, não no container: o chromium e o node vivem aqui, e o artisan lá dentro. A parte
# que só o Laravel sabe fazer — abrir sessão autenticada e limpar o que sobra — está em
# `php artisan landing:captura-sessao`, chamado por docker exec.
#
#   ./scripts/landing-capturas/capturar.sh [--manter-chromium]
#
# Pré-requisitos:
#   - conta demo semeada:  docker exec oficialdata-app-1 php artisan db:seed --class=VideoDemoSeeder
#   - módulo `ws` do node: instalado em node_modules ao lado deste script (npm i ws)
#
# 🔴 O recorte NÃO é digitado: `medir.js` devolve o retângulo de cada card e o clip sai daí. As três
# visões têm a mesma estrutura de página, então medir é o que garante os três banners na mesma
# escala — recorte diferente por card foi o defeito que motivou esta receita
# (docs/produtos/landing/handoff-banners.md).
#
# 🔴 Cada banner sai DUAS vezes, uma por viewport. Fotografar só o desktop e deixar o CSS espremer
# a captura larga num quadro de celular foi o defeito de 2026-08-19: o gráfico do contador perdia
# os dois últimos meses e o seletor, e as duas listas perdiam os selos, que moram na direita. Quem
# corta é o `object-fit: cover` — nenhum ajuste de zoom devolve pixel que não está no arquivo. O
# remédio é fotografar o painel no viewport de celular, onde o PRÓPRIO produto se reorganiza.
set -euo pipefail

AQUI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
RAIZ="$(cd "$AQUI/../.." && pwd)"
DESTINO="$RAIZ/public/images/landing"
CONTAINER="${CONTAINER:-oficialdata-app-1}"
PORTA="${CDP_PORT:-9333}"
PERFIL="$(mktemp -d)"
MANTER_CHROMIUM=0
[[ "${1:-}" == "--manter-chromium" ]] && MANTER_CHROMIUM=1

ESPERA_MS=7000

if [[ ! -d "$AQUI/node_modules/ws" ]]; then
    echo "erro: falta o módulo 'ws'. Rode: (cd '$AQUI' && npm i ws)" >&2
    exit 1
fi

limpar() {
    local codigo=$?

    if [[ $MANTER_CHROMIUM -eq 0 ]]; then
        pkill -f "user-data-dir=$PERFIL" 2>/dev/null || true
        # O chromium ainda está gravando o perfil quando o sinal chega; apagar por baixo dele
        # faz o `rm` falhar com "Directory not empty" e derrubar o código de saída do script.
        for _ in $(seq 1 20); do
            pgrep -f "user-data-dir=$PERFIL" >/dev/null 2>&1 || break
            sleep .25
        done
    fi

    rm -rf "$PERFIL" 2>/dev/null || true
    # Cada captura deixa uma linha em `sessions`; sem isto elas se acumulam a cada rodada.
    docker exec "$CONTAINER" php artisan landing:captura-sessao --limpar >/dev/null 2>&1 || true

    # A faxina não decide o resultado: quem manda é o código com que o script chegou aqui.
    exit $codigo
}
trap limpar EXIT

echo "==> chromium (porta $PORTA)"
chromium --headless=new --disable-gpu --no-sandbox --hide-scrollbars \
    --remote-debugging-port="$PORTA" --user-data-dir="$PERFIL" \
    --ignore-certificate-errors --host-resolver-rules="MAP oficialdata.com.br 127.0.0.1" \
    about:blank >"$PERFIL/chromium.log" 2>&1 &

for _ in $(seq 1 40); do
    curl -s "http://127.0.0.1:$PORTA/json/version" >/dev/null 2>&1 && break
    sleep .25
done

# Mede um bloco da página e devolve "x,y,w,h" — o recorte medido, nunca digitado.
#   $1 url | $2 arquivo de medição (PRE_JS) | $3 regex do bloco (vazio = o script já devolve o clip)
#   $4 largura do viewport | $5 altura do viewport
medir() {
    local url="$1" script="$2" alvo="$3" largura="$4" altura="$5" saida

    saida="$(CDP_PORT="$PORTA" LARGURA="$largura" ALTURA="$altura" ESPERA="$ESPERA_MS" \
        PRE_JS="$script" node "$AQUI/shot2.cjs" "$url" full /dev/null \
        | sed -n "s|^.*$(basename "$script"): ||p")"

    if [[ -z "$saida" ]]; then
        echo "erro: a medição não voltou nada — a sessão caiu ou a página não carregou." >&2
        return 1
    fi

    # Sem regex de alvo, o próprio script de medição já devolveu o retângulo (entre aspas do JSON).
    if [[ -z "$alvo" ]]; then
        echo "$saida" | tr -d '"'
        return 0
    fi

    node -e '
        const cards = JSON.parse(process.argv[1]);
        const alvo = cards.find((c) => new RegExp(process.argv[2], "i").test(c.t));
        if (!alvo) { console.error("bloco não encontrado: " + process.argv[2]); process.exit(1); }
        console.log([alvo.x, alvo.y, alvo.w, alvo.h].join(","));
    ' "$saida" "$alvo"
}

# Fotografa o clip. $1 url | $2 clip | $3 arquivo de saída | $4 largura | $5 altura
fotografar() {
    CDP_PORT="$PORTA" LARGURA="$4" ALTURA="$5" ESPERA="$ESPERA_MS" \
        CLIP="$2" FORMATO=webp QUALIDADE=92 \
        node "$AQUI/shot2.cjs" "$1" full "$DESTINO/$3"

    # O container foi criado antes do mount de public/images existir no compose, então o .webp
    # novo não aparece no site sem isto. Some quando o container for recriado (item 6 do handoff).
    docker cp "$DESTINO/$3" "$CONTAINER:/var/www/html/public/images/landing/$3"
}

# rótulo | largura do viewport | altura do viewport | sufixo do arquivo
#
# 1240 é o viewport em que a coluna principal do painel mede 605px — a largura dos três banners de
# desktop. 430 é o celular grande (iPhone Pro Max / Pixel Pro): abaixo do `sm` do Tailwind, que é
# onde o dashboard passa a empilhar, e a `<picture>` da home troca por ele até 640px.
FORMATOS=(
    "desktop|1240|2400|"
    "celular|430|3000|-mobile"
)

# visão do dashboard | regex do bloco a recortar | arquivo de saída (sem o sufixo do formato)
CAPTURAS=(
    "contador|Tend.ncia|painel-contador"
    "advogado|Pr.ximos compromissos|painel-advogado"
    "imobiliaria|Matr.culas pedidas|painel-imobiliaria"
)

for formato in "${FORMATOS[@]}"; do
    IFS='|' read -r ROTULO LARGURA ALTURA SUFIXO <<<"$formato"
    echo
    echo "### $ROTULO (viewport ${LARGURA}px)"

    for linha in "${CAPTURAS[@]}"; do
        IFS='|' read -r VISAO ALVO BASE <<<"$linha"
        SAIDA="${BASE}${SUFIXO}.webp"
        echo "==> $VISAO -> $SAIDA"

        # O comando grava a visão E devolve o cookie da mesma sessão: uma chamada, sem tinker solto.
        COOKIE="$(docker exec "$CONTAINER" php artisan landing:captura-sessao --visao="$VISAO" | tail -1)"
        export COOKIE

        CLIP="$(medir "https://oficialdata.com.br/app/dashboard" "$AQUI/medir.js" "$ALVO" "$LARGURA" "$ALTURA")"
        fotografar "https://oficialdata.com.br/app/dashboard" "$CLIP" "$SAIDA" "$LARGURA" "$ALTURA"
        echo "    clip=$CLIP"
    done
done

# A seção "Catálogo aberto" NÃO tem captura, de propósito: ela renderiza os cartões de verdade do
# catálogo público (`ResumoFontesPublicas::catalogoPublico()`, o mesmo modal da `/consulta`). Print
# de preço envelhece calado, e cartão real reflui sozinho no celular. Se voltar a haver imagem ali,
# ela entra aqui como um terceiro item, não como recorte manual da captura de desktop.
echo
echo "Pronto. Confira nas linhas 'ok' acima que as LARGURAS saíram iguais dentro de cada formato — é"
echo "o que mantém a mesma densidade de texto nos três cards da home. Se alguma ALTURA mudou, ajuste"
echo "o width/height correspondente em resources/views/landing_page/paginas/inicio.blade.php."

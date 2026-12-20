@php
    /**
     * O canvas: a rede de um documento, arrastável e clicável.
     *
     * ⚠️ Todo CSS desta tela mora no <style> abaixo, com prefixo `inv-`. Classe Tailwind INÉDITA
     * numa blade não sai no CSS servido sem `npm run build`, e `public/build/` não está no git —
     * uma classe nova aqui viraria um canvas sem estilo em produção
     * ([[project-tailwind-classe-nova-exige-build]]). O que já existe no bundle continua sendo
     * usado à vontade; o que é específico do canvas é CSS puro.
     *
     * ⚠️ Badge com cor SEMPRE por `style="background-color: #hex"` — Tailwind v4 compila cor para
     * `oklch()` e não renderiza em todo browser (regra dura do design system).
     *
     * Spec: docs/produtos/investigacao/README.md
     */
    $investigacao = $investigacao ?? [
        'id' => 0,
        'nome' => '',
        'documento' => '',
        'documento_formatado' => '',
        'mascarado' => false,
        'alvo_nome' => '',
        'hipotese_confirmada_em' => null,
    ];
    $legenda = $legenda ?? ['confiancas' => [], 'estados' => []];
@endphp

{{-- 🔴 O <style> vem ANTES da marcação do quadro. No fim do arquivo (onde morava até
     2026-09-25) o navegador pintava faixa, toolbar e busca SEM estilo enquanto o resto dos ~75 KB
     da página ainda chegava — o "HTML solto que pisca" no F5 do canvas. --}}
<style>
/* Canvas de investigação — uma única camada de apresentação, nativa desta view. */
html.inv-view-fixa,
body.inv-view-fixa { height: 100%; overflow: hidden; overscroll-behavior: none; }
.inv-page {
    height: var(--inv-view-height, calc(100dvh - 56px)); min-height: 0; overflow: hidden;
}
.inv-page-inner { display: flex; flex-direction: column; height: 100%; min-height: 0; }
/* Faixa do caso, dentro do quadro. Translúcida para a rede continuar aparecendo por baixo; a
   altura é `--inv-casebar-h`, que a toolbar, a barra de bloco e o painel de removidos usam para
   nascer logo abaixo dela. */
.inv-canvas { --inv-casebar-h: 52px; }
.inv-casebar {
    position: absolute; z-index: 15; top: 0; left: 0; right: 0; height: var(--inv-casebar-h); box-sizing: border-box;
    display: flex; align-items: center; gap: 10px; padding: 0 340px 0 14px;
    background: color-mix(in srgb, var(--ui-surface) 72%, transparent);
    -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px);
    border-bottom: 1px solid color-mix(in srgb, var(--ui-border-soft) 80%, transparent);
    cursor: default;
}
.inv-casebar-voltar {
    display: grid; place-items: center; width: 30px; height: 30px; flex: 0 0 auto;
    color: var(--ui-text-muted); border-radius: 7px;
}
.inv-casebar-voltar:hover, .inv-casebar-voltar:focus-visible { color: var(--ui-action); background: var(--ui-tint-action-bg); outline: none; }
.inv-casebar-texto { display: flex; align-items: baseline; gap: 10px; min-width: 0; }
.inv-casebar-nome {
    display: block; width: min(420px, 40vw); min-width: 120px; padding: 1px 4px; margin-left: -4px;
    color: var(--ui-text); background: transparent; border: 1px solid transparent; border-radius: 5px;
    /* `font: 700 16px/1.3 inherit` era declaração INVÁLIDA: `inherit` não vale como família dentro
       do atalho, e o browser descartava a linha inteira — o nome do caso saía no tamanho e no peso
       padrão do `<input>`. Em propriedades separadas cada uma vale por si. */
    font-family: inherit; font-size: 15px; font-weight: 700; line-height: 1.3;
    text-overflow: ellipsis;
}
.inv-casebar-nome:hover { border-color: var(--ui-border-soft); background: color-mix(in srgb, var(--ui-surface) 70%, transparent); }
.inv-casebar-nome:focus { outline: none; border-color: var(--ui-action); background: var(--ui-surface); box-shadow: 0 0 0 2px rgba(30,70,121,.12); }
.inv-casebar-sub {
    margin: 0; min-width: 0; overflow: hidden; color: var(--ui-text-muted); font-size: 14px;
    white-space: nowrap; text-overflow: ellipsis;
}
/* Estado, não dado: itálico separa "ainda não sei o documento" de um documento em falha. */
.inv-casebar-sem-doc { font-style: italic; }
.inv-canvas { --inv-casebar-h: 86px; }
.inv-casebar { padding-bottom: 30px; }
.inv-canvas-search { top: 7px; }
.inv-caso-resumo {
    position: absolute; left: 14px; right: 14px; bottom: 7px; display: flex; align-items: center;
    gap: 10px; font-family: var(--font-sans); font-size: 14px; color: var(--ui-text-soft);
}
#inv-resumo-caso { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
.inv-caso-novidade { flex: 0 0 auto; border: 1px solid var(--ui-border); border-radius: 6px; padding: 2px 7px; font: inherit; }
.inv-caso-novidade:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
.inv-vistas { display: flex; flex: 0 0 auto; margin-left: auto; gap: 3px; }
.inv-vistas button { min-height: 32px; padding: 3px 10px; color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 6px; font: 600 14px var(--font-sans); cursor: pointer; }
.inv-vistas button[aria-pressed="true"] { color: var(--ui-action); border-color: var(--ui-action); }
.inv-vistas button:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
/* Com o inspetor aberto, a linha do resumo termina onde ele começa: antes o "Quadro | Lista"
   ficava embaixo do painel e só voltava a ser clicável fechando o inspetor. Mesma largura do
   `.inv-drawer` (as duas porcentagens são da largura do quadro). No celular o inspetor é folha
   de baixo e não cobre a faixa. */
@media (min-width: 761px) {
    body:has(#inv-drawer:not([hidden])) .inv-caso-resumo { right: calc(clamp(460px, 34%, 560px) + 14px); }
}
.inv-lista { position: absolute; z-index: 12; top: calc(var(--inv-casebar-h) + 12px); left: 76px; right: 14px; bottom: 90px; overflow: auto; overscroll-behavior: contain; touch-action: pan-y; padding: 16px; border: 1px solid var(--ui-border); border-radius: 9px; background: var(--ui-surface); color: var(--ui-text); font: 16px var(--font-sans); cursor: default; }
.inv-lista[hidden] { display: none; }
.inv-canvas.is-lista .inv-world { visibility: hidden; pointer-events: none; }
/* Na Lista não há o que ampliar: o controle de zoom (e o "+N fora da tela") só confundiam. */
.inv-canvas.is-lista .inv-zoom { display: none; }
.inv-lista details { margin-bottom: 10px; }
.inv-lista summary { padding: 10px 4px; font-size: 16px; font-weight: 600; cursor: pointer; }
.inv-lista ul { list-style: none; padding-left: 16px; margin: 0; border-left: 1px solid var(--ui-border); }
.inv-lista button { display: block; width: 100%; text-align: left; padding: 10px; border: 0; border-radius: 5px; background: var(--ui-surface); color: var(--ui-text); font: 16px var(--font-sans); cursor: pointer; overflow-wrap: anywhere; }
.inv-lista button small { display: block; color: var(--ui-text-muted); font-size: 14px; }
.inv-lista button:hover { background: var(--ui-surface-muted); }
.inv-lista button:focus-visible, .inv-lista summary:focus-visible, [data-inv-grupo-item]:focus { outline: 2px solid var(--ui-action); outline-offset: -2px; }
@media (min-width: 761px) { .inv-canvas .inv-canvas-search { top: 7px; } }
@media (max-width: 620px) {
    .inv-canvas.inv-canvas { --inv-casebar-h: 158px; }
    .inv-canvas .inv-casebar { padding-bottom: 108px; }
    .inv-vistas { margin-left: 0; flex: 1 1 100%; margin-top: 3px; }
    .inv-lista { top: calc(var(--inv-casebar-h) + 108px); left: 10px; right: 10px; padding: 10px; }
}

.inv-shell { position: relative; display: flex; flex: 1 1 auto; min-height: 0; gap: 0; }
.inv-canvas {
    position: relative; flex: 1 1 auto; min-width: 0;
    height: auto; min-height: 0;
    background-color: var(--ui-surface-muted);
    background-image: radial-gradient(circle, var(--ui-border-soft) 1px, transparent 1px);
    background-size: 24px 24px;
    border: 1px solid var(--ui-border); border-radius: 10px;
    overflow: hidden; cursor: grab; touch-action: none;
    outline: none; box-shadow: 0 8px 24px rgba(15,23,42,.05);
}
.inv-canvas:focus-visible { border-color: var(--ui-action); box-shadow: 0 0 0 2px rgba(30,70,121,.25); }
.inv-canvas.is-panning { cursor: grabbing; }
/* Enquanto o pan, o laço ou o arraste de card estão em curso, NADA da página é selecionável: o
   `preventDefault` do `pointerdown` impede a seleção nascer, esta regra impede o navegador
   estender uma que já existia na ficha lateral. A classe sai no `pointerup`. */
body.inv-arrastando, body.inv-arrastando * { user-select: none !important; -webkit-user-select: none !important; }

/* O elemento fullscreen é o #app para manter modais e previews da investigação disponíveis.
   Visualmente só o quadro ocupa a tela: barras globais e o aviso de hipótese ficam fora do modo.
   A barra do caso mora dentro do quadro e continua visível. */
#app:fullscreen,
#app.inv-fullscreen-fallback {
    width: 100vw; height: 100dvh; margin: 0; padding: 0; overflow: hidden; background: var(--ui-surface-muted);
}
#app.inv-fullscreen-fallback { position: fixed; inset: 0; z-index: 80; }
#app:fullscreen .inv-page,
#app.inv-fullscreen-fallback .inv-page { height: 100dvh; }
#app:fullscreen .inv-page-inner,
#app.inv-fullscreen-fallback .inv-page-inner { padding: 0; }
#app:fullscreen #inv-hipotese,
#app.inv-fullscreen-fallback #inv-hipotese { display: none; }
#app:fullscreen .inv-canvas,
#app.inv-fullscreen-fallback .inv-canvas { border: 0; border-radius: 0; box-shadow: none; }

/* Um ÚNICO transform para arestas e nós: é o que impede a linha de descolar do card no zoom.
   Sem `will-change` o Chrome repinta o mundo inteiro a cada frame do pan. */
.inv-world { position: absolute; left: 0; top: 0; transform-origin: 0 0; will-change: transform; }
.inv-edges { position: absolute; left: 0; top: 0; width: 1px; height: 1px; overflow: visible; pointer-events: none; }
.inv-nodes { position: absolute; left: 0; top: 0; width: 1px; height: 1px; }

/* ── Nó ───────────────────────────────────────────────────────────────── */
.inv-no {
    position: absolute; width: 280px; box-sizing: border-box;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 9px;
    padding: 0; cursor: grab; user-select: none;
    box-shadow: 0 3px 10px rgba(15,23,42,.08), 0 1px 2px rgba(15,23,42,.04);
    transition: border-color 120ms ease, box-shadow 120ms ease, opacity 120ms ease;
}
.inv-no:hover { z-index: 7; border-color: var(--ui-border-strong); box-shadow: 0 8px 20px rgba(15,23,42,.14); }
.inv-no:focus-visible { z-index: 7; outline: none; border-color: var(--ui-action); box-shadow: 0 0 0 3px rgba(30,70,121,.14), 0 8px 20px rgba(15,23,42,.13); }
.inv-no.is-dragging { cursor: grabbing; box-shadow: 0 10px 24px rgba(15,23,42,.2); z-index: 8; }
.inv-no.is-selecionado { z-index: 6; border-color: var(--ui-action); box-shadow: 0 0 0 2px rgba(30,70,121,.18), 0 8px 22px rgba(15,23,42,.14); }
.inv-no.is-raiz { border-color: var(--ui-action); border-width: 2px; }
/* Leitura por escala: a anatomia e a largura visual mudam; coordenadas continuam as do quadro. */
.inv-canvas { font-family: var(--font-sans); }
.inv-canvas .inv-no.is-raiz { border: 3px solid var(--ui-action); box-shadow: 0 0 0 4px var(--ui-tint-action-bg); }
.inv-no-alvo, .inv-no-fontes {
    display: block; width: fit-content; margin: 6px 12px; padding: 4px 8px;
    border-radius: 8px; font-size: 14px; font-weight: 750; line-height: 1.2;
    color: var(--ui-action); background: var(--ui-tint-action-bg);
}
.inv-no-fontes { display: none; border: 1px solid var(--ui-tint-purple-border); color: var(--ui-tint-purple-text); background: var(--ui-tint-purple-bg); cursor: pointer; }
.inv-no-nome-curto { display: none; }
.inv-no-fontes:hover, .inv-no-fontes:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 2px; }
/* Classes espelham data-nivel-zoom só ao cruzar um limiar. Seletores locais evitam invalidar
   o SVG e todo o quadro ao passar o ponteiro sobre um único cartão. */
.inv-no.is-zoom-reduzido:not(.is-detalhado) > :not(.inv-no-topo):not(.inv-no-alvo):not(.inv-no-fontes):not(.inv-no-conector) { display: none; }
.inv-no.is-zoom-reduzido .inv-no-fontes { display: block; }
.inv-no.is-satelite-recolhido { display: none; }
.inv-no.is-zoom-reduzido:not(.is-detalhado) .inv-no-rotulo { font-size: 20px; padding-right: 0; }
.inv-no.is-zoom-reduzido:not(.is-detalhado) .inv-no-topo { min-height: 90px; }
.inv-no.is-zoom-medio:not(.is-detalhado) .inv-no-topo { padding-top: 36px; }
.inv-no.is-zoom-longe { width: 420px; }
.inv-no.is-zoom-longe:not(.is-detalhado) { border-radius: 30px; }
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-sub,
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-chip { display: none; }
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-rotulo { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; white-space: normal; overflow: hidden; overflow-wrap: anywhere; font-size: 28px; line-height: 1.2; }
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-nome-completo { display: none; }
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-nome-curto { display: inline; }
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-icone { width: 44px; height: 44px; flex: 0 0 44px; }
.inv-no.is-zoom-longe:not(.is-detalhado) .inv-no-icone svg { width: 28px; height: 28px; }
.inv-no.is-zoom-longe .inv-no-alvo,
.inv-no.is-zoom-longe .inv-no-fontes { font-size: 26px; }
.inv-no.is-zoom-reduzido.is-raiz:not(.is-detalhado) .inv-no-topo { min-height: 108px; }
.inv-aresta-legenda.is-rotulo-recolhido { display: none; }
.inv-aresta-grupo.is-agregada { display: none; }
.inv-aresta-grupo.is-satelite-recolhido { display: none; }
.inv-canvas .inv-no.is-filtrado { visibility: hidden; }
.inv-canvas .inv-aresta-grupo.is-filtrada { display: none; }
.inv-no.is-hipotese { border-color: var(--ui-tint-amber-border); background: var(--ui-tint-amber-bg); }
.inv-no.is-incompleto { border-style: dashed; background: var(--ui-surface-muted); }
.inv-no.is-bem { background: var(--ui-surface-muted); }
/* 🔴 Veículo é patrimônio como o imóvel, e por isso os dois liam idênticos: mesmo verde, mesmo
   ícone de telhado, mesma linha de "Onde". A separação é de FAMÍLIA — grafite de chapa contra o
   verde de casa — e vem acompanhada do ícone de carro e da placa desenhada no título. Um quadro
   com trinta nós se lê por reconhecimento, não por leitura. */
.inv-no.is-veiculo { background: var(--ui-surface-muted); border-color: var(--ui-border-soft); }
.inv-no.is-veiculo .inv-no-topo { min-height: 74px; padding-top: 12px; padding-bottom: 12px; }
.inv-no.is-veiculo .inv-no-sub {
    padding-right: 4px; line-height: 1.3; display: -webkit-box; -webkit-line-clamp: 2;
    -webkit-box-orient: vertical; overflow: hidden;
}
/* A placa como PLACA: tarja Mercosul à esquerda e caracteres espaçados. `OOU-3291` em texto
   corrido some entre chassi, RENAVAM e ano — e a placa é o que encadeia a próxima consulta
   (confirmação por placa, gravame, débito, FIPE), não um adjetivo do carro. */
/* 🔴 O título do card corta em 2 linhas (`-webkit-line-clamp`) e a caixa fecha na altura da
   LINHA — 24px. O selo da placa tem 24,4px com as bordas, então a de baixo era raspada: a placa
   aparecia "um pouco cortada". Aqui a linha deixa de ser texto e passa a ser um contêiner do
   selo; o corte de 2 linhas continua valendo para o veículo sem placa, cujo título é texto. */
.inv-no-rotulo.is-placa {
    display: flex; align-items: center; min-height: 26px; line-height: 1; overflow: visible;
}
.inv-placa {
    display: inline-flex; align-items: stretch; overflow: hidden; vertical-align: middle;
    border: 1.5px solid var(--ui-action); border-radius: 5px; background: var(--ui-surface);
}
.inv-placa-br {
    display: grid; place-items: center; padding: 0 4px; background: var(--ui-surface-strong); color: #fff;
    font-size: 14px; font-weight: 800; letter-spacing: .04em; line-height: 1;
}
.inv-placa-num {
    padding: 4px 8px 4px 7px; color: var(--ui-text); font-size: 14px; font-weight: 800;
    letter-spacing: .1em; line-height: 1.15; font-variant-numeric: tabular-nums;
}
.inv-no.is-informacao { background: var(--ui-surface); }
.inv-aresta.is-proveniencia { opacity: .6; stroke-width: 1.2px; }
/* Hipótese de identidade: liga o que TALVEZ seja uma pessoa só. Traço curto e bem apagada — linha
   cheia entre dois nós leria como fato, e o ponto desta é ser a PERGUNTA desenhada no grafo, para
   a dúvida não ficar escondida dentro de um card que ninguém abriu. */
.inv-aresta.is-hipotese { opacity: .45; stroke-width: 1.2px; stroke-dasharray: 3 5; }
.inv-aresta-grupo:hover .inv-aresta.is-hipotese,
.inv-aresta-grupo.is-selecionada .inv-aresta.is-hipotese { opacity: .9; }

/* 🔴 O card ESPERA uma resposta: confirmar quem é o sócio mascarado, ou dizer se a pessoa citada
   é aquela que já está no quadro. Sem marca, a pergunta só existe para quem por acaso abrir o
   card, e o nó fica incompleto para sempre no meio de dezenas de outros iguais.

   A marca é de FORMA diferente da espera de documento (que apaga o chip em âmbar): aqui é um halo
   que respira, na cor de ação do produto. As duas não podem ler igual — âmbar parado é dinheiro
   numa fila de cartório, isto é um clique que falta.

   ⚠️ `.inv-no.is-rodando::after` (mais abaixo) usa o mesmo pseudoelemento e VENCE por vir depois
   na folha — o que é o desfecho certo: consulta rodando é estado transitório e mais urgente que
   um clique que pode esperar. Na prática as duas não se cruzam: nó que pede identidade não tem
   CPF, e sem CPF não há consulta para rodar nele. */
.inv-no.is-pede-acao { border-color: var(--ui-action); }
.inv-no.is-pede-acao::after {
    content: ''; position: absolute; inset: -3px; border-radius: 11px; pointer-events: none;
    animation: inv-halo-acao 2.6s ease-in-out infinite;
}
.inv-no.is-pede-acao:hover::after,
.inv-no.is-pede-acao.is-selecionado::after { animation: none; box-shadow: 0 0 0 3px rgba(30,70,121,.22); }
/* 🔴 O anel NUNCA zera. A forma clássica de ondinha (spread 0 → grande → transparente) deixa o
   card idêntico aos vizinhos na metade do ciclo — e quem passa o olho pela rede no instante errado
   não vê pergunta nenhuma. Aqui ele respira entre 2px e 7px: sempre há anel, e o movimento só
   chama atenção para o que já está marcado. */
@keyframes inv-halo-acao {
    0%, 100% { box-shadow: 0 0 0 2px rgba(30,70,121,.38); }
    55% { box-shadow: 0 0 0 7px rgba(30,70,121,.06); }
}
/* Movimento é convite, não requisito: sem animação o halo fica FIXO, e a marca continua de pé. */
@media (prefers-reduced-motion: reduce) {
    .inv-no.is-pede-acao::after { animation: none; box-shadow: 0 0 0 3px rgba(30,70,121,.3); }
}
/* Consulta tem COR PRÓPRIA: índigo. Antes era o mesmo cinza-quase-branco do resto, e o card do
   que já foi pago se perdia no meio da rede. O índigo não conflita com nada em uso — marinho é
   raiz, verde é bem, âmbar é espera, azul-royal é contato. */
.inv-no.is-consulta { background: var(--ui-tint-purple-bg); border-color: var(--ui-tint-purple-border); }
.inv-no.is-consulta .inv-no-kicker { color: var(--ui-tint-purple-text); }
.inv-no.is-consulta:hover { border-color: var(--ui-border); }
/* Espera de documento assíncrono: âmbar e pulsando devagar. É dinheiro pago parado numa fila
   de cartório, e um card cinza parado leria como consulta terminada. */
.inv-no.is-consulta-aguardando { border-color: var(--ui-tint-amber-border); background: var(--ui-tint-amber-bg); }
.inv-no.is-consulta-aguardando .inv-no-chip { animation: inv-pulso 2.4s ease-in-out infinite; }
@keyframes inv-pulso { 0%, 100% { opacity: 1; } 50% { opacity: .55; } }
@media (prefers-reduced-motion: reduce) {
    .inv-no.is-consulta-aguardando .inv-no-chip { animation: none; }
}
/* ⚠️ Consulta VELHA (piso de atenção, nunca vencimento). Âmbar como a espera, mas pontilhado e
   sem pulso e sem trocar o fundo: esperar documento é dinheiro parado numa fila; consulta velha é
   um resultado que talvez não sirva mais. As duas marcas não podem ler igual, e a espera vence —
   o card nunca recebe as duas classes ao mesmo tempo. */
.inv-no.is-consulta-velha { border-color: var(--ui-tint-amber-border); border-style: dotted; }
.inv-linha-fonte.is-velha { box-shadow: inset 2px 0 0 var(--ui-border-strong); border-radius: 6px; }

/* O hub é CONTROLE, não ficha: cursor de clique e uma borda que não compete com a rede. */
.inv-no.is-consulta-hub { background: var(--ui-tint-purple-bg); border-color: var(--ui-tint-purple-border); border-style: dashed; cursor: pointer; }

/* ── Pasta de folhas: `Telefones · 10`, `Imóveis · 18` ──────────────────────────────────────
   Tracejada como o hub de consultas, porque é a mesma natureza de card — controle que recolhe
   uma lista, não um personagem da rede. A COR vem da família (o `is-grupo-*` abaixo): a pasta de
   telefones é azul-contato porque é disso que ela é feita, e uma matiz própria faria a pasta
   parecer uma quarta natureza de nó.
   Aberta, ela perde o tracejado: o que está no quadro não é mais promessa. */
.inv-no.is-grupo { border-style: dashed; cursor: pointer; }
.inv-no.is-grupo-aberto { border-style: solid; }
.inv-no.is-grupo-telefone, .inv-no.is-grupo-email, .inv-no.is-grupo-localizacao {
    background: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border);
}
.inv-no.is-grupo-parente { background: var(--ui-surface-muted); border-color: var(--ui-border-soft); }
.inv-no.is-grupo-imovel { background: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); }

/* 🔴 A pasta MOSTRA antes de abrir. Card escrito só "Telefones · 10" trocaria dez cards por um
   clique e dez cards; com três linhas de verdade, a maioria das perguntas se responde fechado. */
.inv-grupo-amostra { border-top: 1px solid rgba(15,23,42,.08); padding: 6px 12px 8px; display: grid; gap: 4px; }
.inv-grupo-linha { display: flex; align-items: baseline; gap: 6px; min-width: 0; }
.inv-grupo-valor {
    flex: 1; min-width: 0; font-size: 14px; font-weight: 600; color: var(--ui-tint-action-text);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.inv-grupo-detalhe {
    flex: none; max-width: 84px; font-size: 14px; color: var(--ui-text-muted);
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
/* Affordance escrita: chevron sozinho não diz que há mais nem quanto. */
.inv-grupo-rodape {
    margin-top: 2px; font-size: 14px; font-weight: 700; letter-spacing: .02em; color: var(--ui-tint-action-text);
}
.inv-no.is-grupo-parente .inv-grupo-rodape { color: var(--ui-tint-red-text); }
.inv-no.is-grupo-imovel .inv-grupo-rodape { color: var(--ui-tint-green-text); }

/* Linhas da ficha do grupo: uma fonte por linha, com a marca da situação à esquerda. É o que
   permite quinze execuções da mesma fonte caberem numa linha só, em vez de quinze cards. */
.inv-linha-fonte { display: flex; align-items: flex-start; gap: 8px; }
.inv-linha-fonte > :last-child { flex: 1; min-width: 0; }
.inv-linha-fonte-marca { flex: none; width: 4px; align-self: stretch; border-radius: 2px; margin: 4px 0; }
.inv-linha-fonte.is-aguardando { background: var(--ui-tint-amber-bg); border-radius: 6px; }
/* O veredito que VIROU. Vermelho, e não o âmbar da espera: esperar documento e a certidão ter
   mudado de "Nada consta" para "Consta" são coisas diferentes e não podem ler igual. É o achado
   do caso — a única razão real para ter reconsultado. */
.inv-linha-fonte.is-mudou { background: var(--ui-tint-red-bg); border-radius: 6px; box-shadow: inset 2px 0 0 var(--ui-border-strong); }
.inv-execucao.is-mudou { background: var(--ui-tint-red-bg); border-radius: 6px; box-shadow: inset 2px 0 0 var(--ui-border-strong); padding-left: 6px; }
/* Cada execução leva a DOIS lugares: a view do resultado e o comprovante daquela execução.
   Sem os atalhos a linha era só uma data — o usuário via que consultou quinze vezes e não
   alcançava nenhuma das quinze. Comprovante só aparece quando existe: link para 404 é pior que
   link nenhum. */
.inv-execucao { min-width: 0; flex: 1; }
.inv-atalhos { display: flex; flex-wrap: wrap; gap: 6px; margin: 2px 0 8px; }
.inv-atalho {
    display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px;
    border: 1px solid var(--ui-tint-purple-border); background: var(--ui-tint-purple-bg); color: var(--ui-tint-purple-text);
    font-size: 14px; font-weight: 600; text-decoration: none; line-height: 18px;
}
.inv-atalho:hover { background: var(--ui-tint-purple-bg); border-color: var(--ui-tint-purple-border); }
/* "Reconsultar" é BOTÃO, não link: não navega, marca a fonte e abre o painel do alvo — onde o
   preço e a confirmação já existem. Nunca cobra sozinho. */
.inv-atalho.is-acao { cursor: pointer; font-family: inherit; }
.inv-atalho.is-acao[disabled] { opacity: .55; cursor: progress; }
.inv-atalho:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 1px; }
.inv-acoes-lado { display: flex; flex-wrap: wrap; gap: 8px; }
.inv-no.is-manual { background: var(--ui-surface-muted); border-style: dashed; }
.inv-no.is-imagem { background: var(--ui-surface); border-style: solid; }
.inv-no.is-alvo-ligacao { border-color: var(--ui-tint-amber-border); box-shadow: 0 0 0 3px rgba(180,83,9,.2), 0 8px 20px rgba(15,23,42,.14); }
.inv-no.is-destino-ligacao { z-index: 9; border-color: var(--ui-action); box-shadow: 0 0 0 4px rgba(30,70,121,.2), 0 8px 20px rgba(15,23,42,.14); }
.inv-no.is-ocupado { opacity: .75; }
.inv-no.is-filtrado { opacity: .14; }
.inv-world.is-rastreando .inv-no:not(.is-rastreado) { opacity: .12; }
.inv-world.is-rastreando .inv-no.is-rastreado { opacity: 1; }

.inv-grupo-layout {
    position: absolute; z-index: 0; pointer-events: none; border: 1px dashed var(--ui-border-soft);
    border-radius: 14px; background: transparent;
}
.inv-grupo-layout.is-compartilhado { border-color: var(--ui-border-soft); }
.inv-grupo-layout > span {
    position: absolute; left: 12px; top: -12px; max-width: calc(100% - 54px); overflow: hidden;
    color: var(--ui-tint-green-text); background: var(--ui-surface-muted); padding: 3px 7px; border-radius: 999px;
    font-size: 14px; font-weight: 750; line-height: 1.3; letter-spacing: .025em; white-space: nowrap;
    text-overflow: ellipsis;
}
.inv-grupo-layout.is-compartilhado > span { color: var(--ui-tint-amber-text); }
.inv-grupo-layout > strong {
    position: absolute; right: 10px; top: -11px; min-width: 22px; padding: 3px 6px;
    color: var(--ui-text-soft); background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); border-radius: 999px;
    font-size: 14px; line-height: 1; text-align: center;
}

.inv-no-conector {
    position: absolute; z-index: 12; top: 50%; display: grid; place-items: center;
    width: 22px; height: 22px; min-height: 0; padding: 0; color: var(--ui-action);
    background: var(--ui-surface); border: 2px solid var(--ui-action); border-radius: 50%; cursor: crosshair;
    opacity: .72; transform: translateY(-50%) scale(.78); transition: 120ms ease;
    box-shadow: 0 2px 7px rgba(15,23,42,.18); touch-action: none;
}
.inv-no-conector::after { content: ''; width: 6px; height: 6px; background: currentColor; border-radius: 50%; }
.inv-no-conector.is-esquerda { left: -12px; }
.inv-no-conector.is-direita { right: -12px; }
.inv-no:hover .inv-no-conector, .inv-no:focus-within .inv-no-conector,
.inv-no.is-alvo-ligacao .inv-no-conector, .inv-no.is-destino-ligacao .inv-no-conector {
    opacity: 1; transform: translateY(-50%) scale(1);
}
.inv-no-conector:hover, .inv-no-conector:focus-visible {
    color: #fff; background: var(--ui-action-solido); outline: 3px solid rgba(30,70,121,.18); outline-offset: 2px;
}
.inv-no.is-destino-ligacao .inv-no-conector { color: #fff; background: var(--ui-action-solido); }

.inv-no-kicker {
    position: absolute; left: 2px; bottom: calc(100% + 5px); color: var(--ui-text-muted);
    font-size: 14px; font-weight: 700; letter-spacing: 0;
}
.inv-no-kicker.is-origem { color: var(--ui-tint-green-text); }
.inv-no-topo { display: flex; align-items: center; gap: 10px; min-height: 62px; padding: 11px 12px; }
.inv-no.is-empresa .inv-no-topo { min-height: 70px; padding-top: 12px; padding-bottom: 12px; }
.inv-no.is-imovel-matricula .inv-no-topo { min-height: 74px; padding-top: 12px; padding-bottom: 12px; }
.inv-no.is-informacao .inv-no-topo { min-height: 72px; padding: 13px 14px; }
.inv-no-icone {
    display: grid; place-items: center; width: 38px; height: 38px; flex: 0 0 auto;
    color: #fff; border-radius: 9px; box-shadow: inset 0 0 0 1px rgba(255,255,255,.18);
}
.inv-no-icone svg { width: 20px; height: 20px; }
.inv-no-identidade { min-width: 0; flex: 1 1 auto; }
.inv-no-chip {
    position: absolute; top: 9px; right: 9px; max-width: 124px; overflow: hidden; text-overflow: ellipsis;
    font-size: 14px; font-weight: 700; line-height: 1; letter-spacing: .04em; white-space: nowrap;
    color: #fff; padding: 4px 8px; border-radius: 999px;
}
.inv-no.is-cpf-status .inv-no-chip {
    position: static; display: table; max-width: 100%; margin-top: 7px;
    white-space: normal; line-height: 1.4; letter-spacing: 0;
}
.inv-no.is-cpf-status .inv-no-rotulo { padding-right: 0; }
.inv-no-rotulo {
    /* Reserva a faixa do chip absoluto: veredito longo ("Óbito informado" → "Óbito", mas "Nada
       consta" fica) não pode montar sobre a primeira linha do título. */
    padding-right: 78px; font-size: 14px; font-weight: 750; color: var(--ui-text); line-height: 1.28;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
.inv-no.is-informacao .inv-no-rotulo { padding-right: 0; font-size: 14px; }
.inv-no-sub { display: block; margin-top: 3px; font-size: 14px; color: var(--ui-text-muted); font-variant-numeric: tabular-nums; }
.inv-no.is-imovel-matricula .inv-no-sub {
    padding-right: 4px; line-height: 1.3; display: -webkit-box; -webkit-line-clamp: 2;
    -webkit-box-orient: vertical; overflow: hidden;
}
.inv-no.is-informacao .inv-no-sub { margin-top: 4px; font-size: 14px; line-height: 1.35; color: var(--ui-text-soft); overflow-wrap: anywhere; }
.inv-no-meta { display: grid; gap: 0; border-top: 1px solid var(--ui-border-soft); padding: 7px 12px 9px; }
.inv-no-meta-linha { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; min-height: 20px; }
.inv-no-meta-rotulo { color: var(--ui-text-muted); font-size: 14px; line-height: 1.3; }
.inv-no-meta-valor { max-width: 165px; color: var(--ui-text-soft); font-size: 14px; font-weight: 650; line-height: 1.3; text-align: right; overflow-wrap: anywhere; }
.inv-no.is-empresa .inv-no-meta { padding-top: 8px; padding-bottom: 9px; }
.inv-no.is-empresa .inv-no-meta-linha { align-items: center; min-height: 23px; }
.inv-no.is-empresa .inv-no-meta-rotulo { font-size: 14px; font-weight: 600; color: var(--ui-text-soft); }
.inv-no-meta-valor.is-status {
    display: inline-flex; align-items: center; gap: 4px; max-width: 154px; padding: 3px 7px;
    border-radius: 999px; font-size: 14px; font-weight: 750; line-height: 1; white-space: nowrap;
}
.inv-no-meta-valor.is-status > span { font-size: 14px; line-height: 1; }
.inv-no-meta-valor.is-status.is-ie { max-width: 172px; }
.inv-no-meta-valor.is-status .inv-no-meta-status-texto {
    min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.inv-no-meta-valor.is-tag {
    display: block; max-width: 154px; padding: 3px 7px; border-radius: 999px; font-size: 14px;
    line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.inv-no-meta-valor.is-atividade {
    display: inline-flex; align-items: center; max-width: 172px; padding: 4px 8px; border-radius: 7px;
    box-shadow: inset 0 0 0 1px rgba(30,70,121,.11); font-size: 14px; line-height: 1.15;
}
.inv-no-meta-valor.is-atividade > span {
    min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.inv-no-meta-valor.is-indisponivel {
    display: inline-flex; align-items: center; max-width: 112px; padding: 3px 7px; border-radius: 999px;
    font-size: 14px; line-height: 1.15; white-space: nowrap;
}
.inv-no-meta-valor.is-alerta {
    display: block; max-width: 154px; padding: 3px 7px; border-radius: 999px; font-size: 14px;
    line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.inv-no-nota { font-size: 14px; color: var(--ui-tint-amber-text); margin: 0; border-top: 1px dashed var(--ui-border-soft); padding: 7px 12px; }
/* O que a fonte respondeu, no próprio card. Duas linhas no máximo: a terceira empurraria o card
   para fora do ritmo do quadro, e o texto inteiro já está no `title` e na ficha. */
.inv-no-resumo {
    margin: 0; padding: 7px 12px; border-top: 1px solid var(--ui-border-soft); font-size: 14px; line-height: 1.35;
    color: var(--ui-tint-purple-text); background: var(--ui-surface-muted);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
}
/* Faixa de achados: os TOTAIS das relações que a consulta trouxe (endereços, telefones,
   protestos), em pílula. É o "quantos" que antes obrigava a abrir o lote. Só nasce quando há
   relação — fonte negativa fica só com a linha. Divide o fundo com `.inv-no-resumo` quando as
   duas aparecem; a borda entra só na primeira que existir. */
.inv-no-resumo + .inv-no-achados { border-top: 0; padding-top: 0; }
.inv-no-achados {
    display: flex; flex-wrap: wrap; gap: 5px 6px;
    padding: 8px 12px 9px; border-top: 1px solid var(--ui-border-soft);
    background: var(--ui-surface-muted);
}
.inv-no-pilula {
    display: inline-flex; align-items: baseline; gap: 4px;
    padding: 3px 7px; border-radius: 999px;
    background: var(--ui-surface); border: 1px solid var(--ui-border-soft);
    font-size: 14px; font-weight: 650; line-height: 1; color: var(--ui-text-soft);
}
.inv-no-pilula b { font-size: 14px; font-weight: 750; color: var(--ui-text); font-variant-numeric: tabular-nums; }
.inv-no-pilula.is-perigo {
    background: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);
}
.inv-no-pilula.is-perigo b { color: var(--ui-tint-red-text); }
.inv-no-imagem { display: block; width: 100%; height: 168px; object-fit: cover; border-radius: 8px 8px 0 0; border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface-strong); }
/* Prévia do endereço: satélite do lote e fachada. A tira fica no TOPO do card, acima do ícone,
   pelo mesmo motivo da imagem de nó manual — é o que se reconhece antes de ler. */
.inv-no-previa { position: relative; display: block; border-radius: 8px 8px 0 0; overflow: hidden; border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-tint-action-bg); }
.inv-no-previa img { display: block; width: 100%; height: 96px; object-fit: cover; }
.inv-no-previa-vazio { display: grid; place-items: center; height: 96px; font-size: 14px; color: var(--ui-text-muted); }
/* 🔴 A data da captura é parte da foto, não legenda opcional: Street View mostra o imóvel de anos
   atrás e sem carimbo isso passa por "hoje" dentro de um dossiê. */
.inv-no-previa-data {
    position: absolute; right: 5px; bottom: 5px; padding: 2px 6px; border-radius: 999px;
    font-size: 14px; font-weight: 700; color: #fff; background: rgba(15,23,42,.72); letter-spacing: .02em;
}
/* 🔴 Na pasta, a foto é de UM endereço da lista. Sem o selo ela se apresenta como o endereço da
   pessoa — o mesmo tipo de mentira silenciosa que a data da captura evita. */
.inv-no-previa-ordem {
    position: absolute; left: 5px; bottom: 5px; padding: 2px 6px; border-radius: 999px;
    font-size: 14px; font-weight: 700; color: #fff; background: rgba(15,23,42,.72); letter-spacing: .02em;
}
.inv-previa-figura { margin: 0; }
.inv-previa-figura img { display: block; width: 100%; border-radius: 10px; border: 1px solid var(--ui-border-soft); background: var(--ui-tint-action-bg); }
.inv-previa-legenda { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 6px; font-size: 14px; color: var(--ui-text-soft); }
.inv-previa-legenda strong { font-weight: 700; color: var(--ui-text-soft); }
.inv-previa-grade { display: grid; gap: 12px; }
.inv-previa-aviso { margin: 0; font-size: 14px; color: var(--ui-text-muted); }
.inv-previa-rua { width: 100%; height: 260px; border: 0; border-radius: 10px; background: var(--ui-tint-action-bg); }
.inv-no-pin { position: absolute; top: -6px; right: -6px; width: 14px; height: 14px; border-radius: 50%; border: 2px solid var(--ui-border-soft); }
.inv-no-acoes {
    position: absolute; left: 0; top: calc(100% + 9px); display: flex; align-items: center; gap: 6px;
    opacity: 0; visibility: hidden; transform: translateY(-3px); transition: 120ms ease;
}
.inv-no:hover .inv-no-acoes, .inv-no:focus-within .inv-no-acoes, .inv-no.is-selecionado .inv-no-acoes {
    opacity: 1; visibility: visible; transform: translateY(0);
}
.inv-no-acao {
    position: relative; display: grid; place-items: center; width: 32px; height: 32px; flex: 0 0 auto;
    padding: 0; color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 50%;
    box-shadow: 0 3px 9px rgba(15,23,42,.13); cursor: pointer;
}
.inv-no-acao svg { width: 15px; height: 15px; }
.inv-no-acao:hover, .inv-no-acao:focus-visible { outline: none; border-color: var(--ui-action); color: var(--ui-action); background: var(--ui-tint-action-bg); }
.inv-no-acao.is-primaria { color: #fff; background: var(--ui-action-solido); border-color: var(--ui-action); }
.inv-no-feedback {
    display: flex; align-items: center; gap: 6px; min-height: 32px; max-width: 230px; padding: 0 11px;
    color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 999px;
    box-shadow: 0 3px 9px rgba(15,23,42,.13); font-size: 14px; font-weight: 650; white-space: nowrap;
}
.inv-no-feedback svg { width: 13px; height: 13px; flex: 0 0 auto; color: var(--ui-text-muted); }
.inv-no-feedback.is-sucesso { color: var(--ui-tint-green-text); border-color: var(--ui-tint-green-border); background: var(--ui-tint-green-bg); }
.inv-no-feedback.is-sucesso svg { color: var(--ui-tint-green-text); }
.inv-no-feedback.is-alerta { color: var(--ui-tint-amber-text); border-color: var(--ui-tint-amber-border); background: var(--ui-tint-amber-bg); }
.inv-no-feedback.is-alerta svg { color: var(--ui-tint-amber-text); }
.inv-no-menu {
    position: absolute; z-index: 20; top: calc(100% + 47px); left: 38px; width: 188px; padding: 5px;
    background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px; box-shadow: 0 12px 28px rgba(15,23,42,.18);
}
.inv-no-menu[hidden] { display: none; }
.inv-no-menu button {
    display: flex; align-items: center; width: 100%; min-height: 34px; padding: 0 9px; color: var(--ui-text-soft);
    background: transparent; border: 0; border-radius: 6px; font-size: 14px; font-weight: 600; text-align: left; cursor: pointer;
}
.inv-no-menu button:hover, .inv-no-menu button:focus-visible { outline: none; color: var(--ui-action); background: var(--ui-tint-action-bg); }

/* Quadro de informações: vive dentro de .inv-world, então acompanha pan/zoom, mas não é nó de
   fato e não entra no layout salvo nem na exportação do grafo. */
.inv-info-card {
    position: absolute; width: 380px; box-sizing: border-box; z-index: 10;
    display: flex; flex-direction: column; max-height: 500px; overflow: hidden;
    background: var(--ui-surface); border: 1px solid var(--ui-border-strong); border-radius: 7px;
    box-shadow: 0 10px 28px rgba(15,23,42,.18); cursor: default; user-select: text; touch-action: pan-y;
}
.inv-info-topo { display: flex; align-items: flex-start; gap: 10px; padding: 11px 12px; border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted); cursor: move; touch-action: none; }
.inv-info-card.is-arrastando { box-shadow: 0 14px 34px rgba(15,23,42,.24); }
.inv-info-modo { margin-bottom: 2px; font-size: 14px; font-weight: 700; letter-spacing: 0; color: var(--ui-action); }
.inv-info-titulo { font-size: 14px; font-weight: 700; line-height: 1.3; color: var(--ui-text); }
.inv-info-sub { margin-top: 2px; font-size: 14px; color: var(--ui-text-muted); font-variant-numeric: tabular-nums; }
.inv-info-fechar { margin-left: auto; padding: 0; border: 0; background: transparent; color: var(--ui-text-faint); font-size: 20px; line-height: 1; cursor: pointer; }
.inv-info-fechar:hover { color: var(--ui-text-soft); }
.inv-info-corpo { padding: 12px; overflow-y: auto; font-size: 14px; color: var(--ui-text-soft); }
.inv-info-card .inv-linha-valor { max-width: 235px; overflow-wrap: anywhere; }
.inv-consultas { margin-top: 2px; }
.inv-consulta { position: relative; padding: 0 0 13px 19px; }
.inv-consulta:last-child { padding-bottom: 0; }
.inv-consulta::before {
    content: ''; position: absolute; left: 4px; top: 8px; bottom: -2px; width: 1px; background: var(--ui-surface-strong);
}
.inv-consulta:last-child::before { display: none; }
.inv-consulta-ponto {
    position: absolute; left: 0; top: 5px; width: 9px; height: 9px; border: 2px solid var(--ui-border-soft);
    border-radius: 50%; box-shadow: 0 0 0 1px var(--ui-action);
}
.inv-consulta-topo { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 5px; }
.inv-consulta-status {
    display: inline-flex; align-items: center; min-height: 20px; padding: 2px 7px; border: 1px solid;
    border-radius: 999px; font-size: 14px; font-weight: 700; line-height: 1; white-space: nowrap;
}
.inv-consulta-data { color: var(--ui-text-muted); font-size: 14px; font-variant-numeric: tabular-nums; white-space: nowrap; }
.inv-consulta-fontes { display: grid; gap: 3px; }
.inv-consulta-fonte { color: var(--ui-text); font-size: 14px; font-weight: 600; line-height: 1.35; }
.inv-consulta-resultados { margin-top: 7px; }
.inv-resultado {
    border: 1px solid var(--ui-border-soft); border-left: 3px solid var(--ui-action); border-radius: 5px;
    padding: 9px 10px; margin-bottom: 8px; background: var(--ui-surface);
}
.inv-consulta-resultados .inv-resultado:last-child { margin-bottom: 0; }
.inv-resultado-topo { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.inv-resultado-topo > strong { color: var(--ui-text); font-size: 14px; line-height: 1.35; }
.inv-resultado-topo > span {
    flex: 0 0 auto; padding: 3px 6px; border-radius: 999px; color: #fff;
    font-size: 14px; font-weight: 700; line-height: 1; white-space: nowrap;
}
.inv-resultado-data { margin-top: 2px; color: var(--ui-text-faint); font-size: 14px; }
/* Duas colunas de 8px em ~340px úteis quebravam palavra por linha. Mesma grade das demais. */
.inv-resultado-itens { display: grid; margin-top: 8px; border-top: 1px solid var(--ui-border-soft); }
.inv-resultado-item {
    display: grid; grid-template-columns: clamp(80px, 32%, 138px) minmax(0, 1fr);
    align-items: baseline; gap: 2px 12px; min-width: 0; padding: 5px 0;
    border-bottom: 1px solid var(--ui-border-soft);
}
.inv-resultado-item:last-child { border-bottom: 0; }
.inv-resultado-item > span, .inv-resultado-lista > span { display: block; color: var(--ui-text-faint); font-size: 14px; letter-spacing: .04em; line-height: 1.45; overflow-wrap: anywhere; }
.inv-resultado-item > strong { display: block; color: var(--ui-text-soft); font-size: 14px; font-weight: 650; line-height: 1.45; overflow-wrap: anywhere; }
.inv-resultado-lista { margin-top: 8px; }
.inv-resultado-lista ul { margin: 3px 0 0; padding: 0; list-style: none; }
.inv-resultado-lista li { color: var(--ui-text-soft); font-size: 14px; line-height: 1.35; padding-left: 9px; position: relative; }
.inv-resultado-lista li::before { content: '·'; position: absolute; left: 1px; color: var(--ui-text-faint); }
.inv-resultado-mensagem { margin-top: 7px; color: var(--ui-text-muted); font-size: 14px; font-style: italic; line-height: 1.4; }
.inv-resultado-arquivo-ausente { margin-top: 7px; color: var(--ui-text-faint); font-size: 14px; line-height: 1.35; }
.inv-resultado-acoes { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 9px; padding-top: 7px; border-top: 1px solid var(--ui-border-soft); }
.inv-resultado-acao {
    min-height: 25px; display: inline-flex; align-items: center; padding: 0 8px; border: 1px solid var(--ui-border);
    border-radius: 4px; color: var(--ui-text-soft); background: var(--ui-surface); font-size: 14px; font-weight: 700; text-decoration: none;
}
.inv-resultado-acao:hover { border-color: var(--ui-action); color: var(--ui-action); }
.inv-resultado-acao.is-primaria { color: #fff; border-color: var(--ui-action); background: var(--ui-action-solido); }
.inv-info-vinculo {
    fill: none; stroke: var(--ui-border-strong); stroke-width: 1; stroke-dasharray: 3 5;
    vector-effect: non-scaling-stroke; pointer-events: none;
}

/* Anel de execução: nó esperando o lote fechar. */
.inv-no.is-rodando::after {
    content: ''; position: absolute; inset: -4px; border-radius: 8px;
    border: 2px solid var(--ui-action); opacity: .35; animation: inv-pulso 1.4s ease-in-out infinite;
}
@keyframes inv-pulso { 0%,100% { opacity: .15; } 50% { opacity: .6; } }
@media (prefers-reduced-motion: reduce) { .inv-no.is-rodando::after { animation: none; opacity: .45; } }

/* ── Aresta ───────────────────────────────────────────────────────────── */
.inv-aresta { fill: none; stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round; }
.inv-aresta-hit { fill: none; stroke: transparent; stroke-width: 14; pointer-events: stroke; cursor: pointer; }
.inv-aresta-grupo { pointer-events: stroke; }
.inv-aresta-grupo.is-selecionada .inv-aresta { stroke-width: 3; }
.inv-aresta-grupo.is-manual .inv-aresta { stroke-dasharray: 3 4; }
.inv-aresta-remover {
    opacity: 0; pointer-events: none; cursor: pointer; transition: opacity 120ms ease;
}
.inv-aresta-grupo.is-manual:hover .inv-aresta-remover,
.inv-aresta-grupo.is-manual:focus-within .inv-aresta-remover,
.inv-aresta-grupo.is-manual.is-selecionada .inv-aresta-remover {
    opacity: 1; pointer-events: all;
}
.inv-aresta-remover-fundo { fill: var(--ui-surface); stroke: #dc2626; stroke-width: 1.5; }
.inv-aresta-remover-x {
    fill: none; stroke: #dc2626; stroke-width: 1.8; stroke-linecap: round; pointer-events: none;
}
.inv-aresta-remover:hover .inv-aresta-remover-fundo,
.inv-aresta-remover:focus-visible .inv-aresta-remover-fundo { fill: var(--ui-tint-red-bg); stroke-width: 2; }
.inv-aresta-remover:focus-visible { outline: none; }
.inv-aresta-preview { fill: none; stroke: var(--ui-action); stroke-width: 2.4; stroke-dasharray: 6 4; pointer-events: none; }
.inv-aresta.is-tracejada { stroke-dasharray: 5 4; }
.inv-aresta.is-declarada { stroke-dasharray: 2 4; }
.inv-aresta-badge { pointer-events: none; }
.inv-aresta-badge-fundo {
    fill: var(--ui-surface); stroke: var(--ui-border); stroke-width: 1;
    filter: drop-shadow(0 1px 2px rgba(15,23,42,.12));
}
.inv-aresta-badge-ponto { stroke: var(--ui-surface); stroke-width: 1.2; }
.inv-aresta-rotulo { font-size: 14px; font-weight: 700; fill: var(--ui-text-soft); }
.inv-aresta-grupo.is-apagada { opacity: .22; }
.inv-aresta-grupo.is-filtrada { opacity: .1; }
.inv-world.is-rastreando .inv-aresta-grupo:not(.is-rastreada) { opacity: .06; }
.inv-world.is-rastreando .inv-aresta-grupo.is-rastreada:not(.is-filtrada) { opacity: 1; }
.inv-world.is-rastreando .inv-aresta-grupo.is-rastreada .inv-aresta { stroke-width: 2.8; }
.inv-world.is-rastreando .inv-aresta-grupo:not(.is-rastreada) .inv-aresta-badge { opacity: 0; }
.inv-world.is-rastreando .inv-aresta-grupo.is-rastreada .inv-aresta-badge { display: block; opacity: 1; }

/* ── Controles ────────────────────────────────────────────────────────── */
.inv-canvas-search {
    position: absolute; z-index: 16; top: calc((var(--inv-casebar-h) - 38px) / 2); right: 14px; display: flex; align-items: center; gap: 8px;
    width: min(310px, calc(100% - 88px)); min-height: 38px; box-sizing: border-box; padding: 0 11px; color: var(--ui-text-muted);
    background: color-mix(in srgb, var(--ui-surface) 96%, transparent); border: 1px solid var(--ui-border-soft); border-radius: 8px;
    box-shadow: 0 4px 14px rgba(15,23,42,.08);
}
.inv-canvas-search:focus-within { color: var(--ui-action); border-color: var(--ui-action); box-shadow: 0 0 0 3px rgba(30,70,121,.12); }
.inv-canvas-search svg { width: 16px; height: 16px; flex: 0 0 auto; }
.inv-canvas-search .inv-busca { width: 100%; min-height: 36px; padding: 0; background: transparent; border: 0; box-shadow: none; }
.inv-canvas-search .inv-busca:focus { border: 0; box-shadow: none; }

.inv-toolbar {
    position: absolute; z-index: 15; top: calc(var(--inv-casebar-h) + 12px); left: 14px; display: flex; flex-direction: column; gap: 3px;
    padding: 5px; background: color-mix(in srgb, var(--ui-surface) 97%, transparent); border: 1px solid var(--ui-border-soft); border-radius: 12px;
    box-shadow: 0 5px 16px rgba(15,23,42,.1);
}
.inv-tool {
    position: relative; display: grid; place-items: center; width: 36px; height: 36px; min-height: 0; padding: 0;
    color: var(--ui-text-soft); background: transparent; border: 0; border-radius: 8px; cursor: pointer;
}
.inv-tool[hidden] { display: none; }
.inv-tool:hover, .inv-tool:focus-visible { color: var(--ui-action); background: var(--ui-tint-action-bg); outline: none; }
.inv-tool[aria-pressed="true"] { color: #fff; background: var(--ui-action-solido); }
.inv-tool svg { width: 18px; height: 18px; }
.inv-tool::after {
    content: attr(data-label); position: absolute; left: calc(100% + 9px); top: 50%; padding: 5px 8px;
    color: #fff; background: var(--ui-action-solido); border-radius: 5px; font-size: 14px; font-weight: 650;
    line-height: 1; white-space: nowrap; opacity: 0; pointer-events: none; transform: translateY(-50%);
}
.inv-tool:focus-visible::after { opacity: 1; }
.inv-toolbar .inv-tool::after { display: none; }
.inv-tools-grupo { display: flex; flex-direction: column; gap: 3px; padding-bottom: 6px; border-bottom: 1px solid var(--ui-border); }
.inv-tools-grupo:last-child { padding-bottom: 0; border-bottom: 0; }
.inv-tool-tooltip { position: fixed; z-index: 40; max-width: min(280px, calc(100vw - 20px)); padding: 8px 10px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text); font: 600 14px/1.4 var(--font-sans); pointer-events: none; }
.inv-tool-tooltip[hidden] { display: none; }
@media (max-width: 760px) {
    .inv-tools-grupo { flex-direction: row; align-items: center; padding: 0 5px 0 0; border-bottom: 0; border-right: 1px solid var(--ui-border); }
    .inv-tools-grupo:last-child { padding-right: 0; border-right: 0; }
}
/* No toque o `:hover` GRUDA depois do tap e o balão fica pendurado sobre o quadro até o próximo
   toque em outro lugar. Ponteiro fino continua com a dica; dedo, não. */
@media (hover: hover) {
    .inv-tool:hover::after { opacity: 1; }
}
.inv-tool-separador { display: block; width: 24px; height: 1px; margin: 3px auto; background: var(--ui-surface-strong); }
/* Botão que existe mas ainda não age (dossiê fora da janela). Apagado + borda tracejada, o mesmo
   vocabulário do tour da topbar: anuncia "vai abrir", não "quebrou". `pointer-events: none` evita
   o clique morto; o foco por teclado continua chegando, e o `aria-disabled` explica. */
.inv-tool.is-breve {
    opacity: 0.45;
    border-style: dashed;
    pointer-events: none;
}

.inv-tool-badge {
    position: absolute; top: -5px; right: -5px; display: grid; place-items: center; min-width: 20px; height: 20px;
    padding: 0 4px; color: #fff; border: 2px solid var(--ui-border-soft); border-radius: 999px; font-size: 14px; font-weight: 800;
    font-variant-numeric: tabular-nums; line-height: 1;
}

.inv-removidos-painel {
    position: absolute; z-index: 18; top: calc(var(--inv-casebar-h) + 12px); left: 64px; width: min(360px, calc(100% - 132px));
    max-height: min(460px, calc(100% - var(--inv-casebar-h) - 26px)); overflow: hidden; color: var(--ui-text-soft);
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 10px; box-shadow: 0 16px 38px rgba(15,23,42,.18);
}
.inv-removidos-painel[hidden] { display: none; }
.inv-removidos-topo { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 13px 14px; border-bottom: 1px solid var(--ui-border-soft); }
.inv-removidos-topo strong { display: block; color: var(--ui-text); font-size: 14px; }
.inv-removidos-topo span { display: block; margin-top: 3px; color: var(--ui-text-muted); font-size: 14px; line-height: 1.4; }
.inv-removidos-fechar { width: 26px; height: 26px; flex: 0 0 auto; padding: 0; color: var(--ui-text-muted); background: transparent; border: 0; border-radius: 5px; font-size: 20px; line-height: 1; cursor: pointer; }
.inv-removidos-fechar:hover, .inv-removidos-fechar:focus-visible { color: var(--ui-action); background: var(--ui-tint-action-bg); outline: none; }
.inv-removidos-lista { max-height: 360px; overflow-y: auto; padding: 6px; }
.inv-removido-item { display: flex; align-items: center; gap: 10px; padding: 9px 8px; border-radius: 7px; }
.inv-removido-item + .inv-removido-item { border-top: 1px solid var(--ui-border-soft); }
.inv-removido-item > div { min-width: 0; flex: 1; }
.inv-removido-item strong, .inv-removido-item span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.inv-removido-item strong { color: var(--ui-text-soft); font-size: 14px; }
.inv-removido-item span { margin-top: 2px; color: var(--ui-text-muted); font-size: 14px; }
.inv-restaurar { flex: 0 0 auto; min-height: 28px; padding: 0 9px; color: var(--ui-action); background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 6px; font-size: 14px; font-weight: 700; cursor: pointer; }
.inv-restaurar:hover, .inv-restaurar:focus-visible { color: #fff; background: var(--ui-action-solido); border-color: var(--ui-action); outline: none; }
.inv-restaurar:disabled { cursor: wait; opacity: .55; }

/* Laço: retângulo de seleção do Shift+arrasto. Acima dos cards, abaixo de qualquer painel. */
.inv-laco {
    position: absolute; z-index: 13; pointer-events: none;
    background: rgba(30,70,121,.10); border: 1px solid var(--ui-action); border-radius: 3px;
}
.inv-laco[hidden] { display: none; }

/* Barra de bloco: nasce ao centro, logo abaixo da faixa do caso. */
.inv-lote {
    position: absolute; z-index: 16; top: calc(var(--inv-casebar-h) + 12px); left: 50%; transform: translateX(-50%);
    display: flex; flex-wrap: wrap; align-items: center; gap: 2px; max-width: calc(100% - 160px);
    padding: 5px 7px; background: color-mix(in srgb, var(--ui-surface) 97%, transparent); border: 1px solid var(--ui-border-soft); border-radius: 10px;
    box-shadow: 0 5px 16px rgba(15,23,42,.12);
}
.inv-lote[hidden] { display: none; }
.inv-lote-total { padding: 0 6px; color: var(--ui-action); font-size: 14px; font-weight: 700; white-space: nowrap; }
.inv-lote-rotulo {
    padding: 0 3px 0 5px; color: var(--ui-text-muted); font-size: 14px; font-weight: 700; letter-spacing: 0; white-space: nowrap;
}
.inv-lote-separador { width: 1px; height: 18px; margin: 0 3px; background: var(--ui-surface-strong); }
.inv-lote-acao {
    min-height: 0; padding: 5px 8px; color: var(--ui-text-soft); font-size: 14px; line-height: 1.1;
    white-space: nowrap; background: transparent; border: 0; border-radius: 7px; cursor: pointer;
}
.inv-lote-acao:hover, .inv-lote-acao:focus-visible { color: var(--ui-action); background: var(--ui-tint-action-bg); outline: none; }
.inv-lote-acao.is-perigo { color: var(--ui-tint-red-text); }
.inv-lote-acao.is-perigo:hover, .inv-lote-acao.is-perigo:focus-visible { color: var(--ui-tint-red-text); background: var(--ui-tint-red-bg); }
.inv-lote-acao.is-discreta { color: var(--ui-text-muted); }

.inv-filtros {
    position: absolute; z-index: 14; left: 14px; bottom: 14px; display: flex; align-items: center; gap: 5px;
    max-width: calc(100% - 240px); padding: 6px; overflow: visible;
    background: color-mix(in srgb, var(--ui-surface) 96%, transparent); border: 1px solid var(--ui-border-soft); border-radius: 9px;
    box-shadow: 0 3px 11px rgba(15,23,42,.08);
}
.inv-filtros-titulo { padding: 0 5px; color: var(--ui-text-muted); font-size: 14px; font-weight: 700; letter-spacing: 0; }
.inv-filtros-opcoes { display: flex; align-items: center; gap: 4px; min-width: 0; overflow-x: auto; scrollbar-width: none; }
.inv-filtros-opcoes::-webkit-scrollbar { display: none; }
.inv-filtro {
    display: inline-flex; align-items: center; gap: 5px; min-height: 26px; padding: 0 8px; flex: 0 0 auto;
    color: var(--ui-text-soft); background: var(--ui-surface-muted); border: 1px solid var(--ui-border-soft); border-radius: 999px;
    font-size: 14px; font-weight: 650; white-space: nowrap; cursor: pointer;
}
.inv-filtro::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: var(--inv-filtro-cor, var(--ui-surface-strong)); }
.inv-filtro[aria-pressed="false"] { color: var(--ui-text-muted); background: var(--ui-surface); border-style: dashed; opacity: 1; }
.inv-filtro:hover, .inv-filtro:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 1px; }
.inv-filtro[aria-pressed="false"]::before { background: transparent; box-shadow: inset 0 0 0 1px var(--inv-filtro-cor, var(--ui-action)); }
.inv-confianca { position: relative; flex: 0 0 auto; }
.inv-confianca summary { list-style: none; padding: 5px 7px; color: var(--ui-text-muted); font-size: 14px; font-weight: 650; cursor: pointer; }
.inv-confianca summary::-webkit-details-marker { display: none; }
.inv-confianca small { display: block; font-size: 14px; font-weight: 400; white-space: nowrap; }
.inv-confianca-popover {
    position: absolute; left: 0; bottom: calc(100% + 10px); width: 220px; padding: 8px;
    background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 8px; box-shadow: 0 12px 28px rgba(15,23,42,.16);
}
.inv-confianca-popover p { display: flex; align-items: center; gap: 7px; margin: 0; padding: 5px 4px; color: var(--ui-text-soft); font-size: 14px; }
.inv-confianca-popover p > span { width: 18px; height: 2px; flex: 0 0 auto; border-radius: 1px; }
.inv-confianca-popover p.is-tracejado > span { height: 0; background: transparent; border-top: 2px dashed var(--ui-border-strong); }
.inv-confianca-popover p.is-declarada > span { height: 0; background: transparent; border-top: 2px dotted var(--ui-border-strong); }

.inv-zoom {
    position: absolute; right: 14px; bottom: 14px; display: flex; align-items: center; gap: 2px;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 4px; padding: 2px;
}
.inv-zoom-btn {
    width: 26px; height: 26px; font-size: 15px; line-height: 1; color: var(--ui-text-soft);
    background: transparent; border: 0; border-radius: 3px; cursor: pointer;
}
.inv-zoom-btn:hover { background: var(--ui-surface-strong); }
.inv-zoom-valor { font-size: 14px; color: var(--ui-text-muted); min-width: 48px; text-align: center; font-variant-numeric: tabular-nums; }
.inv-fora-tela {
    position: absolute; right: 0; bottom: calc(100% + 8px); white-space: nowrap;
    padding: 6px 9px; border: 1px dashed var(--ui-border-strong); border-radius: 6px;
    background: var(--ui-surface); color: var(--ui-text-muted); font: inherit; font-size: 14px; cursor: pointer;
}
.inv-fora-tela[hidden] { display: none; }
.inv-fora-tela:hover, .inv-fora-tela:focus-visible { color: var(--ui-action); outline: 2px solid var(--ui-action); outline-offset: 2px; }


.inv-vazio {
    position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center;
    justify-content: center; text-align: center; padding: 24px; gap: 6px;
}
.inv-vazio-titulo { font-size: 14px; font-weight: 700; color: var(--ui-text-soft); }
.inv-vazio-texto { font-size: 14px; color: var(--ui-text-muted); max-width: 420px; }
.inv-vazio-link {
    margin-top: 6px; font-size: 14px; font-weight: 600; color: #fff; background: var(--ui-action-solido);
    padding: 8px 14px; border-radius: 4px; text-decoration: none;
}

/* ── Painel lateral sobreposto ──────────────────────────────────────────
   O drawer era um segundo item flex de 320px. Ao abrir, roubava essa largura do canvas e fazia a
   rede inteira parecer mudar de lugar. Agora ocupa a mesma caixa, por cima do canto direito: a
   geometria do quadro permanece estável e o nó selecionado continua visível ao fundo. */
.inv-drawer {
    position: absolute; z-index: 20; top: 0; right: 0; bottom: 0;
    width: clamp(460px, 34%, 560px); max-width: calc(100% - 24px); box-sizing: border-box;
    background: var(--ui-surface); border: 0; border-left: 1px solid var(--ui-border); border-radius: 0 10px 10px 0;
    display: flex; flex-direction: column; overflow: hidden;
    box-shadow: -22px 0 48px rgba(15,23,42,.18);
    animation: inv-drawer-entrar-lado 160ms ease-out;
}
.inv-drawer[hidden] { display: none; }
.inv-drawer-topo {
    display: flex; align-items: center; gap: 15px; min-height: 104px; padding: 22px 24px;
    border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface);
}
.inv-drawer-icone {
    display: grid; place-items: center; width: 54px; height: 54px; flex: 0 0 auto;
    color: #fff; background: var(--ui-action-solido); border-radius: 11px;
    box-shadow: inset 0 0 0 1px rgba(255,255,255,.16);
}
.inv-drawer-icone svg { width: 27px; height: 27px; }
.inv-drawer-identidade { min-width: 0; flex: 1 1 auto; }
/* O NOME do nó era 12px e o TIPO dele 18px — hierarquia invertida: quem entra no drawer procura
   de quem é a ficha, não a categoria. O tipo virou kicker; o nome, o título. */
.inv-drawer-modo {
    color: var(--ui-text-muted); font-size: 14px; font-weight: 750; letter-spacing: 0; line-height: 1.3;
}
.inv-drawer-titulo {
    margin-top: 4px; color: var(--ui-text); font-size: 16px; font-weight: 760; line-height: 1.28;
    overflow-wrap: break-word; word-break: break-word;
    display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
}
.inv-drawer-sub { margin-top: 3px; color: var(--ui-text-muted); font-size: 14px; font-variant-numeric: tabular-nums; }
.inv-drawer-x {
    display: grid; place-items: center; width: 38px; height: 38px; flex: 0 0 auto; margin-left: auto;
    padding: 0; color: var(--ui-text-faint); background: transparent; border: 0; border-radius: 8px;
    font-size: 27px; font-weight: 300; line-height: 1; cursor: pointer;
}
.inv-drawer-x:hover { color: var(--ui-text-soft); }
.inv-drawer-x:focus-visible { outline: 2px solid rgba(30,70,121,.3); outline-offset: 2px; }
.inv-drawer-corpo { padding: 20px 24px 30px; overflow-y: auto; font-size: 14px; color: var(--ui-text-soft); }
.inv-inspetor-abas { display: flex; flex: 0 0 auto; overflow-x: auto; border-bottom: 1px solid var(--ui-border); padding: 0 15px; gap: 4px; }
.inv-inspetor-abas[hidden], [data-inv-painel][hidden] { display: none; }
.inv-inspetor-abas button { flex: 0 0 auto; min-height: 44px; padding: 8px; border: 0; border-bottom: 3px solid var(--ui-border-soft); background: var(--ui-surface); color: var(--ui-text-soft); font: 600 14px var(--font-sans); cursor: pointer; }
.inv-inspetor-abas button[aria-selected="true"] { color: var(--ui-action); border-bottom-color: var(--ui-action); }
.inv-inspetor-abas button:hover { background: var(--ui-surface-muted); }
.inv-inspetor-abas button:focus-visible, [data-inv-painel]:focus-visible { outline: 2px solid var(--ui-action); outline-offset: -2px; }
[data-inv-painel]:empty::before { content: 'Nenhum registro neste nó.'; color: var(--ui-text-muted); font-size: 14px; }
/* ── Grade de dados do drawer ───────────────────────────────────────────
   TODO par rótulo/valor do painel — identidade, relações, certidões, processos, resultado de
   consulta — usa esta mesma grade. Antes eram três primitivas divergentes (`inv-resumo-item` em
   grid de 42%, `inv-linha` em flex `space-between`, `inv-resultado-item` empilhado em 2 colunas)
   e o valor saía alinhado à DIREITA: texto longo (endereço, natureza jurídica, movimentação
   processual) quebrava com a margem esquerda serrilhada e o painel parecia jogado. Rótulo em
   coluna fixa, valor sempre à esquerda, quebra contida na própria coluna. */
.inv-resumo {
    display: block; margin: 0 0 8px; padding: 2px 13px; background: var(--ui-surface);
    border: 1px solid var(--ui-border-soft); border-radius: 8px;
}
.inv-resumo-fonte { margin: 0 0 18px; color: var(--ui-text-faint); font-size: 14px; line-height: 1.45; }
.inv-resumo-item,
.inv-linha {
    display: grid; grid-template-columns: clamp(84px, 29%, 124px) minmax(0, 1fr);
    align-items: baseline; gap: 3px 14px; min-width: 0; padding: 8px 0;
    border-bottom: 1px solid var(--ui-border-soft);
}
.inv-resumo-item:last-child,
.inv-linha:last-child { border-bottom: 0; }
.inv-resumo-item > span,
.inv-linha-rotulo {
    min-width: 0; color: var(--ui-text-muted); font-size: 14px; font-weight: 650; line-height: 1.45;
    overflow-wrap: break-word; word-break: break-word;
}
.inv-resumo-item > strong,
.inv-linha-valor {
    min-width: 0; color: var(--ui-text); font-size: 14px; font-weight: 650; line-height: 1.45;
    text-align: left; overflow-wrap: break-word; word-break: break-word;
}
/* Documento, data, telefone e dinheiro alinham dígito com dígito. */
.inv-resumo-item > strong.is-num,
.inv-linha-rotulo.is-num,
.inv-linha-valor.is-num { font-variant-numeric: tabular-nums; }
/* Segunda linha do valor: contexto do dado (desde quando, validade, origem), nunca o dado. */
.inv-dl-nota {
    display: block; margin-top: 2px; color: var(--ui-text-muted); font-size: 14px; font-weight: 500;
    line-height: 1.4; overflow-wrap: anywhere;
}
.inv-avancado { margin-top: 2px; }
.inv-avancado-titulo { margin: 0 0 13px; color: var(--ui-text); font-size: 15px; font-weight: 760; line-height: 1.35; }
.inv-detalhes-grupo { display: grid; gap: 12px; margin: 0 0 18px; }
.inv-pessoa-resumo { padding: 16px; margin-bottom: 16px; border: 1px solid var(--ui-border-soft); border-radius: 8px; background: var(--ui-surface-muted); }
.inv-pessoa-nome { margin: 0 0 12px; color: var(--ui-text); font-size: 16px; font-weight: 750; line-height: 1.5; overflow-wrap: anywhere; }
.inv-pessoa-origem { margin: 6px 0 12px; font-size: 14px; line-height: 1.5; color: var(--ui-text-muted); overflow-wrap: anywhere; }
.inv-pessoa-fonte { margin-bottom: 16px; padding-bottom: 14px; border-bottom: 1px solid var(--ui-border-soft); }
.inv-pessoa-fonte:last-child { margin-bottom: 0; padding-bottom: 0; border-bottom: 0; }
.inv-pessoa-fonte h3 { color: var(--ui-text); font-size: 16px; font-weight: 700; line-height: 1.5; }
.inv-pessoa-obito { padding: 10px; margin: 10px 0; background: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text); border-radius: 6px; font-size: 14px; line-height: 1.5; }
.inv-pessoa-renda { display: grid; gap: 4px; padding: 14px; margin: 12px 0; background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); border-radius: 6px; font-size: 14px; line-height: 1.5; }
.inv-pessoa-renda strong { font-size: 20px; font-variant-numeric: tabular-nums; }
.inv-pessoa-relacao { width: 100%; text-align: left; white-space: normal; }
.inv-pessoa-status { display: grid; gap: 5px; padding: 12px; margin: 10px 0; border: 1px solid; border-radius: 6px; line-height: 1.5; }
.inv-pessoa-status strong { color: inherit; font-size: 18px; font-weight: 750; }
.inv-pessoa-status span { color: inherit; font-size: 14px; }
.inv-cpf-comparativo { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 10px 0 16px; }
.inv-cpf-comparativo th, .inv-cpf-comparativo td {
    padding: 10px 6px; border-bottom: 1px solid var(--ui-border-soft); vertical-align: top;
    text-align: left; font-size: 14px; line-height: 1.5; overflow-wrap: anywhere;
}
.inv-cpf-comparativo th { color: var(--ui-text-muted); font-weight: 650; }
.inv-cpf-comparativo thead th { color: var(--ui-text); }
.inv-cpf-comparativo thead th:first-child { width: 25%; }
.inv-cpf-comparativo td { color: var(--ui-text); font-variant-numeric: tabular-nums; }
.inv-cpf-comparativo td.is-documento { white-space: nowrap; }
.inv-cpf-comparativo thead span { display: block; color: var(--ui-text-muted); font-weight: 400; }
.inv-cpf-comparativo .inv-resultado-acoes { display: grid; gap: 6px; }
.inv-cpf-comparativo .inv-resultado-acao { white-space: normal; }
@media (max-width: 640px) {
    .inv-cpf-comparativo, .inv-cpf-comparativo thead, .inv-cpf-comparativo tbody { display: block; }
    .inv-cpf-comparativo { width: calc(100% + 20px); margin-left: -10px; margin-right: -10px; }
    .inv-cpf-comparativo tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .inv-cpf-comparativo thead th:first-child { display: none; }
    .inv-cpf-comparativo tbody th { grid-column: 1 / -1; padding-bottom: 0; border-bottom: 0; }
    .inv-cpf-comparativo tbody td { padding-top: 4px; }
    .inv-cpf-comparativo td.is-documento { padding-left: 2px; padding-right: 2px; }
}
.inv-pessoa-grupos summary:focus-visible { outline: 2px solid var(--ui-action); outline-offset: -3px; }
.inv-pessoa-grupos .inv-resultado-acao { min-height: 44px; }
.inv-detalhe { border: 1px solid var(--ui-border-soft); border-radius: 8px; background: var(--ui-surface-muted); overflow: hidden; }
.inv-detalhe summary {
    display: flex; align-items: center; gap: 11px; min-height: 50px; padding: 10px 14px; list-style: none;
    color: var(--ui-text); background: var(--ui-surface-muted); font-size: 14px; font-weight: 720; cursor: pointer;
}
.inv-detalhe summary::-webkit-details-marker { display: none; }
.inv-detalhe summary::after { content: '+'; margin-left: 2px; color: var(--ui-text-muted); font-size: 18px; font-weight: 400; }
.inv-detalhe[open] summary::after { content: '−'; }
.inv-detalhe-icone {
    display: grid; place-items: center; width: 30px; height: 30px; flex: 0 0 auto;
    color: var(--ui-text-muted); background: var(--ui-surface-muted); border-radius: 7px;
}
.inv-detalhe-icone svg { width: 17px; height: 17px; }
.inv-detalhe-contagem {
    margin-left: auto; min-width: 20px; color: var(--ui-text-soft); background: var(--ui-tint-action-bg); border-radius: 999px;
    padding: 2px 7px; font-size: 14px; font-weight: 700; text-align: center;
    font-variant-numeric: tabular-nums;
}
/* O nome empurra contagem e sinal de abrir para a direita: sem ele, o `+` do grupo sem
   contagem ("Anotação do caso") colava no título. */
/* Cruzamento de fontes: selo de corroboração (2+ fontes) destaca em cor de ação;
   divergência usa o tom âmbar e marca o cartão. */
.inv-detalhe-contagem.is-corrobora { color: var(--ui-tint-action-text); background: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); }
.inv-detalhe-contagem.is-divergente { color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); }
.inv-acao.is-divergencia { border-color: var(--ui-tint-amber-border); background: var(--ui-tint-amber-bg); }
.inv-detalhe-nome { flex: 1 1 auto; min-width: 0; }
.inv-detalhe-corpo { padding: 13px 15px; border-top: 1px solid var(--ui-border-soft); background: var(--ui-surface); }
/* Última seção do corpo não deixa faixa vazia sob a tabela. */
.inv-detalhe-corpo > .inv-secao:last-child,
.inv-detalhe-corpo > .inv-acao:last-child { margin-bottom: 0; }
.inv-acao > .inv-secao:last-child { margin-bottom: 0; }
.inv-secao { margin-bottom: 14px; }
/* "O que a consulta respondeu": a frase da própria origem, os pares rotulados e as relações.
   Índigo porque é o corpo do card de consulta, que já é índigo no quadro. */
.inv-resposta-frase {
    margin: 0 0 12px; padding: 9px 11px; border-radius: 6px; border: 1px solid var(--ui-tint-purple-border);
    background: var(--ui-tint-purple-bg); color: var(--ui-tint-action-text); font-size: 14px; line-height: 1.5; overflow-wrap: anywhere;
}
.inv-resposta-lista-titulo {
    display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 6px;
    color: var(--ui-text-soft); font-size: 14px; font-weight: 700; letter-spacing: 0;
}
/* A contagem herda a nota de contexto, mas sem virar segunda linha: aqui ela fica ao lado. */
.inv-resposta-lista-titulo .inv-dl-nota { display: inline; margin-top: 0; letter-spacing: 0; text-transform: none; }
.inv-resposta-linha {
    margin: 0 0 5px; padding: 6px 9px; border-left: 2px solid var(--ui-tint-purple-border); background: var(--ui-surface-muted);
    color: var(--ui-text); font-size: 14px; line-height: 1.45; overflow-wrap: anywhere;
}
.inv-resposta-linha:last-child { margin-bottom: 0; }
.inv-secao-titulo { font-size: 14px; font-weight: 700; letter-spacing: 0; color: var(--ui-text-muted); margin-bottom: 6px; }
.inv-aviso {
    background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); border-radius: 4px; padding: 8px 10px;
    font-size: 14px; color: var(--ui-tint-amber-text); line-height: 1.4;
}
.inv-dica { font-size: 14px; color: var(--ui-text-muted); line-height: 1.45; margin: 6px 0; }
/* O que o bloco NÃO afirma vive na mesma dica, em âmbar: correlação lida como conclusão é o
   defeito que essa linha existe para evitar. */
.inv-dica.is-limite { color: var(--ui-tint-amber-text); }
/* Cabeçalho de cartão do dossiê: título à esquerda, chip à direita. `.inv-acao-topo` é grid de
   42px para a marca do órgão e espremia o título nessa coluna; `.inv-no-chip` é `position:
   absolute` do card da rede e saía do fluxo aqui. */
.inv-ficha-topo { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.inv-ficha-chip, .inv-validade {
    flex: none; padding: 3px 8px; border-radius: 999px; font-size: 14px; font-weight: 700;
    letter-spacing: .03em; white-space: nowrap;
    color: var(--ui-text-soft); background: var(--ui-tint-action-bg);
}
/* Validade é semáforo: vencida, vencendo (15 dias) e válida se leem antes da leitura da data.
   "Sem validade declarada" fica CINZA de propósito — não é vencimento. */
.inv-validade.is-valida { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); }
.inv-validade.is-vencendo { color: var(--ui-tint-amber-text); background: var(--ui-tint-amber-bg); }
.inv-validade.is-vencida { color: var(--ui-tint-red-text); background: var(--ui-tint-red-bg); }
.inv-validade.is-indefinida { color: var(--ui-text-soft); background: var(--ui-surface-strong); }
.inv-dica a { color: var(--ui-action); text-decoration: underline; }
.inv-link-discreto { padding: 0; color: var(--ui-action); background: transparent; border: 0; font: inherit; font-weight: 700; text-decoration: underline; cursor: pointer; }
.inv-erro { font-size: 14px; color: var(--ui-tint-red-text); line-height: 1.45; margin-top: 6px; }
.inv-ok { font-size: 14px; color: var(--ui-tint-green-text); line-height: 1.45; margin-top: 6px; }
/* Guardar um alvo é confirmação de identidade, não alerta. O bloco neutro separa claramente
   cadastro de investigado da carteira de clientes e dá espaço próprio à ação principal. */
.inv-guardar-intro { margin: 0 0 13px; color: var(--ui-text-soft); font-size: 14px; line-height: 1.55; }
.inv-guardar-entidade {
    padding: 11px 12px; border: 1px solid var(--ui-border-soft); border-left: 3px solid var(--ui-action);
    border-radius: 6px; background: var(--ui-surface);
}
.inv-guardar-entidade-label {
    display: block; color: var(--ui-text-muted); font-size: 14px; font-weight: 750;
    letter-spacing: 0;
}
.inv-guardar-entidade strong {
    display: block; margin-top: 4px; color: var(--ui-text); font-size: 14px;
    line-height: 1.4; overflow-wrap: anywhere;
}
.inv-guardar-entidade-meta { display: block; margin-top: 4px; color: var(--ui-text-muted); font-size: 14px; line-height: 1.4; }
.inv-guardar-acoes { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--ui-border-soft); }
.inv-guardar-acoes .inv-btn { width: 100%; min-height: 38px; }
.inv-guardar-sem-custo { display: block; margin-top: 6px; color: var(--ui-text-muted); font-size: 14px; text-align: center; }
/* Sugestão de identidade: máscara bate com alguém conhecido, mas o nome escrito é outro. Cor de
   atenção (#b45309, o mesmo token do chip "Sem CPF"), porque é pergunta pendente e não achado. */
.inv-sugestao {
    border: 1px solid var(--ui-border-soft); border-left: 3px solid var(--ui-tint-amber-border); border-radius: 4px;
    background: var(--ui-surface); padding: 9px 10px; margin: 0 0 10px;
}
.inv-sugestao-titulo { font-size: 14px; font-weight: 700; color: var(--ui-tint-amber-text); margin-bottom: 8px; }
.inv-sugestao-item {
    display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between;
    padding: 7px 0; border-top: 1px solid var(--ui-tint-amber-border);
}
.inv-sugestao-item:first-of-type { border-top: 0; padding-top: 0; }
.inv-sugestao-nome { font-size: 14px; font-weight: 600; color: var(--ui-text); }
.inv-sugestao-sub { font-size: 14px; color: var(--ui-tint-amber-text); margin-top: 2px; }
.inv-rotulo { display: block; font-size: 14px; font-weight: 600; color: var(--ui-text-soft); margin: 10px 0 4px; }
.inv-campo {
    width: 100%; box-sizing: border-box; border: 1px solid var(--ui-border); border-radius: 4px;
    padding: 7px 8px; font-size: 14px; color: var(--ui-text); background: var(--ui-surface); font-family: inherit;
}
.inv-campo:focus { outline: none; border-color: var(--ui-action); box-shadow: 0 0 0 2px rgba(30,70,121,.18); }
.inv-campo[hidden] { display: none; }
.inv-campo.is-erro { border-color: var(--ui-tint-red-border); background: var(--ui-tint-red-bg); }
.inv-campo.is-erro:focus { border-color: var(--ui-tint-red-border); box-shadow: 0 0 0 2px rgba(185,28,28,.18); }
.inv-btn:disabled { cursor: not-allowed; opacity: .55; }
.inv-inline { display: flex; gap: 6px; align-items: center; }
.inv-inline .inv-campo { flex: 1 1 auto; }
.inv-inline .inv-btn { flex: 0 0 auto; }
.inv-mono { font-variant-numeric: tabular-nums; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }

/* ── As três fases do painel do nó ───────────────────────────────────────
   Escolher → parâmetros → confirmar. As duas últimas ocupam o drawer inteiro e, como o
   acompanhamento, nasceram sem uma linha de CSS: `.inv-fase-topo`, `.inv-fase-passo`,
   `.inv-confirma` e `.inv-param` caíam como texto colado ("FonteFicha da pessoa"), justamente na
   tela que existe para a pessoa CONFERIR o que vai ser cobrado antes de clicar. */
.inv-fase-topo {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    margin: 0 0 12px; padding-bottom: 10px; border-bottom: 1px solid var(--ui-border-soft);
}
.inv-fase-voltar {
    display: inline-flex; align-items: center; gap: 5px; margin-left: -7px; padding: 5px 9px 5px 7px;
    color: var(--ui-text-soft); background: transparent; border: 1px solid transparent; border-radius: 5px;
    font-family: inherit; font-size: 14px; font-weight: 650; line-height: 1.3; cursor: pointer;
}
.inv-fase-voltar:hover { color: var(--ui-action); background: var(--ui-surface-muted); border-color: var(--ui-border-soft); }
.inv-fase-voltar:focus-visible { outline: 2px solid rgba(30,70,121,.3); outline-offset: 1px; }
.inv-fase-passo {
    flex: 0 0 auto; padding: 4px 9px; color: var(--ui-action); background: var(--ui-surface-muted);
    border: 1px solid var(--ui-border-soft); border-radius: 999px;
    font-size: 14px; font-weight: 750; letter-spacing: 0; white-space: nowrap;
}

/* Fase 2: um campo por bloco, com rótulo, ajuda e erro pendurados nele. Sem o bloco, rótulo de um
   campo encostava no erro do anterior. */
.inv-param { margin-bottom: 13px; }
.inv-param:last-of-type { margin-bottom: 0; }
.inv-param > .inv-rotulo:first-child { margin-top: 0; }
.inv-param .inv-dica { margin: 5px 0 0; }
.inv-param .inv-erro { margin-top: 5px; }
.inv-campo-area { min-height: 64px; line-height: 1.45; resize: vertical; }

/* Fase 3: a nota fiscal do clique. Cabeçalho com a marca da origem (a mesma do cartão da fase 1,
   para a pessoa reconhecer que confirma o que escolheu), pares rótulo/valor e o valor destacado
   numa faixa própria — preço no meio de uma lista de linhas iguais é preço que não se lê. */
.inv-confirma {
    margin-bottom: 13px; overflow: hidden; background: var(--ui-surface);
    border: 1px solid var(--ui-border-soft); border-radius: 8px; box-shadow: 0 1px 2px rgba(15,23,42,.04);
}
.inv-confirma-fonte {
    display: flex; align-items: center; gap: 11px; padding: 11px 12px;
    background: var(--ui-tint-action-bg); border-bottom: 1px solid var(--ui-border-soft);
}
.inv-confirma-fonte .inv-acao-marca { flex: 0 0 auto; }
.inv-confirma-fonte-texto { min-width: 0; }
.inv-confirma-fonte-kicker {
    display: block; color: var(--ui-text-muted); font-size: 14px; font-weight: 750;
    letter-spacing: 0; line-height: 1.3;
}
.inv-confirma-fonte-texto strong {
    display: block; margin-top: 3px; color: var(--ui-text); font-size: 14px; font-weight: 700;
    line-height: 1.35; overflow-wrap: anywhere;
}
.inv-confirma-linha {
    display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 12px; align-items: baseline;
    padding: 9px 12px; border-top: 1px solid var(--ui-border-soft);
}
.inv-confirma-fonte + .inv-confirma-linha,
.inv-confirma-linha:first-child { border-top: 0; }
.inv-confirma-linha > span {
    color: var(--ui-text-muted); font-size: 14px; font-weight: 750; letter-spacing: 0; line-height: 1.5;
}
.inv-confirma-linha > strong {
    color: var(--ui-text); font-size: 14px; font-weight: 650; line-height: 1.45; overflow-wrap: anywhere;
}
.inv-confirma-linha.is-total {
    align-items: center; padding: 11px 12px; background: var(--ui-surface-muted); border-top: 1px solid var(--ui-border-soft);
}
.inv-confirma-linha.is-total > strong {
    color: var(--ui-action); font-size: 18px; font-weight: 780; line-height: 1.15;
    font-variant-numeric: tabular-nums;
}
.inv-confirma-linha.is-total.is-gratis > strong { color: var(--ui-tint-green-text); }

@media (max-width: 760px) {
    .inv-confirma-linha { grid-template-columns: 84px minmax(0, 1fr); gap: 10px; }
}

/* Cartão de ação: preço sempre à vista. Nas consultas curtas divide a linha do título; nas ofertas
   registrais do imóvel desce uma linha para não colidir com títulos e valores longos. */
.inv-acao { border: 1px solid var(--ui-border-soft); border-radius: 6px; padding: 9px 10px; margin-bottom: 8px; }
.inv-acao.is-indisponivel { background: var(--ui-surface-muted); opacity: .85; }
.inv-acao-topo { display: grid; grid-template-columns: 42px minmax(0, 1fr); align-items: start; gap: 10px; }
.inv-acao-marca {
    position: relative; display: flex; width: 42px; height: 42px; box-sizing: border-box;
    align-items: center; justify-content: center; overflow: hidden; border: 1px solid var(--ui-border-soft);
    border-radius: 7px; background: var(--ui-action-solido);
}
.inv-acao-monograma {
    position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
    color: #fff; background: var(--ui-action-solido); font-size: 14px; font-weight: 800; letter-spacing: .02em;
}
.inv-acao-logo { position: relative; z-index: 1; width: 100%; height: 100%; box-sizing: border-box; padding: 4px; object-fit: contain; }
.inv-acao-conteudo { min-width: 0; }
.inv-acao-linha { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.inv-acao-titulo { min-width: 0; font-size: 14px; font-weight: 700; line-height: 1.3; color: var(--ui-text); overflow-wrap: anywhere; }
.inv-acao-preco { flex: 0 0 auto; font-size: 14px; font-weight: 700; color: var(--ui-text); white-space: nowrap; font-variant-numeric: tabular-nums; }
.inv-acao-preco.is-gratis { color: var(--ui-tint-green-text); }
.inv-acao-linha:has(.od-cota) { flex-wrap: wrap; gap: 3px 10px; }
.inv-acao-preco:has(.od-cota), .inv-catalogo-preco:has(.od-cota) { white-space: normal; min-width: 0; }
.inv-completa-item .inv-acao-preco { max-width: 44%; white-space: normal; text-align: right; }
.inv-completa-item:has(.od-cota) { flex-wrap: wrap; row-gap: 4px; }
.inv-completa-item:has(.od-cota) .inv-completa-rotulo { flex-basis: 9rem; }
.inv-completa-item .inv-acao-preco:has(.od-cota) { max-width: 100%; margin-left: auto; }
.inv-completa-item .od-cota { justify-content: flex-end; }
/* Investigação completa (Raio-X): card de entrada destacado no topo do drawer. */
.inv-completa-cta { display: flex; flex-direction: column; gap: 9px; padding: 14px; margin-bottom: 14px; border: 1px solid var(--ui-tint-action-border); border-radius: 11px; background: var(--ui-tint-action-bg); }
.inv-completa-cta-head { display: flex; align-items: center; gap: 10px; }
.inv-completa-cta-icone { flex: 0 0 auto; width: 30px; height: 30px; display: grid; place-items: center; border-radius: 8px; background: var(--ui-action); color: #fff; }
.inv-completa-cta-titulo { font-size: 15px; font-weight: 700; line-height: 1.2; color: var(--ui-tint-action-text); }
.inv-completa-cta-texto { margin: 0; font-size: 13px; line-height: 1.45; color: var(--ui-text-muted); }
.inv-completa-cta-btn { width: 100%; justify-content: center; margin-top: 1px; }
/* Investigação completa (Raio-X): lista de bases com checkbox, dois grupos e total ao vivo. */
.inv-completa-grupo-titulo { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--ui-text-muted); margin: 14px 0 6px; }
.inv-completa-lista { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 4px; }
.inv-completa-item { display: flex; align-items: center; gap: 10px; padding: 9px 11px; border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface); cursor: pointer; transition: border-color .12s, background .12s, opacity .12s; }
.inv-completa-item:hover { border-color: var(--ui-action); background: var(--ui-surface-strong); }
.inv-completa-item.is-off { opacity: .6; }
.inv-completa-item input[type="checkbox"] { flex: 0 0 auto; width: 17px; height: 17px; accent-color: var(--ui-action); cursor: pointer; }
.inv-completa-rotulo { flex: 1 1 auto; min-width: 0; font-size: 14px; line-height: 1.3; color: var(--ui-text); overflow-wrap: anywhere; }
.inv-completa-sub { display: block; margin-top: 2px; font-size: 12px; font-weight: 400; color: var(--ui-text-muted); }
.inv-completa-tag { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 999px; font-size: 11px; font-weight: 700; vertical-align: middle; background: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text); }
/* Rodapé encostado na borda do `.inv-drawer-corpo`: o `sticky` para no padding do corpo (30px; 24px
   no celular) e a lista vazava por baixo do card. Inset e margens negativas iguais ao padding. */
.inv-completa-rodape { position: sticky; bottom: -30px; z-index: 2; margin: 12px -24px -30px; padding: 10px 24px 14px; background: var(--ui-surface); border-top: 1px solid var(--ui-border); }
@media (max-width: 760px) {
    .inv-completa-rodape { bottom: -24px; margin: 12px -15px -24px; padding: 10px 15px 14px; }
}
.inv-completa-barra-total { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin: 0 0 9px; font-size: 15px; font-weight: 700; color: var(--ui-text); }
.inv-completa-barra-total .v { font-variant-numeric: tabular-nums; }
.inv-preco-plano { display: inline-flex; align-items: baseline; gap: 5px; white-space: nowrap; }
.inv-preco-original { color: var(--ui-text-faint); font-size: 1em; font-weight: 600; text-decoration: line-through; }
.inv-preco-efetivo { color: inherit; font-weight: 800; }
.inv-preco-efetivo.is-incluso { color: var(--ui-tint-green-text); }
.inv-btn-primario .inv-preco-original { color: rgba(255,255,255,.65); }
.inv-btn-primario .inv-preco-efetivo { color: #fff; }
.inv-acao-explica { font-size: 14px; color: var(--ui-text-muted); line-height: 1.4; margin: 3px 0 0; }
.inv-acao-contexto {
    display: flex; align-items: center; width: fit-content; max-width: 100%; margin: 6px 0 0;
    padding: 3px 7px; border: 1px solid var(--ui-border-soft); border-radius: 999px; color: var(--ui-text-soft);
    background: var(--ui-surface-muted); font-size: 14px; font-weight: 700; line-height: 1.35;
}
.inv-acao.is-oferta { padding: 11px; border-color: var(--ui-border-soft); }
.inv-acao.is-oferta .inv-acao-linha { display: block; }
.inv-acao.is-oferta .inv-acao-preco { display: block; margin-top: 3px; color: var(--ui-action); }
.inv-acao.is-oferta .inv-acao-explica { margin-top: 6px; }
.inv-coberturas { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 7px; }
.inv-cobertura-btn {
    display: inline-flex; align-items: center; gap: 5px; min-height: 25px; padding: 3px 8px;
    border: 1px solid; border-radius: 999px; font-size: 14px; font-weight: 700; line-height: 1.25;
    text-align: left; text-decoration: underline dotted; text-underline-offset: 2px; cursor: pointer;
}
.inv-cobertura-btn svg { width: 13px; height: 13px; flex: 0 0 auto; }
.inv-cobertura-btn:hover { color: var(--ui-action) !important; border-color: var(--ui-border-strong) !important; }
.inv-cobertura-btn:focus-visible { outline: 2px solid rgba(30,70,121,.3); outline-offset: 2px; }
.inv-btn {
    display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box;
    min-height: 34px; padding: 7px 12px; font-size: 14px; font-weight: 600; line-height: 1.3;
    text-align: center; color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border);
    border-radius: 4px; cursor: pointer;
}
.inv-btn:hover { background: var(--ui-surface-muted); border-color: var(--ui-border-strong); }
.inv-btn-primario { color: #fff; background: var(--ui-action-solido); border-color: var(--ui-action); }
.inv-btn-primario:hover { background: var(--ui-action-hover); }
.inv-btn-primario:has(.od-cota) { flex-wrap: wrap; gap: 5px; }
.inv-btn-primario .od-cota { justify-content: center; }
.inv-btn-primario .quotaBadge { background-color: var(--ui-surface) !important; }
.inv-btn-primario .quotaNote { color: inherit; }
.inv-acao-btn {
    width: 100%; min-height: 38px; margin-top: 8px; color: #fff; background: var(--ui-action-solido);
    border-color: var(--ui-action); text-decoration: none;
}
.inv-acao-btn:hover { color: #fff; background: var(--ui-action-hover); border-color: var(--ui-action); }
.inv-acao-btn:focus-visible {
    color: #fff; background: var(--ui-action-hover); border-color: var(--ui-action);
    outline: 2px solid rgba(30,70,121,.3); outline-offset: 2px;
}

.inv-busca {
    min-height: 34px; width: 190px; padding: 0 10px; font-size: 14px; color: var(--ui-text);
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 4px;
}
.inv-busca:focus { outline: none; border-color: var(--ui-action); box-shadow: 0 0 0 2px rgba(30,70,121,.18); }

/* Confirmação societária PF: o dump traz CPF mascarado, então a pessoa precisa conferir os dois
   lados do casamento antes de qualquer cobrança. */
.inv-confirmacao[hidden] { display: none; }
.inv-confirmacao { position: fixed; inset: 0; z-index: 70; display: grid; place-items: center; padding: 18px; }
.inv-confirmacao-fundo { position: absolute; inset: 0; background: rgba(15,23,42,.58); }
.inv-confirmacao-card {
    position: relative; width: min(100%, 480px); max-height: calc(100vh - 36px); overflow-y: auto;
    background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 7px;
    box-shadow: 0 22px 55px rgba(15,23,42,.3);
}
.inv-confirmacao-topo { display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--ui-border-soft); }
.inv-confirmacao-titulo { color: var(--ui-text); font-size: 14px; font-weight: 700; line-height: 1.3; }
.inv-confirmacao-sub { margin-top: 4px; color: var(--ui-text-muted); font-size: 14px; line-height: 1.45; }
.inv-confirmacao-x { margin-left: auto; padding: 0; border: 0; background: transparent; color: var(--ui-text-faint); cursor: pointer; font-size: 22px; line-height: 1; }
.inv-confirmacao-corpo { padding: 14px 16px; color: var(--ui-text-soft); font-size: 14px; }
.inv-confirmacao-dados { margin-top: 10px; border: 1px solid var(--ui-border-soft); border-radius: 5px; overflow: hidden; }
.inv-confirmacao-dados .inv-linha {
    display: grid; grid-template-columns: 108px minmax(0, 1fr); gap: 12px; align-items: start;
    padding: 7px 9px; border-bottom: 1px solid var(--ui-border-soft); font-size: 14px; line-height: 1.35;
}
.inv-confirmacao-dados .inv-linha:last-child { border-bottom: 0; }
.inv-confirmacao-dados .inv-linha-rotulo { color: var(--ui-text-muted); font-size: 14px; font-weight: 600; }
.inv-confirmacao-dados .inv-linha-valor { color: var(--ui-text); font-weight: 600; text-align: left; overflow-wrap: anywhere; }
.inv-confirmacao-atalho {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    margin-top: 10px; color: var(--ui-text-muted); font-size: 14px;
}
.inv-confirmacao-atalho-btn {
    flex: 0 0 auto; padding: 0; border: 0; background: transparent; color: var(--ui-action);
    font: inherit; font-weight: 700; text-decoration: underline; text-underline-offset: 2px; cursor: pointer;
}
.inv-confirmacao-atalho-btn:hover { color: var(--ui-tint-action-text); }
.inv-confirmacao-check {
    display: flex; align-items: flex-start; gap: 8px; margin-top: 10px; padding: 9px 10px;
    border: 1px solid var(--ui-border-soft); border-radius: 5px; background: var(--ui-surface-muted);
    color: var(--ui-text-soft); font-size: 14px; line-height: 1.4; cursor: pointer;
}
.inv-confirmacao-check input { flex: 0 0 auto; margin-top: 2px; accent-color: #1e4679; }
.inv-confirmacao-rodape { display: flex; justify-content: flex-end; gap: 8px; padding: 10px 16px; border-top: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted); }
.inv-confirmacao-rodape .inv-btn:disabled { cursor: not-allowed; opacity: .55; }

/* Catálogo dentro do quadro: a MESMA vitrine de `/app/consultas`, em lista marcável. O que muda
   é só a densidade — aqui a pergunta é "que fontes este caso usa?", não "o que eu compro agora?". */
.inv-acoes-rodape { margin-top: 13px; padding-top: 11px; border-top: 1px dashed var(--ui-border-soft); }
.inv-acoes-rodape .inv-dica { margin-top: 6px; }
.inv-catalogo-abrir { width: 100%; }
.inv-confirmacao-card.is-catalogo {
    display: flex; flex-direction: column; width: min(100%, 720px);
    max-height: calc(100vh - 36px); overflow: hidden;
}
.inv-catalogo-busca-caixa { padding: 10px 16px; border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface-muted); }
.inv-catalogo-lista { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding: 11px 16px 14px; }
.inv-catalogo-grupo + .inv-catalogo-grupo { margin-top: 14px; }
.inv-catalogo-grupo-titulo {
    display: flex; align-items: center; gap: 6px; margin-bottom: 6px;
    color: var(--ui-text-muted); font-size: 14px; font-weight: 700; letter-spacing: 0;
}
.inv-catalogo-grupo-total {
    padding: 0 5px; border-radius: 8px; background: var(--ui-tint-action-bg); color: var(--ui-text-soft);
    font-size: 14px; font-weight: 700; letter-spacing: 0;
}
.inv-catalogo-item {
    display: flex; gap: 9px; padding: 8px 9px; border: 1px solid var(--ui-border-soft); border-radius: 5px;
    background: var(--ui-surface); cursor: pointer;
}
.inv-catalogo-item + .inv-catalogo-item { margin-top: 6px; }
.inv-catalogo-item:hover { border-color: var(--ui-border-soft); background: var(--ui-surface-muted); }
.inv-catalogo-item input { flex: 0 0 auto; margin-top: 2px; accent-color: #1e4679; }
/* Fixa: marcada, sem checkbox editável e com o pino. O painel do nó não abre mão dela. */
.inv-catalogo-item.is-fixa { border-color: var(--ui-border-soft); background: var(--ui-surface-muted); cursor: default; }
.inv-catalogo-item.is-indisponivel { opacity: .62; }
/* A marca do órgão é a mesma peça do card do painel, um ponto menor: numa lista de 94 linhas ela
   é o que deixa reconhecer a fonte antes de ler o nome. */
.inv-catalogo-item .inv-acao-marca { flex: 0 0 auto; width: 34px; height: 34px; border-radius: 6px; }
.inv-catalogo-item .inv-acao-monograma { font-size: 14px; }
.inv-catalogo-item .inv-acao-logo { padding: 3px; }
.inv-catalogo-corpo { min-width: 0; flex: 1 1 auto; }
.inv-catalogo-linha { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.inv-catalogo-nome { color: var(--ui-text); font-size: 14px; font-weight: 700; line-height: 1.3; }
.inv-catalogo-preco { margin-left: auto; color: var(--ui-text); font-size: 14px; font-weight: 700; white-space: nowrap; }
.inv-catalogo-preco.is-gratis { color: var(--ui-tint-green-text); }
.inv-catalogo-fixada {
    display: inline-flex; align-items: center; gap: 3px; padding: 1px 6px 1px 4px; border-radius: 9px;
    background: var(--ui-action-solido); color: #fff; font-size: 14px; font-weight: 700; letter-spacing: .03em;
}
.inv-catalogo-pino { width: 11px; height: 11px; }
.inv-catalogo-explica { display: block; margin-top: 3px; color: var(--ui-text-soft); font-size: 14px; line-height: 1.4; }
.inv-catalogo-meta { display: block; margin-top: 4px; color: var(--ui-text-faint); font-size: 14px; line-height: 1.4; }
.inv-catalogo-parada { color: var(--ui-tint-amber-text); font-weight: 600; }
.inv-catalogo-erro { margin: 0; padding: 0 16px 9px; }
.inv-catalogo-rodape-total { margin-right: auto; color: var(--ui-text-muted); font-size: 14px; }

@media (max-width: 480px) {
    .inv-confirmacao-card.is-catalogo { max-height: calc(100vh - 20px); }
    /* O preço continua ancorado à direita; quando não cabe, o `flex-wrap` da linha o joga para
       a linha de baixo — colado no nome ele parecia parte do título da fonte. */
    .inv-catalogo-linha { row-gap: 2px; }
}

@media (max-width: 480px) {
    .inv-confirmacao { padding: 10px; }
    .inv-confirmacao-card { max-height: calc(100vh - 20px); }
    .inv-confirmacao-dados .inv-linha { grid-template-columns: 92px minmax(0, 1fr); gap: 8px; }
}

/* Busca: o que não casa APAGA, não some. Ver onde o achado está na rede é o produto. */
.inv-no.is-apagado { opacity: .18; }
.inv-no.is-achado { border-color: var(--ui-tint-amber-border); box-shadow: 0 0 0 2px rgba(180,83,9,.28); }

.inv-legenda-traco { display: inline-block; width: 16px; height: 2px; border-radius: 1px; }
.inv-legenda-tracejado {
    display: inline-block; width: 16px; height: 0; vertical-align: middle; margin-right: 4px;
    border-top: 2px dashed var(--ui-border-strong);
}

@keyframes inv-drawer-entrar-lado {
    from { opacity: 0; transform: translateX(18px); }
    to { opacity: 1; transform: translateX(0); }
}

/* Em tela estreita, 380px laterais cobririam praticamente o quadro inteiro. A mesma peça vira
   folha inferior: ainda preserva o canvas e deixa uma faixa da rede visível para manter contexto. */
@media (max-width: 760px) {
    /* Faixa do caso ocupa a linha inteira; a busca desce para a linha de baixo e o resto segue. */
    .inv-canvas { --inv-casebar-h: 120px; }
    .inv-casebar { padding: 0 10px 70px 6px; gap: 6px; }
    .inv-caso-resumo { left: 10px; right: 10px; flex-wrap: wrap; gap: 3px; }
    #inv-resumo-caso { flex: 1 1 100%; white-space: normal; }
    .inv-casebar-texto { flex-direction: column; align-items: stretch; gap: 0; flex: 1 1 auto; }
    .inv-casebar-nome { width: 100%; min-width: 0; font-size: 14px; }
    .inv-canvas { height: auto; min-height: 0; border-radius: 8px; }
    .inv-canvas-search { top: calc(var(--inv-casebar-h) + 8px); left: 10px; right: 10px; width: auto; }
    /* 🔴 A coluna de ferramentas custava 48px de LARGURA sobre um quadro de ~358px — 13% da rede
       tapada o tempo inteiro, e a busca começava em x=62 para desviar dela. Em faixa horizontal o
       custo vira altura, que é o que sobra no celular, e a busca recupera a linha inteira. Rola
       lateralmente quando os ícones não couberem, em vez de espremer o alvo de toque. */
    .inv-toolbar {
        left: 10px; top: calc(var(--inv-casebar-h) + 54px); flex-direction: row; align-items: center;
        /* Do tamanho dos ícones, não da tela: uma faixa branca de ponta a ponta taparia meia
           largura de rede para nada. Só encosta na borda quando os ícones exigirem. */
        width: max-content; max-width: calc(100% - 20px);
        gap: 2px; padding: 4px; overflow-x: auto; scrollbar-width: none; border-radius: 10px; touch-action: pan-x;
    }
    .inv-toolbar::-webkit-scrollbar { display: none; }
    .inv-tool { flex: 0 0 auto; width: 40px; height: 40px; }
    /* O balão apontava para a DIREITA da coluna; em faixa ele cairia sobre o ícone vizinho, e
       reposicioná-lo para baixo não resolve: a faixa rola de lado (`overflow-x`), então qualquer
       balão fora da caixa é recortado por ela. O `aria-label` continua dizendo o que cada ícone
       faz para quem lê por leitor de tela. */
    .inv-tool::after { content: none; }
    .inv-tool-separador { width: 1px; height: 22px; margin: 0 3px; }
    .inv-lote { top: calc(var(--inv-casebar-h) + 102px); left: 10px; right: 10px; max-width: none; transform: none; }
    .inv-removidos-painel { top: calc(var(--inv-casebar-h) + 102px); left: 10px; width: calc(100% - 20px); max-height: calc(100% - var(--inv-casebar-h) - 112px); }
    .inv-filtros { left: 10px; right: 10px; bottom: 10px; max-width: none; }
    .inv-filtros-titulo { display: none; }
    .inv-confianca { display: block; }
    /* A segunda linha ("— oficial · ┄ indício") espremia os chips contra a borda; o balão explica. */
    .inv-confianca small { display: none; }
    .inv-confianca-popover { left: auto; right: 0; }
    .inv-filtro { min-height: 34px; padding: 0 11px; font-size: 14px; }
    /* Os chips já rolavam lateralmente, mas terminavam CORTADOS na borda reta — que lê como
       "acabou aqui", não como "tem mais". O esmaecido é a única pista de que o dedo continua.
       Só quando a lista de fato transborda: sem a classe, o último chip apagaria à toa. */
    .inv-filtros-opcoes.is-rolavel {
        -webkit-mask-image: linear-gradient(to right, #000 calc(100% - 22px), transparent 100%);
        mask-image: linear-gradient(to right, #000 calc(100% - 22px), transparent 100%);
    }
    /* 🔴 O zoom era `display: none` aqui, e o quadro NÃO tem roda de mouse no celular: a tela
       ficava presa no enquadramento da carga, sem nenhum caminho para ver a rede inteira — que é
       o produto. A pinça (investigacao.js) é o gesto principal; estes botões são o passo fino e o
       "quanto estou vendo", que gesto nenhum informa. */
    /* Empilhado ACIMA da barra de relações: lado a lado, os dois ocupariam a mesma faixa e o
       controle de 134px comeria metade dos chips, que já rolam para caber. */
    .inv-zoom { right: 10px; bottom: 86px; padding: 3px; border-radius: 8px; }
    .inv-lista { bottom: 86px; }
    .inv-zoom-btn { width: 40px; height: 40px; font-size: 19px; }
    .inv-zoom-valor { min-width: 42px; font-size: 14px; }
    .inv-drawer {
        top: auto; left: 0; right: 0; width: 100%;
        /* 🔴 `max-width: calc(100% - 24px)` da regra base sobrevivia ao `width: 100%` e deixava
           24px de quadro aparecendo à direita da folha — cards espiando pela fresta. */
        max-width: none;
        height: min(68%, 440px);
        border-left: 0; border-top: 1px solid var(--ui-border-soft); border-radius: 14px 14px 8px 8px;
        box-shadow: 0 -12px 30px rgba(15,23,42,.18);
        animation-name: inv-drawer-entrar-baixo;
    }
    /* A revisão mantém as bases e suas cotas acima do rodapé de confirmação. */
    .inv-drawer:has([data-inv-painel="passos"]:not([hidden]) .inv-completa-rodape) { height: min(100%, 760px); }
    /* Pegador da folha: diz que a peça é uma folha inferior, e não um pedaço da página. */
    .inv-drawer::before {
        content: ''; position: absolute; z-index: 1; top: 7px; left: 50%; width: 38px; height: 4px;
        margin-left: -19px; border-radius: 2px; background: var(--ui-tint-action-bg);
    }
    .inv-drawer-topo { min-height: 82px; padding: 19px 15px 13px; }
    .inv-drawer-icone { width: 46px; height: 46px; }
    .inv-drawer-x { width: 44px; height: 44px; }
    .inv-drawer-corpo { padding: 16px 15px 24px; }
    .inv-drawer-titulo { font-size: 14px; }
    /* Em folha inferior não sobra largura para duas colunas: o par empilha. */
    .inv-resumo-item,
    .inv-linha,
    .inv-resultado-item { grid-template-columns: minmax(0, 1fr); gap: 2px; }
    .inv-resumo-item > span,
    .inv-linha-rotulo { font-size: 14px; letter-spacing: .04em; }
}

@keyframes inv-drawer-entrar-baixo {
    from { opacity: 0; transform: translateY(18px); }
    to { opacity: 1; transform: translateY(0); }
}

/* 🔴 Os conectores de ligação ficam nas BORDAS laterais do card — exatamente onde o dedo pega
   para arrastar o card. Com eles sempre visíveis, arrastar um nó no celular virava, metade das
   vezes, uma ligação começada por engano; e o alvo real tem 17px de lado, longe de qualquer
   mínimo de toque. No toque eles passam a existir só no card SELECIONADO, em tamanho cheio: a
   ligação continua possível, mas deixa de ser o resultado acidental do gesto mais comum. */
@media (hover: none) {
    .inv-no-conector { opacity: 0; visibility: hidden; pointer-events: none; }
    .inv-no.is-selecionado .inv-no-conector,
    .inv-no.is-alvo-ligacao .inv-no-conector,
    .inv-no.is-destino-ligacao .inv-no-conector {
        opacity: 1; visibility: visible; pointer-events: auto;
        width: 30px; height: 30px; transform: translateY(-50%) scale(1);
    }
    .inv-no.is-selecionado .inv-no-conector.is-esquerda { left: -16px; }
    .inv-no.is-selecionado .inv-no-conector.is-direita { right: -16px; }
    /* A lupa e o menu do card também são alvo de dedo, não de ponteiro. */
    .inv-no-acao { width: 38px; height: 38px; }
    .inv-no-acao svg { width: 17px; height: 17px; }
    .inv-no-menu { top: calc(100% + 53px); }
    .inv-no-menu button { min-height: 42px; font-size: 14px; }
}

@media (prefers-reduced-motion: reduce) {
    .inv-drawer { animation: none; }
}

/* ── Espera dentro do drawer: progresso, fantasma e fila ──────────────────
   A marcação de acompanhamento (`painelExecucao`, `blocoEspera`, os fantasmas de carregamento)
   nasceu completa em `investigacao.js` mas SEM UMA LINHA de CSS aqui — barra, trilho e spinner
   caíam como texto corrido empilhado, que é exatamente a tela parada que o painel existe para
   evitar. Todo o vocabulário visual de espera do quadro mora neste bloco.

   Regras da casa: cor sempre em hex (Tailwind v4 compila `oklch` e some em browser antigo) e
   toda animação morre em `prefers-reduced-motion` — o brilho é enfeite, o relógio é a informação. */

.tabular { font-variant-numeric: tabular-nums; }

.inv-btn-fraco {
    width: 100%; margin-top: 9px; color: var(--ui-text-soft); background: var(--ui-surface); border-color: var(--ui-border);
    text-decoration: none;
}
.inv-btn-fraco:hover { color: var(--ui-action); background: var(--ui-surface-muted); border-color: var(--ui-border-strong); }

/* Anel de 1 volta por segundo. `currentColor` na metade do anel: o mesmo spinner serve no card
   azul do progresso e no âmbar da fila sem uma segunda classe. */
.inv-spinner {
    display: inline-block; flex: 0 0 auto; width: 15px; height: 15px; box-sizing: border-box;
    color: var(--ui-action); border: 2px solid rgba(30,70,121,.2); border-top-color: currentColor;
    border-radius: 50%; animation: inv-girar 780ms linear infinite;
}
@keyframes inv-girar { to { transform: rotate(360deg); } }


/* ── Documento pago que chega depois ─────────────────────────────────── */
.inv-espera {
    position: relative; overflow: hidden; padding: 11px 12px 12px; margin-bottom: 9px;
    background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-border-soft); border-left: 3px solid var(--ui-tint-amber-border);
    border-radius: 7px;
}
.inv-espera.is-pronto { background: var(--ui-surface-muted); border-color: var(--ui-tint-green-border); border-left-color: #047857; }
.inv-espera-topo { display: flex; align-items: center; gap: 8px; }
/* Ponto que respira: o card fica horas na tela e um ícone estático nele lê como aviso antigo. */
.inv-espera-pulso {
    flex: 0 0 auto; width: 9px; height: 9px; background: var(--ui-surface-strong); border-radius: 50%;
    box-shadow: 0 0 0 0 rgba(217,119,6,.45); animation: inv-pulso-ponto 1.9s ease-out infinite;
}
@keyframes inv-pulso-ponto {
    0% { box-shadow: 0 0 0 0 rgba(217,119,6,.5); }
    70% { box-shadow: 0 0 0 8px rgba(217,119,6,0); }
    100% { box-shadow: 0 0 0 0 rgba(217,119,6,0); }
}
.inv-espera-marca-ok {
    display: grid; place-items: center; flex: 0 0 auto; width: 17px; height: 17px;
    color: #fff; background: var(--ui-surface-strong); border-radius: 50%; font-size: 14px; font-weight: 700; line-height: 1;
}
.inv-espera-rotulo { min-width: 0; color: var(--ui-text); font-size: 14px; font-weight: 700; line-height: 1.35; }
/* O contador é o herói do card: é o número que responde "e agora, quanto falta?". */
.inv-espera-contador {
    margin: 9px 0 1px; color: var(--ui-text); font-size: 22px; font-weight: 750; line-height: 1.1;
    letter-spacing: -.015em;
}
.inv-espera-nota { margin: 0 0 9px; color: var(--ui-text-muted); font-size: 14px; line-height: 1.5; }
/* Barra da espera LONGA (horas/dias): tinha as regras emprestadas do painel de consulta em
   curso, que virou o cartão do design system em 2026-09-07 e levou o CSS junto. Fica com nome
   próprio (escrever a TAG do componente aqui quebraria o compile: o Blade compila tag de
   componente até dentro de comentário, e uma tag sem fechamento deixa um `if` aberto) —
   é outro objeto: aqui não há percentual de trabalho, e sim quanto já se esperou. */
.inv-espera-trilho {
    position: relative; height: 7px; margin-top: 10px; overflow: hidden;
    background: var(--ui-surface-muted); border-radius: 999px;
    box-shadow: inset 0 1px 2px rgba(15,23,42,.1);
}
.inv-espera-barra {
    position: relative; height: 100%; min-width: 8px; overflow: hidden; border-radius: 999px;
    background: linear-gradient(90deg, var(--ui-surface-strong) 0%, var(--ui-surface-strong) 100%);
    transition: width 460ms cubic-bezier(.22,.61,.36,1), background-color 220ms ease;
}

.inv-espera-expediente { margin: 8px 0 0; color: var(--ui-text-muted); font-size: 14px; line-height: 1.45; }
.inv-espera-expediente strong { color: var(--ui-tint-amber-text); font-weight: 750; }
.inv-espera-expediente strong.is-aberto { color: var(--ui-tint-green-text); }

/* Linha do tempo do pedido: marco preenchido é passado, oco é futuro. O fio liga os dois. */
.inv-espera-linha { list-style: none; margin: 11px 0 0; padding: 0; }
.inv-espera-etapa {
    position: relative; display: flex; align-items: center; gap: 8px; padding: 4px 0 4px 19px;
    color: var(--ui-text-faint); font-size: 14px; line-height: 1.4;
}
.inv-espera-etapa::before {
    content: ''; position: absolute; left: 5px; top: 0; bottom: 0; width: 1px; background: var(--ui-tint-amber-bg);
}
.inv-espera-etapa:first-child::before { top: 50%; }
.inv-espera-etapa:last-child::before { bottom: 50%; }
.inv-espera-marca {
    position: absolute; left: 1px; top: 50%; width: 9px; height: 9px; box-sizing: border-box;
    background: var(--ui-tint-amber-bg); border: 2px solid var(--ui-border-soft); border-radius: 50%; transform: translateY(-50%);
}
.inv-espera-etapa.is-feito { color: var(--ui-text-soft); font-weight: 600; }
.inv-espera-etapa.is-feito .inv-espera-marca { background: var(--ui-surface-strong); border-color: var(--ui-border-strong); }
.inv-espera-etapa-label { min-width: 0; }
.inv-espera-etapa-quando { margin-left: auto; flex: 0 0 auto; color: var(--ui-text-faint); font-size: 14px; }
.inv-espera-atraso {
    margin: 9px 0 0; padding: 7px 9px; color: var(--ui-tint-red-text); background: var(--ui-tint-red-bg);
    border: 1px solid var(--ui-tint-red-border); border-radius: 5px; font-size: 14px; line-height: 1.5;
}
.inv-espera .inv-dica { margin: 8px 0 0; font-size: 14px; }

/* ── Fantasma: a forma da resposta antes da resposta ─────────────────────
   O painel abria com uma linha de texto ("carregando o que dá para consultar…") e pulava para
   três cartões: um salto de altura a cada abertura. O fantasma tem a MESMA silhueta do que vem —
   nada se move quando o dado chega. */
.inv-esqueleto { display: flex; flex-direction: column; gap: 8px; }
.inv-esqueleto-cartao {
    display: grid; grid-template-columns: 42px minmax(0, 1fr); gap: 10px; align-items: center;
    padding: 9px 10px; border: 1px solid var(--ui-border-soft); border-radius: 6px; background: var(--ui-surface);
}
.inv-esqueleto-marca { width: 42px; height: 42px; border-radius: 7px; }
/* As seções do dossiê são linhas recolhidas, não cartões de fonte: ícone menor, uma linha só. */
.inv-esqueleto-cartao.is-grupo { grid-template-columns: 30px minmax(0, 1fr); padding: 8px 10px; }
.inv-esqueleto-cartao.is-grupo .inv-esqueleto-marca { width: 30px; height: 30px; border-radius: 6px; }
.inv-esqueleto-texto { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.inv-esqueleto-linha { height: 9px; border-radius: 4px; }
.inv-esqueleto-marca,
.inv-esqueleto-linha {
    position: relative; overflow: hidden; background: var(--ui-surface-muted);
}
.inv-esqueleto-marca::after,
.inv-esqueleto-linha::after {
    content: ''; position: absolute; inset: 0;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,.85), transparent);
    animation: inv-brilho 1.35s ease-in-out infinite;
}
@keyframes inv-brilho {
    0% { transform: translateX(-100%); }
    100% { transform: translateX(100%); }
}
.inv-esqueleto-nota {
    display: flex; align-items: center; gap: 7px; margin: 2px 0 0; color: var(--ui-text-muted);
    font-size: 14px; line-height: 1.4;
}

/* ── Fantasma do QUADRO (o do drawer é o de cima) ────────────────────────
   Mesma ideia, outra escala: aqui a silhueta é a da REDE, não a de uma lista. O palco é fixo e
   centrado — não tenta adivinhar quantos nós virão, porque o número certo não existe antes da
   resposta; o que ele promete é a FORMA (uma raiz, ramos à direita, linhas entre eles), e é isso
   que faz o quadro real parecer que "revelou" em vez de "pulou". */
.inv-carregando {
    position: absolute; inset: 0; z-index: 4;
    display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 18px;
    /* Cobre a grade de pontos do canvas sem apagá-la: o fundo do quadro continua reconhecível. */
    background: rgba(247,249,252,.92);
}
.inv-carregando-palco {
    position: relative; width: 520px; height: 400px; max-width: 92%;
    /* Encolhe junto com o quadro em viewport curta, sem reflow do conteúdo interno. */
    transform-origin: center;
}
.inv-carregando-linhas { position: absolute; inset: 0; width: 100%; height: 100%; }
/* Regra CSS, e não o stroke= do markup: atributo de apresentacao nao resolve var() e o
   esqueleto ficava com linha clara sobre canvas escuro. */
.inv-carregando-linhas path { stroke: var(--ui-border-soft); }
.inv-no-fantasma {
    position: absolute; box-sizing: border-box; width: 150px;
    display: grid; grid-template-columns: 30px minmax(0, 1fr); gap: 9px; align-items: center;
    padding: 11px 12px; border: 1px solid var(--ui-border-soft); border-radius: 9px; background: var(--ui-surface);
    box-shadow: 0 3px 10px rgba(15,23,42,.06), 0 1px 2px rgba(15,23,42,.04);
}
/* A raiz é maior e tem a borda azul do card real: é o único nó que o usuário sabe de antemão que
   vai existir, então ele já aparece com a identidade que terá. */
.inv-no-fantasma.is-raiz {
    width: 270px; grid-template-columns: 38px minmax(0, 1fr); gap: 10px;
    padding: 13px 14px; border-color: var(--ui-action); border-width: 2px;
}
.inv-no-fantasma .inv-esqueleto-marca { width: 30px; height: 30px; border-radius: 7px; }
.inv-no-fantasma.is-raiz .inv-esqueleto-marca { width: 38px; height: 38px; border-radius: 9px; }
.inv-carregando-faixa {
    display: flex; align-items: center; gap: 8px; margin: 0;
    padding: 8px 14px; border: 1px solid var(--ui-border-soft); border-radius: 999px; background: var(--ui-surface);
    box-shadow: 0 2px 8px rgba(15,23,42,.06);
    color: var(--ui-text-soft); font-size: 14px; line-height: 1.4;
}

@media (max-width: 900px) {
    /* Em tela estreita o palco não cabe em largura nenhuma: some e sobra a faixa, que é o que
       realmente informa. Fantasma espremido vira borrão e não promete forma nenhuma. */
    .inv-carregando-palco { display: none; }
}

@media (prefers-reduced-motion: reduce) {
    .inv-spinner { animation: none; border-top-color: rgba(30,70,121,.55); }
    .inv-espera-pulso { animation: none; }
    .inv-esqueleto-marca::after,
    .inv-esqueleto-linha::after { animation: none; opacity: 0; }
    .inv-espera-barra { transition: none; }
    .inv-carregando { transition: none; }
}
</style>

<div class="inv-page bg-gray-100" id="inv-page">
<div class="inv-page-inner w-full px-4 sm:px-6 lg:px-8 py-4">

    @if($investigacao['mascarado'])
        {{-- Confirmação da hipótese, não da identidade. O clique não muda `INDICIO`, não descobre
             CPF e não cria participante; apenas registra a decisão de trabalho do usuário. --}}
        <div id="inv-hipotese" class="mb-3 rounded px-3 py-2 flex flex-wrap items-center gap-3"
             style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
            <div class="flex-1 min-w-[260px]">
                <p class="text-base font-semibold">Identidade provisória</p>
                <p class="text-sm mt-0.5 leading-relaxed" data-inv-hipotese-texto>
                    @if($investigacao['hipotese_confirmada_em'])
                        Hipótese aceita por você em {{ $investigacao['hipotese_confirmada_em']->format('d/m/Y H:i') }}.
                        Os vínculos continuam sendo indícios da RFB; nenhum CPF foi identificado ou cadastrado.
                    @else
                        A rede cruza <strong>{{ $investigacao['documento_formatado'] }}</strong> com
                        <strong>{{ $investigacao['alvo_nome'] }}</strong>. Confirme apenas se máscara e
                        nome descrevem o alvo desta diligência; os vínculos continuarão como indício.
                    @endif
                </p>
                <p class="hidden text-sm mt-1" style="color: var(--ui-tint-red-text)" data-inv-hipotese-erro></p>
            </div>
            @if(!$investigacao['hipotese_confirmada_em'])
                <button type="button" id="inv-confirmar-hipotese"
                        class="inv-btn whitespace-nowrap" style="border-color: var(--ui-tint-amber-text); color: var(--ui-tint-amber-text)">
                    Confirmar como hipótese
                </button>
            @endif
        </div>
    @endif

    {{-- ═══ Quadro ═══ --}}
    <div class="inv-shell" id="inv-app"
         data-id="{{ $investigacao['id'] }}"
         data-usuario="{{ auth()->id() }}"
         data-documento="{{ $investigacao['documento'] }}">

        <div class="inv-canvas" id="inv-canvas" tabindex="0" aria-label="Rede da investigação">
            <div class="inv-world" id="inv-world">
                <svg class="inv-edges" id="inv-edges" aria-label="Vínculos da investigação"></svg>
                <div class="inv-nodes" id="inv-nodes"></div>
            </div>

            {{-- ═══ Barra do caso ═══
                 Mora DENTRO do quadro desde 2026-09-25: faixa translúcida no topo, no mesmo
                 vocabulário da toolbar. Antes era um card acima do canvas que roubava ~74px de
                 altura da rede só para dizer o nome do caso. O pan e a pinça ignoram esta faixa
                 (lista de `closest` em investigacao.js). --}}
            <header class="inv-casebar" aria-label="Caso em investigação">
                <a href="/app/investigacao" data-link class="inv-casebar-voltar" aria-label="Voltar para a lista">
                    <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                </a>
                <div class="inv-casebar-texto">
                    <input id="inv-nome" type="text" value="{{ $investigacao['nome'] }}" maxlength="120"
                           class="inv-casebar-nome" aria-label="Nome da investigação">
                    {{-- Diligência aberta só pelo nome não tem documento: dizer QUAL é o estado é
                         mais honesto do que um espaço em branco antes do separador. --}}
                    <p class="inv-casebar-sub">
                        @if($investigacao['documento_formatado'] !== '')
                            <span class="inv-mono">{{ $investigacao['documento_formatado'] }}</span>
                        @else
                            <span class="inv-casebar-sem-doc">documento a descobrir</span>
                        @endif
                        · <span id="inv-status">carregando…</span>
                    </p>
                </div>
                <div class="inv-caso-resumo" aria-live="polite">
                    <span id="inv-resumo-caso">Lendo o resumo do caso…</span>
                    <span id="inv-caso-novidade" class="inv-caso-novidade" tabindex="0"
                          style="background-color: var(--ui-tint-action-bg); color: var(--ui-action)" hidden></span>
                    <div class="inv-vistas" role="group" aria-label="Vista do caso">
                        <button type="button" data-inv-vista="quadro" aria-pressed="true" aria-controls="inv-world">Quadro</button>
                        <button type="button" data-inv-vista="lista" aria-pressed="false" aria-controls="inv-lista">Lista</button>
                    </div>
                </div>
            </header>

            {{-- Busca e ferramentas já nascem dentro do canvas. Nada é movido depois pelo JS. --}}
            <label class="inv-canvas-search" for="inv-busca">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke-width="2"/><path d="m20 20-3.5-3.5" stroke-width="2" stroke-linecap="round"/></svg>
                <input type="search" id="inv-busca" class="inv-busca" placeholder="Localizar pessoa, empresa ou bem"
                       aria-label="Buscar nó no quadro" autocomplete="off">
            </label>

            <section id="inv-lista" class="inv-lista" aria-label="Itens da investigação por categoria" hidden></section>
            <nav class="inv-toolbar" aria-label="Ferramentas do quadro">
                @if(isset($accountContext) && $accountContext->permits('tarefas') && !empty($investigacao['id']))
                    <a href="/app/tarefas?{{ http_build_query(['origem_tipo' => 'investigacao', 'origem_id' => $investigacao['id'], 'aba' => 'conversas']) }}" data-link class="inv-tool" data-label="Conversas da equipe" aria-label="Conversas da equipe"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M4 4h16v12H9l-5 4V4Z" stroke-width="1.8" stroke-linejoin="round"/><path d="M8 8h8M8 12h5" stroke-width="1.8" stroke-linecap="round"/></svg></a>
                    @unless($accountContext->isReadOnly())
                        <a href="/app/tarefas/nova?{{ http_build_query(['origem_tipo' => 'investigacao', 'origem_id' => $investigacao['id'], 'tipo' => 'conversa']) }}" data-link class="inv-tool" data-label="Conversar com a equipe" aria-label="Conversar com a equipe"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M4 4h16v12H9l-5 4V4ZM8 10h8m-4-4v8" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"/></svg></a>
                        <a href="/app/tarefas/nova?{{ http_build_query(['origem_tipo' => 'investigacao', 'origem_id' => $investigacao['id']]) }}" data-link class="inv-tool" data-label="Criar tarefa" aria-label="Criar tarefa"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M9 4H5v17h14V4h-4M9 3h6v4H9V3Zm-1 11 3 3 5-6" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"/></svg></a>
                    @endunless
                @endif
                <div class="inv-tools-grupo" role="group" aria-label="Adicionar">
                <button type="button" id="inv-add-nota" class="inv-tool" data-label="Adicionar nota" aria-label="Adicionar nota">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
                <button type="button" id="inv-add-item" class="inv-tool" data-label="Adicionar item manual" aria-label="Adicionar item manual">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3" stroke-width="1.8"/><path d="M12 8v8M8 12h8" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
                <button type="button" id="inv-add-imagem" class="inv-tool" data-label="Inserir imagem" aria-label="Inserir imagem">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2" stroke-width="1.8"/><circle cx="9" cy="10" r="2" stroke-width="1.8"/><path d="m5 18 4.5-4 3.2 2.7 2.8-2.5L19 18" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <input id="inv-imagem-arquivo" type="file" accept="image/jpeg,image/png" hidden>
                </div>
                <div class="inv-tools-grupo" role="group" aria-label="Organizar">
                <button type="button" id="inv-ocultos" class="inv-tool" data-label="Mostrar nós ocultos" aria-label="Mostrar nós ocultos" hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6S2.5 12 2.5 12Z" stroke-width="1.8" stroke-linejoin="round"/>
                        <circle cx="12" cy="12" r="2.7" stroke-width="1.8"/>
                    </svg>
                    <span id="inv-ocultos-total" class="inv-tool-badge" style="background-color: #b45309">0</span>
                </button>
                <button type="button" id="inv-removidos" class="inv-tool" data-label="Itens removidos" aria-label="Itens removidos"
                        aria-controls="inv-removidos-painel" aria-expanded="false" hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path d="M4 7h16M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span id="inv-removidos-total" class="inv-tool-badge" style="background-color: var(--ui-action)">0</span>
                </button>
                <button type="button" id="inv-reorganizar" class="inv-tool" data-label="Reorganizar a rede (R)" aria-label="Reorganizar a rede">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><rect x="3" y="4" width="6" height="5" rx="1"/><rect x="15" y="4" width="6" height="5" rx="1"/><rect x="9" y="16" width="6" height="5" rx="1"/><path d="M6 9v3h12V9M12 12v4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <button type="button" id="inv-ajustar" class="inv-tool" data-label="Enquadrar tudo (0)" aria-label="Enquadrar tudo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M8 3H4a1 1 0 0 0-1 1v4M16 3h4a1 1 0 0 1 1 1v4M8 21H4a1 1 0 0 1-1-1v-4M16 21h4a1 1 0 0 0 1-1v-4" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
                <button type="button" id="inv-tela-inteira" class="inv-tool" data-label="Tela inteira" aria-label="Abrir quadro em tela inteira"
                        aria-pressed="false">
                    <svg data-inv-fullscreen-abrir viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <svg data-inv-fullscreen-fechar viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true" hidden><path d="M9 15H4v5M4 20l7-7m4-4h5V4m0 0-7 7" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                </div>
                <div class="inv-tools-grupo" role="group" aria-label="Exportar">
                <button type="button" id="inv-exportar" class="inv-tool" data-label="Baixar imagem PNG" aria-label="Gerar relatório do quadro como PNG">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4M5 18v2h14v-2" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                {{-- 🔴 O PNG ao lado exporta o QUADRO; este exporta o CASO. São coisas diferentes e
                     ficam juntas de propósito: quem termina de arrumar a rede é quem quer o
                     relatório. O preço vai no rótulo porque este é o único botão pago da barra. --}}
                @php
                    // 🔴 O dossiê tem gate PRÓPRIO: o canvas abriu ao público em 2026-08-30 e ele
                    // não. A barra mostra somente ferramentas disponíveis; o anúncio de "breve"
                    // permanece nas superfícies existentes. Gates e fluxo do dossiê preservados.
                    // Pode CLICAR (o admin pode, mesmo com a janela fechada).
                    $dossieAberto = \App\Support\BuscaBens::dossieLiberado();
                    // A JANELA está aberta para a base? É o que o selo anuncia — ele descreve o
                    // estado do produto, não o privilégio de quem olha, então o admin também o vê.
                    $dossieJanelaAberta = \App\Support\BuscaBens::janelaDossiePublica();
                @endphp
                @if($dossieJanelaAberta && $dossieAberto)
                <button type="button" id="inv-dossie" class="inv-tool @unless($dossieAberto) is-breve @endunless"
                        data-label="{{ $dossieAberto
                            ? ($dossiePreco > 0 ? 'Gerar dossiê ('.\App\Support\Dinheiro::brl($dossiePreco).')' : 'Gerar dossiê (incluso no plano)')
                            : 'Gerar dossiê, em breve' }}"
                        @if($dossieAberto)
                        data-preco="{{ $dossiePreco }}"
                        data-url="{{ route('app.investigacao.dossie', ['id' => $investigacao['id']]) }}"
                        data-status-url="{{ route('app.investigacao.dossie.status', ['id' => $investigacao['id'], 'pedido' => 0]) }}"
                        @if(!empty($dossiePedido)) data-pedido="{{ json_encode($dossiePedido) }}" @endif
                        aria-label="Gerar o dossiê completo desta investigação"
                        @else
                        {{-- `aria-disabled` e não `disabled`: o botão precisa continuar focável para
                             o leitor de tela anunciar POR QUE ele não age. `disabled` o tira da
                             ordem de tabulação e o silencia. Mesmo padrão do tour da topbar. --}}
                        aria-disabled="true"
                        aria-label="Gerar o dossiê completo desta investigação, em breve"
                        @endif
                        >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path d="M6 3h8l4 4v14H6z" stroke-width="1.7" stroke-linejoin="round"/><path d="M14 3v4h4M9 12h6M9 16h6" stroke-width="1.7" stroke-linecap="round"/></svg>
                    @if($dossieAberto)
                        <span id="inv-dossie-badge" class="inv-tool-badge" style="background-color:#0f766e" hidden></span>
                    @endif
                    @unless($dossieJanelaAberta)
                        {{-- Convive com o badge de status acima quando o admin tem um pedido em
                             curso: são coisas diferentes — um é o andamento, o outro é o estado do
                             produto para a base. --}}
                        <span class="inv-tool-badge" style="background-color:#b45309">breve</span>
                    @endunless
                </button>
                @endif
                </div>
            </nav>
            <div id="inv-tool-tooltip" class="inv-tool-tooltip" role="tooltip" hidden></div>

            {{-- Retângulo do Shift+arrasto. Fica em px de tela, fora do transform do mundo. --}}
            <div class="inv-laco" id="inv-laco" aria-hidden="true" hidden></div>

            {{-- Só ações LOCAIS de layout. Consultar e guardar continuam sendo clique explícito,
                 nó a nó: um alvo com centenas de participações viraria centenas de reais num
                 clique só (§5 de docs/produtos/investigacao/README.md). --}}
            <div class="inv-lote" id="inv-lote" role="toolbar" aria-label="Ações do bloco selecionado" hidden>
                <span class="inv-lote-total" id="inv-lote-total" aria-live="polite">0 selecionados</span>
                <span class="inv-lote-separador" aria-hidden="true"></span>
                <span class="inv-lote-rotulo">Alinhar</span>
                <button type="button" id="inv-lote-alinhar-esquerda" class="inv-lote-acao" aria-label="Alinhar o bloco à esquerda">Esquerda</button>
                <button type="button" id="inv-lote-alinhar-topo" class="inv-lote-acao" aria-label="Alinhar o bloco ao topo">Topo</button>
                <button type="button" id="inv-lote-distribuir" class="inv-lote-acao" aria-label="Distribuir o bloco em espaços iguais">Distribuir</button>
                <span class="inv-lote-separador" aria-hidden="true"></span>
                <button type="button" id="inv-lote-fixar" class="inv-lote-acao">Fixar</button>
                <button type="button" id="inv-lote-ocultar" class="inv-lote-acao" aria-label="Ocultar os cards do bloco">Ocultar</button>
                <button type="button" id="inv-lote-remover" class="inv-lote-acao is-perigo" aria-label="Remover do quadro os cards do bloco">Remover</button>
                <span class="inv-lote-separador" aria-hidden="true"></span>
                <button type="button" id="inv-lote-limpar" class="inv-lote-acao is-discreta">Limpar</button>
            </div>

            <section id="inv-removidos-painel" class="inv-removidos-painel" aria-labelledby="inv-removidos-titulo" hidden>
                <div class="inv-removidos-topo">
                    <div>
                        <strong id="inv-removidos-titulo">Itens removidos</strong>
                        <span>Saíram apenas deste quadro; os fatos de origem continuam preservados.</span>
                    </div>
                    <button type="button" class="inv-removidos-fechar" data-inv-removidos-fechar aria-label="Fechar itens removidos">×</button>
                </div>
                <div id="inv-removidos-lista" class="inv-removidos-lista"></div>
            </section>

            <div class="inv-filtros" aria-label="Filtros das relações">
                <span class="inv-filtros-titulo">Relações</span>
                <div class="inv-filtros-opcoes" id="inv-filtros-opcoes"></div>
                <details class="inv-confianca">
                    <summary>Confiança<small>━ oficial · ┄ indício</small></summary>
                    <div class="inv-confianca-popover">
                        @foreach($legenda['confiancas'] as $c)
                            <p class="{{ $c['chave'] === 'INDICIO' ? 'is-tracejado' : ($c['chave'] === 'DECLARADO' ? 'is-declarada' : '') }}" title="{{ $c['explicacao'] }}">
                                <span style="background-color: {{ $c['cor'] }}"></span>{{ $c['rotulo'] }}
                            </p>
                        @endforeach
                        @foreach($legenda['estados'] as $e)
                            <p class="is-tracejado" title="{{ $e['explicacao'] }}">
                                <span></span>{{ $e['rotulo'] }}
                            </p>
                        @endforeach
                    </div>
                </details>
            </div>

            {{-- Fantasma do quadro: a SILHUETA da rede enquanto o servidor a monta.
                 Até 2026-08-29 a única pista de que algo acontecia era a palavra "carregando…" na
                 barra de cima, e o quadro ficava um retângulo pontilhado vazio por segundos —
                 numa rede grande, o enriquecimento cadastral sozinho leva ~2 s. Tela parada sem
                 forma lê como tela quebrada, e o usuário recarregava (pagando outra montagem).

                 A silhueta é a do layout real: raiz à esquerda, ramos numa coluna à direita,
                 linhas saindo da raiz para cada um. Quando o dado chega, o que aparece já está no
                 formato que o olho estava esperando. `aria-hidden` porque quem usa leitor de tela
                 ouve o `role="status"` da faixa, não doze divs sem texto. --}}
            {{-- Nasce VISÍVEL, ao contrário do painel de estado vazio logo abaixo: entre a pintura
                 do HTML e a primeira linha do `investigacao.js` cabe um quadro de tela, e é
                 exatamente ali que o retângulo pontilhado vazio aparecia. Quem apaga é o `finally`
                 de `carregar()` — inclusive no ramo de erro, onde a mensagem precisa ficar à
                 vista. --}}
            <div class="inv-carregando" id="inv-carregando">
                <div class="inv-carregando-palco" aria-hidden="true">
                    <svg class="inv-carregando-linhas" viewBox="0 0 520 400" preserveAspectRatio="none" focusable="false">
                        <path d="M270 200 C 330 200, 330 70, 390 70" fill="none" stroke="#cdd9e6" stroke-width="2"/>
                        <path d="M270 200 C 330 200, 330 157, 390 157" fill="none" stroke="#cdd9e6" stroke-width="2"/>
                        <path d="M270 200 C 330 200, 330 244, 390 244" fill="none" stroke="#cdd9e6" stroke-width="2"/>
                        <path d="M270 200 C 330 200, 330 331, 390 331" fill="none" stroke="#cdd9e6" stroke-width="2"/>
                    </svg>
                    <div class="inv-no-fantasma is-raiz" style="left: 0; top: 158px">
                        <span class="inv-esqueleto-marca"></span>
                        <span class="inv-esqueleto-texto">
                            <span class="inv-esqueleto-linha" style="width: 78%"></span>
                            <span class="inv-esqueleto-linha" style="width: 46%; height: 7px"></span>
                        </span>
                    </div>
                    <div class="inv-no-fantasma" style="left: 390px; top: 28px">
                        <span class="inv-esqueleto-marca"></span>
                        <span class="inv-esqueleto-texto">
                            <span class="inv-esqueleto-linha" style="width: 66%"></span>
                            <span class="inv-esqueleto-linha" style="width: 40%; height: 7px"></span>
                        </span>
                    </div>
                    <div class="inv-no-fantasma" style="left: 390px; top: 115px">
                        <span class="inv-esqueleto-marca"></span>
                        <span class="inv-esqueleto-texto">
                            <span class="inv-esqueleto-linha" style="width: 84%"></span>
                            <span class="inv-esqueleto-linha" style="width: 34%; height: 7px"></span>
                        </span>
                    </div>
                    <div class="inv-no-fantasma" style="left: 390px; top: 202px">
                        <span class="inv-esqueleto-marca"></span>
                        <span class="inv-esqueleto-texto">
                            <span class="inv-esqueleto-linha" style="width: 58%"></span>
                            <span class="inv-esqueleto-linha" style="width: 44%; height: 7px"></span>
                        </span>
                    </div>
                    <div class="inv-no-fantasma" style="left: 390px; top: 289px">
                        <span class="inv-esqueleto-marca"></span>
                        <span class="inv-esqueleto-texto">
                            <span class="inv-esqueleto-linha" style="width: 72%"></span>
                            <span class="inv-esqueleto-linha" style="width: 38%; height: 7px"></span>
                        </span>
                    </div>
                </div>

                <p class="inv-carregando-faixa" id="inv-carregando-faixa" role="status">
                    <span class="inv-spinner" aria-hidden="true"></span>
                    <span id="inv-carregando-texto">Montando a rede deste caso…</span>
                </p>
            </div>

            <div class="inv-vazio" id="inv-vazio" hidden>
                <p class="inv-vazio-titulo">Nada consultado neste documento ainda</p>
                <p class="inv-vazio-texto">
                    O quadro desenha o que as consultas já trouxeram. Rode uma consulta neste
                    CPF/CNPJ e a rede aparece aqui, a ficha cadastral, que já vem inclusa, traz o
                    quadro societário de um CNPJ.
                </p>
                <a class="inv-vazio-link" data-link href="/app/consultas">Ir para consultas</a>
            </div>

            <div class="inv-zoom">
                <button type="button" id="inv-fora-tela" class="inv-fora-tela" hidden title="Enquadrar toda a rede"></button>
                <button type="button" id="inv-zoom-menos" class="inv-zoom-btn" aria-label="Diminuir zoom">−</button>
                <span id="inv-zoom-valor" class="inv-zoom-valor">100%</span>
                <button type="button" id="inv-zoom-mais" class="inv-zoom-btn" aria-label="Aumentar zoom">+</button>
            </div>

        </div>

        {{-- Molde do cartão de espera: o painel de execução CLONA daqui em vez de montar markup
             em JS (markup em duas fontes divergiria, e o primeiro a divergir seria um id de que o
             módulo depende). `<template>` é inerte — não pinta, não custa layout.
             Spec: docs/plataforma/design-system/progresso-card.md --}}
        <x-progresso-card-molde />

        {{-- Painel do nó. Sobrepõe o canto direito do canvas: como o quadro é espacial, abrir uma
             ação não pode encolher a área e deslocar toda a rede. No mobile vira folha inferior. --}}
        <aside class="inv-drawer" id="inv-drawer" role="region"
               aria-labelledby="inv-drawer-titulo" hidden>
            <div class="inv-drawer-topo">
                <span class="inv-drawer-icone" id="inv-drawer-icone" aria-hidden="true"></span>
                <div class="inv-drawer-identidade">
                    <p class="inv-drawer-modo" id="inv-drawer-modo"></p>
                    <p class="inv-drawer-titulo" id="inv-drawer-titulo">-</p>
                    <p class="inv-drawer-sub inv-mono" id="inv-drawer-sub"></p>
                </div>
                <button type="button" id="inv-drawer-fechar" class="inv-drawer-x" aria-label="Fechar painel">×</button>
            </div>
            <div class="inv-inspetor-abas" id="inv-inspetor-abas" role="tablist" aria-label="Detalhes do nó" hidden>
                @foreach(['ficha' => 'Ficha', 'relacoes' => 'Relações', 'acervo' => 'Acervo', 'notas' => 'Notas', 'passos' => 'Próximos passos'] as $aba => $rotulo)
                    <button type="button" id="inv-aba-{{ $aba }}" role="tab" data-inv-aba="{{ $aba }}"
                            aria-controls="inv-painel-{{ $aba }}" aria-selected="false" tabindex="-1">{{ $rotulo }}</button>
                @endforeach
            </div>
            <div class="inv-drawer-corpo" id="inv-drawer-corpo" data-mp-corpo></div>
        </aside>
    </div>

</div>
</div>


{{-- 🔴 O modal de associação do painel de consultas NÃO entra aqui. Documento que aparece numa
     rede é diligência: guardar é um clique no próprio painel do nó, e o alvo nasce participante
     `investigado` da empresa própria — nunca Cliente. Ver §8 de docs/produtos/investigacao/README.md. --}}

{{-- Um sócio intermediário chega somente com máscara + nome. Antes de materializar as empresas,
     a tela mostra a evidência e exige aceitar que o resultado é hipótese, nunca identidade. --}}
<div id="inv-confirmar-expansao-mascarada" class="inv-confirmacao" role="dialog" aria-modal="true"
     aria-labelledby="inv-confirmar-expansao-titulo" hidden>
    <button type="button" class="inv-confirmacao-fundo" data-inv-confirmar-expansao-fechar
            aria-label="Cancelar revisão da hipótese"></button>
    <section class="inv-confirmacao-card" data-mp-corpo>
        <header class="inv-confirmacao-topo">
            <div>
                <h2 id="inv-confirmar-expansao-titulo" class="inv-confirmacao-titulo">Adicionar vínculos como hipótese?</h2>
                <p class="inv-confirmacao-sub">Revise o que a Receita publicou antes de colocar as empresas no quadro.</p>
            </div>
            <button type="button" class="inv-confirmacao-x" data-inv-confirmar-expansao-fechar aria-label="Fechar">×</button>
        </header>

        <div class="inv-confirmacao-corpo">
            <div class="inv-aviso" style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                A Receita publica apenas parte do CPF. Nome e máscara iguais indicam um possível
                vínculo, mas ainda pode haver homônimo. Este resultado <strong>não comprova a participação</strong>.
            </div>

            <div class="inv-confirmacao-dados">
                <div class="inv-linha"><span class="inv-linha-rotulo">Nome publicado</span><span id="inv-expansao-mascarada-nome" class="inv-linha-valor"></span></div>
                <div class="inv-linha"><span class="inv-linha-rotulo">CPF publicado</span><span id="inv-expansao-mascarada-cpf" class="inv-linha-valor inv-mono"></span></div>
                <div class="inv-linha"><span class="inv-linha-rotulo">Competência</span><span id="inv-expansao-mascarada-competencia" class="inv-linha-valor"></span></div>
                <div class="inv-linha"><span class="inv-linha-rotulo">Resultado</span><span id="inv-expansao-mascarada-total" class="inv-linha-valor"></span></div>
                <div class="inv-linha"><span class="inv-linha-rotulo">Critério</span><span id="inv-expansao-mascarada-criterio" class="inv-linha-valor"></span></div>
            </div>

            <div class="inv-confirmacao-atalho">
                <span>Você tem o CPF completo?</span>
                <button type="button" class="inv-confirmacao-atalho-btn" data-inv-expansao-informar-cpf>
                    Informar CPF e confirmar identidade
                </button>
            </div>

            <label class="inv-confirmacao-check">
                <input id="inv-expansao-mascarada-aceite" type="checkbox">
                <span>Adicionar estes vínculos como hipóteses. Vou confirmá-los em documento oficial.</span>
            </label>
            <p id="inv-expansao-mascarada-erro" class="inv-erro" role="alert" hidden></p>
        </div>

        <footer class="inv-confirmacao-rodape">
            <button type="button" class="inv-btn" data-inv-confirmar-expansao-fechar>Cancelar</button>
            <button type="button" id="inv-expansao-mascarada-enviar" class="inv-btn inv-btn-primario" disabled>Adicionar como hipótese</button>
        </footer>
    </section>
</div>

{{-- O CPF do sócio PF vem mascarado no dump. Esta confirmação não promete desmascaramento: evita
     consultar o alvo errado e envia o nome civil conferido pelo caminho canônico de `dados_pf`. --}}
<div id="inv-confirmar-participacao" class="inv-confirmacao" role="dialog" aria-modal="true"
     aria-labelledby="inv-confirmar-participacao-titulo" hidden>
    <button type="button" class="inv-confirmacao-fundo" data-inv-confirmar-participacao-fechar
            aria-label="Cancelar confirmação"></button>
    <section class="inv-confirmacao-card" data-mp-corpo>
        <header class="inv-confirmacao-topo">
            <div>
                <h2 id="inv-confirmar-participacao-titulo" class="inv-confirmacao-titulo">Confirme a identidade antes da busca</h2>
                <p class="inv-confirmacao-sub">A Receita publica somente parte do CPF do sócio. Nome e CPF precisam pertencer à mesma pessoa.</p>
            </div>
            <button type="button" class="inv-confirmacao-x" data-inv-confirmar-participacao-fechar aria-label="Fechar">×</button>
        </header>

        <div class="inv-confirmacao-corpo">
            <div class="inv-aviso">
                Mesmo com os dados corretos, o resultado continuará marcado como <strong>indício</strong>:
                os dígitos ocultos não existem na base aberta da Receita.
            </div>

            <label class="inv-rotulo" for="inv-confirmar-participacao-nome">Nome completo conforme o documento oficial</label>
            <input id="inv-confirmar-participacao-nome" class="inv-campo" type="text" maxlength="200" autocomplete="name">
            <label class="inv-confirmacao-check">
                <input id="inv-confirmar-participacao-nome-ok" type="checkbox">
                <span>Conferi: este é o nome completo, sem abreviações, exatamente como consta no documento oficial.</span>
            </label>

            <label class="inv-rotulo" for="inv-confirmar-participacao-cpf">CPF da mesma pessoa</label>
            <input id="inv-confirmar-participacao-cpf" class="inv-campo inv-mono" type="text"
                   inputmode="numeric" maxlength="14" autocomplete="off">
            <label class="inv-confirmacao-check">
                <input id="inv-confirmar-participacao-cpf-ok" type="checkbox">
                <span>Conferi: este CPF pertence à mesma pessoa identificada pelo nome acima.</span>
            </label>

            <p id="inv-confirmar-participacao-erro" class="inv-erro" role="alert" hidden></p>
        </div>

        <footer class="inv-confirmacao-rodape">
            <button type="button" class="inv-btn" data-inv-confirmar-participacao-fechar>Cancelar</button>
            <button type="button" id="inv-confirmar-participacao-enviar" class="inv-btn inv-btn-primario" disabled>Confirmar e consultar</button>
        </footer>
    </section>
</div>

{{-- “Ver catálogo” não troca mais de tela. O catálogo inteiro de `/app/consultas` abre aqui e o
     usuário escolhe o que aparece no painel do nó — a escolha vale para a investigação inteira.
     As fontes fixas vêm marcadas, travadas e com o pino: elas são o piso do painel, não uma opção.
     🔴 Marcar fonte não consulta e não cobra; cobrar continua sendo o botão de cada card. --}}
<div id="inv-catalogo" class="inv-confirmacao" role="dialog" aria-modal="true"
     aria-labelledby="inv-catalogo-titulo" hidden>
    <button type="button" class="inv-confirmacao-fundo" data-inv-catalogo-fechar
            aria-label="Fechar o catálogo"></button>
    <section class="inv-confirmacao-card is-catalogo">
        <header class="inv-confirmacao-topo">
            <div>
                <h2 id="inv-catalogo-titulo" class="inv-confirmacao-titulo">Catálogo de consultas</h2>
                <p class="inv-confirmacao-sub">
                    Escolha quais fontes aparecem no painel deste caso. Marcar não consulta e não cobra.
                    <span id="inv-catalogo-alvo"></span>
                </p>
            </div>
            <button type="button" class="inv-confirmacao-x" data-inv-catalogo-fechar aria-label="Fechar">×</button>
        </header>

        <div class="inv-catalogo-busca-caixa">
            <label class="inv-rotulo" for="inv-catalogo-busca">Buscar no catálogo</label>
            <input id="inv-catalogo-busca" class="inv-campo" type="search" autocomplete="off"
                   placeholder="nome da fonte, órgão ou assunto">
        </div>

        <div id="inv-catalogo-lista" class="inv-catalogo-lista" data-mp-corpo></div>

        <p id="inv-catalogo-erro" class="inv-erro inv-catalogo-erro" role="alert" hidden></p>

        <footer class="inv-confirmacao-rodape">
            <span id="inv-catalogo-total" class="inv-catalogo-rodape-total" aria-live="polite"></span>
            <button type="button" class="inv-btn" data-inv-catalogo-fechar>Cancelar</button>
            <button type="button" id="inv-catalogo-salvar" class="inv-btn inv-btn-primario">Salvar seleção</button>
        </footer>
    </section>
</div>

{{-- O comprovante usa o mesmo preview responsivo de Consultas e Meus Arquivos. --}}
<x-preview-arquivo />

@if(app()->environment('testing'))
    {{-- Validação do filme: os atalhos históricos de comprovante também usam o preview
         compartilhado. Restrito ao ambiente de teste até revisão do comportamento. --}}
    <script>
        if (!window.__investigacaoPreviewTeste) {
            window.__investigacaoPreviewTeste = true;
            document.addEventListener('click', function (event) {
                var link = event.target.closest && event.target.closest('.inv-btn, .inv-atalho');
                if (!link || link.tagName !== 'A' || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
                var url = new URL(link.href, window.location.origin);
                if (url.origin !== window.location.origin || !/^\/app\/consulta\/resultado\/[^/]+\/comprovante\//.test(url.pathname)) return;
                if (!window.abrirPreviewArquivo) return;
                link.dataset.previewUrl = url.href;
                link.dataset.downloadUrl = url.href;
                link.dataset.previewNome = link.dataset.previewNome || 'Visualização do comprovante';
                window.abrirPreviewArquivo(event, link);
            });
        }
    </script>
@endif

{{-- Cobertura canônica das três fontes ONR oferecidas neste drawer. Os partials carregam a lista,
     a busca e a data de medição usadas também em `/app/consultas`; não há snapshot paralelo no
     canvas. Visualização e inteiro teor compartilham o painel por município, em abas separadas. --}}
@include('autenticado.partials.cobertura-onr')
@include('autenticado.partials.cobertura-previa-onr')

@php $investigacaoJsVersion = @filemtime(public_path('js/investigacao.js')) ?: time(); @endphp
{{-- Mesmo arquivo da lista: ele decide o que inicializar pelo DOM presente. `window.initInvestigacao`
     é o nome que o SPA deriva do slug `/app/investigacao` — sem ele a 2ª visita abriria o canvas
     morto (o <script src> não roda de novo depois de carregado). --}}
<script src="/js/investigacao.js?v={{ $investigacaoJsVersion }}"></script>

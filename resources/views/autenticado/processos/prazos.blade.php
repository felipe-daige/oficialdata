@php
    /**
     * Agenda de prazos e audiências — calendário do mês + lista por semana.
     *
     * A tela responde "o que vem primeiro" SEM rolagem: o calendário abre no mês do próximo
     * compromisso, com o dia já expandido, e o resumo do topo diz em quantos dias ele é.
     *
     * A janela tem 14 dias de passado de propósito (prazo iniciado anteontem ainda corre). Em
     * ordem crescente isso fazia a página abrir pelo que já começou — o próximo compromisso, que
     * é a única pergunta que traz o advogado aqui, ficava atrás de tudo. O passado agora vive num
     * bloco próprio, retrátil, acima da lista: continua na tela, deixa de liderar.
     *
     * Filtro, busca e teclado são da MESMA camada: a janela inteira (14 dias atrás + 90 à frente)
     * já veio nesta requisição, então recortar por cliente, por tipo ou por período não pode
     * custar ida ao servidor — e o mesmo recorte vale para o calendário e para a lista, senão as
     * duas visões passam a responder perguntas diferentes.
     *
     * Spec: docs/verticais/advocacia/feats/agenda-de-prazos.md
     */
    $semanas = $semanas ?? [];
    $emCurso = $emCurso ?? collect();
    $proximos = $proximos ?? collect();
    $resumo = $resumo ?? ['proximo' => null, 'em_curso' => 0, 'esta_semana' => 0, 'em_30_dias' => 0, 'audiencias' => 0];
    $calendario = $calendario ?? [];
    $janela = $janela ?? ['hoje' => now()->toDateString(), 'inicio' => now()->toDateString(), 'fim' => now()->toDateString(), 'foco' => null];
    $total = $total ?? 0;
    $descobertos = $descobertos ?? 0;
    $feedUrl = $feedUrl ?? null;
    $feedGeradoEm = $feedGeradoEm ?? null;
    // Publicar a agenda num calendário externo é entitlement de tier (`agenda_ics`). A tela de
    // prazos continua livre — o que o plano libera é a saída, não a informação.
    $feedLiberado = $feedLiberado ?? true;
    $cores = \App\Services\Monitoramento\AgendaPrazos::CORES;
    $hoje = now()->startOfDay();

    // Vermelho crítico do produto — o MESMO `LinhaDoTempoProcesso::COR_TRAVA` da trava na linha do
    // tempo do processo. É a mesma falta sendo relatada em duas telas, e cor diferente para a
    // mesma falta faria o usuário procurar a distinção que não existe.
    //
    // Vermelho e não âmbar: âmbar é "confira isto"; aqui a trilha ESTÁ interrompida.
    //
    // Hex inline por regra dura: classe Tailwind de cor compila para oklch() e não renderiza em
    // todos os browsers.
    $alerta = \App\Services\Monitoramento\LinhaDoTempoProcesso::COR_TRAVA;
    $alertaTexto = '#991b1b';
    $alertaFundo = '#fef2f2';
    $alertaBorda = '#fecaca';

    // Navy da marca — usado só no dia de hoje e na seleção. Um acento só no calendário inteiro:
    // se tudo destaca, nada destaca.
    $marca = '#1e4679';

    // Quantos dias faltam para o próximo compromisso, em palavra e não em data: "em 3 dias" é o
    // que o advogado processa de relance; "06/08" ele ainda precisa subtrair de cabeça.
    // `(int)` porque o Carbon 3 devolve float em `diffInDays` — sem o cast, `=== 1` nunca casa e
    // o "amanhã" jamais apareceria.
    $proximo = $resumo['proximo'] ?? null;
    $faltam = $proximo ? (int) $hoje->diffInDays($proximo['data']->copy()->startOfDay(), false) : null;
    $quando = match (true) {
        $faltam === null => null,
        $faltam <= 0 => 'hoje',
        $faltam === 1 => 'amanhã',
        default => 'em '.$faltam.' dias',
    };
@endphp

{{-- CSS próprio e não utilitários novos do Tailwind: classe inédita numa blade não sai no CSS
     servido até rodar `npm run build`, e o calendário quebraria em silêncio no deploy. Tudo
     prefixado `pz-` para não vazar para o resto da área autenticada. --}}
<style>
    .pz-nav:disabled { opacity: .3; cursor: default; }
    .pz-grade { border-top: 1px solid var(--ui-border-soft); border-left: 1px solid var(--ui-border-soft); }
    .pz-cabecalho, .pz-semana { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); }
    .pz-cabecalho span {
        font-size: 10px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase;
        color: var(--ui-text-faint); text-align: center; padding: 6px 0; background: var(--ui-surface-muted);
        border-right: 1px solid var(--ui-border-soft); border-bottom: 1px solid var(--ui-border-soft);
    }
    .pz-dia {
        min-width: 0; min-height: 104px; display: flex; flex-direction: column; gap: 4px;
        align-items: stretch; text-align: left; padding: 5px 5px 6px; background: var(--ui-surface);
        border-right: 1px solid var(--ui-border-soft); border-bottom: 1px solid var(--ui-border-soft);
        transition: background-color .12s ease, box-shadow .12s ease; cursor: default;
    }
    .pz-dia.pz-com { cursor: pointer; }
    .pz-dia.pz-com:hover { background: var(--ui-surface-strong); }
    .pz-dia:focus-visible { outline: 2px solid var(--ui-action); outline-offset: -2px; position: relative; z-index: 1; }
    .pz-fds { background: var(--ui-surface-muted); }
    .pz-fora { background: var(--ui-surface-muted); }
    .pz-fora .pz-num { color: var(--ui-text-faint); }
    .pz-passado:not(.pz-com) .pz-num { color: var(--ui-text-faint); }
    .pz-sel { background: var(--ui-tint-action-bg) !important; box-shadow: inset 0 0 0 2px var(--ui-action); }

    .pz-topo { display: flex; align-items: center; justify-content: space-between; gap: 4px; }
    .pz-num {
        font-size: 12px; font-weight: 700; color: var(--ui-text-muted); line-height: 1;
        min-width: 21px; height: 21px; display: inline-flex; align-items: center; justify-content: center;
        border-radius: 999px;
    }
    .pz-com .pz-num { color: var(--ui-text); }
    .pz-hoje .pz-num { background: var(--ui-action); color: #fff; }
    .pz-cont {
        font-size: 9.5px; font-weight: 700; color: var(--ui-text-soft); background: var(--ui-surface-strong);
        border-radius: 999px; padding: 1px 5px; line-height: 1.4;
    }

    .pz-chips { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .pz-chip {
        display: block; font-size: 10.5px; line-height: 1.35; color: var(--ui-text-soft); background: var(--ui-surface-muted);
        border-left: 3px solid var(--ui-border-strong); border-radius: 0 3px 3px 0; padding: 2px 4px;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    {{-- Fundo tingido pelo tipo: a barra de 3px sozinha some na varredura de um mês inteiro, e
         distinguir prazo de audiência é a leitura mais frequente do grid. --}}
    .pz-chip-prazo { background: var(--ui-tint-amber-bg); }
    .pz-chip-audiencia { background: var(--ui-tint-purple-bg); }
    .pz-chip.pz-descoberto { background: var(--ui-tint-red-bg); color: var(--ui-tint-red-text); }
    {{-- Dia com um ou dois compromissos tem altura sobrando: o nome usa duas linhas em vez de
         virar reticências. "Comercial Aurora Di…" não identifica cliente nenhum. --}}
    .pz-chip-duplo {
        white-space: normal; display: -webkit-box; -webkit-box-orient: vertical;
        -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden;
    }
    .pz-chip-sem-dono { font-style: italic; color: var(--ui-text-muted); }
    .pz-mais { font-size: 9.5px; font-weight: 600; color: var(--ui-text-soft); padding-left: 3px; text-decoration: underline; }
    .pz-pontos { display: none; gap: 3px; padding-left: 1px; }
    .pz-pontos i { width: 5px; height: 5px; border-radius: 999px; display: block; }

    {{-- A animação vive numa classe à parte: o painel é redesenhado a cada tecla da busca, e
         animar todo redesenho fazia o detalhe piscar enquanto o usuário digita. --}}
    .pz-detalhe {
        grid-column: 1 / -1; background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border-soft);
        border-right: 1px solid var(--ui-border-soft);
    }
    .pz-detalhe.pz-anima { animation: pz-abre .16s ease-out; }
    @keyframes pz-abre { from { opacity: 0; transform: translateY(-3px); } to { opacity: 1; transform: none; } }
    .pz-detalhe-cab {
        display: flex; align-items: center; justify-content: space-between; gap: 8px;
        padding: 7px 12px; border-bottom: 1px solid var(--ui-border-soft); background: var(--ui-surface-strong);
    }
    .pz-detalhe-dia { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--ui-text-soft); }
    .pz-fechar {
        font-size: 11px; font-weight: 600; color: var(--ui-text-soft); padding: 3px 8px; border-radius: 3px;
        border: 1px solid var(--ui-border); background: var(--ui-surface);
    }
    .pz-fechar:hover { background: var(--ui-surface-strong); color: var(--ui-text); }
    .pz-cartoes { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px; padding: 10px 12px; }
    .pz-cartao { background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 4px; padding: 8px 10px; border-left-width: 3px; }
    .pz-selos { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; margin-bottom: 4px; }
    .pz-selo { font-size: 9.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #fff; padding: 1px 6px; border-radius: 3px; }
    .pz-selo-cinza { background: var(--ui-surface-strong); color: var(--ui-text-soft); }
    .pz-selo-vazado { background: var(--ui-surface); border: 1px solid currentColor; }
    .pz-parte { display: block; font-size: 12.5px; font-weight: 600; color: var(--ui-text); line-height: 1.3; }
    .pz-parte:hover { text-decoration: underline; }
    .pz-parte.pz-sem-dono { color: var(--ui-text-faint); font-style: italic; font-weight: 400; }
    .pz-acao { font-size: 11.5px; color: var(--ui-text-soft); margin-top: 2px; line-height: 1.3; }
    .pz-numero-linha { display: flex; align-items: center; gap: 6px; margin-top: 2px; }
    .pz-numero { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 10.5px; color: var(--ui-text-muted); white-space: nowrap; overflow-x: auto; }
    .pz-meta { font-size: 10.5px; color: var(--ui-text-muted); margin-top: 2px; line-height: 1.35; }
    .pz-abrir { display: inline-block; font-size: 10.5px; font-weight: 600; color: var(--ui-action); margin-top: 5px; }
    .pz-abrir:hover { text-decoration: underline; }

    {{-- Copiar o número do processo: é o dado que o advogado leva para o sistema do tribunal, e
         selecionar 25 dígitos com o dedo é exatamente onde ele erra. --}}
    .pz-copiar {
        display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
        width: 18px; height: 18px; border-radius: 3px; color: var(--ui-text-faint); background: transparent;
        border: 1px solid transparent; transition: color .12s ease, background-color .12s ease;
    }
    .pz-copiar:hover { color: var(--ui-action); background: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); }
    .pz-copiar.pz-copiado { color: var(--ui-tint-green-text); background: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); }
    li:hover .pz-copiar, .pz-cartao:hover .pz-copiar { color: var(--ui-text-muted); }

    {{-- Barra de filtro: os chips de tipo SÃO a legenda do calendário. Legenda passiva ao lado de
         um filtro que faz a mesma distinção seria a mesma informação duas vezes, e a versão morta
         ainda ocuparia a linha. --}}
    .pz-filtro {
        display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 600;
        color: var(--ui-text-soft); background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 999px;
        padding: 4px 10px; white-space: nowrap; transition: background-color .12s ease, border-color .12s ease;
    }
    .pz-filtro:hover { background: var(--ui-surface-muted); }
    .pz-filtro i { width: 8px; height: 8px; border-radius: 999px; display: inline-block; flex: 0 0 auto; }
    {{-- O apagado vale só para os chips de TIPO, onde "desligado" significa escondendo dado. No
         chip de cobertura o estado normal é desligado, e nascer apagado o faria parecer inerte. --}}
    .pz-filtro[data-tipo][aria-pressed="false"] { opacity: .45; }
    .pz-filtro[data-tipo][aria-pressed="false"] i { background: var(--ui-surface-strong) !important; border-color: var(--ui-border) !important; }
    .pz-filtro-ativo { border-color: var(--ui-action); box-shadow: inset 0 0 0 1px var(--ui-action); color: var(--ui-action); }

    {{-- `hidden` não vence classe utilitária de display: a linha da lista é `flex` e continuaria
         visível com o atributo posto. É o filtro inteiro que dependia disto. --}}
    [data-pz-item][hidden], [data-pz-grupo][hidden] { display: none !important; }

    {{-- O Tailwind v4 não devolve mais `cursor: pointer` ao botão: sem isto, tudo que virou botão
         nesta tela (tile, chip, copiar) continua com a seta de texto e não parece clicável. --}}
    .pz-tile, .pz-filtro, .pz-copiar, .pz-fechar, .pz-mais, .pz-nav,
    #pz-imprimir, #pz-limpar, #pz-hoje-btn, #pz-ir-proximo, .pz-limpar-atalho { cursor: pointer; }
    .pz-nav:disabled { cursor: default; }

    .pz-tile { position: relative; display: block; width: 100%; text-align: left; background: transparent; transition: background-color .12s ease; }
    .pz-tile:hover { background: var(--ui-surface-muted); }
    .pz-tile:focus-visible { outline: 2px solid var(--ui-action); outline-offset: -2px; }
    .pz-tile[aria-pressed="true"] { background: var(--ui-tint-action-bg); box-shadow: inset 3px 0 0 var(--ui-action); }
    {{-- Funil discreto no canto: o número sozinho não anuncia que o tile filtra, e affordance que
         só aparece no hover não existe para quem está de celular. --}}
    .pz-tile-icone { position: absolute; top: 10px; right: 12px; color: var(--ui-text-faint); transition: color .12s ease; }
    .pz-tile:hover .pz-tile-icone { color: var(--ui-text-muted); }
    .pz-tile[aria-pressed="true"] .pz-tile-icone { color: var(--ui-action); }

    .pz-atalhos kbd {
        font-family: inherit; font-size: 9.5px; font-weight: 700; color: var(--ui-text-soft); background: var(--ui-canvas);
        border: 1px solid var(--ui-border-soft); border-bottom-width: 2px; border-radius: 3px; padding: 0 4px; line-height: 1.5;
    }

    @media (max-width: 767px) {
        .pz-dia { min-height: 58px; padding: 4px 3px; gap: 3px; }
        .pz-chips, .pz-mais { display: none; }
        .pz-pontos { display: flex; justify-content: center; }
        .pz-topo { justify-content: center; gap: 3px; }
        .pz-cont { font-size: 9px; padding: 0 4px; }
        .pz-cartoes { grid-template-columns: 1fr; }
    }

    {{-- Impressão: o advogado leva a pauta da semana para a audiência em papel. O que vai para o
         papel é a LISTA (o grid do mês vira retângulos vazios), sem controles, sem o endereço do
         feed e sem cor de fundo — impressora jato de tinta transforma tarja em borrão. --}}
    @media print {
        .pz-nao-imprime { display: none !important; }
        #pz-calendario { display: none !important; }
        #pz-lista { display: block !important; }
        #pz-lista details { display: block !important; }
        #pz-lista details > summary { list-style: none; }
        {{-- O `Ctrl+P` do navegador não passa pelo botão que abre o bloco retrátil: sem esta
             regra, o "em curso" sairia como um título solto e o advogado só descobriria o buraco
             com o papel na mão. --}}
        #pz-lista details > *:not(summary) { display: block !important; }
        .pz-tile-icone { display: none !important; }
        li[data-pz-item] { break-inside: avoid; page-break-inside: avoid; }
        .pz-copiar { display: none !important; }
        a[data-link] { text-decoration: none; color: #111827 !important; }
        {{-- Faixa navy no papel: o navegador não imprime background por padrão, então título
             branco sobre branco sairia invisível. A faixa vira documento. --}}
        #pz-cabecalho > div { background-color: #ffffff !important; border-bottom: 1px solid #d1d5db; padding-left: 0; }
        #pz-cabecalho h1 { color: #111827 !important; }
        #pz-cabecalho p { color: #4b5563 !important; }
    }
</style>

<div class="min-h-screen bg-gray-100" id="pz-pagina">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

    {{-- ── HEADER ────────────────────────────────────────────────────────────────────────
         Faixa NAVY (#1e4679) — mesma âncora de `processos/index`, `processos/show`, do acervo e
         da vigilância. Spec: docs/plataforma/design-system/README.md §Faixa NAVY no cabeçalho.
         No papel a faixa vira branca (ver @media print): navegador não imprime background por
         padrão, e título branco sobre branco sairia invisível na pauta impressa. --}}
    <div class="rounded overflow-hidden mb-4" id="pz-cabecalho">
        <div class="px-4 py-3 flex flex-wrap items-start justify-between gap-3"
             style="background-color: var(--ui-action)">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-white uppercase tracking-wide">Prazos e audiências</h1>
                <p class="text-xs mt-0.5" style="color: #bfd4ec">
                    {{ $total }} {{ $total === 1 ? 'compromisso' : 'compromissos' }} na janela &mdash;
                    {{ \App\Services\Monitoramento\AgendaPrazos::DIAS_ADIANTE }} dias à frente e
                    {{ \App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS }} atrás.
                </p>
            </div>
            <div class="w-full sm:w-auto mt-3 sm:mt-0 grid grid-cols-2 gap-2 sm:flex sm:items-center pz-nao-imprime">
                {{-- Alternância de visão: o calendário responde "quando", a lista responde "o quê".
                     A escolha fica no localStorage porque é preferência de leitura, não estado do
                     dado — voltar sempre no calendário irritaria quem prefere ler em lista.
                     Sobre o navy a seleção INVERTE: o botão ativo é o branco sólido (o JS pinta em
                     `visao()`), o inativo fica no contorno translúcido. --}}
                <div id="pz-visao" class="faixa-acao--secundaria inline-flex rounded overflow-hidden col-span-2 sm:col-span-1 w-full sm:w-auto" role="group" aria-label="Visão da agenda">
                    <button type="button" id="pz-visao-calendario" aria-pressed="true"
                            class="px-3 py-2 text-xs font-medium text-white transition-opacity hover:opacity-90 flex-1 sm:flex-none">
                        Calendário
                    </button>
                    <button type="button" id="pz-visao-lista" aria-pressed="false"
                            class="px-3 py-2 text-xs font-medium text-white transition-opacity hover:opacity-90 flex-1 sm:flex-none"
                            style="border-left: 1px solid var(--ui-faixa-secundaria-borda)">
                        Lista
                    </button>
                </div>
                {{-- Imprimir a pauta é o gesto que fecha o dia no escritório: sai a lista inteira,
                     sem controle nenhum. --}}
                <x-botao-faixa id="pz-imprimir" title="Imprimir a pauta">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M6 9V3h12v6M6 18H4a1 1 0 0 1-1-1v-5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v5a1 1 0 0 1-1 1h-2"/>
                        <path d="M6 14h12v7H6z"/>
                    </svg>
                    <span>Imprimir</span>
                </x-botao-faixa>
                <x-botao-faixa :href="route('app.processos.acervo')">Ver acervo</x-botao-faixa>
            </div>
        </div>
    </div>

    {{-- ═══ Lacuna de cobertura ═══
         Um aviso só, no topo, e não repetido em cada linha: o texto longo repetido vira ruído e
         o olho para de ler justamente o que precisa ser lido. A linha traz só o selo compacto. --}}
    @if($descobertos > 0)
        <div class="rounded border mb-4 overflow-hidden"
             style="background-color: {{ $alertaFundo }}; border-color: {{ $alertaBorda }}">
            <div class="flex items-start gap-3 px-4 py-3">
                <svg class="w-5 h-5 shrink-0 mt-px" fill="none" viewBox="0 0 24 24"
                     stroke-width="2" stroke="{{ $alerta }}" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                </svg>
                <div class="min-w-0 flex-1">
                    {{-- A frase inteira numa expressão só, e não interpolada em três linhas: o
                         Blade preserva a indentação entre `{{ }}`, então a versão quebrada saía no
                         HTML com quebras de linha no meio e nenhum teste conseguia afirmar a
                         cópia. --}}
                    <p class="text-[13px] font-semibold leading-snug" style="color: {{ $alertaTexto }}">
                        {{ $descobertos === 1
                            ? '1 processo desta agenda não está sendo monitorado.'
                            : $descobertos.' processos desta agenda não estão sendo monitorados.' }}
                    </p>
                    {{-- A CONSEQUÊNCIA, não o estado: é ela que faz agir. O advogado que lê só
                         "não monitorado" assume que a agenda continua certa. --}}
                    <p class="text-[11px] mt-1 leading-relaxed" style="color: {{ $alertaTexto }}">
                        O que aparece aqui é o que foi lido na busca — o tribunal não é
                        reconsultado, então <strong>movimentação e prazo novos não chegam</strong>,
                        e o aviso de véspera por e-mail não é enviado. Ative o monitoramento para
                        receber as atualizações.
                    </p>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <a href="{{ route('app.processos.acervo') }}" data-link
                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded text-[11px] font-semibold text-white transition-opacity hover:opacity-90"
                           style="background-color: {{ $alerta }}">
                            Monitorar no acervo
                            <span aria-hidden="true">&rsaquo;</span>
                        </a>
                        {{-- Ver QUAIS são, sem sair da tela: o banner diz quantos, e a pergunta
                             seguinte é sempre "quais". --}}
                        <button type="button" id="pz-ver-descobertos"
                                class="pz-nao-imprime inline-flex items-center px-3 py-1.5 rounded text-[11px] font-semibold bg-white transition-colors"
                                style="color: {{ $alertaTexto }}; border: 1px solid {{ $alertaBorda }}">
                            Ver quais são
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ═══ Resumo ═══
         A resposta antes da rolagem. O primeiro tile é o próximo compromisso por extenso porque
         é a pergunta que traz o usuário; os outros três são contagens de conferência.

         Os três de contagem são BOTÕES: o número sozinho responde "quantos" e deixa o usuário sem
         caminho para o "quais" — clicar recorta a agenda inteira (calendário e lista) naquele
         período. --}}
    <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
            @if($proximo)
                <button type="button" id="pz-tile-proximo"
                        class="pz-tile px-4 py-3 col-span-2 lg:col-span-1"
                        title="Abrir o dia do próximo compromisso no calendário">
                    <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Próximo compromisso</div>
                    <div class="flex items-baseline gap-2 mt-0.5 flex-wrap">
                        <span class="text-lg font-bold text-gray-900">{{ $quando }}</span>
                        <span class="text-[11px] text-gray-500">
                            {{ $proximo['data']->locale('pt_BR')->isoFormat('ddd, D [de] MMMM') }}
                        </span>
                    </div>
                    <div class="text-[11px] text-gray-600 mt-0.5 truncate" title="{{ $proximo['parte'] }}">
                        <span class="font-semibold" style="color: {{ $proximo['cor'] }}">
                            {{ $proximo['tipo'] === 'prazo' ? 'Prazo' : 'Audiência' }}
                        </span>
                        · {{ $proximo['parte'] }}
                    </div>
                </button>
            @else
                <div class="px-4 py-3 col-span-2 lg:col-span-1">
                    <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Próximo compromisso</div>
                    <div class="text-lg font-bold text-gray-400 mt-0.5">—</div>
                    <div class="text-[11px] text-gray-500">Nada marcado à frente.</div>
                </div>
            @endif
            <button type="button" class="pz-tile px-4 py-3" data-faixa="semana" aria-pressed="false">
                <svg class="pz-tile-icone" width="11" height="11" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                    <path d="M3 5h18l-7 8v6l-4 2v-8L3 5Z"/>
                </svg>
                <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Esta semana</div>
                <div class="text-lg font-bold text-gray-900">{{ $resumo['esta_semana'] }}</div>
                <div class="text-[11px] text-gray-500">até domingo</div>
            </button>
            <button type="button" class="pz-tile px-4 py-3" data-faixa="30" aria-pressed="false">
                <svg class="pz-tile-icone" width="11" height="11" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                    <path d="M3 5h18l-7 8v6l-4 2v-8L3 5Z"/>
                </svg>
                <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Próximos 30 dias</div>
                <div class="text-lg font-bold text-gray-900">{{ $resumo['em_30_dias'] }}</div>
                <div class="text-[11px] text-gray-500">
                    {{ $resumo['audiencias'] }} {{ $resumo['audiencias'] === 1 ? 'audiência' : 'audiências' }} à frente
                </div>
            </button>
            <button type="button" class="pz-tile px-4 py-3" data-faixa="curso" aria-pressed="false">
                <svg class="pz-tile-icone" width="11" height="11" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2.4" aria-hidden="true">
                    <path d="M3 5h18l-7 8v6l-4 2v-8L3 5Z"/>
                </svg>
                <div class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Em curso</div>
                <div class="text-lg font-bold text-gray-900">{{ $resumo['em_curso'] }}</div>
                <div class="text-[11px] text-gray-500">começaram e ainda correm</div>
            </button>
        </div>
    </div>

    {{-- ═══ Busca e filtro ═══
         Recorte no cliente: a janela inteira já está na página, e uma agenda de 90 dias só é
         legível quando dá para perguntar "o que tem do fulano" sem abrir processo por processo.
         O mesmo recorte vale para o calendário e para a lista — duas visões filtradas de formas
         diferentes seriam duas respostas para a mesma pergunta. --}}
    {{-- `data-mobile-filters` traz a altura/fonte canônica de campo de filtro (44px e 16px no
         toque — sem isso o iOS dá zoom ao focar a busca de 12px). `-native` mantém a barra
         SEMPRE aberta: aqui o filtro é a própria leitura da pauta, não um painel opcional.
         Mesma dupla de `notas/index` e `alertas/central`. --}}
    <div id="pz-barra" data-mobile-filters data-mobile-filters-native
         class="pz-nao-imprime bg-white rounded border border-gray-300 mb-4 px-3 py-2.5
                flex flex-wrap items-center gap-x-3 gap-y-2">
        <div class="relative flex-1 min-w-[220px]">
            <svg class="absolute left-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400" fill="none"
                 viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z"/>
            </svg>
            <label for="pz-busca" class="sr-only">Buscar por cliente, número do processo ou classe</label>
            <input type="search" id="pz-busca" autocomplete="off" placeholder="Buscar cliente, número ou classe…"
                   class="w-full text-[12px] border border-gray-300 rounded pl-8 pr-3 py-1.5 text-gray-800 placeholder-gray-400
                          focus:outline-none focus:ring-2 focus:ring-offset-0"
                   style="--tw-ring-color: var(--ui-action)">
        </div>

        <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" class="pz-filtro" data-tipo="prazo" aria-pressed="true">
                <i style="background-color: {{ $cores['prazo'] }}"></i> Prazos
            </button>
            <button type="button" class="pz-filtro" data-tipo="audiencia" aria-pressed="true">
                <i style="background-color: {{ $cores['audiencia'] }}"></i> Audiências
            </button>
            @if($descobertos > 0)
                {{-- Só existe quando HÁ lacuna: filtro que nunca recorta nada é controle morto na
                     barra, e o usuário clica procurando o que a tela prometeu. --}}
                <button type="button" class="pz-filtro" id="pz-filtro-descoberto" aria-pressed="false"
                        title="Mostrar apenas os compromissos de processos sem monitoramento">
                    <i style="background-color: {{ $alertaFundo }}; border: 1px solid {{ $alerta }}"></i>
                    Sem monitoramento
                </button>
            @endif
        </div>

        <div class="flex items-center gap-2 ml-auto">
            <span id="pz-contagem" class="text-[11px] text-gray-500" aria-live="polite"></span>
            <button type="button" id="pz-limpar" hidden
                    class="text-[11px] font-semibold text-gray-600 hover:text-gray-900 underline">
                Limpar filtros
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-4 items-start">

        <div class="lg:col-span-3 space-y-4">

            {{-- ═══ Calendário ═══
                 Começa oculto e o script revela: sem JS a lista server-side continua sendo a
                 tela, em vez de um buraco. --}}
            <div id="pz-calendario" class="hidden bg-white rounded border border-gray-300 overflow-hidden"
                 data-hoje="{{ $janela['hoje'] }}"
                 data-inicio="{{ $janela['inicio'] }}"
                 data-fim="{{ $janela['fim'] }}"
                 data-foco="{{ $janela['foco'] }}">
                <div class="bg-gray-50 px-3 sm:px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-1">
                        <button type="button" id="pz-anterior" aria-label="Mês anterior"
                                class="pz-nav w-7 h-7 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-100">
                            <span aria-hidden="true">&lsaquo;</span>
                        </button>
                        <button type="button" id="pz-proximo" aria-label="Próximo mês"
                                class="pz-nav w-7 h-7 inline-flex items-center justify-center rounded border border-gray-300 bg-white text-gray-600 hover:bg-gray-100">
                            <span aria-hidden="true">&rsaquo;</span>
                        </button>
                        <span id="pz-mes" class="ml-2 text-[12px] font-bold text-gray-800 uppercase tracking-widest"></span>
                        <button type="button" id="pz-hoje-btn"
                                class="ml-2 text-[10px] font-semibold text-gray-500 hover:text-gray-900 underline">
                            Hoje
                        </button>
                        {{-- Só aparece quando o próximo compromisso NÃO está no mês visível:
                             navegar dois meses para trás e não achar como voltar ao que interessa
                             é o jeito mais fácil de se perder num calendário. --}}
                        <button type="button" id="pz-ir-proximo" hidden
                                class="ml-1 text-[10px] font-semibold underline" style="color: var(--ui-action)"></button>
                    </div>
                    <div class="pz-atalhos hidden lg:flex items-center gap-2 text-[10px] text-gray-400">
                        <span><kbd>←</kbd><kbd>→</kbd> dia</span>
                        <span><kbd>Enter</kbd> abrir</span>
                        <span><kbd>Esc</kbd> fechar</span>
                    </div>
                </div>
                <div class="pz-cabecalho">
                    <span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span>
                </div>
                <div class="pz-grade" id="pz-grade"></div>
                {{-- Filtro que zera o mês precisa dizer que zerou POR CAUSA DO FILTRO: grid vazio
                     sem explicação lê como "não tenho nada". --}}
                <div id="pz-vazio-filtro" class="hidden px-4 py-6 text-center border-t border-gray-200">
                    <p class="text-[12px] text-gray-500">Nenhum compromisso corresponde ao filtro.</p>
                    <button type="button" class="pz-limpar-atalho text-[11px] font-semibold underline mt-1" style="color: var(--ui-action)">
                        Limpar filtros
                    </button>
                </div>
            </div>

            {{-- ═══ Lista por semana ═══ --}}
            <div id="pz-lista" class="space-y-4">

                {{-- O passado, retrátil e ACIMA da lista: continua acessível sem empurrar o
                     próximo compromisso para fora da tela. Fechado precisa ter cara de linha
                     clicável e dizer o que guarda — chevron sozinho não é affordance. --}}
                @if($emCurso->isNotEmpty())
                    <details id="pz-em-curso" class="bg-white rounded border border-gray-300 overflow-hidden" data-pz-grupo>
                        <summary class="cursor-pointer list-none bg-gray-50 px-4 py-2.5 flex items-center gap-2 hover:bg-gray-100">
                            <span class="text-gray-400 text-xs" aria-hidden="true">&#9656;</span>
                            <span class="text-[11px] font-semibold text-gray-700 uppercase tracking-wide">
                                {{ $emCurso->count() }} {{ $emCurso->count() === 1 ? 'prazo já em curso' : 'prazos já em curso' }}
                            </span>
                            <span class="text-[11px] text-gray-500 truncate">
                                — começaram nos últimos {{ \App\Services\Monitoramento\AgendaPrazos::DIAS_ATRAS }} dias e ainda correm
                            </span>
                        </summary>
                        <ul class="divide-y divide-gray-100 border-t border-gray-200">
                            @foreach($emCurso as $item)
                                @include('autenticado.processos._prazo-linha', ['item' => $item, 'hoje' => $hoje, 'alerta' => $alerta])
                            @endforeach
                        </ul>
                    </details>
                @endif

                @forelse($semanas as $semana)
                    <div class="bg-white rounded border border-gray-300 overflow-hidden" data-pz-grupo>
                        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2">
                            <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">
                                {{ $semana['inicio']->format('d/m') }} a {{ $semana['fim']->format('d/m/Y') }}
                            </span>
                            <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded" data-pz-contagem-grupo>
                                {{ count($semana['itens']) }}
                            </span>
                        </div>
                        <ul class="divide-y divide-gray-100">
                            @foreach($semana['itens'] as $item)
                                @include('autenticado.processos._prazo-linha', ['item' => $item, 'hoje' => $hoje, 'alerta' => $alerta])
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <div class="bg-white rounded border border-gray-300 px-4 py-12 text-center">
                        <p class="text-sm text-gray-500">Nenhum prazo ou audiência à frente na janela.</p>
                        <p class="text-[11px] text-gray-400 mt-1 leading-relaxed">
                            Os prazos vêm da publicação no DJE e do decurso da leitura no portal eletrônico,
                            conforme o tribunal registra no teor do ato — aparecem aqui à medida que as
                            movimentações chegam.
                        </p>
                    </div>
                @endforelse

                {{-- Estado vazio DO FILTRO, separado do estado vazio da agenda: "não tenho nada" e
                     "escondi tudo" pedem ações opostas. --}}
                <div id="pz-lista-vazia" class="hidden bg-white rounded border border-gray-300 px-4 py-10 text-center">
                    <p class="text-sm text-gray-500">Nenhum compromisso corresponde ao filtro.</p>
                    <button type="button" class="pz-limpar-atalho text-[11px] font-semibold underline mt-1" style="color: var(--ui-action)">
                        Limpar filtros
                    </button>
                </div>
            </div>
        </div>

        <aside class="lg:col-span-1 space-y-4">

            {{-- ═══ O que vem primeiro ═══
                 Fixo na coluna lateral e independente da visão escolhida: navegar o calendário
                 para outro mês não pode fazer o próximo compromisso sair da tela. --}}
            @if($proximos->isNotEmpty())
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">O que vem primeiro</span>
                    </div>
                    <ul class="divide-y divide-gray-100">
                        @foreach($proximos as $item)
                            @php
                                $dias = (int) $hoje->diffInDays($item['data']->copy()->startOfDay(), false);
                                $rotulo = $dias <= 0 ? 'hoje' : ($dias === 1 ? 'amanhã' : 'em '.$dias.' d');
                                $semDono = ($item['parte'] ?? '') === 'Sem cliente vinculado';
                            @endphp
                            <li class="px-3 py-2.5 flex items-start gap-2"
                                style="border-left: 3px solid {{ ($item['monitorado'] ?? true) ? 'transparent' : $alerta }}">
                                <span class="mt-1 w-2 h-2 rounded-full shrink-0" style="background-color: {{ $item['cor'] }}"></span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <span class="text-[11px] font-bold text-gray-900">
                                            {{ $item['data']->locale('pt_BR')->isoFormat('DD/MM ddd') }}
                                        </span>
                                        <span class="text-[10px] font-semibold text-gray-500 shrink-0">{{ $rotulo }}</span>
                                    </div>
                                    <a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link
                                       class="block text-[12px] mt-0.5 hover:underline leading-snug break-words
                                              {{ $semDono ? 'text-gray-400 italic' : 'text-gray-800 font-semibold' }}">
                                        {{ $item['parte'] }}
                                    </a>
                                    <p class="text-[11px] text-gray-500 leading-snug">{{ $item['acao'] ?? $item['titulo'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- ═══ Feed de calendário ═══ --}}
            <div class="bg-white rounded border border-gray-300 overflow-hidden pz-nao-imprime">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Assinar no calendário</span>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[11px] text-gray-500 leading-relaxed">
                        Assine uma vez e os prazos aparecem no seu Google Agenda ou Outlook
                        sozinhos, sem precisar entrar aqui.
                    </p>

                    @if(! $feedLiberado)
                        <div class="mt-2 border border-gray-200 rounded px-3 py-2 bg-gray-50">
                            <p class="text-[11px] text-gray-600 leading-relaxed">
                                Publicar a agenda no Google Agenda ou Outlook está no plano
                                <strong>Pro</strong> em diante. Os prazos continuam aqui na tela.
                            </p>
                            <a href="{{ route('app.planos') }}"
                               class="inline-flex items-center gap-1 mt-2 px-3 py-1.5 rounded text-xs font-medium text-white transition-opacity hover:opacity-90"
                               style="background-color: var(--ui-action)">
                                Ver planos
                            </a>
                        </div>
                    @endif

                    <div id="agenda-feed" class="{{ $feedUrl && $feedLiberado ? '' : 'hidden' }} mt-2">
                        {{-- Os botões de assinatura fazem o trabalho que a URL colada à mão fazia:
                             "assinar por URL" está escondido em três níveis de menu nos dois
                             aplicativos, e é ali que a feature morria. A URL continua visível para
                             quem assina em aparelho de terceiro. --}}
                        <div class="flex flex-wrap items-center gap-1.5">
                            <a id="agenda-google" href="#" target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded text-[11px] font-semibold text-white transition-opacity hover:opacity-90"
                               style="background-color: var(--ui-action)">
                                Google Agenda
                            </a>
                            <a id="agenda-outlook" href="#"
                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded text-[11px] font-semibold text-gray-700 bg-white border border-gray-300 hover:bg-gray-50">
                                Outlook / Apple
                            </a>
                        </div>

                        <div class="flex items-center gap-1.5 mt-2">
                            <input type="text" readonly id="agenda-feed-url" value="{{ $feedUrl }}"
                                   onclick="this.select()" aria-label="Endereço do feed de calendário"
                                   class="flex-1 min-w-0 text-[11px] font-mono border border-gray-300 rounded py-2 px-2 bg-gray-50 text-gray-700">
                            <button type="button" id="agenda-copiar" onclick="agendaCopiarUrl(this)"
                                    class="shrink-0 px-2.5 py-2 rounded text-[11px] font-semibold text-gray-700 bg-white border border-gray-300 hover:bg-gray-50">
                                Copiar
                            </button>
                        </div>
                        <p id="agenda-feed-data" class="text-[11px] text-gray-400 mt-1">
                            @if($feedGeradoEm) Gerado em {{ $feedGeradoEm->format('d/m/Y H:i') }} @endif
                        </p>
                    </div>

                    <div class="{{ $feedLiberado ? 'flex' : 'hidden' }} items-center gap-2 mt-2 flex-wrap">
                        {{-- onclick inline, não listener em arquivo .js: o nginx serve os .js com 1h
                             de cache, então listener novo fica inerte para quem tem o bundle antigo.
                             Padrão do design system (memory project_design_system_modal). --}}
                        <button type="button" onclick="agendaGerarToken(this)"
                                class="px-3 py-1.5 rounded text-xs font-medium text-white transition-opacity hover:opacity-90"
                                style="background-color: var(--ui-action)">
                            {{ $feedUrl ? 'Gerar novo endereço' : 'Gerar endereço' }}
                        </button>
                        <button type="button" onclick="agendaRevogarToken(this)"
                                id="agenda-revogar"
                                class="{{ $feedUrl ? '' : 'hidden' }} text-xs text-gray-600 hover:text-gray-900 hover:underline">
                            Revogar
                        </button>
                    </div>

                    <p class="text-[11px] text-gray-400 mt-2 leading-relaxed">
                        Quem tiver o endereço vê seus prazos sem senha. Gerar um novo invalida o
                        anterior — quem já tinha assinado precisa assinar de novo.
                    </p>
                </div>
            </div>

            <p class="text-[11px] text-gray-500 leading-relaxed">
                A data indicada é o <strong>início</strong> do prazo, não o vencimento. Serviço
                auxiliar de acompanhamento: não substitui a consulta ao Diário de Justiça nem ao
                sistema do tribunal, e não constitui aviso oficial de prazo.
            </p>
        </aside>
    </div>
</div>
</div>

{{-- Ilha de dados: `type="application/json"` faz o executor de scripts do SPA pular a tag em vez
     de tentar avaliá-la, e o conteúdo continua no DOM para o calendário ler. --}}
<script type="application/json" id="pz-dados">@json($calendario)</script>

<script>
    // ═══ Calendário do mês, filtro e teclado ═══
    //
    // Montado no cliente porque trocar de mês não pode custar uma ida ao servidor: a janela
    // inteira (14 dias atrás + 90 à frente) já veio nesta requisição. IIFE e listeners presos
    // apenas a elementos DESTA view — listener em `document` duplicaria a cada navegação do SPA.
    (function () {
        const raiz = document.getElementById('pz-calendario');
        const ilha = document.getElementById('pz-dados');
        const lista = document.getElementById('pz-lista');
        const pagina = document.getElementById('pz-pagina');

        if (!raiz || !ilha || !lista || !pagina) return;

        let todos = [];
        try { todos = JSON.parse(ilha.textContent || '[]'); } catch (e) { todos = []; }

        const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
                       'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        const DIAS = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira',
                      'Quinta-feira', 'Sexta-feira', 'Sábado'];

        const grade = document.getElementById('pz-grade');
        const rotuloMes = document.getElementById('pz-mes');
        const btnAnterior = document.getElementById('pz-anterior');
        const btnProximo = document.getElementById('pz-proximo');
        const btnHoje = document.getElementById('pz-hoje-btn');
        const btnIrProximo = document.getElementById('pz-ir-proximo');
        const btnCalendario = document.getElementById('pz-visao-calendario');
        const btnLista = document.getElementById('pz-visao-lista');
        const vazioFiltro = document.getElementById('pz-vazio-filtro');
        const listaVazia = document.getElementById('pz-lista-vazia');
        const campoBusca = document.getElementById('pz-busca');
        const rotuloContagem = document.getElementById('pz-contagem');
        const btnLimpar = document.getElementById('pz-limpar');

        const hojeIso = raiz.dataset.hoje;
        const foco = raiz.dataset.foco || hojeIso;
        // Limites da janela em mês: navegar para fora dela mostraria um grid garantidamente
        // vazio, o que o usuário lê como "não tenho nada" em vez de "não foi buscado".
        const mesMin = raiz.dataset.inicio.slice(0, 7);
        const mesMax = raiz.dataset.fim.slice(0, 7);

        // ── Filtro ────────────────────────────────────────────────────────────────────────────
        //
        // Um estado só para as duas visões: calendário e lista respondendo recortes diferentes
        // seriam duas respostas para a mesma pergunta.
        const estado = { texto: '', tipos: new Set(['prazo', 'audiencia']), soDescobertos: false, faixa: 'tudo' };

        // Busca sem acento nos dois lados: quem digita "audiencia" espera achar "Audiência", e
        // exigir o acento numa caixa de busca é obrigar o usuário a acertar a grafia do dado.
        function normaliza(s) {
            return (s || '').toString().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        }

        const limites = (function () {
            const h = dataDe(hojeIso);
            // Domingo desta semana (a semana do escritório fecha no domingo, como o agrupamento
            // da lista).
            const fimSemana = new Date(h.getTime());
            fimSemana.setDate(fimSemana.getDate() + ((7 - fimSemana.getDay()) % 7));
            const em30 = new Date(h.getTime());
            em30.setDate(em30.getDate() + 30);

            return { semana: isoDia(fimSemana), em30: isoDia(em30) };
        })();

        function passaFaixa(dataIso) {
            if (estado.faixa === 'curso') return dataIso < hojeIso;
            if (estado.faixa === 'semana') return dataIso >= hojeIso && dataIso <= limites.semana;
            if (estado.faixa === '30') return dataIso >= hojeIso && dataIso <= limites.em30;

            return true;
        }

        function passa(i) {
            if (!estado.tipos.has(i.tipo)) return false;
            if (estado.soDescobertos && i.monitorado) return false;
            if (!passaFaixa(i.data)) return false;
            if (estado.texto === '') return true;

            return normaliza([i.parte, i.processo, i.acao, i.classe, i.detalhe].join(' ')).includes(estado.texto);
        }

        function filtrando() {
            return estado.texto !== '' || estado.soDescobertos || estado.faixa !== 'tudo'
                || estado.tipos.size !== 2;
        }

        let porDia = {};
        let visiveis = [];

        function reagrupar() {
            visiveis = todos.filter(passa);
            porDia = {};
            visiveis.forEach(function (i) {
                if (!porDia[i.data]) porDia[i.data] = [];
                porDia[i.data].push(i);
            });
        }

        let selecionado = null;
        let animado = null;
        let cursor = mesDe(foco);

        function mesDe(iso) {
            const p = iso.split('-');
            return new Date(Number(p[0]), Number(p[1]) - 1, 1);
        }

        function dataDe(iso) {
            const p = iso.split('-');
            return new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
        }

        function pad(n) { return String(n).padStart(2, '0'); }
        function isoMes(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1); }
        function isoDia(d) { return isoMes(d) + '-' + pad(d.getDate()); }

        /**
         * Nome da parte encurtado para o chip do grid.
         *
         * A célula do dia tem ~110px: cortar por CSS produzia "Comercial Aurora Di…", que perde
         * a palavra no meio e ainda gasta o espaço com sufixo societário que não distingue
         * ninguém — num acervo de execução fiscal metade das partes termina em LTDA. Tira-se o
         * sufixo primeiro e corta-se no limite da PALAVRA; o nome inteiro continua no `title` e
         * no painel do dia.
         */
        function semSufixo(nome) {
            return (nome || '').replace(/[\s,-]+(ltda|s\/a|s\.a\.?|eireli|epp|me|mei)\.?$/i, '').trim();
        }

        function resumirParte(nome) {
            const limpo = semSufixo(nome);

            if (limpo.length <= 26) return limpo;

            const corte = limpo.slice(0, 26);
            const espaco = corte.lastIndexOf(' ');

            return (espaco > 12 ? corte.slice(0, espaco) : corte) + '…';
        }

        function tag(nome, classe, texto) {
            const e = document.createElement(nome);
            if (classe) e.className = classe;
            if (texto !== undefined && texto !== null) e.textContent = texto;
            return e;
        }

        function celula(dia, mesAtual) {
            const chave = isoDia(dia);
            const doDia = porDia[chave] || [];
            const b = document.createElement('button');

            b.type = 'button';
            b.className = 'pz-dia';
            b.dataset.dia = chave;

            if (dia.getMonth() !== mesAtual) b.classList.add('pz-fora');
            if (((dia.getDay() + 6) % 7) >= 5) b.classList.add('pz-fds');
            if (chave === hojeIso) b.classList.add('pz-hoje');
            if (chave < hojeIso) b.classList.add('pz-passado');
            if (doDia.length) b.classList.add('pz-com');
            if (chave === selecionado) b.classList.add('pz-sel');

            const topo = tag('span', 'pz-topo');
            topo.appendChild(tag('span', 'pz-num', String(dia.getDate())));

            if (doDia.length) {
                topo.appendChild(tag('span', 'pz-cont', String(doDia.length)));
            }

            b.appendChild(topo);

            if (!doDia.length) {
                // Dia vazio não é alvo de clique nem parada de teclado: 30 tabs até o dia que
                // interessa é pior que não navegar por teclado.
                b.tabIndex = -1;
                b.setAttribute('aria-hidden', 'true');
                return b;
            }

            const chips = tag('span', 'pz-chips');

            doDia.slice(0, 3).forEach(function (i) {
                const semDono = i.parte === 'Sem cliente vinculado';
                const c = tag('span', 'pz-chip pz-chip-' + i.tipo
                    + (i.monitorado ? '' : ' pz-descoberto')
                    + (semDono ? ' pz-chip-sem-dono' : '')
                    + (doDia.length <= 2 ? ' pz-chip-duplo' : ''));
                c.style.borderLeftColor = i.cor;
                // Nome da parte e não o número: o advogado reconhece cliente, não CNJ. Sem parte
                // no cadastro, o rótulo curto é melhor que 25 dígitos cortados no meio — o
                // número inteiro está no `title` e no painel do dia.
                // Com espaço para duas linhas o nome vai inteiro (só sem o sufixo societário);
                // o corte duro só entra quando o dia tem três compromissos e sobra uma linha.
                c.textContent = semDono
                    ? 'Sem cliente'
                    : (doDia.length <= 2 ? semSufixo(i.parte) : resumirParte(i.parte));
                c.title = i.acao + ' · ' + i.parte + ' · ' + i.processo;
                chips.appendChild(c);
            });

            if (doDia.length > 3) {
                chips.appendChild(tag('span', 'pz-mais', '+' + (doDia.length - 3) + ' no dia'));
            }

            b.appendChild(chips);

            // No celular a célula não cabe texto: os mesmos compromissos viram pontos coloridos,
            // que é o que sustenta o "bater o olho" numa tela de 360px.
            const pontos = tag('span', 'pz-pontos');
            doDia.slice(0, 4).forEach(function (i) {
                const p = document.createElement('i');
                p.style.backgroundColor = i.cor;
                pontos.appendChild(p);
            });
            b.appendChild(pontos);

            b.setAttribute('aria-expanded', chave === selecionado ? 'true' : 'false');
            b.setAttribute('aria-label', dia.getDate() + ' de ' + MESES[dia.getMonth()] + ': '
                + doDia.length + (doDia.length === 1 ? ' compromisso' : ' compromissos'));

            return b;
        }

        function cartao(i) {
            const c = tag('div', 'pz-cartao');
            c.style.borderLeftColor = i.cor;

            const selos = tag('div', 'pz-selos');
            const tipo = tag('span', 'pz-selo', i.tipo === 'prazo' ? 'Prazo' : 'Audiência');
            tipo.style.backgroundColor = i.cor;
            selos.appendChild(tipo);

            if (i.data < hojeIso) {
                selos.appendChild(tag('span', 'pz-selo pz-selo-cinza', 'Em curso'));
            }

            @if($descobertos > 0)
                // Emitido só quando HÁ processo descoberto na agenda — sem lacuna não há selo a
                // desenhar, e um rótulo de falta no código de uma tela sem falta é o tipo de
                // sobra que reaparece na tela um dia.
                if (!i.monitorado) {
                    const selo = tag('span', 'pz-selo pz-selo-vazado', 'Sem monitoramento');
                    selo.style.color = '{{ $alerta }}';
                    selo.title = 'O tribunal não é reconsultado neste processo — movimentação e prazo novos não chegam.';
                    selos.appendChild(selo);
                }
            @endif

            c.appendChild(selos);

            const semDono = i.parte === 'Sem cliente vinculado';
            const parte = tag('a', 'pz-parte' + (semDono ? ' pz-sem-dono' : ''), i.parte);
            parte.href = i.url;
            parte.setAttribute('data-link', '');
            c.appendChild(parte);

            c.appendChild(tag('p', 'pz-acao', i.acao));

            // Número + cópia: é o dado que sai daqui para o sistema do tribunal.
            const linhaNumero = tag('p', 'pz-numero-linha');
            linhaNumero.appendChild(tag('span', 'pz-numero', i.processo));
            const copiar = tag('button', 'pz-copiar');
            copiar.type = 'button';
            copiar.dataset.copiar = i.processo;
            copiar.title = 'Copiar número';
            copiar.setAttribute('aria-label', 'Copiar número do processo');
            copiar.innerHTML = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
                + ' stroke-width="2.2" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/>'
                + '<path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/></svg>';
            linhaNumero.appendChild(copiar);
            c.appendChild(linhaNumero);

            const meta = [i.detalhe, i.classe];
            if (!i.monitorado) meta.push('lido em ' + (i.lido_em || 'data desconhecida'));

            const texto = meta.filter(Boolean).join(' · ');
            if (texto) c.appendChild(tag('p', 'pz-meta', texto));

            const abrir = tag('a', 'pz-abrir', 'Abrir processo ›');
            abrir.href = i.url;
            abrir.setAttribute('data-link', '');
            c.appendChild(abrir);

            return c;
        }

        function painel(chave) {
            const div = tag('div', 'pz-detalhe' + (chave === animado ? '' : ' pz-anima'));
            animado = chave;
            const dia = dataDe(chave);
            const doDia = porDia[chave] || [];

            const cab = tag('div', 'pz-detalhe-cab');
            cab.appendChild(tag('span', 'pz-detalhe-dia',
                DIAS[dia.getDay()] + ', ' + dia.getDate() + ' de ' + MESES[dia.getMonth()].toLowerCase()
                + ' · ' + doDia.length + (doDia.length === 1 ? ' compromisso' : ' compromissos')));

            const fechar = tag('button', 'pz-fechar', 'Fechar');
            fechar.type = 'button';
            fechar.addEventListener('click', function () {
                selecionado = null;
                desenhar();
            });
            cab.appendChild(fechar);
            div.appendChild(cab);

            const cartoes = tag('div', 'pz-cartoes');
            doDia.forEach(function (i) { cartoes.appendChild(cartao(i)); });
            div.appendChild(cartoes);

            return div;
        }

        function desenhar(focar) {
            const ano = cursor.getFullYear();
            const mes = cursor.getMonth();

            grade.textContent = '';
            rotuloMes.textContent = MESES[mes] + ' ' + ano;

            const primeiro = new Date(ano, mes, 1);
            const ultimo = new Date(ano, mes + 1, 0);
            // Semana começa na segunda — é como o escritório lê a pauta, e é o mesmo corte do
            // agrupamento da lista.
            const dia = new Date(ano, mes, 1 - ((primeiro.getDay() + 6) % 7));

            while (true) {
                const semana = tag('div', 'pz-semana');
                let abrirNaSemana = null;

                for (let i = 0; i < 7; i++) {
                    const chave = isoDia(dia);
                    if (chave === selecionado && porDia[chave]) abrirNaSemana = chave;
                    semana.appendChild(celula(new Date(dia.getTime()), mes));
                    dia.setDate(dia.getDate() + 1);
                }

                // O painel entra como filho da PRÓPRIA semana, ocupando as 7 colunas: assim ele
                // abre logo abaixo do dia clicado, e não no fim do mês.
                if (abrirNaSemana) semana.appendChild(painel(abrirNaSemana));

                grade.appendChild(semana);

                if (dia > ultimo) break;
            }

            btnAnterior.disabled = isoMes(cursor) <= mesMin;
            btnProximo.disabled = isoMes(cursor) >= mesMax;

            // O grid do mês nunca some (é ele que dá a noção de "não tem nada neste mês"); o
            // aviso só entra quando o filtro zerou a agenda INTEIRA.
            vazioFiltro.classList.toggle('hidden', visiveis.length > 0);

            atualizarIrProximo();

            if (focar && selecionado) {
                const alvo = grade.querySelector('[data-dia="' + selecionado + '"]');
                if (alvo) alvo.focus({ preventScroll: true });
            }
        }

        /** Primeiro compromisso visível a partir de hoje — ou, se não há nada à frente, o último. */
        function proximoVisivel() {
            const futuro = visiveis.find(function (i) { return i.data >= hojeIso; });

            return futuro || visiveis[visiveis.length - 1] || null;
        }

        function atualizarIrProximo() {
            const alvo = proximoVisivel();

            if (!alvo || alvo.data.slice(0, 7) === isoMes(cursor)) {
                btnIrProximo.hidden = true;
                return;
            }

            const d = dataDe(alvo.data);
            btnIrProximo.hidden = false;
            btnIrProximo.textContent = (alvo.data >= hojeIso ? 'Ir para o próximo · ' : 'Ir para o último · ')
                + d.getDate() + ' de ' + MESES[d.getMonth()].toLowerCase();
            btnIrProximo.dataset.dia = alvo.data;
        }

        function irPara(chaveDia, focar) {
            if (!chaveDia) return;

            cursor = mesDe(chaveDia);
            selecionado = porDia[chaveDia] ? chaveDia : null;
            desenhar(focar);
        }

        grade.addEventListener('click', function (e) {
            const botao = e.target.closest('.pz-dia');
            if (!botao) return;

            const chave = botao.dataset.dia;
            if (!porDia[chave]) return;

            selecionado = selecionado === chave ? null : chave;
            desenhar(true);
        });

        // Teclado no grid: setas andam de dia, e a navegação salta o mês quando passa da borda —
        // parar no dia 1 obrigaria a tirar a mão do teclado para clicar no chevron.
        grade.addEventListener('keydown', function (e) {
            const botao = e.target.closest('.pz-dia');
            if (!botao) return;

            const passos = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };

            if (e.key === 'Escape') {
                if (selecionado) { selecionado = null; desenhar(true); e.preventDefault(); }
                return;
            }

            if (!(e.key in passos)) return;

            e.preventDefault();

            const d = dataDe(botao.dataset.dia);
            d.setDate(d.getDate() + passos[e.key]);

            const chave = isoDia(d);
            if (chave < raiz.dataset.inicio || chave > raiz.dataset.fim) return;

            if (isoMes(d) !== isoMes(cursor)) {
                cursor = mesDe(chave);
                desenhar();
            }

            const alvo = grade.querySelector('[data-dia="' + chave + '"]');
            if (alvo) {
                // Dia vazio não é parada de tabulação, mas continua sendo parada de SETA: pular
                // os vazios faria a navegação teleportar sem o usuário entender para onde.
                alvo.focus({ preventScroll: true });
            }
        });

        function andar(passo) {
            cursor = new Date(cursor.getFullYear(), cursor.getMonth() + passo, 1);
            desenhar();
        }

        btnAnterior.addEventListener('click', function () { andar(-1); });
        btnProximo.addEventListener('click', function () { andar(1); });

        btnHoje.addEventListener('click', function () {
            cursor = mesDe(hojeIso);
            selecionado = porDia[hojeIso] ? hojeIso : null;
            desenhar();
        });

        btnIrProximo.addEventListener('click', function () { irPara(btnIrProximo.dataset.dia, true); });

        // ── Recorte aplicado à lista server-side ──────────────────────────────────────────────
        //
        // A lista já veio renderizada; filtrar é esconder linha, e o grupo (semana ou "em curso")
        // some junto quando fica sem nenhuma — cabeçalho de semana vazio é ruído que o usuário lê
        // como erro.
        const linhas = Array.from(lista.querySelectorAll('[data-pz-item]'));
        const grupos = Array.from(lista.querySelectorAll('[data-pz-grupo]'));

        function aplicarNaLista() {
            linhas.forEach(function (li) {
                const ok = estado.tipos.has(li.dataset.tipo)
                    && (!estado.soDescobertos || li.dataset.monitorado === '0')
                    && passaFaixa(li.dataset.data)
                    && (estado.texto === '' || normaliza(li.dataset.busca).includes(estado.texto));

                li.hidden = !ok;
            });

            grupos.forEach(function (g) {
                const vivas = g.querySelectorAll('[data-pz-item]:not([hidden])').length;
                g.hidden = vivas === 0;

                const contador = g.querySelector('[data-pz-contagem-grupo]');
                if (contador) contador.textContent = String(vivas);
            });

            listaVazia.classList.toggle('hidden', !(filtrando() && visiveis.length === 0));
        }

        function aplicar(opcoes) {
            reagrupar();

            if (selecionado && !porDia[selecionado]) selecionado = null;

            // Filtrar e continuar olhando um mês vazio esconde o resultado da própria busca: o
            // calendário salta para onde o recorte tem conteúdo e já abre o primeiro dia dele —
            // buscar um cliente e receber de volta um grid com dois quadradinhos marcados obriga
            // a caçar no mês o que a busca acabou de encontrar.
            if ((opcoes && opcoes.saltar) && visiveis.length) {
                const alvo = proximoVisivel();

                if (alvo) {
                    if (alvo.data.slice(0, 7) !== isoMes(cursor)) cursor = mesDe(alvo.data);
                    if (!selecionado && filtrando()) selecionado = alvo.data;
                }
            }

            aplicarNaLista();
            desenhar();

            const n = visiveis.length;
            rotuloContagem.textContent = filtrando()
                ? n + ' de ' + todos.length + (todos.length === 1 ? ' compromisso' : ' compromissos')
                : '';
            btnLimpar.hidden = !filtrando();
        }

        let debounce = null;
        campoBusca.addEventListener('input', function () {
            clearTimeout(debounce);
            debounce = setTimeout(function () {
                estado.texto = normaliza(campoBusca.value.trim());
                aplicar({ saltar: true });
            }, 140);
        });

        // ── Chips de tipo ─────────────────────────────────────────────────────────────────────
        //
        // Clicar num tipo com os dois ligados ISOLA aquele tipo — é o que o usuário quer dizer
        // ("só audiências") e custa um clique em vez de dois. Clicar no que já está isolado volta
        // aos dois. Assim nunca se chega, por acidente, no estado que não mostra nada.
        const chipsTipo = Array.from(pagina.querySelectorAll('.pz-filtro[data-tipo]'));

        chipsTipo.forEach(function (chip) {
            chip.addEventListener('click', function () {
                const tipo = chip.dataset.tipo;

                if (estado.tipos.size === 2) {
                    estado.tipos = new Set([tipo]);
                } else if (estado.tipos.has(tipo)) {
                    estado.tipos = new Set(['prazo', 'audiencia']);
                } else {
                    estado.tipos.add(tipo);
                }

                chipsTipo.forEach(function (c) {
                    c.setAttribute('aria-pressed', estado.tipos.has(c.dataset.tipo) ? 'true' : 'false');
                    c.classList.toggle('pz-filtro-ativo', estado.tipos.size === 1 && estado.tipos.has(c.dataset.tipo));
                });

                aplicar({ saltar: true });
            });
        });

        const chipDescoberto = document.getElementById('pz-filtro-descoberto');

        function alternarDescobertos(ligar) {
            if (!chipDescoberto) return;

            estado.soDescobertos = ligar === undefined ? !estado.soDescobertos : ligar;
            chipDescoberto.setAttribute('aria-pressed', estado.soDescobertos ? 'true' : 'false');
            chipDescoberto.classList.toggle('pz-filtro-ativo', estado.soDescobertos);
            aplicar({ saltar: true });
        }

        if (chipDescoberto) {
            // `aria-pressed=false` deixaria o chip apagado (a regra de opacidade vale para os dois
            // chips de tipo); aqui "desligado" é o estado normal, então ele nasce sem a marca.
            chipDescoberto.setAttribute('aria-pressed', 'false');
            chipDescoberto.style.opacity = '1';
            chipDescoberto.addEventListener('click', function () { alternarDescobertos(); });
        }

        const verDescobertos = document.getElementById('pz-ver-descobertos');
        if (verDescobertos) {
            verDescobertos.addEventListener('click', function () {
                alternarDescobertos(true);
                document.getElementById('pz-barra')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }

        // ── Tiles de período ──────────────────────────────────────────────────────────────────
        const tiles = Array.from(pagina.querySelectorAll('.pz-tile[data-faixa]'));

        tiles.forEach(function (tile) {
            tile.addEventListener('click', function () {
                estado.faixa = estado.faixa === tile.dataset.faixa ? 'tudo' : tile.dataset.faixa;

                tiles.forEach(function (t) {
                    t.setAttribute('aria-pressed', estado.faixa === t.dataset.faixa ? 'true' : 'false');
                });

                aplicar({ saltar: true });
            });
        });

        const tileProximo = document.getElementById('pz-tile-proximo');
        if (tileProximo) {
            // O tile do próximo compromisso não filtra: ele LEVA até ele. Filtrar por "próximo"
            // esconderia justamente o resto da semana que o advogado precisa ver junto.
            tileProximo.addEventListener('click', function () {
                visao('calendario');
                irPara(proximoVisivel()?.data, true);
                raiz.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        }

        function limpar() {
            estado.texto = '';
            estado.tipos = new Set(['prazo', 'audiencia']);
            estado.soDescobertos = false;
            estado.faixa = 'tudo';

            campoBusca.value = '';
            chipsTipo.forEach(function (c) {
                c.setAttribute('aria-pressed', 'true');
                c.classList.remove('pz-filtro-ativo');
            });
            if (chipDescoberto) {
                chipDescoberto.setAttribute('aria-pressed', 'false');
                chipDescoberto.classList.remove('pz-filtro-ativo');
            }
            tiles.forEach(function (t) { t.setAttribute('aria-pressed', 'false'); });

            aplicar({ saltar: true });
        }

        btnLimpar.addEventListener('click', limpar);
        pagina.querySelectorAll('.pz-limpar-atalho').forEach(function (b) {
            b.addEventListener('click', limpar);
        });

        // ── Copiar número do processo ─────────────────────────────────────────────────────────
        //
        // Delegação na página inteira: o botão existe tanto na lista server-side quanto nos
        // cartões que o calendário desenha depois, e prender listener em cada um vazaria a cada
        // redesenho do mês.
        pagina.addEventListener('click', function (e) {
            const botao = e.target.closest('[data-copiar]');
            if (!botao) return;

            e.preventDefault();
            copiarTexto(botao.dataset.copiar).then(function (ok) {
                if (!ok) return;

                botao.classList.add('pz-copiado');
                const antes = botao.getAttribute('title');
                botao.setAttribute('title', 'Copiado');
                setTimeout(function () {
                    botao.classList.remove('pz-copiado');
                    botao.setAttribute('title', antes || 'Copiar número');
                }, 1400);
            });
        });

        // `Esc` dentro da busca limpa o texto sem tirar a mão dali.
        pagina.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && e.target === campoBusca && campoBusca.value !== '') {
                campoBusca.value = '';
                estado.texto = '';
                aplicar();
            }
        });

        // `/` cai na busca — gesto que o usuário já traz de outras ferramentas. Precisa morar no
        // `document` (com nada focado, o evento nasce no `body` e nunca passa por esta página),
        // e por isso vem com flag global: sem ela o SPA empilha um listener por navegação. O
        // campo é buscado na hora do evento, não capturado — a tela de agora pode não ser esta.
        if (!window.__pzAtalhoBusca) {
            window.__pzAtalhoBusca = true;

            document.addEventListener('keydown', function (e) {
                if (e.key !== '/' || e.target !== document.body) return;

                const campo = document.getElementById('pz-busca');
                if (!campo) return;

                e.preventDefault();
                campo.focus();
            });
        }

        document.getElementById('pz-imprimir')?.addEventListener('click', function () {
            // O passado é retrátil na tela, mas no papel a pauta precisa sair inteira: uma seção
            // fechada imprimiria em branco e o advogado só descobriria na mesa da audiência.
            document.getElementById('pz-em-curso')?.setAttribute('open', '');
            window.print();
        });

        const PZ_VISAO_CHAVE = 'od_prazos_visao';
        const PZ_VISAO_CHAVE_LEGADA = 'fd_prazos_visao';

        function visao(escolha) {
            const ehCalendario = escolha !== 'lista';

            raiz.classList.toggle('hidden', !ehCalendario);
            lista.classList.toggle('hidden', ehCalendario);
            btnCalendario.setAttribute('aria-pressed', ehCalendario ? 'true' : 'false');
            btnLista.setAttribute('aria-pressed', ehCalendario ? 'false' : 'true');
            // Mesmo par da ação principal da faixa (`--ui-faixa-acao-*`): `--ui-surface` deixava o botão
            // ATIVO escuro dentro da faixa no modo escuro, invertendo a leitura da seleção.
            btnCalendario.style.backgroundColor = ehCalendario ? 'var(--ui-faixa-acao-bg)' : '';
            btnCalendario.style.color = ehCalendario ? 'var(--ui-faixa-acao-texto)' : '';
            btnLista.style.backgroundColor = ehCalendario ? '' : 'var(--ui-faixa-acao-bg)';
            btnLista.style.color = ehCalendario ? '' : 'var(--ui-faixa-acao-texto)';

            try { localStorage.setItem(PZ_VISAO_CHAVE, ehCalendario ? 'calendario' : 'lista'); } catch (e) {}
        }

        btnCalendario.addEventListener('click', function () { visao('calendario'); });
        btnLista.addEventListener('click', function () { visao('lista'); });

        // `reagrupar()` antes da seleção inicial: `porDia` só existe depois dele, e escolher o dia
        // em foco antes deixaria a tela abrir com o painel fechado.
        reagrupar();
        selecionado = porDia[foco] ? foco : null;
        aplicar();

        // Agenda vazia fica na lista: o grid de um mês sem nada não diz por que está vazio, e é
        // a lista que carrega a explicação (de onde os prazos vêm e por que ainda não chegaram).
        if (!todos.length) {
            document.getElementById('pz-visao')?.classList.add('hidden');
            document.getElementById('pz-barra')?.classList.add('hidden');
            visao('lista');

            return;
        }

        // No celular o grid de 7 colunas cabe em 45px por dia — texto nenhum sobrevive ali. Sem
        // preferência gravada, quem abre no telefone começa na lista, que é legível de primeira.
        let preferida = null;
        try {
            // Chave migrada na troca de marca (prefixo `fd_` da anterior). Lê a antiga uma vez
            // para quem já tinha preferência gravada e a apaga — sem isso a escolha some sozinha.
            preferida = localStorage.getItem(PZ_VISAO_CHAVE);
            if (!preferida) {
                preferida = localStorage.getItem(PZ_VISAO_CHAVE_LEGADA);
                if (preferida) { localStorage.setItem(PZ_VISAO_CHAVE, preferida); }
            }
            localStorage.removeItem(PZ_VISAO_CHAVE_LEGADA);
        } catch (e) {}
        visao(preferida || (window.innerWidth < 640 ? 'lista' : 'calendario'));
    })();

    /** Cópia com fallback: `navigator.clipboard` não existe fora de contexto seguro. */
    async function copiarTexto(texto) {
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(texto);
                return true;
            }

            const campo = document.createElement('textarea');
            campo.value = texto;
            campo.setAttribute('readonly', '');
            campo.style.position = 'fixed';
            campo.style.opacity = '0';
            document.body.appendChild(campo);
            campo.select();
            const ok = document.execCommand('copy');
            document.body.removeChild(campo);

            return ok;
        } catch (e) {
            return false;
        }
    }

    /**
     * Liga os botões de assinatura ao endereço atual do feed.
     *
     * O Google abre a tela de "assinar por URL" já preenchida; o `webcal://` é o protocolo que
     * Outlook e Apple Calendário registram no sistema — os dois esconderiam a mesma ação atrás de
     * três menus, que é onde a feature morria.
     */
    window.agendaLigarBotoes = function (url) {
        const semEsquema = url.replace(/^https?:\/\//, '');
        const google = document.getElementById('agenda-google');
        const outlook = document.getElementById('agenda-outlook');

        if (google) google.href = 'https://calendar.google.com/calendar/r?cid=' + encodeURIComponent('webcal://' + semEsquema);
        if (outlook) outlook.href = 'webcal://' + semEsquema;
    };

    window.agendaCopiarUrl = async function (botao) {
        const campo = document.getElementById('agenda-feed-url');
        if (!campo || !campo.value) return;

        const ok = await copiarTexto(campo.value);
        const antes = botao.textContent;

        botao.textContent = ok ? 'Copiado' : 'Copie à mão';
        setTimeout(function () { botao.textContent = antes; }, 1600);
    };

    window.agendaGerarToken = async function (botao) {
        // Gerar de novo invalida a assinatura anterior — confirmação explícita, porque o efeito
        // acontece em aparelho que o usuário não está olhando.
        if (botao.textContent.trim().startsWith('Gerar novo')
            && !confirm('Gerar um novo endereço invalida o atual. Quem já assinou precisará assinar de novo. Continuar?')) {
            return;
        }

        botao.disabled = true;

        try {
            const r = await fetch('{{ route('app.prazos.token') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
            });

            if (!r.ok) throw new Error('falha');

            const dados = await r.json();
            document.getElementById('agenda-feed-url').value = dados.url;
            document.getElementById('agenda-feed-data').textContent = 'Gerado em ' + dados.gerado_em;
            document.getElementById('agenda-feed').classList.remove('hidden');
            document.getElementById('agenda-revogar').classList.remove('hidden');
            window.agendaLigarBotoes(dados.url);
            botao.textContent = 'Gerar novo endereço';
        } catch (e) {
            alert('Não foi possível gerar o endereço. Tente novamente.');
        } finally {
            botao.disabled = false;
        }
    };

    window.agendaRevogarToken = async function (botao) {
        if (!confirm('Revogar o endereço? Os prazos somem do calendário de quem o tiver assinado.')) {
            return;
        }

        botao.disabled = true;

        try {
            const r = await fetch('{{ route('app.prazos.token.revogar') }}', {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
            });

            if (!r.ok) throw new Error('falha');

            document.getElementById('agenda-feed').classList.add('hidden');
            document.getElementById('agenda-feed-url').value = '';
            botao.classList.add('hidden');
            document.querySelector('[onclick="agendaGerarToken(this)"]').textContent = 'Gerar endereço';
        } catch (e) {
            alert('Não foi possível revogar. Tente novamente.');
        } finally {
            botao.disabled = false;
        }
    };

    // Endereço já emitido: os botões de assinatura precisam nascer ligados, não só depois de
    // gerar um novo.
    (function () {
        const campo = document.getElementById('agenda-feed-url');
        if (campo && campo.value) window.agendaLigarBotoes(campo.value);
    })();
</script>

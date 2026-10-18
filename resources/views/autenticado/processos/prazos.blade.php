<x-abas-produto familia="processos" atual="prazos" />
@php
    // Agenda local: a mesma janela e o mesmo recorte alimentam lista e calendário.
    $semanas = $semanas ?? [];
    $emCurso = $emCurso ?? collect();
    $calendario = $calendario ?? [];
    $janela = $janela ?? ['hoje' => now()->toDateString(), 'inicio' => now()->toDateString(), 'fim' => now()->toDateString(), 'foco' => null];
    $total = $total ?? 0;
    $descobertos = $descobertos ?? 0;
    $feedUrl = $feedUrl ?? null;
    $feedGeradoEm = $feedGeradoEm ?? null;
    // Publicar a agenda num calendário externo é entitlement de tier (`agenda_ics`). A tela de
    // prazos continua livre — o que o plano libera é a saída, não a informação.
    $feedLiberado = $feedLiberado ?? true;
    $hoje = now()->startOfDay();

    $dias = collect($semanas)->flatMap(fn ($s) => $s['itens'])
        ->groupBy(fn ($i) => $i['data']->toDateString());
    $diasAnteriores = $emCurso->groupBy(fn ($i) => $i['data']->toDateString());
@endphp

{{-- CSS próprio e não utilitários novos do Tailwind: classe inédita numa blade não sai no CSS
     servido até rodar `npm run build`, e o calendário quebraria em silêncio no deploy. Tudo
     prefixado `pz-` para não vazar para o resto da área autenticada. --}}
<style>
    .pz-nav:disabled { opacity: .3; cursor: default; }
    .pz-grade { border-top: 1px solid var(--ui-border-soft); border-left: 1px solid var(--ui-border-soft); }
    .pz-cabecalho, .pz-semana { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); }
    .pz-cabecalho span {
        font-size: 14px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase;
        color: var(--ui-text-muted); text-align: center; padding: 6px 0; background: var(--ui-surface-muted);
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
        font-size: 14px; font-weight: 700; color: var(--ui-text-muted); line-height: 1;
        min-width: 21px; height: 21px; display: inline-flex; align-items: center; justify-content: center;
        border-radius: 999px;
    }
    .pz-com .pz-num { color: var(--ui-text); }
    .pz-hoje .pz-num { background: var(--ui-action); color: #fff; }
    .pz-cont {
        font-size: 14px; font-weight: 700; color: var(--ui-text-soft); background: var(--ui-surface-strong);
        border-radius: 999px; padding: 1px 5px; line-height: 1.4;
    }

    .pz-chips { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
    .pz-chip {
        display: block; font-size: 14px; line-height: 1.35; color: var(--ui-text-soft); background: var(--ui-surface-muted);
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
    .pz-mais { font-size: 14px; font-weight: 600; color: var(--ui-text-soft); padding-left: 3px; text-decoration: underline; }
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
    .pz-detalhe-dia { font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: var(--ui-text-soft); }
    .pz-fechar {
        font-size: 14px; font-weight: 600; color: var(--ui-text-soft); padding: 3px 8px; border-radius: 3px;
        border: 1px solid var(--ui-border); background: var(--ui-surface);
    }
    .pz-fechar:hover { background: var(--ui-surface-strong); color: var(--ui-text); }
    .pz-cartoes { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 8px; padding: 10px 12px; }
    .pz-cartao { background: var(--ui-surface); border: 1px solid var(--ui-border-soft); border-radius: 4px; padding: 8px 10px; border-left-width: 3px; }
    .pz-selos { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; margin-bottom: 4px; }
    .pz-selo { font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #fff; padding: 1px 6px; border-radius: 3px; }
    .pz-selo-cinza { background: var(--ui-surface-strong); color: var(--ui-text-soft); }
    .pz-selo-vazado { background: var(--ui-surface); border: 1px solid currentColor; }
    .pz-parte { display: block; font-size: 14px; font-weight: 600; color: var(--ui-text); line-height: 1.3; }
    .pz-parte:hover { text-decoration: underline; }
    .pz-parte.pz-sem-dono { color: var(--ui-text-faint); font-style: italic; font-weight: 400; }
    .pz-acao { font-size: 14px; color: var(--ui-text-soft); margin-top: 2px; line-height: 1.3; }
    .pz-numero-linha { display: flex; align-items: center; gap: 6px; margin-top: 2px; }
    .pz-numero { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 14px; color: var(--ui-text-muted); white-space: nowrap; overflow-x: auto; }
    .pz-meta { font-size: 14px; color: var(--ui-text-muted); margin-top: 2px; line-height: 1.35; }
    .pz-abrir { display: inline-block; font-size: 14px; font-weight: 600; color: var(--ui-action); margin-top: 5px; }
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

    [data-pz-item][hidden], [data-pz-grupo][hidden] { display: none !important; }
    .pz-fechar, .pz-mais, .pz-nav, .pz-copiar { cursor: pointer; }

    @media (max-width: 767px) {
        .pz-dia { min-height: 58px; padding: 4px 3px; gap: 3px; }
        .pz-chips, .pz-mais { display: none; }
        .pz-pontos { display: flex; justify-content: center; }
        .pz-topo { justify-content: center; gap: 3px; }
        .pz-cont { font-size: 14px; padding: 0 4px; }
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
             regra, Eventos anteriores sairia como um título solto e o advogado só descobriria o buraco
             com o papel na mão. --}}
        #pz-lista details > *:not(summary) { display: block !important; }
        li[data-pz-item] { break-inside: avoid; page-break-inside: avoid; }
        .pz-copiar { display: none !important; }
        a[data-link] { text-decoration: none; color: #111827 !important; }
    }
</style>

<div class="min-h-screen bg-gray-100" id="pz-pagina" data-spa-init="initPrazos">
<div class="pz-conteudo">
    <div class="pz-layout" id="pz-layout">
        <section class="pz-agenda" id="pz-agenda" aria-label="Compromissos">

    <header id="pz-cabecalho" class="pz-header pz-nao-imprime">
        <h1>Agenda de prazos</h1>
        <button type="button" id="pz-conectar" class="pz-botao pz-botao-conectar" aria-haspopup="dialog">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
            Conectar calendário
        </button>
    </header>

    <div class="pz-abas-container pz-nao-imprime">
    <nav id="pz-abas" class="pz-abas" aria-label="Filtrar compromissos">
        <button type="button" id="pz-todos" aria-pressed="true">Todos</button>
        <button type="button" class="pz-filtro" data-tipo="prazo" aria-pressed="false">Inícios de prazo</button>
        <button type="button" class="pz-filtro" data-tipo="audiencia" aria-pressed="false">Audiências</button>
        <button type="button" id="pz-anteriores" aria-pressed="false">Eventos anteriores</button>
    </nav>
    <button type="button" id="pz-abas-voltar" class="pz-abas-avancar pz-abas-voltar" aria-label="Mostrar filtros anteriores" aria-controls="pz-abas" hidden>‹</button>
    <button type="button" id="pz-abas-avancar" class="pz-abas-avancar" aria-label="Mostrar mais filtros, incluindo Eventos anteriores" aria-controls="pz-abas" hidden>›</button>
    </div>
    <span id="pz-copia-retorno" class="sr-only" role="status"></span>

    <div id="pz-barra" class="pz-barra pz-nao-imprime">
        <div class="pz-periodo">
            <button type="button" id="pz-anterior" class="pz-botao pz-nav" aria-label="Mês anterior">‹</button>
            <span id="pz-mes" aria-live="polite"></span>
            <button type="button" id="pz-proximo" class="pz-botao pz-nav" aria-label="Próximo mês">›</button>
        </div>
        <div class="pz-busca-campo">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
            <label for="pz-busca" class="sr-only">Buscar cliente ou processo</label>
            <input type="search" id="pz-busca" autocomplete="off" placeholder="Buscar cliente ou processo">
        </div>
        <div id="pz-visao" class="pz-visao" role="group" aria-label="Visão da agenda">
            <button type="button" id="pz-visao-lista" aria-pressed="true">Lista</button>
            <button type="button" id="pz-visao-calendario" aria-pressed="false">Calendário</button>
        </div>
        <details id="pz-acoes-secundarias" class="pz-acoes-secundarias">
            <summary class="pz-botao" aria-label="Mais ações da agenda">•••</summary>
            <div class="pz-acoes-menu"><button type="button" id="pz-imprimir" class="pz-botao" title="Imprimir a pauta">Imprimir</button></div>
        </details>
    </div>
    <div class="pz-auxiliar pz-nao-imprime">
        <span>Dados de {{ \Illuminate\Support\Carbon::parse($janela['inicio'])->format('d/m/Y') }} a {{ \Illuminate\Support\Carbon::parse($janela['fim'])->format('d/m/Y') }}.</span>
        <button type="button" id="pz-hoje-btn" class="pz-link">Hoje</button>
        <button type="button" id="pz-ir-proximo" class="pz-link" hidden></button>
        @if($descobertos > 0)
            <button type="button" id="pz-filtro-descoberto" class="pz-link" aria-pressed="false">Sem monitoramento</button>
        @endif
        <span id="pz-contagem" role="status"></span>
        <button type="button" id="pz-limpar" class="pz-link" hidden>Limpar filtros</button>
    </div>

            {{-- ═══ Calendário ═══
                 Começa oculto e o script revela: sem JS a lista server-side continua sendo a
                 tela, em vez de um buraco. --}}
            <div id="pz-calendario" class="hidden bg-white rounded border border-gray-300 overflow-hidden"
                 data-hoje="{{ $janela['hoje'] }}"
                 data-inicio="{{ $janela['inicio'] }}"
                 data-fim="{{ $janela['fim'] }}"
                 data-foco="{{ $janela['foco'] }}">
                <div class="pz-cabecalho">
                    <span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span><span>Dom</span>
                </div>
                <div class="pz-grade" id="pz-grade"></div>
                {{-- Filtro que zera o mês precisa dizer que zerou POR CAUSA DO FILTRO: grid vazio
                     sem explicação lê como "não tenho nada". --}}
                <div id="pz-vazio-filtro" class="hidden px-4 py-6 text-center border-t border-gray-200">
                    <p class="text-sm text-gray-500">Nenhum compromisso corresponde ao filtro.</p>
                    <button type="button" class="pz-limpar-atalho text-sm font-semibold underline mt-1" style="color: var(--ui-action)">
                        Limpar filtros
                    </button>
                </div>
            </div>

            <div id="pz-lista">
                @foreach($dias as $data => $itens)
                    <section class="pz-grupo" data-pz-grupo>
                        <h2>{{ $data === $janela['hoje'] ? 'Hoje · ' : ($data === $hoje->copy()->addDay()->toDateString() ? 'Amanhã · ' : '') }}{{ $itens->first()['data']->locale('pt_BR')->isoFormat('D [de] MMMM') }}</h2>
                        <ul class="pz-linhas">
                            @foreach($itens as $item)
                                @include('autenticado.processos._prazo-linha', ['item' => $item])
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                @if($emCurso->isNotEmpty())
                    <details id="pz-em-curso" class="pz-anteriores" data-pz-grupo>
                        <summary>Eventos anteriores <span>· {{ $emCurso->count() }}</span></summary>
                        <p class="pz-nota">Datas anteriores dentro da janela disponível. O início não informa o vencimento ou a conclusão.</p>
                        @foreach($diasAnteriores as $data => $itens)
                            <section class="pz-grupo" data-pz-grupo>
                                <h2>{{ $itens->first()['data']->locale('pt_BR')->isoFormat('D [de] MMMM') }}</h2>
                                <ul class="pz-linhas">
                                    @foreach($itens as $item)
                                        @include('autenticado.processos._prazo-linha', ['item' => $item])
                                    @endforeach
                                </ul>
                            </section>
                        @endforeach
                    </details>
                @endif
                @if($total === 0)
                    <div class="pz-vazio">
                        <h2>Nenhum compromisso nesta janela</h2>
                        <p>Inícios de prazo e audiências aparecem conforme as informações dos processos chegam ao acervo.</p>
                        <a href="{{ route('app.processos.acervo') }}" data-link class="pz-link">Ver acervo</a>
                    </div>
                @endif
                {{-- Estado vazio DO FILTRO, separado do estado vazio da agenda: "não tenho nada" e
                     "escondi tudo" pedem ações opostas. --}}
                <div id="pz-lista-vazia" class="hidden bg-white rounded border border-gray-300 px-4 py-10 text-center">
                    <p class="text-sm text-gray-500">Nenhum compromisso corresponde ao filtro.</p>
                    <button type="button" class="pz-limpar-atalho text-sm font-semibold underline mt-1" style="color: var(--ui-action)">
                        Limpar filtros
                    </button>
                </div>
            </div>
            <p class="pz-nota pz-ressalva">A data indicada é o <strong>início</strong> do prazo, não o vencimento. Serviço auxiliar de acompanhamento: não substitui a consulta ao Diário de Justiça nem ao sistema do tribunal, e não constitui aviso oficial de prazo.</p>
            @if($descobertos > 0)
                <p class="pz-nota">{{ $descobertos === 1 ? '1 processo desta agenda não está sendo monitorado.' : $descobertos.' processos desta agenda não estão sendo monitorados.' }} Os dados são da última leitura; novas movimentações e avisos de véspera dependem do monitoramento.</p>
            @endif
        </section>
        @include('autenticado.processos._prazos-paineis')
    </div>
</div>
</div>
<link rel="stylesheet" href="{{ asset('css/prazos.css') }}?v={{ filemtime(public_path('css/prazos.css')) }}">
<script src="{{ asset('js/prazos-paineis.js') }}?v={{ filemtime(public_path('js/prazos-paineis.js')) }}"></script>

{{-- Ilha de dados: `type="application/json"` faz o executor de scripts do SPA pular a tag em vez
     de tentar avaliá-la, e o conteúdo continua no DOM para o calendário ler. --}}
<script type="application/json" id="pz-dados">@json($calendario)</script>

<script src="{{ asset('js/prazos.js') }}?v={{ filemtime(public_path('js/prazos.js')) }}" data-spa-init="initPrazos"></script>

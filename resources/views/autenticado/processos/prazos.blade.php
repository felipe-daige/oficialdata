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

<div class="min-h-screen bg-gray-100" id="pz-pagina">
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

    <nav class="pz-abas pz-nao-imprime" aria-label="Filtrar compromissos">
        <button type="button" id="pz-todos" aria-pressed="true">Todos</button>
        <button type="button" class="pz-filtro" data-tipo="prazo" aria-pressed="false">Inícios de prazo</button>
        <button type="button" class="pz-filtro" data-tipo="audiencia" aria-pressed="false">Audiências</button>
        <button type="button" id="pz-anteriores" aria-pressed="false">Eventos anteriores</button>
    </nav>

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
        <button type="button" id="pz-imprimir" class="pz-botao" title="Imprimir a pauta">Imprimir</button>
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

        function passaFaixa(dataIso) {
            if (estado.faixa === 'curso') return dataIso <hojeIso && dataIso.slice(0, 7) === isoMes(cursor);

            return dataIso.slice(0, 7) === isoMes(cursor);
        }

        function passa(i, ignorarMes = false) {
            if (!estado.tipos.has(i.tipo)) return false;
            if (estado.soDescobertos && i.monitorado) return false;
            if (estado.faixa === 'curso' && i.data >= hojeIso) return false;
            if (!ignorarMes && !passaFaixa(i.data)) return false;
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
            visiveis = todos.filter(i => passa(i));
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
            if (chave <hojeIso) b.classList.add('pz-passado');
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
                b.setAttribute('aria-label', dia.getDate() + ' de ' + MESES[dia.getMonth()] + ': sem compromissos');
                b.disabled = chave < raiz.dataset.inicio || chave > raiz.dataset.fim;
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
            const c = tag('button', 'pz-cartao pz-evento-calendario');
            c.type = 'button';
            c.dataset.pzSelecionar = i.uid;
            c.appendChild(tag('strong', 'pz-parte', i.parte));
            c.appendChild(tag('span', 'pz-acao', i.tipo === 'prazo' ? 'Início de prazo' : 'Audiência'));
            c.appendChild(tag('span', 'pz-numero', i.processo));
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
            aplicar();
            if (focar) grade.querySelector('[data-dia="' + chaveDia + '"]')?.focus();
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
            if (chave <raiz.dataset.inicio || chave > raiz.dataset.fim) return;

            if (isoMes(d) !== isoMes(cursor)) {
                cursor = mesDe(chave);
                aplicar();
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
            aplicar();
        }

        btnAnterior.addEventListener('click', function () { andar(-1); });
        btnProximo.addEventListener('click', function () { andar(1); });

        btnHoje.addEventListener('click', function () {
            cursor = mesDe(hojeIso);
            selecionado = porDia[hojeIso] ? hojeIso : null;
            aplicar();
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

            listaVazia.classList.toggle('hidden', visiveis.length > 0 || todos.length === 0);
        }

        function aplicar(opcoes) {
            if (opcoes?.saltar) {
                const matches = todos.filter(i => passa(i, true));
                const alvo = matches.find(i => i.data >= hojeIso) || matches[matches.length - 1];
                if (alvo) cursor = mesDe(alvo.data);
            }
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
            document.getElementById('pz-anteriores').setAttribute('aria-pressed', estado.faixa === 'curso' ? 'true' : 'false');
            document.getElementById('pz-todos').setAttribute('aria-pressed', estado.faixa !== 'curso' && estado.tipos.size === 2 ? 'true' : 'false');
            chipsTipo.forEach(c => c.setAttribute('aria-pressed', estado.faixa !== 'curso' && estado.tipos.size === 1 && estado.tipos.has(c.dataset.tipo) ? 'true' : 'false'));
            if (estado.faixa === 'curso' || estado.texto) document.getElementById('pz-em-curso')?.setAttribute('open', '');
            window.prazosPaineis?.filtrar(visiveis.map(i => i.uid));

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
                if (!pagina.isConnected) return;
                estado.texto = normaliza(campoBusca.value.trim());
                aplicar({ saltar: true });
            }, 140);
        });

        // ── Chips de tipo ─────────────────────────────────────────────────────────────────────
        //
        // Uma seleção de tipo por vez; Todos restaura os dois tipos.
        const chipsTipo = Array.from(pagina.querySelectorAll('.pz-filtro[data-tipo]'));

        chipsTipo.forEach(function (chip) {
            chip.addEventListener('click', function () {
                const tipo = chip.dataset.tipo;

                estado.tipos = new Set([tipo]);
                estado.faixa = 'tudo';

                aplicar({ saltar: true });
            });
        });

        document.getElementById('pz-todos').addEventListener('click', function () {
            estado.tipos = new Set(['prazo', 'audiencia']); estado.faixa = 'tudo'; aplicar({ saltar: true });
        });
        document.getElementById('pz-anteriores').addEventListener('click', function () {
            estado.tipos = new Set(['prazo', 'audiencia']); estado.faixa = 'curso'; aplicar({ saltar: true });
            document.getElementById('pz-em-curso')?.setAttribute('open', '');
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
            try { localStorage.setItem(PZ_VISAO_CHAVE, ehCalendario ? 'calendario' : 'lista'); } catch (e) {}
        }

        btnCalendario.addEventListener('click', function () { visao('calendario'); });
        btnLista.addEventListener('click', function () { visao('lista'); });

        // `reagrupar()` antes da seleção inicial: `porDia` só existe depois dele, e escolher o dia
        // em foco antes deixaria a tela abrir com o painel fechado.
        window.initPrazosPaineis?.();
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

        // A lista é a visão inicial em qualquer tela; preferências anteriores continuam válidas.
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
        visao(preferida || 'lista');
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

</script>

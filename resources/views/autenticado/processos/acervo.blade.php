<x-abas-produto familia="processos" atual="acervo" />
<link rel="stylesheet" href="{{ asset('css/acervo-hibrido.css') }}?v={{ filemtime(public_path('css/acervo-hibrido.css')) }}">
@php
    /**
     * O acervo de processos, em duas leituras da mesma massa.
     *
     * `Lista` serve a quem chegou com um número na mão. `Por cliente` serve a quem chegou com um
     * nome — que é como o advogado pensa o próprio trabalho ("o que está acontecendo com o cliente
     * X"), e o que a lista plana de 130 números nunca respondeu.
     *
     * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
     */
    $processos = $processos ?? collect();
    $ultimas = $ultimas ?? collect();
    $grupos = $grupos ?? [];
    // Default = por cliente (ver `ProcessosController::acervo`). O parâmetro que viaja na URL
    // é o NÃO-default (`modo=lista`) — carregar o default faria toda URL do acervo nascer suja.
    $modo = $modo ?? 'clientes';
    $totaisTopo = $totaisTopo ?? ['monitorados' => 0, 'nao_vistas' => 0, 'travados' => 0];
    $travados = (int) ($totaisTopo['travados'] ?? 0);
    $paginacao = $paginacao ?? ['total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1, 'total_processos' => 0];
    $clientes = $clientes ?? collect();
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    // "mês" no Gratuito (mensalidade por processo, 2026-10-08); "verificação" nos demais.
    $unidadeVarredura = $unidadeVarredura ?? app(\App\Services\Monitoramento\PrecoMonitoramento::class)->unidadeDe(auth()->user());
    $saldo = $saldo ?? 0;
    $alvoSelecionado = $alvoSelecionado ?? null;
    $fontesBusca = $fontesBusca ?? [];
    $loteBusca = $loteBusca ?? null;
    $areasDisponiveis = $areasDisponiveis ?? [];
    $gavetas = $gavetas ?? collect();
    $gaveta = $gaveta ?? null;
    $queryFiltros = [
        'busca' => $busca ?? '',
        'filtro' => $filtro ?? '',
        'area' => $area ?? '',
        'grau' => $grau ?? '',
        'tribunal' => $tribunal ?? '',
        'ordem' => $ordem ?? '',
        'alvo' => $alvoSelecionado['chave'] ?? '',
        'gaveta' => ($gaveta ?? null)?->id ?? '',
        'modo' => $modo === 'clientes' ? '' : 'lista',
    ];
    $temFiltro = ($busca ?? '') !== '' || ($filtro ?? '') !== '' || ($area ?? '') !== '' || ($grau ?? '') !== '' || ($tribunal ?? '') !== '' || ($gaveta ?? null) !== null;
    // O que a paginação está contando muda com o modo: em `clientes` a linha é uma PARTE, e dizer
    // "132 processos" ao lado de 14 linhas faria o usuário achar que a tela perdeu 118.
    $unidade = $modo === 'clientes' ? 'parte' : 'processo';
@endphp

<div class="min-h-screen bg-gray-100">
{{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
     tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
{{-- `data-filtro` é RENDERIZADO PELO SERVIDOR de propósito: o JS lia `window.location.search` para
     saber se devia pré-marcar a seleção, e na navegação SPA a ordem entre o `pushState` e o init da
     página não é garantida — a URL podia ainda ser a anterior, e o atalho da oferta chegaria com a
     lista desmarcada justamente na vez em que o usuário clicou nele. O servidor sabe qual recorte
     ele entregou; a URL é só como ele foi pedido. --}}
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 acervo-hibrido" id="processos-page"
     data-acervo-usuario="{{ auth()->id() }}" data-acervo-alvo="{{ $alvoSelecionado['chave'] ?? ($grupoInicial ?? '') }}"
     data-filtro="{{ $filtro ?? '' }}" data-acervo-filtros="{{ json_encode($queryFiltros) }}">

    {{-- Cabeçalho compacto do híbrido aprovado, com totais junto à carteira e ações existentes.
         Spec: docs/produtos/monitoramento-processos/acervo-hibrido-a.md --}}
    <div class="rounded overflow-hidden mb-4 acervo-hibrido__topo">
        <div class="px-4 py-3 flex items-start justify-between gap-3 flex-wrap">
            <div class="min-w-0">
                <h1 class="text-lg sm:text-xl font-bold text-gray-900">
                    Meu acervo
                </h1>
                {{-- O "voltar" divide a linha do subtítulo em vez de ter a própria: em linha
                     separada a faixa media 96px contra os 70px de `processos/index`, que é a
                     referência de altura do cabeçalho em todas as telas. --}}
                <p class="text-sm mt-0.5 text-gray-600">
                    Tudo que já conhecemos do seu escritório &mdash; monitorado ou não.
                    <span aria-hidden="true" style="color: #7fa3cf">&middot;</span>
                    <a href="{{ route('app.processos.index') }}" data-link
                       class="hover:underline transition-opacity hover:opacity-80"
                       >&larr; Painel do monitoramento</a>
                    <span aria-hidden="true"> · </span>
                    <a href="{{ route('app.processos.proad-tjgo') }}" data-link class="hover:underline"
                       >Consulta administrativa TJGO</a>
                </p>
            </div>

            <div class="acervo-hibrido__acoes">
                <button type="button" class="acervo-botao acervo-botao--principal" data-monitorar-parte>＋ Monitorar parte</button>
                <x-processos.acoes-cabecalho :fontes-busca="$fontesBusca" />
            </div>
        </div>
    </div>

    {{-- ═══ Oferta: processos que movimentaram e ninguém está acompanhando ═══
         Fica ACIMA da lista porque é a única informação da tela que perde valor com o tempo — um
         prazo escondido num processo não assinado corre de qualquer forma. O botão não assina nada:
         ele leva ao recorte e pré-marca a seleção, e o total só aparece na barra do rodapé, onde o
         usuário desmarca antes de confirmar. Dois cliques que viram uma conta recorrente é o tipo
         de coisa que gera estorno.
         Âmbar de atenção (#b45309 / #fffbeb): convite, não erro. --}}
    @if($travados > 0)
        {{-- Filete âmbar na borda esquerda, interior branco — e não uma moldura âmbar em volta de
             tudo com fundo creme. O creme `#fffbeb` sobre o cinza da página lê como post-it colado
             no card, não como atenção, e a moldura pintava de "aviso" também o botão e o texto de
             preço, que são oferta. O quente fica no filete e no CTA, que é onde se age.
             Mesmo tratamento do bloco "Precisa de você" do painel (2026-08-10). --}}
        <div class="mb-4 rounded border border-gray-300 border-l-4 bg-white px-4 py-3 flex items-start justify-between gap-3 flex-wrap"
             style="border-left-color: var(--ui-tint-amber-text)">
            <div class="min-w-0">
                {{-- Frase montada numa expressão só, e não quebrada em três linhas de blade: o
                     HTML herdava os newlines da indentação no meio do texto, o que atrapalha
                     leitor de tela e faz a frase não existir como string contígua. --}}
                <p class="text-sm font-semibold text-gray-900">
                    {{ $travados.($travados === 1 ? ' processo movimentou' : ' processos movimentaram').' e você não está acompanhando' }}
                </p>
                <p class="text-sm text-gray-600 mt-0.5">
                    Encontramos movimentação nova depois da descoberta. Assine o monitoramento para
                    ver o que aconteceu e ser avisado das próximas — {{ \App\Support\Dinheiro::brl($precoVarredura) }} por {{ $unidadeVarredura }}.
                </p>
            </div>

            {{-- Sempre um LINK para o recorte, mesmo já estando nele: a seleção em massa só pode
                 marcar o que está renderizado (a página traz 25), então mandar para a lista filtrada
                 é o que faz "selecionar todos" significar de fato todos. `data-marcar-travados` diz
                 ao JS para pré-marcar assim que a lista aparecer. --}}
            <a href="{{ route('app.processos.acervo', ['filtro' => 'travados', 'modo' => 'lista']) }}"
               data-link data-marcar-travados
               class="shrink-0 inline-flex items-center rounded text-white text-sm font-semibold px-4 py-2 hover:opacity-90"
               style="background-color: #b45309">
                Ver e selecionar {{ $travados === 1 ? 'o processo' : 'os '.$travados }}
            </a>
        </div>
    @endif

    {{-- A espera da busca NÃO mora mais aqui (2026-09-06). Ela tem tela própria
         (`/app/processos/busca/{lote}`), onde o processamento roda em cima do próprio resultado,
         como em toda outra consulta paga. Aqui ela era uma faixa espremida entre a oferta de
         monitoramento e uma lista que já tinha centenas de linhas antes do primeiro clique.
         `?lote=` antigo (link de e-mail, favorito, histórico do navegador) é redirecionado pelo
         `ProcessosController::acervo` — ver o guard no topo do método. --}}

    {{-- Recorte por parte: sem esta faixa, a listagem filtrada é indistinguível do acervo inteiro
         e o usuário conclui que só tem aqueles processos. --}}
    @if($alvoSelecionado && $modo === 'lista')
        <div class="border border-gray-300 rounded overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-base font-semibold text-gray-900">
                    Processos desta parte
                </span>
            </div>
            <div class="bg-white px-4 py-3 flex items-start justify-between gap-3 flex-wrap">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900">{{ $alvoSelecionado['nome'] }}</p>
                    <p class="text-sm text-gray-500 mt-0.5 font-mono">{{ $alvoSelecionado['documento'] }}</p>
                </div>
                <a href="{{ route('app.processos.acervo') }}" data-link
                   class="text-sm text-gray-600 hover:text-gray-900 hover:underline shrink-0">
                    Ver o acervo inteiro
                </a>
            </div>
        </div>
    @endif

    {{-- ═══ Gavetas ═══ Organização do usuário (ex.: o lote colado). Some sem nenhuma gaveta. --}}
    @if($gavetas->isNotEmpty())
        <div class="border border-gray-300 rounded bg-white px-4 py-3 mb-4" data-faixa-gavetas>
            <div class="flex items-center gap-2 flex-wrap">
                <span class="text-sm font-semibold text-gray-500">Gavetas</span>
                @foreach($gavetas as $opcaoGaveta)
                    @php $gavetaAtiva = $gaveta?->id === $opcaoGaveta->id; @endphp
                    <a href="{{ route('app.processos.acervo', ['gaveta' => $opcaoGaveta->id, 'modo' => 'lista']) }}" data-link
                       class="inline-flex items-center gap-1 rounded border text-sm px-3 py-1.5"
                       style="border-color: {{ $gavetaAtiva ? 'var(--ui-action)' : 'var(--ui-border, #d1d5db)' }}; color: {{ $gavetaAtiva ? 'var(--ui-action)' : 'inherit' }}; font-weight: {{ $gavetaAtiva ? 600 : 400 }}"
                       aria-current="{{ $gavetaAtiva ? 'true' : 'false' }}">
                        {{ $opcaoGaveta->nome }} <span style="opacity: .7">{{ $opcaoGaveta->processos_count }}</span>
                    </a>
                @endforeach
            </div>
            @if($gaveta)
                <div class="flex items-center gap-3 flex-wrap mt-3 pt-3 border-t border-gray-200"
                     data-gaveta-cabecalho data-gaveta-id="{{ $gaveta->id }}" data-gaveta-nome="{{ $gaveta->nome }}"
                     data-url-gaveta="{{ route('app.processos.gavetas.update', $gaveta->id) }}"
                     data-url-acervo="{{ route('app.processos.acervo') }}">
                    <span class="text-base font-semibold text-gray-900" data-gaveta-titulo>Gaveta: {{ $gaveta->nome }} · {{ $gaveta->processos_count }} {{ $gaveta->processos_count === 1 ? 'processo' : 'processos' }}</span>
                    <button type="button" id="btn-renomear-gaveta"
                            class="rounded border border-gray-300 bg-white text-sm font-medium px-3 py-1.5 hover:bg-gray-50">Renomear</button>
                    <button type="button" id="btn-excluir-gaveta"
                            class="rounded border border-gray-300 bg-white text-sm font-medium px-3 py-1.5 hover:bg-gray-50">Excluir</button>
                    @if($colagemDaGaveta ?? null)
                        {{-- A tela da busca desta lista (acompanhamento da colagem mais recente). --}}
                        <a href="{{ $colagemDaGaveta }}" data-link
                           class="inline-flex items-center rounded border border-gray-300 bg-white text-sm font-medium px-3 hover:bg-gray-50"
                           style="min-height: 2.75rem">Ver a busca desta lista</a>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- ═══ Filtros ═══ --}}
    @if($modo === 'clientes')
    <details class="border border-gray-300 rounded overflow-hidden mb-4" @if($temFiltro) open @endif>
        <summary class="bg-white px-4 py-3 text-base font-semibold text-gray-900 cursor-pointer">Buscar em todo o acervo</summary>
    @else
    <div class="border border-gray-300 rounded overflow-hidden mb-4">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
            <span class="text-base font-semibold text-gray-900">Filtros</span>
        </div>
    @endif
        <div class="bg-white p-4">
            {{-- `data-mobile-filters`: abaixo de 768px o mobile-filters.js transforma isto numa
                 gaveta "Filtros" fechada, e reinicializa depois de navegação SPA. --}}
            <form method="GET" action="{{ route('app.processos.acervo') }}" data-mobile-filters>
                {{-- Recorte por parte e modo de visualização sobrevivem ao Filtrar. Sem estes
                     hidden, buscar dentro dos processos de um cliente devolvia o acervo INTEIRO
                     com cara de filtrado, e filtrar na visão por cliente jogava de volta na lista
                     plana — nos dois casos a tela muda de assunto sozinha. --}}
                @if($alvoSelecionado)
                    <input type="hidden" name="alvo" value="{{ $alvoSelecionado['chave'] }}">
                @endif
                @if($modo !== 'clientes')
                    <input type="hidden" name="modo" value="lista">
                @endif
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                    <div class="{{ $areasDisponiveis ? '' : 'lg:col-span-2' }}">
                        <label class="block text-sm font-semibold text-gray-500 mb-1">
                            Busca
                        </label>
                        {{-- O placeholder cita a numeração antiga de propósito: quem tem processo
                             de 1995 na pasta pelo número físico não descobriria sozinho que dá
                             para procurar por ele. --}}
                        <input type="text" name="busca" value="{{ $busca ?? '' }}"
                               placeholder="Cliente, parte, número, classe ou assunto" aria-label="Buscar no acervo"
                               class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>

                    <div>
                        <label for="acervo-tribunal" class="block text-sm font-semibold text-gray-500 mb-1">Tribunal</label>
                        <select id="acervo-tribunal" name="tribunal" class="w-full text-sm border border-gray-300 rounded py-2.5 px-3">
                            <option value="">Todos os tribunais</option>
                            @foreach(($tribunaisDisponiveis ?? []) as $codigo => $sigla)
                                <option value="{{ $codigo }}" @selected(($tribunal ?? '') === $codigo)>{{ $sigla }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Só aparece quando a conta TEM gaveta: filtro sem opção é moldura. --}}
                    @if($gavetas->isNotEmpty())
                        <div>
                            <label for="acervo-gaveta" class="block text-sm font-semibold text-gray-500 mb-1">Gaveta</label>
                            <select id="acervo-gaveta" name="gaveta" class="w-full text-sm border border-gray-300 rounded py-2.5 px-3">
                                <option value="">Todas as gavetas</option>
                                @foreach($gavetas as $opcaoGaveta)
                                    <option value="{{ $opcaoGaveta->id }}" @selected($gaveta?->id === $opcaoGaveta->id)>{{ $opcaoGaveta->nome }} ({{ $opcaoGaveta->processos_count }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    {{-- Só aparece quando o acervo TEM área: filtro de uma opção só é moldura. --}}
                    @if($areasDisponiveis)
                        <div>
                            <label class="block text-sm font-semibold text-gray-500 mb-1">
                                Área
                            </label>
                            <select name="area"
                                    class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todas</option>
                                @foreach($areasDisponiveis as $opcaoArea)
                                    <option value="{{ $opcaoArea }}" @selected(($area ?? '') === $opcaoArea)>
                                        {{ $opcaoArea }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label class="block text-sm font-semibold text-gray-500 mb-1">
                            Situação
                        </label>
                        <select name="filtro"
                                class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="">Todos</option>
                            <option value="monitorados" @selected(($filtro ?? '') === 'monitorados')>Só monitorados</option>
                            <option value="movimentados" @selected(($filtro ?? '') === 'movimentados')>Com novidade</option>
                            {{-- O recorte da oferta. Rótulo pela CONSEQUÊNCIA ("sem acompanhamento")
                                 e não pelo mecanismo ("travados"): o usuário não sabe o que a nossa
                                 trava é, mas sabe exatamente o que é não estar acompanhando. --}}
                            <option value="travados" @selected(($filtro ?? '') === 'travados')>Movimentou sem acompanhamento</option>
                        </select>
                    </div>

                    {{-- ORDENAÇÃO — só na lista plana. No modo por cliente a ordem é dos GRUPOS
                         (por novidade agregada), e oferecer "maior valor da ação" ali prometeria
                         ordenar processos numa tela que lista partes.
                         Existe porque a ordem por utilidade era invisível E inegociável: a lista já
                         vinha com novidade primeiro, mas nada dizia isso, e quem precisava varrer
                         por prazo ou por valor não tinha caminho. --}}
                    @if($modo !== 'clientes')
                        <div>
                            <label class="block text-sm font-semibold text-gray-500 mb-1">
                                Ordenar por
                            </label>
                            <select name="ordem"
                                    class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                @foreach(\App\Http\Controllers\Dashboard\ProcessosController::ORDENS as $valor => $rotulo)
                                    <option value="{{ $valor }}" @selected(($ordem ?? '') === $valor)>{{ $rotulo }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="acervo-grau" class="block text-sm font-semibold text-gray-500 mb-1">Instância</label>
                        <select id="acervo-grau" name="grau" class="w-full text-sm border border-gray-300 rounded py-2.5 px-3">
                            <option value="">Todas as instâncias</option>
                            <option value="1" @selected(($grau ?? '') == '1')>1º grau</option>
                            <option value="2" @selected(($grau ?? '') == '2')>2º grau</option>
                        </select>
                    </div>
                    <div class="flex gap-2 mobile-filter-actions">
                        <button type="submit"
                                class="filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2"
                                style="background-color: var(--ui-action)">
                            Filtrar
                        </button>
                        @if($temFiltro)
                            <a href="{{ route('app.processos.acervo', array_filter(['modo' => $queryFiltros['modo'], 'alvo' => $queryFiltros['alvo']])) }}"
                               data-link
                               class="filtro-acao bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2">
                                Limpar
                            </a>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    @if($modo === 'clientes')</details>@else</div>@endif

    {{-- ═══ Acervo ═══ --}}
    <div class="border border-gray-300 rounded overflow-hidden">
        <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
            <div class="flex items-center gap-3 flex-wrap">
                <span class="text-base font-semibold text-gray-900">Acervo</span>

                {{-- As duas leituras preservam o alvo e o recorte global. --}}
                    <div class="inline-flex rounded border border-gray-300 overflow-hidden" role="group"
                         aria-label="Como listar o acervo">
                        @foreach([
                            ['modo' => '', 'rotulo' => 'Por cliente', 'ativo' => $modo === 'clientes'],
                            ['modo' => 'lista', 'rotulo' => 'Por processo', 'ativo' => $modo !== 'clientes'],
                        ] as $opcao)
                            <a href="{{ route('app.processos.acervo', array_filter([
                                   'modo' => $opcao['modo'],
                                   'area' => $queryFiltros['area'],
                                   'busca' => $queryFiltros['busca'],
                                   'filtro' => $queryFiltros['filtro'],
                                   'grau' => $queryFiltros['grau'],
                                   'tribunal' => $queryFiltros['tribunal'],
                                   'alvo' => $queryFiltros['alvo'],
                                   'gaveta' => $queryFiltros['gaveta'],
                                   'ordem' => $queryFiltros['ordem'],
                               ])) }}"
                               data-link aria-current="{{ $opcao['ativo'] ? 'true' : 'false' }}"
                               {{-- Cor do estado ativo inline: badge com classe Tailwind de fundo
                                    compila para oklch() e não renderiza em todos os browsers. --}}
                               class="px-2.5 py-1 text-sm font-semibold {{ $opcao['ativo'] ? 'text-white' : 'text-gray-600 hover:bg-gray-100' }}"
                               style="{{ $opcao['ativo'] ? 'background-color:var(--ui-action)' : '' }}">
                                {{ $opcao['rotulo'] }}
                            </a>
                        @endforeach
                    </div>

                @if($modo !== 'clientes' && $processos->contains(fn ($p) => ! $p->monitorado))
                    <label class="flex items-center gap-1.5 text-sm text-gray-500 cursor-pointer">
                        <input type="checkbox" id="check-todos-processos" class="cursor-pointer">
                        Selecionar os não monitorados
                    </label>
                @endif
            </div>

            <div class="flex items-center gap-3">
                {{-- DENSIDADE — a escolha é LEMBRADA na sessão pelo controller, então o parâmetro
                     não precisa viajar nos outros links (nem na paginação, nem no filtro). Só na
                     lista plana: no modo por cliente a linha é um grupo, não um processo. --}}
                @if($modo !== 'clientes')
                    <div class="inline-flex rounded border border-gray-300 overflow-hidden" role="group"
                         aria-label="Densidade da lista">
                        @foreach([
                            ['v' => 'detalhado', 'rotulo' => 'Detalhado'],
                            ['v' => 'compacto', 'rotulo' => 'Compacto'],
                        ] as $opcao)
                            @php $ativo = ($densidade ?? 'detalhado') === $opcao['v']; @endphp
                            <a href="{{ route('app.processos.acervo', array_filter([
                                   'modo' => $queryFiltros['modo'],
                                   'busca' => $queryFiltros['busca'],
                                   'filtro' => $queryFiltros['filtro'],
                                   'grau' => $queryFiltros['grau'],
                                   'tribunal' => $queryFiltros['tribunal'],
                                   'area' => $queryFiltros['area'],
                                   'alvo' => $queryFiltros['alvo'],
                                   'gaveta' => $queryFiltros['gaveta'],
                                   'ordem' => ($ordem ?? '') === \App\Http\Controllers\Dashboard\ProcessosController::ORDEM_PADRAO ? '' : ($ordem ?? ''),
                                   'densidade' => $opcao['v'],
                               ])) }}"
                               data-link aria-current="{{ $ativo ? 'true' : 'false' }}"
                               {{-- Cor do ativo inline: classe Tailwind de fundo compila para
                                    oklch() e não renderiza em todos os browsers. --}}
                               class="px-2.5 py-1 text-sm font-semibold {{ $ativo ? 'text-white' : 'text-gray-600 hover:bg-gray-100' }}"
                               style="{{ $ativo ? 'background-color:var(--ui-action)' : '' }}">
                                {{ $opcao['rotulo'] }}
                            </a>
                        @endforeach
                    </div>
                @endif

                <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">
                    {{ $paginacao['total'] }} {{ $modo === 'clientes' ? 'partes' : 'processos' }}
                </span>
            </div>
        </div>

        {{-- A varredura de referência sai da LINHA e vem para cá: ela roda em lote, então o mesmo
             timestamp aparecia 25 vezes na página ocupando uma das seis colunas da faixa. Aqui é
             dito uma vez, e a linha só repete quando DIVERGE. --}}
        @if($modo !== 'clientes' && ($verificadoRef ?? null))
            <div class="bg-white px-4 py-1.5 border-b border-gray-100">
                <p class="text-sm text-gray-500">
                    Última varredura deste acervo:
                    <span class="font-mono">{{ $verificadoRef->format('d/m/Y H:i') }}</span>
                    — a data reaparece na linha só quando aquele processo ficou de fora.
                </p>
            </div>
        @endif

        @if($modo === 'clientes')
            @include('autenticado.processos._grupos-clientes', ['grupos' => $grupos])
        @elseif($paginacao['total'] === 0)
            <div class="bg-white px-4 py-10 text-center">
                <p class="text-sm font-semibold text-gray-900">
                    {{ $temFiltro ? 'Nenhum processo com esses filtros' : 'Nenhum processo ainda' }}
                </p>
                <p class="text-sm text-gray-500 mt-1 max-w-md mx-auto leading-relaxed">
                    @if($temFiltro)
                        Ajuste a busca ou a situação para ver o resto do acervo.
                    @else
                        Cole o número CNJ de um processo para começar a monitorá-lo. Verificamos todo dia
                        e avisamos por e-mail quando houver movimentação.
                    @endif
                </p>
            </div>
        @else
            @include('autenticado.processos._lista-processos', [
                'processos' => $processos,
                'ultimas' => $ultimas,
                'dentroDeGrupo' => false,
            ])
        @endif

        @if($paginacao['total'] > 0)
            @if($paginacao['total_pages'] > 1)
                <div class="px-4 py-3 border-t border-gray-300 bg-white flex items-center justify-between">
                    <span class="text-sm text-gray-500">
                        Mostrando {{ ($paginacao['page'] - 1) * $paginacao['per_page'] + 1 }}–{{ min($paginacao['page'] * $paginacao['per_page'], $paginacao['total']) }}
                        de {{ $paginacao['total'] }} {{ $unidade }}(s)
                    </span>
                    <div class="flex gap-1">
                        @if($paginacao['page'] > 1)
                            <a href="{{ route('app.processos.acervo', array_merge($queryFiltros, ['page' => $paginacao['page'] - 1])) }}"
                               data-link class="px-2 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 text-gray-700">&laquo;</a>
                        @endif
                        @for($pg = max(1, $paginacao['page'] - 2); $pg <= min($paginacao['total_pages'], $paginacao['page'] + 2); $pg++)
                            @if($pg == $paginacao['page'])
                                <span class="px-2 py-1 text-sm font-bold rounded text-white"
                                      style="background-color: var(--ui-action)">{{ $pg }}</span>
                            @else
                                <a href="{{ route('app.processos.acervo', array_merge($queryFiltros, ['page' => $pg])) }}"
                                   data-link class="px-2 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 text-gray-700">{{ $pg }}</a>
                            @endif
                        @endfor
                        @if($paginacao['page'] < $paginacao['total_pages'])
                            <a href="{{ route('app.processos.acervo', array_merge($queryFiltros, ['page' => $paginacao['page'] + 1])) }}"
                               data-link class="px-2 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 text-gray-700">&raquo;</a>
                        @endif
                    </div>
                </div>
            @else
                <div class="px-4 py-3 border-t border-gray-300 bg-white">
                    <span class="text-sm text-gray-500">
                        {{ $paginacao['total'] }} {{ $unidade }}(s)
                        @if($modo === 'clientes')
                            · {{ $paginacao['total_processos'] ?? 0 }} processo(s)
                        @endif
                    </span>
                </div>
            @endif
        @endif
    </div>
</div>

{{-- Barra de ação em lote. Fixa no rodapé porque a decisão é sobre a seleção inteira, que pode
     estar fora da vista depois de rolar 25 linhas — e porque ela carrega o PREÇO, que não pode
     depender de o usuário lembrar de subir.

     `data-preco-varredura` substituiu `data-faixas` em 2026-08-18: o JS calculava o total na faixa
     de volume RESULTANTE, e não há mais faixa — o unitário é o mesmo em qualquer carteira, então
     o total é uma multiplicação. `data-monitorados` fica: a barra ainda diz o tamanho da carteira
     depois da ação. --}}
<div id="barra-lote" class="hidden fixed inset-x-0 bottom-0 z-40 border-t border-gray-300 bg-white px-4 py-3"
     style="box-shadow: 0 -4px 12px rgba(0,0,0,0.08)"
     data-preco-varredura="{{ $precoVarredura }}"
     data-varreduras-mes="{{ \App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES }}"
     data-monitorados="{{ $totaisTopo['monitorados'] }}"
     data-alvo-tipo="{{ $alvoSelecionado['tipo'] ?? '' }}"
     data-alvo-id="{{ $alvoSelecionado['id'] ?? '' }}">
    {{-- Continua CENTRADO, ao contrário do container da página: `position: fixed` resolve contra a
         VIEWPORT, não contra o shell. Em `w-full` o preço nasceria em x=16px, debaixo do rail de
         64px (a `<aside>` é `sticky` e está no fluxo) — alinhar de verdade exigiria um
         `padding-left` só a partir de 768px, e regra nova de CSS obriga rebuild do Tailwind. --}}
    <div class="max-w-7xl mx-auto flex items-center justify-between gap-3 flex-wrap">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-gray-900" id="barra-lote-resumo"></p>
            <p class="text-sm text-gray-500 mt-0.5" id="barra-lote-detalhe"></p>
        </div>

        {{-- `flex-wrap`: com o Excluir são quatro controles, e a 390px o último saía da tela. --}}
        <div class="flex items-center gap-2 flex-wrap">
            <select id="barra-lote-periodo"
                    class="text-sm border border-gray-300 rounded py-2 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <option value="">Automático</option>
                @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                    <option value="{{ $dias }}">{{ $opt['label'] }}{{ $opt['recomendado'] ? ' (recomendado)' : '' }}</option>
                @endforeach
            </select>
            {{-- Só aparece quando TODOS os marcados estão sem cliente (`data-parte-tipo` vazio):
                 vínculo em lote nunca move processo que já tem pasta. --}}
            {{-- `display` inline, não `hidden`: `.auth-ui .filtro-acao` é inline-flex e venceria. --}}
            <button type="button" id="barra-lote-vincular" style="display: none"
                    class="filtro-acao bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2">
                Vincular a cliente
            </button>
            <button type="button" id="barra-lote-limpar"
                    class="filtro-acao bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2">
                Limpar
            </button>
            {{-- Abre `_modal-excluir-processos`; a seleção é a mesma do monitorar em lote. --}}
            <button type="button" id="barra-lote-excluir"
                    class="filtro-acao rounded text-sm font-medium px-4 py-2"
                    style="background-color: var(--ui-tint-red-bg); border: 1px solid var(--ui-tint-red-border); color: var(--ui-tint-red-text)">
                Excluir
            </button>
            <button type="button" id="barra-lote-confirmar"
                    class="filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="background-color: var(--ui-action)">
                Monitorar selecionados
            </button>
        </div>
    </div>
</div>

@include('autenticado.processos._modais')
{{-- ⚠️ Este modal ficou SEM GATILHO nesta tela: "Parar de monitorar" saiu das linhas e
     passou a viver só na tela do processo, onde a decisão é tomada com o número na frente e o
     modal explica o que se perde. O include fica porque `processos.js` ainda liga o handler por
     delegação — e um `data-desmonitorar` que volte a existir aqui continuaria funcionando em vez
     de cair no `confirm()` nativo. Remover o include seria trocar um diálogo explicativo por um
     "OK/Cancelar" na primeira vez que alguém reintroduzisse o botão. --}}
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')
@include('autenticado.processos._modal-vincular-parte')
@include('autenticado.processos._modal-excluir-processos')

{{-- Motor da compra de páginas restantes (modal de confirmação + funções globais). O acervo por
     cliente oferece a mesma compra do detalhe da consulta, e usa exatamente o mesmo caminho. --}}
@include('autenticado.consulta.partials._expansao-paginas')
</div>

{{-- A reinicialização em navegação SPA vem do mapa `_spaScriptInitializers` em
     resources/js/spa.js (`/js/processos.js` → `initProcessosPage`), não de script inline: aquele
     mapa é uma const de módulo, e empurrar para um `window._spaScriptInitializers` criava um array
     paralelo que o SPA nunca lê. --}}
<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>
@if($modo !== 'clientes')
    @include('autenticado.processos._acervo-cadastro')
@endif
<script src="{{ asset('js/processos-gavetas.js') }}?v={{ filemtime(public_path('js/processos-gavetas.js')) }}" data-spa-init="iniciarProcessosGavetas"></script>
<script src="{{ asset('js/acervo-hibrido.js') }}?v={{ filemtime(public_path('js/acervo-hibrido.js')) }}"></script>

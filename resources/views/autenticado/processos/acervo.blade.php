<x-abas-produto familia="processos" atual="acervo" />
<link rel="stylesheet" href="{{ asset('css/processos-acervo.css') }}?v={{ filemtime(public_path('css/processos-acervo.css')) }}">
<link rel="stylesheet" href="{{ asset('css/acervo-hibrido.css') }}?v={{ filemtime(public_path('css/acervo-hibrido.css')) }}">
@php
    /**
     * O acervo de processos, por pasta, por cliente ou por processo.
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
    // Default = por pasta quando a conta tem pasta, senão por cliente (ver
    // `ProcessosController::acervo`). Só o modo que difere do default viaja na URL — carregar o
    // default faria toda URL do acervo nascer suja.
    $modo = $modo ?? 'clientes';
    $modoPadrao = $modoPadrao ?? 'clientes';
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
    $pastas = $pastas ?? collect();
    $pasta = $pasta ?? null;
    $listarPastas = $listarPastas ?? false;
    $semPasta = $semPasta ?? false;
    $queryFiltros = [
        'busca' => $busca ?? '',
        'filtro' => $filtro ?? '',
        'area' => $area ?? '',
        'grau' => $grau ?? '',
        'tribunal' => $tribunal ?? '',
        'ordem' => $ordem ?? '',
        'recencia' => $modo === 'clientes' ? '' : ($recencia ?? ''),
        'alvo' => $alvoSelecionado['chave'] ?? '',
        'pasta' => $semPasta ? 'sem-pasta' : (($pasta ?? null)?->id ?? ''),
        'modo' => $modo === $modoPadrao ? '' : $modo,
    ];
    // Na lista os filtros cabem numa linha: os rótulos ficam só para leitor de tela.
    // Filtros numa linha nas duas visões: os rótulos ficam só para leitor de tela.
    $rotuloFiltro = 'acervo-sr';
    $temFiltro = ($busca ?? '') !== '' || ($filtro ?? '') !== '' || ($area ?? '') !== '' || ($grau ?? '') !== '' || ($tribunal ?? '') !== '' || ($pasta ?? null) !== null || $semPasta;
    // O que a paginação está contando muda com o modo: em `clientes` a linha é uma PARTE, e dizer
    // "132 processos" ao lado de 14 linhas faria o usuário achar que a tela perdeu 118.
    $unidade = $listarPastas ? 'pasta' : ($modo === 'clientes' ? 'parte' : 'processo');
    // Sem pasta (27/10/2026): pôr na pasta um a um (botão da linha), os marcados (barra) ou o
    // recorte inteiro (faixa). Só na lista em tabela; por cliente segue sem.
    $organizarSemPasta = $semPasta && $modo !== 'clientes';
    $recorteSemPasta = array_filter(\Illuminate\Support\Arr::only($queryFiltros, ['busca', 'filtro', 'area', 'grau', 'tribunal', 'recencia', 'alvo', 'pasta']), fn ($v) => $v !== '' && $v !== null);
    $iconeSemPasta = '<svg class="acervo-icone-sem-pasta" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-dasharray="2.6 2.2" stroke-linecap="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/></svg>';
    $iconePastaMais = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/><path d="M12 10v6M9 13h6"/></svg>';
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
     data-spa-init="initAcervoHibrido"
     data-acervo-usuario="{{ auth()->id() }}" data-acervo-alvo="{{ $alvoSelecionado['chave'] ?? ($grupoInicial ?? '') }}"
     data-filtro="{{ $filtro ?? '' }}" data-acervo-filtros="{{ json_encode($queryFiltros) }}">

    {{-- Caixa única (27/10/2026): a mesma do painel. Monitorar parte fica no grupo da carteira e na
         aba Vigilância. --}}
    <x-processos.caixa-adicionar :fontes-busca="$fontesBusca" class="acervo-hibrido__topo" />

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

    {{-- ═══ Pastas ═══ Organização do usuário (ex.: o lote colado). Some sem nenhuma pasta.
         Uma fileira só (27/10/2026): a pasta aberta é o chip ativo, com ⋯ (última busca,
         renomear, excluir) e × para sair. Antes ela tinha faixa própria com "Pasta aberta" e
         quatro botões, acima desta fileira que repetia o mesmo nome. Os ids e `data-pasta-*` são
         o contrato com `processos-pastas.js`. --}}
    @php
        $chipsPastas = $pastas;
        if ($pasta && ! $pastas->contains('id', $pasta->id)) {
            $chipsPastas = collect([$pasta])->concat($pastas);
        }
        $urlSairDaPasta = route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => ''])));
        $iconeSair = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    @endphp
    @if(! $listarPastas && ($chipsPastas->isNotEmpty() || $semPasta))
        <nav class="acervo-pastas-faixa" aria-label="Pastas" data-faixa-pastas>
            <span class="acervo-pastas-faixa__rotulo">Pastas</span>
            @if($semPasta)
                <div class="acervo-pasta-atual">
                    <span class="acervo-pasta-chip__nome" aria-current="true">{!! $iconeSemPasta !!}<strong>Sem pasta</strong></span>
                    <a class="acervo-pasta-chip__sair" data-link href="{{ $urlSairDaPasta }}" aria-label="Sair da pasta" title="Sair da pasta">{!! $iconeSair !!}</a>
                </div>
            @endif
            @foreach($chipsPastas as $opcaoPasta)
                @if($pasta?->id === $opcaoPasta->id)
                    <div class="acervo-pasta-atual"
                         data-pasta-cabecalho data-pasta-id="{{ $pasta->id }}" data-pasta-nome="{{ $pasta->nome }}"
                         data-url-pasta="{{ route('app.processos.pastas.update', $pasta->id) }}"
                         data-url-acervo="{{ route('app.processos.acervo') }}">
                        <span data-pasta-edicao-alvo class="acervo-pasta-chip__edicao"></span>
                        <a data-pasta-titulo class="acervo-pasta-chip__nome" aria-current="true" data-link
                           href="{{ route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => $pasta->id]))) }}"><strong>{{ $pasta->nome }}</strong> <span>{{ $opcaoPasta->processos_count }}</span></a>
                        <details class="acervo-pasta-menu" data-pasta-menu>
                            <summary class="acervo-pasta-chip__mais" aria-label="Ações da pasta" title="Ações da pasta">
                                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                            </summary>
                            <div class="acervo-pasta-menu__conteudo">
                                @if($colagemDaPasta ?? null)
                                    <a href="{{ $colagemDaPasta }}" data-link class="acervo-pasta-acao"
                                       title="Ver o andamento e o resultado da última busca adicionada à pasta">Ver última busca</a>
                                @endif
                                <button type="button" id="btn-renomear-pasta" class="acervo-pasta-acao">Renomear</button>
                                <button type="button" id="btn-excluir-pasta" class="acervo-pasta-acao acervo-pasta-acao--excluir">Excluir pasta</button>
                                <p>Excluir não tira os processos do acervo nem para o monitoramento.</p>
                            </div>
                        </details>
                        <a class="acervo-pasta-chip__sair" data-link data-pasta-sair href="{{ $urlSairDaPasta }}" aria-label="Sair da pasta" title="Sair da pasta">{!! $iconeSair !!}</a>
                    </div>
                @else
                    <a href="{{ route('app.processos.acervo', array_filter(array_replace($queryFiltros, ['pasta' => $opcaoPasta->id]))) }}" data-link
                       class="acervo-pasta-chip" aria-current="false">{{ $opcaoPasta->nome }} <span>{{ $opcaoPasta->processos_count }}</span></a>
                @endif
            @endforeach
        </nav>
    @endif

    {{-- ═══ Filtros ═══ --}}
    @if($modo === 'clientes')
    @php
        // Visão por cliente (2026-10-25): o bloco abre SEMPRE fechado. Para um recorte ativo não
        // ficar escondido, o próprio resumo diz quais filtros estão valendo.
        $filtrosAtivos = array_values(array_filter([
            ($busca ?? '') !== '' ? '“'.$busca.'”' : null,
            ($tribunal ?? '') !== '' ? (($tribunaisDisponiveis ?? [])[$tribunal] ?? $tribunal) : null,
            $semPasta ? 'Sem pasta' : ($pasta?->nome),
            ($area ?? '') !== '' ? $area : null,
            ['monitorados' => 'Só monitorados', 'movimentados' => 'Com novidade', 'travados' => 'Movimentou sem acompanhamento'][$filtro ?? ''] ?? null,
            in_array((string) ($grau ?? ''), ['1', '2'], true) ? $grau.'º grau' : null,
        ]));
    @endphp
    <link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
    <details class="acervo-busca-geral mb-4">
        <summary>
            <svg class="acervo-busca-geral__icone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <span class="acervo-busca-geral__titulo">Filtrar o acervo</span>
            @if($filtrosAtivos)
                <span class="acervo-busca-geral__ativos">{{ count($filtrosAtivos) }} {{ count($filtrosAtivos) === 1 ? 'filtro' : 'filtros' }}: {{ implode(' · ', $filtrosAtivos) }}</span>
            @else
                <span class="acervo-busca-geral__dica">cliente, parte, número, classe ou assunto</span>
            @endif
            <svg class="acervo-busca-geral__seta" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
    @else
    <link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
    <div class="acervo-filtros-barra">
    @endif
        <div class="{{ $modo === 'clientes' ? 'acervo-busca-geral__corpo' : 'acervo-filtros-barra__corpo' }}">
            {{-- `data-mobile-filters`: abaixo de 768px o mobile-filters.js transforma isto numa
                 pasta "Filtros" fechada, e reinicializa depois de navegação SPA. --}}
            {{-- Na visão por cliente o bloco já é recolhível: `-native` impede a segunda gaveta. --}}
            <form method="GET" action="{{ route('app.processos.acervo') }}" data-mobile-filters @if($modo === 'clientes') data-mobile-filters-native @endif>
                {{-- Recorte por parte e modo de visualização sobrevivem ao Filtrar. Sem estes
                     hidden, buscar dentro dos processos de um cliente devolvia o acervo INTEIRO
                     com cara de filtrado, e filtrar na visão por cliente jogava de volta na lista
                     plana — nos dois casos a tela muda de assunto sozinha. --}}
                @if($alvoSelecionado)
                    <input type="hidden" name="alvo" value="{{ $alvoSelecionado['chave'] }}">
                @endif
                @if($semPasta && $pastas->isEmpty())
                    <input type="hidden" name="pasta" value="sem-pasta">
                @endif
                @if($queryFiltros['modo'] !== '')
                    <input type="hidden" name="modo" value="{{ $modo }}">
                @endif
                @if($modo !== 'clientes' && $queryFiltros['recencia'] !== '')
                    <input type="hidden" name="recencia" value="{{ $queryFiltros['recencia'] }}" data-filtro>
                @endif
                <div class="acervo-filtros">
                    <div class="acervo-filtros__busca {{ $areasDisponiveis ? '' : 'lg:col-span-2' }}">
                        <label class="{{ $rotuloFiltro }}">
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
                        <label for="acervo-tribunal" class="{{ $rotuloFiltro }}">Tribunal</label>
                        <select id="acervo-tribunal" name="tribunal" class="w-full text-sm border border-gray-300 rounded py-2.5 px-3">
                            <option value="">Tribunal: todos</option>
                            @foreach(($tribunaisDisponiveis ?? []) as $codigo => $sigla)
                                <option value="{{ $codigo }}" @selected(($tribunal ?? '') === $codigo)>{{ $sigla }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Só aparece quando a conta TEM pasta: filtro sem opção é moldura. --}}
                    @if($pastas->isNotEmpty())
                        <div>
                            <label for="acervo-pasta" class="{{ $rotuloFiltro }}">Pasta</label>
                            <select id="acervo-pasta" name="pasta" class="w-full text-sm border border-gray-300 rounded py-2.5 px-3">
                                <option value="">Pasta: todas</option>
                                <option value="sem-pasta" @selected($semPasta)>Sem pasta</option>
                                @foreach($pastas as $opcaoPasta)
                                    <option value="{{ $opcaoPasta->id }}" @selected($pasta?->id === $opcaoPasta->id)>{{ $opcaoPasta->nome }} ({{ $opcaoPasta->processos_count }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    {{-- Só aparece quando o acervo TEM área: filtro de uma opção só é moldura. --}}
                    @if($areasDisponiveis)
                        <div>
                            <label for="acervo-area" class="{{ $rotuloFiltro }}">
                                Área
                            </label>
                            <select id="acervo-area" name="area"
                                    class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Área: todas</option>
                                @foreach($areasDisponiveis as $opcaoArea)
                                    <option value="{{ $opcaoArea }}" @selected(($area ?? '') === $opcaoArea)>
                                        {{ $opcaoArea }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="acervo-situacao" class="{{ $rotuloFiltro }}">
                            Situação
                        </label>
                        <select id="acervo-situacao" name="filtro"
                                class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="">Situação: todas</option>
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
                    @if($modo !== 'clientes' && ! $listarPastas)
                        <div>
                            <label for="acervo-ordem" class="{{ $rotuloFiltro }}">
                                Ordenar por
                            </label>
                            <select id="acervo-ordem" name="ordem" title="Ordenar por"
                                    class="w-full text-sm border border-gray-300 rounded py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                {{-- Rótulo curto na barra de uma linha; o valor é o mesmo de `ORDENS`. --}}
                                @foreach(\App\Http\Controllers\Dashboard\ProcessosController::ORDENS as $valor => $rotulo)
                                    <option value="{{ $valor }}" @selected(($ordem ?? '') === $valor)>{{ $modo === 'clientes' ? $rotulo : (['utilidade' => 'Novidade primeiro', 'prazo' => 'Prazo mais próximo', 'movimentacao' => 'Mais recentes', 'valor' => 'Maior valor'][$valor] ?? $rotulo) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div>
                        <label for="acervo-grau" class="{{ $rotuloFiltro }}">Instância</label>
                        <select id="acervo-grau" name="grau" class="w-full text-sm border border-gray-300 rounded py-2.5 px-3">
                            <option value="">Instância: todas</option>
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
        <x-processos.acervo-visoes :modo="$modo" :filtros="$queryFiltros"
            :total="$paginacao['total']" :unidade="$listarPastas ? 'pastas' : ($modo === 'clientes' ? 'partes' : 'processos')" />

        {{-- Sem pasta: o atalho para o recorte INTEIRO (respeita busca e filtros), além do botão
             Pasta de cada linha e do "Adicionar à pasta" da barra de seleção. --}}
        @if($organizarSemPasta)
            {{-- Dados do seletor de pasta (`processos-pasta-seletor.js`): pastas da conta e o
                 recorte da tela, para o "Adicionar os N" mandar os mesmos filtros da lista. --}}
            <div hidden data-pasta-seletor
                 data-url-adicionar="{{ route('app.processos.pastas.adicionar') }}"
                 data-url-pastas="{{ url('app/processos/pastas') }}"
                 data-pastas="{{ json_encode($pastas->map(fn ($x) => ['id' => $x->id, 'nome' => $x->nome, 'processos' => (int) $x->processos_count])->values()) }}"
                 data-recorte="{{ json_encode((object) $recorteSemPasta) }}"></div>
        @endif
        @if($organizarSemPasta && $paginacao['total'] > 0)
            @php $totalSemPasta = (int) $paginacao['total']; @endphp
            <div class="acervo-organizar">
                {!! $iconeSemPasta !!}
                <div class="acervo-organizar__texto">
                    <p class="acervo-organizar__titulo">{{ number_format($totalSemPasta, 0, ',', '.') }} {{ $totalSemPasta === 1 ? 'processo ainda sem pasta' : 'processos ainda sem pasta' }}</p>
                    <p>Guarde numa pasta para encontrar e acompanhar juntos.@if(collect($recorteSemPasta)->except('pasta')->isNotEmpty()) Vale para os filtros aplicados.@endif</p>
                </div>
                <button type="button" class="acervo-organizar__botao" data-pasta-adicionar-recorte="{{ $totalSemPasta }}" aria-haspopup="dialog">
                    {!! $iconePastaMais !!}{{ $totalSemPasta === 1 ? 'Adicionar a uma pasta' : 'Adicionar os '.number_format($totalSemPasta, 0, ',', '.').' a uma pasta' }}
                </button>
            </div>
        @endif

        {{-- Lista: faixas de recência clicáveis, uma linha de resumo e o aviso único de vínculo.
             O que se repetia em toda linha (varredura, "Monitorado", "Sem cliente vinculado") é
             dito uma vez aqui. Spec: acervo-por-cliente.md#lista-em-tabela--25102026 --}}
        @if($modo !== 'clientes' && ! $listarPastas)
            @php
                $resumoRecencia = $resumoRecencia ?? [];
                $faixaAtual = $queryFiltros['recencia'];
                $linkFaixa = fn (string $faixa) => route('app.processos.acervo', array_filter(array_merge($queryFiltros, ['recencia' => $faixa])));
                $semClienteTotal = (int) ($semClienteTotal ?? 0);
                $naoMonitoradosTotal = (int) ($naoMonitoradosTotal ?? 0);
            @endphp
            @if(($totalSemFaixa ?? 0) > 0)
                <nav class="acervo-faixas" aria-label="Filtrar pela última movimentação">
                    <a href="{{ $linkFaixa('') }}" data-link data-no-active class="acervo-faixa" aria-current="{{ $faixaAtual === '' ? 'true' : 'false' }}">Todos <strong>{{ $totalSemFaixa }}</strong></a>
                    @foreach(\App\Support\Monitoramento\RecenciaMovimentacao::FAIXAS as $faixa => $rotuloFaixa)
                        @if(($resumoRecencia[$faixa] ?? 0) > 0 || $faixaAtual === $faixa)
                            <a href="{{ $linkFaixa($faixa) }}" data-link data-no-active class="acervo-faixa acervo-faixa--{{ $faixa }}"
                               aria-current="{{ $faixaAtual === $faixa ? 'true' : 'false' }}">{{ $rotuloFaixa }} <strong>{{ $resumoRecencia[$faixa] ?? 0 }}</strong></a>
                        @endif
                    @endforeach
                </nav>
            @endif
            @if($paginacao['total'] > 0)
                <div class="acervo-resumo">
                    <span>
                        {{ $naoMonitoradosTotal === 0 ? 'Todos monitorados' : $naoMonitoradosTotal.' sem monitoramento' }}@if($verificadoRef ?? null) · última varredura <span class="tabular-nums">{{ $verificadoRef->format('d/m, H:i') }}</span>@endif
                    </span>
                    <span class="acervo-resumo__acoes">
                        @if($organizarSemPasta ? $processos->isNotEmpty() : $processos->contains(fn ($p) => ! $p->monitorado))
                            <label>
                                <input type="checkbox" id="check-todos-processos" class="cursor-pointer">
                                {{ $organizarSemPasta ? ($paginacao['total_pages'] > 1 ? 'Selecionar os desta página' : 'Selecionar todos') : 'Selecionar os não monitorados' }}
                            </label>
                        @endif
                        @if($semClienteTotal > 0)
                            <span class="acervo-resumo__vinculo">
                                {{ $semClienteTotal === $paginacao['total'] ? ($semClienteTotal === 1 ? 'Sem cliente vinculado' : 'Nenhum tem cliente vinculado') : $semClienteTotal.' sem cliente vinculado' }}
                                · <button type="button"
                                        data-vincular-recorte="{{ json_encode(['grupo' => 'sem-cliente'] + \Illuminate\Support\Arr::only(array_filter($queryFiltros), ['busca', 'filtro', 'area', 'grau', 'tribunal', 'pasta', 'recencia'])) }}"
                                        data-vincular-total="{{ $semClienteTotal }}">Vincular em lote</button>
                            </span>
                        @endif
                    </span>
                </div>
            @endif
        @endif

        @if($listarPastas)
            @include('autenticado.processos._pastas')
        @elseif($modo === 'clientes')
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
            @include('autenticado.processos._tabela-processos', [
                'processos' => $processos,
                'ultimas' => $ultimas,
                'selecaoTodos' => $organizarSemPasta,
                'comPasta' => $organizarSemPasta,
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
     data-organizar="{{ $organizarSemPasta ? '1' : '' }}"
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
            {{-- No Sem pasta a ação principal é guardar na pasta; monitorar vira secundária e conta
                 só os não monitorados marcados (a seleção ali inclui os monitorados). --}}
            @if($organizarSemPasta)
                <button type="button" id="barra-lote-confirmar"
                        class="filtro-acao bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2 disabled:opacity-40 disabled:cursor-not-allowed">
                    Monitorar selecionados
                </button>
                <button type="button" id="barra-lote-pasta" aria-haspopup="dialog"
                        class="filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2"
                        style="background-color: var(--ui-action)">
                    Adicionar à pasta
                </button>
            @else
                <button type="button" id="barra-lote-confirmar"
                        class="filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2 disabled:opacity-40 disabled:cursor-not-allowed"
                        style="background-color: var(--ui-action)">
                    Monitorar selecionados
                </button>
            @endif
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
<script src="{{ asset('js/processos-pastas.js') }}?v={{ filemtime(public_path('js/processos-pastas.js')) }}" data-spa-init="iniciarProcessosPastas"></script>
@if($organizarSemPasta)
    <script src="{{ asset('js/processos-pasta-seletor.js') }}?v={{ filemtime(public_path('js/processos-pasta-seletor.js')) }}" data-spa-init="iniciarSeletorPasta"></script>
@endif
<script src="{{ asset('js/acervo-hibrido.js') }}?v={{ filemtime(public_path('js/acervo-hibrido.js')) }}"></script>

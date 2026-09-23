@php
    /**
     * Tela de resultado da BUSCA em tribunais — com o processamento rodando em cima dela.
     *
     * Toda consulta paga do produto termina numa tela reservada. A busca por CPF/CNPJ era a
     * exceção: aterrissava no acervo, onde a espera virava uma faixa espremida entre a oferta de
     * monitoramento e uma lista que já tinha 1219 linhas antes de o usuário clicar em nada.
     *
     * Aqui há UM assunto por tela: o que a busca trouxe daquele documento, e o que fazer com isso.
     * Enquanto o lote não fecha, o progresso ocupa o lugar da relação; quando fecha, o MESMO
     * endereço já é a relação selecionável — a virada é a recarga única do poll
     * (`proc-busca-{lote}` no sessionStorage), não um segundo estado desenhado no cliente.
     *
     * Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md §F10
     */
    $alvoSelecionado = $alvoSelecionado ?? null;
    $processos = $processos ?? collect();
    $ultimas = $ultimas ?? collect();
    $fontesDoLote = $fontesDoLote ?? [];
    $paginacao = $paginacao ?? ['total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1];
    $concluido = $concluido ?? false;
    $jaNoAcervo = $jaNoAcervo ?? 0;
    $erroLote = $erroLote ?? false;
    $precoVarredura = $precoVarredura ?? \App\Models\Processo::PRECO_VARREDURA;
    $totaisTopo = $totaisTopo ?? ['monitorados' => 0];
    // Query que sobrevive à paginação: sem `alvo` e `tab` o poll perde o tribunal da vez, e sem
    // `lote` a segunda página vira uma tela de busca sem busca.
    $queryBusca = array_filter([
        'alvo' => $alvoSelecionado['chave'] ?? '',
        'tab' => $tabBusca ?? '',
    ]);
@endphp

<div class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" id="processos-page" data-filtro="">

    {{-- ── HEADER ────────────────────────────────────────────────────────────────────────
         Faixa NAVY, a mesma âncora de `processos/index`, `processos/show` e do acervo. O título
         nomeia a PARTE, não a operação: quem chega aqui acabou de pagar para saber dos processos
         de um CPF/CNPJ, e "Busca em tribunais" sozinho não diz de quem.
         Spec: docs/plataforma/design-system/README.md §Faixa NAVY no cabeçalho da tela --}}
    <div class="rounded overflow-hidden mb-4">
        <div class="px-4 py-3 flex items-start justify-between gap-3 flex-wrap"
             style="background-color: var(--ui-action)">
            <div class="min-w-0">
                <h1 class="text-lg sm:text-xl font-bold text-white">
                    @if($alvoSelecionado)
                        Processos de {{ $alvoSelecionado['nome'] }}
                    @else
                        Busca em tribunais
                    @endif
                </h1>
                <p class="text-sm mt-0.5" style="color: #bfd4ec">
                    @if($alvoSelecionado)
                        <span class="font-mono">{{ $alvoSelecionado['documento'] }}</span>
                        <span aria-hidden="true" style="color: #7fa3cf">&middot;</span>
                    @endif
                    Busca em {{ count($fontesDoLote) }} {{ count($fontesDoLote) === 1 ? 'tribunal' : 'tribunais' }}
                    <span aria-hidden="true" style="color: #7fa3cf">&middot;</span>
                    <a href="{{ route('app.processos.acervo') }}" data-link
                       class="hover:underline transition-opacity hover:opacity-80"
                       style="color: #e8f0f9">&larr; Acervo de processos</a>
                </p>
            </div>

            {{-- Comprovante e retry moram na tela de lote, e é para lá que este link vai — o que a
                 spec de 2026-08-01 já dizia: o que a tela de consulta tem de exclusivo vira LINK,
                 não código portado. Só aparece com $concluido: antes disso não há comprovante
                 nenhum na tela de destino, e o botão sugeria uma ação que ainda não existe. --}}
            @if($concluido)
                <a href="{{ route('app.consulta.lote.show', $lote->id) }}" data-link
                   class="shrink-0 inline-flex items-center rounded border text-sm font-semibold px-4 py-2 hover:opacity-90"
                   style="border-color: #7fa3cf; color: #e8f0f9">
                    Comprovante da consulta
                </a>
            @endif
        </div>
    </div>

    {{-- A espera. O MESMO elemento (e os mesmos ids) da linha de base do monitoramento: dois
         markups para o mesmo estado divergiriam, e o primeiro a divergir seria o id de que o
         `processos.js` depende. Aqui ele é o conteúdo principal da tela, não um aviso ao lado
         de outra coisa. --}}
    @include('autenticado.processos._banner-progresso', [
        'bannerVisivel' => ! $concluido,
        'bannerLote' => $loteBusca ?? $lote->id,
        'bannerAlvo' => $alvoSelecionado['chave'] ?? null,
        'bannerTab' => $tabBusca ?? null,
        'bannerTitulo' => 'Buscando processos no tribunal…',
        'bannerDetalhe' => 'A relação aparece aqui assim que os tribunais responderem.',
    ])

    @if(! $concluido)
        {{-- O lugar VAZIO da relação, com a altura que ela vai ocupar. Sem ele a tela em curso é
             um card solto no topo de uma página em branco, o que lê como carregamento quebrado —
             e o usuário fecha a aba achando que perdeu o que acabou de pagar. --}}
        <div class="border border-gray-300 rounded overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-base font-semibold text-gray-900">Processos encontrados</span>
            </div>
            <div class="bg-white px-4 py-16 text-center">
                <p class="text-sm font-semibold text-gray-900">Ainda consultando os tribunais</p>
                <p class="text-sm text-gray-500 mt-1 max-w-md mx-auto leading-relaxed">
                    A relação aparece aqui sozinha — esta página se atualiza quando o último tribunal
                    responder. Pode fechar: o que já foi encontrado fica no seu acervo de qualquer
                    forma.
                </p>
            </div>
        </div>
    @else
        {{-- ═══ A relação, selecionável ═══
             Mesmo partial da lista do acervo (`_lista-processos`), pelo mesmo motivo que o grupo
             expandido usa: é dele que sai o `data-selecionar-processo` de que a barra de lote
             depende, e dois markups divergiriam justamente aí. --}}

        {{-- ═══ A relação continua no tribunal ═══
             No TOPO e com a compra na própria tela. Achado no lote 729 (TJGO, 2026-09-22): a
             origem declarou 1.946 páginas, a tela mostrou 15 processos e escondia a continuação
             num aviso de rodapé que mandava para OUTRA tela. Cada página é chamada PAGA —
             continuar é decisão explícita, nunca fan-out automático. --}}
        @foreach(($ofertasExpansao ?? []) as $i => $oferta)
            <div class="mb-4 rounded border border-gray-300 border-l-4 bg-white px-4 py-3"
                 style="border-left-color: var(--ui-tint-amber-text)">
                @if($oferta['em_andamento'])
                    <p class="text-sm font-semibold text-gray-900">{{ $oferta['fonte_nome'] }}: buscando mais páginas…</p>
                    <p class="text-sm text-gray-600 mt-0.5">Os processos aparecem nesta lista assim que o tribunal responder.</p>
                @else
                    <p class="text-sm font-semibold text-gray-900">
                        {{ $oferta['fonte_nome'] }}: o tribunal tem
                        {{ number_format($oferta['total_paginas'], 0, ',', '.') }} páginas de resultados
                        @if(! empty($oferta['itens_por_pagina']))
                            (até {{ $oferta['itens_por_pagina'] }} processos cada).
                        @endif
                    </p>
                    <div class="mt-3">
                        @include('autenticado.consulta.partials._expansao-paginas-oferta', [
                            'exp' => $oferta, 'expId' => 'exp-busca-'.$i,
                            'expFonte' => $oferta['fonte_nome'],
                        ])
                    </div>
                @endif
            </div>
        @endforeach

        <div class="border border-gray-300 rounded overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="text-base font-semibold text-gray-900">Processos encontrados</span>

                    @if($processos->contains(fn ($p) => ! $p->monitorado))
                        <label class="flex items-center gap-1.5 text-sm text-gray-500 cursor-pointer">
                            <input type="checkbox" id="check-todos-processos" class="cursor-pointer">
                            Selecionar os não monitorados
                        </label>
                    @endif
                </div>

                <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">
                    {{ $paginacao['total'] }}
                </span>
            </div>

            {{-- O resto da parte, que esta busca NÃO tocou. Sem esta linha o usuário conclui que a
                 parte só tem o que está aqui — e a tela de uma busca é o pior lugar para deixar
                 alguém achando que conhece a carteira inteira. --}}
            @if($jaNoAcervo > 0 && $alvoSelecionado)
                <div class="bg-white px-4 py-2 border-b border-gray-100">
                    <p class="text-sm text-gray-500">
                        {{ $jaNoAcervo }} {{ $jaNoAcervo === 1 ? 'outro processo desta parte já estava' : 'outros processos desta parte já estavam' }}
                        no seu acervo e não {{ $jaNoAcervo === 1 ? 'foi devolvido' : 'foram devolvidos' }} por esta busca.
                        <a href="{{ route('app.processos.acervo', ['alvo' => $alvoSelecionado['chave'], 'modo' => 'lista']) }}"
                           data-link class="font-semibold hover:underline" style="color: var(--ui-action)">
                            Ver todos no acervo</a>.
                    </p>
                </div>
            @endif

            @if($paginacao['total'] === 0)
                <div class="bg-white px-4 py-10 text-center">
                    <p class="text-sm font-semibold text-gray-900">
                        {{ $erroLote ? 'A consulta não chegou a responder' : 'Nenhum processo localizado' }}
                    </p>
                    <p class="text-sm text-gray-500 mt-1 max-w-md mx-auto leading-relaxed">
                        @if($erroLote)
                            Nada foi cobrado por esta tentativa. Você pode buscar de novo pelo mesmo
                            documento.
                        @else
                            Os tribunais consultados não têm processo em que este documento figure
                            como parte. Buscar em outro tribunal é uma nova consulta.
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

            @if($paginacao['total_pages'] > 1)
                <div class="px-4 py-3 border-t border-gray-300 bg-white flex items-center justify-between">
                    <span class="text-sm text-gray-500">
                        Mostrando {{ ($paginacao['page'] - 1) * $paginacao['per_page'] + 1 }}–{{ min($paginacao['page'] * $paginacao['per_page'], $paginacao['total']) }}
                        de {{ $paginacao['total'] }} processo(s)
                    </span>
                    <div class="flex gap-1">
                        @if($paginacao['page'] > 1)
                            <a href="{{ route('app.processos.busca', array_merge($queryBusca, ['loteId' => $lote->id, 'page' => $paginacao['page'] - 1])) }}"
                               data-link class="px-2 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 text-gray-700">&laquo;</a>
                        @endif
                        @for($pg = max(1, $paginacao['page'] - 2); $pg <= min($paginacao['total_pages'], $paginacao['page'] + 2); $pg++)
                            @if($pg == $paginacao['page'])
                                <span class="px-2 py-1 text-sm font-bold rounded text-white"
                                      style="background-color: var(--ui-action)">{{ $pg }}</span>
                            @else
                                <a href="{{ route('app.processos.busca', array_merge($queryBusca, ['loteId' => $lote->id, 'page' => $pg])) }}"
                                   data-link class="px-2 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 text-gray-700">{{ $pg }}</a>
                            @endif
                        @endfor
                        @if($paginacao['page'] < $paginacao['total_pages'])
                            <a href="{{ route('app.processos.busca', array_merge($queryBusca, ['loteId' => $lote->id, 'page' => $paginacao['page'] + 1])) }}"
                               data-link class="px-2 py-1 text-sm border border-gray-300 rounded hover:bg-gray-50 text-gray-700">&raquo;</a>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- Onde a relação continua. `tem_mais_paginas` é o aviso que mais vale numa carteira
             grande, e cada página seguinte é chamada PAGA — continuar é decisão explícita, nunca
             fan-out automático. --}}
        {{-- Fallback: a origem disse que há mais, mas não há o que VENDER aqui (teto da relação,
             página além do limite consultável). A oferta de verdade fica no topo. --}}
        @if(($temMaisPaginas ?? false) && empty($ofertasExpansao))
            <div class="mt-4 rounded border border-gray-300 border-l-4 bg-white px-4 py-3"
                 style="border-left-color: var(--ui-tint-amber-text)">
                <p class="text-sm font-semibold text-gray-900">A relação não terminou nesta página</p>
                <p class="text-sm text-gray-600 mt-0.5">
                    O tribunal indicou que há mais processos além da primeira página. Buscar o
                    restante é uma nova consulta cobrada —
                    <a href="{{ route('app.consulta.lote.show', $lote->id) }}" data-link
                       class="font-semibold hover:underline" style="color: var(--ui-action)">
                        continuar no comprovante da consulta</a>.
                </p>
            </div>
        @endif
    @endif
</div>

{{-- Barra de ação em lote. Só existe com relação na tela: barra de preço flutuando sobre uma
     espera ofereceria monitorar o que ainda não chegou. Mesmo markup e mesmos ids do acervo — quem
     lê é o `processos.js`. --}}
@if($concluido && $paginacao['total'] > 0)
    <div id="barra-lote" class="hidden fixed inset-x-0 bottom-0 z-40 border-t border-gray-300 bg-white px-4 py-3"
         style="box-shadow: 0 -4px 12px rgba(0,0,0,0.08)"
         data-preco-varredura="{{ $precoVarredura }}"
         data-varreduras-mes="{{ \App\Services\Monitoramento\PrecoMonitoramento::DIAS_DO_MES }}"
         data-monitorados="{{ $totaisTopo['monitorados'] }}"
         data-alvo-tipo="{{ $alvoSelecionado['tipo'] ?? '' }}"
         data-alvo-id="{{ $alvoSelecionado['id'] ?? '' }}">
        <div class="max-w-7xl mx-auto flex items-center justify-between gap-3 flex-wrap">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900" id="barra-lote-resumo"></p>
                <p class="text-sm text-gray-500 mt-0.5" id="barra-lote-detalhe"></p>
            </div>

            <div class="flex items-center gap-2">
                <select id="barra-lote-periodo"
                        class="text-sm border border-gray-300 rounded py-2 px-3 bg-white focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="">Automático</option>
                    @foreach(\App\Models\Processo::PERIODOS as $dias => $opt)
                        <option value="{{ $dias }}">{{ $opt['label'] }}{{ $opt['recomendado'] ? ' (recomendado)' : '' }}</option>
                    @endforeach
                </select>
                <button type="button" id="barra-lote-limpar"
                        class="filtro-acao bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2">
                    Limpar
                </button>
                <button type="button" id="barra-lote-confirmar"
                        class="filtro-acao text-white hover:opacity-90 rounded text-sm font-medium px-4 py-2 disabled:opacity-40 disabled:cursor-not-allowed"
                        style="background-color: var(--ui-action)">
                    Monitorar selecionados
                </button>
            </div>
        </div>
    </div>
@endif

@include('autenticado.processos._modais')
@include('autenticado.processos._modal-parar-monitoramento')
@include('autenticado.processos._modal-confirmar-monitoramento')
@include('autenticado.consulta.partials._expansao-paginas')
</div>

{{-- A reinicialização em navegação SPA vem do mapa `_spaScriptInitializers` em resources/js/spa.js
     (`/js/processos.js` → `initProcessosPage`), não de script inline. --}}
<script src="{{ asset('js/processos.js') }}?v={{ filemtime(public_path('js/processos.js')) }}"></script>

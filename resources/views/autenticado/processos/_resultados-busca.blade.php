@php
    $mostrarRelatorioBusca = true;
    $leituraFoco = true;
    $queryBusca = array_filter(['alvo' => $alvoSelecionado['chave'] ?? '', 'tab' => $tabBusca ?? '', 'recorte' => $recorteBusca ?? '']);
    // Pílulas da relação (2026-10-25): contadas sobre a relação inteira, sem o próprio recorte.
    $contagemRecorte = $contagemRecorte ?? [];
    $recorteAtual = $recorteBusca ?? '';
    $linkRecorte = fn (string $r) => route('app.processos.busca', array_filter(array_merge($queryBusca, ['loteId' => $lote->id, 'recorte' => $r])));
@endphp
<link rel="stylesheet" href="{{ asset('css/acervo-tabela.css') }}?v={{ filemtime(public_path('css/acervo-tabela.css')) }}">
@if(! ($vinculoExato ?? false))
    <p class="text-sm text-gray-600 mb-3">Relação pela janela desta consulta e de suas expansões. Buscas simultâneas podem compartilhar processos neste recorte.</p>
@endif
@if(! empty($fontesDoLote))
    <details class="mb-4 rounded border p-4" data-cobertura-executada
             style="background-color: var(--ui-surface); border-color: var(--ui-border-soft); color: var(--ui-text)">
        <summary class="cursor-pointer text-base font-semibold">Cobertura desta consulta · {{ count($fontesDoLote) }} fontes</summary>
        <p class="mt-3 text-sm">Resultados restritos às fontes e aos acervos consultados. Uma resposta vazia não comprova ausência de processos em outros tribunais ou sistemas.</p>
        <ul class="mt-3 space-y-3">
            @foreach($fontesDoLote as $fonteExecutada)
                <li class="border-t pt-3 text-sm break-words" style="border-color: var(--ui-border-soft)">
                    <p class="font-semibold">{{ $fonteExecutada['nome'] }} · {{ $fonteExecutada['rotulo'] }}</p>
                    @if($fonteExecutada['limite_contratado'] ?? null)
                        <p class="mt-1">Escopo contratado: {{ $fonteExecutada['limite_contratado'] }}</p>
                    @endif
                    @if($fonteExecutada['consultado_em'] ?? null)
                        <p>Data informada pela fonte: <time datetime="{{ $fonteExecutada['consultado_em'] }}">{{ \App\Support\HoraBr::de($fonteExecutada['consultado_em']) ?? $fonteExecutada['consultado_em'] }}</time></p>
                    @elseif($fonteExecutada['registrado_em'] ?? null)
                        <p>Atualização registrada pelo sistema: <time datetime="{{ $fonteExecutada['registrado_em'] }}">{{ \App\Support\HoraBr::de($fonteExecutada['registrado_em']) ?? $fonteExecutada['registrado_em'] }}</time></p>
                        <p>A fonte não informou data própria.</p>
                    @else
                        <p>Data da consulta não informada pela fonte.</p>
                    @endif
                    @foreach(($fonteExecutada['ressalvas'] ?? []) as $ressalva)
                        <p class="mt-1">{{ $ressalva }}</p>
                    @endforeach
                    @if(($fonteExecutada['estado'] ?? '') === 'parcial')
                        <p class="mt-1">A relação está incompleta. Confira os limites da origem e as opções de continuação disponíveis.</p>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="mt-3 text-sm">Certidões são complementos independentes. Esta busca não atesta ausência de antecedentes nem condenação criminal.</p>
    </details>
@endif
@if(! empty($alvoSelecionado['chave']))
    <div class="mb-4 rounded border p-4 text-sm" style="background-color: var(--ui-surface); border-color: var(--ui-border-soft); color: var(--ui-text)">
        <a href="{{ route('app.processos.relatorio-lote', ['alvo' => $alvoSelecionado['chave'], 'busca' => $lote->id]) }}"
           target="_blank" rel="noopener" class="inline-flex items-center font-semibold underline"
           style="min-height: 44px; color: var(--ui-action)">Baixar relatório desta busca (PDF)</a>
        <p>Até 40 processos por volume, com cobertura e ressalvas. O PDF inclui links para os demais volumes.</p>
        <a href="{{ route('app.consulta.nova', ['alvo' => $alvoSelecionado['chave']]) }}" data-link
           class="inline-flex items-center font-semibold underline" style="min-height: 44px; color: var(--ui-action)">
            Escolher certidões e outros complementos
        </a>
        <p>Seleção e orçamento separados para esta empresa ou pessoa. Uma certidão negativa não interrompe a busca de processos.</p>
    </div>
@endif
        {{-- ═══ A relação, selecionável ═══
             Mesmo partial da lista do acervo (`_lista-processos`), pelo mesmo motivo que o grupo
             expandido usa: é dele que sai o `data-selecionar-processo` de que a barra de lote
             depende, e dois markups divergiriam justamente aí. --}}

        {{-- ═══ A relação continua no tribunal ═══
             No TOPO e com a compra na própria tela. Achado no lote 729 (TJGO, 2026-09-22): a
             origem declarou 1.946 páginas, a tela mostrou 15 processos e escondia a continuação
             num aviso de rodapé que mandava para OUTRA tela. Cada página é chamada PAGA —
             continuar é decisão explícita, nunca fan-out automático. --}}
        @foreach(($concluido ? ($ofertasExpansao ?? []) : []) as $i => $oferta)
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

        <div class="border border-gray-300 rounded overflow-hidden" style="background-color: var(--ui-surface)">
            @if(($contagemRecorte['todos'] ?? 0) > 0)
                <nav class="acervo-faixas" aria-label="Recortar os processos encontrados">
                    @foreach(['' => 'Todos', 'novos' => 'Novos no acervo', 'nao_monitorados' => 'Não monitorados', 'monitorados' => 'Já monitorados'] as $chaveRecorte => $rotuloRecorte)
                        @php $nRecorte = $contagemRecorte[$chaveRecorte === '' ? 'todos' : $chaveRecorte] ?? 0; @endphp
                        @if($chaveRecorte === '' || $nRecorte > 0 || $recorteAtual === $chaveRecorte)
                            <a href="{{ $linkRecorte($chaveRecorte) }}" data-link data-no-active class="acervo-faixa" aria-current="{{ $recorteAtual === $chaveRecorte ? 'true' : 'false' }}">{{ $rotuloRecorte }} <strong>{{ $nRecorte }}</strong></a>
                        @endif
                    @endforeach
                </nav>
            @endif
            <div class="acervo-resumo">
                <span>
                    {{ $paginacao['total'] }} {{ $paginacao['total'] === 1 ? 'processo' : 'processos' }}@if(($contagemRecorte['novos'] ?? 0) > 0 && $recorteAtual === '') · {{ $contagemRecorte['novos'] }} {{ $contagemRecorte['novos'] === 1 ? 'novo' : 'novos' }} no seu acervo, primeiro na lista @endif
                </span>
                @if($processos->contains(fn ($p) => ! $p->monitorado))
                    <label>
                        <input type="checkbox" id="check-todos-processos" class="cursor-pointer">
                        Selecionar os não monitorados
                    </label>
                @endif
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
                        {{ ! $concluido ? 'Ainda consultando as fontes' : ($erroLote ? 'A consulta não chegou a responder' : 'Nenhum processo localizado nesta busca') }}
                    </p>
                    <p class="text-sm text-gray-500 mt-1 max-w-md mx-auto leading-relaxed">
                        @if(! $concluido)
                            Os resultados aparecem conforme as fontes respondem. A busca continua em segundo plano.
                        @elseif($erroLote)
                            Confira o desfecho e as opções de nova tentativa no comprovante da consulta.
                        @else
                            Nenhum processo disponível neste recorte. Confira os estados de cada fonte acima;
                            ausência de resposta não significa ausência de processos.
                        @endif
                    </p>
                </div>
            @else
                @include('autenticado.processos._tabela-processos', [
                    'processos' => $processos,
                    'ultimas' => $ultimas,
                    'mostrarRelatorioBusca' => true,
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

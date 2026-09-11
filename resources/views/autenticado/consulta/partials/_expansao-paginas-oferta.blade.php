{{-- Oferta de páginas restantes de uma relação paginada (hoje só o TJSP).

     A origem pagina e cada página é uma chamada cobrada, então o preço só é EXATO aqui: o total de
     páginas já veio na resposta da primeira consulta. Nada roda sem o confirm do modal
     (`_expansao-paginas.blade.php`, que o chamador precisa incluir na mesma página).
     Spec: docs/plataforma/camada-consultas/paginacao-sob-demanda.md

     Espera:
       $exp      — ['paginas', 'disponiveis', 'max_por_vez', 'itens_por_pagina',
                    'item_singular', 'item_plural', 'preco_pagina', 'preco_label', 'url']
       $expId    — prefixo único dos ids no documento (o input e o botão derivam dele)
       $expFonte — nome da origem, exibido no modal de confirmação
       $expIntro — (opcional) contexto adicional da origem --}}
@php
    $expIntro = $expIntro ?? null;
    $expDisponiveis = (int) $exp['disponiveis'];
    $expPaginas = (int) $exp['paginas'];
    $expItensPorPagina = (int) ($exp['itens_por_pagina'] ?? 25);
    $expItemSingular = $exp['item_singular'] ?? 'processo';
    $expItemPlural = $exp['item_plural'] ?? 'processos';
    $expPaginaLabel = $expDisponiveis === 1 ? 'página disponível' : 'páginas disponíveis';
@endphp
<section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm" aria-labelledby="{{ $expId }}-titulo">
    <div class="flex items-start gap-3">
        <span class="mt-0.5 inline-flex h-9 w-9 flex-none items-center justify-center rounded-lg" style="background-color:var(--ui-surface);color:var(--ui-action)" aria-hidden="true">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7h10M8 12h10M8 17h6M4 7h.01M4 12h.01M4 17h.01"/></svg>
        </span>
        <div class="min-w-0">
            <h4 id="{{ $expId }}-titulo" class="text-sm font-bold text-gray-900">Carregar mais resultados</h4>
            <p class="mt-1 text-sm leading-relaxed text-gray-600">
                <strong class="font-semibold text-gray-800">{{ $expDisponiveis }} {{ $expPaginaLabel }}</strong>
                · até {{ $expItensPorPagina }} {{ $expItensPorPagina === 1 ? $expItemSingular : $expItemPlural }} por página.
            </p>
        </div>
    </div>

    @if($expIntro)
        <p class="mt-3 text-sm leading-relaxed text-gray-600">
            {!! $expIntro !!}
        </p>
    @endif

    <p class="mt-3 rounded-lg px-3 py-2.5 text-sm leading-relaxed" style="background-color:var(--ui-surface-muted);color:var(--ui-text-soft)">
        Cada página é uma nova consulta cobrada. Escolha apenas as páginas necessárias.
        @if($expIntro)
        @elseif($exp['max_por_vez'] < $expDisponiveis)
            É possível carregar até {{ $exp['max_por_vez'] }} por vez.
        @endif
    </p>

    @if(($exp['paginas_fora_limite'] ?? 0) > 0)
        <p class="mt-2 text-sm leading-relaxed text-gray-500">
            A origem informou {{ $exp['total_paginas_origem'] }} páginas no total, mas sua API permite
            coletar somente as {{ $exp['total_paginas_consultaveis'] }} primeiras. As demais não serão cobradas.
        </p>
    @endif

    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[9rem_minmax(0,1fr)] sm:items-start">
        <div>
            <label for="{{ $expId }}" class="block text-sm font-semibold text-gray-700">Quantidade de páginas</label>
            <input type="number" id="{{ $expId }}"
                   value="{{ $expPaginas }}" min="1" max="{{ $exp['max_por_vez'] }}"
                   data-preco-pagina="{{ $exp['preco_pagina'] }}"
                   data-alvo-botao="{{ $expId }}-btn"
                   class="auth-control mt-1 h-11 w-full rounded-lg border border-gray-300 bg-white px-3 text-base font-semibold text-gray-900"
                   oninput="window.atualizarPrecoPaginas && window.atualizarPrecoPaginas(this)">
            <p class="mt-1 text-sm text-gray-500">{{ 'R$ '.number_format($exp['preco_pagina'], 2, ',', '.') }} por página</p>
        </div>
        <button type="button" id="{{ $expId }}-btn"
                data-expandir-url="{{ $exp['url'] }}"
                data-expandir-preco="{{ $exp['preco_label'] }}"
                data-expandir-paginas="{{ $expPaginas }}"
                data-expandir-preco-pagina="{{ $exp['preco_pagina'] }}"
                data-expandir-disponiveis="{{ $expDisponiveis }}"
                data-expandir-itens-pagina="{{ $expItensPorPagina }}"
                data-expandir-item-singular="{{ $expItemSingular }}"
                data-expandir-item-plural="{{ $expItemPlural }}"
                data-expandir-fonte="{{ $expFonte }}"
                data-expandir-input="{{ $expId }}"
                class="auth-control inline-flex min-h-11 w-full items-center justify-center rounded-lg px-4 py-2.5 text-sm font-bold text-white shadow-sm transition hover:opacity-90 sm:mt-5"
                style="background-color:var(--ui-action)"
                onclick="window.expandirPaginasConsulta && window.expandirPaginasConsulta(this)">
            {{ $expPaginas === 1 ? 'Carregar 1 página' : 'Carregar '.$expPaginas.' páginas' }} — {{ $exp['preco_label'] }}
        </button>
    </div>

</section>

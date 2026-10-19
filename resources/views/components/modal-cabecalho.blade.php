@props([
    'titulo' => '',
    // Rótulo em caixa-alta pequena ACIMA do título — quando o título é o OBJETO da decisão
    // (nº do processo, "2 fontes com falha") e a ação vai no rótulo.
    'rotulo' => null,
    'subtitulo' => null,
    // Expressão JS do X. Sem ela e sem `fecharId`, o X não aparece.
    'fechar' => null,
    // Id do X, para telas cujo JS liga o handler por `getElementById`.
    'fecharId' => null,
    // `id` do título (alvo do `aria-labelledby` da caixa).
    'tituloId' => null,
    // Alça de folha no celular. Só faz sentido em modal que encosta na base da tela.
    'alca' => true,
])

{{-- ═══ Cabeçalho CANÔNICO de modal (2026-09-29) ═══
     Espelho do "Cotar monitoramento" (`public/js/monitorar-do-card.js`): faixa navy, título
     18px (20px do `sm` para cima), rótulo opcional em caixa-alta, X de 44px com borda. Fonte
     única do visual: o `x-modal-painel` usa esta peça, e todo modal montado à mão também —
     cabeçalho copiado por tela é como os modais tinham acabado cada um de um jeito.

     CSS próprio porque as medidas (44px, 18/20px) não existem todas como utilitária compilada, e
     classe ausente falha em silêncio. `.mc-caixa` arredonda a caixa (folha no celular: 16px só em
     cima; 12px nos quatro cantos do `sm` para cima); `.mc-caixa--centro` para caixa que também
     fica centralizada no celular. --}}
<x-modal-cabecalho-estilos />
<div {{ $attributes->merge(['class' => 'mc-topo'.($alca ? '' : ' mc-topo--sem-alca')]) }}>
    @if($alca)<span class="mc-alca" aria-hidden="true"></span>@endif
    <div class="mc-linha">
        <div class="min-w-0">
            @if($rotulo)<p class="mc-rotulo">{{ $rotulo }}</p>@endif
            <h2 @if($tituloId) id="{{ $tituloId }}" @endif class="mc-titulo">{{ $titulo }}@isset($chip) {{ $chip }}@endisset</h2>
            @if($subtitulo)<p class="mc-subtitulo">{{ $subtitulo }}</p>@endif
            {{ $slot }}
        </div>
        @if($fechar || $fecharId)
            <button type="button" @if(request()->is('app/admin*')) data-admin-button="icon" @endif @if($fecharId) id="{{ $fecharId }}" @else onclick="{{ $fechar }}" @endif
                    aria-label="Fechar" class="mc-x">
                <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/>
                </svg>
            </button>
        @endif
    </div>
</div>

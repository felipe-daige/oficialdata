@props([
    // 'principal'  — branca sólida. É a ação que a tela existe para executar; sobre o navy o
    //                sólido claro é o que mais contrasta, então a hierarquia INVERTE em relação
    //                ao corpo da página (lá a principal é navy sobre branco).
    // 'secundaria' — contorno claro translúcido. Tudo o mais que mora na faixa.
    'variante' => 'secundaria',
    // Com `href` sai `<a data-link>` (navegação SPA); sem ele, `<button type="button">`.
    'href' => null,
])

{{-- ═══ Ação dentro da faixa navy do cabeçalho ═══
     Os dois únicos desenhos de botão que a faixa aceita, num lugar só. Antes cada tela colava o
     par de `style` inline: `processos/index`, o acervo, os prazos, o detalhe do processo, o painel
     do monitoramento e os cálculos tinham SEIS cópias das mesmas duas regras — e elas já haviam
     divergido (peso 700 em umas, herdado em outras; `text-xs sm:text-sm` contra `text-sm`).

     ⚠️ `px-*` não entra aqui: `.auth-ui .auth-control` declara `padding: 0 1rem` fora de @layer e
     vence qualquer utilitária de padding. Idem para o tamanho de fonte — quem escrevia
     `text-xs sm:text-sm` no botão da faixa estava escrevendo classe morta.
     Spec: docs/plataforma/design-system/README.md §Faixa NAVY no cabeçalho da tela --}}
@php
    // 🔴 Cor por CLASSE, não por `style=` inline. O desenho era escrito inline
    // (`background-color: #ffffff; color: #1e4679`) e o modo escuro tem catchers genéricos que
    // casam justamente essa SUBSTRING (`.auth-ui [style*="background-color: #ffffff"]`). Havia uma
    // regra de par para preservar a ação clara sobre a faixa azul, mas quando o catcher genérico
    // ganhou `:not(.fonte-opt-logo)...` de guarda ele passou a vencer o par por especificidade
    // (0,6,0 contra 0,4,0) — e a ação PRINCIPAL virava um bloco escuro dentro da faixa azul, em
    // todas as telas da faixa (cálculos, processos, acervo, prazos, monitoramento).
    // Sem hex no `style`, nenhum catcher alcança o botão e o tema é decidido pela classe.
    // Desenho das duas variantes: `resources/css/dark-theme.css` §Faixa NAVY.
    $classe = 'auth-control faixa-acao inline-flex items-center justify-center gap-2 rounded text-sm whitespace-nowrap transition-opacity hover:opacity-90 '
        .($variante === 'principal' ? 'faixa-acao--principal' : 'faixa-acao--secundaria');

    // `style` do chamador continua valendo para ajuste pontual — e sai do bag para não render dois
    // atributos `style` no mesmo elemento (o navegador ignora o 2º).
    $estilo = trim((string) $attributes->get('style'), '; ');
    $atributos = $attributes->except('style');
@endphp

@if($href)
    <a href="{{ $href }}" data-link {{ $atributos->merge(['class' => $classe]) }} @if($estilo) style="{{ $estilo }}" @endif>
        {{ $slot }}
    </a>
@else
    <button type="button" {{ $atributos->merge(['class' => $classe]) }} @if($estilo) style="{{ $estilo }}" @endif>
        {{ $slot }}
    </button>
@endif

{{--
    A espera de processos — hoje uma casca fina sobre `<x-progresso-card>`.

    O desenho e o comportamento saíram daqui em 2026-09-07 para o componente do design system, que
    serve os 10 destinos assíncronos do produto. Este arquivo continua existindo porque as três
    telas de processos (`index`, `show`, `busca`) o incluem com os mesmos parâmetros de sempre, e
    porque ele é quem sabe traduzir os `data-attributes` do poll do `processos.js`.

    Spec do componente: docs/plataforma/design-system/progresso-card.md
    Spec da feature:    docs/produtos/monitoramento-processos/espera-fora-do-modal.md
--}}
@php
    // 🔴 Os data-attributes NÃO podem ser `@if` dentro da tag do componente — diretiva na lista de
    // atributos de um <x-componente> impede o Blade de compilar a tag (ela vai pra página como
    // texto literal). Eles são o gatilho do poll, então só existem quando há espera de verdade:
    // cartão escondido perguntando "já chegou?" a cada 1,5s é requisição por nada.
    $bannerDados = ($bannerVisivel ?? false) ? array_filter([
        'lote' => $bannerLote ?? null,
        'alvo' => $bannerAlvo ?? null,
        'ids' => $bannerIds ?? null,
        'tab' => $bannerTab ?? null,
    ]) : [];
@endphp
@if(($bannerVisivel ?? false) && ! empty($bannerIds))
    <nav class="processos-trilha" aria-label="Etapas da busca do processo">
        <span><b aria-hidden="true">✓</b> Busca</span><span><b aria-hidden="true">✓</b> Revisão</span><span aria-current="step"><b>3</b> Resultados</span>
    </nav>
@endif
<x-progresso-card
    prefixo="banner-progresso"
    :titulo="$bannerTitulo ?? 'Consultando o tribunal…'"
    :detalhe="$bannerDetalhe ?? 'Pode deixar esta página aberta — ela se atualiza sozinha.'"
    :class="($bannerVisivel ?? false) ? '' : 'hidden'"
    :dados="$bannerDados"
/>

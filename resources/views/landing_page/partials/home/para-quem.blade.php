@php
    // "Para quem" como faixa logo abaixo do topo (Felipe, 09/12/2026, no molde da Meta Tech): rótulo e
    // quatro públicos com link, sem cards nem imagens. Advogado primeiro, imobiliária depois; o
    // contador fica só com o link para a área fiscal. Entra na primeira tela junto com o topo.
    $publicos = [
        ['Advocacia', route('solucoes.vertical', ['vertical' => 'advogados']), 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z'],
        ['Imobiliárias', route('solucoes.vertical', ['vertical' => 'imobiliarias']), 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7'],
        ['Crédito e cobrança', route('solucoes.ferramenta', ['ferramenta' => 'investigacao']), 'M3 7h18v10H3ZM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5ZM6 10v4M18 10v4'],
        ['Empresas e consultorias', route('solucoes.ferramenta', ['ferramenta' => 'relatorios']), 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1'],
    ];
@endphp
<nav class="faixa-publicos" id="para-quem" aria-label="Para quem é a OficialData" data-faixa-publicos>
    <div class="wrap faixa-publicos__in">
        <span class="faixa-publicos__rotulo">Feita para quem precisa decidir</span>
        <ul class="faixa-publicos__lista">
            @foreach ($publicos as [$titulo, $href, $icone])
                <li><a href="{{ $href }}" data-publico><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone }}" /></svg>{{ $titulo }}</a></li>
            @endforeach
        </ul>
        <a class="faixa-publicos__contador" href="{{ route('solucoes.vertical', ['vertical' => 'contadores']) }}">É contador? Área fiscal <span aria-hidden="true">→</span></a>
    </div>
</nav>

@php
    // "Feita para quem precisa decidir" como letreiro escuro logo abaixo do topo (Felipe, 09/12/2026):
    // oito públicos passando devagar em loop, sem contabilidade (o contador saiu da vitrine no mesmo
    // dia). A lista vem duas vezes para o loop não ter emenda; a cópia fica fora do leitor de tela e
    // do Tab. Para no hover e fica parada com movimento reduzido. Os públicos com página própria levam a
    // ela (`PaginasPublico`); veículos segue para a categoria da home.
    $home = route('home');
    $publicos = [
        ['Advocacia', route('publico', ['publico' => 'advocacia']), 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z', 'Advocacia'],
        ['Imobiliárias', route('publico', ['publico' => 'imobiliarias']), 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7', 'Imobiliárias'],
        ['Crédito e cobrança', route('publico', ['publico' => 'credito-e-cobranca']), 'M3 7h18v10H3ZM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5ZM6 10v4M18 10v4', 'Crédito e cobrança'],
        ['Bancos e fintechs', route('publico', ['publico' => 'credito-e-cobranca']), 'M3 21h18M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 10h18M12 3l9 5H3Z'],
        ['Empresas e consultorias', route('publico', ['publico' => 'empresas']), 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1', 'Empresas'],
        ['Mercado automotivo', $home.'#cat-veiculos', 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2'],
        ['Construtoras', route('publico', ['publico' => 'imobiliarias']), 'M4 21V5h4v16M8 7h12l-3 3M17 7v7M2 21h20'],
        ['Licitações', route('publico', ['publico' => 'empresas']), 'M9 3h6v3H9ZM7 4.5H5V21h14V4.5h-2M8.5 13l2.5 2.5 4.5-5'],
    ];
@endphp
<nav class="faixa-publicos" id="para-quem" aria-label="Para quem é a OficialData" data-faixa-publicos>
    <span class="faixa-publicos__rotulo">Feita para quem <br> precisa decidir</span>
    <div class="faixa-publicos__janela">
        <div class="faixa-publicos__trilho">
            @foreach ([false, true] as $copia)
                <ul class="faixa-publicos__lista" data-faixa-lista @if ($copia) aria-hidden="true" @endif>
                    @foreach ($publicos as $publico)
                        @php
                            [$titulo, $href, $icone] = $publico;
                            $rotuloCelular = $publico[3] ?? null;
                        @endphp
                        <li @if (!$copia && $rotuloCelular) data-publico-principal @endif><a href="{{ $href }}" data-publico @if ($copia) tabindex="-1" @endif><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone }}" /></svg>@if ($rotuloCelular && $rotuloCelular !== $titulo)<span data-publico-rotulo-desktop>{{ $titulo }}</span><span data-publico-rotulo-celular>{{ $rotuloCelular }}</span>@else{{ $titulo }}@endif</a></li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </div>
</nav>

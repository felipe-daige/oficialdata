@php
    // Ordem de comunicação (decisão de 2026-09-30): advocacia primeiro, imobiliária depois,
    // contabilidade por último. Quem tem página própria leva a ela; o resto abre a busca do
    // catálogo da home já filtrada (`data-termo-catalogo`, tratado em public/js/home-ao-vivo.js).
    // Os termos foram conferidos contra o catálogo público: todos devolvem fontes.
    $publicos = [
        [
            'titulo' => 'Advocacia',
            'texto' => 'Acompanhe processos e organize os prazos do escritório.',
            'href' => route('solucoes.vertical', ['vertical' => 'advogados']),
            'arte' => '<path d="M32 12v37M17 50h30M23 55h18M14 21h36"/><circle cx="32" cy="15" r="4" fill="var(--surface)"/><path d="m15 23-7 16h14l-7-16Zm34 0-7 16h14l-7-16Z" fill="currentColor" fill-opacity=".1"/><path d="M8 39a7 7 0 0 0 14 0m20 0a7 7 0 0 0 14 0"/><path d="m12 12 2 2m38-2-2 2" opacity=".5"/>',
        ],
        [
            'titulo' => 'Imobiliárias',
            'texto' => 'Confira a matrícula e as certidões antes da negociação.',
            'href' => route('solucoes.vertical', ['vertical' => 'imobiliarias']),
            'arte' => '<path d="m8 30 20-17 20 17M13 27v27h28V27"/><path d="M24 54V40h9v14M21 29h6v6h-6z" fill="currentColor" fill-opacity=".1"/><path d="M40 11h11v13M45 16h2M45 21h2" opacity=".5"/><circle cx="48" cy="39" r="7" fill="var(--surface)"/><path d="M48 46v10m0-3h5m-5-4h3"/>',
        ],
        [
            'titulo' => 'Empresas e consultores',
            'texto' => 'Avalie clientes, fornecedores e parceiros antes de fechar negócio.',
            'href' => route('solucoes.ferramenta', ['ferramenta' => 'relatorios']),
            'arte' => '<path d="M8 22h40v28H8z" fill="currentColor" fill-opacity=".1"/><path d="M8 22h40v28H8zM21 22v-6a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v6"/><path d="M8 33h40M25 33v4h6v-4" opacity=".5"/><circle cx="48" cy="46" r="10" fill="var(--surface)"/><path d="m43 49 4-4 3 2 4-5m0 0h-3m3 0v3"/>',
        ],
        [
            'titulo' => 'Investigadores e detetives',
            'texto' => 'Encontre bens e vínculos entre pessoas e empresas.',
            'href' => route('solucoes.ferramenta', ['ferramenta' => 'investigacao']),
            'arte' => '<path d="m14 20 14-6m-14 6 8 14m6-20-6 20" opacity=".5"/><circle cx="14" cy="20" r="4" fill="var(--surface)"/><circle cx="28" cy="14" r="4" fill="var(--surface)"/><circle cx="22" cy="34" r="4" fill="var(--surface)"/><circle cx="38" cy="34" r="12" fill="var(--surface)"/><circle cx="38" cy="34" r="12" fill="currentColor" fill-opacity=".1"/><path d="m47 43 9 9"/><circle cx="38" cy="31" r="3"/><path d="M32 40a6 6 0 0 1 12 0"/>',
        ],
        [
            'titulo' => 'Despachantes e seguradoras',
            'texto' => 'Encontre veículos de pessoas e empresas e confira pendências.',
            'termo' => 'veículo',
            'arte' => '<path d="M6 44v-8l6-11h22l9 11h7a4 4 0 0 1 4 4v4z" fill="currentColor" fill-opacity=".1"/><path d="M6 44v-8l6-11h22l9 11h7a4 4 0 0 1 4 4v4H6ZM6 36h37M22 25v11" /><circle cx="16" cy="45" r="5" fill="var(--surface)"/><circle cx="42" cy="45" r="5" fill="var(--surface)"/><path d="M46 8l8 3v6c0 5-3 8-8 10-5-2-8-5-8-10v-6z" fill="var(--surface)"/><path d="m43 16 2 2 4-4" opacity=".7"/>',
        ],
        [
            'titulo' => 'Bancos, financeiras e cobrança',
            'texto' => 'Analise crédito e garantias e localize bens do devedor.',
            'termo' => 'protesto',
            'arte' => '<path d="M8 24 30 12l22 12z" fill="currentColor" fill-opacity=".1"/><path d="M8 24 30 12l22 12H8ZM8 50h44M10 54h40"/><path d="M15 29v16M25 29v16M35 29v16M45 29v16" opacity=".5"/><circle cx="48" cy="44" r="9" fill="var(--surface)"/><circle cx="48" cy="44" r="5"/>',
        ],
        [
            'titulo' => 'Agronegócio e cooperativas',
            'texto' => 'Consulte o imóvel rural no CAR, no SIGEF e no CCIR.',
            'termo' => 'rural',
            'arte' => '<path d="M6 52h52"/><path d="M12 52l7-13M24 52l3-13M40 52l-3-13M52 52l-7-13M10 45h44" opacity=".5"/><path d="M32 39V22"/><path d="M32 28c-7 0-11-4-11-10 7 0 11 4 11 10Zm0-4c0-7 4-12 12-12 0 7-5 12-12 12Z" fill="currentColor" fill-opacity=".1"/><circle cx="12" cy="14" r="4" opacity=".5"/>',
        ],
        [
            'titulo' => 'Construtoras e incorporadoras',
            'texto' => 'Faça a due diligence do terreno e do vendedor.',
            'termo' => 'imóvel',
            'arte' => '<path d="M16 54V12M10 14h40M10 12h12v6H10zM16 12 22 6l6 6" /><path d="M44 14v10m-3 0h6v3a3 3 0 0 1-6 0" opacity=".7"/><path d="M30 32h22v22H30z" fill="currentColor" fill-opacity=".1"/><path d="M30 32h22v22H30zM35 38h3m6 0h3m-12 6h3m6 0h3m-8 10v-5h4v5" /><path d="M6 54h52" opacity=".5"/>',
        ],
        [
            'titulo' => 'Fornecedores de licitação',
            'texto' => 'Reúna as certidões negativas pedidas na habilitação.',
            'termo' => 'CND',
            'arte' => '<path d="M12 12h30v42H12z" fill="currentColor" fill-opacity=".1"/><path d="M12 12h30v42H12z"/><rect x="21" y="8" width="12" height="7" rx="2" fill="var(--surface)"/><path d="M18 24h18M18 31h18M18 38h9" opacity=".5"/><circle cx="44" cy="44" r="10" fill="var(--surface)"/><path d="m40 44 3 3 5-6"/><path d="m39 52-2 6 4-2 3 3 1-6" opacity=".6"/>',
        ],
        [
            'titulo' => 'Contabilidade',
            'texto' => 'Confira a situação fiscal dos clientes e analise arquivos SPED e XML.',
            'href' => route('solucoes.vertical', ['vertical' => 'contadores']),
            'arte' => '<path d="M32 53H12V11h25l9 9v7M36 11v11h10M19 22h9M19 29h14M19 36h8M19 43h6"/><rect x="31" y="29" width="23" height="27" rx="4" fill="var(--surface)"/><path d="M36 35h13v5H36z" fill="currentColor" fill-opacity=".1"/><path d="M37 45h2m7 0h2m-11 5h2m7 0h2"/>',
        ],
    ];
@endphp

<section class="sec sec--who" aria-labelledby="para-quem-titulo"><div class="wrap">
    <div class="sec__head"><h2 id="para-quem-titulo">Para quem a OficialData foi feita?</h2></div>
    <ul class="publicos">
        @foreach ($publicos as $publico)
            <li class="publico">
                <div class="publico__arte" aria-hidden="true"><svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $publico['arte'] !!}</svg></div>
                <h3>{{ $publico['titulo'] }}</h3>
                <p>{{ $publico['texto'] }}</p>
                @isset($publico['href'])
                    <a class="link publico__link" href="{{ $publico['href'] }}">Explorar<span class="sr-only">: {{ $publico['titulo'] }}</span> <span aria-hidden="true">→</span></a>
                @else
                    <a class="link publico__link" href="#fontes-home" data-termo-catalogo="{{ $publico['termo'] }}">Ver fontes<span class="sr-only"> para {{ mb_strtolower($publico['titulo']) }}</span> <span aria-hidden="true">→</span></a>
                @endisset
            </li>
        @endforeach
    </ul>
</div></section>

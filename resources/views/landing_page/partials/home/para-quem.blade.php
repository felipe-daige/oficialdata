@php
    // "Para quem precisa decidir" (09/12/2026): quatro públicos de quem investiga antes de decidir,
    // cada um com a imagem gerada por IA (gpt-image-2, prompts em
    // assets-privados/criativos/landing-home-2026-12/para-quem/) e uma frase curta. Advogado
    // primeiro, imobiliária depois; o contador sai da home e ganha só o link para a área fiscal.
    $publicos = [
        ['titulo' => 'Advocacia', 'texto' => 'Bens e processos da parte contrária, antes e durante a ação.', 'imagem' => 'advogados', 'href' => route('solucoes.vertical', ['vertical' => 'advogados'])],
        ['titulo' => 'Imobiliárias', 'texto' => 'Matrícula, dono e débitos antes de fechar negócio.', 'imagem' => 'imoveis', 'href' => route('solucoes.vertical', ['vertical' => 'imobiliarias'])],
        ['titulo' => 'Crédito e cobrança', 'texto' => 'Onde está o devedor e o que ele tem.', 'imagem' => 'investigacao', 'href' => route('solucoes.ferramenta', ['ferramenta' => 'investigacao'])],
        ['titulo' => 'Empresas e consultorias', 'texto' => 'Clientes e fornecedores conferidos antes de assinar.', 'imagem' => 'empresas', 'href' => route('solucoes.ferramenta', ['ferramenta' => 'relatorios'])],
    ];
@endphp
<section class="sec sec--who" id="para-quem" aria-labelledby="para-quem-titulo"><div class="wrap">
    <div class="sec__head"><h2 id="para-quem-titulo">Para quem precisa decidir</h2></div>
    <ul class="publicos" data-publicos>
        @foreach ($publicos as $publico)
            @php($base = asset('images/landing/home/para-quem/'.$publico['imagem']))
            <li class="publico">
                <div class="publico__midia">
                    <img src="{{ $base }}-640.webp" srcset="{{ $base }}-640.webp 640w, {{ $base }}-960.webp 960w" sizes="(min-width: 1180px) 24vw, (min-width: 640px) 47vw, 95vw" width="960" height="640" alt="" loading="lazy" decoding="async">
                </div>
                <div class="publico__corpo">
                    <h3><a class="publico__link" href="{{ $publico['href'] }}">{{ $publico['titulo'] }}</a></h3>
                    <span class="publico__seta" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    <p>{{ $publico['texto'] }}</p>
                </div>
            </li>
        @endforeach
    </ul>
    <p class="para-quem__contador">É contador? <a href="{{ route('solucoes.vertical', ['vertical' => 'contadores']) }}">Veja a área fiscal <span aria-hidden="true">→</span></a></p>
</div></section>

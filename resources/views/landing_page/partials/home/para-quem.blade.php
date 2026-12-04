@php
    // "Para quem a OficialData foi feita?": seis grupos de público, cada um com uma imagem gerada
    // por IA (gpt-image-2, prompts em assets-privados/criativos/landing-home-2026-12/para-quem/) e
    // uma frase curta. Ordem de comunicação: advogado primeiro, imobiliária depois, contador por
    // último. Quem não tem página própria leva à busca do catálogo da home já filtrada
    // (`data-termo-catalogo`, tratado em public/js/home-ao-vivo.js); o termo devolve fontes.
    $publicos = [
        ['titulo' => 'Advogados e escritórios', 'texto' => 'Processos, prazos e certidões de pessoas e empresas.', 'imagem' => 'advogados', 'href' => route('solucoes.vertical', ['vertical' => 'advogados'])],
        ['titulo' => 'Imobiliárias, construtoras e agro', 'texto' => 'Matrícula, certidões e imóvel rural antes do negócio.', 'imagem' => 'imoveis', 'href' => route('solucoes.vertical', ['vertical' => 'imobiliarias'])],
        ['titulo' => 'Empresas, consultores e licitantes', 'texto' => 'Avalie clientes e fornecedores e reúna certidões para licitar.', 'imagem' => 'empresas', 'href' => route('solucoes.ferramenta', ['ferramenta' => 'relatorios'])],
        ['titulo' => 'Investigação e cobrança', 'texto' => 'Bens, vínculos e protestos para detetives, bancos e financeiras.', 'imagem' => 'investigacao', 'href' => route('solucoes.ferramenta', ['ferramenta' => 'investigacao'])],
        ['titulo' => 'Despachantes e seguradoras', 'texto' => 'Veículos de pessoas e empresas e suas restrições.', 'imagem' => 'veiculos', 'termo' => 'veículo'],
        ['titulo' => 'Contadores', 'texto' => 'Situação fiscal dos clientes e análise de SPED e XML.', 'imagem' => 'contadores', 'href' => route('solucoes.vertical', ['vertical' => 'contadores'])],
    ];
@endphp
<section class="sec sec--who" aria-labelledby="para-quem-titulo"><div class="wrap">
    <div class="sec__head"><h2 id="para-quem-titulo">Para quem a OficialData foi feita?</h2></div>
    <ul class="publicos" data-publicos>
        @foreach ($publicos as $publico)
            @php($base = asset('images/landing/home/para-quem/'.$publico['imagem']))
            <li class="publico">
                <div class="publico__midia">
                    <img src="{{ $base }}-640.webp" srcset="{{ $base }}-640.webp 640w, {{ $base }}-960.webp 960w" sizes="(min-width: 1180px) 380px, (min-width: 640px) 46vw, 92vw" width="960" height="640" alt="" loading="lazy" decoding="async">
                </div>
                <div class="publico__corpo">
                    <h3>
                        @isset($publico['href'])
                            <a class="publico__link" href="{{ $publico['href'] }}">{{ $publico['titulo'] }}</a>
                        @else
                            <a class="publico__link" href="#fontes-home" data-termo-catalogo="{{ $publico['termo'] }}">{{ $publico['titulo'] }}</a>
                        @endisset
                    </h3>
                    <span class="publico__seta" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    <p>{{ $publico['texto'] }}</p>
                </div>
            </li>
        @endforeach
    </ul>
</div></section>

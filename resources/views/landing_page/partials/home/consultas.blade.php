@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    $assuntos = [
        [
            'titulo' => 'Pessoas e empresas',
            'icone' => 'M15 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a7 7 0 0 1 14 0v2Z',
            'exemplos' => [
                'cadastro_pf' => 'Situação do CPF',
                'cadastro' => 'Cadastro do CNPJ',
                'participacao_societaria' => 'Participações societárias',
            ],
        ],
        [
            'titulo' => 'Imóveis e veículos',
            'icone' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
            'exemplos' => [
                'pesquisa_previa_bens' => 'Matrículas por CPF ou CNPJ',
                'registradores_certidao_onus' => 'Ônus do imóvel',
                'historico_veicular' => 'Veículos por CPF ou CNPJ',
            ],
        ],
        [
            'titulo' => 'Processos judiciais',
            'icone' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
            'exemplos' => [
                'tjsp_esaj_primeiro_grau' => 'Processos no TJSP',
                'tjsp_esaj_segundo_grau' => 'Recursos de 2º grau no TJSP',
                'certidao_trf' => 'Certidões da Justiça Federal',
            ],
        ],
        [
            'titulo' => 'Dívidas e certidões',
            'icone' => 'M3 6h18v13H3ZM3 10h18m-5 5h2',
            'exemplos' => [
                'protestos' => 'Protestos em cartório',
                'pgfn_devedores' => 'Dívida ativa da União',
                'cnd_federal' => 'Certidão fiscal federal',
            ],
        ],
    ];
@endphp

<section class="sec consultas-home" aria-labelledby="consultas-home-titulo">
    <div class="wrap">
        <div class="sec__head">
            <h2 id="consultas-home-titulo">Você poderá consultar</h2>
        </div>
        <div class="consultas-home__lista">
            @foreach ($assuntos as $assunto)
                @php($exemplos = array_intersect_key($assunto['exemplos'], $porChave))
                @continue(empty($exemplos))
                <article class="consultas-home__card">
                    <div class="consultas-home__cab">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $assunto['icone'] }}" /></svg>
                        <h3>{{ $assunto['titulo'] }}</h3>
                    </div>
                    <ul>@foreach ($exemplos as $exemplo)<li>{{ $exemplo }}</li>@endforeach</ul>
                </article>
            @endforeach
        </div>
        <a class="btn btn--primary" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Ver todas as consultas e preços <span aria-hidden="true">→</span></a>
    </div>
</section>

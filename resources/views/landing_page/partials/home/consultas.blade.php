@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    $assuntos = [
        [
            'titulo' => 'Pessoas físicas',
            'uso' => 'Validação cadastral',
            'icone' => 'M15 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a7 7 0 0 1 14 0v2Z',
            'exemplos' => [
                'cadastro_pf' => 'Situação do CPF',
                'quitacao_eleitoral' => 'Quitação eleitoral no TSE',
                'obito_registro' => 'Registro de óbito',
                'certidao_obito' => 'Certidão de óbito',
            ],
        ],
        [
            'titulo' => 'Empresas e sócios',
            'uso' => 'Análise de fornecedores',
            'icone' => 'M3 21h18M5 21V3h11v18m0-12h4v12M8 7h5M8 11h5M8 15h5',
            'exemplos' => [
                'cadastro' => 'Situação do CNPJ',
                'participacao_societaria' => 'Participações societárias',
                'jucesp_documentos' => 'Atos e contratos na JUCESP',
                'jucesp_nire_socio' => 'Empresas do sócio em SP',
            ],
        ],
        [
            'titulo' => 'Veículos e patrimônio',
            'uso' => 'Pesquisa de bens',
            'icone' => 'M3 16v-5l2-6h14l2 6v5H3Zm1-5h16M6 16v3m12-3v3M6 13h2m8 0h2',
            'exemplos' => [
                'historico_veicular' => 'Veículos por CPF ou CNPJ',
                'inpi_marcas_titular' => 'Marcas no INPI por titular',
                'bcb_valores_receber' => 'Valores a receber (BCB)',
            ],
        ],
        [
            'titulo' => 'Processos e certidões',
            'uso' => 'Diligências jurídicas',
            'icone' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
            'exemplos' => [
                'tjsp_esaj_primeiro_grau' => 'Processos no TJSP (1º grau)',
                'tjsp_esaj_segundo_grau' => 'Recursos no TJSP (2º grau)',
                'certidao_tjsp_civel' => 'Distribuição cível em SP',
                'certidao_trf' => 'Certidões da Justiça Federal',
            ],
        ],
        [
            'titulo' => 'Imóveis e cartórios',
            'uso' => 'Negociação de imóveis',
            'icone' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
            'exemplos' => [
                'pesquisa_previa_bens' => 'Matrículas por CPF ou CNPJ',
                'registradores_matricula' => 'Visualização da matrícula',
                'registradores_certidao' => 'Certidão de inteiro teor',
                'registradores_certidao_onus' => 'Certidão de ônus do imóvel',
            ],
        ],
        [
            'titulo' => 'Dívidas e protestos',
            'uso' => 'Análise de crédito',
            'icone' => 'M3 6h18v13H3ZM3 10h18m-5 5h2',
            'exemplos' => [
                'protestos' => 'Protestos em cartório',
                'pgfn_devedores' => 'Devedores da União',
                'cadin_nacional' => 'CADIN Nacional',
                'falencias' => 'Falências e recuperações',
            ],
        ],
        [
            'titulo' => 'Fiscal e trabalhista',
            'uso' => 'Licitações e contratos',
            'icone' => 'M5 2h10l4 4v16H5ZM14 2v6h5M8 14l3 3 5-6',
            'exemplos' => [
                'cnd_federal' => 'Certidão da Receita e PGFN',
                'crf_fgts' => 'Regularidade do FGTS',
                'cndt' => 'Débitos trabalhistas (CNDT)',
                'sintegra' => 'Inscrição estadual (SINTEGRA)',
            ],
        ],
        [
            'titulo' => 'Integridade e sanções',
            'uso' => 'Avaliação de parceiros',
            'icone' => 'm12 2 8 3v6c0 5-4 9-8 11-4-2-8-6-8-11V5Zm-4 10 3 3 5-6',
            'exemplos' => [
                'ceis' => 'Empresas impedidas (CEIS)',
                'cnep' => 'Empresas punidas (CNEP)',
                'tcu_contas_irregulares' => 'Contas irregulares no TCU',
                'cgu_cnc' => 'Certidão correcional da CGU',
            ],
        ],
        [
            'titulo' => 'Imóveis rurais',
            'uso' => 'Regularização de terras',
            'icone' => 'm2 5 7-3 6 3 7-3v17l-7 3-6-3-7 3V5Zm7-3v17m6-14v17',
            'exemplos' => [
                'car_imovel' => 'Área e perímetro no CAR',
                'sigef_parcelas' => 'Parcelas por titular no SIGEF',
                'cafir_imovel' => 'Cadastro fiscal rural (CAFIR)',
                'sncr_ccir' => 'Certificado rural (CCIR)',
            ],
        ],
        [
            'titulo' => 'Meio ambiente',
            'uso' => 'Análise de risco ambiental',
            'icone' => 'M20 3C9 2 3 7 4 14c1 6 10 7 14 0 2-3 3-7 2-11ZM3 22 15 9',
            'exemplos' => [
                'ibama_embargos' => 'Embargos do IBAMA',
                'ibama_autuacoes' => 'Autuações ambientais',
                'ibama_regularidade' => 'Regularidade no IBAMA',
                'cetesb_licenciamento' => 'Licenciamento ambiental em SP',
            ],
        ],
    ];
@endphp

<section class="sec consultas-home" aria-labelledby="consultas-home-titulo">
    <div class="wrap">
        <div class="sec__head">
            <h2 id="consultas-home-titulo">Você poderá consultar</h2>
            <p>Confira o preço de cada consulta no catálogo.</p>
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
                    <p>Ideal para {{ lcfirst($assunto['uso']) }}</p>
                    <ul>@foreach ($exemplos as $exemplo)<li>{{ $exemplo }}</li>@endforeach</ul>
                </article>
            @endforeach
        </div>
        <a class="link" href="#fontes-home">Explorar o catálogo de fontes <span aria-hidden="true">↓</span></a>
    </div>
</section>

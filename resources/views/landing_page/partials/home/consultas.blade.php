@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    // Exemplo por chave só aparece se a fonte está no catálogo vivo; `destaques` aparecem sempre.
    // Valor em array é [rótulo, estado]: o estado vira o selo de "em breve" ao lado do rótulo.
    $assuntos = [
        [
            'titulo' => 'Pessoa física',
            'uso' => 'Ideal para investigação patrimonial e validação cadastral.',
            'icone' => 'M15 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a7 7 0 0 1 14 0v2Z',
            'exemplos' => [
                'cadastro_pf' => 'Situação do CPF',
                'pesquisa_previa_bens' => 'Matrículas de imóveis por CPF',
                'historico_veicular' => ['Veículos por CPF', 'Em manutenção'],
                'participacao_societaria' => 'Empresas em que a pessoa é sócia',
                'bcb_valores_receber' => 'Valores a receber no Banco Central',
            ],
        ],
        [
            'titulo' => 'Empresa',
            'uso' => 'Ideal para due diligence e análise de fornecedores.',
            'icone' => 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1',
            'exemplos' => [
                'cadastro' => 'Cadastro do CNPJ',
                'pesquisa_previa_bens' => 'Matrículas de imóveis por CNPJ',
                'historico_veicular' => ['Veículos por CNPJ', 'Em manutenção'],
                'crf_fgts' => 'Regularidade do FGTS',
                'sintegra' => 'Inscrição estadual',
            ],
        ],
        [
            'titulo' => 'Imóveis',
            'uso' => 'Ideal para compra, venda, locação e garantias.',
            'icone' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
            'exemplos' => [
                'cnd_imovel_municipal' => 'Certidão de débitos de IPTU',
                'registradores_certidao' => 'Certidão de inteiro teor',
                'registradores_certidao_onus' => 'Certidão de ônus do imóvel',
                'registradores_matricula' => 'Visualização da matrícula',
                'pesquisa_previa_bens' => 'Pesquisa de matrículas por titular',
            ],
        ],
        [
            'titulo' => 'Veículos',
            'uso' => 'Consulta pela placa do veículo.',
            'estado' => 'Contratação indisponível',
            'icone' => 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2',
            'destaques' => ['Modelo e ano do veículo', 'Valor na tabela FIPE', 'Restrições judiciais (Renajud)', 'Gravames financeiros', 'Registros de roubo e furto'],
        ],
        [
            'titulo' => 'Processos judiciais',
            'uso' => 'Ideal para advocacia e análise de risco.',
            'icone' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
            'destaques' => ['Busca nacional processual'],
            'exemplos' => [
                'tjsp_esaj_primeiro_grau' => 'Processos no TJSP (1º grau)',
                'tjsp_esaj_segundo_grau' => 'Recursos de 2º grau no TJSP',
                'tjpr_eproc_primeiro_grau' => 'Processos no TJPR (1º grau)',
                'trf3_pje_primeiro_grau' => 'Processos no TRF3 (1º grau)',
            ],
        ],
        [
            'titulo' => 'Certidões judiciais',
            'uso' => 'Ideal para negócios imobiliários e due diligence.',
            'icone' => 'M5 3h10l4 4v14H5ZM14 3v5h5M8 12h8m-8 4h4',
            'exemplos' => [
                'certidao_tjsp' => 'Distribuição cível (TJSP)',
                'certidao_trf' => 'Cível da Justiça Federal',
                'certidao_trf_criminal' => 'Criminal da Justiça Federal',
                'ceat_trt' => 'Ações trabalhistas (CEAT)',
                'certidao_tjsp_falencias' => 'Falências e recuperações (TJSP)',
            ],
        ],
    ];
    $assuntos = collect($assuntos)
        ->map(fn ($a) => $a + ['itens' => array_values(array_merge($a['destaques'] ?? [], array_intersect_key($a['exemplos'] ?? [], $porChave)))])
        ->filter(fn ($a) => $a['itens'] !== [])
        ->values();
@endphp

{{-- Cards estáticos: tudo visível sem clique. Marca preenchida = disponível; marca vazada = item ou
     assunto ainda sem contratação (o selo diz o motivo). --}}
<section class="sec consultas-home" aria-labelledby="consultas-home-titulo">
    <div class="wrap">
        <div class="sec__head sec__head--center">
            <h2 id="consultas-home-titulo">Você poderá consultar</h2>
            <p>Exemplos por assunto. O catálogo mostra todas as fontes, com preço.</p>
        </div>
        <div class="consultas-home__lista">
            @foreach ($assuntos as $assunto)
                <article @class(['consultas-home__card', 'is-indisponivel' => isset($assunto['estado'])])>
                    <div class="consultas-home__cab">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $assunto['icone'] }}" /></svg>
                        <h3>{{ $assunto['titulo'] }}</h3>
                    </div>
                    <p class="consultas-home__uso">{{ $assunto['uso'] }}@isset($assunto['estado'])<span class="state state--soon">{{ $assunto['estado'] }}</span>@endisset</p>
                    <ul>
                        @foreach ($assunto['itens'] as $item)
                            @php([$rotulo, $estado] = is_array($item) ? $item : [$item, null])
                            <li @class(['is-pendente' => $estado])>
                                <span class="consultas-home__marca" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m2.5 6.2 2.2 2.2 4.8-4.8" /></svg></span>
                                <span>{{ $rotulo }}@if ($estado) <span class="state state--soon">{{ $estado }}</span>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </div>
        <div class="consultas-home__mais">
            <a class="btn btn--primary" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Ver todas as consultas e preços</a>
        </div>
    </div>
</section>

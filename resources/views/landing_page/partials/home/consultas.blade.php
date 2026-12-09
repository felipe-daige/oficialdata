@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    // Exemplo por chave só aparece se a fonte está no catálogo vivo; `destaques` aparecem sempre.
    // Sem selo de "em manutenção" ou "indisponível" aqui (decisão do Felipe, 04/12/2026).
    // Seis assuntos no molde da Meta Tech (Felipe, 09/12/2026): Pessoas, Empresas, Imóveis, Veículos,
    // Jurídico e Dívidas e restrições. Chaves conferidas no catálogo público em 09/12/2026.
    $assuntos = [
        [
            'id' => 'cat-pessoas',
            'titulo' => 'Pessoas',
            'uso' => 'Quem é, onde está e o que tem.',
            'icone' => 'M15 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a7 7 0 0 1 14 0v2Z',
            'exemplos' => [
                'cadastro_pf' => 'Situação do CPF',
                'pesquisa_previa_bens' => 'Imóveis no nome da pessoa',
                'participacao_societaria' => 'Empresas em que é sócia',
                'bcb_valores_receber' => 'Valores a receber no Banco Central',
            ],
        ],
        [
            'id' => 'cat-empresas',
            'titulo' => 'Empresas',
            'uso' => 'Sócios, situação e regularidade.',
            'icone' => 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1',
            'exemplos' => [
                'cadastro' => 'Cadastro do CNPJ e sócios',
                'pesquisa_previa_bens' => 'Imóveis no nome da empresa',
                'cnd_estadual' => 'Certidão estadual de débitos',
                'crf_fgts' => 'Regularidade do FGTS',
            ],
        ],
        [
            'id' => 'cat-imoveis',
            'titulo' => 'Imóveis',
            'uso' => 'Matrícula, dono e débitos do imóvel.',
            // Página com tudo do cartório (certidões, monitor, registro de título), 04/12/2026.
            'link' => ['Ver tudo de imóveis e cartório', 'solucoes.ferramenta', ['ferramenta' => 'imoveis']],
            'icone' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
            'exemplos' => [
                'registradores_matricula' => 'Visualização da matrícula',
                'registradores_certidao' => 'Certidão de inteiro teor',
                'registradores_certidao_onus' => 'Certidão de ônus',
                'cnd_imovel_municipal' => 'Débitos de IPTU',
            ],
        ],
        [
            'id' => 'cat-veiculos',
            'titulo' => 'Veículos',
            'uso' => 'A situação do veículo pela placa.',
            'icone' => 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2',
            'destaques' => ['Valor na tabela FIPE', 'Restrições judiciais (Renajud)', 'Gravame financeiro', 'Registro de roubo e furto'],
        ],
        [
            'id' => 'cat-juridico',
            'titulo' => 'Jurídico',
            'uso' => 'Processos e certidões nos tribunais.',
            'icone' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
            'destaques' => ['Busca nacional de processos'],
            'exemplos' => [
                'tjsp_esaj_primeiro_grau' => 'Processos no TJSP',
                'certidao_trf' => 'Certidão cível da Justiça Federal',
                'ceat_trt' => 'Ações trabalhistas (CEAT)',
            ],
        ],
        [
            'id' => 'cat-dividas',
            'titulo' => 'Dívidas e restrições',
            'uso' => 'Protestos, dívida ativa e sanções.',
            'icone' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 8h6M9 12h6M9 16h3',
            'exemplos' => [
                'protestos' => 'Protestos em cartório',
                'pgfn_devedores' => 'Dívida ativa da União',
                'cadin_nacional' => 'CADIN',
                'ceis' => 'Empresas punidas pelo governo (CEIS)',
            ],
        ],
    ];
    $assuntos = collect($assuntos)
        ->map(fn ($a) => $a + ['itens' => array_values(array_merge($a['destaques'] ?? [], array_intersect_key($a['exemplos'] ?? [], $porChave)))])
        ->filter(fn ($a) => $a['itens'] !== [])
        ->values();
@endphp

{{-- Cards estáticos: tudo visível sem clique. --}}
<section class="sec consultas-home" id="descobre" aria-labelledby="consultas-home-titulo">
    <div class="wrap">
        <div class="sec__head">
            <h2 id="consultas-home-titulo">O que você descobre</h2>
            <p>Mais de 300 fontes no catálogo. Nos planos, as consultas do dia são de graça, inclusive certidões.</p>
        </div>
        <div class="consultas-home__lista">
            @foreach ($assuntos as $assunto)
                <article class="consultas-home__card" id="{{ $assunto['id'] }}">
                    <div class="consultas-home__cab">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $assunto['icone'] }}" /></svg>
                        <h3>{{ $assunto['titulo'] }}</h3>
                    </div>
                    <p class="consultas-home__uso">{{ $assunto['uso'] }}</p>
                    <ul>
                        @foreach ($assunto['itens'] as $item)
                            <li>
                                <span class="consultas-home__marca" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m2.5 6.2 2.2 2.2 4.8-4.8" /></svg></span>
                                <span>{{ $item }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @isset($assunto['link'])
                        <a class="consultas-home__link" href="{{ route($assunto['link'][1], $assunto['link'][2]) }}">{{ $assunto['link'][0] }} →</a>
                    @endisset
                </article>
            @endforeach
        </div>
        <a class="consultas-home__catalogo" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'consultas']) }}#catalogo" data-abrir="modal-catalogo" aria-haspopup="dialog">Ver o catálogo completo <span aria-hidden="true">→</span></a>
    </div>
</section>

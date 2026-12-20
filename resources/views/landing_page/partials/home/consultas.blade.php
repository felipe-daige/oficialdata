@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    // "O que você descobre" como seletor no estilo stories (Felipe, 09/12/2026): seis assuntos, cada
    // um com uma frase, duas linhas de etiquetas e um resultado de EXEMPLO (dados fictícios). Etiqueta
    // com chave só aparece se a fonte está no catálogo público; `destaques` aparecem sempre (são
    // campos ou recursos de uma fonte já listada). Chaves conferidas no catálogo em 09/12/2026.
    $assuntos = [
        [
            'id' => 'cat-pessoas', 'titulo' => 'Pessoas', 'alvo' => 'uma pessoa',
            'frase' => 'Quais bens e empresas estão ligados a este CPF?',
            'icone' => 'M15 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a7 7 0 0 1 14 0v2Z',
            'exemplos' => [
                'cadastro_pf' => 'CPF', 'pesquisa_previa_bens' => 'Imóveis', 'participacao_societaria' => 'Empresas',
                'historico_veicular' => 'Veículos', 'obito_registro' => 'Óbito',
            ],
            'destaques' => ['Telefone e endereço', 'Renda presumida'],
            'exemplo' => [$ficha['nome'], $ficha['documento'], 'Receita Federal e Registro de Imóveis', [
                ['Situação do CPF', $ficha['linhas']['cpf']['valor'], 'ok'], [$ficha['linhas']['vinculo']['valor'].' da', $ficha['linhas']['empresa']['valor'], 'n'],
                ['Imóveis', $ficha['linhas']['imoveis']['valor'], 'n'], ['Veículos', '1 veículo', 'n'],
            ]],
        ],
        [
            'id' => 'cat-empresas', 'titulo' => 'Empresas', 'alvo' => 'uma empresa',
            'frase' => 'Quantos sócios a empresa tem? Há pendências?',
            'icone' => 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1',
            'exemplos' => [
                'cadastro' => 'CNPJ e sócios', 'sintegra' => 'Inscrição estadual', 'cnd_federal' => 'CND federal',
                'cnd_estadual' => 'CND estadual', 'crf_fgts' => 'FGTS', 'pesquisa_previa_bens' => 'Imóveis',
                'protestos' => 'Protestos', 'pgfn_devedores' => 'Dívida ativa',
            ],
            'exemplo' => ['Alfa Logística Ltda.', 'CNPJ 00.000.000/0001-00', 'Receita, Sefaz, Caixa e cartórios', [
                ['Situação', 'Ativa', 'ok'], ['Sócios', '3', 'n'], ['CND estadual', 'Negativa', 'ok'], ['Protestos', 'R$ 3.200,00', 'w'],
            ]],
        ],
        [
            'id' => 'cat-imoveis', 'titulo' => 'Imóveis', 'alvo' => 'um imóvel',
            'frase' => 'Quem é o proprietário e o que consta na matrícula?',
            'icone' => 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7',
            // Página com tudo do cartório (certidões, monitor, registro de título), 04/12/2026.
            'link' => ['Ver tudo de imóveis e cartório', 'solucoes.ferramenta', ['ferramenta' => 'imoveis']],
            'exemplos' => [
                'registradores_matricula' => 'Matrícula', 'registradores_certidao' => 'Inteiro teor',
                'registradores_certidao_onus' => 'Ônus', 'cnd_imovel_municipal' => 'IPTU',
                'pesquisa_previa_bens' => 'Imóveis por CPF ou CNPJ', 'registradores_cadeia_dominial' => 'Cadeia dominial',
                'car_imovel' => 'Imóvel rural (CAR)', 'spu_dados_imoveis' => 'Terrenos da União',
            ],
            'exemplo' => ['Matrícula 12.345', '1º Registro de Imóveis de São Paulo', 'Direto do cartório · PDF com fé pública', [
                ['Proprietária', $ficha['nome'], 'n'], ['Ônus', 'Alienação fiduciária', 'w'], ['IPTU', 'Em dia', 'ok'], ['Inteiro teor', 'PDF pronto', 'n'],
            ]],
        ],
        [
            'id' => 'cat-juridico', 'titulo' => 'Jurídico', 'alvo' => 'processos',
            'frase' => 'Em quais tribunais há ações ligadas a este CPF?',
            'icone' => 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z',
            'destaques' => ['Busca nacional', '1º e 2º grau'],
            'exemplos' => [
                'tjsp_esaj_primeiro_grau' => 'Processos por tribunal', 'certidao_tjsp' => 'Certidões cíveis',
                'certidao_tjsp_criminal' => 'Certidões criminais', 'certidao_trf' => 'Justiça Federal',
                'ceat_trt' => 'Trabalhista', 'certidao_tjsp_falencias' => 'Falências',
            ],
            'exemplo' => [$ficha['nome'], 'Busca nacional de processos', 'Tribunais estaduais, federais e do trabalho', [
                ['Processos', $ficha['atencao']['processos']['valor'], 'w'], ['TJSP', '2 cíveis', 'n'], ['TRF3', '1 cível', 'n'], ['Trabalhista', 'Nada consta', 'ok'],
            ]],
        ],
        [
            'id' => 'cat-dividas', 'titulo' => 'Dívidas e restrições', 'alvo' => 'dívidas',
            'frase' => 'Há protestos ou dívidas em aberto?',
            'icone' => 'M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 8h6M9 12h6M9 16h3',
            'exemplos' => [
                'protestos' => 'Protestos', 'pgfn_devedores' => 'Dívida ativa da União', 'pge_sp_divida_ativa' => 'Dívida ativa estadual',
                'cadin_nacional' => 'CADIN', 'ceis' => 'Sanções', 'sit_trabalho_escravo' => 'Trabalho escravo',
                'ibama_embargos' => 'Embargos ambientais', 'ofac_sancoes' => 'Listas internacionais',
            ],
            'exemplo' => [$ficha['nome'], $ficha['documento'], 'Cartórios, PGFN, CADIN e cadastros do governo', [
                ['Protestos', $ficha['atencao']['protestos']['valor'], 'w'], ['Dívida ativa', 'Nada consta', 'ok'], ['CADIN', 'Nada consta', 'ok'], ['Sanções', 'Nada consta', 'ok'],
            ]],
        ],
        [
            'id' => 'cat-veiculos', 'titulo' => 'Veículos', 'alvo' => 'um veículo',
            'frase' => 'Há alguma restrição sobre o veículo?',
            'icone' => 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2',
            'exemplos' => ['historico_veicular' => 'Veículos por CPF ou CNPJ'],
            'destaques' => ['Placa e chassi', 'Marca e modelo', 'Valor na FIPE', 'Renajud', 'Gravame', 'Roubo e furto'],
            'exemplo' => ['Placa ABC1D23', 'Hatch 2021', 'Consulta pela placa ou pelo documento', [
                ['Tabela FIPE', 'R$ 68.900,00', 'n'], ['Renajud', 'Nada consta', 'ok'], ['Gravame', 'Ativo', 'w'], ['Roubo e furto', 'Nada consta', 'ok'],
            ]],
        ],
    ];
    $contagensAssunto = \App\Support\Landing\AssuntosCatalogo::contagens($homeAoVivo['grupos']->collapse());
    $assuntos = collect($assuntos)
        ->map(fn ($a) => $a + ['itens' => array_values(array_merge(array_intersect_key($a['exemplos'] ?? [], $porChave), $a['destaques'] ?? []))])
        ->filter(fn ($a) => $a['itens'] !== [])
        ->values();
@endphp

{{-- Sem JS os seis painéis aparecem em sequência; o JS (home-ao-vivo.js) liga o seletor, marca
     [data-pronto] e passa sozinho de assunto a cada 5 s até a pessoa tocar numa aba. --}}
<section class="descobre" id="descobre" aria-labelledby="descobre-titulo" data-descobre>
    <div class="wrap">
        <div class="descobre__cab">
            <h2 id="descobre-titulo">O que você descobre</h2>
            <p>Escolha um assunto para ver um exemplo e explorar as fontes disponíveis.</p>
        </div>

        <div class="descobre__abas" role="tablist" aria-label="Assuntos">
            @foreach ($assuntos as $i => $assunto)
                <button type="button" class="descobre__aba" role="tab" id="aba-{{ $assunto['id'] }}" aria-controls="{{ $assunto['id'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? '0' : '-1' }}" data-descobre-aba>
                    <span class="descobre__anel" aria-hidden="true">
                        <svg viewBox="0 0 80 80"><circle class="descobre__trilho" cx="40" cy="40" r="37" /><circle class="descobre__progresso" cx="40" cy="40" r="37" pathLength="100" transform="rotate(-90 40 40)" /></svg>
                        <span class="descobre__miolo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $assunto['icone'] }}" /></svg></span>
                    </span>
                    <span class="descobre__nome">{{ $assunto['titulo'] }}</span>
                </button>
            @endforeach
        </div>

        <div class="descobre__paineis" data-descobre-paineis>
            @foreach ($assuntos as $i => $assunto)
                @php([$exTitulo, $exSub, $exRodape, $exLinhas] = $assunto['exemplo'])
                <article class="descobre__painel" id="{{ $assunto['id'] }}" role="tabpanel" tabindex="-1" aria-labelledby="aba-{{ $assunto['id'] }}" data-descobre-painel @if ($i > 0) data-inativo @endif>
                    <div class="descobre__texto">
                        <h3>{{ $assunto['titulo'] }}</h3>
                        <p class="descobre__frase">{{ $assunto['frase'] }}</p>
                        <ul class="descobre__chips">
                            @foreach ($assunto['itens'] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                        <div class="descobre__acoes">
                            @php($chaveAssunto = substr($assunto['id'], 4))
                            @php($totalAssunto = $contagensAssunto[$chaveAssunto] ?? 0)
                            <button type="button" class="btn descobre__cta" data-abrir="modal-catalogo" data-cat-abrir-assunto="{{ $chaveAssunto }}" aria-haspopup="dialog">{{ $totalAssunto === 1 ? 'Ver 1 consulta' : 'Ver as '.$totalAssunto.' consultas' }} <span aria-hidden="true">→</span></button>
                            @isset($assunto['link'])
                                <a class="descobre__link" href="{{ route($assunto['link'][1], $assunto['link'][2]) }}">{{ $assunto['link'][0] }}</a>
                            @endisset
                        </div>
                    </div>
                    <div class="descobre__exemplo" data-descobre-exemplo>
                        <div class="descobre__carga" aria-hidden="true"><i></i></div>
                        <div class="descobre__ex-cab">
                            <span class="descobre__ex-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $assunto['icone'] }}" /></svg></span>
                            <div><p class="descobre__ex-titulo">{{ $exTitulo }}</p><p class="descobre__ex-sub">{{ $exSub }}</p></div>
                            <span class="descobre__ex-selo">Exemplo</span>
                        </div>
                        @foreach ($exLinhas as $j => [$rotulo, $valor, $tom])
                            <div class="descobre__linha" data-descobre-linha @if ($j >= 3) data-descobre-linha-extra @endif style="--atraso: {{ number_format(0.45 + $j * 0.2, 2, '.', '') }}s">
                                <span>{{ $rotulo }}</span><strong class="descobre__valor descobre__valor--{{ $tom }}">{{ $valor }}</strong>
                            </div>
                        @endforeach
                        <p class="descobre__ex-rodape">{{ $exRodape }}</p>
                    </div>
                </article>
            @endforeach
        </div>

        <a class="consultas-home__catalogo descobre__catalogo" href="#modal-catalogo" data-abrir="modal-catalogo" aria-haspopup="dialog">Ver catálogo de consultas <span aria-hidden="true">→</span></a>
    </div>
</section>

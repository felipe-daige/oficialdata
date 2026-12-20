@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    // "O que você descobre" como seletor no estilo stories (Felipe, 09/12/2026): seis assuntos, cada
    // um com uma frase, duas linhas de etiquetas e um resultado de EXEMPLO (dados fictícios). Etiqueta
    // com chave só aparece se a fonte está no catálogo público; `destaques` aparecem sempre (são
    // campos ou recursos de uma fonte já listada). Chaves conferidas no catálogo em 09/12/2026.
    // Os resultados são ilustrativos. Cada exemplo pode reunir mais de uma consulta.
    $logos = collect(\App\Support\Landing\PaginasPublico::logos(['receita_federal', 'onr', 'tjsp', 'cenprot']))->keyBy('chave');
    $assuntos = [
        [
            'id' => 'cat-pessoas', 'titulo' => 'Pessoas', 'alvo' => 'uma pessoa',
            'frase' => 'Quais bens e empresas estão ligados a este CPF?',
            'exemplos' => [
                'cadastro_pf' => 'CPF', 'pesquisa_previa_bens' => 'Imóveis', 'participacao_societaria' => 'Empresas',
                'historico_veicular' => 'Veículos', 'obito_registro' => 'Óbito',
            ],
            'destaques' => ['Telefone e endereço', 'Renda presumida'],
            'origens' => ['receita_federal', 'onr'],
            'exemplo' => [$ficha['nome'], $ficha['documento'], 'Receita Federal e Registro de Imóveis', [
                ['Situação do CPF', $ficha['linhas']['cpf']['valor'], 'ok'],
                [$ficha['linhas']['vinculo']['valor'].' da', $ficha['linhas']['empresa']['valor'], 'n'],
                ['Imóveis', $ficha['linhas']['imoveis']['valor'], 'n'],
                ['Veículo', $ficha['linhas']['veiculo']['valor'], 'n'],
                ['Processos', $ficha['atencao']['processos']['valor'], 'w'],
                ['Protestos', $ficha['atencao']['protestos']['valor'], 'w'],
            ]],
        ],
        [
            'id' => 'cat-empresas', 'titulo' => 'Empresas', 'alvo' => 'uma empresa',
            'frase' => 'Quantos sócios a empresa tem? Há pendências?',
            'exemplos' => [
                'cadastro' => 'CNPJ e sócios', 'sintegra' => 'Inscrição estadual', 'cnd_federal' => 'CND federal',
                'cnd_estadual' => 'CND estadual', 'crf_fgts' => 'FGTS', 'pesquisa_previa_bens' => 'Imóveis',
                'protestos' => 'Protestos', 'pgfn_devedores' => 'Dívida ativa',
            ],
            'origens' => ['receita_federal', 'cenprot'],
            'exemplo' => ['Alfa Logística Ltda.', 'CNPJ 00.000.000/0001-00', 'Receita Federal e cartórios de protesto', [
                ['Situação cadastral', 'Ativa', 'ok'],
                ['Quadro societário', '3 sócios', 'n'],
                ['Sócia identificada', $ficha['nome'], 'n'],
                ['Capital social', 'R$ 100 mil', 'n'],
                ['Imóveis', '1 matrícula', 'n'],
                ['Protestos', 'R$ 3.200,00', 'w'],
            ]],
        ],
        [
            'id' => 'cat-imoveis', 'titulo' => 'Imóveis', 'alvo' => 'um imóvel',
            'frase' => 'Quem é o proprietário e o que consta na matrícula?',
            // Página com tudo do cartório (certidões, monitor, registro de título), 04/12/2026.
            'link' => ['Ver tudo de imóveis e cartório', 'solucoes.ferramenta', ['ferramenta' => 'imoveis']],
            'exemplos' => [
                'registradores_matricula' => 'Matrícula', 'registradores_certidao' => 'Inteiro teor',
                'registradores_certidao_onus' => 'Ônus', 'cnd_imovel_municipal' => 'IPTU',
                'pesquisa_previa_bens' => 'Imóveis por CPF ou CNPJ', 'registradores_cadeia_dominial' => 'Cadeia dominial',
                'car_imovel' => 'Imóvel rural (CAR)', 'spu_dados_imoveis' => 'Terrenos da União',
            ],
            'origens' => ['onr'],
            'exemplo' => ['Matrícula 12.345', '1º Registro de Imóveis de São Paulo', 'Registro de Imóveis', [
                ['Proprietária', $ficha['nome'], 'n'],
                ['Tipo de imóvel', 'Casa', 'n'],
                ['Área construída', '128 m²', 'n'],
                ['Último registro', 'R.4', 'n'],
                ['Ônus', 'Alienação fiduciária', 'w'],
                ['Inteiro teor', 'PDF disponível', 'ok'],
            ]],
        ],
        [
            'id' => 'cat-juridico', 'titulo' => 'Jurídico', 'alvo' => 'processos',
            'frase' => 'Em quais tribunais há ações ligadas a este CPF?',
            'destaques' => ['Busca nacional', '1º e 2º grau'],
            'exemplos' => [
                'tjsp_esaj_primeiro_grau' => 'Processos por tribunal', 'certidao_tjsp' => 'Certidões cíveis',
                'certidao_tjsp_criminal' => 'Certidões criminais', 'certidao_trf' => 'Justiça Federal',
                'ceat_trt' => 'Trabalhista', 'certidao_tjsp_falencias' => 'Falências',
            ],
            'origens' => ['tjsp'],
            'exemplo' => [$ficha['nome'], 'Processos por CPF', 'TJSP e TRF3', [
                ['Processos', $ficha['atencao']['processos']['valor'], 'n'],
                ['TJSP', '2 ações', 'n'],
                ['TRF3', '1 ação', 'n'],
                ['Ação em destaque', 'Execução de título', 'w'],
                ['Vara', '1ª Cível de Campinas', 'n'],
                ['Último movimento', 'Intimação', 'w'],
            ]],
        ],
        [
            'id' => 'cat-dividas', 'titulo' => 'Dívidas e restrições', 'alvo' => 'dívidas',
            'frase' => 'Há protestos ou dívidas em aberto?',
            'exemplos' => [
                'protestos' => 'Protestos', 'pgfn_devedores' => 'Dívida ativa da União', 'pge_sp_divida_ativa' => 'Dívida ativa estadual',
                'cadin_nacional' => 'CADIN', 'ceis' => 'Sanções', 'sit_trabalho_escravo' => 'Trabalho escravo',
                'ibama_embargos' => 'Embargos ambientais', 'ofac_sancoes' => 'Listas internacionais',
            ],
            'origens' => ['cenprot'],
            'exemplo' => [$ficha['nome'], $ficha['documento'], 'Cartórios de protesto', [
                ['Protestos', '2 títulos', 'w'],
                ['Valor total', $ficha['atencao']['protestos']['valor'], 'w'],
                ['1º título', 'R$ 2.780,00', 'n'],
                ['2º título', 'R$ 1.600,00', 'n'],
                ['Cartórios', '2 em Campinas', 'n'],
                ['Mais recente', '04/12/2026', 'n'],
            ]],
        ],
        [
            'id' => 'cat-veiculos', 'titulo' => 'Veículos', 'alvo' => 'um veículo',
            'frase' => 'Há alguma restrição sobre o veículo?',
            'exemplos' => ['historico_veicular' => 'Veículos por CPF ou CNPJ'],
            'destaques' => ['Placa e chassi', 'Marca e modelo', 'Ano e município', 'Proprietário', 'Restrições', 'Último CRV'],
            'origens' => [],
            // A confirmação por placa exige liberação por conta, além da pesquisa por documento.
            'exemplo' => ['Placa ABC•D23', 'Hatch · 2021', 'A consulta por placa exige liberação da conta.', [
                ['Proprietária', $ficha['nome'], 'n'],
                ['Situação', 'Em circulação', 'ok'],
                ['Município', 'Campinas, SP', 'n'],
                ['Final do chassi', '•••••4812', 'n'],
                ['Último CRV', '18/05/2023', 'n'],
                ['Transferência', 'Bloqueada', 'w'],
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
                        <span class="descobre__miolo"><svg aria-hidden="true"><use href="#od-{{ $assunto['id'] }}"/></svg></span>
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
                        <div class="descobre__marca">
                            <x-brand-lockup size="xs" tone="inverse" />
                            <span>Exemplo fictício</span>
                        </div>
                        <div class="descobre__carga" aria-hidden="true"><i></i></div>
                        <div class="descobre__ex-cab">
                            <span class="descobre__ex-icone" aria-hidden="true"><svg aria-hidden="true"><use href="#od-{{ $assunto['id'] }}"/></svg></span>
                            <div><p class="descobre__ex-titulo">{{ $exTitulo }}</p><p class="descobre__ex-sub">{{ $exSub }}</p></div>
                        </div>
                        @foreach ($exLinhas as $j => [$rotulo, $valor, $tom])
                            <div class="descobre__linha" data-descobre-linha style="--atraso: {{ number_format(0.16 + $j * 0.07, 2, '.', '') }}s">
                                <span>{{ $rotulo }}</span><strong class="descobre__valor descobre__valor--{{ $tom }}">{{ $valor }}</strong>
                            </div>
                        @endforeach
                        <p class="descobre__ex-rodape">
                            @foreach ($assunto['origens'] as $origem)
                                @if (isset($logos[$origem]))
                                    <img src="{{ $logos[$origem]['url'] }}" alt="" title="{{ $logos[$origem]['nome'] }}" height="24" loading="lazy" decoding="async">
                                @endif
                            @endforeach
                            <span>{{ $exRodape }}</span>
                        </p>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="descobre__rodape">
            <button type="button" class="descobre__catalogo" data-abrir="modal-catalogo" aria-controls="modal-catalogo" aria-haspopup="dialog">
                <svg class="descobre__grade" viewBox="0 0 28 28" fill="none" aria-hidden="true">
                    <rect x="1" y="1" width="11" height="11" rx="3" fill="#dbeaff"/>
                    <rect x="15" y="1" width="11" height="11" rx="3" fill="#75b5ff"/>
                    <rect x="1" y="15" width="11" height="11" rx="3" fill="#75b5ff"/>
                    <path d="m23 23 3.5 3.5" stroke="#9bcaff" stroke-width="2.5" stroke-linecap="round"/>
                    <circle cx="19.8" cy="19.8" r="4.6" stroke="#f4faff" stroke-width="2.4"/>
                </svg>
                Ver catálogo de consultas
                <svg class="descobre__seta" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12h16m-6-6 6 6-6 6"/></svg>
            </button>
        </div>
    </div>
</section>

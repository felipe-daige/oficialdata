@php
    $porChave = $homeAoVivo['grupos']->collapse()->keyBy('chave')->all();
    // Exemplo por chave só aparece se a fonte está no catálogo vivo; `destaques` aparecem sempre.
    // Valor em array é [rótulo, estado]: o estado vira o selo de "em breve" ao lado do rótulo.
    $assuntos = [
        [
            'titulo' => 'Pessoa física',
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
            'nota' => ['Consulta por placa', 'Contratação indisponível'],
            'destaques' => ['Modelo e ano do veículo', 'Valor na tabela FIPE', 'Restrições judiciais (Renajud)', 'Gravames financeiros', 'Registros de roubo e furto'],
        ],
        [
            'titulo' => 'Processos judiciais',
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

{{-- Índice à esquerda e painel à direita no desktop; acordeão no celular. Os botões alternam pelo
     public/js/home-ao-vivo.js. Fechado é `data-fechado`, não `hidden`: o preflight do Tailwind
     força `[hidden]{display:none !important}`, e no desktop o painel fechado precisa ocupar a célula
     (invisível) para a seção não mudar de altura. Sem JS, o <noscript> abre todos em lista. --}}
<section class="sec consultas-home" aria-labelledby="consultas-home-titulo">
    <div class="wrap">
        <div class="sec__head">
            <h2 id="consultas-home-titulo">Você poderá consultar</h2>
        </div>
        <div class="assuntos" data-assuntos>
            @foreach ($assuntos as $i => $assunto)
                @php($id = 'assunto-'.\Illuminate\Support\Str::slug($assunto['titulo']))
                <h3 class="assuntos__titulo" style="--linha: {{ $i + 1 }}">
                    <button type="button" id="{{ $id }}-botao" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" aria-controls="{{ $id }}" data-assunto>
                        <span>{{ $assunto['titulo'] }}</span><span class="assuntos__sinal" aria-hidden="true"></span>
                    </button>
                </h3>
                <div class="assuntos__painel" id="{{ $id }}" aria-labelledby="{{ $id }}-botao" @if ($i > 0) data-fechado @endif>
                    @isset($assunto['nota'])
                        <p class="assuntos__nota">{{ $assunto['nota'][0] }}<span class="state state--soon">{{ $assunto['nota'][1] }}</span></p>
                    @endisset
                    <ul>
                        @foreach ($assunto['itens'] as $n => $item)
                            @php([$rotulo, $estado] = is_array($item) ? $item : [$item, null])
                            <li style="--n: {{ $n }}"><span>{{ $rotulo }}</span>@if ($estado)<span class="state state--soon">{{ $estado }}</span>@endif</li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <div class="assuntos__mais">
                <a class="btn btn--primary" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Ver todas as consultas e preços</a>
            </div>
        </div>
        <noscript><style>.home-live .consultas-home .assuntos { display: block; } .home-live .consultas-home .assuntos__painel[data-fechado] { display: block; visibility: visible; margin-bottom: 16px; } .home-live .consultas-home .assuntos__painel[data-fechado] li { opacity: 1; transform: none; } .home-live .consultas-home .assuntos__sinal, .home-live .consultas-home .assuntos__titulo button::after { display: none; }</style></noscript>
    </div>
</section>

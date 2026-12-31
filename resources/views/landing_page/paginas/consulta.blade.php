@php
    // Estados: formulário (sem $dados), erro (com $erro) e resultado (com $dados). Os três moram
    // no mesmo arquivo de propósito — a busca continua visível no resultado, que é como se consulta
    // o segundo CNPJ sem voltar.
    $dados = $dados ?? null;
    $erro = $erro ?? null;
    $cnpjInformado = $cnpjInformado ?? '';
    $consultadoEm = $consultadoEm ?? null;

    $endereco = $dados['endereco'] ?? [];
    $cnaes = collect($dados['cnaes'] ?? []);
    $cnaePrincipal = $cnaes->firstWhere('principal', true);
    $cnaesSecundarios = $cnaes->where('principal', false)->values();
    $qsa = collect($dados['qsa'] ?? []);
    $historicoRegime = collect($dados['regime_tributario_historico'] ?? [])->sortByDesc('ano')->values();

    $dataBr = function (?string $iso) {
        if (! $iso) {
            return null;
        }
        try {
            return \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y');
        } catch (\Throwable) {
            return $iso;
        }
    };

    // "SEM MOTIVO" é o preenchimento da RFB para situação sem ocorrência. Exibir isso como se fosse
    // informação transforma a linha mais visível do resultado em ruído.
    $motivo = trim((string) ($dados['motivo_situacao_cadastral'] ?? ''));
    $motivoRelevante = $motivo !== '' && ! in_array(mb_strtoupper($motivo), ['SEM MOTIVO', 'NAO INFORMADO', 'NÃO INFORMADO'], true);

    $camposEndereco = $camposEndereco ?? [];
    $logradouro = implode(' ', array_filter([$camposEndereco['tipo'] ?? null, $camposEndereco['logradouro'] ?? null], 'filled'));
    $enderecoCompleto = implode(', ', array_filter([$logradouro, $camposEndereco['numero'] ?? null], 'filled'));
    $cidadeUf = implode('/', array_filter([$camposEndereco['municipio'] ?? null, $camposEndereco['uf'] ?? null]));
    $linhasEndereco = array_filter([
        $enderecoCompleto,
        $camposEndereco['complemento'] ?? null,
        implode(' · ', array_filter([$camposEndereco['bairro'] ?? null, $cidadeUf], 'filled')),
        isset($camposEndereco['cep']) ? 'CEP '.$camposEndereco['cep'] : null,
    ], 'filled');

    $telefones = $telefones ?? [];

    $secoes = array_values(array_filter([
        ['id' => 'contato', 'rotulo' => 'Contato'],
        ['id' => 'localizacao', 'rotulo' => 'Localização'],
        ['id' => 'cadastro', 'rotulo' => 'Cadastro'],
        ['id' => 'situacao', 'rotulo' => 'Situação'],
        $cnaes->isNotEmpty() ? ['id' => 'atividades', 'rotulo' => 'Atividades'] : null,
        ['id' => 'tributacao', 'rotulo' => 'Tributação'],
        ['id' => 'socios', 'rotulo' => 'Sócios'],
        ['id' => 'origem', 'rotulo' => 'Origem do dado'],
    ]));

    // FAQ do CNPJ consultado, respondido com o dado real desta página. Genérico não serve: a mesma
    // resposta em toda empresa é uma página só para o buscador, e nenhuma para quem lê.
    $faq = $dados ? array_values(array_filter([
        [
            'q' => 'O CNPJ '.$dados['cnpj_formatado'].' está ativo?',
            'a' => ($dados['ativa'] ?? false)
                ? $dados['razao_social'].' está com situação cadastral ATIVA na Receita Federal.'
                : $dados['razao_social'].' está com situação cadastral '.($dados['situacao_cadastral'] ?: 'não informada').' na Receita Federal'.($motivoRelevante ? ' (motivo: '.$motivo.')' : '').'.',
        ],
        [
            'q' => 'Qual o regime tributário de '.$dados['razao_social'].'?',
            'a' => 'A Receita Federal registra '.($dados['regime_tributario'] ?: 'regime não informado').'. '
                .(($dados['simples_nacional'] ?? false) ? 'A empresa é optante pelo Simples Nacional.' : 'A empresa não é optante pelo Simples Nacional.'),
        ],
        $cnaePrincipal ? [
            'q' => 'Qual a atividade principal deste CNPJ?',
            'a' => 'CNAE '.$cnaePrincipal['codigo'].' - '.$cnaePrincipal['descricao'].($cnaesSecundarios->isNotEmpty() ? ', além de '.$cnaesSecundarios->count().' atividade(s) secundária(s).' : '.'),
        ] : null,
        $linhasEndereco ? [
            'q' => 'Onde fica a sede?',
            'a' => str_replace("\n", ', ', implode(', ', $linhasEndereco)),
        ] : null,
        [
            'q' => 'Esta consulta serve como certidão negativa?',
            'a' => 'Não. É o cadastro público da Receita Federal. Não substitui CND federal, estadual, municipal, CRF do FGTS nem CNDT, essas são emitidas pelos respectivos órgãos.',
        ],
        [
            'q' => 'Consultar este CNPJ é gratuito?',
            'a' => 'Sim. A consulta e o download em PDF, CSV ou JSON são gratuitos e não exigem cadastro. O dado vem dos dados abertos da Receita Federal.',
        ],
    ])) : [];

    // Catálogo pago, vitrine do modal. Lista ÚNICA com filtro no cliente, não uma lista por tipo
    // de documento: sócio pode ser CPF ou CNPJ (holding no quadro societário é comum), e duas
    // janelas obrigariam o visitante a adivinhar em qual delas está o que procura.
    $catalogo = $dados ? \App\Support\Landing\ResumoFontesPublicas::catalogoPublico() : [];
    $totalPj = $dados ? count(\App\Support\Landing\ResumoFontesPublicas::catalogoPublico('PJ')) : 0;
    $totalPf = $dados ? count(\App\Support\Landing\ResumoFontesPublicas::catalogoPublico('PF')) : 0;
@endphp

{{-- Só no swap do SPA (`Back` entre dois CNPJs): não há `<head>` novo nessa troca, então título e
     canonical viajam aqui dentro e o `spa.js` os aplica ao trocar o `#app`. Na carga normal o
     layout já resolve isso e este elemento nem existe. --}}
@if(request()->ajax() && ($seo ?? null))
    <span hidden data-spa-meta
          data-titulo="{{ $seo['title'] ?? '' }}"
          data-canonical="{{ $seo['canonical'] ?? '' }}"></span>
@endif

@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => array_values(array_filter([
        ['name' => 'Início', 'url' => url('/')],
        ['name' => 'Consulta CNPJ', 'url' => url('/consulta')],
        $dados ? ['name' => $dados['razao_social'] ?? $cnpjInformado, 'url' => url('/consulta/'.$cnpjInformado)] : null,
    ])),
])
@if($dados)
<script type="application/ld+json">
{!! json_encode(array_filter([
    '@@context' => 'https://schema.org',
    '@type' => 'Organization',
    'mainEntityOfPage' => $seo['canonical'],
    'name' => $dados['razao_social'] ?? null,
    'alternateName' => $dados['nome_fantasia'] ?: null,
    'taxID' => $dados['cnpj_formatado'] ?? null,
    'foundingDate' => $dados['data_inicio_atividade'] ?? null,
    'telephone' => array_key_first($telefones),
    'address' => $linhasEndereco ? array_filter([
        '@type' => 'PostalAddress',
        'streetAddress' => $enderecoCompleto,
        'addressLocality' => $camposEndereco['municipio'] ?? null,
        'addressRegion' => $camposEndereco['uf'] ?? null,
        'postalCode' => $endereco['cep'] ?? null,
        'addressCountry' => 'BR',
    ]) : null,
]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'FAQPage',
    'mainEntity' => array_map(fn ($item) => [
        '@type' => 'Question',
        'name' => $item['q'],
        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
    ], $faq),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}
</script>
@endif
@endpush

{{-- Escopo do tema escuro: as regras do <style> do fim do arquivo só valem aqui dentro. --}}
<div class="od-consulta">

{{-- ───────────────────────── HERO ───────────────────────── --}}
<section style="background:#0b1f3a;color:#fff;">
    <div style="max-width:72rem;margin:0 auto;padding:2.5rem 1rem;">

        @if($dados)
            <nav aria-label="Trilha" style="font-size: 0.875rem;color:rgba(255,255,255,.55);margin-bottom:1.25rem;">
                <a href="{{ url('/') }}" style="color:inherit;text-decoration:underline;">Início</a>
                <span aria-hidden="true"> › </span>
                <a href="{{ route('consulta') }}" style="color:inherit;text-decoration:underline;">Consulta CNPJ</a>
                @if($endereco['uf'] ?? null)
                    <span aria-hidden="true"> › </span><span>{{ $endereco['uf'] }}</span>
                @endif
                <span aria-hidden="true"> › </span><span style="color:#fde68a;">{{ $dados['razao_social'] }}</span>
            </nav>
        @endif

        <p style="font-size: 0.875rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#facc15;">
            {{ $dados ? 'Dossiê público · Receita Federal' : 'Ferramenta gratuita' }}
        </p>

        <h1 style="margin-top:.65rem;font-size:clamp(1.6rem,4vw,2.4rem);font-weight:700;line-height:1.15;color:#fff;">
            {{ $dados ? $dados['razao_social'] : 'Consulta CNPJ grátis, com dossiê e exportação' }}
        </h1>

        @if($dados)
            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.9rem;">
                <span style="border-radius:999px;padding:.25rem .75rem;font-size: 0.875rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;background:{{ ($dados['ativa'] ?? false) ? '#065f46' : '#92400e' }};color:#fff;">
                    {{ $dados['situacao_cadastral'] ?: 'Situação não informada' }}
                </span>
                <span style="border-radius:999px;padding:.25rem .75rem;font-size: 0.875rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;background:rgba(255,255,255,.12);color:#fff;">
                    {{ $dados['matriz_filial'] === 'matriz' ? 'Matriz' : 'Filial' }}
                </span>
                @if($dados['regime_tributario'])
                    <span style="border-radius:999px;padding:.25rem .75rem;font-size: 0.875rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;background:rgba(255,255,255,.12);color:#fff;">
                        {{ $dados['regime_tributario'] }}
                    </span>
                @endif
            </div>

            <p style="margin-top:.9rem;font-family:ui-monospace,monospace;font-size:1.05rem;color:rgba(255,255,255,.9);">
                {{ $dados['cnpj_formatado'] }}
            </p>
            @if($dados['nome_fantasia'])
                <p style="font-size:.9rem;color:rgba(255,255,255,.65);">Nome fantasia: {{ $dados['nome_fantasia'] }}</p>
            @endif

            <svg width="0" height="0" aria-hidden="true" style="position:absolute;">
                <symbol id="od-telefone-empresa" viewBox="0 0 24 24">
                    <path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" d="M5 3h3l2 5-2.5 2.5a15 15 0 0 0 6 6L16 14l5 2v3a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2Z"/>
                </symbol>
            </svg>
            <div class="od-consulta-contato">
                @if($telefones)
                    <div class="od-consulta-contato__numeros">
                        <strong>{{ count($telefones) === 1 ? 'Telefone no cadastro da empresa' : 'Telefones no cadastro da empresa' }}</strong>
                        @foreach($telefones as $numero => $formatado)
                            <a href="tel:{{ $numero }}" aria-label="Ligar para {{ $formatado }}">
                                <svg width="18" height="18" aria-hidden="true"><use href="#od-telefone-empresa"/></svg>
                                {{ $formatado }}
                            </a>
                        @endforeach
                    </div>
                @else
                    <strong>Telefone indisponível no cadastro deste CNPJ.</strong> Procure o site oficial da empresa.
                @endif
                <p>A OficialData exibe dados públicos e não atende em nome de outras empresas.</p>
            </div>

            {{-- O download também aparece na coluna lateral. Aqui em cima porque é a ação que traz
                 a pessoa à página, e no mobile a coluna lateral fica depois de todo o dossiê. --}}
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin-top:1.1rem;">
                <span style="font-size: 0.875rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:rgba(255,255,255,.5);">Baixar</span>
                @foreach(['pdf' => 'PDF', 'csv' => 'CSV', 'json' => 'JSON'] as $formato => $rotulo)
                    <a href="{{ route('consulta.export', ['cnpj' => $dados['cnpj'], 'formato' => $formato]) }}"
                       style="border:1px solid rgba(255,255,255,.35);border-radius:8px;padding:.35rem .9rem;font-size: 0.875rem;font-weight:700;color:#fff;">{{ $rotulo }}</a>
                @endforeach
            </div>

            @if($catalogo)
                {{-- Consultar e monitorar lado a lado desde o topo: são os dois produtos, e a página
                     mostrava só o primeiro. --}}
                <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1.1rem;">
                    <button type="button" data-abrir="modal-catalogo" data-filtro="PJ"
                            style="display:inline-flex;align-items:center;gap:.5rem;border:1px solid #facc15;border-radius:8px;background:transparent;padding:.6rem 1.1rem;font-size:.875rem;font-weight:700;color:#facc15;cursor:pointer;">
                        Ver as {{ $totalPj }} consultas para este CNPJ
                        <span aria-hidden="true">→</span>
                    </button>
                    <a href="{{ route('signup') }}?origem=monitorar-cnpj"
                       style="display:inline-flex;align-items:center;gap:.5rem;border:1px solid rgba(255,255,255,.35);border-radius:8px;padding:.6rem 1.1rem;font-size:.875rem;font-weight:700;color:#fff;">
                        Monitorar este CNPJ
                    </a>
                </div>
            @endif
        @else
            <p style="margin-top:1rem;max-width:44rem;color:rgba(255,255,255,.72);">
                Situação cadastral, endereço, CNAEs, quadro societário, regime tributário e histórico do
                Simples Nacional. Sem cadastro, sem limite e com download em PDF, CSV ou JSON.
            </p>
        @endif

        <form action="{{ route('consulta') }}" method="GET" style="display:flex;flex-wrap:wrap;gap:.75rem;margin-top:1.75rem;max-width:44rem;">
            <label for="cnpj" class="sr-only">CNPJ</label>
            <input
                type="text" id="cnpj" name="cnpj" inputmode="numeric" autocomplete="off"
                value="{{ $dados ? '' : $cnpjInformado }}"
                placeholder="{{ $dados ? 'Consultar outro CNPJ' : '00.000.000/0000-00' }}"
                required
                style="flex:1 1 260px;min-width:0;min-height:48px;padding:.75rem 1rem;font-size:1rem;border:1px solid rgba(255,255,255,.45);border-radius:8px;background:var(--ui-surface);color:var(--ui-text);caret-color:currentColor;"
            >
            <button type="submit" class="btn-cta">Consultar grátis</button>
        </form>

        @if($erro)
            <p role="alert" style="margin-top:1rem;border-radius:8px;background:rgba(255,255,255,.1);padding:.75rem 1rem;font-size:.875rem;color:#fff;">
                {{ $erro }}
            </p>
        @endif
    </div>
</section>

@if($dados)
{{-- ───────────────────── NAVEGAÇÃO DE SEÇÕES ───────────────────── --}}
{{-- Grudada ABAIXO do header do site, nunca em `top:0`. O header da landing também é sticky em
     `top:0` (`.lp-header`, z-index 50) — as duas barras disputando o mesmo offset é o que produzia
     "dois headers" ao voltar de uma âncora. O offset e o `scroll-margin-top` das seções saem da
     mesma variável, então âncora e barra nunca saem de sincronia.

     A barra vive DENTRO deste wrapper de propósito: `sticky` gruda até o fim do bloco que a contém,
     e como irmã direta do body ela continuava pregada na tela por cima do rodapé — o header escuro
     em cima e o rodapé escuro embaixo davam a impressão de "dois rodapés". Com o wrapper terminando
     junto com o dossiê, a barra sai de cena quando as seções acabam. --}}
<div data-dossie-escopo>
<nav aria-label="Seções do dossiê" data-dossie-nav style="background:#f8fbff;border-bottom:1px solid #e5e7eb;">
    <div class="od-secoes">
        @foreach($secoes as $secao)
            <a href="#{{ $secao['id'] }}">
                @if($secao['id'] === 'contato')
                    <svg width="17" height="17" aria-hidden="true"><use href="#od-telefone-empresa"/></svg>
                @endif
                {{ $secao['rotulo'] }}
            </a>
        @endforeach
    </div>
</nav>

<section style="background:#f8fbff;">
    {{-- `grid-template-columns` mora no <style> abaixo, não aqui: declaração inline vence media
         query, e a coluna lateral nunca subiria para o lado no desktop. --}}
    <div style="max-width:72rem;margin:0 auto;padding:2rem 1rem;display:grid;gap:1.5rem;" data-dossie-grid>

        <article id="contato" class="od-empresa" aria-labelledby="titulo-contato" tabindex="-1">
            <div class="od-empresa__grade">
                <div class="od-empresa__canais">
                    <h2 id="titulo-contato">Endereço e contato da empresa</h2>
                    <div class="od-empresa__item">
                        <svg class="od-empresa__icone" aria-hidden="true"><use href="#od-telefone-empresa"/></svg>
                        <div class="od-empresa__telefone">
                            <h3>{{ count($telefones) > 1 ? 'Telefones' : 'Telefone' }}</h3>
                            @if($telefones)
                                <div class="od-empresa__numeros">
                                    @foreach($telefones as $numero => $formatado)
                                        <a href="tel:{{ $numero }}" aria-label="Ligar para {{ $formatado }}">{{ $formatado }}</a>
                                    @endforeach
                                </div>
                            @else
                                <p>Telefone indisponível no cadastro deste CNPJ. Procure o site oficial da empresa.</p>
                            @endif
                        </div>
                    </div>
                    <div class="od-empresa__item">
                        <svg class="od-empresa__icone" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>
                        </svg>
                        <p>A consulta pública não exibe o e-mail da empresa.</p>
                    </div>
                </div>
                <div id="localizacao" class="od-endereco" tabindex="-1">
                    <div class="od-endereco__topo">
                        <svg class="od-empresa__icone" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M20 10c0 5.5-8 12-8 12S4 15.5 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.8"/>
                        </svg>
                        <h3 id="titulo-endereco">Endereço</h3>
                        @if($camposEndereco)
                            <button type="button" class="od-endereco__copiar" hidden
                                    data-copiar-endereco="{{ implode("\n", $linhasEndereco) }}" aria-label="Copiar endereço">
                                <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true">
                                    <rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2"/>
                                </svg>
                                Copiar
                            </button>
                        @endif
                    </div>
                    @if($camposEndereco)
                        <address aria-labelledby="titulo-endereco">
                            <dl>
                                @foreach([
                                    'tipo' => 'Tipo', 'logradouro' => 'Logradouro', 'numero' => 'Número',
                                    'complemento' => 'Complemento', 'bairro' => 'Bairro', 'municipio' => 'Município',
                                    'uf' => 'UF', 'cep' => 'CEP',
                                ] as $campo => $rotulo)
                                    @isset($camposEndereco[$campo])
                                        <div class="od-endereco__{{ $campo }}">
                                            <dt>{{ $rotulo }}</dt>
                                            <dd>{{ $camposEndereco[$campo] }}</dd>
                                        </div>
                                    @endisset
                                @endforeach
                            </dl>
                        </address>
                        <p class="od-empresa__aviso">
                            <svg width="17" height="17" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-9v.5"/>
                            </svg>
                            O endereço do cadastro federal não comprova funcionamento no local.
                        </p>
                    @else
                        <p>Endereço indisponível no cadastro deste CNPJ.</p>
                    @endif
                </div>
            </div>
        </article>

        {{-- ───────── COLUNA PRINCIPAL ───────── --}}
        <div style="display:flex;flex-direction:column;gap:1.25rem;min-width:0;">

            <article id="cadastro" style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.5rem;">
                <h2 style="font-size:1rem;font-weight:700;color:#111827;">Identificação e cadastro</h2>
                <dl style="margin-top:1rem;display:grid;gap:.75rem;grid-template-columns:1fr;font-size:.875rem;">
                    @foreach([
                        'Razão social' => $dados['razao_social'],
                        'Nome fantasia' => $dados['nome_fantasia'],
                        'CNPJ' => $dados['cnpj_formatado'],
                        'Tipo de unidade' => $dados['matriz_filial'] === 'matriz' ? 'Matriz' : 'Filial',
                        'Natureza jurídica' => $dados['natureza_juridica'],
                        'Porte' => $dados['porte'],
                        'Capital social' => $dados['capital_social'] !== null ? \App\Support\Dinheiro::brl((float) $dados['capital_social']) : null,
                        'Início da atividade' => $dataBr($dados['data_inicio_atividade'] ?? null),
                        'Tempo de atividade' => $dados['idade_anos'] !== null ? $dados['idade_anos'].' ano(s)' : null,
                    ] as $rotulo => $valor)
                        <div style="display:flex;justify-content:space-between;gap:1rem;border-bottom:1px solid #f3f4f6;padding-bottom:.6rem;">
                            <dt style="color:#6b7280;">{{ $rotulo }}</dt>
                            <dd style="text-align:right;font-weight:600;color:#111827;">{{ $valor ?: '-' }}</dd>
                        </div>
                    @endforeach
                    @if($dados['eh_filial'])
                        <div style="display:flex;justify-content:space-between;gap:1rem;">
                            <dt style="color:#6b7280;">Matriz</dt>
                            <dd style="text-align:right;font-weight:600;">
                                <a href="{{ route('consulta.show', ['cnpj' => $dados['matriz_cnpj']]) }}" style="color:#1e4fa0;text-decoration:underline;">
                                    {{ \App\Support\Cnpj::formatar($dados['matriz_cnpj']) }}
                                </a>
                            </dd>
                        </div>
                    @endif
                </dl>
            </article>

            <article id="situacao" style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.5rem;">
                <h2 style="font-size:1rem;font-weight:700;color:#111827;">Situação e regularidade</h2>
                <p style="margin-top:.75rem;font-size:.875rem;color:#374151;">
                    Situação cadastral: <strong>{{ $dados['situacao_cadastral'] ?: 'não informada' }}</strong>
                    @if($motivoRelevante)
                        <br>Motivo: {{ $motivo }}
                    @endif
                </p>
                <p style="margin-top:.9rem;border-radius:8px;background:#f9fafb;padding:.75rem 1rem;font-size: 0.875rem;color:#6b7280;">
                    Situação cadastral <strong>não é regularidade fiscal</strong>. Uma empresa ativa pode ter
                    débito inscrito, FGTS irregular ou débito trabalhista, isso só aparece nas certidões de
                    cada órgão, que esta página não emite.
                </p>
            </article>

            @if($cnaes->isNotEmpty())
                <article id="atividades" style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.5rem;">
                    <h2 style="font-size:1rem;font-weight:700;color:#111827;">
                        Atividades econômicas
                        <span style="font-weight:500;color:#6b7280;">· {{ $cnaes->count() }} CNAE(s)</span>
                    </h2>
                    @if($cnaePrincipal)
                        <div style="margin-top:.9rem;border-radius:8px;background:#eaf1fb;padding:.75rem 1rem;font-size:.875rem;">
                            <span style="font-family:ui-monospace,monospace;font-weight:700;color:#133a73;">{{ $cnaePrincipal['codigo'] }}</span>
                            <span style="margin-left:.5rem;color:#111827;">{{ $cnaePrincipal['descricao'] }}</span>
                            <span style="margin-left:.5rem;font-size: 0.875rem;font-weight:800;text-transform:uppercase;color:#374151;">principal</span>
                        </div>
                    @endif
                    @if($cnaesSecundarios->isNotEmpty())
                        <ul style="margin-top:.9rem;display:flex;flex-direction:column;gap:.5rem;font-size:.875rem;">
                            @foreach($cnaesSecundarios as $cnae)
                                <li style="display:flex;gap:.75rem;">
                                    <span style="font-family:ui-monospace,monospace;color:#6b7280;">{{ $cnae['codigo'] }}</span>
                                    <span style="color:#111827;">{{ $cnae['descricao'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @endif

            <article id="tributacao" style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.5rem;">
                <h2 style="font-size:1rem;font-weight:700;color:#111827;">Tributação</h2>
                <p style="margin-top:.5rem;font-size:.875rem;color:#374151;">
                    Regime atual: <strong style="color:#111827;">{{ $dados['regime_tributario'] ?: 'Não informado' }}</strong>
                </p>
                @if($dados['regime_tributario_nota'] ?? null)
                    <p style="font-size: 0.875rem;color:#6b7280;">{{ $dados['regime_tributario_nota'] }}</p>
                @endif

                <dl style="margin-top:1rem;display:grid;gap:.75rem;font-size:.875rem;">
                    @foreach([
                        'Optante pelo Simples' => ($dados['simples_nacional'] ?? false) ? 'Sim' : 'Não',
                        'Opção pelo Simples em' => $dataBr($dados['data_opcao_simples'] ?? null),
                        'Exclusão do Simples em' => $dataBr($dados['data_exclusao_simples'] ?? null),
                        'MEI' => ($dados['mei'] ?? false) ? 'Sim' : 'Não',
                    ] as $rotulo => $valor)
                        <div style="display:flex;justify-content:space-between;gap:1rem;border-bottom:1px solid #f3f4f6;padding-bottom:.6rem;">
                            <dt style="color:#6b7280;">{{ $rotulo }}</dt>
                            <dd style="text-align:right;font-weight:600;color:#111827;">{{ $valor ?: '-' }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if($historicoRegime->isNotEmpty())
                    <h3 style="margin-top:1.5rem;font-size:.875rem;font-weight:700;color:#111827;">Forma de tributação por ano</h3>
                    <p style="font-size: 0.875rem;color:#6b7280;">Publicado pela Receita Federal. Não é declaração do contribuinte para o ano corrente.</p>
                    <div style="margin-top:.75rem;overflow-x:auto;">
                        <table style="width:100%;border-collapse:collapse;font-size:.875rem;">
                            <thead>
                                <tr style="border-bottom:1px solid #e5e7eb;">
                                    <th style="padding:.5rem 1rem .5rem 0;text-align:left;font-size: 0.875rem;text-transform:uppercase;letter-spacing:.06em;color:#6b7280;">Ano</th>
                                    <th style="padding:.5rem 0;text-align:left;font-size: 0.875rem;text-transform:uppercase;letter-spacing:.06em;color:#6b7280;">Forma</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($historicoRegime as $linha)
                                    <tr style="border-bottom:1px solid #f3f4f6;">
                                        <td style="padding:.5rem 1rem .5rem 0;font-family:ui-monospace,monospace;color:#374151;">{{ $linha['ano'] }}</td>
                                        <td style="padding:.5rem 0;color:#111827;">{{ $linha['forma'] ?: '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </article>

            <article id="socios" style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.5rem;">
                <h2 style="font-size:1rem;font-weight:700;color:#111827;">
                    Quadro societário
                    <span style="font-weight:500;color:#6b7280;">· {{ $qsa->count() }} registro(s)</span>
                </h2>
                @if($qsa->isNotEmpty())
                    {{-- Estilo em classe, não inline: a versão mobile precisa sobrepor padding e
                         alinhamento das células, e `style=` inline vence qualquer media query. --}}
                    <div class="od-tabela-rolagem" style="margin-top:1rem;" data-socios-lista>
                        <table class="od-tabela od-tabela--socios" id="lista-socios">
                            <thead>
                                <tr>
                                    <th>Nome</th>
                                    <th>Qualificação</th>
                                    <th>Entrada</th>
                                    <th class="od-tabela__acoes">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($qsa as $socio)
                                    @php
                                        // O tipo vem do `identificador_de_socio` da RFB, não do documento
                                        // (que é mascarado). Sem ele não dá para dizer se o sócio se
                                        // consulta por CPF ou por CNPJ, e o filtro do modal chutaria.
                                        $tipoSocio = $socio['tipo'] ?? null;
                                        $rotuloTipo = match ($tipoSocio) {
                                            'PF' => 'Pessoa física · CPF',
                                            'PJ' => 'Pessoa jurídica · CNPJ',
                                            'estrangeiro' => 'Sócio estrangeiro',
                                            default => null,
                                        };
                                    @endphp
                                    <tr>
                                        {{-- `data-rotulo` é o cabeçalho da coluna repetido: no celular a linha
                                             vira cartão, o <thead> some e sem o rótulo a data ficaria solta. --}}
                                        <td data-rotulo="Nome" class="od-tabela__nome">
                                            <span style="font-weight:600;">{{ $socio['nome'] ?: '-' }}</span>
                                            @if($rotuloTipo)
                                                <span style="display:block;margin-top:.15rem;font-size: 0.875rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:{{ $tipoSocio === 'PJ' ? '#133a73' : '#065f46' }};">{{ $rotuloTipo }}</span>
                                            @endif
                                        </td>
                                        <td data-rotulo="Qualificação">{{ $socio['qualificacao'] ?: '-' }}</td>
                                        <td data-rotulo="Entrada" class="od-tabela__mono">{{ $dataBr($socio['data_entrada'] ?? null) ?: '-' }}</td>
                                        <td class="od-tabela__acoes">
                                            {{-- Consultar abre o catálogo já no documento DESTE sócio; monitorar
                                                 leva ao cadastro. Os dois em toda linha de propósito: a plataforma
                                                 faz as duas coisas e a página só mostrava a primeira. --}}
                                            <button type="button" data-abrir="modal-catalogo" data-filtro="{{ $tipoSocio === 'PJ' ? 'PJ' : ($tipoSocio === 'PF' ? 'PF' : '') }}"
                                                    class="od-tabela__btn od-tabela__btn--primario">
                                                Consultar
                                            </button>
                                            <a href="{{ route('signup') }}?origem=monitorar-socio" class="od-tabela__btn">
                                                Monitorar
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($qsa->count() > 10)
                        {{-- Só no celular: cada sócio vira um cartão de ~5 linhas, e um quadro de 212
                             sócios levava a página a 61.113px (72 telas), com 91,5% disso sendo esta
                             seção. Tudo que vem depois — download do dossiê, CTA de certidões, rodapé —
                             ficava fora de alcance. No desktop a tabela continua inteira. --}}
                        <button type="button" class="od-socios-mais" data-socios-mais
                                aria-expanded="false" aria-controls="lista-socios">
                            Ver todos os {{ $qsa->count() }} sócios
                        </button>
                    @endif
                @else
                    <p style="margin-top:.75rem;font-size:.875rem;color:#6b7280;">
                        A Receita Federal não publica quadro societário para este CNPJ. É o caso normal de
                        empresário individual e MEI, onde não existe sócio a declarar.
                    </p>
                @endif

                {{-- Canal LGPD do titular: a página é indexável, então o nome do sócio pessoa física
                     aparece no buscador. O corte é na hora, ao enviar o pedido (11/12/2026). --}}
                <p style="margin-top:.9rem;font-size:.875rem;color:#6b7280;">
                    @if(($dados['socios_ocultos'] ?? 0) > 0)
                        {{ $dados['socios_ocultos'] }} {{ $dados['socios_ocultos'] === 1 ? 'sócio oculto' : 'sócios ocultos' }} a pedido do titular (LGPD).
                    @endif
                    Seu nome aparece aqui e você não quer que ele seja exibido?
                    <a href="{{ route('consulta.remocao', ['cnpj' => $cnpjInformado]) }}" rel="nofollow" style="color:#133a73;text-decoration:underline;">Peça a remoção</a>.
                </p>

                @if($catalogo)
                    {{-- Faixa de ação, não um link discreto no rodapé da seção: o botão anterior era
                         uma linha de texto sublinhada e ninguém enxergava que dava para ir adiante. --}}
                    <div style="margin-top:1.25rem;border:1px solid #cbd5e1;border-radius:12px;background:#f8fbff;padding:1.1rem 1.25rem;">
                        <p style="font-size:.9375rem;font-weight:700;color:#111827;">
                            Cada sócio pode ser consultado e monitorado
                        </p>
                        <p style="margin-top:.35rem;font-size: 0.875rem;color:#6b7280;">
                            {{ $totalPf }} fontes aceitam CPF e {{ $totalPj }} aceitam CNPJ, sócio pessoa física e
                            sócio holding têm caminho próprio. <strong style="color:#374151;">Monitorar</strong> é o
                            outro lado: em vez de consultar de novo, a plataforma avisa quando algo muda.
                        </p>
                        <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.9rem;">
                            <button type="button" data-abrir="modal-catalogo" data-filtro="PF"
                                    style="display:inline-flex;align-items:center;gap:.4rem;border:1px solid #1e4fa0;border-radius:8px;background:#1e4fa0;padding:.6rem 1.1rem;font-size:.875rem;font-weight:700;color:#fff;cursor:pointer;">
                                Ver as {{ $totalPf }} consultas por CPF
                                <span aria-hidden="true">→</span>
                            </button>
                            <button type="button" data-abrir="modal-catalogo" data-filtro=""
                                    style="display:inline-flex;align-items:center;gap:.4rem;border:1px solid #1e4fa0;border-radius:8px;background:transparent;padding:.6rem 1.1rem;font-size:.875rem;font-weight:700;color:#133a73;cursor:pointer;">
                                Ver o catálogo inteiro ({{ count($catalogo) }})
                            </button>
                            <a href="{{ route('signup') }}?origem=monitorar-socio"
                               style="display:inline-flex;align-items:center;gap:.4rem;border:1px solid #cbd5e1;border-radius:8px;padding:.6rem 1.1rem;font-size:.875rem;font-weight:700;color:#374151;">
                                Monitorar sócios
                            </a>
                        </div>
                        <p style="margin-top:.7rem;font-size: 0.875rem;color:#6b7280;">
                            Esta página não mostra o documento do sócio, nem a Receita publica ele inteiro.
                            A consulta acontece dentro da plataforma, com o documento que você já tem.
                        </p>
                    </div>
                @endif
            </article>

            <article id="origem" style="border:1px solid #e5e7eb;border-radius:12px;background:#f9fafb;padding:1.5rem;">
                <h2 style="font-size:1rem;font-weight:700;color:#111827;">De onde vem e o que não cobre</h2>
                <p style="margin-top:.6rem;font-size:.875rem;color:#374151;">
                    Origem: dados abertos da Receita Federal, servidos por
                    <a href="https://minhareceita.org" rel="nofollow noopener" target="_blank" style="text-decoration:underline;">minhareceita.org</a>.
                    A RFB republica a base uma vez por mês, um CNPJ aberto ou alterado nos últimos dias pode
                    ainda não constar.
                    @if($consultadoEm)
                        Consulta desta página: {{ \Illuminate\Support\Carbon::parse($consultadoEm)->format('d/m/Y H:i') }}.
                    @endif
                </p>
                <ul style="margin-top:.75rem;padding-left:1.25rem;list-style:disc;font-size:.875rem;color:#374151;line-height:1.8;">
                    <li><strong>Não é certidão.</strong> Não substitui CND federal, estadual, municipal, FGTS ou CNDT.</li>
                    <li><strong>Não lista as filiais</strong> do mesmo CNPJ raiz, a base aberta é consultada por estabelecimento.</li>
                    <li><strong>Não traz CPF de sócio.</strong> A própria RFB publica o CPF mascarado; esta página não republica nem o mascarado.</li>
                    <li><strong>Não tem inscrição estadual ou municipal</strong>: nenhuma das duas está no cadastro federal.</li>
                </ul>
            </article>

            @if($faq)
                <article style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.5rem;">
                    <h2 style="font-size:1rem;font-weight:700;color:#111827;">Perguntas sobre este CNPJ</h2>
                    <div style="margin-top:.75rem;">
                        @foreach($faq as $item)
                            <details style="border-bottom:1px solid #f3f4f6;padding:.75rem 0;">
                                <summary style="cursor:pointer;font-size:.875rem;font-weight:600;color:#111827;">{{ $item['q'] }}</summary>
                                <p style="margin-top:.5rem;font-size:.875rem;color:#374151;">{{ $item['a'] }}</p>
                            </details>
                        @endforeach
                    </div>
                </article>
            @endif
        </div>

        {{-- ───────── SIDEBAR ───────── --}}
        {{-- Sem `style=` inline: o celular precisa trocar o `display` para `contents` e declaração
             inline vence media query. O layout da coluna mora no <style> abaixo. --}}
        <aside data-dossie-aside>
            <div style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.25rem;">
                <h2 style="font-size: 0.875rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;">Resumo</h2>
                <dl style="margin-top:.9rem;display:flex;flex-direction:column;gap:.6rem;font-size: 0.875rem;">
                    @foreach(array_filter([
                        'CNPJ' => $dados['cnpj_formatado'],
                        'Situação' => $dados['situacao_cadastral'],
                        'Abertura' => $dataBr($dados['data_inicio_atividade'] ?? null),
                        'Idade' => $dados['idade_anos'] !== null ? $dados['idade_anos'].' ano(s)' : null,
                        'Porte' => $dados['porte'],
                        'Capital social' => $dados['capital_social'] !== null ? \App\Support\Dinheiro::brl((float) $dados['capital_social']) : null,
                        'Município' => isset($camposEndereco['municipio']) ? $cidadeUf : null,
                        'Sócios' => (string) $qsa->count(),
                        'CNAEs' => (string) $cnaes->count(),
                        'Regime' => $dados['regime_tributario'],
                    ]) as $rotulo => $valor)
                        <div style="display:flex;justify-content:space-between;gap:.75rem;">
                            <dt style="color:#6b7280;">{{ $rotulo }}</dt>
                            <dd style="text-align:right;font-weight:600;color:#111827;">{{ $valor }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p style="margin-top:.9rem;border-top:1px solid #f3f4f6;padding-top:.75rem;font-size: 0.875rem;color:#6b7280;">
                    Tudo nesta coluna é dado real da consulta, nada aqui está bloqueado por cadastro.
                </p>
            </div>

            <div style="border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:1.25rem;">
                <h2 style="font-size: 0.875rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;">Baixar o dossiê</h2>
                <div style="margin-top:.75rem;display:flex;flex-wrap:wrap;gap:.5rem;">
                    @foreach(['pdf' => 'PDF', 'csv' => 'CSV', 'json' => 'JSON'] as $formato => $rotulo)
                        <a href="{{ route('consulta.export', ['cnpj' => $dados['cnpj'], 'formato' => $formato]) }}"
                           style="border:1px solid #1e4fa0;border-radius:8px;padding:.5rem 1rem;font-size: 0.875rem;font-weight:700;color:#133a73;">{{ $rotulo }}</a>
                    @endforeach
                </div>
                <p style="margin-top:.75rem;font-size: 0.875rem;color:#6b7280;">Gratuito e sem cadastro.</p>
            </div>

            <div style="border:2px solid #facc15;border-radius:12px;background:#fff;padding:1.25rem;">
                <h2 style="font-size:.9375rem;font-weight:700;color:#111827;">Precisa das certidões deste CNPJ?</h2>
                <p style="margin-top:.5rem;font-size: 0.875rem;color:#6b7280;">
                    CND Federal, Estadual, Municipal, FGTS, CNDT e SINTEGRA saem com comprovante arquivado e
                    monitoramento do que mudar depois.
                </p>
                <a href="{{ route('signup') }}" class="btn-cta btn-cta--block" style="margin-top:.9rem;">Criar conta grátis</a>
            </div>
        </aside>
    </div>
</section>
</div>{{-- /data-dossie-escopo --}}

@if($catalogo)
    @include('landing_page.partials.modal-catalogo', [
        'id' => 'modal-catalogo',
        'fontes' => $catalogo,
        'totalPj' => $totalPj,
        'totalPf' => $totalPf,
    ])
@endif

<script>
    (function () {
        const botao = document.querySelector('[data-copiar-endereco]');
        if (!botao || !navigator.clipboard?.writeText) return;

        botao.hidden = false;
        botao.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(botao.dataset.copiarEndereco);
            } catch {
                window.showToast?.('Não foi possível copiar. Selecione o endereço e copie manualmente.', 'error');
                return;
            }
            window.showToast?.('Endereço copiado.', 'success', 2400);
        });
    })();

    // A barra pode ocupar mais linhas após a troca de fonte, zoom ou rotação do aparelho.
    // Os links continuam sendo âncoras nativas, inclusive quando o JavaScript está desativado.
    (function () {
        const barra = document.querySelector('[data-dossie-nav]');
        if (!barra || !window.ResizeObserver) return;

        new ResizeObserver(() => {
            barra.parentElement.style.setProperty('--od-nav-h', barra.offsetHeight + 'px');
        }).observe(barra);
    })();

    // Corte da lista de sócios no celular. O botão nasce visível só abaixo de 768px (CSS), e o
    // corte é feito por `:nth-child` — sem JS a lista aparece inteira, que é o pior caso aceitável.
    (function () {
        var botao = document.querySelector('[data-socios-mais]');
        var lista = document.querySelector('[data-socios-lista]');
        if (!botao || !lista) { return; }

        botao.addEventListener('click', function () {
            lista.setAttribute('data-aberto', '');
            botao.setAttribute('aria-expanded', 'true');
            botao.remove();
        });
    })();
</script>

<style>
    .od-consulta-contato {
        width: fit-content; margin-top: 1rem; padding: .75rem 1rem;
        background: #153456; border-left: 3px solid #93c5fd; border-radius: 0 10px 10px 0;
        font-size: 1rem; line-height: 1.5; color: #fff;
    }
    .od-consulta-contato p { font-size: .875rem; color: #dbeafe; margin-top: .25rem; }
    .od-consulta-contato__numeros { display: flex; align-items: center; flex-wrap: wrap; column-gap: 1.25rem; }
    .od-consulta-contato a {
        display: inline-flex; gap: .4rem; align-items: center; min-height: 44px; font-weight: 700;
        color: #fff; white-space: nowrap; text-decoration: underline; text-underline-offset: .25em;
    }
    .od-consulta-contato a:hover { color: #fde68a; }
    .od-consulta-contato a:focus-visible { outline: 2px solid #facc15; outline-offset: 3px; border-radius: 4px; }

    /* Até 1023px o cabeçalho público já reserva sua altura no scroll-padding de html. */
    [data-dossie-escopo] {
        --od-header-h: var(--altura-cabecalho, 72px);
        --od-nav-h: 3.375rem;
        --od-margem: calc(var(--od-header-h) - var(--altura-cabecalho, 0px) + var(--od-nav-h) + 1rem);
    }

    [data-dossie-nav] { position: sticky; top: var(--od-header-h); z-index: 20; }

    [data-dossie-grid] article, .od-empresa #localizacao { scroll-margin-top: var(--od-margem); }

    [data-dossie-grid] { grid-template-columns: minmax(0, 1fr); }

    [data-dossie-aside] { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }

    /* Fora do celular a lista nunca é cortada, então o botão não existe. Esta regra precisa vir
       ANTES do bloco `max-width: 767px`: as duas têm a mesma especificidade (uma classe), e a
       última do arquivo é que vale — invertido, o `display: none` daqui matava o botão no celular. */
    .od-socios-mais {
        display: none;
        width: 100%;
        margin-top: .85rem;
        border: 1px solid #cbd5e1;
        border-radius: 9px;
        background: #fff;
        padding: .7rem 1rem;
        font-size: 0.875rem;
        font-weight: 700;
        color: #133a73;
        cursor: pointer;
    }

    /* ─────────── Barra de seções ─────────── */
    .od-secoes {
        max-width: 72rem; margin: 0 auto; padding: .25rem 1rem;
        display: flex; flex-wrap: wrap; gap: 0 clamp(.75rem, 1.8vw, 1.5rem);
    }
    .od-secoes a {
        display: inline-flex; align-items: center; gap: .375rem; min-height: 44px;
        font-size: .875rem; line-height: 1.35; font-weight: 600; color: var(--ui-text-soft);
        white-space: nowrap; border-radius: .5rem;
    }
    .od-secoes a[href="#contato"] {
        padding: 0 .75rem; color: var(--ui-tint-action-text); background: var(--ui-tint-action-bg);
        box-shadow: inset 0 0 0 1px var(--ui-tint-action-border); font-weight: 700;
    }
    .od-secoes a:hover, .od-empresa__numeros a:hover {
        color: var(--ui-action); text-decoration: underline; text-underline-offset: .2em;
    }
    .od-secoes a:focus-visible, .od-empresa:focus-visible, .od-empresa :focus-visible {
        outline: 2px solid var(--ui-action); outline-offset: 2px;
    }

    /* ─────────── Contato e localização ─────────── */
    .od-empresa {
        grid-column: 1 / -1; min-width: 0; padding: .875rem 1.25rem;
        background: var(--ui-surface); color: var(--ui-text);
        border: 1px solid var(--ui-border-soft); border-radius: 12px; line-height: 1.35;
    }
    .od-empresa h2 { font-weight: 700; font-size: 1.125rem; }
    .od-empresa h3 { font-weight: 700; font-size: 1rem; }
    .od-empresa__grade {
        display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 1rem;
    }
    .od-empresa__canais { display: grid; align-content: start; gap: .5rem; }
    .od-empresa__item { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: .5rem; }
    .od-empresa__telefone { display: flex; align-items: center; flex-wrap: wrap; gap: .25rem .75rem; }
    .od-empresa svg { fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linejoin: round; stroke-linecap: round; }
    .od-empresa__icone {
        width: 1.875rem; height: 1.875rem; padding: .375rem; border-radius: .5rem;
        background: var(--ui-tint-action-bg); color: var(--ui-action);
    }
    .od-empresa p { font-size: .875rem; color: var(--ui-text-soft); }
    .od-empresa__numeros { display: flex; flex-wrap: wrap; gap: 0 .875rem; }
    .od-empresa__numeros a {
        display: inline-flex; align-items: center; min-height: 44px; white-space: nowrap;
        font-size: 1rem; font-weight: 700; color: var(--ui-tint-action-text);
        text-decoration: underline; text-underline-offset: .2em;
    }
    .od-empresa #localizacao { border-left: 1px solid var(--ui-border-soft); padding-left: 1rem; }
    .od-endereco { container-type: inline-size; min-width: 0; }
    .od-endereco__topo { display: flex; align-items: center; gap: .625rem; }
    .od-endereco__copiar:not([hidden]) {
        display: inline-flex; align-items: center; justify-content: center; gap: .375rem;
        margin-left: auto; min-height: 44px; padding: 0 .625rem; border-radius: .5rem;
        color: var(--ui-action); font-weight: 600; font-size: .875rem; cursor: pointer;
    }
    .od-endereco__copiar:hover { background: var(--ui-tint-action-bg); }
    .od-endereco address { font-style: normal; margin-top: .25rem; }
    .od-endereco dl {
        display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); grid-auto-flow: dense;
        gap: .5rem .75rem; overflow-wrap: anywhere;
    }
    .od-endereco dt { font-size: .875rem; font-weight: 500; color: var(--ui-text-muted); }
    .od-endereco dd { font-size: 1rem; font-weight: 600; margin: 0; }
    .od-endereco__logradouro:where(:not(:first-child), :not(:has(+ .od-endereco__numero))),
    .od-endereco__complemento { grid-column: 1 / -1; }
    .od-endereco__complemento dd { white-space: pre-line; font-weight: 500; color: var(--ui-text-soft); }
    .od-endereco__cep dd { font-variant-numeric: tabular-nums; }
    @container (width < 31rem) {
        .od-endereco dl { display: flex; flex-direction: column; gap: .375rem; }
        .od-endereco dl > div { display: grid; grid-template-columns: 6.25rem minmax(0, 1fr); gap: .5rem; align-items: baseline; }
    }
    @container (width < 20rem) {
        .od-endereco dl > .od-endereco__complemento { display: block; }
    }
    @container (min-width: 31rem) {
        .od-endereco dl { grid-template-columns: repeat(12, minmax(0, 1fr)); }
        .od-endereco__tipo { grid-column: span 2; }
        .od-endereco__logradouro { grid-column: span 7; }
        .od-endereco__logradouro:first-child { grid-column: span 9; }
        .od-endereco__numero, .od-endereco__cep { grid-column: span 3; }
        .od-endereco__bairro, .od-endereco__municipio { grid-column: span 4; }
        .od-endereco__complemento { grid-column: span 5; grid-row: span 2; }
        .od-endereco__complemento ~ .od-endereco__municipio { grid-column: span 3; }
        .od-endereco__complemento ~ .od-endereco__uf { grid-column: span 4; }
    }
    .od-empresa .od-empresa__aviso {
        display: flex; align-items: flex-start; gap: .5rem; margin-top: .5rem;
        padding-top: .5rem; border-top: 1px solid var(--ui-border-soft);
    }
    .od-empresa__aviso svg { flex: none; margin-top: .125rem; color: var(--ui-action); }
    .od-empresa:target, .od-empresa:has(#localizacao:target) { border-color: var(--ui-tint-action-border); }
    @media (min-width: 768px) {
        /* Quando os dois lados estão alinhados, o título também fica visível em #localizacao. */
        .od-empresa #localizacao { scroll-margin-top: calc(var(--od-margem) + 1rem); }
    }

    /* ─────────── Tabelas do dossiê ─────────── */
    .od-tabela { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .od-tabela thead tr { border-bottom: 1px solid #e5e7eb; }
    .od-tabela th {
        padding: .5rem 1rem .5rem 0; text-align: left; font-size: 0.875rem;
        text-transform: uppercase; letter-spacing: .06em; color: #6b7280;
    }
    .od-tabela tbody tr { border-bottom: 1px solid #f3f4f6; }
    .od-tabela td { padding: .65rem 1rem .65rem 0; color: #374151; vertical-align: top; }
    .od-tabela__nome { color: #111827; }
    .od-tabela__mono { font-family: ui-monospace, monospace; color: #6b7280; }
    .od-tabela th.od-tabela__acoes, .od-tabela td.od-tabela__acoes {
        padding-right: 0; text-align: right; white-space: nowrap;
    }
    .od-tabela__btn {
        display: inline-block; border: 1px solid #cbd5e1; border-radius: 7px;
        padding: .35rem .7rem; font-size: 0.875rem; font-weight: 700; color: #374151;
        background: transparent; cursor: pointer;
    }
    .od-tabela__btn--primario { border-color: #1e4fa0; background: #eaf1fb; color: #133a73; }
    .od-tabela__acoes .od-tabela__btn + .od-tabela__btn { margin-left: .35rem; }

    @media (max-width: 767px) {
        [data-dossie-escopo] { --od-nav-h: 5rem; }
        .od-secoes { gap: 0 .625rem; padding-inline: .75rem; }
        .od-secoes a { min-height: 36px; }
        .od-secoes a[href="#contato"] { padding-inline: .5rem; }

        /* O contato precede também o Resumo, que sobe no celular. */
        .od-empresa { order: -2; padding: .75rem .875rem; }
        .od-empresa h2 { font-size: 1rem; }
        .od-empresa__grade { grid-template-columns: minmax(0, 1fr); gap: .625rem; }
        .od-empresa__canais { gap: .25rem; }
        .od-empresa #localizacao {
            padding: .125rem 0 0; border-left: 0; border-top: 1px solid var(--ui-border-soft);
        }

        /* Quadro societário: 4 colunas não cabem em 390px e viravam rolagem lateral dentro do
           cartão. Cada linha vira um cartão empilhado, com o cabeçalho da coluna virando rótulo. */
        .od-tabela-rolagem { overflow-x: visible; }
        .od-tabela--socios thead {
            position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
            overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0;
        }
        .od-tabela--socios, .od-tabela--socios tbody, .od-tabela--socios tr, .od-tabela--socios td { display: block; }
        .od-tabela--socios tbody tr {
            border: 1px solid #e5e7eb; border-radius: 10px;
            padding: .85rem .95rem; margin-bottom: .75rem; background: #fff;
        }
        .od-tabela--socios tbody tr:last-child { margin-bottom: 0; }
        .od-tabela--socios td { padding: .3rem 0; }
        .od-tabela--socios td[data-rotulo]::before {
            content: attr(data-rotulo); display: block; margin-bottom: .1rem;
            font-size: 0.875rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: .06em; color: #9ca3af;
        }
        .od-tabela--socios td.od-tabela__acoes {
            text-align: left; white-space: normal;
            display: flex; flex-wrap: wrap; gap: .4rem;
            margin-top: .5rem; padding-top: .6rem; border-top: 1px solid #f3f4f6;
        }
        .od-tabela--socios .od-tabela__acoes .od-tabela__btn { margin-left: 0; flex: 1 1 auto; text-align: center; }

        /* Corte da lista: 10 sócios visíveis até alguém pedir o resto. */
        [data-socios-lista]:not([data-aberto]) .od-tabela--socios tbody tr:nth-child(n+11) { display: none; }
        .od-socios-mais { display: block; }

        /* Resumo sobe para o topo. A coluna lateral desempilha DEPOIS de tudo no celular, e um
           resumo que só aparece no fim da página não é resumo. `display: contents` dissolve o
           <aside> para que os três cartões virem itens da grade e possam ser ordenados. */
        [data-dossie-aside] { display: contents; }
        [data-dossie-aside] > :first-child { order: -1; }
    }

    /* Sem medição por JavaScript, reserve a terceira linha nos celulares mais estreitos. */
    @media (max-width: 359px) {
        [data-dossie-escopo] { --od-nav-h: 7.375rem; }
    }

    @media (min-width: 1024px) {
        [data-dossie-grid] { grid-template-columns: minmax(0, 2fr) minmax(0, 21rem); align-items: start; }
        [data-dossie-aside] { position: sticky; top: calc(var(--od-header-h) + var(--od-nav-h) + 1rem); }
    }
</style>
@else
{{-- ───────────────────── ESTADO SEM CONSULTA ───────────────────── --}}
<section style="background:#fff;">
    <div style="max-width:72rem;margin:0 auto;padding:3rem 1rem;">
        <h2 style="font-size:1.5rem;font-weight:700;color:#111827;">O que a consulta devolve</h2>
        <div style="margin-top:1.5rem;display:grid;gap:1.25rem;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));">
            @foreach([
                ['Cartão CNPJ completo', 'Razão social, nome fantasia, natureza jurídica, porte, capital social e data de abertura.'],
                ['Situação cadastral', 'Ativa, baixada, suspensa ou inapta, com o motivo que a Receita registrou.'],
                ['Endereço e contato', 'Logradouro, número, complemento, bairro, município, UF, CEP e telefones.'],
                ['Atividades econômicas', 'CNAE principal e todas as secundárias, com código e descrição.'],
                ['Quadro societário', 'Sócios e administradores, qualificação e data de entrada na sociedade.'],
                ['Regime tributário', 'Simples, MEI ou lucro real/presumido, com o histórico ano a ano publicado pela RFB.'],
            ] as [$titulo, $texto])
                <div style="border:1px solid #e5e7eb;border-radius:12px;background:#f8fbff;padding:1.25rem;">
                    <h3 style="font-weight:700;color:#111827;">{{ $titulo }}</h3>
                    <p style="margin-top:.5rem;font-size:.875rem;color:#6b7280;">{{ $texto }}</p>
                </div>
            @endforeach
        </div>

        <div style="margin-top:2.5rem;border:1px solid #e5e7eb;border-radius:12px;background:#f9fafb;padding:1.5rem;">
            <h3 style="font-size:1rem;font-weight:700;color:#111827;">Grátis de verdade</h3>
            <p style="margin-top:.5rem;font-size:.875rem;color:#374151;">
                Sem cadastro, sem cartão e sem limite diário. O dado é público, vem dos dados abertos da
                Receita Federal, republicados mensalmente. O download em PDF, CSV e JSON também é livre.
                Não é certidão e não substitui CND.
            </p>
        </div>
    </div>
</section>
@endif

<style>
    .od-consulta #cnpj::placeholder { color: var(--ui-text-muted); opacity: 1; }

    /* ─────────── Tema escuro ───────────
       As cores desta página são `style=` inline, e inline só perde para `!important`. Em vez de
       reescrever cada atributo, estas regras casam pelo VALOR inline e o trocam pelo token do tema
       (o mesmo vocabulário de resources/css/dark-theme.css). No claro nenhuma regra daqui vale.

       Ficam como estão, de propósito: a faixa azul do topo (#0b1f3a, já escura), o texto branco e
       amarelo dela e os selos de situação (fundo escuro, texto branco).

       🔴 Cor NOVA em `style=` dentro de `.od-consulta` precisa de linha aqui. Sem ela o elemento
       fica claro no meio do cartão escuro, ou o texto herda o claro do tema sobre um fundo branco
       (foi o bug da tabela de tributação, 29/11/2026). Cada valor termina em `;` no seletor para
       que `#fff` não case com o começo de outra cor. */
    [data-theme="dark"] .od-consulta [style*="background:#fff;"] { background: var(--ui-surface) !important; }
    [data-theme="dark"] .od-consulta [style*="background:#f8fbff;"] { background: var(--ui-canvas) !important; }
    [data-theme="dark"] .od-consulta [style*="background:#f9fafb;"] { background: var(--ui-surface-muted) !important; }
    [data-theme="dark"] .od-consulta [style*="background:#eaf1fb;"] { background: var(--ui-tint-action-bg) !important; }

    [data-theme="dark"] .od-consulta [style*="color:#111827;"] { color: var(--ui-text) !important; }
    [data-theme="dark"] .od-consulta [style*="color:#374151;"] { color: var(--ui-text-soft) !important; }
    [data-theme="dark"] .od-consulta [style*="color:#6b7280;"] { color: var(--ui-text-muted) !important; }
    [data-theme="dark"] .od-consulta [style*="color:#9ca3af;"] { color: var(--ui-text-faint) !important; }
    [data-theme="dark"] .od-consulta [style*="color:#133a73;"],
    [data-theme="dark"] .od-consulta [style*="color:#1e4fa0;"] { color: var(--ui-action) !important; }
    /* Tipo do sócio PF (o PJ sai em #133a73, acima). */
    [data-theme="dark"] .od-consulta [style*="color:#065f46;"] { color: var(--ui-tint-green-text) !important; }

    [data-theme="dark"] .od-consulta [style*="solid #e5e7eb;"],
    [data-theme="dark"] .od-consulta [style*="solid #f3f4f6;"] { border-color: var(--ui-border-soft) !important; }
    [data-theme="dark"] .od-consulta [style*="solid #cbd5e1;"] { border-color: var(--ui-border) !important; }
    [data-theme="dark"] .od-consulta [style*="solid #1e4fa0;"] { border-color: var(--ui-action) !important; }
    /* Botão cheio: fundo e borda no azul sólido, que segura o texto branco. Vem depois da borda
       de contorno acima porque os dois casam no mesmo elemento. */
    [data-theme="dark"] .od-consulta [style*="background:#1e4fa0;"] {
        background: var(--ui-action-solido) !important;
        border-color: var(--ui-action-solido) !important;
    }

    /* Classes do <style> do dossiê: sem inline, basta especificidade maior. */
    [data-theme="dark"] .od-consulta .od-tabela thead tr,
    [data-theme="dark"] .od-consulta .od-tabela tbody tr { border-color: var(--ui-border-soft); }
    [data-theme="dark"] .od-consulta .od-tabela th { color: var(--ui-text-muted); }
    [data-theme="dark"] .od-consulta .od-tabela td { color: var(--ui-text-soft); }
    [data-theme="dark"] .od-consulta .od-tabela__nome { color: var(--ui-text); }
    [data-theme="dark"] .od-consulta .od-tabela__mono { color: var(--ui-text-muted); }
    [data-theme="dark"] .od-consulta .od-tabela__btn { border-color: var(--ui-border); color: var(--ui-text-soft); }
    [data-theme="dark"] .od-consulta .od-tabela__btn--primario {
        border-color: var(--ui-action); background: var(--ui-tint-action-bg); color: var(--ui-action);
    }
    [data-theme="dark"] .od-consulta .od-socios-mais {
        border-color: var(--ui-border); background: var(--ui-surface); color: var(--ui-action);
    }
    [data-theme="dark"] .od-consulta .od-tabela--socios tbody tr { background: var(--ui-surface); }
    [data-theme="dark"] .od-consulta .od-tabela--socios td[data-rotulo]::before { color: var(--ui-text-faint); }
    [data-theme="dark"] .od-consulta .od-tabela--socios td.od-tabela__acoes { border-top-color: var(--ui-border-soft); }
</style>
</div>

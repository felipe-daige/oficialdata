{{-- Certidões avulsas de dentro da conta: cada cartão abre o pedido do documento, que já usa o crédito, o saldo e o desconto do plano.
     Desenho de 14/12/2026 (aprovado pelo Felipe sobre o antes e depois): filtros grandes abaixo do título (rádio + :has(), sem
     JavaScript; sem :has() os grupos aparecem todos), cartão com ícone do tipo, para que serve, preço e prazo, e o emissor comum
     do grupo numa linha só. O escolhido fica ao lado (computador) ou na gaveta (celular), por js/ficha-painel.js. --}}
@extends('ficha.layout', ['area' => 'documentos'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\OrgaosFicha;
    // Consultas avulsas de pessoa (11/12/2026): aba própria; o preço depende do estado e do tipo, então vai "a partir de".
    [$consultas, $resto] = collect($documentos)->partition(fn (array $d) => $d['campos'] === 'consulta-pessoa');
    [$porPessoa, $doImovel] = $resto->partition(fn (array $d) => in_array($d['campos'], ['pessoa', 'nacional', 'qualificada'], true));
    $grupos = array_values(array_filter([
        ['imovel', 'Do imóvel', 'casa', 'Matrícula, certidões e IPTU', $doImovel->values()],
        ['pessoa', 'Imóveis da pessoa', 'lupa', 'Onde o CPF ou CNPJ tem imóvel', $porPessoa->values()],
        ['consulta', 'Certidões da pessoa', 'perfil', 'Processos, protestos e tribunais', $consultas->values()],
    ], fn (array $g) => $g[4]->isNotEmpty()));
    // ?aba= abre numa aba pedida (o "Ver todas" das consultas da pessoa); aba que não existe cai na primeira.
    $abaInicial = in_array(request()->query('aba'), array_column($grupos, 0), true) ? request()->query('aba') : ($grupos[0][0] ?? null);
    // Atalho entre os parecidos: quem só quer ler não precisa do inteiro teor, e vice-versa.
    $atalhos = ['matricula' => ['inteiro-teor', 'Precisa para a escritura?'], 'inteiro-teor' => ['matricula', 'Só quer ler?'],
        'pesquisa-previa' => ['pesquisa-nacional', 'Mais de um estado?'], 'pesquisa-nacional' => ['pesquisa-previa', 'Só um estado?']];
    $vendidos = collect($documentos)->keyBy('slug');
    $preco = fn (array $d) => match (true) {
        $d['campos'] === 'consulta-pessoa' => 'a partir de '.AreaFicha::brl((float) DocumentosFicha::aPartirDe($d['slug'])),
        $d['taxa'] !== null => AreaFicha::brl((float) $d['taxa']).($d['cartorio'] ? ' + emolumento' : ''),
        default => null,
    };
    $comFe = fn (array $d) => in_array('Com fé pública', DocumentosFichaPagina::de($d['slug'])['recebe'], true);
@endphp

@section('conteudo')
    <div class="a-docs-tela">
        <header class="a-cab a-docs-cab">
            <h1>Certidões e pesquisas</h1>
        </header>
        @if ($daPessoa ?? null)
            {{-- Veio da página da pessoa: as consultas dela já levam o nome e o documento ao formulário. --}}
            <p class="a-escolhida a-escolhida--faixa" role="status">
                <span class="pp-ini" aria-hidden="true">{{ \App\Support\Ficha\FichaDaPessoa::iniciais($daPessoa['nome']) }}</span>
                <span class="a-escolhida__quem"><span>Consultas para</span> <strong>{{ $daPessoa['nome'] }}</strong> <span class="a-datilo">{{ $daPessoa['documento'] }}</span></span>
                <a class="a-link" href="{{ MarcaFicha::url('/app/certidoes?aba=consulta') }}">Outra pessoa</a>
            </p>
        @endif
        @if (count($grupos) > 1)
            <fieldset class="a-docs-abas">
                <legend class="a-sr">Grupo de documentos</legend>
                @foreach ($grupos as [$chave, $nome, $icone, $apoio, $lista])
                    <label>
                        <input type="radio" name="a-docs-grupo" value="{{ $chave }}" @checked($chave === $abaInicial)>
                        <span class="a-docs-aba">
                            <span class="a-docs-aba__icone">@include('ficha.partials.icone', ['nome' => $icone])</span>
                            <span class="a-docs-aba__texto"><strong>{{ $nome }}</strong><small>{{ $apoio }}</small></span>
                            <b class="a-docs-aba__n">{{ $lista->count() }}</b>
                        </span>
                    </label>
                @endforeach
            </fieldset>
        @endif
        <div class="a-doc-catalogo">
            <div>
                @foreach ($grupos as [$chave, $nome, $icone, $apoio, $lista])
                    @php
                        // O emissor que se repete no grupo vai numa linha só; o cartão só diz o dele quando é outro.
                        $emissores = $lista->map(fn (array $d) => OrgaosFicha::emissor($d['slug']))->filter()->countBy()->sortDesc();
                        $comum = ($emissores->first() ?? 0) > 1 ? $emissores->keys()->first() : null;
                        $slugComum = $comum ? $lista->first(fn (array $d) => OrgaosFicha::emissor($d['slug']) === $comum)['slug'] : null;
                    @endphp
                    <section class="a-docs-grupo" data-docs-grupo="{{ $chave }}" aria-label="{{ $nome }}">
                        @if ($comum)
                            <p class="a-docs-emissor">@include('ficha.partials.orgaos', ['logos' => OrgaosFicha::doDocumento($slugComum), 'tam' => 'p'])Emitidos por: {{ $comum }}</p>
                        @endif
                        <ul class="a-docs">
                            @foreach ($lista as $d)
                                @php
                                    $pagina = DocumentosFichaPagina::de($d['slug']);
                                    $ic = DocumentosFichaPagina::ICONES[$d['slug']] ?? $icone;
                                    $emissorDoc = OrgaosFicha::emissor($d['slug']);
                                    $fe = $comFe($d);
                                    $valor = $preco($d);
                                    $atalho = isset($atalhos[$d['slug']], $vendidos[$atalhos[$d['slug']][0]]) ? $atalhos[$d['slug']] : null;
                                @endphp
                                <li>
                                    <a data-resumo="resumo-{{ $d['slug'] }}" class="a-doc-tile" href="{{ MarcaFicha::url('/app/certidoes/'.$d['slug'].'/pedir') }}{{ $daPessoa && $d['campos'] === 'consulta-pessoa' ? '?pessoa='.$daPessoa['id'] : '' }}">
                                        <span class="a-doc-tile__topo">
                                            <span class="a-doc-tile__icone" data-selo>@include('ficha.partials.icone', ['nome' => $ic])</span>
                                            @if ($fe)<span class="a-doc-tile__fe">Fé pública</span>@endif
                                        </span>
                                        <strong>{{ $d['nome'] }}</strong>
                                        @if ($emissorDoc && $emissorDoc !== $comum)<span class="a-doc-tile__emissor">{{ $emissorDoc }}</span>@endif
                                        <span class="a-doc-tile__curto">{{ $pagina['curto'] }}</span>
                                        <span class="a-doc-tile__pe">
                                            @if ($valor)<b class="a-doc-tile__preco">{{ $valor }}</b>@endif
                                            <span class="a-doc-tile__prazo">@include('ficha.partials.icone', ['nome' => 'relogio']){{ DocumentosFichaPagina::PRAZOS[$d['slug']] ?? $d['prazo'] }}</span>
                                        </span>
                                    </a>
                                    <template id="resumo-{{ $d['slug'] }}">
                                        <section class="a-doc-resumo">
                                            <div class="a-doc-resumo__topo">
                                                @include('ficha.partials.icone', ['nome' => $ic, 'classe' => 'a-doc-emblema'])
                                                @if ($fe)<strong class="a-doc-fe">Fé pública</strong>@endif
                                            </div>
                                            <h2 class="a-doc-nome">{{ $d['nome'] }}</h2>
                                            <p class="a-doc-desc">{{ $d['descricao'] }}</p>
                                            @if ($valor)
                                                <div class="a-doc-preco">
                                                    <p class="a-doc-preco__valor">{{ $valor }}</p>
                                                    <p class="a-doc-nota">
                                                        @if ($d['campos'] === 'consulta-pessoa')
                                                            Sem emolumento. {{ $d['slug'] === \App\Services\Api\DocumentosPessoaApi::NACIONAL ? 'Preço fechado, busca em todo o Brasil.' : 'O preço muda com o estado e com o tipo de pessoa.' }} O total, com o desconto do seu plano, aparece antes de pagar.
                                                        @elseif (! $d['cartorio'])
                                                            Sem emolumento. A prefeitura não cobra.
                                                        @elseif ($d['campos'] === 'cadeia')
                                                            Emolumento é o valor oficial do cartório. Ele informa o valor e você aprova antes de pagar.
                                                        @elseif ($d['campos'] === 'qualificada')
                                                            Emolumento é o valor oficial do cartório. Cada cartório escolhido cobra o seu.
                                                        @else
                                                            Emolumento é o valor oficial do cartório, tabelado por estado. O total, com o desconto do seu plano, aparece antes de pagar.
                                                        @endif
                                                    </p>
                                                </div>
                                            @endif
                                            <ul class="a-doc-linhas">
                                                <li>@include('ficha.partials.icone', ['nome' => 'relogio'])<span><b>Prazo</b><span>{{ $d['prazo'] }}</span></span></li>
                                                <li>@include('ficha.partials.icone', ['nome' => 'lista'])<span><b>Você informa</b>@foreach ($pagina['precisa'] as $item)<span>{{ $item }}</span>@endforeach</span></li>
                                                <li>@include('ficha.partials.icone', ['nome' => 'certo-circulo'])<span><b>Você recebe</b><span>{{ $pagina['entrega'] }}</span>@foreach (array_diff($pagina['recebe'], ['Com fé pública', 'Sem emolumento']) as $item)<span>{{ $item }}</span>@endforeach</span></li>
                                            </ul>
                                            @if ($emissorDoc)
                                                <p class="a-doc-emissor">@include('ficha.partials.orgaos', ['logos' => OrgaosFicha::doDocumento($d['slug']), 'tam' => 'p'])Emitido por: {{ $emissorDoc }}</p>
                                            @endif
                                            @if ($atalho)
                                                @php($outro = $vendidos[$atalho[0]])
                                                <a class="a-doc-atalho" data-atalho="resumo-{{ $outro['slug'] }}" href="{{ MarcaFicha::url('/app/certidoes/'.$outro['slug'].'/pedir') }}">
                                                    <span>{{ $atalho[1] }} <b>{{ $outro['nome'] }}</b>: {{ mb_strtolower(DocumentosFichaPagina::PRAZOS[$outro['slug']] ?? $outro['prazo']) }}, {{ $preco($outro) }}</span>
                                                    @include('ficha.partials.icone', ['nome' => 'seta'])
                                                </a>
                                            @endif
                                            <button type="button" class="a-btn a-btn--cheio" data-solicitar>{{ match (true) {
                                                str_starts_with($d['slug'], 'pesquisa') => 'Solicitar pesquisa',
                                                in_array($d['slug'], ['protestos', 'processos'], true) => 'Solicitar consulta',
                                                $d['slug'] === 'inteiro-teor' || str_starts_with($d['slug'], 'certidao') || $d['slug'] === 'debitos-federais' => 'Solicitar certidão',
                                                default => 'Solicitar documento',
                                            } }}</button>
                                        </section>
                                    </template>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
            <div class="a-doc-detalhe" data-doc-detalhe></div>
        </div>
    </div>
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar às certidões'])
@endsection
@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush

@extends('ficha.layout', ['area' => 'pedidos'])
@php
    // Pedidos (16/12/2026, desenho aprovado pelo Felipe): pedir e acompanhar na mesma tela. Em cima, o que se pode pedir,
    // em duas abas; no meio, o que espera o cliente (Pix, orçamento); embaixo, o histórico, e cada linha abre o endereço
    // único do pedido. Busca e filtros valem na página aberta (js/ficha-pedidos.js); as páginas seguem por "Mais antigos".
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\DocumentosFichaPagina;
    use App\Support\Ficha\EscolhaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\ProdutosFicha;
    $escolhas = EscolhaFicha::opcoes();
    $relatorios = ProdutosFicha::catalogoArea();
    $documentos = collect(DocumentosFicha::todos())->filter(fn (array $d) => DocumentosFicha::vende($d) && $d['campos'] !== 'leitura');
    [$consultas, $resto] = $documentos->partition(fn (array $d) => $d['campos'] === 'consulta-pessoa');
    [$porPessoa, $doImovel] = $resto->partition(fn (array $d) => in_array($d['campos'], ['pessoa', 'nacional', 'qualificada'], true));
    $grupos = array_filter(['Do imóvel' => $doImovel, 'Imóveis da pessoa' => $porPessoa, 'Certidões da pessoa' => $consultas], fn ($g) => $g->isNotEmpty());
    $preco = fn (array $d) => match (true) {
        $d['campos'] === 'consulta-pessoa' => 'a partir de '.AreaFicha::brl((float) DocumentosFicha::aPartirDe($d['slug'])),
        $d['taxa'] !== null => AreaFicha::brl((float) $d['taxa']).($d['cartorio'] ? ' + emolumento' : ''),
        default => 'O cartório informa o valor',
    };
    $abaInicial = request()->query('aba') === 'certidoes' ? 'certidoes' : 'relatorios';
    $itens = collect($pedidos->items());
    $vazio = $pedidos->isEmpty() && $pedidos->currentPage() === 1;
    $equipe = $itens->contains(fn (array $c) => ! $c['meu']);
    $filtros = ['todos' => 'Todos', 'relatorio' => 'Relatórios', 'certidao' => 'Certidões e consultas', 'producao' => 'Em andamento', 'prontas' => 'Prontos'];
    $conta = fn (string $f) => $itens->filter(fn (array $c) => $f === 'todos' || $c['tipo'] === $f || $c['grupo'] === $f)->count();
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    <header class="a-cab a-cab--linha pd-cab">
        <div>
            <h1>Pedidos</h1>
            <p class="pd-cab__apoio">Peça aqui e acompanhe tudo: relatórios, certidões e consultas.</p>
        </div>
        {{-- Abre na gaveta; o <strong> é o título dela (js/ficha-painel.js). --}}
        @if ($jaTenho = DocumentosFicha::urlJaTenho())<a class="a-btn a-btn--leve" href="{{ $jaTenho }}" data-relatorio>@include('ficha.partials.icone', ['nome' => 'lupa-lista'])<strong>Já tenho a matrícula</strong></a>@endif
    </header>

    <section class="pd-novo" id="novo" aria-labelledby="novo-titulo">
        <div class="pd-novo__cab">
            <h2 id="novo-titulo">Novo pedido</h2>
            <div class="pd-abas" role="group" aria-label="Tipo de pedido">
                <label><input type="radio" name="pd-aba" value="relatorios" @checked($abaInicial === 'relatorios')><span>Relatórios</span></label>
                <label><input type="radio" name="pd-aba" value="certidoes" @checked($abaInicial === 'certidoes')><span>Certidões e consultas</span></label>
            </div>
        </div>
        <ul class="pd-cartoes" data-pd-aba="relatorios" aria-label="Relatórios">
            @foreach ($relatorios as $r)
                <li>
                    <a class="pd-cartao" @if ($r['disponivel']) href="{{ $r['url'] }}" data-relatorio @else aria-disabled="true" @endif>
                        <span class="pd-cartao__icone" data-selo>@include('ficha.partials.icone', ['nome' => $r['icone']])</span>
                        <span class="pd-cartao__texto"><strong>{{ $r['nome'] }}</strong><span>{{ $escolhas[$r['slug']]['rotulo'] ?? $r['texto'] }}</span><small>{{ $r['preco'] }}</small></span>
                        <span class="pd-cartao__acao">{{ $r['disponivel'] ? 'Pedir' : 'Em breve' }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{-- O que cada relatório confere e o que consultamos no CPF ou CNPJ de cada pessoa, antes de pedir. --}}
        <details class="pd-confere" data-pd-aba="relatorios">
            <summary>@include('ficha.partials.icone', ['nome' => 'info'])O que cada relatório confere</summary>
            <div class="pd-confere__grade">
                @foreach ($relatorios as $r)
                    @continue(! $r['disponivel'])
                    <div>
                        <h3>{{ $r['nome'] }}</h3>
                        <p>{{ $r['texto'] }}</p>
                        @include('ficha.partials.consultas-pessoa', ['slug' => $r['slug'], 'compacto' => true])
                    </div>
                @endforeach
            </div>
        </details>
        <div class="pd-certidoes" data-pd-aba="certidoes">
            @foreach ($grupos as $nome => $lista)
                <h3 class="pd-grupo">{{ $nome }}</h3>
                <ul class="pd-cartoes pd-cartoes--densos" aria-label="{{ $nome }}">
                    @foreach ($lista as $d)
                        <li>
                            <a class="pd-cartao" href="{{ MarcaFicha::url('/app/certidoes/'.$d['slug'].'/pedir') }}" data-relatorio>
                                <span class="pd-cartao__icone" data-selo>@include('ficha.partials.icone', ['nome' => DocumentosFichaPagina::ICONES[$d['slug']] ?? 'documento'])</span>
                                <span class="pd-cartao__texto"><strong>{{ $d['nome'] }}</strong><span>{{ DocumentosFichaPagina::de($d['slug'])['curto'] }}</span><small>{{ $preco($d) }}</small></span>
                                <span class="pd-cartao__acao">Pedir</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endforeach
            <p class="pd-comparar"><a class="a-link" href="{{ MarcaFicha::url('/app/certidoes') }}">Não sabe qual pedir? Veja para que serve cada uma</a></p>
        </div>
    </section>

    @foreach ($esperando as $c)
        <a class="pd-espera" href="{{ $c['link'] }}">
            @include('ficha.partials.icone', ['nome' => $c['estado'] === 'orcado' ? 'recibo' : 'relogio'])
            <span><strong>Esperando você: {{ \Illuminate\Support\Str::lcfirst($c['nota']) }}</strong> · {{ $c['titulo'] ?: $c['ficha'] }}@if ($c['cidade']), {{ $c['cidade'] }}@endif. {{ $c['prazo'] ?? '' }}</span>
            <b>{{ $c['estado'] === 'orcado' ? 'Ver orçamento' : 'Pagar agora' }}</b>
        </a>
    @endforeach

    <section class="pd-historico" id="pd-historico" aria-labelledby="hist-titulo">
        <div class="pd-historico__cab">
            <h2 id="hist-titulo">Histórico</h2>
            @unless ($vazio)
                <label class="a-busca" data-js hidden><span class="a-sr">Buscar pedido</span>@include('ficha.partials.icone', ['nome' => 'lupa'])<input id="pd-busca" type="search" placeholder="Matrícula, cidade ou pessoa" autocomplete="off"></label>
            @endunless
        </div>
        @if ($vazio)
            <p class="a-vazio-linha">@include('ficha.partials.icone', ['nome' => 'lista'])Nenhum pedido na conta ainda. O que você pedir aparece aqui.</p>
            <p class="a-cab__nota">@include('ficha.partials.icone', ['nome' => 'info'])Pediu com outro e-mail? Entre com ele, ou abra o link da mensagem do pedido.</p>
        @elseif ($pedidos->isEmpty())
            <p class="a-vazio-linha">@include('ficha.partials.icone', ['nome' => 'lista'])Nenhum pedido nesta página.</p>
        @else
            <div class="pd-filtros" role="group" aria-label="Filtrar" data-js hidden>
                @foreach ($filtros as $chave => $nome)
                    @if ($chave === 'todos' || $conta($chave) > 0)<button type="button" aria-pressed="{{ $chave === 'todos' ? 'true' : 'false' }}" data-filtro="{{ $chave }}">{{ $nome }} <span>{{ $conta($chave) }}</span></button>@endif
                @endforeach
                @if ($equipe)<button type="button" aria-pressed="false" data-filtro="meus">Só os meus <span>{{ $itens->where('meu', true)->count() }}</span></button>@endif
            </div>
            <div class="pd-tabela" role="table" aria-label="Pedidos da conta">
                <div class="pd-linha pd-linha--cab" role="row">
                    <span role="columnheader">Pedido</span><span role="columnheader">Tipo</span><span role="columnheader">Situação</span><span role="columnheader">Pedido em</span><span role="columnheader">{{ $equipe ? 'Quem pediu' : 'Valor' }}</span><span role="columnheader"><span class="a-sr">Abrir</span></span>
                </div>
                @foreach ($itens as $c)
                    {{-- Uma linha, um link: a página do pedido, processando ou pronto. --}}
                    <a class="pd-linha" role="row" href="{{ $c['link'] }}" data-tipo="{{ $c['tipo'] }}" data-grupo="{{ $c['grupo'] }}" data-meu="{{ $c['meu'] ? '1' : '0' }}"
                       data-busca="{{ mb_strtolower($c['titulo'].' '.$c['cidade'].' '.$c['ficha'].' '.($c['pessoa'] ?? '').' '.$c['id']) }}">
                        <span class="pd-linha__nome" role="cell"><strong>{{ ($c['pessoa'] ?? null) ?: ($c['titulo'] ?: $c['ficha']) }}</strong><span>{{ $c['ficha'] }}@if ($c['cidade']) · {{ $c['cidade'] }}@elseif ($c['pessoa'] ?? null) · {{ $c['titulo'] }}@endif</span></span>
                        <span class="pd-linha__tipo" role="cell">{{ $c['tipoNome'] }}</span>
                        <span role="cell"><span class="a-selo a-tom-{{ $c['tom'] }}" title="{{ $c['nota'] }}">{{ $c['estado'] === 'producao' ? ($c['noCartorio'] ? 'No cartório' : 'Processando') : $c['selo'] }}</span></span>
                        <span class="pd-linha__data" role="cell">{{ $c['hora'] }}</span>
                        <span class="pd-linha__lado" role="cell">{{ $equipe ? ($c['meu'] ? 'Você' : $c['quem']) : $c['total'] }}</span>
                        <span class="pd-linha__seta" role="cell" aria-hidden="true">@include('ficha.partials.icone', ['nome' => 'seta'])</span>
                    </a>
                @endforeach
            </div>
            <p class="a-nada" id="pd-nada" hidden>Nenhum pedido assim nesta página. <button type="button" class="a-link" data-limpar>Ver todos</button></p>
        @endif
        @if ($pedidos->previousPageUrl() || $pedidos->nextPageUrl())
            <nav class="a-paginas" aria-label="Páginas do histórico">
                @if ($pedidos->previousPageUrl())<a class="a-btn a-btn--linha" rel="prev" href="{{ $pedidos->previousPageUrl() }}#pd-historico">@include('ficha.partials.icone', ['nome' => 'voltar'])Mais recentes</a>@endif
                @if ($pedidos->nextPageUrl())<a class="a-btn a-btn--linha" rel="next" href="{{ $pedidos->nextPageUrl() }}#pd-historico">Mais antigos @include('ficha.partials.icone', ['nome' => 'seta'])</a>@endif
            </nav>
        @endif
    </section>
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar aos pedidos'])
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-pedidos.js') }}?v={{ filemtime(public_path('js/ficha-pedidos.js')) }}" defer></script>
@endpush

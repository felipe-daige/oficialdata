@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Relatórios', 'comFichas' => (bool) $conhecer, 'descricao' => $conhecer ? null : 'Relatórios prontos de uma pessoa, empresa ou imóvel. O valor aparece antes de confirmar.'])

@push('painel-head')
    <script type="module" src="/js/estudio-checagem.js?v={{ filemtime(public_path('js/estudio-checagem.js')) }}"></script>
    @if($conhecer)
        <link rel="stylesheet" href="/css/estudio-conhecer.css?v={{ filemtime(public_path('css/estudio-conhecer.css')) }}">
        <script src="/js/ficha-mascaras.js?v={{ filemtime(public_path('js/ficha-mascaras.js')) }}" defer></script>
        <script src="/js/estudio-fichas.js?v={{ filemtime(public_path('js/estudio-fichas.js')) }}" defer></script>
        <script type="module" src="/js/estudio-conhecer.js?v={{ filemtime(public_path('js/estudio-conhecer.js')) }}"></script>
    @endif
@endpush

@section('acao')
    <a href="#pedidos" id="meusPedidos" class="odBotao" aria-label="Meus Pedidos ({{ $paginacao->total() }})" title="Meus Pedidos"><span class="studioWide">Meus Pedidos ({{ $paginacao->total() }})</span><span class="studioShort">Pedidos</span></a>
@endsection

@section('painel')
    @php
        // Os nomes de iconeEstudio. O quadrado azul suave abre o pedido, o cinza só identifica a linha.
        $icones = ['checagem' => 'checagem', 'completo' => 'report', 'bens' => 'banco', 'imovel' => 'home', 'inquilino' => 'chave'];
        $reais = \App\Support\Dinheiro::brl(...);
        $filtro = fn (?string $valor) => route('app.relatorios.historico', array_filter(['estudio' => 1, 'busca' => $busca, 'situacao' => $valor])).'#pedidos';
    @endphp
    @if($conhecer)
        @include('autenticado.investigacao._relatorios-conhecer')
    @else
    <section class="relPedir" aria-labelledby="relPedirTitulo">
        <h2 id="relPedirTitulo">Pedir um Relatório</h2>
        <div class="relCards">
            @foreach($cartoes as $cartao)
                <article class="relCard" data-tipo="{{ $cartao['tipo'] }}" @if(($cartao['estado'] ?? null) === 'restrita') data-estado="restrita" @endif>
                    <span class="relIco" data-icon="{{ $icones[$cartao['tipo']] ?? 'doc' }}"></span>
                    <div class="relNome">
                        <p class="rot" @if($cartao['curto']) data-curto="{{ $cartao['curto'] }}" @endif><span>{{ $cartao['para'] }}</span></p>
                        <h3>{{ $cartao['nome'] }}</h3>
                    </div>
                    @if($cartao['tipo'] === 'checagem' && empty($cartao['pedir_acesso_url']))<span class="selo and relNovo">Novo</span>@endif
                    <p class="relDesc" title="{{ $cartao['descricao'] }}">{{ $cartao['descricao'] }}</p>
                    <div class="relPe">
                        @if(($cartao['estado'] ?? null) === 'restrita')
                            <span class="relPreco"><span class="odChip neutro"><span data-icon="cadeado"></span>Restrita</span></span>
                            <button type="button" class="odBotao relBotao" data-consulta-fechada="{{ $cartao['tipo'] }}" data-acesso="{{ $cartao['pedir_acesso_url'] }}"
                                aria-haspopup="dialog" aria-label="Ver Mais sobre {{ $cartao['nome'] }}">Ver Mais</button>
                            <span class="relSeta" data-icon="arrow"></span>
                        @else
                        <div class="relPreco">
                            <p class="rot">{{ $cartao['rotulo'] }}</p>
                            <p class="dado">{{ $reais($cartao['preco']) }}@if($cartao['original']) <s>{{ $reais($cartao['original']) }}</s>@endif</p>
                        </div>
                        @if($cartao['tipo'] === 'checagem')
                            <div class="relPrazo"><p class="rot">Pronto em</p><p class="dado">Até 5 Min</p></div>
                        @endif
                        <a class="odBotao relBotao" href="{{ $cartao['href'] }}" aria-label="Pedir {{ $cartao['nome'] }}"
                            @if($cartao['tipo'] === 'checagem') data-checagem data-tribunais="{{ count(\App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte::chaves()) }}" aria-haspopup="dialog" @endif>Pedir</a>
                        <span class="relSeta" data-icon="arrow"></span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
    @endif

    <section id="pedidos" class="relMeus" aria-labelledby="relMeusTitulo">
        <div class="relMeusTopo">
            <h2 id="relMeusTitulo">Meus Pedidos</h2>
            <form class="relBusca" method="get" action="{{ route('app.relatorios.historico') }}#pedidos" role="search">
                <input type="hidden" name="estudio" value="1">
                @if($situacao)<input type="hidden" name="situacao" value="{{ $situacao }}">@endif
                <label class="search">
                    <span data-icon="busca"></span>
                    <input type="search" name="busca" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ" maxlength="100" value="{{ $busca }}">
                </label>
            </form>
        </div>
        <nav class="odPilulas" aria-label="Filtrar Meus Pedidos">
            @foreach(['' => 'Todos'] + $situacoes as $valor => $rotulo)
                <a class="odPilula" href="{{ $filtro($valor ?: null) }}" @if(($situacao ?? '') === $valor) aria-current="true" @endif>{{ $rotulo }}</a>
            @endforeach
        </nav>
        <div class="relPedidos" @if(collect($pedidos)->contains(fn ($p) => str_contains($p['href'] ?? '', '/resultado'))) data-folha-resultado="/css/estudio-conhecer.css?v={{ filemtime(public_path('css/estudio-conhecer.css')) }}" @endif>
            @if($pedidos)
                <div class="relCabeca" aria-hidden="true"><span>Pedido</span><span>Estado</span><span>Pedido em</span><span>Valor</span></div>
            @endif
            @forelse($pedidos as $pedido)
                <a class="relPedido" href="{{ $pedido['href'] }}">
                    <span class="relIco cinza" data-icon="{{ $icones[$pedido['icone']] ?? 'doc' }}"></span>
                    <span class="relQuem">
                        <span class="dado" title="{{ $pedido['nome'] }}">{{ $pedido['nome'] }}</span>
                        <span class="rot">{{ $pedido['tipo'] }}</span>
                    </span>
                    <span class="relEstado"><x-estudio.selo :estado="$pedido['tom']" :texto="$pedido['selo']" /></span>
                    <span class="relQuando">{{ $pedido['quando'] }}</span>
                    <span class="relValor">
                        <span class="dado">{{ $pedido['valor'] }}</span>
                        @if($pedido['devolvido'])<span class="rot">{{ $pedido['devolvido'] }}</span>@endif
                    </span>
                    <span class="relSeta" data-icon="arrow"></span>
                </a>
            @empty
                @if($busca !== '' || $situacao)
                    <od-vazio class="odVazio" data-icone="busca" data-titulo="Nenhum Pedido Encontrado"
                        data-frase="Veja todos os pedidos para começar outra busca.">
                        <a class="odBotao" href="{{ route('app.relatorios.historico', ['estudio' => 1]) }}#pedidos">Limpar Filtros</a>
                    </od-vazio>
                @else
                    <od-vazio class="odVazio" data-icone="certidoes" data-titulo="Nenhum Relatório Ainda"
                        data-frase="Escolha um relatório para fazer o primeiro pedido.">
                        <a class="odBotao principal" href="#relPedirTitulo">Ver Relatórios</a>
                    </od-vazio>
                @endif
            @endforelse
        </div>
        <x-estudio.paginacao :lista="$paginacao" />
    </section>
@endsection

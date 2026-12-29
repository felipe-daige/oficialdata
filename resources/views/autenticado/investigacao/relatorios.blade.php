@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Relatórios', 'descricao' => $conhecer ? null : 'Relatórios prontos de uma pessoa, empresa ou imóvel. O valor aparece antes de confirmar.'])

@push('painel-head')
    <script type="module" src="/js/estudio-checagem.js?v={{ filemtime(public_path('js/estudio-checagem.js')) }}"></script>
    @if($conhecer)
        <link rel="stylesheet" href="/css/estudio-conhecer.css?v={{ filemtime(public_path('css/estudio-conhecer.css')) }}">
        <script type="module" src="/js/estudio-conhecer.js?v={{ filemtime(public_path('js/estudio-conhecer.js')) }}"></script>
    @endif
@endpush

@section('acao')
    <a href="#pedidos" id="meusPedidos" class="odBotao" aria-label="Meus Pedidos ({{ $paginacao->total() }})" title="Meus Pedidos"><span class="studioWide">Meus Pedidos ({{ $paginacao->total() }})</span><span class="studioShort">Pedidos</span></a>
@endsection

@section('painel')
    @php
        // Lucide, num só traço: o quadrado azul suave abre o pedido, o cinza só identifica a linha.
        $icones = [
            'checagem' => 'M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1zM9 12l2 2 4-4',
            'essencial' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M16 13H8M16 17H8',
            'completo' => 'M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M14 14.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0M13.3 16.3 15 18',
            'bens' => 'M3 22h18M6 18v-7M10 18v-7M14 18v-7M18 18v-7M12 2l8 5H4Z',
            'imovel' => 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
            'inquilino' => 'M13 15.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0M21 2l-9.6 9.6M15.5 7.5l3 3L22 7l-3-3',
        ];
        $svg = fn (string $chave) => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="'.($icones[$chave] ?? $icones['essencial']).'"/></svg>';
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
                <article class="relCard" data-tipo="{{ $cartao['tipo'] }}">
                    <span class="relIco">{!! $svg($cartao['tipo']) !!}</span>
                    <div class="relNome">
                        <p class="rot" @if($cartao['curto']) data-curto="{{ $cartao['curto'] }}" @endif><span>{{ $cartao['para'] }}</span></p>
                        <h3>{{ $cartao['nome'] }}</h3>
                    </div>
                    @if($cartao['tipo'] === 'checagem')<span class="selo and relNovo">Novo</span>@endif
                    <p class="relDesc" title="{{ $cartao['descricao'] }}">{{ $cartao['descricao'] }}</p>
                    <div class="relPe">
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
                    <span class="relIco cinza">{!! $svg($pedido['icone']) !!}</span>
                    <span class="relQuem">
                        <span class="dado" title="{{ $pedido['nome'] }}">{{ $pedido['nome'] }}</span>
                        <span class="rot">{{ $pedido['tipo'] }}</span>
                    </span>
                    <span class="relEstado"><span class="selo {{ $pedido['tom'] }}">{{ $pedido['selo'] }}</span></span>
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

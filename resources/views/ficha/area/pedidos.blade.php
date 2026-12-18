{{-- Meus pedidos (17/12/2026, desenho aprovado pelo Felipe): em cima, o que espera o cliente (Pix, orçamento); embaixo, o histórico,
     e cada linha abre o endereço único do pedido. Pedir mora em Relatórios e em Consultas. Busca e filtros valem na página
     aberta (js/ficha-pedidos.js); as páginas seguem por "Mais antigos". --}}
@extends('ficha.layout', ['area' => 'pedidos'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    $itens = collect($pedidos->items());
    $vazio = $pedidos->isEmpty() && $pedidos->currentPage() === 1;
    $equipe = $itens->contains(fn (array $c) => ! $c['meu']);
    $filtros = ['todos' => 'Todos', 'relatorio' => 'Relatórios', 'consulta' => 'Consultas', 'producao' => 'Em andamento', 'prontas' => 'Prontos'];
    $conta = fn (string $f) => $itens->filter(fn (array $c) => $f === 'todos' || $c['tipo'] === $f || $c['grupo'] === $f)->count();
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    <div class="vt-tela">
        <header class="a-cab vt-cab">
            <div>
                <h1>Meus pedidos</h1>
                <p>Tudo o que a conta já pediu, com a situação de agora.</p>
            </div>
        </header>

        @foreach ($esperando as $c)
            <a class="pd-espera" href="{{ $c['link'] }}">
                @include('ficha.partials.icone', ['nome' => $c['estado'] === 'orcado' ? 'recibo' : 'relogio'])
                <span><strong>{{ $c['estado'] === 'orcado' ? 'Aprove o valor: '.$c['valorOrcado'] : $c['nota'] }}</strong><span>{{ $c['ficha'] }}, {{ \Illuminate\Support\Str::lcfirst($c['pessoa'] ?? null ?: $c['titulo']) }}{{ $c['cidade'] ? ', '.$c['cidade'] : '' }}. {{ $c['prazo'] ?? (($c['vence'] ?? null) ? 'Vale até '.$c['vence'].'.' : '') }}</span></span>
                <b>{{ $c['estado'] === 'orcado' ? 'Ver orçamento' : 'Pagar agora' }}</b>
            </a>
        @endforeach

        <section class="pd-historico" id="pd-historico" aria-label="Histórico">
            @if ($vazio)
                <div class="pd-vazio">
                    @include('ficha.partials.icone', ['nome' => 'lista'])
                    <h2>Nenhum pedido na conta ainda.</h2>
                    <p>O que você pedir aparece aqui, com a situação e o resultado.</p>
                    <p class="pd-vazio__acoes">
                        <a class="a-btn" href="{{ MarcaFicha::url(MarcaFicha::RELATORIOS) }}">Ver relatórios</a>
                        <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/consultas') }}">Ver consultas</a>
                    </p>
                    <p class="a-fina">Pediu com outro e-mail? Entre com ele, ou abra o link da mensagem do pedido.</p>
                </div>
            @elseif ($pedidos->isEmpty())
                <p class="a-vazio-linha">@include('ficha.partials.icone', ['nome' => 'lista'])Nenhum pedido nesta página.</p>
            @else
                <div class="pd-historico__cab" data-js hidden>
                    <div class="pd-filtros" role="group" aria-label="Filtrar">
                        @foreach ($filtros as $chave => $nome)
                            @if ($chave === 'todos' || $conta($chave) > 0)<button type="button" aria-pressed="{{ $chave === 'todos' ? 'true' : 'false' }}" data-filtro="{{ $chave }}">{{ $nome }} <span>{{ $conta($chave) }}</span></button>@endif
                        @endforeach
                        @if ($equipe)<button type="button" aria-pressed="false" data-filtro="meus">Só os meus <span>{{ $itens->where('meu', true)->count() }}</span></button>@endif
                    </div>
                    <label class="a-busca"><span class="a-sr">Buscar pedido</span>@include('ficha.partials.icone', ['nome' => 'lupa'])<input id="pd-busca" type="search" placeholder="Buscar pedido" autocomplete="off"></label>
                </div>
                <div class="pd-tabela" role="table" aria-label="Pedidos da conta">
                    <div class="pd-linha pd-linha--cab" role="row">
                        <span role="columnheader">Pedido</span><span role="columnheader">De quem ou de quê</span><span role="columnheader">Onde</span><span role="columnheader">Situação</span><span role="columnheader">Pedido em</span><span role="columnheader">{{ $equipe ? 'Quem pediu' : 'Valor' }}</span><span role="columnheader"><span class="a-sr">Abrir</span></span>
                    </div>
                    @foreach ($itens as $c)
                        {{-- Uma linha, um link: a página do pedido, processando ou pronto. --}}
                        <a class="pd-linha" role="row" href="{{ $c['link'] }}" data-tipo="{{ $c['tipo'] }}" data-grupo="{{ $c['grupo'] }}" data-meu="{{ $c['meu'] ? '1' : '0' }}"
                           data-busca="{{ mb_strtolower($c['titulo'].' '.$c['local'].' '.$c['ficha'].' '.($c['pessoa'] ?? '').' '.$c['id']) }}">
                            <span class="pd-linha__pedido" role="cell">
                                @if ($c['logo'])@include('ficha.partials.orgaos', ['logos' => [$c['logo']], 'tam' => 'g'])@else<span class="pd-linha__icone">@include('ficha.partials.icone', ['nome' => $c['icone']])</span>@endif
                                <span class="pd-linha__nome"><strong>{{ $c['ficha'] }}</strong><span>{{ $c['tipoNome'] }}</span></span>
                            </span>
                            <span class="pd-linha__alvo" role="cell">{{ ($c['pessoa'] ?? null) ?: $c['titulo'] }}</span>
                            <span class="pd-linha__onde" role="cell">{{ $c['local'] }}</span>
                            <span class="pd-linha__situacao" role="cell"><span class="a-selo a-tom-{{ $c['tom'] }}" title="{{ $c['nota'] }}">{{ AreaFicha::situacao($c) }}</span></span>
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
    </div>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-pedidos.js') }}?v={{ filemtime(public_path('js/ficha-pedidos.js')) }}" defer></script>
@endpush

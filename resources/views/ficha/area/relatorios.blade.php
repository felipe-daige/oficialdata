@extends('ficha.layout', ['area' => 'relatorios'])
@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\MarcaFicha;
    // Meus relatórios (desenho de 10/12/2026; era "Meus pedidos" até 13/12/2026): o Pix pendente em faixa limão, os grupos em abas com contagem, uma
    // linha por pedido (ícone, matrícula e cidade, e a situação à direita) e o pedido aberto ao lado.
    $grupos = ['producao' => 'Em produção', 'prontas' => 'Prontos', 'encerradas' => 'Encerrados'];
    $porGrupo = collect($cartoes)->groupBy('grupo');
    $busca = fn (array $c) => mb_strtolower($c['titulo'].' '.$c['cidade'].' '.$c['ficha'].' '.$c['quem'].' '.$c['id']);
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif

    <header class="a-cab a-cab--linha">
        <h1>Meus relatórios</h1>
        {{-- Mesmo botão e mesmo lugar de Pessoas. Abre na gaveta; o <strong> é o título dela (js/ficha-painel.js). --}}
        @if ($jaTenho = DocumentosFicha::urlJaTenho())<a class="a-btn a-btn--leve" href="{{ $jaTenho }}" data-relatorio>@include('ficha.partials.icone', ['nome' => 'lupa-lista'])<strong>Já tenho a matrícula</strong></a>@endif
        @if ($cartoes === [])
            <p class="a-cab__nota">@include('ficha.partials.icone', ['nome' => 'info'])Pediu com outro e-mail? Entre com ele, ou abra o link da mensagem do pedido.</p>
        @endif
    </header>

    @if ($cartoes === [])
        <section class="a-vitrine" aria-labelledby="a-vitrine-titulo">
            <div class="a-vitrine__cab"><p class="a-rotulo">Fichas</p><h2 id="a-vitrine-titulo">O que você vai verificar?</h2></div>
            @include('ficha.partials.area-catalogo')
        </section>
    @else
        <div class="a-fichario" id="a-fichario" data-aberto="{{ $aberto ? 'true' : 'false' }}">
            <div class="a-lista">
                @if ($porGrupo->has('espera'))
                    <section data-grupo="espera" aria-label="Esperando você">
                        <span class="a-sr" data-conta>{{ $porGrupo['espera']->count() }}</span>
                        <ul class="a-pendentes">
                            @foreach ($porGrupo['espera'] as $c)
                                <li data-busca="{{ $busca($c) }}" data-meu="{{ $c['meu'] ? '1' : '0' }}">
                                    <a class="a-pendente" href="{{ $c['link'] }}" data-item @if ($sel && $sel['id'] === $c['id']) aria-current="true" @endif>
                                        <span class="a-pendente__icone">@include('ficha.partials.icone', ['nome' => $c['estado'] === 'orcado' ? 'recibo' : 'dinheiro'])</span>
                                        <span class="a-pendente__texto"><strong>{{ $c['nota'] }}</strong><span>{{ $c['titulo'] ?: $c['ficha'] }}@if ($c['cidade']) · {{ $c['cidade'] }}@endif. {{ $c['prazo'] ?? '' }}</span></span>
                                        <span class="a-pendente__acao">{{ $c['estado'] === 'orcado' ? 'Ver orçamento' : 'Pagar' }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <div class="a-filtros-relatorios">
                    <label class="a-busca" data-js hidden><span class="a-sr">Buscar pedido</span>@include('ficha.partials.icone', ['nome' => 'lupa'])<input id="a-busca" type="search" placeholder="{{ $equipe ? 'Matrícula, cidade ou quem pediu' : 'Matrícula ou cidade' }}" autocomplete="off"></label>
                    <div class="a-abas" role="group" aria-label="Situação" data-js hidden>
                        <button type="button" aria-pressed="true" data-aba="todos">Todos <span data-aba-conta="todos">{{ count($cartoes) - $porGrupo->get('espera', collect())->count() }}</span></button>
                        @foreach ($grupos as $chave => $nome)
                            @if ($porGrupo->has($chave))
                                <button type="button" aria-pressed="false" data-aba="{{ $chave }}">{{ $nome }} <span data-aba-conta="{{ $chave }}">{{ $porGrupo[$chave]->count() }}</span></button>
                            @endif
                        @endforeach
                    </div>
                    @if ($equipe)
                        <div class="a-seg" role="group" aria-label="De quem" data-js hidden>
                            <button type="button" aria-pressed="true" data-meus="0">Da equipe</button>
                            <button type="button" aria-pressed="false" data-meus="1">Só os meus</button>
                        </div>
                    @endif
                </div>

                @foreach ($grupos as $chave => $nome)
                    @if ($porGrupo->has($chave))
                        <section data-grupo="{{ $chave }}">
                            <h2 class="a-lista__grupo">{{ $nome }} <span data-conta>{{ $porGrupo[$chave]->count() }}</span></h2>
                            <ul>
                                @foreach ($porGrupo[$chave] as $c)
                                    <li data-busca="{{ $busca($c) }}" data-meu="{{ $c['meu'] ? '1' : '0' }}">
                                        <a class="a-item" href="{{ $c['link'] }}" data-item @if ($sel && $sel['id'] === $c['id']) aria-current="true" @endif>
                                            <span class="a-item__icone">@include('ficha.partials.icone', ['nome' => $c['icone']])</span>
                                            <span class="a-item__texto"><strong>{{ $c['titulo'] ?: $c['ficha'] }}</strong><span>@if ($c['cidade']){{ $c['cidade'] }} · @endif{{ $c['ficha'] }}</span></span>
                                            <span class="a-item__lado">
                                                <span class="a-selo a-tom-{{ $c['tom'] }} @if ($c['estado'] === 'pronto') a-selo--pronto @endif" title="{{ $c['nota'] }}">{{ $c['selo'] }}</span>
                                                <span class="a-item__data">{{ $c['data'] }}@if ($equipe && ! $c['meu'] && $c['quem'])<span class="a-ini" title="{{ $c['quem'] }}"><span class="a-sr">Pedido por {{ $c['quem'] }}</span><span aria-hidden="true">{{ $c['iniciais'] }}</span></span>@endif</span>
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
                <p class="a-nada" hidden>Nenhum pedido com esse texto. <button type="button" class="a-link" data-limpar>Ver todos</button></p>
                <a class="a-link a-historico-completo" href="{{ MarcaFicha::url('/app/pedidos') }}">@include('ficha.partials.icone', ['nome' => 'historico'])Ver todos os pedidos</a>
            </div>

            <div class="a-detalhe" id="a-detalhe">
                <a class="a-voltar" href="{{ MarcaFicha::url('/app/relatorios') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Voltar à lista</a>
                @if ($sel)
                    @include('ficha.area.ficha', ['c' => $sel])
                @endif
            </div>
        </div>

        <details class="a-outra">
            <summary>@include('ficha.partials.icone', ['nome' => 'mais'])Pedir outra ficha</summary>
            @include('ficha.partials.area-catalogo')
        </details>
    @endif
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar aos pedidos'])
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush

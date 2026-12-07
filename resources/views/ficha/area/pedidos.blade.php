@extends('ficha.layout', ['area' => 'pedidos'])
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    $grupos = ['producao' => 'Em produção', 'prontas' => 'Prontos', 'encerradas' => 'Encerrados'];
    $porGrupo = collect($cartoes)->groupBy('grupo');
    $busca = fn (array $c) => mb_strtolower($c['titulo'].' '.$c['cidade'].' '.$c['ficha'].' '.$c['quem'].' '.$c['id']);
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif

    <header class="a-cab a-relatorios-cab">
        <h1>{{ $cartoes === [] ? 'Relatórios e certidões' : 'Acompanhar pedidos' }}</h1>
    </header>
    @if ($cartoes !== [])
        <details class="a-criar-relatorio">
            <summary class="a-btn">Criar relatório</summary>
    @endif
        @php $precos = PrecosVitrine::todos(); @endphp
        <div class="a-vazio a-catalogo-relatorios">
            <h2>O que você quer verificar?</h2>
            <ul aria-label="Criar relatório">
                @foreach ([['posso-comprar', 'casa', 'Posso comprar?', 'Confere o imóvel e quem vende, antes do sinal.', ' + cartório'], ['pronto-para-anunciar', 'chave', 'Meu imóvel está pronto para anunciar?', 'Mostra o que pode travar a venda do seu imóvel.', ' + cartório'], ['imoveis-da-pessoa', 'lupa', 'Quais imóveis essa pessoa tem?', 'Procura o CPF ou CNPJ nos cartórios.', ' + por estado']] as [$slug, $icone, $nome, $texto, $mais])
                    <li>
                        <a data-relatorio class="a-vazio__item" href="{{ MarcaFicha::url('/produtos/'.$slug.'/pedir') }}">
                            @include('ficha.partials.icone', ['nome' => $icone])
                            <span><strong>{{ $nome }}</strong><span>{{ $texto }}</span></span>
                            <em>{{ PrecosVitrine::brl($precos[$slug]['base']) }}{{ $mais }}</em>
                        </a>
                    </li>
                @endforeach
            </ul>
            <p class="a-fina">Já sabe qual documento precisa? <a class="a-link" href="{{ MarcaFicha::url('/app/certidoes') }}">Pedir certidão avulsa</a>.</p>
            @if ($cartoes === [])<p class="a-fina">Pediu com outro e-mail? Entre com ele, ou abra o link que chegou na mensagem do pedido.</p>@endif
        </div>
    @if ($cartoes !== [])
        </details>
        <div class="a-fichario" id="a-fichario" data-aberto="{{ $aberto ? 'true' : 'false' }}">
            <div class="a-lista">
                <div class="a-filtros-relatorios">
                @if ($equipe)
                    <div class="a-seg" role="group" aria-label="De quem" data-js hidden>
                        <button type="button" aria-pressed="true" data-meus="0">Da equipe</button>
                        <button type="button" aria-pressed="false" data-meus="1">Só os meus</button>
                    </div>
                @endif
                <label class="a-busca" data-js hidden><span class="a-sr">Buscar pedido</span>@include('ficha.partials.icone', ['nome' => 'lupa'])<input id="a-busca" type="search" placeholder="{{ $equipe ? 'Matrícula, cidade ou quem pediu' : 'Matrícula ou cidade' }}" autocomplete="off"></label>
                </div>

                @if ($porGrupo->has('espera'))
                    <section data-grupo>
                        <h2>{{ $porGrupo['espera']->contains('estado', 'orcado') ? 'Pagamentos e aprovações' : 'Aguardando pagamento' }} <span data-conta>{{ $porGrupo['espera']->count() }}</span></h2>
                        <ul class="a-pendencias">
                            @foreach ($porGrupo['espera'] as $c)
                                <li data-busca="{{ $busca($c) }}" data-meu="{{ $c['meu'] ? '1' : '0' }}">
                                    <a class="a-urgente" href="{{ $c['url'] }}" data-item @if ($sel && $sel['id'] === $c['id']) aria-current="true" @endif>
                                        <span><strong>{{ $c['titulo'] ?: $c['ficha'] }}</strong>
                                            <span>{{ $c['cidade'] ? $c['cidade'].' · ' : '' }}{{ $c['data'] }}</span>
                                            <span>{{ $c['ficha'] }} · {{ $c['nota'] }}. {{ $c['prazo'] ?? '' }}</span>
                                        </span>
                                        <span class="a-urgente__acao">{{ $c['estado'] === 'orcado' ? 'Ver orçamento' : 'Pagar' }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @foreach ($grupos as $chave => $nome)
                    @if ($porGrupo->has($chave))
                        <section data-grupo>
                            <h2>{{ $nome }} <span data-conta>{{ $porGrupo[$chave]->count() }}</span></h2>
                            <ul>
                                @foreach ($porGrupo[$chave] as $c)
                                    <li data-busca="{{ $busca($c) }}" data-meu="{{ $c['meu'] ? '1' : '0' }}">
                                        <a class="a-item" href="{{ $c['url'] }}" data-item @if ($sel && $sel['id'] === $c['id']) aria-current="true" @endif>
                                            <span class="a-item__marca"><span class="a-selo a-tom-{{ $c['tom'] }} @if ($c['estado'] === 'pronto') a-selo--pronto @endif">{{ $c['selo'] }}</span></span>
                                            <span class="a-item__texto">
                                                <span class="a-item__linha"><strong>{{ $c['titulo'] }}</strong>@if ($c['cidade'])<span class="a-item__cidade">{{ $c['cidade'] }}</span>@endif</span>
                                                <span class="a-item__tipo">{{ $c['ficha'] }}</span>
                                                <span class="a-item__nota">@include('ficha.partials.icone', ['nome' => $c['icone']])<span>{{ $c['nota'] }}</span></span>
                                            </span>
                                            <span class="a-item__lado">
                                                <span>{{ $c['data'] }}</span>
                                                @if ($equipe && ! $c['meu'] && $c['quem'])
                                                    <span class="a-ini" title="{{ $c['quem'] }}"><span class="a-sr">Pedido por {{ $c['quem'] }}</span><span aria-hidden="true">{{ $c['iniciais'] }}</span></span>
                                                @endif
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                @endforeach
                <p class="a-nada" hidden>Nenhum pedido com esse texto. <button type="button" class="a-link" data-limpar>Ver todos</button></p>
                <a class="a-link a-historico-completo" href="{{ MarcaFicha::url('/app/historico') }}">Ver histórico completo</a>
            </div>

            <div class="a-detalhe" id="a-detalhe">
                <a class="a-voltar" href="{{ MarcaFicha::url('/app/relatorios') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Voltar à lista</a>
                @if ($sel)
                    @include('ficha.area.ficha', ['c' => $sel])
                @endif
            </div>
        </div>
    @endif
    <dialog class="pedido-painel" data-form-painel aria-labelledby="relatorio-titulo">
        <header><button type="button" autofocus>Voltar aos relatórios</button><h2 id="relatorio-titulo"></h2></header>
    </dialog>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-compra.js') }}?v={{ filemtime(public_path('js/ficha-compra.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush

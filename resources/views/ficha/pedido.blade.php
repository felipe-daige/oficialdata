{{--
    Um pedido, num endereço só (16/12/2026): na área, `/app/pedido/{codigo}`; pelo link do e-mail, sem conta,
    `/pedidos/{token}`. A tela muda sozinha: Pix, processando, resultado. `$tela` (App\Support\Ficha\PedidoTela) diz qual
    molde abrir e com que dados; sem ela, ou sem JavaScript, vale a ficha simples (`ficha.area.ficha`), que está sempre aqui.
--}}
@extends('ficha.layout', ['telaCheia' => true, 'estiloArea' => true])
@php
    use App\Http\Controllers\Ficha\CompraFichaController;
    use App\Support\Ficha\MarcaFicha;
    $escura = $tela['escura'] ?? false;
    $resultado = $tela !== null && ! $escura;
    $arquivo = fn (string $caminho) => MarcaFicha::url($caminho).'?v='.filemtime(public_path($caminho));
    $statusTela = CompraFichaController::statusDaTela($c);
    // Só pergunta o andamento enquanto há o que esperar.
    $espera = $c['estado'] === 'producao' || str_ends_with($statusTela, ':lendo');
@endphp

@section('conteudo')
    <div @class(['a', 'a--avulso', 't-pagina', 't-pagina--escura' => $escura])>
        <header class="t-topo">
            <a class="a-marca" href="{{ MarcaFicha::url($logado ? '/app/pedidos' : '/') }}" aria-label="{{ MarcaFicha::NOME }}, {{ $logado ? 'pedidos' : 'início' }}">@include('ficha.partials.logo')</a>
            <nav class="t-trilha" aria-label="Trilha">
                @if ($daConta)<a href="{{ MarcaFicha::url('/app/pedidos') }}">Pedidos</a><span aria-hidden="true">›</span>@endif
                <span>{{ $c['ficha'] }}</span>
            </nav>
            @if ($resultado && ($c['pdf'] ?? null))
                <div class="t-ver" role="group" aria-label="Como ver">
                    <button type="button" aria-pressed="true" data-ver="explicado">Explicado</button>
                    <button type="button" aria-pressed="false" data-ver="pdf">PDF</button>
                </div>
                <a class="t-baixar" href="{{ $c['pdf'] }}">@include('ficha.partials.icone', ['nome' => 'baixar'])<span>Baixar</span></a>
            @endif
            <span class="t-codigo" title="Código do pedido">{{ $c['codigo'] }}</span>
            @include('ficha.partials.tema')
            @if (! $daConta && config('app.ficha_compra'))<a class="a-topo-av__entrar" href="{{ MarcaFicha::url($logado ? '/app/pedidos' : '/entrar') }}">{{ $logado ? 'Minha conta' : 'Entrar' }}</a>@endif
        </header>

        <div id="ficha-tela" class="t-tela" data-tela="{{ $tela !== null ? 'abrindo' : 'simples' }}" data-nome="{{ $tela['nome'] ?? '' }}" data-status="{{ $statusTela }}"
             @if ($espera) data-andamento="{{ $c['url'] }}/andamento" @endif>
            <div class="t-palco" data-palco></div>
            <div class="t-simples a-avulso__miolo">
                @include('ficha.area.ficha', ['c' => $c, 'mostrarQuem' => $daConta])
            </div>
        </div>

        @if ($resultado)
            @if ($c['pdf'] ?? null)
                {{-- O PDF da Ficha dentro da página. No celular o navegador nem sempre abre PDF embutido: o botão resolve. --}}
                <section class="t-pdf" data-pdf hidden aria-label="O PDF">
                    <p class="t-pdf__apoio">{{ $c['paginas'] }}.@if ($c['ate']) Disponível até {{ $c['ate'] }}.@endif <a href="{{ $c['pdf'] }}?ver=1" target="_blank" rel="noopener">Abrir em outra aba</a></p>
                    <iframe data-src="{{ $c['pdf'] }}?ver=1#view=FitH" title="PDF do pedido"></iframe>
                </section>
            @endif
            <div class="t-pe">
                @include('ficha.partials.pagamento-pedido', ['mostrarQuem' => $daConta])
                <p class="t-pe__acoes"><a class="a-link" href="{{ $c['pedirDeNovo'] }}">Pedir de novo</a>@if ($daConta)<a class="a-link" href="{{ MarcaFicha::url('/app/pedidos') }}">Voltar aos pedidos</a>@endif</p>
            </div>
        @endif
        @if (config('app.ficha_compra') && ! $logado)
            <aside class="a-convite t-convite">
                <div>
                    <h2>Guarde seus pedidos num lugar só</h2>
                    <p>Crie uma senha com o e-mail deste pedido. O link que você abriu continua valendo.</p>
                </div>
                <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/senha') }}">Criar a senha</a>
            </aside>
        @endif
    </div>
    @if ($tela !== null)
        <link rel="stylesheet" href="{{ $arquivo('css/ficha-tela.css') }}">
        @include('ficha.telas.'.$tela['nome'])
        <script type="application/json" id="ficha-dados">@json($tela['dados'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
    @endif
@endsection

@push('scripts')
    @if ($tela !== null)
        <script src="{{ $arquivo('js/ficha-tela.js') }}" defer></script>
        <script src="{{ $arquivo('js/ficha-telas/'.$tela['script'].'.js') }}" defer></script>
    @endif
    <script src="{{ $arquivo('js/ficha-compra.js') }}" defer></script>
    <script src="{{ $arquivo('js/ficha-area.js') }}" defer></script>
@endpush

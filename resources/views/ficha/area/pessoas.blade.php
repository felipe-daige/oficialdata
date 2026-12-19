@extends('ficha.layout', ['area' => 'pessoas'])
@php
    use App\Support\Ficha\DocumentosFicha;
    use App\Support\Ficha\FichaDaPessoa;
    use App\Support\Ficha\MarcaFicha;
    // Pessoas (canvas aprovado em 14/12/2026): cadastros e participantes de pedidos da conta. Busca pelo nome ou
    // pelo documento inteiro, filtro por papel, e uma linha por pessoa com o selo do que foi consultado.
    $tons = ['erro' => 'a-tom-vermelho', 'alerta' => 'a-tom-amarelo', 'ok' => 'a-tom-verde', 'vai' => 'a-tom-info', 'neutro' => 'a-tom-neutro'];
    $url = fn (?string $papel) => MarcaFicha::url('/app/pessoas').(($q = http_build_query(array_filter(['papel' => $papel, 'q' => $busca]))) !== '' ? '?'.$q : '');
    // "Já tenho a matrícula" (Felipe, 15/12/2026): fica aqui porque os donos e o cônjuge que a leitura mostra entram nesta
    // lista. Fora do menu de propósito: ele só tem telas, e isto é um pedido.
    $jaTenho = DocumentosFicha::urlJaTenho();
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif

    <header class="a-cab a-cab--linha pp-cab">
        <h1>Pessoas</h1>
        @if ($total > 0)
            <form class="pp-busca" method="GET" action="{{ MarcaFicha::url('/app/pessoas') }}" role="search">
                @if ($filtro)<input type="hidden" name="papel" value="{{ $filtro }}">@endif
                <label class="a-busca"><span class="a-sr">Buscar pessoa</span>@include('ficha.partials.icone', ['nome' => 'lupa'])<input type="search" name="q" value="{{ $busca }}" placeholder="Nome, CPF ou CNPJ" autocomplete="off" maxlength="120"></label>
            </form>
            <a class="a-btn" href="{{ MarcaFicha::url('/app/pessoas/nova') }}" data-relatorio data-titulo="Adicionar pessoa">@include('ficha.partials.icone', ['nome' => 'mais'])Adicionar pessoa</a>
            @if ($jaTenho)<a class="a-btn a-btn--leve" href="{{ $jaTenho }}">@include('ficha.partials.icone', ['nome' => 'lupa-lista'])Já tenho a matrícula</a>@endif
        @endif
    </header>

    @if ($total === 0)
        <section class="pp-vazio">
            <span class="pp-vazio__icone" aria-hidden="true">@include('ficha.partials.icone', ['nome' => 'pessoas'])</span>
            <h2>Ninguém por aqui ainda</h2>
            <p>Cadastre uma pessoa ou empresa de graça com CPF ou CNPJ. Você pode consultar depois. Quem aparecer nos pedidos e nas matrículas também entra aqui.</p>
            <div class="pp-vazio__acoes">
                <a class="a-btn" href="{{ MarcaFicha::url('/app/pessoas/nova') }}" data-relatorio data-titulo="Adicionar pessoa">@include('ficha.partials.icone', ['nome' => 'mais'])Adicionar pessoa</a>
                <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/relatorios/posso-comprar/pedir') }}">@include('ficha.partials.icone', ['nome' => 'mais'])Nova ficha</a>
                @if ($jaTenho)<a class="a-btn a-btn--leve" href="{{ $jaTenho }}">@include('ficha.partials.icone', ['nome' => 'lupa-lista'])Já tenho a matrícula</a>@endif
            </div>
        </section>
    @else
        <nav class="a-abas pp-filtros" aria-label="Filtrar por papel">
            <a href="{{ $url(null) }}" @if (! $filtro) aria-current="page" @endif>Todas <span>{{ $total }}</span></a>
            @foreach (FichaDaPessoa::FILTROS as $chave => [$rotulo])
                @continue(($contagens[$chave] ?? 0) === 0 && $filtro !== $chave)
                <a href="{{ $url($chave) }}" @if ($filtro === $chave) aria-current="page" @endif>{{ $rotulo }} <span>{{ $contagens[$chave] ?? 0 }}</span></a>
            @endforeach
        </nav>

        @if ($pessoas->isEmpty())
            <p class="pp-nada">Ninguém com essa busca. <a href="{{ MarcaFicha::url('/app/pessoas') }}">Ver todas</a></p>
        @else
            <ul class="pp-lista">
                @foreach ($pessoas as $p)
                    <li>
                        <a class="pp-linha" href="{{ MarcaFicha::url('/app/pessoas/'.$p['id']) }}">
                            <span class="pp-ini" aria-hidden="true">{{ $p['iniciais'] }}</span>
                            <span class="pp-quem"><strong>{{ $p['nome'] }}</strong><span class="a-datilo">{{ $p['documento'] }}</span></span>
                            <span class="pp-papel"><span>{{ $p['papel'] }}</span>@if ($p['achado'])<span class="pp-achado">Achado na matrícula</span>@endif</span>
                            <span class="pp-selo"><span class="a-selo {{ $tons[$p['selo']['tom']] ?? 'a-tom-neutro' }}">{{ $p['selo']['texto'] }}</span></span>
                            <span @class(['pp-quando', 'pp-cadastro' => $p['cadastrada']])>{{ $p['quando'] }}</span>
                            <span class="pp-seta" aria-hidden="true">@include('ficha.partials.icone', ['nome' => 'seta'])</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($pessoas->hasPages())
                <nav class="pp-paginas" aria-label="Páginas">
                    @if ($pessoas->previousPageUrl())<a class="a-link" href="{{ $pessoas->previousPageUrl() }}">Anteriores</a>@endif
                    @if ($pessoas->nextPageUrl())<a class="a-link" href="{{ $pessoas->nextPageUrl() }}">Próximas</a>@endif
                </nav>
            @endif
        @endif
        <p class="a-fina pp-guarda">Só a sua conta vê. Com plano, a pessoa fica enquanto ele durar. Sem plano, fica por 6 meses a partir do último pedido ou, se não houver pedido, do cadastro.</p>
    @endif
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar à lista'])
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush

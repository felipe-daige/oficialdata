@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="fi-faixa fi-doc">
        <div class="fi-largura fi-doc__topo">
            <div class="fi-doc__texto">
                <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / <a href="{{ MarcaFicha::url('/') }}#documentos">Consultas avulsas</a></p>
                <span class="fi-selo">{{ $pagina['grupo'] }}</span>
                <h1>{{ $doc['nome'] }}</h1>
                <p class="fi-produto__pergunta">{{ $doc['descricao'] }}</p>
                <ul class="fi-doc__recebe">
                    @foreach ($pagina['recebe'] as $item)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $item }}</span></li>@endforeach
                </ul>
                @if ($venda)
                    <a class="fi-botao" href="{{ MarcaFicha::url('/documentos/'.$doc['slug'].'/pedir') }}">Pedir agora</a>
                    <p class="fi-doc__nota">{{ $pagina['nota'] ?? ($doc['cartorio'] ? 'O preço e a taxa do cartório aparecem antes do Pix.' : 'O preço aparece antes do Pix.') }} Sem criar conta.</p>
                @else
                    <p class="fi-doc__nota">Os pedidos ainda não estão abertos.</p>
                @endif
            </div>
            <aside class="fi-doc__exemplo" aria-label="Exemplo do resultado">
                <p class="fi-doc__entrega">@include('ficha.partials.icone', ['nome' => 'documento'])<span><small>Você recebe</small><strong>{{ $pagina['entrega'] }}</strong></span></p>
                <dl>
                    @foreach ($pagina['exemplo'] as [$rotulo, $valor])<div><dt>{{ $rotulo }}</dt><dd>{{ $valor }}</dd></div>@endforeach
                </dl>
                <p class="fi-doc__ilustrativo">Exemplo ilustrativo</p>
            </aside>
        </div>
    </header>

    <section class="fi-secao">
        <div class="fi-largura fi-doc__corpo">
            <div class="fi-doc__esquerda">
                <h2>Para que serve</h2>
                <ol class="fi-doc__usos">
                    @foreach ($pagina['usos'] as $uso)<li>{{ $uso }}</li>@endforeach
                </ol>
                <div class="fi-doc__quadros">
                    <div><h3>Tenha em mãos</h3><ul>@foreach ($pagina['precisa'] as $item)<li>{{ $item }}</li>@endforeach</ul></div>
                    <div><h3>Prazo</h3><p>{{ $doc['prazo'] }}</p></div>
                    <div><h3>De onde vem</h3><p>{{ $pagina['fonte'] }}</p></div>
                    @if ($pagina['validade'])<div><h3>Validade</h3><p>{{ $pagina['validade'] }}</p></div>@endif
                </div>
            </div>
            @include('ficha.partials.mapa-cobertura', ['cobertura' => $cobertura])
        </div>
    </section>

    @if ($ficha)
        <section class="fi-doc__ficha">
            <div class="fi-largura fi-doc__ficha-linha">
                <p><small>Vai fechar negócio?</small><strong>A ficha {{ $ficha['nome'] }} já traz {{ $pagina['traz'] }}</strong></p>
                <a class="fi-botao fi-botao--limao" href="{{ MarcaFicha::url('/produtos/'.$ficha['slug']) }}">Conhecer a ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
            </div>
        </section>
    @endif
@endsection

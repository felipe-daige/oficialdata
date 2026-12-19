@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="fi-faixa fi-doc">
        <div class="fi-largura fi-doc__topo">
            <div class="fi-doc__texto">
                <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / <a href="{{ MarcaFicha::url('/') }}#documentos">Consultas avulsas</a></p>
                <span class="fi-selo">{{ $pagina['grupo'] }}</span>
                @if ($doc['slug'] === 'empresas-socio')
                    @include('ficha.partials.orgaos', ['logos' => \App\Support\Ficha\OrgaosFicha::doDocumento($doc['slug'])])
                @endif
                <h1>{{ $doc['nome'] }}</h1>
                <p class="fi-produto__pergunta">{{ $doc['descricao'] }}</p>
                <ul class="fi-doc__recebe">
                    @foreach ($pagina['recebe'] as $item)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $item }}</span></li>@endforeach
                </ul>
                @if ($venda)
                    <a class="fi-botao" href="{{ MarcaFicha::url('/documentos/'.$doc['slug'].'/pedir') }}">Pedir agora</a>
                    <p class="fi-doc__nota">{{ $pagina['nota'] ?? ($doc['cartorio'] ? 'O preço e o emolumento do cartório aparecem antes do Pix.' : 'O preço aparece antes do Pix.') }} {{ \App\Support\Ficha\DocumentosFicha::exigeLogin($doc['produto']) ? 'É preciso entrar na sua conta.' : 'Sem criar conta.' }}</p>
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
            @if ($doc['slug'] === \App\Services\Api\DocumentosPessoaApi::NACIONAL && ($tribunais = \App\Support\Ficha\DocumentosFicha::tribunaisNacional()) && ! empty($tribunais['linhas']))
                {{-- Busca nacional (13/12/2026): os tribunais que a consulta pesquisa, das opções da API. --}}
                @php
                    $pf = (int) ($tribunais['PF'] ?? 0);
                    $pj = (int) ($tribunais['PJ'] ?? 0);
                    $porEstado = collect($tribunais['linhas'])->groupBy('estado')->sortKeys();
                @endphp
                <div class="fi-doc__tribunais">
                    <h3>Tribunais pesquisados</h3>
                    <p>{{ $pf }} {{ $pf === 1 ? 'tribunal' : 'tribunais' }} para pessoa física e {{ $pj }} para empresa. O PDF explica os processos encontrados e lista todos os tribunais consultados.</p>
                    <dl>
                        @foreach ($porEstado as $estado => $linhas)
                            <div><dt>{{ $estado }}</dt><dd>{{ $linhas->map(fn ($l) => $l['tribunal'].(! $l['pf'] ? ' (só empresa)' : (! $l['pj'] ? ' (só pessoa física)' : '')))->implode(', ') }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            @endif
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

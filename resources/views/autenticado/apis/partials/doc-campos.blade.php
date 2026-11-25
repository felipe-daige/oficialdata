{{-- Campos do retorno, recursivo: campo com filhos abre a lista recolhida "N atributos".
     A árvore vem de PaginaEndpointApi::arvoreDeCampos(); `data-busca` alimenta o filtro. --}}
@foreach ($nos as $no)
    <li class="epd-linha" data-epd-campo data-busca="{{ $no['busca'] }}">
        <div class="epd-nome">
            <span class="epd-campo">{{ $no['nome'] }}</span>
            <span class="epd-tipo">{{ $no['tipo'] }}{{ $no['nulo'] ? ' | null' : '' }}</span>
        </div>
        <div class="epd-desc">
            @if ($no['descricao'])
                <p>{!! $no['descricao'] !!}</p>
            @endif
            @if ($no['filhos'] !== [])
                <details class="epd-filhos">
                    <summary>{{ count($no['filhos']) }} {{ count($no['filhos']) === 1 ? 'atributo' : 'atributos' }}</summary>
                    <ul class="epd-linhas">
                        @include('autenticado.apis.partials.doc-campos', ['nos' => $no['filhos']])
                    </ul>
                </details>
            @endif
        </div>
    </li>
@endforeach

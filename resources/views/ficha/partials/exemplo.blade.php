{{-- A ficha de exemplo com o carimbo. Recebe $e (PaginaFicha: `exemplo`) e $nome. --}}
@php $icones = ['verde' => 'certo-circulo', 'amarelo' => 'triangulo', 'info' => 'info', 'livro' => 'livro']; @endphp
<figure class="fi-exemplo" aria-label="Exemplo ilustrativo da ficha {{ $nome }}">
    <div class="fi-exemplo__folha">
        <figcaption class="fi-exemplo__topo"><strong>{{ \App\Support\Ficha\MarcaFicha::NOME }}</strong><span>Exemplo ilustrativo</span></figcaption>
        <div class="fi-exemplo__corpo">
            <div class="fi-exemplo__cabeca">
                <div><p class="fi-exemplo__titulo">{{ $nome }}</p><p class="fi-exemplo__meta">{{ $e['meta'] }}</p></div>
                <p class="fi-carimbo fi-tom--{{ $e['tom'] }}"><strong>{{ $e['carimbo'] }}</strong>{{ $e['data'] }}</p>
            </div>
            <ul class="fi-exemplo__itens">
                @foreach ($e['linhas'] as [$tom, $linhaTitulo, $linhaTexto, $selo])
                    <li class="fi-tom--{{ $tom }}">@include('ficha.partials.icone', ['nome' => $icones[$tom]])<span><strong>{{ $linhaTitulo }}</strong>{{ $linhaTexto }}</span>@if ($selo !== '')<em>{{ $selo }}</em>@endif</li>
                @endforeach
            </ul>
            <p class="fi-exemplo__caixa fi-tom--{{ $e['caixa'][0] }}"><strong>{{ $e['caixa'][1] }}</strong>{{ $e['caixa'][2] }}</p>
        </div>
    </div>
</figure>

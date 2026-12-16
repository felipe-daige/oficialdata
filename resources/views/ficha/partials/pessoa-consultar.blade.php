{{-- As consultas que ainda dá para pedir desta pessoa, com o preço; cada uma abre o formulário na gaveta, já com ela. --}}
@if ($itens !== [])
    <ul class="pp-consultar">
        @foreach ($itens as $i)
            <li><span class="pp-consultar__nome">{{ $i['nome'] }}</span>@if ($i['preco'])<span class="pp-consultar__preco">{{ $i['preco'] }}</span>@endif<a class="pp-acao pp-acao--pedir" href="{{ $i['url'] }}" data-relatorio aria-label="Consultar: {{ $i['nome'] }}"><strong class="a-sr">{{ $i['nome'] }}</strong>Consultar</a></li>
        @endforeach
    </ul>
@endif

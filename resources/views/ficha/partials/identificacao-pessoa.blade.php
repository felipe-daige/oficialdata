{{-- O mesmo bloco é usado pela ficha simples e pelos moldes de resultado. --}}
<nav @class(['t-pessoas', 't-pessoas--compacta' => count($identificacoes) > 1]) aria-label="Fichas das pessoas deste pedido" data-identificacoes>
    @foreach ($identificacoes as $alvo)
        <a class="t-identidade" href="{{ $alvo['url'] }}">
            <span class="t-identidade__icone">@include('ficha.partials.icone', ['nome' => $alvo['pj'] ? 'predio' : 'perfil'])</span>
            <span class="t-identidade__dados">
                @if ($alvo['papel'])<span class="t-identidade__papel">{{ $alvo['papel'] }}</span>@endif
                <strong>{{ $alvo['nome'] }}</strong>
                <span class="t-identidade__doc">{{ $alvo['documento'] }}@if (($tela['nome'] ?? '') === 'resultado-pessoa' && ! empty($c['pronta'])) · {{ $c['pronta'] }}@endif</span>
            </span>
            <span class="t-identidade__ver">Ver ficha @include('ficha.partials.icone', ['nome' => 'seta'])</span>
        </a>
    @endforeach
</nav>

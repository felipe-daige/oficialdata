{{--
    A pessoa que veio da página dela (Pessoas → "Tirar uma certidão" / "Usar numa ficha"): nome e documento escondido.
    O número inteiro não vai à tela; o servidor troca `da_pessoa[campo]` pelos dados guardados da conta.
    `$daPessoa` (FichaDaPessoa::escolhida) e `$campo` (pessoa | vendedor).
--}}
<div class="a-escolhida">
    <span class="pp-ini" aria-hidden="true">{{ \App\Support\Ficha\FichaDaPessoa::iniciais($daPessoa['nome']) }}</span>
    <span class="a-escolhida__quem"><strong>{{ $daPessoa['nome'] }}</strong><span class="a-datilo">{{ $daPessoa['documento'] }}</span></span>
    @if (isset($daPessoa['pedido']))
        <input type="hidden" name="repetir" value="{{ $daPessoa['pedido'] }}">
    @else
        <a class="a-link" href="{{ request()->fullUrlWithoutQuery('pessoa') }}">Outra pessoa</a>
        <input type="hidden" name="da_pessoa[{{ $campo }}]" value="{{ $daPessoa['id'] }}">
    @endif
</div>

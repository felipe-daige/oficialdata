{{-- O quadro do total: valor, a frase por regra e, quando cabe, a soma das parcelas. --}}
<div class="quadro-total inteiro">
    <table>
        <tr>
            <td class="rotulo-total">{{ $total['rotulo'] }}</td>
            <td class="valor-total">{{ $total['valor'] }}</td>
        </tr>
    </table>
    <div class="frase">{{ $total['frase'] }}</div>
    @if ($comSoma && $total['soma'])
        <div class="soma">
            <table>
                <tr>
                    @foreach ($total['soma'] as $parcelaTotal)
                        @if ($parcelaTotal['operador'] ?? null)
                            <td class="operador">{{ $parcelaTotal['operador'] }}</td>
                        @endif
                        <td>
                            <div class="apoio">{{ $parcelaTotal['rotulo'] }}</div>
                            <div class="quantia">{{ $parcelaTotal['valor'] }}</div>
                        </td>
                    @endforeach
                </tr>
            </table>
        </div>
    @endif
</div>

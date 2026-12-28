{{--
    Gavetas saldo-creditar e saldo-debitar: as duas postam em app.admin.usuarios.creditar com o valor
    sempre positivo. A de débito manda operacao=debitar e o controller troca o sinal, então quem
    clicou em Debitar e digitou 20 tira R$ 20, sem depender de JS. A ficha antiga, sem operacao,
    segue com valor negativo para debitar.
--}}
@foreach (['creditar' => ['Creditar saldo', 'Creditar'], 'debitar' => ['Debitar saldo', 'Debitar']] as $operacao => [$tituloSaldo, $botaoSaldo])
    @php $idSaldo = 'saldo-'.$operacao; @endphp
    @component('admin.partials.gaveta', ['id' => $idSaldo, 'titulo' => $tituloSaldo, 'icone' => 'carteira'])
        <form class="adm-form" id="form-{{ $idSaldo }}" method="post" action="{{ route('app.admin.usuarios.creditar', $dono->id) }}">
            @csrf
            <input type="hidden" name="_gaveta" value="{{ $idSaldo }}">
            @if ($operacao === 'debitar')
                <input type="hidden" name="operacao" value="debitar">
            @endif
            <p class="adm-nota">Saldo agora: {{ $saldo === null ? 'conta interna, sem saldo de cliente' : \App\Support\Dinheiro::brl($saldo) }}.</p>
            <label>Valor a {{ $operacao }}, em R$
                <input type="number" name="valor" step="0.01" min="0.01" required inputmode="decimal" placeholder="20,00" value="{{ $velho($idSaldo, 'valor') }}">
                <span class="adm-ajuda">{{ $operacao === 'debitar' ? 'Digite o valor sem sinal. O débito não passa do saldo da conta.' : 'Digite o valor sem sinal. Entra como crédito manual.' }}</span>
            </label>
            @include('admin.cliente.motivo', ['gaveta' => $idSaldo])
        </form>
        @slot('rodape')
            <button type="button" class="odBotao" data-fechar>Cancelar</button>
            <button type="submit" class="odBotao principal" form="form-{{ $idSaldo }}">{{ $botaoSaldo }}</button>
        @endslot
    @endcomponent
@endforeach

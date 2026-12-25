{{-- Gaveta saldo: crédito e débito na mesma ação (app.admin.usuarios.creditar); valor negativo debita. --}}
@component('admin.partials.gaveta', ['id' => 'saldo', 'titulo' => 'Ajustar saldo', 'icone' => 'carteira'])
    <form class="adm-form" id="form-saldo" method="post" action="{{ route('app.admin.usuarios.creditar', $dono->id) }}">
        @csrf
        <input type="hidden" name="_gaveta" value="saldo">
        <p class="adm-nota">Saldo agora: {{ $saldo === null ? 'conta interna, sem saldo de cliente' : \App\Support\Dinheiro::brl($saldo) }}.</p>
        <label>Valor em R$
            <input type="number" name="valor" step="0.01" required inputmode="decimal" placeholder="50,00 para creditar ou -20,00 para debitar" value="{{ $velho('saldo', 'valor') }}">
            <span class="adm-ajuda">Valor negativo debita. O débito não passa do saldo da conta.</span>
        </label>
        @include('admin.cliente.motivo', ['gaveta' => 'saldo'])
    </form>
    @slot('rodape')
        <button type="button" class="ac" data-fechar>Cancelar</button>
        <button type="submit" class="bp" form="form-saldo">Aplicar ajuste</button>
    @endslot
@endcomponent

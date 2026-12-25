@use('App\Support\Dinheiro')
@use('App\Support\HoraBr')
@php
    $id = 'caixa-'.$tipo.'-'.$provedor['provedor'];
    $rota = ['provedores' => 'saldo', 'mensalidades' => 'mensalidade', 'posPago' => 'pos-pago'][$tipo];
    $titulo = ['provedores' => 'Registrar saldo', 'mensalidades' => 'Registrar mensalidade', 'posPago' => 'Registrar acerto'][$tipo];
    $hoje = HoraBr::agora('Y-m-d');
    $entrada = fn ($campo, $valor = '') => old('_gaveta') === $id ? old($campo, $valor) : $valor;
@endphp
@component('admin.partials.gaveta', ['id' => $id, 'titulo' => $titulo.' de '.$provedor['rotulo'], 'icone' => 'carteira'])
    @if ($tipo === 'provedores')
        <p class="adm-nota">Gasto desde a última conferência de saldo: {{ Dinheiro::brl($provedor['gasto_desde_marco']) }}.</p>
        @if ($provedor['baixo'] || $provedor['precisa_conferir'])
            <p class="adm-aviso at">{{ $provedor['baixo'] ? 'Saldo baixo.' : 'Conferência em atraso.' }}</p>
        @endif
    @elseif ($tipo === 'mensalidades')
        <p class="adm-nota">Pagamento registrado em {{ $provedor['pago_em']?->format('d/m/Y') ?? 'data desconhecida' }}. {{ $provedor['fontes_fora'] }} fontes fora da venda.</p>
        @if ($provedor['bloqueado'])
            <p class="adm-aviso at">As fontes estão bloqueadas. Registrar o pagamento libera a venda.</p>
        @endif
    @else
        @foreach (['anterior', 'atual'] as $chave)
            @php($competencia = $provedor[$chave])
            <details class="adm-item bloco">
                <summary>{{ $competencia['rotulo'] }}, {{ Dinheiro::brl($competencia['origem_total'] ?? $competencia['ledger_total']) }}</summary>
                <p class="rt">Registro local de {{ $competencia['ledger_chamadas'] }} chamadas. {{ $competencia['acerto'] ? 'Pagamento registrado.' : 'Sem pagamento registrado.' }}</p>
                @foreach ($competencia['por_consulta'] as $consulta)
                    <p>{{ $consulta['nome'] }}, {{ $consulta['quantidade'] }} chamadas, {{ Dinheiro::brl($consulta['subtotal']) }}</p>
                @endforeach
            </details>
        @endforeach
    @endif
    <form class="adm-form" method="POST" action="{{ route('app.admin.provedores.'.$rota) }}">
        @csrf
        <input type="hidden" name="_dinheiro" value="1">
        <input type="hidden" name="_gaveta" value="{{ $id }}">
        <input type="hidden" name="provedor" value="{{ $provedor['provedor'] }}">
        @if ($tipo === 'provedores')
            <label>Saldo conferido após o lançamento (R$)
                <input type="number" name="saldo_reais" step="0.01" min="0" required value="{{ $entrada('saldo_reais') }}">
            </label>
            <label>Motivo
                <select name="tipo" required>
                    <option value="recarga" @selected($entrada('tipo') === 'recarga')>Recarga</option>
                    <option value="conferencia" @selected($entrada('tipo') === 'conferencia')>Conferência</option>
                    <option value="ajuste" @selected($entrada('tipo') === 'ajuste')>Ajuste</option>
                </select>
            </label>
        @else
            @if ($tipo === 'posPago')
                <label>Competência
                    <input type="month" name="competencia" required max="{{ HoraBr::agora('Y-m') }}" value="{{ $entrada('competencia', $provedor['anterior']['competencia']) }}">
                </label>
            @endif
            <label>Valor pago ({{ $provedor['moeda'] ?? 'R$' }})
                <input type="number" name="valor_reais" step="0.01" min="0" required
                    value="{{ $entrada('valor_reais', $provedor['valor_reais'] ?? $provedor['anterior']['origem_total'] ?? $provedor['anterior']['ledger_total'] ?? null) }}">
            </label>
            <label>Data do pagamento
                <input type="date" name="pago_em" required max="{{ $hoje }}" value="{{ $entrada('pago_em', $hoje) }}">
            </label>
        @endif
        <label>Observação <input name="observacao" maxlength="500" value="{{ $entrada('observacao') }}"></label>
        <button class="bp" type="submit">{{ $titulo }}</button>
    </form>
    @if ($tipo === 'provedores' && $provedor['provedor'] === 'ridigital')
        @slot('rodape')
            <form method="POST" action="{{ route('app.admin.provedores.ler-saldo') }}">
                @csrf
                <input type="hidden" name="_dinheiro" value="1">
                <input type="hidden" name="provedor" value="{{ $provedor['provedor'] }}">
                <button class="ac" type="submit">Ler saldo no portal</button>
            </form>
        @endslot
    @endif
@endcomponent

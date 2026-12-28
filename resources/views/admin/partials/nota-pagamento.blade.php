@use('App\Support\Dinheiro')
@use('App\Support\HoraBr')

@php
    $nota = $notas['porPagamento'][$pagamento->id] ?? null;
    $ativa = $nota && ! in_array($nota['status'] ?? null, ['CANCELED', 'ERROR'], true);
@endphp
<div class="ln">
    <div class="tx">
        <span class="dd">{{ $pagamento->user?->name ?? 'Pagamento #'.$pagamento->id }}</span>
        <span class="rt">#{{ $pagamento->id }}, {{ $pagamento->tipo === 'subscription' ? 'Assinatura' : 'Depósito' }}, {{ HoraBr::de($pagamento->credited_at ?? $pagamento->created_at) }}</span>
    </div>
    <strong>{{ Dinheiro::brl((float) $pagamento->valor) }}</strong>
    @if (! $notas)
        <a class="odBotao" href="{{ route('app.admin.dinheiro', ['nota' => $pagamento->id]) }}">Abrir</a>
    @elseif ($ativa)
        <span class="chip az">{{ $notas['situacoes'][$nota['status']][0] ?? $nota['status'] }}</span>
        @if (! empty($nota['pdfUrl']))
            <a class="odBotao" href="{{ $nota['pdfUrl'] }}" target="_blank" rel="noopener">PDF</a>
        @endif
    @elseif (! $notas['notasIndisponiveis'])
        <a class="odBotao" href="{{ route('app.admin.dinheiro', ['nota' => $pagamento->id]) }}">Emitir</a>
    @endif
</div>

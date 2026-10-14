{{-- Estado da renovação automática de UMA certidão: botão, chip "ligada" ou o motivo de não poder.
     Usado na aba Vencimentos e no card de resultado. Ações por onclick inline (o card chega por AJAX). --}}
@php $estado = $estado ?? null; @endphp
@if($estado)
    <div data-renovacao-controle="{{ $estado['certidao_id'] }}">
        @if($estado['ativa'])
            <span class="inline-flex flex-wrap items-center gap-2 text-sm">
                <span class="rounded px-2 py-0.5 font-semibold text-white" style="background-color: #047857">Ligada</span>
                <span class="text-gray-700">próxima em {{ $estado['proxima'] }}</span>
                <button type="button" class="font-medium text-gray-600 underline hover:text-gray-900"
                        onclick="window.renovacaoCertidao && window.renovacaoCertidao.desligar(this, {{ (int) $estado['assinatura_id'] }}, {{ (int) $estado['certidao_id'] }})">Desligar</button>
            </span>
        @elseif($estado['elegivel'])
            <button type="button"
                    class="inline-flex min-h-[44px] items-center rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-800 hover:bg-gray-50"
                    onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, {{ (int) $estado['certidao_id'] }})">
                {{ $estado['pausada'] ? 'Religar renovação' : 'Renovar automaticamente' }}
            </button>
        @else
            <span class="block max-w-xs text-sm text-gray-500">{{ $estado['motivo'] }}</span>
        @endif
    </div>
@endif

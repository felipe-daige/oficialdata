{{-- Opt-in do auto top-up por saldo baixo. Reutilizado em "sem recarga" e "saldo pausada". --}}
@php($minimoRecarga = (float) ($pricing['minimum_deposit'] ?? 100))
<div class="w-full">
    <h4 class="text-sm font-semibold text-gray-800">Auto top-up por saldo</h4>
    <p class="text-[13px] text-gray-500 mt-1 mb-3">
        Recarrega automaticamente quando seu saldo fica abaixo do limite. Cancele quando quiser.
    </p>
    <div class="flex flex-wrap items-end gap-3">
        <div>
            <label for="recarga-saldo-limite" class="block text-[11px] text-gray-500 mb-1">Recarregar quando o saldo (em R$) for menor que</label>
            <input id="recarga-saldo-limite" type="number" min="1" value="10" class="text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white w-44" />
        </div>
        <div>
            <label for="recarga-saldo-valor" class="block text-[11px] text-gray-500 mb-1">Valor a recarregar (mínimo R$&nbsp;{{ number_format($minimoRecarga, 0, ',', '.') }})</label>
            <span class="inline-flex items-center rounded border border-gray-300 bg-white w-40">
                <span class="pl-3 text-[13px] text-gray-500">R$</span>
                <input id="recarga-saldo-valor" type="number" inputmode="numeric" min="{{ (int) $minimoRecarga }}" step="1"
                       value="{{ (int) $minimoRecarga }}" placeholder="{{ (int) $minimoRecarga }}"
                       class="w-full border-0 bg-transparent px-2 py-2.5 text-[13px] text-gray-900 focus:ring-0 focus:outline-none" />
            </span>
        </div>
        <button type="button" id="recarga-saldo-ativar" class="px-4 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-white rounded" style="background-color: #1d4ed8">Ativar auto top-up por saldo</button>
    </div>
</div>

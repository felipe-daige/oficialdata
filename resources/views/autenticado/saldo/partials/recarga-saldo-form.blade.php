{{-- Opt-in da recarga automática (gatilho por saldo, cartão no vault do MP). Admin configura o valor
     que quiser (`PricingCatalogService::minimoPara`); para os demais, o piso do catálogo e a
     regra de a recarga superar o limite valem no backend. --}}
@php
    $ehAdminRecarga = (bool) auth()->user()?->is_admin;
    $minimoRecarga = $ehAdminRecarga
        ? \App\Services\PricingCatalogService::MINIMO_ADMIN
        : (float) ($pricing['minimum_deposit'] ?? 100);
    // Asaas: o cartão só fica registrado pagando a 1ª recarga na página dele, e o Asaas exige CPF/CNPJ.
    $recargaNoAsaas = \App\Support\Pagamentos\GatewayRecebimento::recargaAsaas();
    if ($recargaNoAsaas) {
        $minimoRecarga = max($minimoRecarga, \App\Actions\MercadoPago\RegraRecargaSaldo::MINIMO_CARTAO_ASAAS);
    }
    $pedirDocumentoRecarga = $recargaNoAsaas && ! auth()->user()?->cpf && ! auth()->user()?->cnpj;
@endphp
<div class="w-full">
    <p class="text-sm text-gray-700 mb-3">
        Recarrega seu saldo sozinho quando ele fica abaixo do limite que você escolher, no cartão que você registrar. Desligue quando quiser.
    </p>
    <div class="flex flex-wrap items-end gap-3">
        <div>
            <label for="recarga-saldo-limite" class="block text-sm text-gray-500 mb-1">Quando o saldo ficar abaixo de</label>
            <span class="inline-flex items-center rounded border border-gray-300 bg-white w-40">
                <span class="pl-3 text-sm text-gray-500">R$</span>
                <input id="recarga-saldo-limite" type="number" inputmode="numeric" min="1" step="1" value="10"
                       class="w-full border-0 bg-transparent px-2 py-2.5 text-sm text-gray-900 focus:ring-0 focus:outline-none" />
            </span>
        </div>
        <div>
            <label for="recarga-saldo-valor" class="block text-sm text-gray-500 mb-1">Recarregar (mínimo R$&nbsp;{{ number_format($minimoRecarga, 0, ',', '.') }})</label>
            <span class="inline-flex items-center rounded border border-gray-300 bg-white w-40">
                <span class="pl-3 text-sm text-gray-500">R$</span>
                <input id="recarga-saldo-valor" type="number" inputmode="numeric" min="{{ (int) $minimoRecarga }}" step="1"
                       value="{{ (int) ($pricing['minimum_deposit'] ?? 100) }}" placeholder="{{ (int) $minimoRecarga }}"
                       class="w-full border-0 bg-transparent px-2 py-2.5 text-sm text-gray-900 focus:ring-0 focus:outline-none" />
            </span>
        </div>
        @if($pedirDocumentoRecarga)
            <div>
                <label for="recarga-saldo-documento" class="block text-sm text-gray-500 mb-1">CPF ou CNPJ do titular</label>
                <input id="recarga-saldo-documento" type="text" inputmode="numeric" autocomplete="off" maxlength="18"
                       class="w-48 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:outline-none" />
            </div>
        @endif
        <button type="button" id="recarga-saldo-ativar" class="px-4 py-2.5 text-sm font-semibold text-white rounded" style="background-color: {{ $corAcao }}">Ativar recarga automática</button>
    </div>
    @unless($ehAdminRecarga)
        <p class="mt-2 text-sm text-gray-500">O valor da recarga precisa ser maior que o limite.</p>
    @endunless
    @if($recargaNoAsaas)
        <p class="mt-2 text-sm text-gray-500">A 1ª recarga é paga agora, com cartão de crédito, na página do Asaas. O valor entra no seu saldo e o cartão fica registrado para as próximas.</p>
    @endif
</div>

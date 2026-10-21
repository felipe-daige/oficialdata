{{-- Opt-in da recarga automática (gatilho por saldo, cartão salvo no Asaas). Admin configura o valor
     que quiser (`PricingCatalogService::minimoPara`); para os demais, o piso do catálogo e a
     regra de a recarga superar o limite valem no backend. --}}
@php
    $ehAdminRecarga = (bool) auth()->user()?->is_admin;
    $minimoRecarga = $ehAdminRecarga
        ? \App\Services\PricingCatalogService::MINIMO_ADMIN
        : (float) ($pricing['minimum_deposit'] ?? 100);
    // O cartão só fica registrado pagando a 1ª recarga na página do Asaas, que exige CPF/CNPJ e
    // não cobra cartão abaixo de R$ 5.
    $minimoRecarga = max($minimoRecarga, \App\Actions\Recarga\RegraRecargaSaldo::MINIMO_CARTAO_ASAAS);
    // Cartão já na carteira: liga na hora com ele, sem 1ª recarga na fatura.
    $cartaoRecarga = auth()->user() ? app(\App\Services\Pagamentos\CarteiraCartoes::class)->ativo(auth()->user()) : null;
    $pedirDocumentoRecarga = ! $cartaoRecarga && ! auth()->user()?->cpf && ! auth()->user()?->cnpj;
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
            <p id="recarga-saldo-erro-minimo" class="hidden mt-1 text-sm" style="color: var(--ui-tint-red-text)">O valor mínimo é R$&nbsp;{{ number_format($minimoRecarga, 0, ',', '.') }}.</p>
        </div>
        @if($pedirDocumentoRecarga)
            <div>
                <label for="recarga-saldo-documento" class="block text-sm text-gray-500 mb-1">CPF ou CNPJ do titular</label>
                <input id="recarga-saldo-documento" type="text" inputmode="numeric" autocomplete="off" maxlength="18"
                       class="w-48 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:outline-none" />
            </div>
        @endif
        {{-- Sem cartão salvo, "Ativar" abre a página do Asaas direto (1ª recarga no cartão); com cartão, liga na hora. --}}
        <button type="button" id="recarga-saldo-ativar" data-abre-asaas="{{ $cartaoRecarga ? '0' : '1' }}" data-minimo="{{ (int) $minimoRecarga }}"
                class="px-4 py-2.5 text-sm font-semibold text-white rounded" style="background-color: {{ $corAcao }}">Ativar recarga automática</button>
    </div>
    @unless($ehAdminRecarga)
        <p class="mt-2 text-sm text-gray-500">O valor da recarga precisa ser maior que o limite.</p>
    @endunless
    @if($cartaoRecarga)
        <p class="mt-2 text-sm text-gray-500">Cobra no cartão <span class="font-semibold text-gray-700">{{ $cartaoRecarga->rotulo() }}</span>. Nada é cobrado agora, a menos que o saldo já esteja abaixo do limite.</p>
    @else
        <p class="mt-2 text-sm text-gray-500">A 1ª recarga é paga agora no cartão, na página do Asaas. Vira saldo e o cartão fica salvo.</p>
    @endif
    {{-- Sempre à mão (pedido do dono, 2026-10-21), com ou sem cartão salvo. --}}
    <div class="mt-2 flex flex-wrap gap-2">
        <button type="button" data-meios-abrir="selecionar"
                class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Selecionar cartão</button>
        {{-- Cobra no Asaas o valor digitado em "Recarregar" (vira saldo) e salva o cartão. --}}
        <button type="button" data-meios-abrir="adicionar" data-valor-campo="recarga-saldo-valor"
                class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Adicionar cartão</button>
    </div>
</div>

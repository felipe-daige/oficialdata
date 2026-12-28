{{-- Janela "Meios de pagamento" de /app/saldo (cartão salvo único, 2026-10-21 —
     docs/provedores/asaas/cartao-salvo.md). UM cartão ativo por usuário; os anteriores aparecem como
     inativos com o motivo. Adicionar/trocar = depósito no cartão (o valor vira saldo e o cartão fica
     salvo). Quem abre, cobra e remove é `public/js/meios-pagamento.js`. Nunca mostra o número. --}}
@php
    $usuarioMeios = auth()->user();
    $cartoesMeios = \App\Models\CartaoSalvo::where('user_id', $usuarioMeios->id)
        ->orderByRaw("case when status = 'ativo' then 0 else 1 end")
        ->orderByDesc('inativado_em')
        ->orderByDesc('id')
        ->get();
    $cartaoAtivoMeios = $cartoesMeios->first(fn ($c) => $c->estaAtivo());
    $inativosMeios = $cartoesMeios->reject(fn ($c) => $c->estaAtivo());
    $usosMeios = [];
    $assinaturaForaDoCartao = null;
    if ($cartaoAtivoMeios) {
        if (\App\Models\RecargaAutomatica::where('user_id', $usuarioMeios->id)->where('cartao_salvo_id', $cartaoAtivoMeios->id)->whereIn('status', ['ativa', 'inadimplente'])->exists()) {
            $usosMeios[] = 'Recarga automática';
        }
        foreach (\App\Models\AccountSubscription::with('plan')->where('user_id', $usuarioMeios->id)->where('cartao_salvo_id', $cartaoAtivoMeios->id)->get() as $subMeios) {
            $usosMeios[] = 'Assinatura '.($subMeios->plan->nome ?? '');
        }
        $assinaturaForaDoCartao = \App\Models\AccountSubscription::with('plan')->where('user_id', $usuarioMeios->id)
            ->whereIn('status', ['ativa', 'inadimplente'])->whereNotNull('asaas_subscription_id')
            ->where(fn ($q) => $q->whereNull('cartao_salvo_id')->orWhere('cartao_salvo_id', '!=', $cartaoAtivoMeios->id))
            ->first();
    }
    $minimoMeios = (int) ($pricing['minimum_deposit'] ?? 50);
    // "Adicionar cartão" abre direto a página do Asaas cobrando este valor (vira saldo). O cartão no
    // Asaas não aceita menos de R$ 5, então o piso do admin não vale aqui.
    $valorCartaoMeios = (int) max($minimoMeios, \App\Actions\Recarga\RegraRecargaSaldo::MINIMO_CARTAO_ASAAS);
    $pedirDocumentoMeios = ! $usuarioMeios->cpf && ! $usuarioMeios->cnpj;
    $motivosMeios = ['trocado' => 'Trocado', 'removido' => 'Removido'];
@endphp
<x-modal-painel id="meios-pagamento-modal" titulo="Meios de pagamento" tamanho="pequena"
                fechar-id="meios-pagamento-fechar">
    <span id="meios-pagamento-dados" hidden data-valor-cartao="{{ $valorCartaoMeios }}" data-pedir-documento="{{ $pedirDocumentoMeios ? '1' : '0' }}"></span>
    <div class="space-y-5">
        @if($cartaoAtivoMeios)
            <div class="rounded border border-gray-200 p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-base font-semibold text-gray-900">{{ $cartaoAtivoMeios->rotulo() }}</p>
                        <p class="text-sm text-gray-500 mt-0.5">Salvo em {{ $cartaoAtivoMeios->ativado_em?->timezone('America/Sao_Paulo')->format('d/m/Y') }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center rounded px-2 py-0.5 text-sm font-semibold" style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">Ativo</span>
                </div>
                <p class="text-sm text-gray-700 mt-3">
                    @if($usosMeios)
                        Em uso: {{ implode(' · ', $usosMeios) }}.
                    @else
                        Ainda não está em uso. Ele aparece como forma de pagamento no depósito e na recarga automática.
                    @endif
                </p>
                @if($cartaoAtivoMeios->ultimo_erro)
                    <p class="text-sm mt-2 rounded px-3 py-2" style="background-color: var(--ui-tint-red-bg); color: var(--ui-tint-red-text)">
                        Última cobrança recusada em {{ $cartaoAtivoMeios->ultimo_erro_em?->timezone('America/Sao_Paulo')->format('d/m/Y') }}: {{ $cartaoAtivoMeios->ultimo_erro }}
                    </p>
                @endif

                @if($assinaturaForaDoCartao && ! ($saldoNoPortal ?? false))
                    {{-- Boleto/Pix → cartão. Padrão: cobrar agora a mensalidade em aberto (decisão do dono,
                         2026-10-21); "já paguei" evita cobrar duas vezes um boleto ainda compensando. --}}
                    <div id="meios-pagamento-assinatura" class="mt-4 pt-4 border-t border-gray-200 space-y-2">
                        <p class="text-sm text-gray-700">A assinatura <strong>{{ $assinaturaForaDoCartao->plan->nome ?? '' }}</strong> é paga por boleto ou Pix. Quer pagar com este cartão?</p>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" id="meios-pagamento-assinatura-agora" data-cobrar-aberta="1"
                                    class="px-3 py-2 text-sm font-semibold text-white rounded" style="background-color: var(--ui-action)">Usar e cobrar agora a mensalidade em aberto</button>
                            <button type="button" id="meios-pagamento-assinatura-proxima" data-cobrar-aberta="0"
                                    class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Já paguei o boleto deste mês</button>
                        </div>
                        <p class="text-sm text-gray-500">"Já paguei": o cartão vale a partir da próxima mensalidade.</p>
                    </div>
                @endif

                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" id="meios-pagamento-trocar"
                            class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Adicionar cartão</button>
                    <button type="button" id="meios-pagamento-remover"
                            class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 hover:bg-gray-50" style="color: var(--ui-tint-red-text)">Remover</button>
                </div>
            </div>
        @else
            <div class="rounded border border-gray-200 p-4 space-y-2">
                <p class="text-base font-semibold text-gray-900">Nenhum cartão salvo</p>
                <p class="text-sm text-gray-700">Salve um cartão para recarregar o saldo, ligar a recarga automática e pagar a assinatura sem digitar os dados de novo.</p>
                <button type="button" id="meios-pagamento-adicionar"
                        class="px-3 py-2 text-sm font-semibold text-white rounded" style="background-color: var(--ui-action)">Adicionar cartão</button>
            </div>
        @endif

        {{-- Reserva do "Adicionar cartão": aparece só quando falta CPF/CNPJ ou a aba do Asaas foi bloqueada.
             O caminho normal abre a página do Asaas direto (`meios-pagamento.js`). --}}
        <div id="meios-pagamento-novo" class="hidden rounded border border-gray-200 p-4 space-y-3">
            <p class="text-sm text-gray-700">O cartão é salvo num depósito feito com ele na página segura do Asaas. O valor entra no seu saldo.</p>
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="meios-pagamento-valor" class="block text-sm text-gray-500 mb-1">Valor (mínimo R$&nbsp;{{ $minimoMeios }})</label>
                    <span class="inline-flex items-center rounded border border-gray-300 bg-white w-36">
                        <span class="pl-3 text-sm text-gray-500">R$</span>
                        <input id="meios-pagamento-valor" type="number" inputmode="numeric" min="{{ $minimoMeios }}" step="1" value="{{ $minimoMeios }}"
                               class="w-full border-0 bg-transparent px-2 py-2.5 text-sm text-gray-900 focus:ring-0 focus:outline-none" />
                    </span>
                </div>
                @if($pedirDocumentoMeios)
                    <div>
                        <label for="meios-pagamento-documento" class="block text-sm text-gray-500 mb-1">CPF ou CNPJ do titular</label>
                        <input id="meios-pagamento-documento" type="text" inputmode="numeric" autocomplete="off" maxlength="18"
                               class="w-48 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:outline-none" />
                    </div>
                @endif
                <button type="button" id="meios-pagamento-gerar"
                        class="px-4 py-2.5 text-sm font-semibold text-white rounded" style="background-color: var(--ui-action)">Continuar para a página do Asaas</button>
            </div>
            {{-- Só `hidden`: com `inline-block` junto, o `hidden` perde e o link aparecia antes da fatura existir. --}}
            <a id="meios-pagamento-link" href="#" target="_blank" rel="noopener" class="hidden text-sm font-semibold underline" style="color: var(--ui-action)">Abrir a página de pagamento</a>
        </div>

        @if($inativosMeios->isNotEmpty())
            <div>
                <p class="text-sm font-semibold text-gray-700 mb-2">Inativos</p>
                <ul class="space-y-2">
                    @foreach($inativosMeios as $inativo)
                        <li class="flex items-center justify-between gap-3 rounded border border-gray-200 px-3 py-2">
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-700">{{ $inativo->rotulo() }}</span>
                                <span class="block text-sm text-gray-500">
                                    {{ $inativo->ativado_em?->timezone('America/Sao_Paulo')->format('d/m/Y') }} a {{ $inativo->inativado_em?->timezone('America/Sao_Paulo')->format('d/m/Y') }}
                                </span>
                            </span>
                            <span class="shrink-0 flex items-center gap-2">
                                <span class="inline-flex items-center rounded px-2 py-0.5 text-sm font-semibold" style="background-color: var(--ui-canvas); color: var(--ui-text-muted)">{{ $motivosMeios[$inativo->motivo_inativacao] ?? 'Inativo' }}</span>
                                {{-- Trocado ainda vale no Asaas: volta a ser o cartão em uso sem pagar de novo. Removido não volta. --}}
                                @if($inativo->motivo_inativacao === \App\Models\CartaoSalvo::MOTIVO_TROCADO)
                                    <button type="button" data-meios-selecionar="{{ $inativo->id }}"
                                            data-url="{{ \App\Support\Api\PortalApi::rota('app.pagamento.meios.selecionar', ['cartao' => $inativo->id]) }}"
                                            class="px-2 py-1 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Usar este cartão</button>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p id="meios-pagamento-aviso" class="hidden text-sm rounded px-3 py-2" role="status" aria-live="polite"></p>
    </div>
</x-modal-painel>

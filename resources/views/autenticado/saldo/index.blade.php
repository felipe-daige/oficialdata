@php
    // Rótulo e cor de cada tipo do ledger vêm de `App\Support\Financeiro\TipoSaldo` — o mapa
    // local conhecia 5 tipos e imprimia "Consulta_lote" nos outros 15 que existem em produção.
    use App\Support\Financeiro\TipoSaldo;

    $corAcao = '#1e4679';
    $minimo = (float) ($pricing['minimum_deposit'] ?? 100);
    // Piso do valor DIGITADO: admin deposita o que quiser (`PricingCatalogService::minimoPara`);
    // os atalhos abaixo continuam derivando do mínimo do catálogo.
    $minimoDigitado = auth()->user()?->is_admin ? \App\Services\PricingCatalogService::MINIMO_ADMIN : $minimo;

    // Não há mais pacote de recarga (2026-08-19): o produto é depósito livre com piso.
    // Os degraus abaixo são só atalho de digitação — derivam do mínimo do catálogo, e
    // TODOS caem no mesmo checkout `custom?amount=`. Nenhum valor escrito à mão aqui.
    $opcoes = [];

    foreach ([1, 2, 5] as $multiplo) {
        $valor = $minimo * $multiplo;

        $opcoes[] = [
            'preco' => $valor,
            'hint' => $multiplo === 1 ? 'Depósito mínimo da plataforma' : 'Saldo pré-pago, sem expiração',
            'badge' => $multiplo === 1 ? 'Mínimo' : null,
            'destaque' => false,
            'href' => '/app/checkout/custom?amount='.(int) $valor,
        ];
    }

    // Pré-seleção no menor degrau: total zerado na abertura deixaria o painel de resumo
    // mentindo sobre o que o botão vai cobrar.
    $indicePadrao = 0;

    $trilha = [
        ['rotulo' => 'Recarga', 'descricao' => 'Escolha o valor', 'estado' => 'ativo'],
        ['rotulo' => 'Pagamento', 'descricao' => 'Cartão ou Pix', 'estado' => 'pendente'],
        ['rotulo' => 'Confirmação', 'descricao' => 'Saldo liberado', 'estado' => 'pendente'],
    ];
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-6">

        <x-abas-pagina familia="financeiro" atual="saldo"
            descricao="Escolha o valor, pague por cartão ou Pix e o saldo entra na conta assim que o pagamento é confirmado." />

        {{-- Franquias do plano (2026-09-14). Fica SEMPRE visível, não só perto do limite: se o
             primeiro sinal for a cobrança voltando, a franquia vira pegadinha. E a 4% de uso o
             medidor não é ruído — é o argumento de venda se repetindo. O componente não renderiza
             nada em plano sem franquia. --}}
        <x-franquia-consumo variante="painel" />
        <x-planos.regras-consultas :compacto="true" class="mb-3" />

        {{-- Trial retido até a confirmação do e-mail (2026-09-08).

             Saldo R$ 0,00 sem explicação é indistinguível de "acabou": quem não entende por que
             está zerado não procura o link no e-mail, some. Por isso o valor prometido aparece
             por extenso e o reenvio fica a um clique.

             `trial_used` é a trava e cobre as contas anteriores à mudança, que receberam o saldo
             na porta e nunca confirmaram — prometer de novo a elas seria mentira. Só o DONO vê:
             é o e-mail dele e o saldo é da conta dele, não do colaborador que está olhando. --}}
        {{-- ⚠️ Condição inline, sem `@php(...)`: o `storePhpBlocks` do Blade casa `@php … @endphp`
             por regex ANTES de compilar diretiva, então um `@php()` curto aqui emparelha com o
             `@endphp` da trilha lá embaixo e engole a tela inteira num bloco PHP cru. --}}
        @if((! isset($accountContext) || $accountContext->isOwner()) && ! auth()->user()->hasVerifiedEmail() && ! auth()->user()->trial_used)
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4" style="border-left-color: #b45309;">
                <p class="text-sm font-semibold text-gray-600">Confirme seu e-mail para solicitar o trial</p>
                <p class="mt-2 text-sm text-gray-700">
                    Com o e-mail confirmado você pode responder o formulário e solicitar um trial Empresarial de {{ config('trial.validade_dias') }} dias. O administrador libera manualmente, sem bônus de saldo.
                </p>
                <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-2 rounded px-3 py-2 text-sm font-semibold text-white cursor-pointer"
                            style="background-color: #b45309;">
                        Reenviar o e-mail de confirmação
                    </button>
                </form>
            </div>
        @endif

        @if(($trialResumo['is_active'] ?? false) || ($trialResumo['is_expired'] ?? false))
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4 {{ ($trialResumo['is_active'] ?? false) ? 'border-l-blue-500' : 'border-l-amber-500' }}">
                <p class="text-sm font-semibold text-gray-600">Status do trial</p>
                @if($trialResumo['is_active'] ?? false)
                    <p class="mt-2 text-sm text-gray-700">
                        @if(auth()->user()->accountOwner()->trial_source === 'trial_empresarial_admin')
                            Trial Empresarial aprovado até {{ optional($trialResumo['expires_at'])->format('d/m/Y H:i') }}. Sem bônus de saldo.
                        @else
                            Trial ativo: @brl(($trialResumo['remaining'] ?? 0)) em saldo promocional até {{ optional($trialResumo['expires_at'])->format('d/m/Y H:i') }}.
                        @endif
                    </p>
                @else
                    <p class="mt-2 text-sm text-gray-700">
                        Trial encerrado em {{ optional($trialResumo['expires_at'])->format('d/m/Y H:i') }}. Compras novas não expiram.
                    </p>
                @endif
            </div>
        @endif

        {{-- Trilha do fluxo. Três passos porque três é o que existe: escolher valor aqui,
             pagar em /app/checkout e receber o saldo na confirmação do gateway. --}}
        <div class="bg-white rounded border border-gray-300 px-4 sm:px-6 py-4">
            <ol class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                @foreach($trilha as $indice => $passo)
                    @php $ativo = $passo['estado'] === 'ativo'; @endphp
                    <li class="flex items-center gap-3 sm:flex-1 min-w-0">
                        <span class="shrink-0 w-9 h-9 rounded-full inline-flex items-center justify-center text-sm font-bold {{ $ativo ? 'text-white' : 'text-gray-500 border border-gray-300' }}"
                              style="background-color: {{ $ativo ? $corAcao : 'var(--ui-canvas)' }}">{{ $indice + 1 }}</span>
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold {{ $ativo ? 'text-gray-900' : 'text-gray-500' }}">{{ $passo['rotulo'] }}</span>
                            <span class="block text-sm text-gray-500">{{ $passo['descricao'] }}</span>
                        </span>
                        @if(! $loop->last)
                            <span class="hidden sm:block flex-1 h-px bg-gray-200 ml-2"></span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.15fr)_minmax(320px,0.85fr)] gap-6 items-start">

            {{-- Escolha do valor --}}
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Escolha o valor da recarga</span>
                </div>
                <div class="p-4 sm:p-6 space-y-3" id="saldo-opcoes">
                    @foreach($opcoes as $indice => $op)
                        <label data-opcao
                               class="flex items-center gap-4 rounded border px-4 py-4 cursor-pointer transition-colors"
                               style="border-color: var(--ui-border)"
                               data-preco="{{ $op['preco'] }}"
                               data-href="{{ $op['href'] }}">
                            <input type="radio" name="saldo_opcao" value="{{ $indice }}" class="sr-only" @checked($indice === $indicePadrao)>
                            <span data-marca class="shrink-0 w-5 h-5 rounded-full border-2 inline-flex items-center justify-center" style="border-color: var(--ui-border)">
                                <svg data-check class="w-3 h-3 text-white" style="display:none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                </svg>
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="block text-base sm:text-lg font-bold text-gray-900">@brl($op['preco'])</span>
                                <span class="block text-sm text-gray-500 mt-0.5">{{ $op['hint'] }}</span>
                            </span>
                            @if($op['badge'])
                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white"
                                      style="background-color: {{ $op['destaque'] ? '#0f766e' : '#374151' }}">{{ $op['badge'] }}</span>
                            @endif
                        </label>
                    @endforeach

                    {{-- Valor livre: mesmo degrau, com o campo dentro da linha selecionável --}}
                    <label data-opcao data-livre="1"
                           class="flex items-center gap-4 rounded border px-4 py-4 cursor-pointer transition-colors"
                           style="border-color: var(--ui-border)">
                        <input type="radio" name="saldo_opcao" value="livre" id="saldo-opcao-livre" class="sr-only">
                        <span data-marca class="shrink-0 w-5 h-5 rounded-full border-2 inline-flex items-center justify-center" style="border-color: var(--ui-border)">
                            <svg data-check class="w-3 h-3 text-white" style="display:none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                            </svg>
                        </span>
                        <span class="flex-1 min-w-0">
                            <span class="block text-sm font-semibold text-gray-900">Outro valor</span>
                            <span class="block text-sm text-gray-500 mt-0.5">Mínimo de R$&nbsp;{{ number_format($minimoDigitado, 0, ',', '.') }}. Entra como saldo pré-pago e conta para a sua faixa.</span>
                        </span>
                        <span class="shrink-0 flex items-center rounded border border-gray-300 bg-white w-32">
                            <span class="pl-3 text-sm text-gray-500">R$</span>
                            <input id="saldo-valor-livre"
                                   name="amount"
                                   type="number"
                                   inputmode="numeric"
                                   min="{{ (int) $minimoDigitado }}"
                                   step="1"
                                   placeholder="{{ (int) $minimoDigitado }}"
                                   class="w-full border-0 bg-transparent px-2 py-2.5 text-sm text-gray-900 focus:ring-0 focus:outline-none">
                        </span>
                    </label>

                    @if($errors->has('amount'))
                        <p class="text-sm text-red-600">{{ $errors->first('amount') }}</p>
                    @endif
                    <p id="saldo-aviso-minimo" class="hidden text-sm text-red-600">Informe um valor a partir de R$&nbsp;{{ number_format($minimoDigitado, 0, ',', '.') }}.</p>
                </div>
            </div>

            {{-- Resumo do pedido --}}
            <div class="bg-white rounded border border-gray-300 overflow-hidden xl:sticky xl:top-6">
                <div class="p-4 sm:p-6">
                    <span class="inline-flex w-10 h-10 rounded items-center justify-center" style="background-color: {{ $corAcao }}">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h4m-7 4h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                    </span>
                    <h2 class="mt-4 text-base font-bold text-gray-900">Recarga de saldo</h2>
                    <p class="text-sm text-gray-500 mt-1">Saldo atual @brl(($saldoAtual)) · pré-pago</p>
                </div>
                <div class="border-t border-gray-200 px-4 sm:px-6 py-3 flex items-center justify-between gap-3">
                    <span class="text-sm font-semibold text-gray-600">Recarga selecionada</span>
                    <span id="saldo-resumo-valor" class="text-sm font-semibold text-gray-900">@brl(($opcoes[$indicePadrao]['preco'] ?? 0))</span>
                </div>
                <div class="border-t border-gray-200 px-4 sm:px-6 py-4 flex items-end justify-between gap-3">
                    <span class="text-sm font-semibold text-gray-600">Total a pagar</span>
                    <span id="saldo-resumo-total" class="text-xl font-bold text-gray-900">@brl(($opcoes[$indicePadrao]['preco'] ?? 0))</span>
                </div>
                <div class="px-4 sm:px-6 pb-5 space-y-2">
                    <a id="saldo-avancar" href="{{ $opcoes[$indicePadrao]['href'] ?? '/app/checkout/custom' }}" data-link
                       class="w-full inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-white rounded hover:opacity-90 transition-opacity"
                       style="background-color: {{ $corAcao }}">Avançar para o pagamento</a>
                    <a href="/app/faixa-comercial" data-link
                       class="w-full inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Ver extrato</a>
                    <p class="text-sm text-gray-500 text-center pt-1">Pagamento processado pelo Mercado Pago · saldo liberado após a confirmação.</p>
                </div>
            </div>
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="p-4 sm:p-6">
                    <p class="text-sm font-semibold text-gray-600 mb-1">Saldo atual</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900">@brl(($saldoAtual))</p>
                    <p class="text-sm text-gray-500 mt-1">disponível</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-sm font-semibold text-gray-600 mb-1">Total recebido</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900">@brl(($totalRecebido))</p>
                    <p class="text-sm text-gray-500 mt-1">adicionado</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-sm font-semibold text-gray-600 mb-1">Total consumido</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900">@brl(($totalConsumido))</p>
                    <p class="text-sm text-gray-500 mt-1">consumido</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-sm font-semibold text-gray-600 mb-1">Última entrada</p>
                    @if($ultimaEntrada)
                        <p class="text-lg sm:text-xl font-bold text-gray-900">+@brl(($ultimaEntrada->amount))</p>
                        <p class="text-sm text-gray-500 mt-1">{{ $ultimaEntrada->created_at->format('d/m/Y') }}</p>
                    @else
                        <p class="text-lg sm:text-xl font-bold text-gray-900">--</p>
                        <p class="text-sm text-gray-500 mt-1">nenhuma entrada</p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Recarga automática. Para o cliente existe UMA: a recarga por saldo (o gatilho `saldo`,
             cartão no vault do MP). A recarga mensal (gatilho `tempo`) saiu da tela em 2026-10-16
             por confundir — ninguém a usava; o ramo abaixo só mostra uma legada que ainda esteja ativa. --}}
        @php
            $recargaLigada = $recargaAtual && in_array($recargaAtual->status, ['ativa', 'inadimplente'], true);
            $recargaPorSaldo = $recargaLigada && $recargaAtual->gatilho === 'saldo';
            [$recargaRotulo, $recargaCor] = match (true) {
                $recargaLigada && $recargaAtual->status === 'inadimplente' => ['Pausada', '#b91c1c'],
                $recargaLigada => ['Ativa', '#047857'],
                default => ['Desligada', '#6b7280'],
            };
        @endphp
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-base font-semibold text-gray-900">Recarga automática</span>
                <span id="recarga-estado" class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $recargaCor }}">{{ $recargaRotulo }}</span>
            </div>
            <div class="p-4 sm:p-6">
                @if($recargaPorSaldo)
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded border border-gray-200 p-4">
                            <p class="text-sm text-gray-500">Regra</p>
                            <div id="recarga-regra-texto">
                                <p class="mt-1 text-base text-gray-900">
                                    Recarrega <span class="font-semibold">@brl($recargaAtual->creditos)</span>
                                    quando o saldo fica abaixo de <span class="font-semibold">@brl($recargaAtual->limite_creditos)</span>.
                                </p>
                                <button type="button" id="recarga-editar"
                                        class="mt-3 px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Editar</button>
                            </div>
                            {{-- Edição inline dos valores (sem mexer no cartão): `recarga.js` alterna os blocos. --}}
                            <div id="recarga-regra-form" class="hidden mt-2">
                                <div class="flex flex-wrap items-end gap-3">
                                    <div>
                                        <label for="recarga-editar-limite" class="block text-sm text-gray-500 mb-1">Quando o saldo ficar abaixo de</label>
                                        <span class="inline-flex items-center rounded border border-gray-300 bg-white w-36">
                                            <span class="pl-3 text-sm text-gray-500">R$</span>
                                            <input id="recarga-editar-limite" type="number" inputmode="decimal" min="0.01" step="0.01"
                                                   value="{{ (float) $recargaAtual->limite_creditos }}"
                                                   class="w-full border-0 bg-transparent px-2 py-2.5 text-sm text-gray-900 focus:ring-0 focus:outline-none" />
                                        </span>
                                    </div>
                                    <div>
                                        <label for="recarga-editar-valor" class="block text-sm text-gray-500 mb-1">Recarregar</label>
                                        <span class="inline-flex items-center rounded border border-gray-300 bg-white w-36">
                                            <span class="pl-3 text-sm text-gray-500">R$</span>
                                            <input id="recarga-editar-valor" type="number" inputmode="decimal" min="1" step="0.01"
                                                   value="{{ (float) $recargaAtual->creditos }}"
                                                   class="w-full border-0 bg-transparent px-2 py-2.5 text-sm text-gray-900 focus:ring-0 focus:outline-none" />
                                        </span>
                                    </div>
                                </div>
                                <p id="recarga-editar-erro" class="hidden mt-2 text-sm" style="color: var(--ui-tint-red-text)"></p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="button" id="recarga-editar-salvar" class="px-3 py-2 text-sm font-semibold text-white rounded" style="background-color: {{ $corAcao }}">Salvar</button>
                                    <button type="button" id="recarga-editar-cancelar" class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Cancelar</button>
                                </div>
                            </div>
                        </div>
                        <div class="rounded border border-gray-200 p-4">
                            <p class="text-sm text-gray-500">Cartão registrado</p>
                            @if($recargaAtual->cartao_final)
                                <p class="mt-1 text-base font-semibold text-gray-900">{{ $recargaAtual->cartao_bandeira ?: 'Cartão' }} •••• {{ $recargaAtual->cartao_final }}</p>
                                @if($recargaAtual->cartao_validade)
                                    <p class="text-sm text-gray-500">vence {{ $recargaAtual->cartao_validade }}</p>
                                @endif
                            @else
                                <p class="mt-1 text-base text-gray-900">Cartão registrado no {{ $recargaAtual->noAsaas() ? 'Asaas' : 'Mercado Pago' }}</p>
                            @endif
                            <button type="button" id="recarga-trocar-cartao" data-valor="{{ (float) $recargaAtual->valor }}"
                                    class="mt-3 px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Trocar cartão</button>
                        </div>
                    </div>
                    @if($recargaAtual->status === 'inadimplente')
                        <div class="mt-4 rounded px-3 py-2 text-sm" style="background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text);">
                            Recarga pausada: o cartão foi recusado ou o limite diário de recargas foi atingido. Troque o cartão para reativar.
                        </div>
                    @endif
                    <div class="mt-4">
                        <button type="button" id="recarga-cancelar" data-remove-cartao="1" class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Desligar e remover cartão</button>
                    </div>
                @elseif($recargaLigada)
                    {{-- Legado: recarga mensal (preapproval) ainda ativa. --}}
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-sm text-gray-700">Recarrega <span class="font-semibold">@brl($recargaAtual->valor)</span> todo mês.</p>
                        <button type="button" id="recarga-cancelar" class="px-3 py-2 text-sm font-semibold rounded border border-gray-300 text-gray-700 hover:bg-gray-50">Desligar</button>
                    </div>
                @elseif(config('services.mercadopago.auto_topup.habilitado'))
                    @include('autenticado.saldo.partials.recarga-saldo-form')
                @else
                    <p class="text-sm text-gray-700">A recarga automática está indisponível no momento.</p>
                @endif
                {{-- Asaas: a 1ª recarga (ativar ou trocar o cartão) é paga na página do Asaas, em outra
                     aba; `recarga.js` mostra aqui o link e acompanha o pagamento. --}}
                @if(\App\Support\Pagamentos\GatewayRecebimento::recargaAsaas())
                    <div id="recarga-asaas-aviso" class="hidden mt-4 rounded border border-gray-200 px-3 py-3 text-sm text-gray-700" role="status" aria-live="polite">
                        <p id="recarga-asaas-texto"></p>
                        <a id="recarga-asaas-link" href="#" target="_blank" rel="noopener" class="hidden mt-2 inline-block font-semibold underline" style="color: {{ $corAcao }}">Abrir a página de pagamento</a>
                    </div>
                @endif
            </div>
        </div>

        <div id="saldo-historico" data-spa-list class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-200 flex items-center justify-between">
                <span class="text-base font-semibold text-gray-900">Histórico de transações</span>
                <a href="/app/faixa-comercial" data-link class="text-sm text-gray-600 hover:text-gray-900 hover:underline">Ver consumo por produto</a>
            </div>
            @if($historicoSaldo->count() > 0)
                <div class="overflow-x-auto">
                    <table class="min-w-full tabela-cards">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Data</th>
                                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Tipo</th>
                                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Descrição</th>
                                <th class="px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Valor (R$)</th>
                                <th class="px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Saldo após</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($historicoSaldo as $tx)
                                @php
                                    $badge = ['label' => TipoSaldo::label($tx->type), 'hex' => TipoSaldo::hex($tx->type)];
                                    $amountClass = $tx->amount >= 0 ? 'text-emerald-600' : 'text-red-600';
                                    $amountPrefix = $tx->amount >= 0 ? '+' : '';
                                @endphp
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-3 py-2.5 text-sm text-gray-700 whitespace-nowrap">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-2.5 text-sm" data-label="Tipo">
                                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $badge['hex'] }}">{{ $badge['label'] }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-sm text-gray-600" data-label="Descrição">{{ $tx->description ?? '-' }}</td>
                                    <td class="px-3 py-2.5 text-sm text-right font-semibold {{ $amountClass }}" data-label="Valor (R$)">{{ $amountPrefix }}@brl((abs($tx->amount)))</td>
                                    <td class="px-3 py-2.5 text-sm text-right text-gray-500" data-label="Saldo após">{{ $tx->balance_after !== null ? \App\Support\Dinheiro::brl(($tx->balance_after)) : '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($historicoSaldo->hasPages())
                    <div class="border-t border-gray-200 px-4 py-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-gray-600">
                            Exibindo {{ $historicoSaldo->firstItem() }}–{{ $historicoSaldo->lastItem() }} de {{ $historicoSaldo->total() }} transações
                        </p>
                        {{ $historicoSaldo->onEachSide(1)->links() }}
                    </div>
                @endif
            @else
                <div class="p-6 text-center text-sm text-gray-500 space-y-2">
                    <p>Nenhuma movimentação ainda.</p>
                    <p class="text-sm text-gray-500">Adicione saldo para consultas cobradas à parte. O trial aprovado pelo administrador não concede saldo.</p>
                </div>
            @endif
        </div>

        <p class="text-sm text-gray-500 text-center pt-1">
            Saldo pago não expira; bônus concedidos anteriormente respeitam a validade registrada. Prefere mensalidade? <a href="/app/planos" data-link class="underline hover:text-gray-700">Ver planos</a>.
        </p>

    </div>

    {{-- Modal do cartão da recarga automática (Card Payment Brick) --}}
    {{-- Quem abre e fecha é o `recarga.js` (ele monta o Brick do Mercado Pago dentro); daqui vem
         só o esqueleto canônico — faixa navy, folha no celular, rodapé fixo. --}}
    <x-modal-painel id="recarga-modal" titulo="Cartão da recarga automática" largura="28rem"
                    fechar-id="recarga-fechar" :esc-externo="true">
        <div id="recarga-brick"></div>
        {{-- O Brick do MP é um cartão CLARO: número/validade/CVV vêm em iframes do MP, cujo fundo
             o Chrome pinta opaco e não dá para escurecer. Nome, CPF e e-mail, porém, são inputs no
             NOSSO DOM, e a regra global de `dark-theme.css` os pintava de escuro — metade do
             formulário preta dentro de um cartão branco. No escuro, devolve a esses campos as cores
             do tema claro do Brick (medidas nele) para o formulário inteiro ficar coerente. --}}
        <style>
            [data-theme="dark"] #recarga-brick { color-scheme: light; }
            [data-theme="dark"] #recarga-brick :is(input:not([type="checkbox"]):not([type="radio"]):not([type="range"]), select, textarea) {
                background-color: transparent;
                border-color: #bfbfbf;
                color: #1a1a1a;
                caret-color: #1a1a1a;
            }
            [data-theme="dark"] #recarga-brick :is(input, textarea)::placeholder { color: #737373; }
        </style>
        <p id="recarga-erro" class="hidden mt-3 text-sm" style="color: var(--ui-tint-red-text)"></p>
    </x-modal-painel>
</div>

<script>
// Seleção do valor da recarga. Inline de propósito: o spa.js re-injeta script inline a cada
// navegação, então não depende do cache de 1h dos /js/*.js. Estilo de seleção aplicado por
// style inline (regra do DS para cor de destaque), nunca por classe Tailwind de cor.
(function () {
    var COR_ACAO = @json($corAcao);
    var COR_SELECIONADO_FUNDO = 'var(--ui-tint-action-bg)';
    var COR_BORDA = 'var(--ui-border)';
    var MINIMO = {{ (int) $minimoDigitado }};

    function initSaldoEscolha() {
        var raiz = document.getElementById('saldo-opcoes');
        if (!raiz || raiz.__saldoInit) return;
        raiz.__saldoInit = true;

        var itens = Array.prototype.slice.call(raiz.querySelectorAll('[data-opcao]'));
        var campoLivre = document.getElementById('saldo-valor-livre');
        var radioLivre = document.getElementById('saldo-opcao-livre');
        var elValor = document.getElementById('saldo-resumo-valor');
        var elTotal = document.getElementById('saldo-resumo-total');
        var elAviso = document.getElementById('saldo-aviso-minimo');
        var btn = document.getElementById('saldo-avancar');

        function brl(valor) {
            return 'R$ ' + (valor || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function pintar() {
            itens.forEach(function (item) {
                var marcado = item.querySelector('input[type=radio]').checked;
                var marca = item.querySelector('[data-marca]');
                var check = item.querySelector('[data-check]');
                item.style.borderColor = marcado ? COR_ACAO : COR_BORDA;
                item.style.backgroundColor = marcado ? COR_SELECIONADO_FUNDO : 'var(--ui-surface)';
                if (marca) {
                    marca.style.borderColor = marcado ? COR_ACAO : COR_BORDA;
                    marca.style.backgroundColor = marcado ? COR_ACAO : 'var(--ui-surface)';
                }
                if (check) check.style.display = marcado ? 'block' : 'none';
            });
        }

        function selecionado() {
            for (var i = 0; i <itens.length; i++) {
                if (itens[i].querySelector('input[type=radio]').checked) return itens[i];
            }
            return null;
        }

        function atualizar() {
            var item = selecionado();
            var valor = 0;
            var href = null;
            var livre = !!(item && item.getAttribute('data-livre') === '1');

            if (item && livre) {
                valor = parseFloat(String(campoLivre.value || '').replace(',', '.')) || 0;
                if (valor >= MINIMO) href = '/app/checkout/custom?amount=' + Math.floor(valor);
            } else if (item) {
                valor = parseFloat(item.getAttribute('data-preco')) || 0;
                href = item.getAttribute('data-href');
            }

            elValor.textContent = brl(valor);
            elTotal.textContent = brl(valor);

            var returnTo = new URL(window.location.href).searchParams.get('return_to');
            if (href && returnTo) {
                var checkoutUrl = new URL(href, window.location.origin);
                checkoutUrl.searchParams.set('return_to', returnTo);
                href = checkoutUrl.pathname + checkoutUrl.search;
            }
            btn.setAttribute('href', href || '#');
            btn.setAttribute('aria-disabled', href ? 'false' : 'true');
            btn.style.opacity = href ? '' : '0.45';
            btn.style.pointerEvents = href ? '' : 'none';

            if (elAviso) elAviso.classList.toggle('hidden', !livre || !!href);

            pintar();
        }

        raiz.addEventListener('change', atualizar);

        if (campoLivre) {
            var marcarLivre = function () {
                if (radioLivre && !radioLivre.checked) radioLivre.checked = true;
                atualizar();
            };
            campoLivre.addEventListener('input', marcarLivre);
            campoLivre.addEventListener('focus', marcarLivre);
        }

        atualizar();
    }

    if (document.readyState !== 'loading') {
        initSaldoEscolha();
    } else {
        document.addEventListener('DOMContentLoaded', initSaldoEscolha);
    }
})();
</script>

<script src="https://sdk.mercadopago.com/js/v2"></script>
<script>
    window.__MP_PUBLIC_KEY = @json($mpPublicKey);
    window.__RECARGA_URL = @json(route('app.recarga.criar'));
    window.__RECARGA_SALDO_URL = @json(route('app.recarga.criar-saldo'), JSON_UNESCAPED_SLASHES);
    window.__RECARGA_CANCELAR_URL = @json(route('app.recarga.cancelar'));
    window.__RECARGA_CARTAO_URL = @json(route('app.recarga.cartao.trocar'), JSON_UNESCAPED_SLASHES);
    window.__RECARGA_VALORES_URL = @json(route('app.recarga.valores'), JSON_UNESCAPED_SLASHES);
    window.__RECARGA_ASAAS = @json(\App\Support\Pagamentos\GatewayRecebimento::recargaAsaas());
    window.__CSRF = @json(csrf_token());
</script>
<script src="{{ asset('js/recarga.js') }}?v={{ filemtime(public_path('js/recarga.js')) }}"></script>

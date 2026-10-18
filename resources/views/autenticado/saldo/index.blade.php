@php
    // Rótulo e cor de cada tipo do ledger vêm de `App\Support\Financeiro\TipoSaldo` — o mapa
    // local conhecia 5 tipos e imprimia "Consulta_lote" nos outros 15 que existem em produção.
    use App\Support\Financeiro\TipoSaldo;
    use App\Support\Api\PortalApi;

    $saldoNoPortal = request()->routeIs('portal.api.*');
    $saldoUrl = PortalApi::rota('app.saldo');
    $checkoutUrl = $saldoNoPortal ? PortalApi::rota('app.checkout', ['pacote' => 'custom']) : '/app/checkout/custom';
    $saldoInicio = $saldoNoPortal ? '/' : '/app/dashboard';
    $corAcao = 'var(--saldo-acao)';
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
            'href' => $checkoutUrl.'?amount='.(int) $valor,
        ];
    }

    // Pré-seleção no menor degrau: total zerado na abertura deixaria o painel de resumo
    // mentindo sobre o que o botão vai cobrar.
    $indicePadrao = 0;

    $trilha = [
        ['rotulo' => 'Recarga', 'descricao' => 'Escolha o valor', 'estado' => 'ativo'],
        ['rotulo' => 'Pagamento', 'descricao' => 'Pix, cartão ou boleto', 'estado' => 'pendente'],
        ['rotulo' => 'Confirmação', 'descricao' => 'Saldo liberado', 'estado' => 'pendente'],
    ];

    // Etapa 2 (só Asaas): forma → [rótulo, dica, ícone, prazo do saldo]. A chave é o `forma` do POST
    // de depósito.
    $formasPagamento = [
        'pix' => ['Pix', 'QR Code e copia e cola nesta tela.', 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2z', 'Saldo em segundos'],
        'cartao' => ['Cartão de crédito', 'À vista, na página segura do Asaas, em outra aba.', 'M3 10h18M7 15h4m-7 4h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z', 'Saldo em segundos'],
        'boleto' => ['Boleto', 'Linha digitável e PDF nesta tela.', 'M3 5v14M6 5v14M10 5v14M13 5v14M17 5v14M21 5v14', 'Saldo em até 3 dias úteis'],
    ];
    $viaAsaas = (bool) ($viaAsaas ?? false);
@endphp

<link rel="stylesheet" href="{{ asset('css/saldo.css') }}?v={{ filemtime(public_path('css/saldo.css')) }}">
<div class="saldo-page min-h-screen bg-gray-100">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-6">

        {{-- Sem título nem descrição (2026-10-16, pedido do Felipe): a tela abre direto na escolha do
             valor — trilha, valor e resumo no topo; franquia, avisos de trial e extrato vêm abaixo. --}}
        @unless($saldoNoPortal)
            <x-abas-pagina familia="financeiro" atual="saldo" :cabecalho="false" />
        @endunless

        {{-- Trilha do fluxo. Com o Asaas as três etapas acontecem NESTA tela (2026-10-16): o valor, a
             forma de pagamento (Pix com QR aqui, cartão na página do Asaas) e o comprovante. O script
             no fim da página repinta a trilha a cada avanço. Compacta no celular (sem a descrição)
             para não empurrar a escolha do valor para baixo da dobra. --}}
        <nav aria-label="Etapas da recarga" class="saldo-etapas bg-white rounded border border-gray-300 px-4 sm:px-6 py-3 flex items-center gap-3">
            <ol id="saldo-trilha" class="flex items-center gap-2 sm:gap-4 sm:flex-1 min-w-0">
                @foreach($trilha as $indice => $passo)
                    <li data-passo="{{ $indice + 1 }}" class="flex items-center gap-2 sm:gap-3 sm:flex-1 min-w-0" @if($indice === 0) aria-current="step" @endif>
                        <span data-circulo class="shrink-0 w-9 h-9 rounded-full border inline-flex items-center justify-center text-sm font-bold"
                              style="{{ $indice === 0 ? 'background-color:'.$corAcao.';border-color:'.$corAcao.';color:var(--saldo-sobre-acao)' : 'background-color:var(--ui-canvas);border-color:var(--ui-border);color:var(--ui-text-soft)' }}">
                            <span data-numero>{{ $indice + 1 }}</span>
                            <svg data-feito class="w-4 h-4" style="display:none" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                            </svg>
                        </span>
                        <span class="min-w-0">
                            <span data-rotulo class="hidden sm:block text-sm font-semibold truncate" style="color: {{ $indice === 0 ? 'var(--ui-text)' : 'var(--ui-text-muted)' }}">{{ $passo['rotulo'] }}</span>
                            <span data-descricao class="hidden sm:block text-sm text-gray-500 truncate">{{ $passo['descricao'] }}</span>
                        </span>
                        @if(! $loop->last)
                            <span class="hidden sm:block flex-1 h-px bg-gray-200 ml-2"></span>
                        @endif
                    </li>
                @endforeach
            </ol>
            {{-- Celular: três rótulos não cabem lado a lado — só a etapa atual, por extenso. --}}
            <p id="saldo-trilha-celular" class="sm:hidden min-w-0 text-sm text-gray-500" aria-hidden="true">
                <span class="font-semibold text-gray-900">{{ $trilha[0]['rotulo'] }}</span> · {{ $trilha[0]['descricao'] }}
            </p>
        </nav>

        {{-- Altura FIXA nas três etapas (pedido do Felipe, 2026-10-16). Os painéis das etapas ficam
             empilhados na MESMA célula (`grid-area: 1 / 1`) e o inativo só some com
             `visibility: hidden` — continua ocupando lugar, então a coluna tem sempre a altura do
             maior estado e nada pula ao avançar. O resumo (`h-full`) estica até essa altura e tem
             altura natural constante (a linha da forma e o botão nunca somem). `visibility` também
             tira o painel oculto da ordem de tabulação e do leitor de tela. --}}
        <div id="saldo-fluxo" class="grid grid-cols-1 xl:grid-cols-[minmax(0,1.15fr)_minmax(320px,0.85fr)] gap-6"
             data-gateway="{{ $viaAsaas ? 'asaas' : 'mercadopago' }}"
             data-endpoint="{{ PortalApi::rota('app.pagamento.asaas.criar') }}">

            <div class="min-w-0 grid">
            {{-- Etapa 1 — escolha do valor --}}
            <div data-etapa-painel="1" tabindex="-1" class="bg-white rounded border border-gray-300 overflow-hidden focus:outline-none" style="grid-area: 1 / 1">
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
                                      style="background-color: var(--saldo-badge-bg); color: var(--saldo-badge-text)">{{ $op['badge'] }}</span>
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

            @if($viaAsaas)
                {{-- Etapa 2 — forma de pagamento. A escolha é obrigatória (nada pré-marcado): o depósito
                     ia direto para o QR Pix sem perguntar, e quem queria cartão não achava onde. Lista
                     (um embaixo do outro); o painel estica até a altura do resumo (pedido do Felipe,
                     2026-10-16). --}}
                <div data-etapa-painel="2" tabindex="-1" class="flex flex-col bg-white rounded border border-gray-300 overflow-hidden focus:outline-none" style="grid-area: 1 / 1; visibility: hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                        <span class="text-base font-semibold text-gray-900">Como você quer pagar?</span>
                        <button type="button" data-voltar-valor class="text-sm font-semibold underline cursor-pointer" style="color: var(--ui-action)">Alterar valor</button>
                    </div>

                    {{-- Formas × cobrança gerada, empilhadas: a lista e o QR reservam o mesmo lugar. --}}
                    <div class="flex-1 grid">
                    <div id="saldo-formas" class="p-4 sm:p-6 space-y-3" style="grid-area: 1 / 1">
                        @foreach($formasPagamento as $forma => [$formaRotulo, $formaDica, $formaIcone, $formaPrazo])
                            <label data-forma-opcao
                                   class="flex items-center gap-4 rounded border px-4 py-4 cursor-pointer transition-colors"
                                   style="border-color: var(--ui-border)">
                                <input type="radio" name="saldo_forma" value="{{ $forma }}" class="sr-only">
                                <span data-marca class="shrink-0 w-5 h-5 rounded-full border-2 inline-flex items-center justify-center" style="border-color: var(--ui-border)">
                                    <svg data-check class="w-3 h-3 text-white" style="display:none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/>
                                    </svg>
                                </span>
                                <span class="shrink-0 inline-flex w-10 h-10 rounded items-center justify-center" style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text)">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $formaIcone }}"/>
                                    </svg>
                                </span>
                                <span class="flex-1 min-w-0">
                                    <span class="block text-base font-bold text-gray-900">{{ $formaRotulo }}</span>
                                    <span class="block text-sm text-gray-500 mt-0.5">{{ $formaDica }}</span>
                                    <span class="block text-sm font-semibold text-gray-700 mt-1">{{ $formaPrazo }}</span>
                                </span>
                            </label>
                        @endforeach

                        @if($pedirDocumento ?? false)
                            <div class="pt-2 space-y-1">
                                <label for="saldo-documento" class="block text-sm font-semibold text-gray-700">CPF ou CNPJ de quem paga</label>
                                <input id="saldo-documento" type="text" inputmode="numeric" autocomplete="off" maxlength="18"
                                       placeholder="000.000.000-00"
                                       class="w-full rounded border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-offset-0" style="--tw-ring-color: var(--ui-action)">
                                <p class="text-sm text-gray-500">Obrigatório para emitir a cobrança. Fica salvo no seu cadastro.</p>
                            </div>
                        @endif
                    </div>

                    <div id="saldo-resultado" class="p-4 sm:p-6 flex flex-col gap-4" style="grid-area: 1 / 1; visibility: hidden">
                    <div class="grid">
                    {{-- Pix gerado: QR na tela, acompanhamento pelo polling do status. --}}
                    <div id="saldo-pix" class="text-center" style="grid-area: 1 / 1; visibility: hidden">
                        <p class="text-sm font-semibold text-gray-700 mb-3">Escaneie o QR Code ou copie o código Pix</p>
                        <span class="w-48 h-48 max-w-full mx-auto mb-4 border border-gray-200 rounded block bg-white">
                            <img id="saldo-pix-qr" alt="QR Code Pix" decoding="async" width="192" height="192" class="w-full h-full">
                        </span>
                        <div class="flex items-center gap-2 max-w-sm mx-auto">
                            <input type="text" readonly id="saldo-pix-codigo" aria-label="Código Pix copia e cola"
                                   class="flex-1 min-w-0 px-3 py-2.5 border border-gray-300 rounded text-sm text-gray-500 bg-gray-50 font-mono truncate">
                            <button type="button" id="saldo-pix-copiar"
                                    class="px-3 py-2.5 bg-white border border-gray-300 hover:bg-gray-50 rounded text-sm font-semibold text-gray-700 transition-colors whitespace-nowrap cursor-pointer">Copiar</button>
                        </div>
                    </div>

                    {{-- Cartão: a cobrança CREDIT_CARD abre direto no formulário do cartão, na página do Asaas. --}}
                    <div id="saldo-cartao" class="text-center" style="grid-area: 1 / 1; visibility: hidden">
                        <p class="text-sm text-gray-700 mb-4">Cobrança criada. Pague com o cartão na página segura do Asaas.</p>
                        <a id="saldo-cartao-link" href="#" target="_blank" rel="noopener"
                           class="inline-flex items-center justify-center gap-2 px-4 py-3 text-sm font-semibold text-white rounded hover:opacity-90 transition-opacity"
                           style="background-color: {{ $corAcao }}">
                            Abrir a página do cartão
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                            </svg>
                        </a>
                    </div>

                    {{-- Boleto: linha digitável (o que se copia vai sem pontuação) e o PDF do Asaas. --}}
                    <div id="saldo-boleto" class="text-center" style="grid-area: 1 / 1; visibility: hidden">
                        <p class="text-sm font-semibold text-gray-700 mb-3">Pague pela linha digitável ou pelo PDF do boleto</p>
                        <div id="saldo-boleto-linha-bloco" class="flex items-center gap-2 max-w-lg mx-auto">
                            <input type="text" readonly id="saldo-boleto-linha" aria-label="Linha digitável do boleto"
                                   class="flex-1 min-w-0 px-3 py-2.5 border border-gray-300 rounded text-sm text-gray-500 bg-gray-50 font-mono truncate">
                            <button type="button" id="saldo-boleto-copiar"
                                    class="px-3 py-2.5 bg-white border border-gray-300 hover:bg-gray-50 rounded text-sm font-semibold text-gray-700 transition-colors whitespace-nowrap cursor-pointer">Copiar</button>
                        </div>
                        <a id="saldo-boleto-pdf" href="#" target="_blank" rel="noopener"
                           class="mt-4 inline-flex items-center justify-center gap-2 px-4 py-3 text-sm font-semibold text-white rounded hover:opacity-90 transition-opacity"
                           style="background-color: {{ $corAcao }}">
                            Abrir o boleto (PDF)
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                            </svg>
                        </a>
                    </div>

                    </div>
                    <div id="saldo-aguardando" class="p-3 rounded border border-gray-200 bg-gray-50 text-center" role="status" aria-live="polite">
                        <p id="saldo-aguardando-texto" class="text-sm text-gray-700">Aguardando a confirmação do pagamento. Esta tela avança sozinha quando o saldo for liberado.</p>
                        <button type="button" data-trocar-forma class="mt-2 text-sm font-semibold underline cursor-pointer" style="color: var(--ui-action)">Trocar a forma de pagamento</button>
                    </div>
                    </div>
                    </div>

                    <div class="px-4 sm:px-6">

                    <div id="saldo-pagamento-erro" class="hidden mb-4 p-3 rounded text-sm" role="alert"
                         style="background-color: var(--ui-tint-red-bg); color: var(--ui-tint-red-text)"></div>
                    </div>
                </div>

                {{-- Etapa 3 — comprovante, preenchido pelo status quando o webhook libera o saldo. --}}
                <div data-etapa-painel="3" tabindex="-1" class="bg-white rounded border border-gray-300 overflow-hidden focus:outline-none" style="grid-area: 1 / 1; visibility: hidden">
                    <div class="p-4 sm:p-6 text-center">
                        <span class="w-14 h-14 rounded-full inline-flex items-center justify-center mb-3" style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                            </svg>
                        </span>
                        <h2 class="text-base font-bold text-gray-900">Pagamento confirmado</h2>
                        <p class="text-sm text-gray-500 mt-1">O saldo já está disponível para usar.</p>
                    </div>
                    <dl class="border-t border-gray-200 px-4 sm:px-6 py-4 text-sm space-y-3" aria-live="polite">
                        @foreach(['valor' => 'Valor pago', 'forma' => 'Forma de pagamento', 'data' => 'Confirmado em', 'referencia' => 'Transação Asaas', 'adicionado' => 'Saldo adicionado', 'saldo' => 'Saldo atual'] as $campo => $rotulo)
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-600">{{ $rotulo }}</dt>
                                <dd id="saldo-recibo-{{ $campo }}" class="text-gray-900 font-semibold text-right break-words min-w-0">—</dd>
                            </div>
                        @endforeach
                    </dl>
                    <div class="border-t border-gray-200 px-4 sm:px-6 py-4 flex flex-col sm:flex-row gap-2">
                        <a id="saldo-concluir" href="{{ $saldoInicio }}" @unless($saldoNoPortal) data-link @endunless
                           class="flex-1 inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-white rounded hover:opacity-90 transition-opacity"
                           style="background-color: #047857">{{ $saldoNoPortal ? 'Ir para a visão geral' : 'Ir para o dashboard' }}</a>
                        <a href="{{ $saldoUrl }}" @unless($saldoNoPortal) data-link @endunless
                           class="flex-1 inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Fazer outra recarga</a>
                    </div>
                </div>
            @endif
            </div>

            {{-- Resumo do pedido — acompanha as três etapas; o botão muda de papel a cada uma. Ocupa a
                 altura toda da linha (`h-full`): na etapa 1 cresce até o card do valor, com totais e
                 botões presos embaixo (`mt-auto`), alinhados ao fim da lista de valores. --}}
            <div class="min-w-0">
            <div class="saldo-resumo h-full flex flex-col bg-white rounded border border-gray-300 overflow-hidden">
                <div class="saldo-resumo-cabecalho p-4 sm:p-6">
                    <span class="saldo-resumo-icone inline-flex w-10 h-10 rounded items-center justify-center" style="background-color: {{ $corAcao }}; color: var(--saldo-sobre-acao)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h4m-7 4h16a2 2 0 002-2V7a2 2 0 00-2-2H4a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                        </svg>
                    </span>
                    <h2 class="mt-4 text-base font-bold text-gray-900">Recarga de saldo</h2>
                    <p class="saldo-resumo-disponivel text-sm text-gray-500 mt-1">Saldo atual <span data-saldo-atual>@brl(($saldoAtual))</span><span class="saldo-resumo-legenda">Disponível para usar · pré-pago</span></p>
                </div>
                <div class="mt-auto border-t border-gray-200 px-4 sm:px-6 py-3 flex items-center justify-between gap-3">
                    <span class="text-sm font-semibold text-gray-600">Recarga selecionada</span>
                    <span id="saldo-resumo-valor" class="text-sm font-semibold text-gray-900">@brl(($opcoes[$indicePadrao]['preco'] ?? 0))</span>
                </div>
                @if($viaAsaas)
                    {{-- Sempre presente (com "A escolher" na etapa 1): o resumo não muda de altura. --}}
                    <div id="saldo-resumo-forma-linha" class="border-t border-gray-200 px-4 sm:px-6 py-3 flex items-center justify-between gap-3">
                        <span class="text-sm font-semibold text-gray-600">Forma de pagamento</span>
                        <span id="saldo-resumo-forma" class="text-sm font-semibold text-gray-500">A escolher</span>
                    </div>
                @endif
                <div class="border-t border-gray-200 px-4 sm:px-6 py-4 flex items-end justify-between gap-3">
                    <span class="text-sm font-semibold text-gray-600">Total a pagar</span>
                    <span id="saldo-resumo-total" class="text-xl font-bold text-gray-900">@brl(($opcoes[$indicePadrao]['preco'] ?? 0))</span>
                </div>
                <div class="px-4 sm:px-6 pb-5 space-y-2">
                    @if($viaAsaas)
                        <button type="button" id="saldo-avancar"
                                class="w-full inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-white rounded hover:opacity-90 transition-opacity cursor-pointer disabled:cursor-not-allowed"
                                style="background-color: {{ $corAcao }}">Avançar para o pagamento</button>
                    @else
                        <a id="saldo-avancar" href="{{ $opcoes[$indicePadrao]['href'] ?? $checkoutUrl }}" @unless($saldoNoPortal) data-link @endunless
                           class="w-full inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-white rounded hover:opacity-90 transition-opacity"
                           style="background-color: {{ $corAcao }}">Avançar para o pagamento</a>
                    @endif
                    <a href="#saldo-historico"
                       class="w-full inline-flex items-center justify-center px-4 py-3 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50">Ver extrato</a>
                    <p class="text-sm text-gray-500 text-center pt-1">Pagamento processado pelo {{ $viaAsaas ? 'Asaas' : 'Mercado Pago' }} · saldo liberado após a confirmação.</p>
                </div>
            </div>
            </div>
        </div>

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
                    Com o e-mail confirmado você pode responder o formulário e solicitar um trial do plano {{ \App\Support\TrialOferta::plano() }} de {{ config('trial.validade_dias') }} dias. O administrador libera manualmente, sem bônus de saldo.
                </p>
                @if($saldoNoPortal)
                    <a href="{{ \App\Support\Marca::url('/app/saldo') }}" target="_blank" rel="noopener" class="inline-flex mt-3 text-sm font-semibold underline">Confirmar e-mail na plataforma ↗</a>
                @else
                <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center gap-2 rounded px-3 py-2 text-sm font-semibold text-white cursor-pointer"
                            style="background-color: #b45309;">
                        Reenviar o e-mail de confirmação
                    </button>
                </form>
                @endif
            </div>
        @endif

        @if(($trialResumo['is_active'] ?? false) || ($trialResumo['is_expired'] ?? false))
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4 {{ ($trialResumo['is_active'] ?? false) ? 'border-l-blue-500' : 'border-l-amber-500' }}">
                <p class="text-sm font-semibold text-gray-600">Status do trial</p>
                @if($trialResumo['is_active'] ?? false)
                    <p class="mt-2 text-sm text-gray-700">
                        @if(auth()->user()->accountOwner()->trial_source === 'trial_empresarial_admin')
                            Trial do plano {{ \App\Support\TrialOferta::plano() }} aprovado até {{ optional($trialResumo['expires_at'])->format('d/m/Y H:i') }}. Sem bônus de saldo.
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

        <div class="saldo-indicadores bg-white rounded border border-gray-300 overflow-hidden">
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="p-4 sm:p-6">
                    <p class="text-sm font-semibold text-gray-600 mb-1">Saldo atual</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900" data-saldo-atual>@brl(($saldoAtual))</p>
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
                <a href="{{ PortalApi::rota('app.faixa-comercial') }}" @if($saldoNoPortal) target="_blank" rel="noopener" @else data-link @endif class="text-sm text-gray-600 hover:text-gray-900 hover:underline">Ver consumo por produto{{ $saldoNoPortal ? ' ↗' : '' }}</a>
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
            Saldo pago não expira; bônus concedidos anteriormente respeitam a validade registrada. Prefere mensalidade? <a href="{{ PortalApi::rota('app.planos') }}" @if($saldoNoPortal) target="_blank" rel="noopener" @else data-link @endif class="underline hover:text-gray-700">Ver planos{{ $saldoNoPortal ? ' ↗' : '' }}</a>.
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
// Recarga em três etapas na mesma tela (2026-10-16). Inline de propósito: o spa.js re-injeta script
// inline a cada navegação, então não depende do cache de 1h dos /js/*.js. Estilo de seleção aplicado
// por style inline (regra do DS para cor de destaque), nunca por classe Tailwind de cor.
//
// Etapa 1 escolhe o valor. Com o Asaas, "Avançar" abre a etapa 2 aqui (Pix com QR nesta tela, cartão
// na página do Asaas ou boleto com linha digitável e PDF) e o polling do status leva à etapa 3
// (comprovante) quando o webhook
// libera o saldo. Com o Mercado Pago, "Avançar" segue para o Brick em /app/checkout/custom.
// `?pagamento={id}` na URL retoma a cobrança depois de um F5, sem criar outra.
(function () {
    var COR_ACAO = @json($corAcao);
    var ESPACO_API = @json($saldoNoPortal);
    var CHECKOUT_URL = @json($checkoutUrl);
    var INICIO = @json($saldoInicio);
    var COR_FEITO = '#047857';
    var COR_SELECIONADO_FUNDO = 'var(--ui-tint-action-bg)';
    var COR_BORDA = 'var(--ui-border)';
    var MINIMO = {{ (int) $minimoDigitado }};
    var FORMAS = { pix: 'Pix', cartao: 'Cartão de crédito', boleto: 'Boleto' };
    var FALHOU = ['rejected', 'cancelled', 'refunded', 'charged_back', 'overdue'];

    function brl(valor) {
        return 'R$ ' + (Number(valor) || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Marca visual das linhas selecionáveis (valor e forma usam o mesmo desenho).
    function pintar(itens) {
        itens.forEach(function (item) {
            var marcado = item.querySelector('input[type=radio]').checked;
            var marca = item.querySelector('[data-marca]');
            var check = item.querySelector('[data-check]');
            item.dataset.selecionado = marcado ? 'true' : 'false';
            item.style.borderColor = marcado ? 'var(--ui-action)' : COR_BORDA;
            item.style.backgroundColor = marcado ? COR_SELECIONADO_FUNDO : 'var(--ui-surface)';
            if (marca) {
                marca.style.borderColor = marcado ? COR_ACAO : COR_BORDA;
                marca.style.backgroundColor = marcado ? COR_ACAO : 'var(--ui-surface)';
            }
            if (check) check.style.display = marcado ? 'block' : 'none';
        });
    }

    // Só caminho local autenticado; saldo/checkout/pagamento não são destino de conclusão.
    function destinoRetorno() {
        var r = new URL(window.location.href).searchParams.get('return_to');
        try {
            if (!r || !r.startsWith('/') || r.startsWith('//') || /[\\\x00-\x1f]/.test(r)) throw new Error();
            var d = new URL(r, window.location.origin);
            var permitido = ESPACO_API
                ? /^\/(?:catalogo(?:\/[a-z0-9-]+)?|tokens|chamadas|webhook|suporte)?$/.test(d.pathname)
                : (d.pathname === '/consultas' || d.pathname.startsWith('/app/')) && !/^\/app\/(saldo|checkout|pagamento)(\/|$)/.test(d.pathname);
            if (d.origin !== window.location.origin || !permitido) throw new Error();
            return d.pathname + d.search + d.hash;
        } catch (e) { return null; }
    }

    function initSaldoRecarga() {
        var fluxo = document.getElementById('saldo-fluxo');
        var raiz = document.getElementById('saldo-opcoes');
        if (!fluxo || !raiz || fluxo.__saldoInit) return;
        fluxo.__saldoInit = true;

        var VIA_ASAAS = fluxo.getAttribute('data-gateway') === 'asaas';
        var ENDPOINT = fluxo.getAttribute('data-endpoint');
        var csrfMeta = document.querySelector('meta[name="csrf-token"]');
        var CSRF = csrfMeta ? csrfMeta.getAttribute('content') : '';

        var itens = Array.prototype.slice.call(raiz.querySelectorAll('[data-opcao]'));
        var campoLivre = document.getElementById('saldo-valor-livre');
        var radioLivre = document.getElementById('saldo-opcao-livre');
        var elValor = document.getElementById('saldo-resumo-valor');
        var elTotal = document.getElementById('saldo-resumo-total');
        var elAviso = document.getElementById('saldo-aviso-minimo');
        var btn = document.getElementById('saldo-avancar');

        var estado = { etapa: 1, valor: 0, href: null, forma: null, tipo: null, statusUrl: null, timer: null, ativo: true, enviando: false };

        function $(id) { return document.getElementById(id); }
        function mostrar(id, sim) { var el = $(id); if (el) el.classList.toggle('hidden', !sim); }
        // Camadas empilhadas (etapas, formas × cobrança, Pix × cartão × boleto): some sem perder o
        // lugar. '' herda do pai — nunca 'visible', que furaria o pai oculto.
        function camada(el, sim) { if (el) el.style.visibility = sim ? '' : 'hidden'; }

        function selecionado() {
            for (var i = 0; i < itens.length; i++) {
                if (itens[i].querySelector('input[type=radio]').checked) return itens[i];
            }
            return null;
        }

        // ── Etapa 1: valor ────────────────────────────────────────────────────────────────────
        function atualizarValor() {
            var item = selecionado();
            var valor = 0;
            var href = null;
            var livre = !!(item && item.getAttribute('data-livre') === '1');

            if (item && livre) {
                valor = parseFloat(String(campoLivre.value || '').replace(',', '.')) || 0;
                if (valor >= MINIMO) href = CHECKOUT_URL + '?amount=' + Math.floor(valor);
            } else if (item) {
                valor = parseFloat(item.getAttribute('data-preco')) || 0;
                href = item.getAttribute('data-href');
            }

            estado.valor = href ? (livre ? Math.floor(valor) : valor) : 0;
            elValor.textContent = brl(valor);
            elTotal.textContent = brl(valor);

            var returnTo = new URL(window.location.href).searchParams.get('return_to');
            if (href && returnTo) {
                var checkoutUrl = new URL(href, window.location.origin);
                checkoutUrl.searchParams.set('return_to', returnTo);
                href = checkoutUrl.pathname + checkoutUrl.search;
            }
            estado.href = href;
            if (!VIA_ASAAS) btn.setAttribute('href', href || '#');
            if (elAviso) elAviso.classList.toggle('hidden', !livre || !!href);

            pintar(itens);
            atualizarBotao();
        }

        // ── Trilha e painéis ──────────────────────────────────────────────────────────────────
        function pintarTrilha() {
            document.querySelectorAll('#saldo-trilha [data-passo]').forEach(function (li) {
                var n = parseInt(li.getAttribute('data-passo'), 10);
                var feito = n < estado.etapa || estado.etapa === 3;
                var ativo = n === estado.etapa && !feito;
                var circulo = li.querySelector('[data-circulo]');
                circulo.style.backgroundColor = feito ? COR_FEITO : (ativo ? COR_ACAO : 'var(--ui-canvas)');
                circulo.style.borderColor = feito ? COR_FEITO : (ativo ? COR_ACAO : 'var(--ui-border)');
                circulo.style.color = feito ? '#fff' : (ativo ? 'var(--saldo-sobre-acao)' : 'var(--ui-text-soft)');
                li.querySelector('[data-numero]').style.display = feito ? 'none' : '';
                li.querySelector('[data-feito]').style.display = feito ? 'block' : 'none';
                li.querySelector('[data-rotulo]').style.color = feito || ativo ? 'var(--ui-text)' : 'var(--ui-text-soft)';
                if (n === estado.etapa) {
                    li.setAttribute('aria-current', 'step');
                    var celular = $('saldo-trilha-celular');
                    if (celular) {
                        celular.firstElementChild.textContent = li.querySelector('[data-rotulo]').textContent;
                        celular.lastChild.textContent = ' · ' + li.querySelector('[data-descricao]').textContent;
                    }
                } else {
                    li.removeAttribute('aria-current');
                }
            });
        }

        function irPara(etapa, focar) {
            estado.etapa = etapa;
            fluxo.querySelectorAll('[data-etapa-painel]').forEach(function (p) {
                camada(p, parseInt(p.getAttribute('data-etapa-painel'), 10) === etapa);
            });
            pintarTrilha();
            atualizarBotao();
            var painel = fluxo.querySelector('[data-etapa-painel="' + etapa + '"]');
            if (focar && painel) {
                painel.focus({ preventScroll: true });
                if (painel.getBoundingClientRect().top < 0) painel.scrollIntoView({ block: 'start', behavior: 'smooth' });
            }
        }

        // O botão do resumo muda de papel e NUNCA some (o resumo não muda de altura): avançar (1),
        // gerar a cobrança (2), "Aguardando o pagamento" na espera e "Pagamento confirmado" em 3.
        function atualizarBotao() {
            if (!VIA_ASAAS) {
                var ok = !!estado.href;
                btn.setAttribute('aria-disabled', ok ? 'false' : 'true');
                btn.style.opacity = ok ? '' : '0.45';
                btn.style.pointerEvents = ok ? '' : 'none';
                return;
            }
            var rotulo = 'Avançar para o pagamento';
            var pode = !!estado.href;
            btn.style.backgroundColor = estado.etapa === 3 ? COR_FEITO : COR_ACAO;
            btn.style.color = estado.etapa === 3 ? '#fff' : 'var(--saldo-sobre-acao)';
            if (estado.etapa === 3) {
                btn.textContent = 'Pagamento confirmado';
                btn.disabled = true;
                btn.style.opacity = '';
                return;
            }
            if (estado.etapa === 2 && estado.statusUrl) {
                btn.textContent = 'Aguardando o pagamento';
                btn.disabled = true;
                btn.style.opacity = '0.45';
                return;
            }
            if (estado.etapa === 2) {
                pode = !!estado.forma && !estado.enviando;
                rotulo = estado.enviando ? 'Gerando a cobrança...'
                    : estado.forma === 'pix' ? 'Gerar Pix de ' + brl(estado.valor)
                    : estado.forma === 'cartao' ? 'Pagar ' + brl(estado.valor) + ' com cartão'
                    : estado.forma === 'boleto' ? 'Gerar boleto de ' + brl(estado.valor)
                    : 'Escolha a forma de pagamento';
            }
            btn.textContent = rotulo;
            btn.disabled = !pode;
            btn.style.opacity = pode ? '' : '0.45';
        }

        raiz.addEventListener('change', atualizarValor);
        if (campoLivre) {
            var marcarLivre = function () {
                if (radioLivre && !radioLivre.checked) radioLivre.checked = true;
                atualizarValor();
            };
            campoLivre.addEventListener('input', marcarLivre);
            campoLivre.addEventListener('focus', marcarLivre);
        }

        atualizarValor();
        if (!VIA_ASAAS) return;

        // ── Etapa 2: forma de pagamento ───────────────────────────────────────────────────────
        var formas = $('saldo-formas');
        var itensForma = Array.prototype.slice.call(formas.querySelectorAll('[data-forma-opcao]'));

        function erro(msg) {
            var el = $('saldo-pagamento-erro');
            el.textContent = msg || '';
            el.classList.toggle('hidden', !msg);
        }

        function pintarForma(texto) {
            var el = $('saldo-resumo-forma');
            el.textContent = texto || 'A escolher';
            el.style.color = texto ? 'var(--ui-text)' : 'var(--ui-text-muted)';
        }

        function escolherForma() {
            var marcado = formas.querySelector('input[name=saldo_forma]:checked');
            estado.forma = marcado ? marcado.value : null;
            pintarForma(estado.forma ? FORMAS[estado.forma] : null);
            pintar(itensForma);
            erro('');
            atualizarBotao();
        }
        formas.addEventListener('change', escolherForma);

        // Volta à lista de formas (a cobrança anterior expira sozinha no Asaas no dia seguinte).
        function reabrirFormas() {
            pararPolling();
            estado.statusUrl = null;
            limparIdDaUrl();
            camada($('saldo-formas'), true);
            camada($('saldo-resultado'), false);
            atualizarBotao();
        }

        fluxo.querySelector('[data-voltar-valor]').addEventListener('click', function () {
            reabrirFormas();
            erro('');
            irPara(1, true);
        });
        fluxo.querySelector('[data-trocar-forma]').addEventListener('click', function () {
            reabrirFormas();
            erro('');
        });

        // Copia o `data-copiar` do campo quando houver (linha digitável vai sem pontuação).
        function ligarCopia(botaoId, campoId) {
            $(botaoId).addEventListener('click', function () {
                var campo = $(campoId);
                var botao = this;
                var texto = campo.getAttribute('data-copiar') || campo.value;
                campo.select();
                try { document.execCommand('copy'); } catch (e) {}
                if (navigator.clipboard) navigator.clipboard.writeText(texto).catch(function () {});
                botao.textContent = 'Copiado';
                setTimeout(function () { botao.textContent = 'Copiar'; }, 1500);
            });
        }
        ligarCopia('saldo-pix-copiar', 'saldo-pix-codigo');
        ligarCopia('saldo-boleto-copiar', 'saldo-boleto-linha');

        // 47 dígitos → AAAAA.AAAAA BBBBB.BBBBBB CCCCC.CCCCCC D EEEEEEEEEEEEEE
        function formatarLinha(d) {
            d = String(d || '').replace(/\D/g, '');
            if (d.length !== 47) return d;
            return d.slice(0, 5) + '.' + d.slice(5, 10) + ' ' + d.slice(10, 15) + '.' + d.slice(15, 21) + ' '
                + d.slice(21, 26) + '.' + d.slice(26, 32) + ' ' + d.slice(32, 33) + ' ' + d.slice(33);
        }

        function limparIdDaUrl() {
            var url = new URL(window.location.href);
            if (!url.searchParams.has('pagamento')) return;
            url.searchParams.delete('pagamento');
            window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
        }

        function pararPolling() { clearTimeout(estado.timer); estado.timer = null; }

        // ── Etapa 3: comprovante ──────────────────────────────────────────────────────────────
        function concluir(d) {
            var c = d.comprovante;
            var campos = { valor: brl(c.valor_pago), forma: c.forma, data: c.confirmado_em,
                referencia: c.referencia, adicionado: brl(c.saldo_adicionado), saldo: brl(c.saldo_atual) };
            Object.keys(campos).forEach(function (k) { $('saldo-recibo-' + k).textContent = campos[k] || '—'; });
            pararPolling();
            estado.statusUrl = null;
            document.querySelectorAll('[data-topbar-saldo], [data-sidebar-saldo], [data-saldo-atual]').forEach(function (el) { el.textContent = brl(c.saldo_atual); });
            var destino = destinoRetorno();
            var link = $('saldo-concluir');
            link.href = destino || INICIO;
            link.textContent = !destino ? (ESPACO_API ? 'Ir para a visão geral' : 'Ir para o dashboard')
                : (/^\/(app\/)?consultas?(\/|$)/.test(destino) ? 'Voltar à consulta' : 'Voltar e continuar');
            irPara(3, true);
        }

        function verificar() {
            if (!estado.ativo || !estado.statusUrl) return;
            fetch(estado.statusUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                .then(function (r) {
                    if ([401, 403, 404, 419].indexOf(r.status) !== -1) {
                        estado.statusUrl = null;
                        erro('Não foi possível acompanhar o pagamento. Recarregue a página para tentar de novo.');
                    }
                    if (!r.ok) throw new Error();
                    return r.json();
                }).then(function (d) {
                    if (!estado.ativo) return;
                    if (d.saldo_liberado && d.comprovante) { concluir(d); return; }
                    if (FALHOU.indexOf(d.status) !== -1) {
                        reabrirFormas();
                        erro('Pagamento não confirmado. Escolha a forma de pagamento e tente de novo.');
                    }
                }).catch(function () {}).finally(function () {
                    // Boleto compensa em dias: consulta mais espaçada que Pix e cartão.
                    var lento = estado.tipo === 'boleto';
                    if (estado.ativo && estado.statusUrl) estado.timer = setTimeout(verificar, document.hidden ? (lento ? 30000 : 10000) : (lento ? 10000 : 3000));
                });
        }

        // Mostra a cobrança criada (ou retomada) e começa a acompanhar o status.
        function mostrarCobranca(d) {
            if (d.saldo_liberado && d.comprovante) { concluir(d); return; }
            if (FALHOU.indexOf(d.status) !== -1) { reabrirFormas(); erro('Pagamento não confirmado. Tente de novo.'); return; }
            var pix = d.point_of_interaction && d.point_of_interaction.transaction_data;
            var temPix = !!(pix && (pix.qr_code || pix.qr_code_base64));
            var boleto = d.boleto && (d.boleto.linha_digitavel || d.boleto.pdf_url) ? d.boleto : null;
            var tipo = boleto ? 'boleto' : (temPix ? 'pix' : (d.invoice_url ? 'cartao' : null));
            if (!tipo) { erro('Não foi possível abrir o pagamento. Tente de novo.'); return; }
            estado.tipo = tipo;

            estado.statusUrl = d.status_url;
            if (d.id) {
                var url = new URL(window.location.href);
                url.searchParams.set('pagamento', d.id);
                window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
            }
            camada($('saldo-formas'), false);
            camada($('saldo-resultado'), true);
            pintarForma(FORMAS[tipo]);
            camada($('saldo-pix'), tipo === 'pix');
            camada($('saldo-cartao'), tipo === 'cartao');
            camada($('saldo-boleto'), tipo === 'boleto');
            if (tipo === 'pix') {
                if (pix.qr_code_base64) $('saldo-pix-qr').src = 'data:image/png;base64,' + pix.qr_code_base64;
                $('saldo-pix-codigo').value = pix.qr_code || '';
            } else if (tipo === 'cartao') {
                $('saldo-cartao-link').href = d.invoice_url;
            } else {
                var linha = $('saldo-boleto-linha');
                linha.value = formatarLinha(boleto.linha_digitavel);
                linha.setAttribute('data-copiar', String(boleto.linha_digitavel || '').replace(/\D/g, ''));
                $('saldo-boleto-linha-bloco').style.display = boleto.linha_digitavel ? '' : 'none';
                var pdf = $('saldo-boleto-pdf');
                pdf.href = boleto.pdf_url || d.invoice_url || '#';
                pdf.style.display = boleto.pdf_url || d.invoice_url ? '' : 'none';
            }
            $('saldo-aguardando-texto').textContent = tipo === 'boleto'
                ? 'O banco confirma o boleto em até 3 dias úteis. Pode fechar esta tela: o saldo entra sozinho e o recibo chega por e-mail.'
                : 'Aguardando a confirmação do pagamento. Esta tela avança sozinha quando o saldo for liberado.';
            erro('');
            atualizarBotao();
            pararPolling();
            estado.timer = setTimeout(verificar, 3000);
        }

        function gerarCobranca() {
            if (estado.enviando || !estado.forma) return;
            var corpo = { amount: estado.valor, forma: estado.forma };
            var doc = $('saldo-documento');
            if (doc) {
                if (!doc.value.trim()) { erro('Informe o CPF ou CNPJ de quem paga.'); doc.focus(); return; }
                corpo.documento = doc.value.trim();
            }
            erro('');
            estado.enviando = true;
            atualizarBotao();
            fetch(ENDPOINT, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(corpo),
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; });
            }).then(function (res) {
                estado.enviando = false;
                if (!res.ok) {
                    var msg = res.d && (res.d.error || res.d.message);
                    erro(msg || 'Não foi possível gerar a cobrança.');
                    atualizarBotao();
                    return;
                }
                mostrarCobranca(res.d);
                // No celular o botão fica no resumo, abaixo do painel: sobe até o QR/boleto/link.
                var painel = fluxo.querySelector('[data-etapa-painel="2"]');
                if (painel && painel.getBoundingClientRect().top < 0) painel.scrollIntoView({ block: 'start', behavior: 'smooth' });
            }).catch(function () {
                estado.enviando = false;
                erro('Falha de conexão. Tente de novo.');
                atualizarBotao();
            });
        }

        btn.addEventListener('click', function () {
            if (estado.etapa === 1) {
                if (!estado.href) return;
                irPara(2, true);
                return;
            }
            if (estado.etapa === 2) gerarCobranca();
        });

        // Retomada depois de F5: a cobrança da URL volta para a etapa 2 (ou 3, se já foi creditada).
        var pendente = new URL(window.location.href).searchParams.get('pagamento');
        if (pendente && /^\d+$/.test(pendente)) {
            fetch(ENDPOINT + '/' + pendente + '/status', { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
                .then(function (d) {
                    if (!estado.ativo) return;
                    estado.valor = Number(d.valor) || estado.valor;
                    elValor.textContent = brl(estado.valor);
                    elTotal.textContent = brl(estado.valor);
                    irPara(2, false);
                    mostrarCobranca(d);
                })
                .catch(function () { limparIdDaUrl(); });
        }

        // Cleanup SPA — contrato de OBJETO (o spa.js itera Object.values e reseta {}).
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.saldoRecarga = function () {
            estado.ativo = false;
            pararPolling();
        };
    }

    if (document.readyState !== 'loading') {
        initSaldoRecarga();
    } else {
        document.addEventListener('DOMContentLoaded', initSaldoRecarga);
    }
})();
</script>

<script src="https://sdk.mercadopago.com/js/v2"></script>
<script>
    window.__MP_PUBLIC_KEY = @json($mpPublicKey);
    window.__RECARGA_URL = @json(PortalApi::rota('app.recarga.criar'));
    window.__RECARGA_SALDO_URL = @json(PortalApi::rota('app.recarga.criar-saldo'), JSON_UNESCAPED_SLASHES);
    window.__RECARGA_CANCELAR_URL = @json(PortalApi::rota('app.recarga.cancelar'));
    window.__RECARGA_CARTAO_URL = @json(PortalApi::rota('app.recarga.cartao.trocar'), JSON_UNESCAPED_SLASHES);
    window.__RECARGA_VALORES_URL = @json(PortalApi::rota('app.recarga.valores'), JSON_UNESCAPED_SLASHES);
    window.__RECARGA_ASAAS = @json(\App\Support\Pagamentos\GatewayRecebimento::recargaAsaas());
    window.__CSRF = @json(csrf_token());
</script>
<script src="{{ asset('js/recarga.js') }}?v={{ filemtime(public_path('js/recarga.js')) }}"></script>

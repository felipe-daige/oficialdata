@php
    $checkoutNoPortal = request()->routeIs('portal.api.*');
    $isCustomCheckout = (bool) ($pacote['is_custom'] ?? false);
    $publicKey = config('services.mercadopago.public_key');
    // Asaas (2026-10-15): o mesmo checkout, com QR Pix na tela e a página do Asaas para boleto e
    // cartão no lugar do Brick do Mercado Pago. Quem escolhe é `GatewayRecebimento`.
    $viaAsaas = (bool) ($viaAsaas ?? false);
    $gatewayNome = $viaAsaas ? 'Asaas' : 'Mercado Pago';
@endphp

{{-- Checkout — Mercado Pago Checkout Bricks ou Asaas (coluna única, minimalista) --}}
<div class="min-h-screen bg-gray-100" id="checkout-container"
     data-gateway="{{ $viaAsaas ? 'asaas' : 'mercadopago' }}"
     data-mp-public-key="{{ $viaAsaas ? '' : $publicKey }}"
     @unless($viaAsaas) data-mp-sdk-url="https://sdk.mercadopago.com/js/v2" @endunless
     data-mp-endpoint="{{ \App\Support\Api\PortalApi::rota($viaAsaas ? 'app.pagamento.asaas.criar' : 'app.pagamento.mercadopago.criar') }}"
     data-mp-pacote="{{ $pacote['slug'] }}"
     data-mp-amount="{{ number_format($pacote['preco'], 2, '.', '') }}"
     data-mp-saldo="{{ number_format((float) $pacote['preco'], 2, '.', '') }}">
    <div class="max-w-lg mx-auto px-3 sm:px-6 py-5 sm:py-10">

        <style>
            @keyframes ck-fade-in { from { opacity: 0; transform: translateY(20px); } }
            @keyframes ck-spin { to { transform: rotate(360deg); } }
            .ck-spinner { animation: ck-spin 0.8s linear infinite; }
            @keyframes ck-scale-in { from { opacity: 0; transform: scale(0.5); } to { opacity: 1; transform: scale(1); } }
            .ck-scale-in { animation: ck-scale-in 0.4s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
        </style>

        {{-- Voltar --}}
        <a href="{{ \App\Support\Api\PortalApi::rota('app.saldo') }}" @unless($checkoutNoPortal) data-link @endunless class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-900 hover:underline mb-5 sm:mb-6 py-1 -my-1 transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Voltar
        </a>

        <div class="bg-white rounded-lg border border-gray-200 px-4 sm:px-7 py-5 sm:py-8">

            {{-- Header enxuto --}}
            <h1 class="text-lg font-bold text-gray-900">Finalizar compra</h1>
            <div class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-0.5 text-sm text-gray-500">
                <span>{{ $pacote['nome'] }}</span>
                <span class="text-gray-300">·</span>
                <span class="font-semibold text-gray-900 font-mono">@brl($pacote['preco'])</span>
            </div>

            <div class="border-t border-gray-100 my-6"></div>

            {{-- Formulário de pagamento --}}
            @if(! $viaAsaas && empty($publicKey))
                {{-- Gateway não configurado — fallback honesto, sem simulação --}}
                <div class="p-4 rounded border border-gray-300 border-l-4 border-l-amber-500 bg-amber-50">
                    <p class="text-sm text-gray-800 font-semibold mb-1">Pagamento on-line indisponível</p>
                    <p class="text-sm text-gray-600">O gateway de pagamento ainda não está configurado nesta conta. Tente novamente em instantes.</p>
                </div>
            @else
                @if($viaAsaas)
                    {{-- Asaas: uma cobrança só. O QR Pix aparece aqui; boleto e cartão, na página do Asaas. --}}
                    <div id="ck-asaas-form" class="hidden space-y-4">
                        <p class="text-sm text-gray-700">Pague com <strong>Pix</strong> nesta tela, ou com <strong>boleto ou cartão</strong> na página do Asaas.</p>
                        @if($pedirDocumento ?? false)
                            <div class="space-y-1">
                                <label for="ck-asaas-documento" class="block text-sm font-medium text-gray-700">CPF ou CNPJ de quem paga</label>
                                <input id="ck-asaas-documento" type="text" inputmode="numeric" autocomplete="off" maxlength="18"
                                       placeholder="000.000.000-00"
                                       class="w-full rounded border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-offset-0" style="--tw-ring-color: var(--ui-action)">
                                <p class="text-sm text-gray-500">Obrigatório para emitir a cobrança. Fica salvo no seu cadastro.</p>
                            </div>
                        @endif
                        <button type="button" id="ck-asaas-gerar"
                                class="w-full inline-flex items-center justify-center rounded text-sm px-4 text-white font-semibold transition-opacity hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed"
                                style="background-color: #1e4679; min-height: 2.75rem">Gerar cobrança</button>
                    </div>
                @endif

                {{-- Estado de carregamento do Brick --}}
                <div id="ck-brick-loading" class="py-10 text-center">
                    <svg class="w-6 h-6 ck-spinner text-gray-400 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10" stroke-width="2" stroke-dasharray="31.4 31.4" stroke-linecap="round"/>
                    </svg>
                    <span class="text-sm text-gray-500">Carregando pagamento seguro…</span>
                </div>

                {{-- Container do Payment Brick (cartão + Pix renderizados pelo MP) --}}
                <div id="paymentBrick_container"></div>

                {{-- Resultado Pix --}}
                <div id="ck-pix-result" class="hidden text-center py-6">
                    <p class="text-sm text-gray-700 mb-3 font-semibold">Escaneie o QR Code para pagar via Pix</p>
                    <span class="motion-midia w-48 h-48 max-w-full mx-auto mb-4 border border-gray-200 rounded block">
                        <img id="ck-pix-qr" alt="QR Code Pix" decoding="async" width="192" height="192" class="w-full h-full">
                    </span>
                    <div class="flex items-center gap-2 max-w-sm mx-auto">
                        <input type="text" readonly id="ck-pix-code"
                               class="flex-1 min-w-0 px-3 py-2.5 border border-gray-300 rounded text-sm text-gray-500 bg-gray-50 font-mono truncate">
                        <div class="relative">
                            <button type="button" onclick="window._ckCopyPix && window._ckCopyPix()"
                                    class="px-3 py-2.5 bg-white border border-gray-300 hover:bg-gray-50 rounded text-sm font-medium text-gray-700 transition-colors whitespace-nowrap">
                                Copiar
                            </button>
                            <span id="ck-pix-copied"
                                  class="pointer-events-none absolute -top-8 left-1/2 whitespace-nowrap px-2 py-1 rounded text-sm font-medium text-white opacity-0 transition-opacity duration-150"
                                  style="background-color: #111827; transform: translateX(-50%);">Copiado!</span>
                        </div>
                    </div>
                    <p class="text-sm text-gray-500 mt-3">Após pagar, aguarde nesta tela: o comprovante aparecerá quando o saldo for liberado.</p>
                    @if($viaAsaas)
                        <p class="text-sm text-gray-600 mt-3">Prefere boleto ou cartão?
                            <a id="ck-asaas-pagina" href="#" target="_blank" rel="noopener" class="font-semibold underline" style="color: var(--ui-action)">Abrir a página de pagamento</a>
                        </p>
                    @endif
                </div>

                <div id="ck-payment-waiting" class="hidden mt-4 p-3 rounded border border-gray-200 bg-gray-50" role="status">
                    <p class="text-sm text-gray-700">Aguardando a confirmação e a liberação do saldo. Esta tela será atualizada automaticamente.</p>
                </div>

                {{-- Erro --}}
                <div id="ck-error" class="hidden mt-4 p-3 rounded border border-gray-300 border-l-4 border-l-red-500 bg-red-50">
                    <p class="text-sm text-gray-800" id="ck-error-msg">Não foi possível processar o pagamento.</p>
                </div>
            @endif

            <div class="border-t border-gray-100 mt-6 pt-4">
                <div class="flex items-center gap-2 text-sm text-gray-500">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    <span>Pagamento processado pelo {{ $gatewayNome }} · saldo liberado após a confirmação</span>
                </div>
            </div>

        </div>

        {{-- Sucesso Overlay (hidden) --}}
        <div id="ck-success-overlay" role="dialog" aria-modal="true" aria-labelledby="ck-comprovante-titulo" tabindex="-1"
             class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
            <div class="bg-white mc-caixa mc-caixa--centro max-w-sm w-full ck-scale-in">
                <x-modal-cabecalho titulo="Pagamento confirmado" :alca="false" />
                <div class="p-6 sm:p-8 text-center">
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4" style="background-color: var(--ui-tint-green-bg)">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="color: var(--ui-tint-green-text)">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                    </svg>
                </div>
                <h2 id="ck-comprovante-titulo" class="text-base font-semibold text-gray-900 mb-1">Comprovante de pagamento</h2>
                <p class="text-sm text-gray-600 mb-4">Pagamento confirmado e saldo disponível para usar.</p>
                <dl class="text-sm text-left space-y-3 mb-6" aria-live="polite">
                    @foreach(['valor' => 'Valor pago', 'forma' => 'Forma de pagamento', 'data' => 'Confirmado em', 'referencia' => 'Transação '.$gatewayNome, 'adicionado' => 'Saldo adicionado', 'saldo' => 'Saldo atual'] as $campo => $rotulo)
                        <div class="flex justify-between gap-3">
                            <dt class="text-gray-600">{{ $rotulo }}</dt>
                            <dd id="ck-recibo-{{ $campo }}" class="text-gray-900 font-medium text-right break-words min-w-0">—</dd>
                        </div>
                    @endforeach
                </dl>
                <a id="ck-avancar" href="{{ $checkoutNoPortal ? '/' : '/app/dashboard' }}" @unless($checkoutNoPortal) data-link @endunless
                   class="inline-flex items-center justify-center w-full py-2.5 text-white rounded text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
                   style="background-color: #047857"
                   onmouseover="this.style.backgroundColor = '#065f46'"
                   onmouseout="this.style.backgroundColor='#047857'">
                    Ir para o dashboard
                </a>
                </div>
            </div>
        </div>

    </div>
</div>

<script>
window.initCheckout = function() {
    var root = document.getElementById('checkout-container');
    if (!root) return;

    // Guard de mount por nó de DOM: o spa.js re-injeta o script inline E ainda chama
    // window.initCheckout() (nome derivado da URL /app/checkout/...), então initCheckout
    // roda 2× por navegação. Como o app.innerHTML troca o nó a cada navegação, a flag é
    // fresca por visita; a 2ª chamada na mesma visita vira no-op → 1 único Brick.
    if (root.__ckInit) return;
    root.__ckInit = true;

    var GATEWAY = root.getAttribute('data-gateway');
    var PUBLIC_KEY = root.getAttribute('data-mp-public-key');
    var ENDPOINT = root.getAttribute('data-mp-endpoint');
    var ESPACO_API = @json($checkoutNoPortal);
    var INICIO = ESPACO_API ? '/' : '/app/dashboard';
    var returnTo = new URL(window.location.href).searchParams.get('return_to');
    try {
        // Somente caminho local autenticado. Recarga/checkout não são destinos de conclusão.
        if (!returnTo || !returnTo.startsWith('/') || returnTo.startsWith('//') || /[\\\x00-\x1f]/.test(returnTo)) throw new Error();
        var destination = new URL(returnTo, window.location.origin);
        var permitido = ESPACO_API
            ? /^\/(?:catalogo(?:\/[a-z0-9-]+)?|tokens|chamadas|webhook|suporte)?$/.test(destination.pathname)
            : (destination.pathname === '/consultas' || destination.pathname.startsWith('/app/')) && !/^\/app\/(saldo|checkout|pagamento)(\/|$)/.test(destination.pathname);
        if (destination.origin !== window.location.origin || !permitido) throw new Error();
        returnTo = destination.pathname + destination.search + destination.hash;
    } catch (e) { returnTo = INICIO; }
    var active = true;
    var pollTimer = null;
    var statusUrl = null;
    var successLink = root.querySelector('#ck-avancar');
    successLink.href = returnTo;
    successLink.textContent = returnTo.indexOf('/consultas') === 0 || returnTo.indexOf('/app/consultas') === 0 || returnTo.indexOf('/app/consulta/') === 0
        ? 'Voltar à consulta' : (returnTo === INICIO ? (ESPACO_API ? 'Ir para a visão geral' : 'Ir para o dashboard') : 'Voltar e continuar');
    var PACOTE = root.getAttribute('data-mp-pacote');
    var AMOUNT = parseFloat(root.getAttribute('data-mp-amount'));
    if (GATEWAY !== 'asaas' && !PUBLIC_KEY) return; // gateway não configurado — view já mostra o fallback

    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var CSRF = csrfMeta ? csrfMeta.getAttribute('content') : '';

    function show(id) { var el = root.querySelector('#' + id); if (el) el.classList.remove('hidden'); }
    function hide(id) { var el = root.querySelector('#' + id); if (el) el.classList.add('hidden'); }

    function showError(msg) {
        if (!active) return;
        var el = root.querySelector('#ck-error-msg');
        if (el && msg) el.textContent = msg;
        hide('ck-payment-waiting');
        show('ck-error');
    }

    window._ckCopyPix = function() {
        var code = document.getElementById('ck-pix-code');
        if (!code) return;
        code.select();
        try { document.execCommand('copy'); } catch (e) {}
        if (navigator.clipboard) { navigator.clipboard.writeText(code.value).catch(function(){}); }

        // Feedback visual: tooltip "Copiado!" some sozinho.
        var tip = document.getElementById('ck-pix-copied');
        if (tip) {
            tip.classList.remove('opacity-0');
            tip.classList.add('opacity-100');
            if (window._ckCopiedTimer) clearTimeout(window._ckCopiedTimer);
            window._ckCopiedTimer = setTimeout(function () {
                tip.classList.add('opacity-0');
                tip.classList.remove('opacity-100');
            }, 1500);
        }
    };

    var successOverlay = root.querySelector('#ck-success-overlay');
    successOverlay.addEventListener('keydown', function (e) {
        if (e.key === 'Tab') { e.preventDefault(); successLink.focus(); }
    });

    function brl(value) {
        return Number(value || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

    function clearPending(removeId) {
        statusUrl = null;
        clearTimeout(pollTimer);
        if (removeId === false) return;
        var url = new URL(window.location.href);
        url.searchParams.delete('pagamento');
        window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
    }

    function finish(d) {
        if (!active || !d.comprovante) return;
        var c = d.comprovante;
        var campos = { valor: brl(c.valor_pago), forma: c.forma, data: c.confirmado_em,
            referencia: c.referencia, adicionado: brl(c.saldo_adicionado), saldo: brl(c.saldo_atual) };
        Object.keys(campos).forEach(function (campo) {
            root.querySelector('#ck-recibo-' + campo).textContent = campos[campo] || '—';
        });
        clearPending(false);
        document.querySelectorAll('[data-topbar-saldo], [data-sidebar-saldo]').forEach(function (el) { el.textContent = brl(c.saldo_atual); });
        hide('ck-pix-result');
        hide('ck-error');
        hide('ck-payment-waiting');
        hide('ck-brick-loading');
        hide('paymentBrick_container');
        show('ck-success-overlay');
        root.querySelector('#ck-success-overlay').focus();
    }

    function checkPayment() {
        if (!active || !statusUrl) return;
        fetch(statusUrl, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) {
                if ([401, 403, 404, 419].indexOf(r.status) !== -1) {
                    statusUrl = null;
                    showError('Não foi possível acompanhar o pagamento. Recarregue a página para tentar novamente.');
                }
                if (!r.ok) throw new Error();
                return r.json();
            }).then(function (d) {
                if (!active) return;
                if (d.saldo_liberado) { finish(d); return; }
                if (['rejected', 'cancelled', 'refunded', 'charged_back', 'overdue'].indexOf(d.status) !== -1) {
                    clearPending();
                    hide('ck-pix-result');
                    show('paymentBrick_container');
                    showError('Pagamento não confirmado. Tente outro meio de pagamento.');
                    boot();
                }
            }).catch(function () {}).finally(function () {
                if (active && statusUrl) pollTimer = setTimeout(checkPayment, document.hidden ? 10000 : 3000);
            });
    }

    function handleResult(d) {
        if (!active) return;
        if (d.saldo_liberado) { finish(d); return; }
        if (['approved', 'pending', 'in_process', 'authorized'].indexOf(d.status) !== -1 && d.id) {
            statusUrl = d.status_url;
            var url = new URL(window.location.href);
            url.searchParams.set('pagamento', d.id);
            window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
            clearTimeout(pollTimer);
            pollTimer = setTimeout(checkPayment, 3000);
        }
        var pagina = root.querySelector('#ck-asaas-pagina');
        if (pagina && d.invoice_url) pagina.href = d.invoice_url;
        hide('ck-asaas-form');
        var poi = d.point_of_interaction;
        var pix = poi && poi.transaction_data;
        if (pix && (pix.qr_code || pix.qr_code_base64)) {
            hide('ck-brick-loading');
            hide('paymentBrick_container');
            if (pix.qr_code_base64) document.getElementById('ck-pix-qr').src = 'data:image/png;base64,' + pix.qr_code_base64;
            if (pix.qr_code) document.getElementById('ck-pix-code').value = pix.qr_code;
            show('ck-pix-result');
            return;
        }
        if (['approved', 'in_process', 'pending', 'authorized'].indexOf(d.status) !== -1) {
            hide('ck-brick-loading');
            hide('paymentBrick_container');
            hide('ck-error');
            show('ck-payment-waiting');
            return;
        }
        showError('Pagamento não aprovado. Tente outro meio de pagamento.');
        boot();
    }

    // Asaas: sem Brick. O botão cria a cobrança e a resposta segue o mesmo `handleResult` (QR + polling).
    function bootAsaas() {
        hide('ck-brick-loading');
        hide('ck-pix-result');
        show('ck-asaas-form');
        var gerar = root.querySelector('#ck-asaas-gerar');
        if (!gerar || gerar.__ligado) return;
        gerar.__ligado = true;
        gerar.addEventListener('click', function () {
            var doc = root.querySelector('#ck-asaas-documento');
            var corpo = { amount: AMOUNT };
            if (doc) {
                if (!doc.value.trim()) { showError('Informe o CPF ou CNPJ de quem paga.'); doc.focus(); return; }
                corpo.documento = doc.value.trim();
            }
            hide('ck-error');
            gerar.disabled = true;
            gerar.textContent = 'Gerando cobrança...';
            fetch(ENDPOINT, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(corpo),
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) { return { ok: r.ok, d: d }; });
            }).then(function (res) {
                gerar.disabled = false;
                gerar.textContent = 'Gerar cobrança';
                if (!res.ok) { showError((res.d && (res.d.error || res.d.message)) || 'Não foi possível gerar a cobrança.'); return; }
                handleResult(res.d);
            }).catch(function () {
                gerar.disabled = false;
                gerar.textContent = 'Gerar cobrança';
                showError('Falha de conexão. Tente novamente.');
            });
        });
    }

    function boot() {
        if (!active) return;
        if (GATEWAY === 'asaas') { bootAsaas(); return; }
        if (!window.MercadoPago) { showError('Falha ao carregar o pagamento seguro.'); return; }

        // Idempotência (defense-in-depth): mesmo que boot seja chamado mais de uma vez
        // (listeners de load acumulados), monta um único Brick por nó.
        if (root.__ckBooted) return;
        root.__ckBooted = true;

        // Desmonta brick anterior (re-navegação SPA) e limpa o container antes de recriar.
        if (window._ckBrickController && window._ckBrickController.unmount) {
            try { window._ckBrickController.unmount(); } catch (e) {}
            window._ckBrickController = null;
        }
        var container = document.getElementById('paymentBrick_container');
        if (container) container.innerHTML = '';

        var mp = new window.MercadoPago(PUBLIC_KEY, { locale: 'pt-BR' });
        var bricks = mp.bricks();

        bricks.create('payment', 'paymentBrick_container', {
            initialization: { amount: AMOUNT },
            customization: {
                paymentMethods: {
                    creditCard: 'all',
                    debitCard: 'all',
                    bankTransfer: 'all', // Pix
                    maxInstallments: 1,
                },
            },
            callbacks: {
                onReady: function () { hide('ck-brick-loading'); },
                onSubmit: function (params) {
                    var formData = (params && params.formData) ? params.formData : params;
                    hide('ck-error');
                    return new Promise(function (resolve, reject) {
                        fetch(ENDPOINT, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': CSRF,
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: JSON.stringify({ pacote: PACOTE, amount: AMOUNT, payment_data: formData }),
                        }).then(function (r) {
                            return r.json().then(function (d) { return { ok: r.ok, d: d }; });
                        }).then(function (res) {
                            if (!res.ok) { showError((res.d && res.d.error) || 'Não foi possível processar o pagamento.'); reject(); return; }
                            handleResult(res.d);
                            resolve();
                        }).catch(function () { showError('Falha de conexão. Tente novamente.'); reject(); });
                    });
                },
                onError: function (error) {
                    console.error('Brick error:', error);
                    showError('Erro no formulário de pagamento.');
                },
            },
        }).then(function (controller) {
            window._ckBrickController = controller;
        }).catch(function (e) {
            console.error('Falha ao montar o Brick:', e);
            root.__ckBooted = false; // permite re-tentar numa próxima visita
            hide('ck-brick-loading');
            showError('Não foi possível carregar o pagamento.');
        });
    }

    // Carrega o SDK do Mercado Pago dinamicamente (scripts inline do SPA rodam antes
    // de externos — então não confiamos numa <script src> na view).
    var pendingId = new URL(window.location.href).searchParams.get('pagamento');
    function resumeOrBoot() {
        if (!active) return;
        if (!pendingId || !/^\d+$/.test(pendingId)) { boot(); return; }
        fetch(ENDPOINT + '/' + pendingId + '/status', { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(handleResult)
            .catch(function () {
                if (!active) return;
                hide('ck-brick-loading');
                showError('Não foi possível recuperar o pagamento. Recarregue a página para tentar novamente.');
            });
    }
    if (GATEWAY === 'asaas' || window.MercadoPago) {
        resumeOrBoot();
    } else {
        var existing = document.querySelector('script[data-mp-sdk]');
        if (existing) {
            existing.addEventListener('load', resumeOrBoot);
        } else {
            var s = document.createElement('script');
            s.src = root.getAttribute('data-mp-sdk-url');
            s.setAttribute('data-mp-sdk', '1');
            s.onload = resumeOrBoot;
            s.onerror = function () { hide('ck-brick-loading'); showError('Falha ao carregar o pagamento seguro.'); };
            document.head.appendChild(s);
        }
    }

    // Cleanup SPA — contrato de OBJETO (o spa.js itera Object.values e reseta {}).
    // Usar array aqui quebrava ({}.push lança) e o unmount nunca registrava → bricks empilhados.
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.checkout = function () {
        active = false;
        clearTimeout(pollTimer);
        if (window._ckBrickController && window._ckBrickController.unmount) {
            try { window._ckBrickController.unmount(); } catch (e) {}
        }
        window._ckBrickController = null;
        window._ckCopyPix = null;
        if (window._ckCopiedTimer) { clearTimeout(window._ckCopiedTimer); window._ckCopiedTimer = null; }
        if (root) { root.__ckInit = false; root.__ckBooted = false; }
    };
};

if (document.readyState !== 'loading') {
    window.initCheckout();
} else {
    document.addEventListener('DOMContentLoaded', window.initCheckout);
}
</script>

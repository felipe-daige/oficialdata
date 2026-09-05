window.initRecarga = function () {
    var root = document.getElementById('recarga-modal');
    if (!root) return;
    if (root.__init) return;
    root.__init = true;

    var mp = (window.MercadoPago && window.__MP_PUBLIC_KEY)
        ? new MercadoPago(window.__MP_PUBLIC_KEY, { locale: 'pt-BR' })
        : null;
    var bricks = mp ? mp.bricks() : null;
    var controller = null;

    function mostrarErro(msg) {
        var el = document.getElementById('recarga-erro');
        if (!el) return;
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    function fechar() {
        window.modalPainel('recarga-modal', false);
        if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} controller = null; }
    }

    // Recarga é depósito livre (pacote fixo morreu em 2026-08-19): o campo manda o valor
    // em R$ e o backend valida contra o mínimo do catálogo antes de cobrar.
    function valorRecarga() {
        var campo = document.getElementById('recarga-valor');
        if (!campo) return null;
        var valor = parseFloat(String(campo.value || '').replace(',', '.')) || 0;
        if (valor <= 0) return null;
        return { valor: valor };
    }

    function abrir() {
        if (!bricks) { mostrarErro('Pagamento indisponível no momento.'); return; }
        var pac = valorRecarga();
        if (!pac) { mostrarErro('Informe o valor da recarga.'); return; }

        window.modalPainel('recarga-modal', true);
        document.getElementById('recarga-erro').classList.add('hidden');
        document.getElementById('recarga-brick').innerHTML = '';
        if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} }

        bricks.create('cardPayment', 'recarga-brick', {
            initialization: { amount: pac.valor },
            callbacks: {
                onReady: function () {},
                onError: function () { mostrarErro('Erro ao carregar o cartão.'); },
                onSubmit: function (formData) { return enviar(pac.valor, formData.token); },
            },
        }).then(function (c) { controller = c; });
    }

    function enviar(valor, token) {
        return fetch(window.__RECARGA_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ valor: valor, token: token }),
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) { mostrarErro(res.j.error || 'Falha ao ativar a recarga.'); return; }
                window.location.reload();
            }).catch(function () { mostrarErro('Falha de rede.'); });
    }

    var ativarBtn = document.getElementById('recarga-ativar');
    if (ativarBtn) ativarBtn.addEventListener('click', abrir);

    var fecharBtn = document.getElementById('recarga-fechar');
    if (fecharBtn) fecharBtn.addEventListener('click', fechar);

    var cancelarBtn = document.getElementById('recarga-cancelar');
    if (cancelarBtn) {
        cancelarBtn.addEventListener('click', function () {
            if (!confirm('Cancelar a recarga automática? Você pode reativar quando quiser.')) return;
            fetch(window.__RECARGA_CANCELAR_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            }).then(function () { window.location.reload(); });
        });
    }

    // --- Auto top-up por saldo baixo (reusa o mesmo modal/Brick) ---
    function recargaSaldoConfigurada() {
        var campo = document.getElementById('recarga-saldo-valor');
        if (!campo) return null;
        var limiteEl = document.getElementById('recarga-saldo-limite');
        var valor = parseFloat(String(campo.value || '').replace(',', '.')) || 0;
        // Valor e limite são AMBOS em R$ — a divisão por 0,20 (crédito legado) sobrevivia
        // aqui e inflava o gatilho 5×: limite de R$ 10 era gravado como 50.
        var limite = parseFloat(String(limiteEl ? limiteEl.value : '').replace(',', '.')) || 0;
        if (valor <= 0 || limite <= 0) return null;
        return { valor: valor, limite: limite };
    }

    function enviarSaldo(pac, token) {
        return fetch(window.__RECARGA_SALDO_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ valor: pac.valor, token: token, limite_creditos: pac.limite }),
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) { mostrarErro(res.j.error || 'Falha ao ativar o auto top-up.'); return; }
                window.location.reload();
            }).catch(function () { mostrarErro('Falha de rede.'); });
    }

    function abrirSaldo() {
        if (!bricks) { mostrarErro('Pagamento indisponível no momento.'); return; }
        var pac = recargaSaldoConfigurada();
        if (!pac) { mostrarErro('Informe o valor da recarga e o limite de saldo.'); return; }
        window.modalPainel('recarga-modal', true);
        document.getElementById('recarga-erro').classList.add('hidden');
        document.getElementById('recarga-brick').innerHTML = '';
        if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} }
        bricks.create('cardPayment', 'recarga-brick', {
            initialization: { amount: pac.valor },
            callbacks: {
                onReady: function () {},
                onError: function () { mostrarErro('Erro ao carregar o cartão.'); },
                onSubmit: function (formData) { return enviarSaldo(pac, formData.token); },
            },
        }).then(function (c) { controller = c; });
    }

    var ativarSaldoBtn = document.getElementById('recarga-saldo-ativar');
    if (ativarSaldoBtn) ativarSaldoBtn.addEventListener('click', abrirSaldo);

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.recarga = function () {
        if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} }
        controller = null;
        if (root) { root.__init = false; }
    };
};

if (document.getElementById('recarga-modal')) { window.initRecarga(); }

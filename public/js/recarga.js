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
            var removeCartao = cancelarBtn.getAttribute('data-remove-cartao') === '1';
            if (!confirm(removeCartao
                ? 'Desligar a recarga automática? O cartão registrado também será removido.'
                : 'Desligar a recarga automática? Você pode reativar quando quiser.')) return;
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

    // --- Asaas: o cartão só fica registrado pagando a 1ª recarga na página do Asaas (outra aba).
    // Nada liga antes do pagamento; a tela acompanha pelo `status_url` e recarrega quando o saldo entra.
    var viaAsaas = window.__RECARGA_ASAAS === true;
    var pollAsaas = null;

    function avisoAsaas(texto, link) {
        var box = document.getElementById('recarga-asaas-aviso');
        if (!box) return;
        document.getElementById('recarga-asaas-texto').textContent = texto;
        var a = document.getElementById('recarga-asaas-link');
        // Link clicado pelo usuário (e não window.open depois do fetch): bloqueador de pop-up.
        if (link) { a.href = link; a.classList.remove('hidden'); } else { a.classList.add('hidden'); }
        box.classList.remove('hidden');
    }

    function acompanharAsaas(url) {
        if (pollAsaas) clearInterval(pollAsaas);
        pollAsaas = setInterval(function () {
            fetch(url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.saldo_liberado) return;
                    clearInterval(pollAsaas); pollAsaas = null;
                    if (j.recarga && j.recarga.ativada === false) {
                        avisoAsaas('O valor entrou no seu saldo, mas a recarga automática não ligou: o pagamento não foi com cartão de crédito. Tente de novo pagando com cartão de crédito.', null);
                        return;
                    }
                    window.location.reload();
                }).catch(function () {});
        }, 5000);
    }

    function primeiraRecargaAsaas(url, corpo, botao) {
        if (botao) botao.disabled = true;
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify(corpo),
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (botao) botao.disabled = false;
                if (!res.ok || !res.j.invoice_url) {
                    avisoAsaas(res.j.error || (res.j.errors && Object.values(res.j.errors)[0][0]) || 'Não foi possível abrir o pagamento.', null);
                    return;
                }
                avisoAsaas(res.j.mensagem || 'Pague a 1ª recarga com cartão de crédito na página do Asaas.', res.j.invoice_url);
                if (res.j.status_url) acompanharAsaas(res.j.status_url);
            }).catch(function () {
                if (botao) botao.disabled = false;
                avisoAsaas('Falha de rede.', null);
            });
    }

    function abrirSaldo() {
        if (viaAsaas) {
            var conf = recargaSaldoConfigurada();
            if (!conf) { avisoAsaas('Informe o valor da recarga e o limite de saldo.', null); return; }
            var docEl = document.getElementById('recarga-saldo-documento');
            primeiraRecargaAsaas(window.__RECARGA_SALDO_URL, {
                valor: conf.valor, limite_creditos: conf.limite, documento: docEl ? docEl.value : null,
            }, document.getElementById('recarga-saldo-ativar'));
            return;
        }
        if (!bricks) { mostrarErro('Pagamento indisponível no momento.'); return; }
        var pac = recargaSaldoConfigurada();
        if (!pac) { mostrarErro('Informe o valor da recarga e o limite de saldo.'); return; }
        window.modalPainel('recarga-modal', true);
        document.getElementById('recarga-erro').classList.add('hidden');
        document.getElementById('recarga-brick').innerHTML = '';
        if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} }
        montarBrickCartao(pac.valor, function (token) { return enviarSaldo(pac, token); });
    }

    // Brick só para REGISTRAR o cartão: ativar a recarga ou trocar o cartão não cobra nada na
    // hora, então o botão diz "Salvar cartão" — "Pagar" (o padrão do Brick) assustava.
    function montarBrickCartao(valor, aoEnviar) {
        bricks.create('cardPayment', 'recarga-brick', {
            initialization: { amount: valor },
            // Parcela não existe aqui: a recarga é cobrada à vista. Sem o teto, o Brick pedia
            // "número de parcelas" depois de ler o BIN do cartão.
            customization: { visual: { texts: { formSubmit: 'Salvar cartão' } }, paymentMethods: { maxInstallments: 1 } },
            callbacks: {
                onReady: function () {},
                onError: function () { mostrarErro('Erro ao carregar o cartão.'); },
                onSubmit: function (formData) { return aoEnviar(formData.token); },
            },
        }).then(function (c) { controller = c; });
    }

    var ativarSaldoBtn = document.getElementById('recarga-saldo-ativar');
    if (ativarSaldoBtn) ativarSaldoBtn.addEventListener('click', abrirSaldo);

    // --- Trocar o cartão da recarga ativa/pausada (mesmo modal/Brick) ---
    function enviarTroca(token) {
        return fetch(window.__RECARGA_CARTAO_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ token: token }),
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) { mostrarErro(res.j.error || 'Falha ao trocar o cartão.'); return; }
                window.location.reload();
            }).catch(function () { mostrarErro('Falha de rede.'); });
    }

    // --- Editar limite e valor da recarga ligada (sem mexer no cartão) ---
    var editarBtn = document.getElementById('recarga-editar');
    if (editarBtn) {
        var regraTexto = document.getElementById('recarga-regra-texto');
        var regraForm = document.getElementById('recarga-regra-form');
        var editarErro = document.getElementById('recarga-editar-erro');
        var alternarEdicao = function (editando) {
            regraTexto.classList.toggle('hidden', editando);
            regraForm.classList.toggle('hidden', !editando);
            editarErro.classList.add('hidden');
            if (editando) document.getElementById('recarga-editar-limite').focus();
        };
        editarBtn.addEventListener('click', function () { alternarEdicao(true); });
        document.getElementById('recarga-editar-cancelar').addEventListener('click', function () { alternarEdicao(false); });
        document.getElementById('recarga-editar-salvar').addEventListener('click', function () {
            var salvar = this;
            var numero = function (id) { return parseFloat(String(document.getElementById(id).value || '').replace(',', '.')) || 0; };
            salvar.disabled = true;
            fetch(window.__RECARGA_VALORES_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ valor: numero('recarga-editar-valor'), limite_creditos: numero('recarga-editar-limite') }),
            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                .then(function (res) {
                    if (res.ok) { window.location.reload(); return; }
                    var msg = res.j.error || (res.j.errors && Object.values(res.j.errors)[0][0]) || 'Não foi possível salvar.';
                    editarErro.textContent = msg;
                    editarErro.classList.remove('hidden');
                    salvar.disabled = false;
                }).catch(function () {
                    editarErro.textContent = 'Falha de rede.';
                    editarErro.classList.remove('hidden');
                    salvar.disabled = false;
                });
        });
    }

    var trocarBtn = document.getElementById('recarga-trocar-cartao');
    if (trocarBtn) {
        trocarBtn.addEventListener('click', function () {
            if (viaAsaas) { primeiraRecargaAsaas(window.__RECARGA_CARTAO_URL, {}, trocarBtn); return; }
            if (!bricks) { mostrarErro('Pagamento indisponível no momento.'); return; }
            var valor = parseFloat(trocarBtn.getAttribute('data-valor')) || 1;
            window.modalPainel('recarga-modal', true);
            document.getElementById('recarga-erro').classList.add('hidden');
            document.getElementById('recarga-brick').innerHTML = '';
            if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} }
            montarBrickCartao(valor, enviarTroca);
        });
    }

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.recarga = function () {
        if (controller && controller.unmount) { try { controller.unmount(); } catch (e) {} }
        controller = null;
        if (pollAsaas) { clearInterval(pollAsaas); pollAsaas = null; }
        if (root) { root.__init = false; }
    };
};

if (document.getElementById('recarga-modal')) { window.initRecarga(); }

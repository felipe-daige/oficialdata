// Recarga automática por saldo baixo, só no Asaas (2026-10-20): o cartão fica registrado pagando a
// 1ª recarga na página do Asaas (outra aba). Nada liga antes do pagamento; a tela acompanha pelo
// `status_url` e recarrega quando o saldo entra.
window.initRecarga = function () {
    var root = document.getElementById('recarga-asaas-aviso');
    if (!root) return;
    if (root.__init) return;
    root.__init = true;

    var pollAsaas = null;

    var cancelarBtn = document.getElementById('recarga-cancelar');
    if (cancelarBtn) {
        cancelarBtn.addEventListener('click', async function () {
            if (!await window.confirmarAcao('Desligar a recarga automática? O cartão continua salvo em Meios de pagamento.', 'Desligar Recarga')) return;
            fetch(window.__RECARGA_CANCELAR_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            }).then(function () { window.location.reload(); });
        });
    }

    function recargaSaldoConfigurada() {
        var campo = document.getElementById('recarga-saldo-valor');
        if (!campo) return null;
        var limiteEl = document.getElementById('recarga-saldo-limite');
        var valor = parseFloat(String(campo.value || '').replace(',', '.')) || 0;
        var limite = parseFloat(String(limiteEl ? limiteEl.value : '').replace(',', '.')) || 0;
        if (valor <= 0 || limite <= 0) return null;
        return { valor: valor, limite: limite };
    }

    function avisoAsaas(texto, link) {
        document.getElementById('recarga-asaas-texto').textContent = texto;
        var a = document.getElementById('recarga-asaas-link');
        // Link clicado pelo usuário (e não window.open depois do fetch): bloqueador de pop-up.
        if (link) { a.href = link; a.classList.remove('hidden'); } else { a.classList.add('hidden'); }
        root.classList.remove('hidden');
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

    // `aba`: aberta no clique (antes do fetch) para o bloqueador de pop-up não barrar; recebe a página
    // do Asaas assim que a fatura volta. Sem aba (bloqueada ou não pedida), fica o link para o clique.
    function primeiraRecargaAsaas(url, corpo, botao, aba) {
        if (botao) botao.disabled = true;
        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify(corpo),
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (botao) botao.disabled = false;
                // Cartão já salvo: a recarga liga na hora, sem página de pagamento.
                if (res.ok && res.j.status === 'ativa' && !res.j.invoice_url) { if (aba) aba.close(); window.location.reload(); return; }
                if (!res.ok || !res.j.invoice_url) {
                    if (aba) aba.close();
                    avisoAsaas(res.j.error || (res.j.errors && Object.values(res.j.errors)[0][0]) || 'Não foi possível abrir o pagamento.', null);
                    return;
                }
                if (aba) {
                    aba.location.href = res.j.invoice_url;
                    avisoAsaas('Pague com o cartão de crédito na página do Asaas, aberta em outra aba. Esta tela atualiza sozinha quando o pagamento confirmar.', null);
                } else {
                    avisoAsaas(res.j.mensagem || 'Pague a 1ª recarga com cartão de crédito na página do Asaas.', res.j.invoice_url);
                }
                if (res.j.status_url) acompanharAsaas(res.j.status_url);
            }).catch(function () {
                if (botao) botao.disabled = false;
                if (aba) aba.close();
                avisoAsaas('Falha de rede.', null);
            });
    }

    var ativarSaldoBtn = document.getElementById('recarga-saldo-ativar');
    if (ativarSaldoBtn) {
        var erroMinimo = document.getElementById('recarga-saldo-erro-minimo');
        var campoValor = document.getElementById('recarga-saldo-valor');
        var minimo = parseFloat(ativarSaldoBtn.getAttribute('data-minimo')) || 0;
        if (campoValor && erroMinimo) campoValor.addEventListener('input', function () { erroMinimo.classList.add('hidden'); });
        ativarSaldoBtn.addEventListener('click', function () {
            var conf = recargaSaldoConfigurada();
            if (!conf) { avisoAsaas('Informe o valor da recarga e o limite de saldo.', null); return; }
            // Abaixo do mínimo: o aviso fica no próprio campo, e nada é enviado.
            if (minimo > 0 && conf.valor < minimo) {
                if (erroMinimo) erroMinimo.classList.remove('hidden');
                if (campoValor) campoValor.focus();
                return;
            }
            var docEl = document.getElementById('recarga-saldo-documento');
            if (docEl && !docEl.value.trim()) { avisoAsaas('Informe o CPF ou CNPJ do titular do cartão.', null); docEl.focus(); return; }
            // Sem cartão salvo: a página do Asaas abre direto (aba criada no clique).
            var aba = ativarSaldoBtn.getAttribute('data-abre-asaas') === '1' ? window.open('', '_blank') : null;
            if (aba) aba.opener = null;
            primeiraRecargaAsaas(window.__RECARGA_SALDO_URL, {
                valor: conf.valor, limite_creditos: conf.limite, documento: docEl ? docEl.value : null,
            }, ativarSaldoBtn, aba);
        });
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

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.recarga = function () {
        if (pollAsaas) { clearInterval(pollAsaas); pollAsaas = null; }
        if (root) { root.__init = false; }
    };
};

if (document.getElementById('recarga-asaas-aviso')) { window.initRecarga(); }

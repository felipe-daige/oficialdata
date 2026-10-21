// Janela "Meios de pagamento" de /app/saldo (cartão salvo único, 2026-10-21). Abre o modal, salva um
// cartão novo por um depósito no cartão (página do Asaas em outra aba + polling), passa a assinatura
// para o cartão e remove o cartão. URLs vêm de window.__MEIOS_* (a view resolve app × portal).
window.initMeiosPagamento = function () {
    var modal = document.getElementById('meios-pagamento-modal');
    var abrirBtn = document.getElementById('meios-pagamento-abrir');
    if (!modal || !abrirBtn) return;
    if (modal.__init) return;
    modal.__init = true;

    var poll = null;
    var csrf = window.__CSRF;

    function aviso(texto, erro) {
        var el = document.getElementById('meios-pagamento-aviso');
        el.textContent = texto || '';
        el.style.backgroundColor = erro ? 'var(--ui-tint-red-bg)' : 'var(--ui-tint-green-bg)';
        el.style.color = erro ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-green-text)';
        el.classList.toggle('hidden', !texto);
    }

    function enviar(url, corpo) {
        return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            body: JSON.stringify(corpo || {}),
        }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); });
    }

    function msgErro(res, padrao) {
        return (res.j && (res.j.error || res.j.message || (res.j.errors && Object.values(res.j.errors)[0][0]))) || padrao;
    }

    function abrir(modo) {
        aviso('');
        window.modalPainel('meios-pagamento-modal', true);
        if (modo === 'adicionar') mostrarNovo();
    }
    abrirBtn.addEventListener('click', function () { abrir(); });
    // Atalhos do bloco da recarga automática: "Selecionar cartão" e "Adicionar cartão".
    document.querySelectorAll('[data-meios-abrir]').forEach(function (b) {
        b.addEventListener('click', function () { abrir(b.getAttribute('data-meios-abrir')); });
    });
    var fecharBtn = document.getElementById('meios-pagamento-fechar');
    if (fecharBtn) fecharBtn.addEventListener('click', function () { window.modalPainel('meios-pagamento-modal', false); });

    // Adicionar / trocar: abre o formulário do depósito no cartão.
    function mostrarNovo() {
        document.getElementById('meios-pagamento-novo').classList.remove('hidden');
        var v = document.getElementById('meios-pagamento-valor');
        if (v) v.focus();
    }
    ['meios-pagamento-adicionar', 'meios-pagamento-trocar'].forEach(function (id) {
        var b = document.getElementById(id);
        if (b) b.addEventListener('click', mostrarNovo);
    });

    function acompanhar(url) {
        if (poll) clearInterval(poll);
        poll = setInterval(function () {
            fetch(url, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.saldo_liberado) return;
                    clearInterval(poll); poll = null;
                    window.location.reload();
                }).catch(function () {});
        }, 5000);
    }

    var gerar = document.getElementById('meios-pagamento-gerar');
    if (gerar) {
        gerar.addEventListener('click', function () {
            var valor = parseFloat(String(document.getElementById('meios-pagamento-valor').value || '').replace(',', '.')) || 0;
            var doc = document.getElementById('meios-pagamento-documento');
            var corpo = { amount: valor, forma: 'cartao' };
            if (doc) {
                if (!doc.value.trim()) { aviso('Informe o CPF ou CNPJ do titular.', true); doc.focus(); return; }
                corpo.documento = doc.value.trim();
            }
            gerar.disabled = true;
            enviar(window.__MEIOS_DEPOSITO_URL, corpo).then(function (res) {
                gerar.disabled = false;
                if (!res.ok || !res.j.invoice_url) { aviso(msgErro(res, 'Não foi possível abrir o pagamento.'), true); return; }
                var link = document.getElementById('meios-pagamento-link');
                // Link clicado pelo usuário (e não window.open depois do fetch): bloqueador de pop-up.
                link.href = res.j.invoice_url;
                link.classList.remove('hidden');
                aviso('Pague com o cartão na página do Asaas. O cartão fica salvo e esta tela atualiza sozinha.', false);
                if (res.j.status_url) acompanhar(res.j.status_url);
            }).catch(function () { gerar.disabled = false; aviso('Falha de rede.', true); });
        });
    }

    // Assinatura boleto/Pix → cartão.
    ['meios-pagamento-assinatura-agora', 'meios-pagamento-assinatura-proxima'].forEach(function (id) {
        var b = document.getElementById(id);
        if (!b) return;
        b.addEventListener('click', function () {
            var cobrar = b.getAttribute('data-cobrar-aberta') === '1';
            if (cobrar && !confirm('Cobrar agora no cartão a mensalidade em aberto da assinatura? O boleto dela deixa de valer.')) return;
            b.disabled = true;
            enviar(window.__MEIOS_ASSINATURA_URL, { cobrar_aberta: cobrar }).then(function (res) {
                b.disabled = false;
                if (!res.ok) { aviso(msgErro(res, 'Não foi possível usar o cartão na assinatura.'), true); return; }
                window.location.reload();
            }).catch(function () { b.disabled = false; aviso('Falha de rede.', true); });
        });
    });

    // Volta a usar um cartão já salvo (trocado): vira o ativo, sem pagar de novo.
    document.querySelectorAll('[data-meios-selecionar]').forEach(function (b) {
        b.addEventListener('click', function () {
            b.disabled = true;
            enviar(b.getAttribute('data-url'), {}).then(function (res) {
                b.disabled = false;
                if (!res.ok) { aviso(msgErro(res, 'Não foi possível usar este cartão.'), true); return; }
                window.location.reload();
            }).catch(function () { b.disabled = false; aviso('Falha de rede.', true); });
        });
    });

    var remover = document.getElementById('meios-pagamento-remover');
    if (remover) {
        remover.addEventListener('click', function () {
            if (!confirm('Remover o cartão? A recarga automática que usa ele é desligada e a assinatura no cartão volta para boleto ou Pix.')) return;
            remover.disabled = true;
            enviar(window.__MEIOS_REMOVER_URL, {}).then(function (res) {
                remover.disabled = false;
                if (!res.ok) { aviso(msgErro(res, 'Não foi possível remover o cartão.'), true); return; }
                window.location.reload();
            }).catch(function () { remover.disabled = false; aviso('Falha de rede.', true); });
        });
    }

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.meiosPagamento = function () {
        if (poll) { clearInterval(poll); poll = null; }
        if (modal) { modal.__init = false; }
    };
};

if (document.getElementById('meios-pagamento-modal')) { window.initMeiosPagamento(); }

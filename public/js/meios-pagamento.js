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

    var dados = document.getElementById('meios-pagamento-dados');
    var VALOR_CARTAO = dados ? (parseFloat(dados.getAttribute('data-valor-cartao')) || 0) : 0;
    var PEDE_DOC = !!dados && dados.getAttribute('data-pedir-documento') === '1';

    function abrir() {
        aviso('');
        window.modalPainel('meios-pagamento-modal', true);
    }

    function brl(v) {
        return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    }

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

    // Adicionar cartão = depósito no cartão na página do Asaas, aberta DIRETO (o número do cartão
    // nunca passa por nós). A aba nasce no clique, antes do fetch, para o bloqueador de pop-up não
    // barrar; o endereço da fatura entra nela quando volta. Sem CPF/CNPJ no cadastro, pede antes.
    function adicionarCartao(valor, documento) {
        abrir();
        var novo = document.getElementById('meios-pagamento-novo');
        if (PEDE_DOC && !documento) {
            novo.classList.remove('hidden');
            var d = document.getElementById('meios-pagamento-documento');
            if (d) d.focus();
            aviso('Informe o CPF ou CNPJ do titular do cartão para continuar.', true);
            return;
        }
        var aba = window.open('', '_blank');
        if (aba) aba.opener = null;
        aviso('Abrindo a página do Asaas...', false);
        var corpo = { amount: valor, forma: 'cartao' };
        if (documento) corpo.documento = documento;
        enviar(window.__MEIOS_DEPOSITO_URL, corpo).then(function (res) {
            if (!res.ok || !res.j.invoice_url) {
                if (aba) aba.close();
                aviso(msgErro(res, 'Não foi possível abrir o pagamento.'), true);
                return;
            }
            var link = document.getElementById('meios-pagamento-link');
            link.href = res.j.invoice_url;
            if (aba) {
                aba.location.href = res.j.invoice_url;
            } else {
                // Aba bloqueada: o link fica para o clique do próprio usuário.
                novo.classList.remove('hidden');
                link.classList.remove('hidden');
            }
            aviso('Preencha o cartão na página do Asaas. Os ' + brl(valor) + ' entram no seu saldo e o cartão fica salvo. Esta tela atualiza sozinha quando o pagamento confirmar.', false);
            if (res.j.status_url) acompanhar(res.j.status_url);
        }).catch(function () {
            if (aba) aba.close();
            aviso('Falha de rede.', true);
        });
    }

    abrirBtn.addEventListener('click', function () { abrir(); });
    // Atalhos do bloco da recarga automática: "Selecionar cartão" abre a janela; "Adicionar cartão"
    // vai direto à página do Asaas.
    document.querySelectorAll('[data-meios-abrir]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.getAttribute('data-meios-abrir') !== 'adicionar') { abrir(); return; }
            // No formulário da recarga, o valor digitado em "Recarregar" é o que o Asaas cobra (vira
            // saldo); o backend recusa abaixo do mínimo com a mensagem dele.
            var campo = b.getAttribute('data-valor-campo') ? document.getElementById(b.getAttribute('data-valor-campo')) : null;
            var digitado = campo ? parseFloat(String(campo.value || '').replace(',', '.')) : 0;
            adicionarCartao(digitado > 0 ? digitado : VALOR_CARTAO);
        });
    });
    var fecharBtn = document.getElementById('meios-pagamento-fechar');
    if (fecharBtn) fecharBtn.addEventListener('click', function () { window.modalPainel('meios-pagamento-modal', false); });

    ['meios-pagamento-adicionar', 'meios-pagamento-trocar'].forEach(function (id) {
        var b = document.getElementById(id);
        if (b) b.addEventListener('click', function () { adicionarCartao(VALOR_CARTAO); });
    });

    // Formulário de reserva (sem CPF/CNPJ, ou outro valor): mesmo caminho.
    var gerar = document.getElementById('meios-pagamento-gerar');
    if (gerar) {
        gerar.addEventListener('click', function () {
            var campo = document.getElementById('meios-pagamento-valor');
            var valor = campo ? (parseFloat(String(campo.value || '').replace(',', '.')) || VALOR_CARTAO) : VALOR_CARTAO;
            var doc = document.getElementById('meios-pagamento-documento');
            var documento = doc ? doc.value.trim() : '';
            if (doc && !documento) { aviso('Informe o CPF ou CNPJ do titular.', true); doc.focus(); return; }
            adicionarCartao(valor, documento || undefined);
        });
    }

    // Assinatura boleto/Pix → cartão.
    ['meios-pagamento-assinatura-agora', 'meios-pagamento-assinatura-proxima'].forEach(function (id) {
        var b = document.getElementById(id);
        if (!b) return;
        b.addEventListener('click', async function () {
            var cobrar = b.getAttribute('data-cobrar-aberta') === '1';
            if (cobrar && !await window.confirmarAcao('Cobrar agora no cartão a mensalidade em aberto da assinatura? O boleto dela deixa de valer.', 'Cobrar Agora')) return;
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
        remover.addEventListener('click', async function () {
            if (!await window.confirmarAcao('Remover o cartão? A recarga automática que usa ele é desligada e a assinatura no cartão volta para boleto ou Pix.', 'Remover Cartão')) return;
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

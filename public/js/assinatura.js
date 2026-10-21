window.initPlanos = function () {
    var root = document.getElementById('assinatura-modal');
    if (!root) return;
    if (root.__init) return;
    root.__init = true;

    // O modal gera a fatura do Asaas (boleto, Pix ou cartão) e mostra o link dela; o plano só muda
    // quando o webhook confirma o pagamento.
    var pedido = null;
    var cancelModal = document.getElementById('assinatura-cancel-modal');
    var cancelConfirmBtn = document.getElementById('assinatura-cancel-confirmar');
    var cancelDefaultText = cancelConfirmBtn ? cancelConfirmBtn.textContent : '';

    function cicloAtual() {
        var r = document.querySelector('input[name="ciclo"]:checked');
        return r ? r.value : 'mensal';
    }

    // Cor de AÇÃO do design system (navy da marca). #1f2937 virou só superfície escura
    // estrutural — ver docs/plataforma/design-system/README.md.
    var COR_ACAO = 'var(--ui-action)';

    // O seletor de ciclo mudava só o botão: quem escolhia "Anual" continuava lendo o preço
    // mensal na tabela e só descobria o valor cheio na hora de pagar.
    function atualizarPrecos() {
        var anual = cicloAtual() === 'anual';
        document.querySelectorAll('[data-preco]').forEach(function (el) {
            el.textContent = el.getAttribute(anual ? 'data-preco-anual' : 'data-preco-mensal') || el.textContent;
        });
        document.querySelectorAll('[data-preco-sufixo]').forEach(function (el) {
            el.textContent = '/mês';
        });
        document.querySelectorAll('[data-preco-nota]').forEach(function (el) {
            el.textContent = el.getAttribute(anual ? 'data-nota-anual' : 'data-nota-mensal') || '';
        });
    }

    // Radios ficam em `sr-only` (acessíveis e focáveis); o estado visual do segmentado é pintado
    // aqui porque badge/superfície de cor no DS usa hex inline, não classe Tailwind.
    function atualizarSeletorCiclo() {
        var ciclo = cicloAtual();
        document.querySelectorAll('[data-ciclo-opcao]').forEach(function (el) {
            var ativo = el.getAttribute('data-ciclo-opcao') === ciclo;
            el.style.backgroundColor = ativo ? COR_ACAO : 'transparent';
            el.style.color = ativo ? '#ffffff' : 'var(--ui-text-muted)';
        });
    }

    function atualizarCiclo() {
        atualizarPrecos();
        atualizarSeletorCiclo();
    }

    // Planos simples 2026-10: a matriz completa nasce recolhida e abre/fecha no lugar, sem navegar.
    var compararBtn = document.querySelector('[data-planos-comparar-toggle]');
    var comparativo = document.getElementById('planos-comparativo');
    function alternarComparativo() {
        if (!comparativo || !compararBtn) return;
        var abrir = comparativo.hasAttribute('hidden');
        if (abrir) comparativo.removeAttribute('hidden'); else comparativo.setAttribute('hidden', '');
        compararBtn.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        compararBtn.textContent = abrir ? 'Ocultar comparativo' : 'Comparar todos os recursos';
    }
    if (compararBtn) compararBtn.addEventListener('click', alternarComparativo);

    function mostrarErro(msg) {
        var el = document.getElementById('assinatura-erro');
        if (!el) return;
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    function mostrarErroCancelamento(msg) {
        var el = document.getElementById('assinatura-cancel-erro');
        if (!el) return;
        el.textContent = msg;
        el.classList.remove('hidden');
    }

    function limparErroCancelamento() {
        var el = document.getElementById('assinatura-cancel-erro');
        if (el) {
            el.textContent = '';
            el.classList.add('hidden');
        }
    }

    function fechar() {
        // `modalPainel` (de `x-modal-painel`) devolve o scroll do corpo e cuida da pilha; sem ele
        // a página ficava travada quando o modal de pagamento fechava sobre o de cancelamento.
        window.modalPainel('assinatura-modal', false);
    }

    function abrirCancelamento() {
        if (!cancelModal) return;
        limparErroCancelamento();
        setCancelando(false);
        window.modalPainel('assinatura-cancel-modal', true);
    }

    function fecharCancelamento() {
        if (!cancelModal) return;
        window.modalPainel('assinatura-cancel-modal', false);
        limparErroCancelamento();
        setCancelando(false);
    }

    function setCancelando(cancelando) {
        if (!cancelConfirmBtn) return;
        cancelConfirmBtn.disabled = cancelando;
        cancelConfirmBtn.textContent = cancelando ? 'Cancelando...' : cancelDefaultText;
        cancelConfirmBtn.classList.toggle('opacity-70', cancelando);
        cancelConfirmBtn.classList.toggle('cursor-wait', cancelando);
    }

    function abrirAsaas(plano, modo) {
        pedido = { plano: plano, modo: modo };
        document.getElementById('assinatura-erro').classList.add('hidden');
        var gerar = document.getElementById('assinatura-asaas-gerar');
        var pronta = document.getElementById('assinatura-asaas-pronta');
        var doc = document.getElementById('assinatura-documento');
        if (gerar) { gerar.disabled = false; gerar.textContent = 'Continuar para o pagamento'; gerar.parentElement.classList.remove('hidden'); }
        if (pronta) pronta.classList.add('hidden');
        if (doc) doc.parentElement.classList.remove('hidden');
        window.modalPainel('assinatura-modal', true);
    }

    function gerarFaturaAsaas() {
        if (!pedido) return;
        var gerar = document.getElementById('assinatura-asaas-gerar');
        var doc = document.getElementById('assinatura-documento');
        var corpo = { plano: pedido.plano, ciclo: cicloAtual() };
        if (doc) {
            if (!doc.value.trim()) { mostrarErro('Informe o CPF ou CNPJ de quem paga.'); doc.focus(); return; }
            corpo.documento = doc.value.trim();
        }
        document.getElementById('assinatura-erro').classList.add('hidden');
        gerar.disabled = true;
        gerar.textContent = 'Gerando fatura...';

        fetch(pedido.modo === 'trocar' ? window.__TROCAR_URL : window.__ASSINAR_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify(corpo),
        }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok || !res.j.invoice_url) {
                    mostrarErro((res.j && (res.j.error || res.j.message)) || 'Não foi possível gerar a fatura.');
                    gerar.disabled = false;
                    gerar.textContent = 'Continuar para o pagamento';
                    return;
                }
                // Link clicado pelo usuário (e não window.open depois do fetch): bloqueador de pop-up
                // não barra, e a nossa aba continua aberta para ele voltar.
                document.getElementById('assinatura-asaas-pagar').href = res.j.invoice_url;
                gerar.parentElement.classList.add('hidden');
                if (doc) doc.parentElement.classList.add('hidden');
                document.getElementById('assinatura-asaas-pronta').classList.remove('hidden');
            })
            .catch(function () {
                mostrarErro('Falha de rede.');
                gerar.disabled = false;
                gerar.textContent = 'Continuar para o pagamento';
            });
    }

    var gerarAsaasBtn = document.getElementById('assinatura-asaas-gerar');
    if (gerarAsaasBtn) gerarAsaasBtn.addEventListener('click', gerarFaturaAsaas);

    // Cartão salvo: cobra a 1ª mensalidade agora pelo token e a conta já sai assinada.
    function pagarNoCartaoSalvo() {
        if (!pedido) return;
        var btn = document.getElementById('assinatura-cartao-pagar');
        var rotulo = btn.textContent;
        document.getElementById('assinatura-erro').classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Cobrando no cartão...';
        fetch(pedido.modo === 'trocar' ? window.__TROCAR_URL : window.__ASSINAR_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            body: JSON.stringify({ plano: pedido.plano, ciclo: cicloAtual(), pagamento: 'cartao_salvo' }),
        }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (res) {
                if (!res.ok) {
                    mostrarErro((res.j && (res.j.error || res.j.message)) || 'O cartão não foi cobrado.');
                    btn.disabled = false;
                    btn.textContent = rotulo;
                    return;
                }
                window.location.reload();
            })
            .catch(function () {
                mostrarErro('Falha de rede.');
                btn.disabled = false;
                btn.textContent = rotulo;
            });
    }

    var cartaoPagarBtn = document.getElementById('assinatura-cartao-pagar');
    if (cartaoPagarBtn) cartaoPagarBtn.addEventListener('click', pagarNoCartaoSalvo);

    document.querySelectorAll('[data-assinar]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            abrirAsaas(btn.getAttribute('data-plano'), btn.getAttribute('data-modo') || 'assinar');
        });
    });

    // Downgrade pro Free = cancelar a assinatura vigente (reusa o modal de cancelamento).
    document.querySelectorAll('[data-cancelar]').forEach(function (btn) {
        btn.addEventListener('click', abrirCancelamento);
    });

    document.querySelectorAll('input[name="ciclo"]').forEach(function (radio) {
        radio.addEventListener('change', atualizarCiclo);
    });
    atualizarCiclo();

    var fecharBtn = document.getElementById('assinatura-fechar');
    if (fecharBtn) fecharBtn.addEventListener('click', fechar);

    var cancelarBtn = document.getElementById('assinatura-cancelar');
    if (cancelarBtn) {
        cancelarBtn.addEventListener('click', function () {
            abrirCancelamento();
        });
    }

    var cancelFecharBtn = document.getElementById('assinatura-cancel-fechar');
    if (cancelFecharBtn) cancelFecharBtn.addEventListener('click', fecharCancelamento);

    var cancelVoltarBtn = document.getElementById('assinatura-cancel-voltar');
    if (cancelVoltarBtn) cancelVoltarBtn.addEventListener('click', fecharCancelamento);

    if (cancelModal) {
        cancelModal.addEventListener('click', function (event) {
            if (event.target === cancelModal) fecharCancelamento();
        });
    }

    if (cancelConfirmBtn) {
        cancelConfirmBtn.addEventListener('click', function () {
            limparErroCancelamento();
            setCancelando(true);

            fetch(window.__CANCELAR_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.__CSRF, 'Accept': 'application/json' },
            })
                .then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
                })
                .then(function (res) {
                    if (!res.ok) {
                        mostrarErroCancelamento(res.j.error || 'Não foi possível cancelar a assinatura agora.');
                        setCancelando(false);
                        return;
                    }
                    window.location.reload();
                })
                .catch(function () {
                    mostrarErroCancelamento('Falha de rede. Tente novamente em alguns instantes.');
                    setCancelando(false);
                });
        });
    }

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.planos = function () {
        if (compararBtn) compararBtn.removeEventListener('click', alternarComparativo);
        if (root) { root.__init = false; }
    };
};

if (document.getElementById('assinatura-modal')) { window.initPlanos(); }

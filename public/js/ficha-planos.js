/* Ficha do Imóvel: escolher o plano e ir para a fatura no Asaas. O preço vem sempre do servidor. */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var form = $('ficha-assinar');
    if (!form) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var erro = $('ficha-erro'), botao = $('ficha-assinar-botao'), plano = null;
    var mostrarErro = function (texto) { erro.textContent = texto || ''; erro.hidden = !texto; };

    document.querySelectorAll('[data-plano]').forEach(function (b) {
        b.addEventListener('click', function () {
            plano = b.dataset.plano;
            $('ficha-assinar-titulo').textContent = 'Assinar o plano ' + b.dataset.nome;
            mostrarErro('');
            form.hidden = false;
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            var primeiro = form.querySelector('input:not([type=checkbox])');
            if (primeiro) primeiro.focus({ preventScroll: true });
        });
    });

    // Vindo do início (`/planos?plano=ficha_corretor`), o formulário já abre no plano escolhido.
    var pedido = new URLSearchParams(window.location.search).get('plano');
    var escolhido = pedido && document.querySelector('[data-plano="' + pedido.replace(/[^a-z_]/g, '') + '"]');
    if (escolhido) escolhido.click();

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!plano) return;
        if (window.FichaMascaras && !window.FichaMascaras.validar(form)) return;
        var rotulo = botao.textContent;
        botao.disabled = true; botao.textContent = 'Abrindo o pagamento...'; mostrarErro('');
        fetch(form.dataset.base + '/' + plano + '/assinar', { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
            .then(function (r) {
                if (r.ok && r.j.url) { window.location.assign(r.j.url); return; }
                var primeira = r.j.errors && Object.values(r.j.errors)[0];
                throw new Error(r.j.erro || (primeira && primeira[0]) || (r.status === 429 ? 'Muitas tentativas. Espere alguns minutos.' : r.status === 419 ? 'A página expirou. Recarregue e tente de novo.' : 'Não deu certo agora. Tente de novo em instantes.'));
            })
            .catch(function (x) { mostrarErro(x.message); botao.disabled = false; botao.textContent = rotulo; });
    });
})();

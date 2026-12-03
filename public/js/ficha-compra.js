/* Ficha do Imóvel: formulário da compra avulsa e acompanhamento do pedido. Preço e valor vêm sempre do servidor. */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    var form = $('ficha-form');
    if (form) {
        var erro = $('ficha-erro'), pagamento = $('ficha-pagamento');
        var mostrarErro = function (texto) { erro.textContent = texto || ''; erro.hidden = !texto; if (texto) erro.scrollIntoView({ block: 'center' }); };
        var enviar = function (url, botao, ocupado) {
            var rotulo = botao.textContent;
            botao.disabled = true; botao.textContent = ocupado; mostrarErro('');
            return fetch(url, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
                .then(function (r) {
                    if (r.ok) return r.j;
                    var primeira = r.j.errors && Object.values(r.j.errors)[0];
                    throw new Error(r.j.erro || (primeira && primeira[0]) || (r.status === 429 ? 'Muitas tentativas. Espere alguns minutos.' : r.status === 419 ? 'A página expirou. Recarregue e tente de novo.' : 'Não deu certo agora. Tente de novo em instantes.'));
                })
                .finally(function () { botao.disabled = false; botao.textContent = rotulo; });
        };
        $('ficha-cotar').addEventListener('click', function () {
            enviar(form.dataset.cotar, this, 'Consultando o cartório...').then(function (p) {
                $('preco-nosso').textContent = p.nosso; $('preco-cartorio').textContent = p.cartorio; $('preco-total').textContent = p.total;
                // Logado: o que o crédito e o saldo não cobrem vai para o Pix.
                var linhaPix = $('preco-pix-linha');
                if (linhaPix) {
                    linhaPix.hidden = !p.pix; $('preco-pix').textContent = p.pix || '';
                    $('preco-conta').hidden = !!p.pix; $('preco-falta').hidden = !p.pix;
                    $('ficha-pagar').textContent = p.pix ? 'Gerar o Pix' : 'Pedir o relatório';
                }
                pagamento.hidden = false; pagamento.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }).catch(function (e) { mostrarErro(e.message); });
        });
        // Mudou o imóvel ou o vendedor: o preço mostrado deixa de valer.
        form.addEventListener('input', function (e) { if (/^(imovel|vendedor|iptu_|pessoa|ufs)/.test(e.target.name || '')) pagamento.hidden = true; });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (pagamento.hidden) return;
            enviar(form.dataset.pagar, $('ficha-pagar'), 'Enviando...').then(function (r) { window.location.assign(r.url); }).catch(function (x) { mostrarErro(x.message); });
        });
    }

    var pedido = $('ficha-pedido');
    if (pedido) {
        var copiar = $('ficha-copiar');
        if (copiar) copiar.addEventListener('click', function () {
            var campo = $('ficha-pix');
            var feito = function () { copiar.textContent = 'Código copiado'; };
            if (navigator.clipboard) navigator.clipboard.writeText(campo.value).then(feito, function () { campo.select(); });
            else { campo.select(); document.execCommand('copy'); feito(); }
        });
        var status = pedido.dataset.status;
        if (status === 'aguardando_pagamento' || status === 'em_producao') {
            var espera = status === 'aguardando_pagamento' ? 5000 : 20000;
            setInterval(function () {
                if (document.hidden) return;
                fetch(pedido.dataset.situacao, { headers: { Accept: 'application/json' } }).then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (j) { if (j && j.status !== status) window.location.reload(); }).catch(function () {});
            }, espera);
        }
    }
})();

// Pesquisa prévia nacional: estados com o valor de cada um, total antes do clique, débito discriminado.
// Contrato: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
(function () {
    'use strict';
    window.initPesquisaNacional = function () {
        var raiz = document.getElementById('pesquisa-nacional');
        if (!raiz || raiz._pn) return;
        raiz._pn = true;
        var form = raiz.querySelector('#pn-form');
        if (!form) return;
        var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        var taxa = Number(raiz.getAttribute('data-taxa')) || 0;
        var caixas = form.querySelectorAll('input[name="ufs[]"]');
        var aceite = form.querySelector('[name=aceite]');
        var enviar = form.querySelector('[data-pn-enviar]');
        var aviso = form.querySelector('#pn-aviso');
        var enviando = false;

        function brl(v) { return Number(v).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
        function marcadas() { return Array.prototype.filter.call(caixas, function (c) { return c.checked; }); }

        function atualizar() {
            var lista = marcadas();
            var cartorios = lista.reduce(function (s, c) { return s + Number(c.getAttribute('data-valor')); }, 0);
            var total = Math.round((taxa + cartorios) * 100) / 100;
            form.querySelector('[data-pn-n]').textContent = lista.length;
            form.querySelector('[data-pn-cartorios]').textContent = brl(cartorios);
            form.querySelector('[data-pn-total]').textContent = brl(total);
            enviar.textContent = lista.length ? 'Confirmar e pagar ' + brl(total) : 'Escolha os estados';
            enviar.disabled = enviando || !lista.length || !aceite.checked;
        }

        Array.prototype.forEach.call(caixas, function (c) { c.addEventListener('change', atualizar); });
        aceite.addEventListener('change', atualizar);
        form.querySelector('[data-pn-todos]').addEventListener('click', function () {
            Array.prototype.forEach.call(caixas, function (c) { c.checked = true; }); atualizar();
        });
        form.querySelector('[data-pn-nenhum]').addEventListener('click', function () {
            Array.prototype.forEach.call(caixas, function (c) { c.checked = false; }); atualizar();
        });

        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (enviando || enviar.disabled) return;
            enviando = true;
            atualizar();
            aviso.textContent = 'Confirmando...';
            var corpo = {
                documento: form.querySelector('[name=documento]').value,
                nome: form.querySelector('[name=nome]').value,
                ufs: marcadas().map(function (c) { return c.value; }),
                versao: form.querySelector('[name=versao]').value,
                chave: form.querySelector('[name=chave]').value,
                aceite: aceite.checked ? 1 : 0
            };
            fetch(raiz.getAttribute('data-url-confirmar'), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify(corpo)
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) {
                    if (!r.ok) {
                        var msg = d.message || 'Não foi possível concluir agora. Tente de novo.';
                        if (d.errors) msg = d.errors[Object.keys(d.errors)[0]][0];
                        throw new Error(msg);
                    }
                    return d;
                });
            }).then(function (d) {
                window.location.assign(d.redirect_url);
            }).catch(function (e) {
                aviso.textContent = e.message;
                enviando = false;
                atualizar();
            });
        });

        atualizar();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initPesquisaNacional);
    else window.initPesquisaNacional();
})();

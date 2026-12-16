/* Ficha do Imóvel, página da pessoa: enquanto um pedido consulta esta pessoa, mostra quantas fontes já responderam e, quando o
 * resultado chega, troca o conteúdo sem recarregar. Com a gaveta aberta a troca espera: ninguém perde o que está digitando. */
(function () {
    'use strict';
    var raiz = document.querySelector('[data-pessoa]'), espera = 5000;
    if (!raiz) return;

    function contar(temas, pedidos) {
        raiz.querySelectorAll('[data-pedido]').forEach(function (e) {
            var p = pedidos[e.dataset.pedido], texto = e.querySelector('[data-conta-pedido]'), barra = e.querySelector('[data-barra-pedido]');
            if (!p || !p.total || !texto) return;
            texto.textContent = ': ' + p.feitas + ' de ' + p.total + (p.total === 1 ? ' fonte respondeu' : ' fontes responderam');
            barra.parentNode.removeAttribute('data-sem-conta');
            barra.style.width = Math.max(4, Math.round(p.feitas / p.total * 100)) + '%';
        });
        raiz.querySelectorAll('[data-tema]').forEach(function (e) {
            var t = temas[e.dataset.tema];
            if (!t || !t.total) return;
            var curta = e.querySelector('[data-conta]'), longa = e.querySelector('[data-conta-longa]'), barra = e.querySelector('[data-barra]');
            if (curta) curta.textContent = ' ' + t.feitas + ' de ' + t.total;
            if (longa) longa.textContent = ': ' + t.feitas + ' de ' + t.total + (t.total === 1 ? ' fonte respondeu' : ' fontes responderam');
            if (barra) barra.style.width = Math.max(4, Math.round(t.feitas / t.total * 100)) + '%';
        });
    }

    function trocar() {
        return fetch(location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) {
                var nova = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-pessoa]');
                if (!nova) throw new Error('sem conteúdo');
                // O que deixou de carregar chegou: pisca uma vez, para o olho achar.
                var esperando = Array.from(raiz.querySelectorAll('.pp-resumo .pp-gira')).map(function (g) { return g.closest('[data-tema]').dataset.tema; });
                nova.querySelectorAll('[data-tema]').forEach(function (e) {
                    if (esperando.indexOf(e.dataset.tema) >= 0 && !e.querySelector('.pp-gira, .pp-vivo')) e.classList.add('pp-chegou');
                });
                raiz.replaceWith(document.adoptNode(nova));
                raiz = nova;
                if (window.FichaPainel) window.FichaPainel.ligar(raiz);
            });
    }

    function perguntar() {
        if (!raiz.dataset.andamento) return;
        if (document.hidden) { setTimeout(perguntar, espera); return; }
        fetch(raiz.dataset.andamento, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (j) {
                espera = 5000;
                contar(j.temas || {}, j.pedidos || {});
                var gaveta = document.querySelector('[data-form-painel][open]');
                return j.marca !== raiz.dataset.marca && !gaveta ? trocar() : null;
            })
            .catch(function () { espera = Math.min(espera * 2, 60000); })
            .then(function () { setTimeout(perguntar, espera); });
    }
    setTimeout(perguntar, 600);
})();

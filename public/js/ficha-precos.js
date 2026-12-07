/*
 * Ficha do Imóvel: preço da vitrine (início e páginas de ficha). Os números vêm do servidor
 * (PrecosVitrine) e são estimativa: a cobrança sai da cotação do pedido. Sem JavaScript os
 * formulários continuam levando ao pedido; só o cálculo na tela não acontece.
 */
(function () {
    'use strict';
    var dados = document.getElementById('ficha-precos');
    if (!dados) return;
    var precos = JSON.parse(dados.textContent);
    var todos = function (s) { return Array.prototype.slice.call(document.querySelectorAll(s)); };
    var por = function (nome, texto) { todos('[data-preco="' + nome + '"]').forEach(function (el) { el.textContent = texto; }); };
    var brl = function (v, casas) { return 'R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: 2 }); };
    var inicio = document.querySelector('[data-inicio]');
    var selects = todos('[data-uf]'), chips = todos('input[name="ufs[]"]');

    var slug = function () { return inicio ? inicio.querySelector('input[name="ficha"]:checked').value : document.querySelector('[data-ficha]').dataset.ficha; };
    var escolhidas = function () {
        if (chips.length) return chips.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
        return selects[0] && selects[0].value ? [selects[0].value] : [];
    };

    var levar = function (ufs, bens) {
        todos('[data-pedir]').forEach(function (a) {
            a.href = a.href.split('?')[0] + (ufs.length ? '?' + ufs.map(function (u) { return (bens ? 'ufs[]=' : 'uf=') + u; }).join('&') : '');
        });
    };

    function pintar() {
        var p = precos[slug()], ufs = escolhidas(), bens = slug() === 'imoveis-da-pessoa';
        // Posso alugar?: sem fiador não há cartório; o estado escolhido é o do imóvel alugado e só vai ao pedido.
        if (p.fiador !== undefined) {
            por('botao', p.acao);
            if (p.rotulo_uf) por('rotulo-uf', p.rotulo_uf);
            por('cta-total', 'A partir de ' + brl(p.base, 0));
            por('linha', brl(p.base, 0) + ' do inquilino. Com fiador, + ' + brl(p.fiador, 0) + ' e a taxa do cartório');
            por('total', brl(p.base, 0) + ' sem fiador');
            por('barra-rotulo', 'A partir de');
            levar(ufs, false);
            return;
        }
        var medidas = ufs.filter(function (u) { return p.ufs[u]; }), n = medidas.length;
        var completo = n > 0 && n === ufs.length;
        var taxa = medidas.reduce(function (s, u) { return s + p.ufs[u].taxa; }, 0);
        var busca = medidas.reduce(function (s, u) { return s + p.ufs[u].busca; }, 0);
        var total = Math.round((p.base + taxa + busca) * 100) / 100;
        var ficha = brl(p.base, 0) + ' da ficha';

        // O botão só diz a ação; o total fica na linha de baixo, em destaque.
        por('botao', p.acao);
        if (p.rotulo_uf) por('rotulo-uf', p.rotulo_uf);
        por('cta-total', completo ? brl(total, 2) + ' no total' : 'A partir de ' + brl(p.base, 0));
        por('linha', !completo ? ficha + ' + ' + (bens ? 'busca e taxa do cartório por estado' : 'taxa do cartório')
            : n > 1 ? ficha + ' + busca e cartório em ' + n + ' estados'
            : ficha + (bens ? ' + ' + brl(busca, 2) + ' da busca' : '') + ' + ' + brl(taxa, 2) + ' do cartório');
        por('taxa-rotulo', n > 1 ? 'Taxa dos cartórios' : completo ? 'Taxa do cartório, ' + medidas[0] : 'Taxa do cartório');
        por('taxa', completo ? brl(taxa, 2) : 'por estado');
        por('busca-rotulo', n > 1 ? 'Busca em ' + n + ' estados' : completo ? 'Busca em ' + medidas[0] : 'Busca por estado');
        por('busca', completo ? brl(busca, 2) : 'por estado');
        por('total', completo ? brl(total, 2) : brl(p.base, 0) + ' + cartório');
        por('barra-rotulo', !completo ? 'A partir de' : n > 1 ? 'Total, ' + n + ' estados' : 'Total em ' + medidas[0]);
        levar(ufs, bens);
    }

    selects.forEach(function (s) {
        s.addEventListener('change', function () {
            selects.forEach(function (o) { o.value = s.value; });
            // Na busca, o campo do topo é o caminho de um estado só; os chips somam vários.
            chips.forEach(function (c) { c.checked = c.value === s.value; });
            pintar();
        });
    });
    chips.forEach(function (c) {
        c.addEventListener('change', function () { if (selects[0]) selects[0].value = (escolhidas()[0] || ''); pintar(); });
    });
    todos('[data-chips]').forEach(function (b) {
        b.parentNode.hidden = false;
        b.addEventListener('click', function () {
            chips.forEach(function (c) { c.checked = b.dataset.chips === 'todos'; });
            if (selects[0]) selects[0].value = (escolhidas()[0] || '');
            pintar();
        });
    });
    if (inicio) inicio.addEventListener('change', pintar);
    // Com vários estados marcados, o botão do topo leva todos, e não só o do campo.
    todos('.fi-cta').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (chips.length && escolhidas().length > 1) { e.preventDefault(); window.location.assign(document.querySelector('[data-pedir]').href); }
        });
    });
    // Voltar do navegador restaura os campos depois do carregamento.
    window.addEventListener('pageshow', pintar);
    pintar();
})();

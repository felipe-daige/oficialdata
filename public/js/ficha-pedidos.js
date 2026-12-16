/* Ficha do Imóvel, tela Pedidos: busca e filtros do histórico, na página aberta. As abas de "Novo pedido" são CSS. */
(function () {
    'use strict';
    document.querySelectorAll('[data-js]').forEach(function (e) { e.hidden = false; });
    var raiz = document.getElementById('pd-historico');
    var busca = document.getElementById('pd-busca');
    if (!raiz || !busca) return;
    var linhas = Array.from(raiz.querySelectorAll('a.pd-linha')), botoes = Array.from(raiz.querySelectorAll('[data-filtro]'));
    var nada = document.getElementById('pd-nada'), tabela = raiz.querySelector('.pd-tabela'), filtro = 'todos';
    var passa = function (l) {
        return filtro === 'todos' || l.dataset.tipo === filtro || l.dataset.grupo === filtro || (filtro === 'meus' && l.dataset.meu === '1');
    };
    var filtrar = function () {
        var q = busca.value.trim().toLowerCase(), algum = false;
        linhas.forEach(function (l) {
            l.hidden = !(passa(l) && (!q || l.dataset.busca.indexOf(q) !== -1));
            if (!l.hidden) algum = true;
        });
        nada.hidden = algum;
        tabela.hidden = !algum;
    };
    var escolher = function (valor) {
        filtro = valor;
        botoes.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.filtro === valor)); });
        filtrar();
    };
    busca.addEventListener('input', filtrar);
    botoes.forEach(function (b) { b.addEventListener('click', function () { escolher(b.dataset.filtro); }); });
    raiz.querySelector('[data-limpar]').addEventListener('click', function () { busca.value = ''; escolher('todos'); busca.focus(); });
})();

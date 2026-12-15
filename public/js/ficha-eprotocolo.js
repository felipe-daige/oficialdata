/* Ficha do Imóvel: formulário do e-Protocolo. As partes ganham linhas; o tabelionato só aparece na escritura pública.
 * O título em PDF é do ficha-campo-pdf.js. A cascata estado → cidade → cartório é do ficha-monitor.js. Quem valida é sempre o servidor. */
(function () {
    'use strict';
    var caixa = document.getElementById('ficha-eprotocolo');
    var form = document.getElementById('ficha-form');
    if (!caixa || !form) return;

    form.querySelectorAll('[data-ep-mais]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var lado = botao.dataset.epMais, lista = form.querySelector('[data-ep-partes="' + lado + '"]');
            var linhas = lista.querySelectorAll('[data-ep-parte]');
            if (linhas.length >= 20) return;
            var nova = linhas[0].cloneNode(true);
            nova.querySelectorAll('input').forEach(function (i) {
                i.value = '';
                i.name = i.name.replace(/\[\d+\]/, '[' + linhas.length + ']');
            });
            lista.appendChild(nova);
            nova.querySelector('input').focus();
        });
    });

    var tipo = form.querySelector('[name="eprotocolo[tipo_documento]"]');
    var tabeliao = form.querySelector('[data-ep-tabeliao]');
    var mostrarTabeliao = function () {
        var escritura = tipo.value === '1';
        tabeliao.hidden = !escritura;
        tabeliao.querySelectorAll('input, select').forEach(function (campo) { campo.disabled = !escritura; });
        ['data_lavratura', 'uf', 'nome'].forEach(function (c) { form.querySelector('[name="eprotocolo[tabeliao][' + c + ']"]').required = escritura; });
    };
    tipo.addEventListener('change', mostrarTabeliao);
    mostrarTabeliao();
})();

/* Ficha do Imóvel: formulário do e-Protocolo. O título em PDF sobe antes da cotação (o servidor da Ficha repassa à API
 * de anexos da OficialData e devolve o código); as partes ganham linhas; o tabelionato só aparece na escritura pública.
 * A cascata estado → cidade → cartório é do ficha-monitor.js. Quem valida é sempre o servidor. */
(function () {
    'use strict';
    var caixa = document.getElementById('ficha-eprotocolo');
    var form = document.getElementById('ficha-form');
    if (!caixa || !form) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var avisar = function (el) { el.dispatchEvent(new Event('input', { bubbles: true })); };

    var arquivo = form.querySelector('[data-ep-arquivo]');
    var status = form.querySelector('[data-ep-status]');
    var titulo = form.querySelector('[name="eprotocolo[titulo]"]');
    arquivo.addEventListener('change', function () {
        titulo.value = '';
        avisar(titulo);
        if (!arquivo.files.length) return;
        var dados = new FormData();
        dados.append('arquivo', arquivo.files[0]);
        status.textContent = 'Enviando o PDF...';
        fetch(caixa.dataset.titulo, { method: 'POST', body: dados, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (x) {
                if (!x.ok || !x.j.titulo) throw new Error((x.j && (x.j.erro || x.j.message)) || 'Não deu para enviar o PDF.');
                titulo.value = x.j.titulo;
                avisar(titulo);
                status.textContent = 'PDF recebido: ' + (x.j.nome || 'título') + '.';
            })
            .catch(function (e) { status.textContent = e.message || 'Não deu para enviar o PDF. Tente de novo.'; });
    });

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

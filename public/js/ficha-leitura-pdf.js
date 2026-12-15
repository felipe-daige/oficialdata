/* Ficha do Imóvel: "Já tenho a matrícula". O PDF sobe antes do preço (o servidor da Ficha repassa à API de anexos da
 * OficialData e devolve o código, como o título do e-Protocolo). Quem valida é sempre o servidor. */
(function () {
    'use strict';
    var caixa = document.getElementById('ficha-leitura');
    var form = document.getElementById('ficha-form');
    if (!caixa || !form) return;
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var arquivo = form.querySelector('[data-lm-arquivo]');
    var status = form.querySelector('[data-lm-status]');
    var anexo = form.querySelector('[name="leitura[anexo]"]');
    var nome = form.querySelector('[name="leitura[nome]"]');
    var avisar = function (el) { el.dispatchEvent(new Event('input', { bubbles: true })); };
    arquivo.addEventListener('change', function () {
        anexo.value = '';
        nome.value = '';
        avisar(anexo);
        if (!arquivo.files.length) return;
        var dados = new FormData();
        dados.append('arquivo', arquivo.files[0]);
        status.textContent = 'Enviando o PDF...';
        fetch(caixa.dataset.arquivo, { method: 'POST', body: dados, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
            .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
            .then(function (x) {
                if (!x.ok || !x.j.anexo) throw new Error((x.j && (x.j.erro || x.j.message)) || 'Não deu para enviar o PDF.');
                anexo.value = x.j.anexo;
                nome.value = x.j.nome || '';
                avisar(anexo);
                status.textContent = 'PDF recebido: ' + (x.j.nome || 'matrícula') + '.';
            })
            .catch(function (e) { status.textContent = e.message || 'Não deu para enviar o PDF. Tente de novo.'; });
    });
})();

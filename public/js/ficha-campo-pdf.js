/* Ficha do Imóvel: o campo de PDF (partials/campo-pdf). Clicar ou soltar o arquivo, ver o nome dele e trocar. O PDF sobe
 * na hora para a rota do campo (`data-url`), que devolve um código em `data-chave`; o formulário leva só o código.
 * O input cobre a área inteira, transparente: clique, teclado e soltar são os do navegador. Quem valida é o servidor. */
(function () {
    'use strict';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var GENERICO = 'Não deu para enviar o PDF. Tente de novo.';
    var tamanho = function (bytes) {
        return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
    };
    var avisar = function (el) { if (el) el.dispatchEvent(new Event('input', { bubbles: true })); };

    function ligar(caixa) {
        var parte = function (nome) { return caixa.querySelector('[data-pdf-' + nome + ']'); };
        var arquivo = caixa.querySelector('input[type="file"]');
        var titulo = parte('titulo'), detalhe = parte('detalhe'), aviso = parte('aviso'), codigo = parte('codigo'), nome = parte('nome');
        var vazio = { titulo: titulo.textContent, detalhe: detalhe.innerHTML };
        var limite = Number(caixa.dataset.limiteMb) || 20;
        var envio = null;

        function mostrar(estado, t, d, a) {
            caixa.dataset.estado = estado;
            titulo.textContent = t;
            if (d === vazio.detalhe) detalhe.innerHTML = d; else detalhe.textContent = d;
            aviso.textContent = a;
        }
        function erro(mensagem) {
            arquivo.value = ''; // deixa escolher o mesmo arquivo outra vez
            mostrar('erro', vazio.titulo, vazio.detalhe, mensagem);
        }
        function guardar(valor, rotulo) {
            codigo.value = valor;
            if (nome) nome.value = rotulo;
            avisar(codigo); // o preço cotado com o arquivo antigo deixa de valer
        }

        arquivo.addEventListener('change', function () {
            if (envio) envio.abort();
            envio = null;
            guardar('', '');
            var f = arquivo.files[0];
            if (!f) return mostrar('vazio', vazio.titulo, vazio.detalhe, '');
            if (f.type !== 'application/pdf' && !/\.pdf$/i.test(f.name)) return erro('Esse arquivo não é PDF. Escolha o PDF que veio do cartório.');
            if (f.size > limite * 1048576) return erro('Esse PDF tem ' + tamanho(f.size) + '. O limite é de até ' + limite + ' MB.');

            var este = envio = new AbortController();
            var dados = new FormData();
            dados.append('arquivo', f);
            mostrar('enviando', f.name, 'Enviando...', 'Enviando o PDF.');
            fetch(caixa.dataset.url, { method: 'POST', body: dados, signal: este.signal, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } })
                .then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) {
                        if (envio !== este) return;
                        var valor = r.ok && j[caixa.dataset.chave];
                        if (valor) {
                            envio = null;
                            guardar(valor, j.nome || f.name);
                            return mostrar('pronto', f.name, 'PDF recebido, ' + tamanho(f.size), 'PDF recebido: ' + f.name + '.');
                        }
                        envio = null;
                        // Só o 422 traz texto nosso; o resto (sessão vencida, muitos envios, queda) vem em inglês ou vazio.
                        erro(r.status === 422 ? j.erro || j.message || GENERICO
                            : r.status === 429 ? 'Muitos envios seguidos. Espere um minuto e tente de novo.'
                            : r.status === 419 ? 'A página ficou aberta muito tempo. Atualize e envie de novo.' : GENERICO);
                    });
                })
                .catch(function () { if (envio === este) { envio = null; erro(GENERICO); } });
        });

        // A área acende enquanto o arquivo está por cima.
        ['dragenter', 'dragover'].forEach(function (t) { arquivo.addEventListener(t, function () { caixa.dataset.arrastando = ''; }); });
        ['dragleave', 'drop', 'dragend'].forEach(function (t) { arquivo.addEventListener(t, function () { delete caixa.dataset.arrastando; }); });

        caixa.pdfPronto = function () {
            if (caixa.dataset.estado === 'enviando') { detalhe.textContent = 'Ainda enviando. Espere só um pouco.'; return false; }
            if (codigo.value || !arquivo.required) return true;
            if (caixa.dataset.estado !== 'erro') erro('Escolha o PDF para continuar.');
            arquivo.focus();
            return false;
        };
    }

    document.querySelectorAll('[data-campo-pdf]').forEach(ligar);
    window.FichaCampoPdf = {
        pronto: function (form) {
            return Array.prototype.every.call(form.querySelectorAll('[data-campo-pdf]'), function (c) { return c.pdfPronto(); });
        },
    };
})();

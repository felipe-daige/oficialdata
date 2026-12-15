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
        // A folha e a barra leem o mesmo número (x-arquivo-andamento).
        function progresso(parte) { caixa.style.setProperty('--aa-progresso', String(parte)); }
        function folha(modo) { var f = caixa.querySelector('.arquivo-andamento'); if (f) f.dataset.modo = modo; }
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

            // XMLHttpRequest, e não fetch: só ele conta quanto do arquivo já subiu.
            var este = envio = new XMLHttpRequest();
            var dados = new FormData();
            dados.append('arquivo', f);
            progresso(0);
            folha('enviar');
            mostrar('enviando', f.name, 'Enviando...', 'Enviando o PDF.');
            este.upload.addEventListener('progress', function (e) {
                if (envio !== este || !e.lengthComputable || e.loaded >= e.total) return;
                progresso(e.loaded / e.total);
                detalhe.textContent = 'Enviando, ' + Math.floor(100 * e.loaded / e.total) + '%';
            });
            // Subiu tudo: daqui em diante quem trabalha é o servidor.
            este.upload.addEventListener('load', function () {
                if (envio !== este) return;
                progresso(1);
                folha('ler');
                detalhe.textContent = 'Conferindo o PDF...';
            });
            este.addEventListener('error', function () { if (envio === este) { envio = null; erro(GENERICO); } });
            este.addEventListener('load', function () {
                if (envio !== este) return;
                envio = null;
                var j = {};
                try { j = JSON.parse(este.responseText) || {}; } catch (_) { /* página de erro no lugar do JSON */ }
                var valor = este.status >= 200 && este.status < 300 && j[caixa.dataset.chave];
                if (valor) {
                    guardar(valor, j.nome || f.name);
                    return mostrar('pronto', f.name, 'PDF recebido, ' + tamanho(f.size), 'PDF recebido: ' + f.name + '.');
                }
                // Só o 422 traz texto nosso; o resto (sessão vencida, muitos envios, queda) vem em inglês ou vazio.
                erro(este.status === 422 ? j.erro || j.message || GENERICO
                    : este.status === 429 ? 'Muitos envios seguidos. Espere um minuto e tente de novo.'
                    : este.status === 419 ? 'A página ficou aberta muito tempo. Atualize e envie de novo.' : GENERICO);
            });
            este.open('POST', caixa.dataset.url);
            este.setRequestHeader('Accept', 'application/json');
            este.setRequestHeader('X-CSRF-TOKEN', csrf);
            este.send(dados);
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

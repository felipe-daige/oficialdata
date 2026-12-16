/* Campo de arquivo (x-campo-arquivo), o mesmo na Ficha e na OficialData: clicar ou soltar o arquivo, ver o nome dele e
 * trocar. O arquivo sobe na hora para a rota do campo (`data-url`), que devolve um código em `data-chave`; o formulário
 * leva só o código (campo escondido, ou `aoMudar` de quem montou). O input cobre a área inteira, transparente: clique,
 * teclado e soltar são os do navegador. Quem valida é o servidor.
 * - Ficha: o campo vem no HTML e é ligado sozinho.
 * - Telas da OficialData que montam o formulário no JavaScript: `CampoArquivo.montar(onde, opcoes)`, a partir do
 *   <template data-campo-arquivo-modelo> que o layout deixa na página. */
(function () {
    'use strict';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var GENERICO = 'Não deu para enviar o PDF. Tente de novo.';
    var tamanho = function (bytes) {
        return bytes < 1048576 ? Math.max(1, Math.round(bytes / 1024)) + ' KB' : (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
    };
    var avisar = function (el) { if (el) el.dispatchEvent(new Event('input', { bubbles: true })); };

    function ligar(caixa, opcoes) {
        if (caixa.pdfPronto) return;
        opcoes = opcoes || {};
        var parte = function (nome) { return caixa.querySelector('[data-pdf-' + nome + ']'); };
        var arquivo = caixa.querySelector('input[type="file"]');
        var titulo = parte('titulo'), detalhe = parte('detalhe'), aviso = parte('aviso'), codigo = parte('codigo'), nome = parte('nome');
        var vazio = { titulo: titulo.textContent, detalhe: detalhe.innerHTML };
        var limite = Number(caixa.dataset.limiteMb) || 20;
        var jpg = /jpg/.test(caixa.dataset.aceita || '');
        var envio = null;

        function mostrar(estado, t, d, a) {
            caixa.dataset.estado = estado;
            delete caixa.dataset.conferindo;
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
            if (codigo) { codigo.value = valor; avisar(codigo); } // o preço cotado com o arquivo antigo deixa de valer
            if (nome) nome.value = rotulo;
            caixa.dataset.codigo = valor;
            if (opcoes.aoMudar) opcoes.aoMudar(valor, rotulo);
        }

        arquivo.addEventListener('change', function () {
            if (envio) envio.abort();
            envio = null;
            guardar('', '');
            var f = arquivo.files[0];
            if (!f) return mostrar('vazio', vazio.titulo, vazio.detalhe, '');
            var ehPdf = f.type === 'application/pdf' || /\.pdf$/i.test(f.name);
            var ehJpg = f.type === 'image/jpeg' || /\.jpe?g$/i.test(f.name);
            if (!ehPdf && !(jpg && ehJpg)) return erro(jpg ? 'Esse arquivo não é PDF nem JPG. Escolha outro.' : 'Esse arquivo não é PDF. Escolha o PDF que veio do cartório.');
            if (f.size > limite * 1048576) return erro('Esse arquivo tem ' + tamanho(f.size) + '. O limite é de até ' + limite + ' MB.');
            var oque = ehPdf ? 'PDF' : 'arquivo';

            // XMLHttpRequest, e não fetch: só ele conta quanto do arquivo já subiu.
            var este = envio = new XMLHttpRequest();
            var dados = new FormData();
            dados.append('arquivo', f);
            progresso(0);
            folha('enviar');
            mostrar('enviando', f.name, 'Enviando...', 'Enviando o ' + oque + '.');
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
                caixa.dataset.conferindo = '';
                detalhe.textContent = 'Conferindo o ' + oque + '...';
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
                    return mostrar('pronto', f.name, oque + ' recebido, ' + tamanho(f.size), oque + ' recebido: ' + f.name + '.');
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
            if (caixa.dataset.estado === 'enviando') {
                detalhe.textContent = 'conferindo' in caixa.dataset ? 'Ainda conferindo o arquivo. Espere só um pouco.' : 'Ainda enviando. Espere só um pouco.';
                return false;
            }
            if (caixa.dataset.codigo || !arquivo.required) return true;
            if (caixa.dataset.estado !== 'erro') erro(jpg ? 'Escolha o arquivo para continuar.' : 'Escolha o PDF para continuar.');
            arquivo.focus();
            return false;
        };
    }

    /** Cria o campo pelo modelo da página. opcoes: rotulo, url, chave, aceita ('pdf' ou 'pdf,jpg'), limiteMb, aoMudar(codigo, nome). */
    function montar(onde, opcoes) {
        var modelo = document.querySelector('template[data-campo-arquivo-modelo]');
        if (!modelo) return null;
        var caixa = modelo.content.firstElementChild.cloneNode(true);
        caixa.dataset.url = opcoes.url;
        caixa.dataset.chave = opcoes.chave || 'token';
        caixa.dataset.aceita = opcoes.aceita || 'pdf';
        if (opcoes.limiteMb) caixa.dataset.limiteMb = String(opcoes.limiteMb);
        var rotulo = caixa.querySelector('[data-pdf-rotulo]'), arquivo = caixa.querySelector('input[type="file"]');
        if (rotulo) rotulo.textContent = opcoes.rotulo || '';
        if (/jpg/.test(caixa.dataset.aceita)) {
            caixa.querySelector('[data-pdf-titulo]').textContent = 'Escolher o arquivo';
            var soltar = caixa.querySelector('.campo-arquivo__soltar');
            caixa.querySelector('[data-pdf-detalhe]').replaceChildren(soltar || '', 'PDF ou JPG, até ' + (caixa.dataset.limiteMb || 20) + ' MB');
        }
        arquivo.setAttribute('aria-label', opcoes.rotulo || 'Arquivo');
        arquivo.accept = /jpg/.test(caixa.dataset.aceita) ? 'application/pdf,.pdf,image/jpeg,.jpg,.jpeg' : 'application/pdf,.pdf';
        arquivo.required = opcoes.obrigatorio !== false;
        caixa.querySelectorAll('[data-pdf-codigo], [data-pdf-nome]').forEach(function (e) { e.remove(); });
        onde.appendChild(caixa);
        ligar(caixa, opcoes);
        return caixa;
    }

    // Um campo só da Ficha ou montado de novo depois que a página trocou (SPA da OficialData) também é ligado aqui.
    document.querySelectorAll('[data-campo-pdf]').forEach(function (c) { ligar(c); });
    window.CampoArquivo = {
        ligar: ligar,
        montar: montar,
        /** Tudo pronto para seguir? Se não, o campo diz o que falta. */
        pronto: function (raiz) {
            return Array.prototype.every.call(raiz.querySelectorAll('[data-campo-pdf]'), function (c) { return !c.pdfPronto || c.pdfPronto(); });
        },
    };
})();

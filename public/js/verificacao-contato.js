/**
 * Peças da confirmação de WhatsApp (docs/plataforma/verificacao-celular.md), usadas pelo modal
 * do layout e pela tela de trava /app/verificar-contato.
 *
 * Regra do Felipe (20/11/2026): o servidor recebe SEMPRE só dígitos. A máscara é só para os olhos;
 * quem envia lê `VerificacaoContato.digitos()`.
 */
(function () {
    if (window.VerificacaoContato) return;

    function digitos(valor) {
        return String(valor || '').replace(/\D/g, '');
    }

    /** (67) 99999-8888 enquanto digita; máximo 11 dígitos. */
    function formatarTelefone(valor) {
        var d = digitos(valor).slice(0, 11);
        if (d.length <= 2) return d.length ? '(' + d : '';
        var ddd = '(' + d.slice(0, 2) + ') ';
        var resto = d.slice(2);
        if (resto.length <= 4) return ddd + resto;
        var corte = resto.length === 9 ? 5 : 4;
        return ddd + resto.slice(0, corte) + '-' + resto.slice(corte);
    }

    function mascaraTelefone(input) {
        if (!input || input.dataset.mascaraLigada) return;
        input.dataset.mascaraLigada = '1';
        input.setAttribute('inputmode', 'numeric');
        input.setAttribute('maxlength', '15');
        input.addEventListener('input', function () {
            input.value = formatarTelefone(input.value);
        });
        input.value = formatarTelefone(input.value);
        // No envio do formulário, o campo vai só com dígitos.
        var form = input.form;
        if (form) {
            form.addEventListener('submit', function () {
                input.value = digitos(input.value);
                // Envio por AJAX não recarrega a página: a máscara volta assim que o envio leu os dígitos.
                setTimeout(function () { input.value = formatarTelefone(input.value); }, 0);
            });
        }
    }

    /**
     * Seis caixas de um dígito: só aceita número, avança sozinho, volta no Backspace, aceita colar
     * o código inteiro (inclusive "482 913" ou "Código: 482913") e chama `aoCompletar(codigo)`
     * quando as seis estão cheias.
     */
    function caixasCodigo(raiz, aoCompletar) {
        var caixas = Array.prototype.slice.call(raiz.querySelectorAll('[data-otp-caixa]'));
        if (!caixas.length) return null;

        function valor() {
            return caixas.map(function (c) { return c.value; }).join('');
        }
        function preencher(texto, inicio) {
            var d = digitos(texto).split('');
            for (var i = inicio || 0; i < caixas.length && d.length; i++) caixas[i].value = d.shift();
            var proxima = caixas.find(function (c) { return !c.value; });
            (proxima || caixas[caixas.length - 1]).focus();
            if (valor().length === caixas.length && aoCompletar) aoCompletar(valor());
        }

        caixas.forEach(function (caixa, i) {
            caixa.addEventListener('input', function () {
                var d = digitos(caixa.value);
                if (d.length > 1) { caixa.value = ''; return preencher(d, i); } // autocompletar do celular
                caixa.value = d;
                if (d && i < caixas.length - 1) caixas[i + 1].focus();
                if (valor().length === caixas.length && aoCompletar) aoCompletar(valor());
            });
            caixa.addEventListener('keydown', function (e) {
                if (e.key === 'Backspace' && !caixa.value && i > 0) { caixas[i - 1].value = ''; caixas[i - 1].focus(); e.preventDefault(); }
                if (e.key === 'ArrowLeft' && i > 0) { caixas[i - 1].focus(); e.preventDefault(); }
                if (e.key === 'ArrowRight' && i < caixas.length - 1) { caixas[i + 1].focus(); e.preventDefault(); }
                // Bloqueia letra e símbolo na origem; teclas de controle passam.
                if (e.key.length === 1 && !/\d/.test(e.key) && !e.ctrlKey && !e.metaKey) e.preventDefault();
            });
            caixa.addEventListener('paste', function (e) {
                var texto = (e.clipboardData || window.clipboardData).getData('text');
                e.preventDefault();
                preencher(texto, i);
            });
            caixa.addEventListener('focus', function () { caixa.select(); });
        });

        return {
            valor: valor,
            limpar: function () { caixas.forEach(function (c) { c.value = ''; }); caixas[0].focus(); },
            focar: function () { (caixas.find(function (c) { return !c.value; }) || caixas[0]).focus(); },
            erro: function (ligado) { raiz.classList.toggle('otp--erro', !!ligado); },
            travar: function (ligado) { caixas.forEach(function (c) { c.disabled = !!ligado; }); },
        };
    }

    window.VerificacaoContato = {
        digitos: digitos,
        formatarTelefone: formatarTelefone,
        mascaraTelefone: mascaraTelefone,
        caixasCodigo: caixasCodigo,
    };
})();

/* Campos da Ficha do Imóvel. O telefone continua com mascaras-formulario.js. */
(function () {
    'use strict';

    const campos = '[data-mascara], [data-confirma]';
    const digitos = valor => valor.replace(/\D/g, '');
    const alfanumerico = valor => valor.replace(/[^A-Z0-9]/gi, '').toUpperCase();
    const pesosCnpj = [
        [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
        [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
    ];

    const dominios = new Map([
        ['gmail.con', 'gmail.com'], ['gmail.co', 'gmail.com'], ['gmial.com', 'gmail.com'],
        ['gamil.com', 'gmail.com'], ['gmal.com', 'gmail.com'], ['hotmail.con', 'hotmail.com'],
        ['hotmal.com', 'hotmail.com'], ['hotmial.com', 'hotmail.com'], ['hotmil.com', 'hotmail.com'],
        ['outlook.con', 'outlook.com'], ['outlok.com', 'outlook.com'], ['yahoo.con', 'yahoo.com'],
        ['yahoo.com.b', 'yahoo.com.br'], ['icloud.con', 'icloud.com'], ['bol.com', 'bol.com.br'],
        ['uol.com', 'uol.com.br'],
    ]);
    const sugestoes = new WeakMap();

    function sugestaoEmail(valor) {
        const partes = /^([^@\s]+)@([^@\s]+)$/.exec(valor);
        const dominio = partes && dominios.get(partes[2].toLowerCase());
        return dominio ? partes[1] + '@' + dominio : null;
    }

    function atualizarSugestao(campo, final) {
        const atual = sugestoes.get(campo);
        if (atual?.valor === campo.value) return;
        atual?.aviso.remove();
        sugestoes.delete(campo);

        const sugerido = final && sugestaoEmail(campo.value);
        const rotulo = sugerido && campo.closest('label');
        if (!rotulo) return;

        const aviso = document.createElement('p');
        aviso.className = 'fi-sugestao';
        aviso.setAttribute('role', 'status');

        const botao = document.createElement('button');
        botao.type = 'button';
        botao.textContent = sugerido;
        botao.addEventListener('click', () => {
            campo.value = sugerido;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.focus();
        });

        aviso.append('Você quis dizer ', botao, '?');
        rotulo.after(aviso);
        sugestoes.set(campo, { valor: campo.value, aviso });
    }

    function digitoVerificador(soma) {
        const resto = soma % 11;
        return resto < 2 ? 0 : 11 - resto;
    }

    // Gêmeo de App\Support\Cpf::valido e ::dv. Mudou num lado, mude no outro.
    function cpfValido(cpf) {
        if (!/^\d{11}$/.test(cpf) || /^(\d)\1{10}$/.test(cpf)) return false;
        const base = cpf.slice(0, 9);
        const calcular = numeros => digitoVerificador([...numeros].reduce(
            (soma, numero, i) => soma + Number(numero) * (numeros.length + 1 - i), 0
        ));
        const primeiro = calcular(base);
        return cpf.endsWith(String(primeiro) + calcular(base + primeiro));
    }

    // Gêmeo de App\Support\Cnpj::valido e ::dv. Mudou num lado, mude no outro.
    function cnpjValido(cnpj) {
        if (!/^[A-Z0-9]{12}\d{2}$/.test(cnpj) || /^(.)\1{13}$/.test(cnpj)) return false;
        let base = cnpj.slice(0, 12);
        for (const pesos of pesosCnpj) {
            base += digitoVerificador(pesos.reduce(
                (soma, peso, i) => soma + (base.charCodeAt(i) - 48) * peso, 0
            ));
        }
        return cnpj === base;
    }

    // Gêmeo de App\Support\Documento::normalizar. Mudou num lado, mude no outro.
    function normalizarDocumento(valor) {
        const numeros = digitos(valor);
        const letrasENumeros = alfanumerico(valor);
        if (letrasENumeros === numeros || cnpjValido(letrasENumeros)) return letrasENumeros;
        if ([11, 14].includes(numeros.length)) return numeros;
        return letrasENumeros.length === 14 ? letrasENumeros : numeros;
    }

    // Gêmeo de App\Support\Documento::valido. Mudou num lado, mude no outro.
    function documentoValido(valor) {
        const documento = normalizarDocumento(valor);
        return cpfValido(documento) || cnpjValido(documento);
    }

    function documentoParaMascara(valor) {
        const documento = alfanumerico(valor);
        // Preserve as letras de um CNPJ incompleto. A normalização também remove rótulos colados.
        return documento.length >= 14 && [11, 14].includes(digitos(valor).length)
            ? normalizarDocumento(valor)
            : documento;
    }

    function formatarDocumento(valor) {
        const documento = documentoParaMascara(valor);
        if (documento.length > 14) return valor;

        const padrao = /^\d{0,11}$/.test(documento) ? '###.###.###-##' : '##.###.###/####-##';
        let posicao = 0;
        let resultado = '';
        for (const caractere of padrao) {
            if (posicao === documento.length) break;
            resultado += caractere === '#' ? documento[posicao++] : caractere;
        }
        return resultado;
    }

    // O ponto é milhar, como no exemplo do campo (2.500,00). Vira decimal só onde não pode ser milhar:
    // depois de quatro números sem ponto (2500.50 colado) ou no fim, depois de R$ 1.000 ou mais
    // (2.500 e o ponto: como milhar o aluguel passaria do teto). Tratar "2." ou "125.00" como decimal
    // fazia 2.500 digitado virar 2,50 e o apagar de 125.000 virar R$ 125,00.
    function pontoDecimal(valor) {
        const ultimo = valor.lastIndexOf('.');
        if (ultimo < 0) return false;
        const antes = valor.slice(0, ultimo);
        const depois = valor.slice(ultimo + 1);
        if (depois.length > 2) return false;
        if (!/^\d{1,3}(?:\.\d{3})*$/.test(antes)) return true;
        return depois === '' && Number(digitos(antes)) >= 1000;
    }

    function formatarMoeda(valor, final) {
        const semSimbolo = valor.replace(/[^\d.,]/g, '');
        let decimal = semSimbolo;
        if (/^\d{1,3}(?:,\d{3})+\.\d{1,2}$/.test(semSimbolo)) {
            // 2,500.00: os dois sinais, com o ponto por último. Só o americano escreve assim.
            decimal = semSimbolo.replace(/,/g, '').replace('.', ',');
        } else if (!semSimbolo.includes(',') && pontoDecimal(semSimbolo)) {
            const ultimo = semSimbolo.lastIndexOf('.');
            decimal = semSimbolo.slice(0, ultimo) + ',' + semSimbolo.slice(ultimo + 1);
        }
        const [parteInteira, ...partesDecimais] = decimal.split(',');
        const centavos = digitos(partesDecimais.join('')).slice(0, 2);
        const inteiro = digitos(parteInteira).replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');

        if (partesDecimais.length && (centavos || !final)) return (inteiro || '0') + ',' + centavos;
        return inteiro;
    }

    function formatar(tipo, valor, { final = false } = {}) {
        switch (tipo) {
            case 'documento': return formatarDocumento(valor);
            case 'matricula': return digitos(valor).slice(0, 20);
            case 'cartorio': return digitos(valor).slice(0, 3);
            case 'moeda': return formatarMoeda(valor, final);
            case 'safra': return digitos(valor).slice(0, 8).replace(/^(\d{4})(?=\d)/, '$1/');
            case 'nome': return final ? valor.trim().replace(/\s+/g, ' ') : valor;
            case 'email': return final ? valor.trim().toLowerCase() : valor;
            default: return valor;
        }
    }

    function erroDocumento(valor, aceita) {
        const documento = documentoParaMascara(valor);
        if (aceita === 'cpf') {
            if (!/^\d{11}$/.test(documento)) return 'Informe um CPF com 11 números.';
            return cpfValido(documento) ? '' : 'Informe um CPF válido.';
        }

        if (documento.length > 14) return 'O CPF ou CNPJ tem números a mais.';
        if (documento.length !== 14 && !/^\d{11}$/.test(documento)) return 'Faltam números no CPF ou CNPJ.';
        return documentoValido(documento) ? '' : 'Informe um CPF ou CNPJ válido.';
    }

    function erro(tipo, valor, { aceita, igual } = {}) {
        if (!valor) return '';
        switch (tipo) {
            case 'documento': return erroDocumento(valor, aceita);
            case 'matricula': return /^0+$/.test(valor) ? 'Informe o número da matrícula.' : '';
            case 'cartorio': return /^0+$/.test(valor) ? 'Informe só o número do cartório, como 2.' : '';
            case 'moeda': {
                const aluguel = Number(valor.replace(/\./g, '').replace(',', '.'));
                if (aluguel < 100) return 'Informe o aluguel mensal em reais, por exemplo 2.500.';
                if (aluguel > 1000000) return 'Confira o aluguel: o valor passou de R$ 1.000.000.';
                return '';
            }
            case 'safra': return /^\d{4}\/\d{4}$/.test(valor) ? '' : 'Informe a safra como 2025/2026.';
            case 'nome': return /\p{L}/u.test(valor) ? '' : 'Escreva o nome com letras, não o número do documento.';
            case 'confirmacao': return valor === igual ? '' : 'As duas senhas não são iguais.';
            default: return '';
        }
    }

    function reposicionarCursor(campo, anterior, formatado, selecao) {
        const antesDoCursor = anterior.slice(0, selecao);
        const quantidade = alfanumerico(antesDoCursor).length;
        let posicao = 0;
        let contados = 0;
        while (posicao < formatado.length && contados < quantidade) {
            if (/[A-Z0-9]/i.test(formatado[posicao++])) contados++;
        }
        if (campo.dataset.mascara === 'moeda' && formatado[posicao] === ',' && /[.,]$/.test(antesDoCursor)) {
            posicao++;
        }
        campo.setSelectionRange(posicao, posicao);
    }

    function aplicar(campo, final = false) {
        const { mascara, aceita, confirma } = campo.dataset;
        if (confirma) {
            const original = campo.form?.elements.namedItem(confirma);
            campo.setCustomValidity(erro('confirmacao', campo.value, { igual: original?.value }));
            return;
        }
        if (!mascara || mascara === 'telefone') return;

        if (mascara === 'documento') {
            campo.inputMode = aceita === 'cpf' ? 'numeric' : 'text';
            campo.autocapitalize = 'characters';
            campo.autocomplete = 'off';
            campo.spellcheck = false;
            campo.removeAttribute('maxlength');
        } else if (['matricula', 'cartorio', 'safra'].includes(mascara)) {
            campo.inputMode = 'numeric';
        } else if (mascara === 'moeda') {
            campo.inputMode = 'decimal';
            campo.placeholder = 'Ex.: 2.500,00';
        }

        const anterior = campo.value;
        const formatado = formatar(mascara, anterior, { final, aceita });
        if (formatado !== anterior) {
            const selecao = campo.selectionStart;
            campo.value = formatado;
            if (document.activeElement === campo && selecao != null) reposicionarCursor(campo, anterior, formatado, selecao);
        }
        campo.setCustomValidity(erro(mascara, formatado, { aceita }));
    }

    function iniciar(raiz) {
        if (raiz.matches?.(campos)) aplicar(raiz);
        raiz.querySelectorAll?.(campos).forEach(campo => aplicar(campo));
    }

    function vazio(campo) {
        return ['checkbox', 'radio'].includes(campo.type) ? !campo.checked : !campo.value;
    }

    function validar(form) {
        const elementos = Array.from(form.elements);
        elementos.forEach(campo => {
            if (campo.dataset.mascara === 'telefone') window.MascarasFormulario?.aplicar(campo);
            else if (campo.matches(campos)) aplicar(campo, true);
        });

        for (const campo of elementos) {
            if (campo.disabled || ['hidden', 'submit', 'button', 'reset', 'file'].includes(campo.type) ||
                campo.closest('[hidden]') || (vazio(campo) && campo.closest('details:not([open])'))) continue;
            if (!campo.checkValidity || campo.checkValidity()) continue;

            let fechado;
            while ((fechado = campo.closest('details:not([open])'))) fechado.open = true;
            campo.reportValidity();
            campo.focus();
            return false;
        }
        return true;
    }

    ['input', 'change', 'focusout'].forEach(tipo => {
        document.addEventListener(tipo, evento => {
            const campo = evento.target;
            if (evento.isComposing) return;
            if (campo.matches?.(campos)) {
                const final = tipo !== 'input';
                aplicar(campo, final);
                if (campo.dataset.mascara === 'email') atualizarSugestao(campo, final);
            }
            if (campo.name === 'password') {
                campo.form?.querySelectorAll('[data-confirma="password"]').forEach(confirmacao => aplicar(confirmacao));
            }
        }, true);
    });

    document.addEventListener('submit', evento => {
        const form = evento.target;
        if (!form.noValidate && form.querySelector(campos) && !validar(form)) evento.preventDefault();
    }, true);

    function iniciarPagina() {
        iniciar(document);
        new MutationObserver(alteracoes => {
            alteracoes.forEach(alteracao => alteracao.addedNodes.forEach(no => {
                if (no.nodeType === 1) iniciar(no);
            }));
        }).observe(document.body, { childList: true, subtree: true });
    }

    window.FichaMascaras = { formatar, erro, normalizarDocumento, documentoValido, aplicar, iniciar, validar, sugestaoEmail };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciarPagina);
    else iniciarPagina();
})();

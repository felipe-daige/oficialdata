/* Máscaras compartilhadas: carga direta, autofill e formulários inseridos pelo SPA. */
(function () {
    'use strict';
    const ddds = new Set('11 12 13 14 15 16 17 18 19 21 22 24 27 28 31 32 33 34 35 37 38 41 42 43 44 45 46 47 48 49 51 53 54 55 61 62 63 64 65 66 67 68 69 71 73 74 75 77 79 81 82 83 84 85 86 87 88 89 91 92 93 94 95 96 97 98 99'.split(' '));
    const digits = value => String(value || '').replace(/\D/g, '');
    function nacional(value) {
        const d = digits(value);
        return [12, 13].includes(d.length) && d.startsWith('55') ? d.slice(2) : d;
    }
    function erroTelefone(value) {
        if (!value) return '';
        const d = nacional(value);
        if (/[^\d\s()+.\-]/.test(value) || ![10, 11].includes(d.length)) return 'Informe DDD + telefone completo: (11) 91234-5678.';
        if (!ddds.has(d.slice(0, 2))) return 'Informe um DDD brasileiro válido com 2 dígitos.';
        if (d.length === 11 && d[2] !== '9') return 'O celular deve começar com 9 após o DDD.';
        if (d.length === 10 && !/[2-5]/.test(d[2])) return 'Falta o nono dígito do celular após o DDD.';
        return '';
    }
    function telefone(value) {
        if (/[^\d\s()+.\-]/.test(value)) return value;
        const d = nacional(value);
        // Excesso fica visível e inválido: nunca transformar um número longo em outro telefone.
        if (d.length > 11) return value;
        if (!d) return '';
        if (d.length <= 2) return '(' + d;
        const corte = d.length > 10 ? 7 : 6;
        return '(' + d.slice(0, 2) + ') ' + d.slice(2, corte) + (d.length > corte ? '-' + d.slice(corte) : '');
    }
    function padrao(value, pattern) {
        const raw = String(value).replace(/[^a-z0-9]/gi, '').toUpperCase();
        if (raw.length > (pattern.match(/#/g) || []).length) return value;
        let i = 0, output = '';
        for (const char of pattern) {
            if (i >= raw.length) break;
            output += char === '#' ? raw[i++] : char;
        }
        return output;
    }
    function tipo(input) {
        if (!input || input.tagName !== 'INPUT' || ['hidden', 'checkbox', 'radio', 'file'].includes(input.type)) return null;
        const key = input.dataset.mascara || input.name || input.id;
        if (['telefone', 'celular', 'whatsapp', 'wa-ficha-telefone', 'wa-nova-telefone'].includes(key)) return 'telefone';
        if (['cpf', 'cnpj', 'cep', 'oab_numero'].includes(key)) return key;
        return null;
    }
    function aplicar(input) {
        const t = tipo(input);
        if (!t) return;
        const before = input.value;
        const caret = input.selectionStart;
        const after = t === 'oab_numero' ? before.toUpperCase().replace(/[^A-Z0-9]/g, '') : t === 'telefone' ? telefone(before) : padrao(before, { cpf: '###.###.###-##', cnpj: '##.###.###/####-##', cep: '#####-###' }[t]);
        if (before !== after) {
            input.value = after;
            if (caret !== null) {
                const count = before.slice(0, caret).replace(/[^a-z0-9]/gi, '').length;
                let pos = 0, seen = 0;
                while (pos < after.length && seen < count) if (/[a-z0-9]/i.test(after[pos++])) seen++;
                try { input.setSelectionRange(pos, pos); } catch (_) { /* input sem seleção */ }
            }
        }
        input.inputMode = ['cnpj', 'oab_numero'].includes(t) ? 'text' : t === 'telefone' ? 'tel' : 'numeric';
        // Deixa a colagem completa chegar para validar, inclusive o +55.
        input.removeAttribute('maxlength');
        if (t === 'telefone') {
            input.placeholder = '(11) 91234-5678';
            input.setCustomValidity(erroTelefone(after));
        } else if (t === 'oab_numero') {
            input.setCustomValidity(after && !/^\d{1,7}[A-Z]?$/.test(after) ? 'Informe até 7 números e, se houver, a letra da OAB.' : '');
        } else {
            const raw = after.replace(/[^a-z0-9]/gi, '');
            const valid = t === 'cnpj' ? /^[a-z0-9]{12}\d{2}$/i.test(raw) : new RegExp('^\\d{' + (t === 'cpf' ? 11 : 8) + '}$').test(raw);
            input.setCustomValidity(after && !valid ? 'Informe o ' + t.toUpperCase() + ' completo.' : '');
        }
    }
    window.MascarasFormulario = { telefone, erroTelefone, aplicar };
    function iniciar(root) {
        if (root.matches?.('input')) aplicar(root);
        root.querySelectorAll?.('input').forEach(aplicar);
    }
    // Bubble: reaplica depois dos handlers locais sem duplicar listeners em navegação SPA.
    ['input', 'change', 'focusout'].forEach(event => document.addEventListener(event, e => aplicar(e.target)));
    document.addEventListener('submit', e => {
        iniciar(e.target);
        // Wizards com fases escondidas mostram seus erros pelo controlador local.
        if (e.target.id === 'signup-form') return;
        const invalid = [...e.target.querySelectorAll('input')].find(input => tipo(input) && !input.disabled && !input.checkValidity());
        if (invalid) { e.preventDefault(); e.stopImmediatePropagation(); invalid.reportValidity(); }
    }, true);
    function boot() {
        iniciar(document);
        new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
            if (node.nodeType === 1) iniciar(node);
        }))).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();

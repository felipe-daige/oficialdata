/*
 * Contador do mínimo da finalidade (LGPD) em TODO campo de finalidade, em qualquer tela (Felipe, 26/11/2026).
 *
 * Delegado no documento, como as máscaras: vale para carga direta, modal, navegação do SPA e campo criado depois
 * (cartão da Clara, drawer do canvas), sem cada tela ligar nada. O contador aparece no foco e acompanha a
 * digitação, logo abaixo do campo.
 *
 * Quem é campo de finalidade: `data-finalidade-min` explícito, ou `name`/`id`/atributo `data-*` com
 * "finalidade" (fora "imovel": a finalidade do imóvel é uma escolha, não texto). `data-sem-contador` fica de
 * fora (campo sem mínimo, como a certidão assistida do TJGO, ou com contador próprio).
 *
 * O mínimo: `data-finalidade-min`, `data-minimo`, `data-min` ou `minlength` do campo; senão o
 * `data-finalidade-min` do container mais próximo; senão a meta `finalidade-min` (config do servidor).
 * Conta o texto aparado, como o servidor valida.
 */
(function () {
    'use strict';
    if (window.__finalidadeContador) return;
    window.__finalidadeContador = true;

    let seq = 0;
    const padrao = () => parseInt(document.querySelector('meta[name="finalidade-min"]')?.content || '', 10) || 10;

    function ehFinalidade(el) {
        if (!el || !el.tagName) return false;
        const texto = el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && ['text', 'search', ''].includes(el.type));
        if (!texto || el.hasAttribute('data-sem-contador')) return false;
        if (el.hasAttribute('data-finalidade-min')) return true;
        const chaves = [el.name || '', el.id || '']
            .concat(Array.from(el.attributes).filter(a => a.name.startsWith('data-')).map(a => a.name))
            .join(' ').toLowerCase();
        return chaves.includes('finalidade') && !chaves.includes('imovel');
    }

    function minimo(el) {
        const proprio = el.dataset.finalidadeMin || el.dataset.minimo || el.dataset.min || el.getAttribute('minlength');
        const herdado = el.closest('[data-finalidade-min]')?.dataset.finalidadeMin;
        const n = parseInt(proprio || herdado || '', 10);
        return n > 0 ? n : padrao();
    }

    // Logo abaixo do campo. Numa linha flex (campo + botão), abaixo da LINHA: ao lado, o texto espremeria o campo.
    function contadorDe(el) {
        const ids = (el.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        const existente = ids.map(id => document.getElementById(id)).find(e => e && e.hasAttribute('data-contador-finalidade'));
        if (existente) return existente;
        const c = document.createElement('small');
        c.className = 'finalidade-contador';
        c.id = 'finalidade-contador-' + (++seq);
        c.setAttribute('data-contador-finalidade', '');
        const pai = el.parentElement;
        const estilo = pai ? getComputedStyle(pai) : null;
        const linha = estilo && /flex/.test(estilo.display) && !/column/.test(estilo.flexDirection) && pai.tagName !== 'LABEL';
        (linha ? pai : el).insertAdjacentElement('afterend', c);
        el.setAttribute('aria-describedby', ids.concat(c.id).join(' '));
        return c;
    }

    function atualizar(el) {
        if (!ehFinalidade(el)) return;
        const min = minimo(el);
        const n = String(el.value || '').trim().length;
        const c = contadorDe(el);
        const falta = min - n;
        c.dataset.ok = falta <= 0 ? '1' : '0';
        c.textContent = `${n}/${min} caracteres · ` + (falta <= 0 ? 'mínimo atingido' : (falta === 1 ? 'falta 1' : `faltam ${falta}`));
    }

    ['focusin', 'input', 'change'].forEach(evento => document.addEventListener(evento, e => atualizar(e.target), true));
})();

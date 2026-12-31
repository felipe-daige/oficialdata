/*
 * Campo "Motivo da consulta" (finalidade LGPD): a MESMA peça em todo campo de motivo, em qualquer tela.
 *
 * - Contador do mínimo (Felipe, 26/11/2026): aparece no foco, logo abaixo do campo, e acompanha a digitação.
 *   Com o texto de um atalho no campo ele some (Felipe, 31/12/2026): o texto pronto já cumpre o mínimo.
 * - Atalhos (Felipe, 15/12/2026): embaixo do campo (e do contador), os mesmos botões de motivo pronto em toda tela.
 *   O clique escreve o texto no campo, que segue editável. A lista vem do servidor, no `<script
 *   type="application/json" id="motivo-atalhos-dados">` dos layouts (`App\Support\MotivoAtalhos`): `atalhos` e
 *   `ultimo` (o último motivo que a pessoa gravou numa consulta, que vira o primeiro botão).
 *
 * Delegado no documento e num MutationObserver, como as máscaras: vale para carga direta, modal, navegação do SPA e
 * campo criado depois (cartão da Clara, drawer do canvas, formulário montado pelo JS), sem cada tela ligar nada.
 *
 * Quem é campo de motivo: `data-finalidade-min` explícito, ou `name`/`id`/atributo `data-*` com "finalidade" (fora
 * "imovel": a finalidade do imóvel é uma escolha, não texto). `data-sem-contador` tira o contador e
 * `data-sem-atalhos` tira os atalhos (a certidão assistida do TJGO usa os dois: ali o campo descreve o pedido).
 *
 * O mínimo: `data-finalidade-min`, `data-minimo`, `data-min` ou `minlength` do campo; senão o
 * `data-finalidade-min` do container mais próximo; senão a meta `finalidade-min` (config do servidor).
 * Conta o texto aparado, como o servidor valida.
 *
 * Tela que troca o valor por código (reset ao abrir um modal) chama `window.campoMotivo.atualizar(campo)`: valor
 * escrito por JS não dispara evento, e o contador e o atalho marcado ficariam com o texto anterior.
 */
(function () {
    'use strict';
    if (window.__finalidadeContador) return;
    window.__finalidadeContador = true;

    let seq = 0;
    const padrao = () => parseInt(document.querySelector('meta[name="finalidade-min"]')?.content || '', 10) || 10;

    function ehMotivo(el) {
        if (!el || !el.tagName) return false;
        const texto = el.tagName === 'TEXTAREA' || (el.tagName === 'INPUT' && ['text', 'search', ''].includes(el.type));
        if (!texto) return false;
        if (el.hasAttribute('data-finalidade-min')) return true;
        const chaves = [el.name || '', el.id || '']
            .concat(Array.from(el.attributes).filter(a => a.name.startsWith('data-')).map(a => a.name))
            .join(' ').toLowerCase();
        return chaves.includes('finalidade') && !chaves.includes('imovel');
    }

    const querContador = el => ehMotivo(el) && !el.hasAttribute('data-sem-contador');
    const querAtalhos = el => ehMotivo(el) && !el.hasAttribute('data-sem-atalhos');

    function minimo(el) {
        const proprio = el.dataset.finalidadeMin || el.dataset.minimo || el.dataset.min || el.getAttribute('minlength');
        const herdado = el.closest('[data-finalidade-min]')?.dataset.finalidadeMin;
        const n = parseInt(proprio || herdado || '', 10);
        return n > 0 ? n : padrao();
    }

    // Logo abaixo do campo. Numa linha flex (campo + botão), abaixo da LINHA: ao lado, o texto espremeria o campo.
    function ancora(el) {
        const pai = el.parentElement;
        const estilo = pai ? getComputedStyle(pai) : null;
        const linha = estilo && /flex/.test(estilo.display) && !/column/.test(estilo.flexDirection) && pai.tagName !== 'LABEL';
        return linha ? pai : el;
    }

    function contadorExistente(el) {
        const ids = (el.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        return ids.map(id => document.getElementById(id)).find(e => e && e.hasAttribute('data-contador-finalidade')) || null;
    }

    function contadorDe(el) {
        const existente = contadorExistente(el);
        if (existente) return existente;
        const ids = (el.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
        const c = document.createElement('small');
        c.className = 'finalidade-contador';
        c.id = 'finalidade-contador-' + (++seq);
        c.setAttribute('data-contador-finalidade', '');
        // Sempre colado no campo (ou na linha), antes dos atalhos: campo, contador, atalhos.
        ancora(el).insertAdjacentElement('afterend', c);
        el.setAttribute('aria-describedby', ids.concat(c.id).join(' '));
        return c;
    }

    function atualizarContador(el, criar) {
        if (!querContador(el)) return;
        const c = criar ? contadorDe(el) : contadorExistente(el);
        if (!c) return;
        const min = minimo(el);
        const n = String(el.value || '').trim().length;
        const falta = min - n;
        const deAtalho = falta <= 0 && botoes().some(b => String(b.texto).trim() === String(el.value).trim());
        c.hidden = deAtalho;
        c.dataset.ok = falta <= 0 ? '1' : '0';
        // Vazio também para o leitor de tela: o aria-describedby lê até o que está escondido.
        c.textContent = deAtalho ? '' : `${n}/${min} caracteres · ` + (falta <= 0 ? 'mínimo atingido' : (falta === 1 ? 'falta 1' : `faltam ${falta}`));
    }

    // ---- Atalhos -------------------------------------------------------------------------------------------------

    let dados = null;
    function lerDados() {
        if (dados) return dados;
        const fonte = document.getElementById('motivo-atalhos-dados');
        let lido = {};
        try { lido = fonte ? JSON.parse(fonte.textContent || '{}') || {} : {}; } catch (e) { lido = {}; }
        dados = {
            atalhos: Array.isArray(lido.atalhos) ? lido.atalhos.filter(a => a && a.rotulo && a.texto) : [],
            ultimo: typeof lido.ultimo === 'string' && lido.ultimo.trim() ? lido.ultimo.trim() : null,
        };
        return dados;
    }

    const mesmo = (a, b) => String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase();
    const caixas = new WeakMap();

    function botoes() {
        const d = lerDados();
        const lista = d.atalhos.map(a => ({rotulo: a.rotulo, texto: a.texto, ultimo: false}));
        if (d.ultimo && !lista.some(a => mesmo(a.texto, d.ultimo))) {
            const curto = d.ultimo.length > 22 ? d.ultimo.slice(0, 21).trimEnd() + '…' : d.ultimo;
            lista.unshift({rotulo: 'Último: ' + curto, texto: d.ultimo, ultimo: true});
        }
        return lista;
    }

    // Botão marcado = o texto do campo é o daquele atalho. Sem a marca, quem clicou não via efeito e clicava de novo.
    function marcar(el) {
        const caixa = caixas.get(el);
        if (!caixa) return;
        const atual = String(el.value || '').trim();
        caixa.querySelectorAll('.motivo-atalho').forEach(b => {
            b.setAttribute('aria-pressed', atual !== '' && atual === String(b.dataset.texto || '').trim() ? 'true' : 'false');
        });
    }

    function escolher(el, texto) {
        if (el.disabled || el.readOnly) return;
        const atual = String(el.value || '').trim();
        // Só troca o que está vazio ou o que veio de outro atalho: o clique errado não apaga o que a pessoa escreveu.
        const deAtalho = Array.from(caixas.get(el)?.querySelectorAll('.motivo-atalho') || [])
            .some(b => atual === String(b.dataset.texto || '').trim());
        if (atual === '' || deAtalho) {
            el.value = texto;
            // A tela reage como se a pessoa tivesse digitado: habilita botão, recalcula preço, valida.
            el.dispatchEvent(new Event('input', {bubbles: true}));
            el.dispatchEvent(new Event('change', {bubbles: true}));
        }
        el.focus();
        if (typeof el.setSelectionRange === 'function') el.setSelectionRange(el.value.length, el.value.length);
        atualizarContador(el, true);
        marcar(el);
    }

    function montarAtalhos(el) {
        if (caixas.has(el) || !querAtalhos(el)) return;
        const lista = botoes();
        if (!lista.length) return;
        const caixa = document.createElement('div');
        caixa.className = 'motivo-atalhos';
        caixa.setAttribute('data-motivo-atalhos', '');
        caixa.setAttribute('role', 'group');
        caixa.setAttribute('aria-label', 'Atalhos de motivo');
        const rotulo = document.createElement('span');
        rotulo.className = 'motivo-atalhos__rotulo';
        rotulo.textContent = 'Atalhos:';
        caixa.appendChild(rotulo);
        lista.forEach(a => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'motivo-atalho' + (a.ultimo ? ' motivo-atalho--ultimo' : '');
            b.dataset.texto = a.texto;
            b.title = a.texto;
            b.setAttribute('aria-label', 'Usar motivo: ' + a.texto);
            b.setAttribute('aria-pressed', 'false');
            b.textContent = a.rotulo;
            caixa.appendChild(b);
        });
        // Dentro de um <label> que embrulha o campo, o clique no botão não pode virar clique no label.
        caixa.addEventListener('click', e => {
            const b = e.target.closest('.motivo-atalho');
            if (!b) return;
            e.preventDefault();
            escolher(el, b.dataset.texto || '');
        });
        let ref = ancora(el);
        const prox = ref.nextElementSibling;
        if (prox && prox.hasAttribute('data-contador-finalidade')) ref = prox;
        ref.insertAdjacentElement('afterend', caixa);
        caixas.set(el, caixa);
        marcar(el);
    }

    // ---- Montagem ------------------------------------------------------------------------------------------------

    const SELETOR = 'textarea, input[type="text"], input[type="search"], input:not([type])';

    function varrer(raiz) {
        if (!raiz || raiz.nodeType !== 1) return;
        const campos = raiz.matches(SELETOR) ? [raiz] : Array.from(raiz.querySelectorAll(SELETOR));
        campos.forEach(el => { if (ehMotivo(el)) montarAtalhos(el); });
    }

    ['focusin', 'input', 'change'].forEach(evento => document.addEventListener(evento, e => {
        if (!ehMotivo(e.target)) return;
        atualizarContador(e.target, true);
        montarAtalhos(e.target);
        marcar(e.target);
    }, true));

    let pendentes = [];
    let agendado = false;
    function agendar(nos) {
        pendentes = pendentes.concat(nos);
        if (agendado) return;
        agendado = true;
        requestAnimationFrame(() => {
            const lote = pendentes;
            pendentes = [];
            agendado = false;
            lote.forEach(n => { if (n.isConnected) varrer(n); });
        });
    }

    function iniciar() {
        varrer(document.body);
        new MutationObserver(mudancas => {
            const nos = [];
            mudancas.forEach(m => m.addedNodes.forEach(n => {
                // Os próprios atalhos e contadores entram no DOM por aqui: ignorar evita varredura à toa.
                if (n.nodeType === 1 && !n.hasAttribute('data-motivo-atalhos') && !n.hasAttribute('data-contador-finalidade')) nos.push(n);
            }));
            if (nos.length) agendar(nos);
        }).observe(document.body, {childList: true, subtree: true});
    }

    window.campoMotivo = {
        atualizar(el) {
            if (!ehMotivo(el)) return;
            atualizarContador(el, false);
            montarAtalhos(el);
            marcar(el);
        },
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();

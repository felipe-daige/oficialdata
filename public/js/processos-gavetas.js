/**
 * Gaveta ativa no acervo: renomear (input inline) e excluir. Organização apenas: excluir a gaveta
 * não toca processo nem monitoramento. Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
(function () {
    'use strict';

    function csrf() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function enviar(url, method, body) {
        return fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: body ? JSON.stringify(body) : undefined,
        });
    }

    function irPara(url) {
        if (typeof window.navigateTo === 'function') { window.navigateTo(url); return; }
        window.location.href = url;
    }

    function iniciarProcessosGavetas() {
        var cab = document.querySelector('[data-gaveta-cabecalho]');
        if (!cab || cab.dataset.gavetasLigado === '1') return;
        cab.dataset.gavetasLigado = '1';

        var nome = cab.dataset.gavetaNome;
        var url = cab.dataset.urlGaveta;
        var titulo = cab.querySelector('[data-gaveta-titulo]');
        var btnRenomear = cab.querySelector('#btn-renomear-gaveta');
        var btnExcluir = cab.querySelector('#btn-excluir-gaveta');
        var edicao = null;

        function fecharEdicao() {
            if (edicao) { edicao.remove(); edicao = null; }
            titulo.hidden = false;
            btnRenomear.hidden = false;
            btnExcluir.hidden = false;
        }

        function abrirEdicao() {
            if (edicao) return;
            edicao = document.createElement('span');
            edicao.className = 'inline-flex items-center gap-2 flex-wrap';
            var input = document.createElement('input');
            input.type = 'text';
            input.maxLength = 120;
            input.value = nome;
            input.setAttribute('aria-label', 'Novo nome da gaveta');
            input.className = 'text-base border border-gray-300 rounded py-2 px-3';
            var salvar = document.createElement('button');
            salvar.type = 'button';
            salvar.textContent = 'Salvar';
            salvar.className = 'rounded text-white text-sm font-semibold px-3 py-2';
            salvar.style.backgroundColor = 'var(--ui-action)';
            var cancelar = document.createElement('button');
            cancelar.type = 'button';
            cancelar.textContent = 'Cancelar';
            cancelar.className = 'rounded border border-gray-300 bg-white text-sm font-medium px-3 py-2';
            var erro = document.createElement('span');
            erro.className = 'text-sm';
            erro.style.color = 'var(--ui-danger, #b91c1c)';
            erro.setAttribute('role', 'alert');
            edicao.append(input, salvar, cancelar, erro);
            titulo.hidden = true;
            btnRenomear.hidden = true;
            btnExcluir.hidden = true;
            cab.appendChild(edicao);
            input.focus();
            input.select();

            cancelar.addEventListener('click', fecharEdicao);
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); salvar.click(); }
                if (e.key === 'Escape') fecharEdicao();
            });
            salvar.addEventListener('click', function () {
                var novo = input.value.trim();
                if (!novo) { erro.textContent = 'Informe um nome.'; return; }
                salvar.disabled = true;
                erro.textContent = '';
                enviar(url, 'PATCH', { nome: novo }).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
                }).then(function (res) {
                    if (res.ok) {
                        irPara(window.location.href);
                        return;
                    }
                    salvar.disabled = false;
                    erro.textContent = res.j.errors?.nome?.[0] || res.j.message || 'Não foi possível renomear.';
                }).catch(function () {
                    salvar.disabled = false;
                    erro.textContent = 'Não foi possível renomear.';
                });
            });
        }

        function excluir() {
            if (!window.confirm('Excluir a gaveta ' + nome + '? Os processos continuam no acervo e seguem monitorados.')) return;
            btnExcluir.disabled = true;
            enviar(url, 'DELETE').then(function (r) {
                if (r.ok) { irPara(cab.dataset.urlAcervo); return; }
                btnExcluir.disabled = false;
                window.alert('Não foi possível excluir a gaveta.');
            }).catch(function () {
                btnExcluir.disabled = false;
                window.alert('Não foi possível excluir a gaveta.');
            });
        }

        btnRenomear.addEventListener('click', abrirEdicao);
        btnExcluir.addEventListener('click', excluir);

        // 🔴 `_cleanupFunctions` é um OBJETO: o `spa.js` roda `Object.values()` e zera para `{}` a
        // cada navegação. Por CHAVE, como `processos-lote-cnj.js`; como array, o `push` lançava
        // TypeError depois da primeira navegação e a gaveta parava de responder.
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.gavetas = function () {
            btnRenomear.removeEventListener('click', abrirEdicao);
            btnExcluir.removeEventListener('click', excluir);
            if (edicao) { edicao.remove(); edicao = null; }
            delete cab.dataset.gavetasLigado;
        };
    }

    window.iniciarProcessosGavetas = iniciarProcessosGavetas;
    iniciarProcessosGavetas();
    // Uma vez só, e sem limpeza: o SPA roda as limpezas a CADA navegação, então tirar o ouvinte ali
    // o perderia na primeira troca de tela. A reinicialização também vem por `data-spa-init`; a
    // marca `gavetasLigado` impede ligar duas vezes.
    if (!window.__gavetasNavegacao) {
        window.__gavetasNavegacao = true;
        document.addEventListener('spa:navegou', function () { window.iniciarProcessosGavetas(); });
    }
})();

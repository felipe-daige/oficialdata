/**
 * Pastas do acervo: renomear (input inline) e excluir, em dois lugares — o chip da pasta aberta
 * (no ⋯) e cada linha da lista de pastas (botões à vista, 27/10/2026). Organização apenas: excluir
 * a pasta não toca processo nem monitoramento.
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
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

    function criar(tag, classe, texto) {
        var el = document.createElement(tag);
        if (classe) el.className = classe;
        if (texto) el.textContent = texto;
        return el;
    }

    function respostaJson(r) {
        return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
    }

    /**
     * Lista de pastas (`?modo=pastas` sem pasta aberta). Um painel por vez: abrir outro fecha o
     * anterior. Durante o envio o painel não fecha (botões desabilitados), para o usuário não
     * perder o erro de nome repetido.
     */
    function iniciarListaPastas() {
        var lista = document.querySelector('[data-pastas-lista]');
        if (!lista || lista.dataset.pastasLigado === '1') return;
        lista.dataset.pastasLigado = '1';
        var aberto = null;

        function fechar(devolverFoco) {
            if (!aberto || aberto.painel.querySelector('button:disabled')) return;
            aberto.painel.replaceChildren();
            aberto.painel.hidden = true;
            aberto.item.classList.remove('acervo-pasta--editando');
            var botao = aberto.botao;
            aberto = null;
            if (devolverFoco !== false && botao) botao.focus();
        }

        function abrirPainel(item, botao) {
            fechar(false);
            if (aberto) return null;
            var painel = item.querySelector('[data-pasta-painel]');
            if (!painel) return null;
            painel.replaceChildren();
            painel.hidden = false;
            item.classList.add('acervo-pasta--editando');
            aberto = { item: item, painel: painel, botao: botao };
            return painel;
        }

        function travar(caixa, sim) {
            caixa.querySelectorAll('button, input').forEach(function (el) { el.disabled = sim; });
        }

        function renomear(item, botao) {
            var painel = abrirPainel(item, botao);
            if (!painel) return;
            var caixa = criar('span', 'acervo-pasta-edicao');
            var input = criar('input');
            input.type = 'text';
            input.maxLength = 120;
            input.value = item.dataset.pastaNome || '';
            input.setAttribute('aria-label', 'Novo nome da pasta');
            var salvar = criar('button', 'acervo-pasta-acao acervo-pasta-acao--salvar', 'Salvar');
            salvar.type = 'button';
            var cancelar = criar('button', 'acervo-pasta-acao', 'Cancelar');
            cancelar.type = 'button';
            var erro = criar('span');
            erro.setAttribute('role', 'alert');
            caixa.append(input, salvar, cancelar, erro);
            painel.appendChild(caixa);
            input.focus();
            input.select();

            cancelar.addEventListener('click', function () { fechar(); });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); salvar.click(); }
            });
            salvar.addEventListener('click', function () {
                var novo = input.value.trim();
                if (!novo) { erro.textContent = 'Informe um nome.'; input.focus(); return; }
                if (novo === item.dataset.pastaNome) { fechar(); return; }
                travar(caixa, true);
                erro.textContent = '';
                enviar(item.dataset.urlPasta, 'PATCH', { nome: novo }).then(respostaJson).then(function (res) {
                    if (res.ok) { irPara(window.location.href); return; }
                    travar(caixa, false);
                    erro.textContent = res.j.errors?.nome?.[0] || res.j.message || 'Não foi possível renomear.';
                    input.focus();
                }).catch(function () {
                    travar(caixa, false);
                    erro.textContent = 'Não foi possível renomear.';
                });
            });
        }

        function confirmarExclusao(item, botao) {
            var painel = abrirPainel(item, botao);
            if (!painel) return;
            var caixa = criar('span', 'acervo-pasta-edicao');
            var texto = criar('span', 'acervo-pasta-confirmacao__texto');
            var nome = criar('strong', '', item.dataset.pastaNome || '');
            texto.append('Excluir a pasta ', nome, '? Os processos continuam no acervo e seguem monitorados.');
            var confirmar = criar('button', 'acervo-pasta-acao acervo-pasta-acao--perigo', 'Excluir pasta');
            confirmar.type = 'button';
            var cancelar = criar('button', 'acervo-pasta-acao', 'Cancelar');
            cancelar.type = 'button';
            var erro = criar('span');
            erro.setAttribute('role', 'alert');
            caixa.append(texto, confirmar, cancelar, erro);
            painel.appendChild(caixa);
            confirmar.focus();

            cancelar.addEventListener('click', function () { fechar(); });
            confirmar.addEventListener('click', function () {
                travar(caixa, true);
                erro.textContent = '';
                enviar(item.dataset.urlPasta, 'DELETE').then(function (r) {
                    if (r.ok) { irPara(window.location.href); return; }
                    travar(caixa, false);
                    erro.textContent = 'Não foi possível excluir a pasta.';
                }).catch(function () {
                    travar(caixa, false);
                    erro.textContent = 'Não foi possível excluir a pasta.';
                });
            });
        }

        function aoClicar(e) {
            var botao = e.target.closest('[data-pasta-renomear], [data-pasta-excluir]');
            if (!botao || !lista.contains(botao)) return;
            e.preventDefault();
            var item = botao.closest('[data-pasta-item]');
            if (!item) return;
            if (botao.hasAttribute('data-pasta-renomear')) renomear(item, botao);
            else confirmarExclusao(item, botao);
        }

        function aoTeclar(e) {
            if (e.key === 'Escape' && aberto && aberto.painel.contains(e.target)) { e.preventDefault(); fechar(); }
        }

        lista.addEventListener('click', aoClicar);
        lista.addEventListener('keydown', aoTeclar);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.pastasLista = function () {
            lista.removeEventListener('click', aoClicar);
            lista.removeEventListener('keydown', aoTeclar);
            delete lista.dataset.pastasLigado;
        };
    }

    function iniciarProcessosPastas() {
        iniciarCabecalho();
        iniciarListaPastas();
    }

    function iniciarCabecalho() {
        var cab = document.querySelector('[data-pasta-cabecalho]');
        if (!cab || cab.dataset.pastasLigado === '1') return;
        cab.dataset.pastasLigado = '1';

        var nome = cab.dataset.pastaNome;
        var url = cab.dataset.urlPasta;
        var titulo = cab.querySelector('[data-pasta-titulo]');
        var btnRenomear = cab.querySelector('#btn-renomear-pasta');
        var btnExcluir = cab.querySelector('#btn-excluir-pasta');
        var menu = cab.querySelector('[data-pasta-menu]');
        // Fileira única (27/10/2026): o × do chip sai junto durante a edição do nome.
        var sair = cab.querySelector('[data-pasta-sair]');
        var edicao = null;

        function fecharEdicao() {
            if (edicao?.querySelector('button:disabled')) return;
            if (edicao) { edicao.remove(); edicao = null; }
            titulo.hidden = false;
            btnRenomear.hidden = false;
            btnExcluir.hidden = false;
            if (menu) menu.hidden = false;
            if (sair) sair.hidden = false;
            // O Renomear mora no ⋯ (fechado): o foco volta para o ⋯.
            var resumo = menu && menu.querySelector('summary');
            (resumo || btnRenomear).focus();
        }

        function abrirEdicao() {
            if (edicao) return;
            edicao = document.createElement('span');
            edicao.className = 'acervo-pasta-edicao';
            var input = document.createElement('input');
            input.type = 'text';
            input.maxLength = 120;
            input.value = nome;
            input.setAttribute('aria-label', 'Novo nome da pasta');
            input.className = 'text-base border border-gray-300 rounded py-2 px-3';
            var salvar = document.createElement('button');
            salvar.type = 'button';
            salvar.textContent = 'Salvar';
            salvar.className = 'acervo-pasta-acao acervo-pasta-acao--salvar';
            var cancelar = document.createElement('button');
            cancelar.type = 'button';
            cancelar.textContent = 'Cancelar';
            cancelar.className = 'acervo-pasta-acao';
            var erro = document.createElement('span');
            erro.className = 'text-sm';
            erro.setAttribute('role', 'alert');
            edicao.append(input, salvar, cancelar, erro);
            titulo.hidden = true;
            btnRenomear.hidden = true;
            btnExcluir.hidden = true;
            if (menu) { menu.open = false; menu.hidden = true; }
            if (sair) sair.hidden = true;
            (cab.querySelector('[data-pasta-edicao-alvo]') || cab).appendChild(edicao);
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
                cancelar.disabled = true;
                input.disabled = true;
                erro.textContent = '';
                enviar(url, 'PATCH', { nome: novo }).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
                }).then(function (res) {
                    if (res.ok) {
                        irPara(window.location.href);
                        return;
                    }
                    salvar.disabled = false;
                    cancelar.disabled = false;
                    input.disabled = false;
                    erro.textContent = res.j.errors?.nome?.[0] || res.j.message || 'Não foi possível renomear.';
                }).catch(function () {
                    salvar.disabled = false;
                    cancelar.disabled = false;
                    input.disabled = false;
                    erro.textContent = 'Não foi possível renomear.';
                });
            });
        }

        async function excluir() {
            if (menu) { menu.open = false; menu.querySelector('summary').focus(); }
            if (!await window.confirmarAcao('Excluir a pasta ' + nome + '? Os processos continuam no acervo e seguem monitorados.', 'Excluir Pasta')) return;
            btnExcluir.disabled = true;
            enviar(url, 'DELETE').then(function (r) {
                if (r.ok) { irPara(cab.dataset.urlAcervo); return; }
                btnExcluir.disabled = false;
                window.alert('Não foi possível excluir a pasta.');
            }).catch(function () {
                btnExcluir.disabled = false;
                window.alert('Não foi possível excluir a pasta.');
            });
        }

        btnRenomear.addEventListener('click', abrirEdicao);
        btnExcluir.addEventListener('click', excluir);

        function fecharMenu(e) {
            if (!menu?.open) return;
            if (e.type === 'keydown' && e.key === 'Escape') {
                menu.open = false;
                menu.querySelector('summary').focus();
            } else if (e.type === 'click' && !menu.contains(e.target)) {
                menu.open = false;
            }
        }
        document.addEventListener('click', fecharMenu);
        document.addEventListener('keydown', fecharMenu);

        // 🔴 `_cleanupFunctions` é um OBJETO: o `spa.js` roda `Object.values()` e zera para `{}` a
        // cada navegação. Por CHAVE, como `processos-lote-cnj.js`; como array, o `push` lançava
        // TypeError depois da primeira navegação e a pasta parava de responder.
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.pastas = function () {
            btnRenomear.removeEventListener('click', abrirEdicao);
            btnExcluir.removeEventListener('click', excluir);
            document.removeEventListener('click', fecharMenu);
            document.removeEventListener('keydown', fecharMenu);
            if (edicao) { edicao.remove(); edicao = null; }
            delete cab.dataset.pastasLigado;
        };
    }

    window.iniciarProcessosPastas = iniciarProcessosPastas;
    iniciarProcessosPastas();
    // Uma vez só, e sem limpeza: o SPA roda as limpezas a CADA navegação, então tirar o ouvinte ali
    // o perderia na primeira troca de tela. A reinicialização também vem por `data-spa-init`; a
    // marca `pastasLigado` impede ligar duas vezes.
    if (!window.__pastasNavegacao) {
        window.__pastasNavegacao = true;
        document.addEventListener('spa:navegou', function () { window.iniciarProcessosPastas(); });
    }
})();

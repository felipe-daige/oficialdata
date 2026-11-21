/**
 * Seletor "Adicionar à pasta", CANÔNICO (27/10/2026): carregado por `<x-processos.seletor-pasta>`
 * em toda tela com a tabela de processos (acervo, painel, busca). Três entradas abrem o MESMO
 * seletor: o botão Pasta de cada linha (`[data-pasta-adicionar]`, que diz em quais pastas o
 * processo já está), a faixa "Adicionar os N" do Sem pasta (`[data-pasta-adicionar-recorte]`,
 * manda o recorte da tela) e o botão da barra de seleção (`#barra-lote-pasta`, os marcados).
 *
 * Busca as pastas da conta; um nome que não existe vira "Criar pasta". Depois de adicionar,
 * recarrega a lista e mostra um aviso com Desfazer e Abrir pasta.
 * O aviso mora no <body> para sobreviver à recarga SPA. Até 640 px o seletor é uma folha no rodapé.
 *
 * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md
 */
(function () {
    'use strict';

    var SVG_PASTA = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v10H3Z"/></svg>';
    var SVG_MAIS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
    var SVG_BUSCA = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>';

    function csrf() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function postJson(url, corpo) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: JSON.stringify(corpo),
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
        });
    }

    function irPara(url) {
        if (typeof window.navigateTo === 'function') { window.navigateTo(url); return; }
        window.location.href = url;
    }

    function recarregar() {
        irPara(window.location.pathname + window.location.search);
    }

    function normalizar(texto) {
        return String(texto || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
    }

    function criar(tag, classe, texto) {
        var el = document.createElement(tag);
        if (classe) el.className = classe;
        if (texto) el.textContent = texto;
        return el;
    }

    function negrito(texto) {
        return criar('strong', '', texto);
    }

    // ── Aviso no rodapé ────────────────────────────────────────────────────────────────────────

    var aviso = null;

    function fecharAviso() {
        if (!aviso) return;
        clearTimeout(aviso.timer);
        aviso.el.remove();
        aviso = null;
    }

    /** `partes`: textos e nós (o nome da pasta vai como nó, nunca como HTML). */
    function mostrarAviso(partes, acoes, ms) {
        fecharAviso();
        var el = criar('div', 'pasta-aviso');
        el.setAttribute('role', 'status');
        var texto = criar('p', 'pasta-aviso__texto');
        texto.append.apply(texto, partes);
        el.appendChild(texto);
        (acoes || []).forEach(function (a) {
            var b = criar('button', 'pasta-aviso__acao', a.rotulo);
            b.type = 'button';
            b.addEventListener('click', a.acao);
            el.appendChild(b);
        });
        document.body.appendChild(el);
        var atual = { el: el, timer: 0 };
        var agendar = function (t) { clearTimeout(atual.timer); atual.timer = setTimeout(fecharAviso, t); };
        agendar(ms || 10000);
        // Quem está lendo ou com o foco no aviso não perde o Desfazer no meio.
        el.addEventListener('mouseenter', function () { clearTimeout(atual.timer); });
        el.addEventListener('focusin', function () { clearTimeout(atual.timer); });
        el.addEventListener('mouseleave', function () { agendar(5000); });
        aviso = atual;
    }

    function avisarAdicao(r, urlPastas) {
        var n = r.adicionados || 0;
        var partes = n > 0
            ? [n + (n === 1 ? ' processo adicionado a ' : ' processos adicionados a '), negrito(r.pasta.nome), '.']
            : [(r.ja_estavam === 1 ? 'O processo já estava em ' : 'Os processos já estavam em '), negrito(r.pasta.nome), '.'];
        var acoes = [];
        if (n > 0) acoes.push({ rotulo: 'Desfazer', acao: function () { desfazer(r, urlPastas); } });
        acoes.push({ rotulo: 'Abrir pasta', acao: function () { fecharAviso(); irPara(r.pasta.url); } });
        mostrarAviso(partes, acoes);
    }

    function desfazer(r, urlPastas) {
        if (aviso) aviso.el.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
        postJson(urlPastas + '/' + r.pasta.id + '/remover', { ids: r.ids, apagar_se_vazia: !!r.criada })
            .then(function (res) {
                if (!res.ok || !res.j.ok) { mostrarAviso(['Não foi possível desfazer.'], [], 6000); return; }
                mostrarAviso(['Desfeito: os processos voltaram para Sem pasta.'], [], 4000);
                recarregar();
            })
            .catch(function () { mostrarAviso(['Não foi possível desfazer.'], [], 6000); });
    }

    // ── Seletor ────────────────────────────────────────────────────────────────────────────────

    function iniciarSeletorPasta() {
        var raiz = document.querySelector('[data-pasta-seletor]');
        if (!raiz || raiz.dataset.ligado === '1') return;
        raiz.dataset.ligado = '1';

        var urlAdicionar = raiz.dataset.urlAdicionar;
        var urlPastas = raiz.dataset.urlPastas;
        var pastas = [];
        var recorte = {};
        try { pastas = JSON.parse(raiz.dataset.pastas || '[]'); } catch (e) { pastas = []; }
        try { recorte = JSON.parse(raiz.dataset.recorte || '{}'); } catch (e) { recorte = {}; }
        // A mais cheia primeiro: é a que mais recebe processo.
        pastas.sort(function (a, b) { return (b.processos - a.processos) || a.nome.localeCompare(b.nome, 'pt-BR'); });

        var aberto = null;
        var sequencia = 0;

        function fechar(devolverFoco, forcar) {
            if (!aberto || (aberto.enviando && !forcar)) return;
            var a = aberto;
            aberto = null;
            a.caixa.remove();
            a.fundo.remove();
            window.removeEventListener('resize', a.posicionar);
            window.removeEventListener('scroll', a.posicionar, true);
            a.ancora.setAttribute('aria-expanded', 'false');
            if (devolverFoco && a.ancora.isConnected) a.ancora.focus();
        }

        /** `jaEsta`: ids das pastas em que o processo (um só) já está — aparecem marcadas. */
        function abrir(ancora, alvo, titulo, jaEsta) {
            fechar(false);
            jaEsta = jaEsta || [];
            var folha = window.matchMedia('(max-width: 640px)').matches;
            var listaId = 'pasta-seletor-lista-' + (++sequencia);

            var fundo = criar('div', 'pasta-seletor-fundo' + (folha ? ' pasta-seletor-fundo--folha' : ''));
            var caixa = criar('div', 'pasta-seletor' + (folha ? ' pasta-seletor--folha' : ''));
            caixa.setAttribute('role', 'dialog');
            caixa.setAttribute('aria-label', titulo);
            var tit = criar('p', 'pasta-seletor__titulo', titulo);
            var busca = criar('label', 'pasta-seletor__busca');
            busca.insertAdjacentHTML('afterbegin', SVG_BUSCA);
            var input = criar('input');
            input.type = 'text';
            input.maxLength = 120;
            input.autocomplete = 'off';
            input.placeholder = 'Buscar ou criar pasta';
            input.setAttribute('aria-label', 'Buscar ou criar pasta');
            input.setAttribute('role', 'combobox');
            input.setAttribute('aria-autocomplete', 'list');
            input.setAttribute('aria-expanded', 'true');
            input.setAttribute('aria-controls', listaId);
            busca.appendChild(input);
            var rotulo = criar('p', 'pasta-seletor__rot');
            var lista = criar('ul', 'pasta-seletor__lista');
            lista.id = listaId;
            lista.setAttribute('role', 'listbox');
            lista.setAttribute('aria-label', 'Pastas');
            var erro = criar('p', 'pasta-seletor__erro');
            erro.setAttribute('role', 'alert');
            var cancelar = criar('button', 'pasta-seletor__cancelar', 'Cancelar');
            cancelar.type = 'button';
            cancelar.addEventListener('click', function () { fechar(true); });
            caixa.append(tit, busca, rotulo, lista, erro, cancelar);

            var atuais = criar('div', 'pasta-seletor__atuais');
            pastas.filter(function (p) { return jaEsta.indexOf(p.id) !== -1; }).forEach(function (p) {
                var grupo = criar('div', 'pasta-seletor__atual');
                grupo.appendChild(criar('strong', 'pasta-seletor__atual-nome', p.nome));
                var acoes = criar('div', 'pasta-seletor__acoes');
                var abrirPasta = criar('a', 'pasta-seletor__atalho', 'Abrir pasta');
                abrirPasta.href = '/app/processos/acervo?modo=pastas&pasta=' + encodeURIComponent(p.id);
                abrirPasta.addEventListener('click', function (e) {
                    if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
                    e.preventDefault();
                    fechar(false);
                    irPara(abrirPasta.href);
                });
                var remover = criar('button', 'pasta-seletor__atalho', 'Desvincular');
                remover.type = 'button';
                remover.setAttribute('aria-label', 'Desvincular da pasta ' + p.nome);
                remover.addEventListener('click', function () {
                    if (estado.enviando) return;
                    estado.enviando = true;
                    caixa.classList.add('pasta-seletor--enviando');
                    caixa.querySelectorAll('button, input').forEach(function (el) { el.disabled = true; });
                    erro.textContent = '';
                    postJson(urlPastas + '/' + p.id + '/remover', { ids: alvo.ids })
                        .then(function (res) {
                            if (!res.ok || !res.j.ok) throw new Error(res.j.erro || res.j.message || 'Não foi possível desvincular.');
                            estado.enviando = false;
                            fechar(false);
                            mostrarAviso(['Processo desvinculado de ', negrito(p.nome), '.'], [], 5000);
                            recarregar();
                        }).catch(function (e) {
                            estado.enviando = false;
                            caixa.classList.remove('pasta-seletor--enviando');
                            caixa.querySelectorAll('button, input').forEach(function (el) { el.disabled = false; });
                            erro.textContent = e.message || 'Não foi possível desvincular. Verifique a conexão.';
                            remover.focus();
                        });
                });
                acoes.append(abrirPasta, remover);
                grupo.appendChild(acoes);
                atuais.appendChild(grupo);
            });
            if (atuais.children.length) caixa.insertBefore(atuais, busca);
            caixa.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') { e.preventDefault(); fechar(true); }
            });
            caixa.addEventListener('focusout', function () {
                setTimeout(function () {
                    if (aberto === estado && !caixa.contains(document.activeElement)) fechar(false);
                }, 0);
            });

            var opcoes = [];
            var ativo = 0;
            var estado = { caixa: caixa, fundo: fundo, ancora: ancora, enviando: false, posicionar: null };

            function marcar(rolar) {
                Array.prototype.forEach.call(lista.children, function (li, i) {
                    li.classList.toggle('pasta-seletor__opt--ativa', i === ativo);
                    li.setAttribute('aria-selected', i === ativo ? 'true' : 'false');
                });
                input.setAttribute('aria-activedescendant', opcoes.length ? listaId + '-' + ativo : '');
                if (rolar) lista.children[ativo]?.scrollIntoView?.({ block: 'nearest' });
            }

            function montar() {
                var texto = input.value.trim();
                var q = normalizar(texto);
                var filtradas = pastas.filter(function (p) { return !q || normalizar(p.nome).indexOf(q) !== -1; });
                var exata = q !== '' && pastas.some(function (p) { return normalizar(p.nome) === q; });
                opcoes = filtradas.map(function (p) { return { tipo: 'pasta', pasta: p, ja: jaEsta.indexOf(p.id) !== -1 }; });
                if (texto && !exata) {
                    var nova = { tipo: 'criar', nome: texto };
                    if (filtradas.length) opcoes.push(nova); else opcoes.unshift(nova);
                }
                if (!texto) opcoes.push({ tipo: 'nova' });
                rotulo.textContent = !pastas.length
                    ? 'Nenhuma pasta ainda. Digite um nome para criar.'
                    : (texto && !filtradas.length ? 'Nenhuma pasta com esse nome' : 'Suas pastas');
                if (ativo >= opcoes.length) ativo = Math.max(0, opcoes.length - 1);

                lista.replaceChildren();
                opcoes.forEach(function (o, i) {
                    var li = criar('li', 'pasta-seletor__opt' + (o.tipo === 'pasta' ? '' : ' pasta-seletor__opt--criar') + (o.ja ? ' pasta-seletor__opt--ja' : ''));
                    li.id = listaId + '-' + i;
                    li.setAttribute('role', 'option');
                    if (o.ja) li.setAttribute('aria-disabled', 'true');
                    li.insertAdjacentHTML('afterbegin', o.tipo === 'pasta' ? SVG_PASTA : SVG_MAIS);
                    if (o.tipo === 'pasta') {
                        li.title = o.pasta.nome;
                        li.appendChild(criar('span', 'pasta-seletor__nome', o.pasta.nome));
                        li.appendChild(criar('span', 'pasta-seletor__qtd', o.ja ? 'Já está aqui' : String(o.pasta.processos)));
                    } else {
                        li.appendChild(criar('span', 'pasta-seletor__nome', o.tipo === 'criar' ? 'Criar pasta “' + o.nome + '”' : 'Nova pasta'));
                    }
                    // `mousedown` não rouba o foco do campo: o teclado segue funcionando.
                    li.addEventListener('mousedown', function (e) { e.preventDefault(); });
                    li.addEventListener('click', function () { escolher(o); });
                    li.addEventListener('mousemove', function () { if (ativo !== i) { ativo = i; marcar(); } });
                    lista.appendChild(li);
                });
                marcar();
            }

            function escolher(o) {
                if (estado.enviando || !o) return;
                if (o.ja) { erro.textContent = 'O processo já está nessa pasta.'; return; }
                if (o.tipo === 'nova') {
                    input.placeholder = 'Nome da nova pasta';
                    rotulo.textContent = 'Digite o nome da nova pasta e tecle Enter.';
                    input.focus();
                    return;
                }
                estado.enviando = true;
                caixa.classList.add('pasta-seletor--enviando');
                input.disabled = true;
                erro.textContent = '';
                rotulo.textContent = 'Adicionando…';
                var corpo = Object.assign({}, alvo, o.tipo === 'pasta' ? { pasta_id: o.pasta.id } : { pasta_nome: o.nome });
                postJson(urlAdicionar, corpo).then(function (res) {
                    if (!res.ok || !res.j.ok) {
                        estado.enviando = false;
                        caixa.classList.remove('pasta-seletor--enviando');
                        input.disabled = false;
                        montar();
                        erro.textContent = res.j.erro || res.j.message || 'Não foi possível adicionar.';
                        input.focus();
                        return;
                    }
                    estado.enviando = false;
                    fechar(false);
                    avisarAdicao(res.j, urlPastas);
                    recarregar();
                }).catch(function () {
                    estado.enviando = false;
                    caixa.classList.remove('pasta-seletor--enviando');
                    input.disabled = false;
                    montar();
                    erro.textContent = 'Não foi possível adicionar. Verifique a conexão.';
                    input.focus();
                });
            }

            input.addEventListener('input', function () { ativo = 0; erro.textContent = ''; montar(); });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowDown' && opcoes.length) { e.preventDefault(); ativo = (ativo + 1) % opcoes.length; marcar(true); }
                else if (e.key === 'ArrowUp' && opcoes.length) { e.preventDefault(); ativo = (ativo - 1 + opcoes.length) % opcoes.length; marcar(true); }
                else if (e.key === 'Enter') { e.preventDefault(); escolher(opcoes[ativo]); }
                else if (e.key === 'Escape') { e.preventDefault(); fechar(true); }
            });
            fundo.addEventListener('click', function () { fechar(true); });

            estado.posicionar = function () {
                if (folha) return;
                var r = ancora.getBoundingClientRect();
                var w = caixa.offsetWidth;
                var h = caixa.offsetHeight;
                var top = r.bottom + 6;
                if (top + h > window.innerHeight - 8 && r.top - 6 - h >= 8) top = r.top - 6 - h;
                top = Math.max(8, Math.min(top, window.innerHeight - h - 8));
                var left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8));
                caixa.style.top = top + 'px';
                caixa.style.left = left + 'px';
            };

            document.body.append(fundo, caixa);
            montar();
            estado.posicionar();
            window.addEventListener('resize', estado.posicionar);
            window.addEventListener('scroll', estado.posicionar, true);
            aberto = estado;
            ancora.setAttribute('aria-expanded', 'true');
            input.focus();
        }

        function plural(n) {
            return n === 1 ? 'Adicionar 1 processo à pasta' : 'Adicionar ' + n.toLocaleString('pt-BR') + ' processos à pasta';
        }

        // Delegação no documento: a mesma tabela aparece no acervo, no painel e na busca, e o grupo
        // por cliente chega depois, por AJAX.
        function aoClicar(e) {
            if (!e.target.closest) return;
            var linha = e.target.closest('[data-pasta-adicionar]');
            if (linha) {
                e.preventDefault();
                var jaEsta = [];
                try { jaEsta = JSON.parse(linha.dataset.pastasDoProcesso || '[]'); } catch (x) { jaEsta = []; }
                abrir(linha, { ids: [parseInt(linha.dataset.pastaAdicionar, 10)] }, plural(1), jaEsta);
                return;
            }
            var faixa = e.target.closest('[data-pasta-adicionar-recorte]');
            if (faixa) {
                e.preventDefault();
                abrir(faixa, { recorte: recorte }, plural(parseInt(faixa.dataset.pastaAdicionarRecorte, 10) || 0));
                return;
            }
            var barraBotao = e.target.closest('#barra-lote-pasta');
            if (barraBotao) {
                var ids = Array.prototype.slice.call(document.querySelectorAll('[data-selecionar-processo]:checked'))
                    .map(function (cb) { return parseInt(cb.dataset.processoId, 10); })
                    .filter(function (id) { return id > 0; });
                if (ids.length) abrir(barraBotao, { ids: ids }, plural(ids.length));
            }
        }

        document.addEventListener('click', aoClicar);

        // 🔴 `_cleanupFunctions` é um OBJETO zerado a cada navegação SPA: registrar por CHAVE.
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.pastaSeletor = function () {
            document.removeEventListener('click', aoClicar);
            fechar(false, true);
            delete raiz.dataset.ligado;
        };
    }

    window.iniciarSeletorPasta = iniciarSeletorPasta;
    iniciarSeletorPasta();
    if (!window.__pastaSeletorNavegacao) {
        window.__pastaSeletorNavegacao = true;
        document.addEventListener('spa:navegou', function () { window.iniciarSeletorPasta(); });
    }
})();

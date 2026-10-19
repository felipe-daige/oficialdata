/* Radar de distribuição (/app/processos/radar): lista "Meus radares" + painel do radar.
 *
 * - Navegação local do SPA (`spa:navegacao-local`): trocar de radar, de aba, de página ou buscar
 *   troca só o painel; o núcleo continua dono da URL, do histórico e de Voltar/Avançar. Resposta
 *   atrasada nunca pinta por cima da seleção atual (versão + AbortController + isCurrent).
 * - Modal de cobertura (<dialog>): seleção temporária, mapa e lista sincronizados, foco contido,
 *   Escape e retorno ao botão que abriu.
 * - Transições (View Transitions) por tipo de troca, esqueleto enquanto carrega e pré-carga do
 *   painel no hover/foco; mapa do modal e opções das listas chegam sob demanda.
 * - Tudo delegado na raiz da view: a troca do painel não deixa listener órfão.
 *
 * Doc: docs/produtos/radar-distribuicao/README.md
 */
(function () {
    'use strict';

    var RAIZ = '[data-rd-raiz]';
    var ROTA = /^\/app\/processos\/radar(?:\/(?:novo|\d+(?:\/editar)?))?\/?$/;
    var versao = 0;
    var busca = null;

    function normaliza(s) {
        return (s || '').toString().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    function focaveis(caixa) {
        return Array.prototype.filter.call(
            caixa.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'),
            function (el) { return el.offsetParent !== null || el === document.activeElement; }
        );
    }

    // ── Navegação local ───────────────────────────────────────────────────────────────────────
    // Listener ÚNICO em document (flag global): o evento nasce no núcleo do SPA, não na view.
    if (!window.__rdNavegacaoLocal) {
        window.__rdNavegacaoLocal = true;
        document.addEventListener('spa:navegacao-local', function (evento) {
            var raiz = document.querySelector(RAIZ);
            if (!raiz) return;
            var alvo = new URL(evento.detail.url, location.origin);
            if (alvo.origin !== location.origin || !ROTA.test(alvo.pathname)) return;
            evento.preventDefault();
            evento.detail.render = function () { return renderizar(raiz, alvo, evento.detail.isCurrent); };
        });
    }

    // ── Pré-carregamento ──────────────────────────────────────────────────────────────────────
    // Passar o mouse ou focar um link do radar já busca o painel; o clique usa o que chegou e a
    // troca fica instantânea. O núcleo do SPA também pré-carrega no hover, mas o cache dele não
    // chega à navegação local — por isso o evento para na raiz do radar (sem busca dobrada).
    var PRE_CARGA_TTL = 20000;
    var preCarga = new Map();

    function buscarPainel(url, sinal, preCarregamento) {
        var headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' };
        // Sem este cabeçalho o servidor registraria na trilha da conta uma visita que não houve.
        if (preCarregamento) headers['X-SPA-Prefetch'] = '1';
        return fetch(url, { headers: headers, credentials: 'same-origin', cache: 'no-store', signal: sinal }).then(function (r) {
            if (r.redirected && !ROTA.test(new URL(r.url).pathname)) throw new Error('sessao');
            if (!r.ok) throw new Error(r.status === 404 ? 'nao-encontrado' : 'falha');
            return r.text();
        });
    }

    function preCarregar(url) {
        var item = preCarga.get(url);
        if (item && Date.now() - item.ts < PRE_CARGA_TTL) return;
        var promessa = buscarPainel(url, undefined, true);
        preCarga.set(url, { ts: Date.now(), promessa: promessa });
        promessa.catch(function () { if (preCarga.get(url) && preCarga.get(url).promessa === promessa) preCarga.delete(url); });
        while (preCarga.size > 12) preCarga.delete(preCarga.keys().next().value);
    }

    // Usa uma vez só: guardado por mais tempo, o painel envelheceria em relação ao banco.
    function tomarPreCarga(url) {
        var item = preCarga.get(url);
        preCarga.delete(url);
        return item && Date.now() - item.ts < PRE_CARGA_TTL ? item.promessa : null;
    }

    // ── Esqueleto e transição ─────────────────────────────────────────────────────────────────
    function esqueleto(soResultados) {
        var el = document.createElement('div');
        el.className = 'rd-esqueleto' + (soResultados ? ' rd-esqueleto--resultados' : '');
        el.setAttribute('aria-hidden', 'true');
        var linhas = '';
        for (var i = 0; i < 6; i++) linhas += '<div class="rd-esq rd-esq-linha"></div>';
        el.innerHTML = (soResultados ? '' : '<div class="rd-esq rd-esq-titulo"></div>'
            + '<div class="rd-esq-grupo"><div class="rd-esq rd-esq-botao"></div><div class="rd-esq rd-esq-botao"></div><div class="rd-esq rd-esq-botao"></div></div>'
            + '<div class="rd-esq rd-esq-faixa"></div>')
            + '<div class="rd-esq-grupo"><div class="rd-esq rd-esq-aba"></div><div class="rd-esq rd-esq-aba"></div></div>' + linhas;
        return el;
    }

    // Que movimento a troca pede. Compara com a URL que o painel MOSTRA (no Voltar o navegador já
    // trocou location antes do evento chegar).
    function tipoTransicao(raiz, painel, novaRaiz, novoPainel, alvo, celular) {
        var etapaNova = novaRaiz.dataset.etapa || 'lista';
        if (celular && etapaNova !== raiz.dataset.etapa) return etapaNova === 'detalhe' ? 'avanca' : 'volta';
        var modoVelho = painel.dataset.modo, modoNovo = novoPainel.dataset.modo;
        if (modoVelho !== modoNovo) return !celular && (modoNovo === 'formulario' || modoVelho === 'formulario') ? 'formulario' : 'troca';
        if ((novaRaiz.dataset.selecionado || '') !== (raiz.dataset.selecionado || '')) return 'troca';
        var antes = new URL(raiz.dataset.rdUrl || location.href, location.origin);
        var abaAntes = antes.searchParams.get('aba') === 'previa' ? 1 : 0;
        var abaDepois = alvo.searchParams.get('aba') === 'previa' ? 1 : 0;
        if (abaAntes !== abaDepois) return abaDepois > abaAntes ? 'resultados-avanca' : 'resultados-volta';
        var pagAntes = +(antes.searchParams.get('page') || 1), pagDepois = +(alvo.searchParams.get('page') || 1);
        if (pagAntes !== pagDepois) return pagDepois > pagAntes ? 'resultados-avanca' : 'resultados-volta';
        return 'resultados';
    }

    // View Transitions do navegador quando existem (e o usuário não pediu menos movimento); sem
    // elas, a troca é direta. Resolve quando o DOM novo está no lugar — o SPA guarda o snapshot
    // do histórico logo depois, então não pode esperar a animação acabar.
    var transicaoSeq = 0;
    function transicao(tipo, atualizar) {
        var html = document.documentElement;
        var pode = typeof document.startViewTransition === 'function' && !document.hidden
            && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (!pode) { atualizar(); return Promise.resolve(); }
        var minha = ++transicaoSeq;
        html.setAttribute('data-rd-vt', tipo);
        try {
            var vt = document.startViewTransition(atualizar);
            vt.finished.catch(function () {}).then(function () { if (minha === transicaoSeq) html.removeAttribute('data-rd-vt'); });
            return vt.updateCallbackDone;
        } catch (e) {
            html.removeAttribute('data-rd-vt');
            atualizar();
            return Promise.resolve();
        }
    }

    function renderizar(raiz, alvo, isCurrent) {
        var painel = raiz.querySelector('[data-rd-painel]');
        if (!painel) return Promise.resolve(false);

        fecharSobreposicoes(raiz);
        var token = ++versao;
        if (busca) busca.abort();
        var controle = new AbortController();
        busca = controle;

        var chaveFoco = (document.activeElement && painel.contains(document.activeElement)) ? document.activeElement.getAttribute('data-rd-chave') : null;
        var focoNoPainel = painel.contains(document.activeElement);
        var celular = window.matchMedia('(max-width: 1023px)').matches;
        var atual = new URL(raiz.dataset.rdUrl || location.href, location.origin);
        // Mesmo radar (aba, página, busca): só a área de resultados mostra que está carregando.
        var resultados = atual.pathname === alvo.pathname && painel.dataset.modo === 'radar' ? painel.querySelector('[data-rd-resultados]') : null;
        var idAlvo = (alvo.pathname.match(/\/radar\/(\d+)$/) || [])[1];
        var item = celular && raiz.dataset.etapa === 'lista' && idAlvo ? raiz.querySelector('[data-rd-itens] a[data-rd-id="' + idAlvo + '"]') : null;
        var sinal = null;
        var carregando = setTimeout(function () {
            if (item) { item.setAttribute('aria-busy', 'true'); sinal = item; return; }
            sinal = esqueleto(!!resultados);
            (resultados || painel).appendChild(sinal);
        }, 120);
        painel.setAttribute('aria-busy', 'true');
        var limparSinal = function () {
            if (!sinal) return;
            if (sinal.classList.contains('rd-esqueleto')) sinal.remove(); else sinal.removeAttribute('aria-busy');
            sinal = null;
        };

        return (tomarPreCarga(alvo.href) || buscarPainel(alvo.href, controle.signal, false)).then(function (html) {
            if (controle.signal.aborted || token !== versao) return false;
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var novaRaiz = doc.querySelector(RAIZ);
            var novoPainel = doc.querySelector('[data-rd-painel]');
            if (!novaRaiz || !novoPainel) throw new Error('falha');
            if (!raiz.isConnected || token !== versao || !isCurrent()) return false;
            clearTimeout(carregando);
            return transicao(tipoTransicao(raiz, painel, novaRaiz, novoPainel, alvo, celular), function () {
                limparSinal();
                aplicar(raiz, painel, novaRaiz, novoPainel, doc, chaveFoco, focoNoPainel);
                raiz.dataset.rdUrl = alvo.href;
            }).then(function () { return true; });
        }).catch(function (falha) {
            if (falha.message === 'sessao') { location.assign(alvo.href); return false; }
            if (falha.name === 'AbortError' || token !== versao || !isCurrent()) return false;
            mostrarFalha(painel, alvo, falha.message === 'nao-encontrado');
            return false;
        }).finally(function () {
            clearTimeout(carregando);
            limparSinal();
            if (token === versao) painel.removeAttribute('aria-busy');
        });
    }

    function aplicar(raiz, painel, novaRaiz, novoPainel, doc, chaveFoco, focoNoPainel) {
        var etapaAntes = raiz.dataset.etapa;
        raiz.dataset.etapa = novaRaiz.dataset.etapa || 'lista';
        raiz.dataset.selecionado = novaRaiz.dataset.selecionado || '';
        painel.dataset.modo = novoPainel.dataset.modo || '';
        painel.replaceChildren.apply(painel, Array.prototype.slice.call(novoPainel.childNodes));

        // A lista só é trocada quando mudou (criação, pausa, contagem): trocar sempre levaria o
        // foco de quem navega por ela com o teclado.
        var itens = raiz.querySelector('[data-rd-itens]');
        var novosItens = doc.querySelector('[data-rd-itens]');
        if (itens && novosItens && itens.dataset.rdAssinatura !== novosItens.dataset.rdAssinatura) {
            var hrefFocado = itens.contains(document.activeElement) ? document.activeElement.getAttribute('href') : null;
            raiz.querySelector('[data-rd-lista]').replaceChildren.apply(raiz.querySelector('[data-rd-lista]'),
                Array.prototype.slice.call(doc.querySelector('[data-rd-lista]').childNodes));
            if (hrefFocado) {
                var mesmo = raiz.querySelector('[data-rd-itens] a[href="' + hrefFocado + '"]');
                if (mesmo) mesmo.focus({ preventScroll: true });
            }
        }
        marcarSelecionado(raiz);
        aplicarListaRadares(raiz);
        iniciarListas(raiz);
        iniciarContagens(raiz);

        var mudouEtapa = etapaAntes !== raiz.dataset.etapa;
        if (mudouEtapa) {
            var celular = window.matchMedia('(max-width: 1023px)').matches;
            if (celular) raiz.scrollIntoView({ block: 'start' });
            var alvoFoco = raiz.dataset.etapa === 'lista' ? raiz.querySelector('[data-rd-foco-lista]') : painel.querySelector('[data-rd-foco]');
            if (alvoFoco && celular) alvoFoco.focus({ preventScroll: true });
        }
        if (focoNoPainel || (mudouEtapa && raiz.dataset.etapa !== 'lista' && !raiz.contains(document.activeElement))) {
            var destino = (chaveFoco && painel.querySelector('[data-rd-chave="' + chaveFoco + '"]')) || painel.querySelector('[data-rd-foco]');
            if (destino) destino.focus({ preventScroll: true });
        }
        focarErros(painel);
    }

    function mostrarFalha(painel, alvo, naoEncontrado) {
        var antigo = painel.querySelector('[data-rd-falha]');
        if (antigo) antigo.remove();
        var aviso = document.createElement('div');
        aviso.className = 'rd-aviso rd-aviso-erro';
        aviso.setAttribute('role', 'alert');
        aviso.setAttribute('data-rd-falha', '');
        var texto = document.createElement('span');
        texto.textContent = naoEncontrado
            ? 'Este radar não existe mais ou não é seu. Escolha outro na lista.'
            : 'Não foi possível carregar o radar. Verifique a conexão e tente de novo.';
        aviso.appendChild(texto);
        if (!naoEncontrado) {
            var botao = document.createElement('button');
            botao.type = 'button';
            botao.className = 'rd-botao';
            botao.textContent = 'Tentar de novo';
            botao.addEventListener('click', function () {
                if (typeof window.navigateTo === 'function') window.navigateTo(alvo.href);
                else location.assign(alvo.href);
            });
            aviso.appendChild(botao);
        }
        painel.insertBefore(aviso, painel.firstChild);
    }

    function focarErros(painel) {
        var erros = painel.querySelector('[data-rd-erros]');
        if (erros) erros.focus({ preventScroll: false });
    }

    // ── Lista de radares: seleção, busca e ordem (no cliente: a lista vem inteira) ──────────────
    function marcarSelecionado(raiz) {
        var id = raiz.dataset.selecionado;
        raiz.querySelectorAll('[data-rd-itens] a[data-rd-id]').forEach(function (a) {
            if (id && a.dataset.rdId === id) a.setAttribute('aria-current', 'true');
            else a.removeAttribute('aria-current');
        });
    }

    function aplicarListaRadares(raiz) {
        var lista = raiz.querySelector('[data-rd-itens]');
        if (!lista) return;
        var campo = raiz.querySelector('#rd-busca-radar');
        var ordem = raiz.querySelector('#rd-ordem');
        var termo = normaliza(campo ? campo.value.trim() : '');
        var itens = Array.prototype.slice.call(lista.querySelectorAll('[data-rd-item]'));
        var modo = ordem ? ordem.value : 'recentes';

        itens.sort(function (a, b) {
            if (modo === 'nome') return a.dataset.nome.localeCompare(b.dataset.nome, 'pt-BR');
            if (modo === 'achados') return (+b.dataset.achados - +a.dataset.achados) || (+a.dataset.ordem - +b.dataset.ordem);
            return +a.dataset.ordem - +b.dataset.ordem;
        }).forEach(function (li) { lista.appendChild(li); });

        var visiveis = 0;
        itens.forEach(function (li) {
            var passa = !termo || li.dataset.busca.indexOf(termo) !== -1;
            li.hidden = !passa;
            if (passa) visiveis++;
        });

        var aviso = raiz.querySelector('[data-rd-sem-resultado]');
        if (aviso) {
            aviso.hidden = !(termo && itens.length && visiveis === 0);
            aviso.textContent = aviso.hidden ? '' : 'Nenhum radar com “' + campo.value.trim() + '”.';
        }
    }

    // ── Menu de ações ─────────────────────────────────────────────────────────────────────────
    function fecharMenu(raiz, devolverFoco) {
        var lista = raiz.querySelector('[data-rd-menu] [role="menu"]:not([hidden])');
        if (!lista) return;
        lista.hidden = true;
        var botao = lista.parentElement.querySelector('[data-rd-menu-botao]');
        botao.setAttribute('aria-expanded', 'false');
        if (devolverFoco) botao.focus();
    }

    function abrirMenu(botao) {
        var lista = botao.parentElement.querySelector('[role="menu"]');
        lista.hidden = false;
        botao.setAttribute('aria-expanded', 'true');
        var primeiro = lista.querySelector('[role="menuitem"]');
        if (primeiro) primeiro.focus();
    }

    function teclaMenu(raiz, evento) {
        var lista = evento.target.closest('[role="menu"]');
        if (!lista) return false;
        var itens = Array.prototype.slice.call(lista.querySelectorAll('[role="menuitem"]'));
        var i = itens.indexOf(evento.target);
        if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
            evento.preventDefault();
            itens[(i + (evento.key === 'ArrowDown' ? 1 : itens.length - 1)) % itens.length].focus();
            return true;
        }
        if (evento.key === 'Home' || evento.key === 'End') {
            evento.preventDefault();
            itens[evento.key === 'Home' ? 0 : itens.length - 1].focus();
            return true;
        }
        if (evento.key === 'Escape') {
            evento.preventDefault();
            fecharMenu(raiz, true);
            return true;
        }
        if (evento.key === 'Tab') fecharMenu(raiz, false);
        return false;
    }

    // ── Diálogos (cobertura e exclusão) ───────────────────────────────────────────────────────
    function travarRolagem(travar) {
        document.documentElement.classList.toggle('rd-modal-aberto', travar);
    }

    function abrirDialogo(dialogo, abridor) {
        if (!dialogo || dialogo.open) return;
        dialogo.__abridor = abridor || document.activeElement;
        dialogo.showModal();
        travarRolagem(true);
    }

    function fecharDialogo(dialogo) {
        if (dialogo && dialogo.open) dialogo.close();
    }

    function aoFecharDialogo(evento) {
        var dialogo = evento.target;
        travarRolagem(!!document.querySelector('dialog.rd-modal[open]'));
        var abridor = dialogo.__abridor;
        dialogo.__abridor = null;
        if (abridor && abridor.isConnected) abridor.focus();
        else {
            var raiz = document.querySelector(RAIZ);
            var foco = raiz && raiz.querySelector('[data-rd-foco]');
            if (foco) foco.focus();
        }
    }

    function conterFoco(evento, dialogo) {
        if (evento.key !== 'Tab') return;
        var lista = focaveis(dialogo);
        if (!lista.length) return;
        var primeiro = lista[0];
        var ultimo = lista[lista.length - 1];
        if (evento.shiftKey && (document.activeElement === primeiro || !dialogo.contains(document.activeElement))) {
            evento.preventDefault();
            ultimo.focus();
        } else if (!evento.shiftKey && document.activeElement === ultimo) {
            evento.preventDefault();
            primeiro.focus();
        }
    }

    function fecharSobreposicoes(raiz) {
        fecharMenu(raiz, false);
        raiz.querySelectorAll('dialog.rd-modal[open]').forEach(function (d) { d.close(); });
    }

    // Cobertura: estado TEMPORÁRIO até Aplicar.
    function abrirCobertura(raiz, abridor) {
        var dialogo = raiz.querySelector('#rd-cobertura');
        if (!dialogo) return;
        var alvoId = abridor.dataset.alvo;
        var campo = alvoId ? document.getElementById(alvoId) : null;
        var atual = campo ? campo.value : (abridor.dataset.uf || '');
        dialogo.__ctx = { alvoId: alvoId, acao: abridor.dataset.acao || '' };
        dialogo.__selecao = new Set(atual ? [atual] : []);
        var busca = dialogo.querySelector('#rd-cob-busca');
        if (busca) busca.value = '';
        filtrarUfs(dialogo);
        dialogo.querySelector('[data-rd-cob-erro]').hidden = true;
        sincronizarCobertura(dialogo);
        garantirTotalUf(raiz);
        carregarMapa(dialogo);
        abrirDialogo(dialogo, abridor);
        var marcado = dialogo.querySelector('[data-rd-uf]:checked') || dialogo.querySelector('[data-rd-uf]:not(:disabled)');
        if (marcado) marcado.focus();
    }

    // Mapa sob demanda: ~70 KB que só quem abre o modal precisa. Uma busca por documento (o módulo
    // sobrevive às navegações do SPA) e cache do navegador na rota. Falhou? A lista é completa.
    var mapaPromessa = null;
    function obterMapa(url) {
        if (!mapaPromessa) {
            mapaPromessa = fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
                .then(function (r) { if (!r.ok) throw new Error('mapa'); return r.text(); });
            mapaPromessa.catch(function () { mapaPromessa = null; });
        }
        return mapaPromessa;
    }

    function carregarMapa(dialogo) {
        var vaga = dialogo && dialogo.querySelector('[data-rd-mapa-vaga]');
        if (!vaga || vaga.querySelector('svg')) return;
        obterMapa(vaga.dataset.url).then(function (html) {
            if (!vaga.isConnected || vaga.querySelector('svg')) return;
            vaga.innerHTML = html; // fragmento do próprio servidor, sem dado de usuário
            vaga.removeAttribute('aria-busy');
            sincronizarCobertura(dialogo);
        }).catch(function () {
            if (!vaga.isConnected) return;
            vaga.removeAttribute('aria-busy');
            var esq = vaga.querySelector('.rd-esq-mapa');
            if (esq) esq.remove();
            vaga.querySelector('[data-rd-mapa-falha]').hidden = false;
        });
    }

    function alternarUf(dialogo, uf, ligar) {
        var caixa = dialogo.querySelector('[data-rd-uf][value="' + uf + '"]');
        if (!caixa || caixa.disabled) return;
        if (ligar === undefined) ligar = !dialogo.__selecao.has(uf);
        if (ligar) dialogo.__selecao.add(uf); else dialogo.__selecao.delete(uf);
        dialogo.querySelector('[data-rd-cob-erro]').hidden = true;
        sincronizarCobertura(dialogo);
    }

    function sincronizarCobertura(dialogo) {
        var sel = dialogo.__selecao || new Set();
        dialogo.querySelectorAll('[data-rd-uf]').forEach(function (c) { c.checked = sel.has(c.value); });
        dialogo.querySelectorAll('[data-rd-mapa-uf]').forEach(function (g) {
            var uf = g.getAttribute('data-rd-mapa-uf');
            g.classList.toggle('rd-mapa-uf--marcada', sel.has(uf));
            if (g.hasAttribute('role')) g.setAttribute('aria-checked', sel.has(uf) ? 'true' : 'false');
        });
        dialogo.querySelectorAll('[data-rd-mapa-rotulo]').forEach(function (r) {
            r.classList.toggle('rd-mapa-rotulo--marcada', sel.has(r.getAttribute('data-rd-mapa-rotulo')));
        });
        var chips = dialogo.querySelector('[data-rd-cob-chips]');
        chips.replaceChildren();
        sel.forEach(function (uf) {
            var chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'rd-cob-chip';
            chip.setAttribute('data-rd-cob-remover', uf);
            chip.setAttribute('aria-label', 'Remover ' + uf + ' da seleção');
            chip.innerHTML = '<strong></strong><span aria-hidden="true">×</span>';
            chip.querySelector('strong').textContent = uf;
            chips.appendChild(chip);
        });
        dialogo.querySelector('[data-rd-cob-contagem]').textContent = sel.size === 0
            ? 'Nenhuma UF selecionada'
            : (sel.size === 1 ? '1 UF selecionada' : sel.size + ' UFs selecionadas');
    }

    function filtrarUfs(dialogo) {
        var termo = normaliza(dialogo.querySelector('#rd-cob-busca').value.trim());
        var visiveis = 0;
        dialogo.querySelectorAll('[data-rd-uf-item]').forEach(function (li) {
            var passa = !termo || li.dataset.busca.indexOf(termo) !== -1;
            li.hidden = !passa;
            if (passa) visiveis++;
        });
        dialogo.querySelector('[data-rd-cob-vazio]').hidden = visiveis > 0;
    }

    function aplicarCobertura(dialogo) {
        var sel = Array.from(dialogo.__selecao || []);
        if (!sel.length) {
            var erro = dialogo.querySelector('[data-rd-cob-erro]');
            erro.hidden = false;
            return;
        }
        var uf = sel[0];
        var ctx = dialogo.__ctx || {};
        if (ctx.alvoId) {
            var campo = document.getElementById(ctx.alvoId);
            if (campo) {
                campo.value = uf;
                var form = campo.form;
                var texto = form && form.querySelector('[data-rd-cobertura-texto]');
                var item = dialogo.querySelector('[data-rd-uf][value="' + uf + '"]');
                if (texto && item) texto.textContent = uf + ' · ' + item.parentElement.querySelector('.rd-uf-nome').textContent;
                pedirContagens(form, 0);
            }
            fecharDialogo(dialogo);
            return;
        }
        var envio = dialogo.querySelector('[data-rd-cob-form]');
        envio.action = ctx.acao;
        envio.querySelector('[name="uf"]').value = uf;
        dialogo.querySelector('[data-rd-cob-aplicar]').disabled = true;
        envio.submit();
    }

    // ── Quantidades do formulário ─────────────────────────────────────────────────────────────
    // Total da UF, total com os filtros e "(n)" ao lado de cada opção, no recorte da prévia. Cada
    // filtro marcado pede de novo (com espera curta); resposta velha nunca pinta por cima da nova.
    var NUM = new Intl.NumberFormat('pt-BR');

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function postarContagens(url, corpo, sinal) {
        return fetch(url, {
            method: 'POST', credentials: 'same-origin', signal: sinal,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
            body: JSON.stringify(corpo),
        }).then(function (r) {
            if (!r.ok) throw new Error('contagem ' + r.status);
            return r.json();
        });
    }

    function iniciarContagens(raiz) {
        var form = raiz.querySelector('#rd-form[data-rd-contagens]');
        if (!form || form.__rdContagens) return;
        form.__rdContagens = { versao: 0, controle: null, timer: null };
        pedirContagens(form, 0);
    }

    function pedirContagens(form, espera) {
        var e = form && form.__rdContagens;
        if (!e) return;
        clearTimeout(e.timer);
        e.timer = setTimeout(function () { buscarContagens(form); }, espera);
    }

    function buscarContagens(form) {
        var e = form.__rdContagens;
        var token = ++e.versao;
        if (e.controle) e.controle.abort();
        var controle = new AbortController();
        e.controle = controle;
        var dados = new FormData(form);
        var resumo = form.querySelector('[data-rd-resumo]');
        var erro = form.querySelector('[data-rd-contagem-erro]');

        form.setAttribute('data-contando', '');
        if (resumo) resumo.setAttribute('aria-busy', 'true');
        // As listas que vão mudar mostram que estão atualizando; a que acabou de ser clicada, não
        // (a contagem dela não depende da própria seleção).
        var origem = form.__rdListaAtiva && form.__rdListaAtiva.closest('.rd-faceta');
        form.querySelectorAll('.rd-faceta, .rd-faceta-graus').forEach(function (f) {
            if (f === origem) f.removeAttribute('data-atualizando'); else f.setAttribute('data-atualizando', '');
        });
        if (erro) erro.hidden = true;

        postarContagens(form.dataset.rdContagens, {
            uf: dados.get('uf') || '',
            orgao_contem: (dados.get('orgao_contem') || '').trim(),
            classes: dados.getAll('classes[]'),
            assuntos: dados.getAll('assuntos[]'),
            localidades: dados.getAll('localidades[]'),
            graus: dados.getAll('graus[]').map(Number),
        }, controle.signal).then(function (d) {
            if (token !== e.versao || !form.isConnected) return;
            aplicarContagens(form, d);
        }).catch(function (falha) {
            if (falha.name === 'AbortError' || token !== e.versao || !form.isConnected) return;
            if (erro) erro.hidden = false;
            var rodapeErro = form.querySelector('[data-rd-total-rodape]');
            if (rodapeErro && !form.hasAttribute('data-contado')) rodapeErro.textContent = '—';
        }).finally(function () {
            if (token !== e.versao) return;
            form.removeAttribute('data-contando');
            if (resumo) resumo.removeAttribute('aria-busy');
            form.querySelectorAll('[data-atualizando]').forEach(function (f) { f.removeAttribute('data-atualizando'); });
        });
    }

    function dataBr(iso) {
        var p = String(iso || '').split('-');
        return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : iso;
    }

    function aplicarContagens(form, d) {
        form.setAttribute('data-contado', '');
        ['classes', 'assuntos', 'localidades', 'graus'].forEach(function (faceta) {
            var mapa = (d.facetas && d.facetas[faceta]) || {};
            form.querySelectorAll('input[name="' + faceta + '[]"]').forEach(function (caixa) {
                var n = mapa[caixa.value] || 0;
                var rotulo = caixa.closest('label');
                var alvo = rotulo && rotulo.querySelector('[data-rd-n]');
                if (!alvo) return;
                alvo.textContent = '(' + NUM.format(n) + ')';
                alvo.removeAttribute('aria-hidden');
                rotulo.classList.toggle('rd-opcao-zero', n === 0);
                rotulo.dataset.n = n;
            });
        });
        ordenarPorQuantidade(form);

        var rotulo = form.querySelector('[data-rd-total-rotulo]');
        var rodape = form.querySelector('[data-rd-total-rodape]');
        if (rodape) rodape.textContent = NUM.format(d.total);
        if (rotulo) rotulo.textContent = (d.total === 1 ? 'processo' : 'processos') + ' em ' + d.dias + ' dias';
        pintarTotalUf(form.closest(RAIZ) || document, (new FormData(form)).get('uf'), d);
    }

    // Marcadas primeiro, depois da maior para a menor quantidade: com 700 assuntos em ordem
    // alfabética, os poucos que existem para a classe escolhida sumiam entre os "(0)". A lista em
    // que a pessoa acabou de clicar fica parada — mexer nela levaria o item de debaixo do cursor.
    function ordenarPorQuantidade(form) {
        var parada = form.__rdListaAtiva;
        form.querySelectorAll('.rd-checklist').forEach(function (lista) {
            if (lista === parada || lista.contains(document.activeElement)) return;
            var rotulos = Array.prototype.slice.call(lista.querySelectorAll(':scope > label'));
            rotulos.forEach(function (r, i) { if (r.dataset.ordem === undefined) r.dataset.ordem = i; });
            rotulos.sort(function (a, b) {
                var ma = a.querySelector('input').checked ? 1 : 0, mb = b.querySelector('input').checked ? 1 : 0;
                return (mb - ma) || (+b.dataset.n - +a.dataset.n) || (+a.dataset.ordem - +b.dataset.ordem);
            }).forEach(function (r) { lista.insertBefore(r, lista.querySelector('[data-rd-mais]')); });
            janelaLista(lista, false);
        });
        form.__rdListaAtiva = null;
    }

    // ── Listas de opções aos poucos ───────────────────────────────────────────────────────────
    // As opções vêm todas no HTML (a busca precisa de todas), mas a lista mostra 40 por vez: ao
    // chegar perto do fim, aparece "Carregando mais…" e entram as próximas. Marcadas sempre à vista.
    var LOTE = 40;

    function janelaLista(lista, reiniciar) {
        var campo = lista.parentElement.querySelector('[data-rd-checklist-busca]');
        var termo = normaliza(campo ? campo.value.trim() : '');
        if (reiniciar || !lista.__rdLimite) lista.__rdLimite = LOTE;
        var limite = lista.__rdLimite, mostradas = 0, total = 0;
        lista.querySelectorAll(':scope > label').forEach(function (rotulo) {
            var nome = rotulo.querySelector('[data-rd-nome]');
            if (termo && normaliza(nome ? nome.textContent : rotulo.textContent).indexOf(termo) === -1) { rotulo.hidden = true; return; }
            total++;
            var ver = rotulo.querySelector('input').checked || mostradas < limite;
            if (ver) mostradas++;
            if (rotulo.hidden && ver && !reiniciar) rotulo.classList.add('rd-entra');
            rotulo.hidden = !ver;
        });
        var mais = lista.querySelector('[data-rd-mais]');
        if (mais) {
            mais.hidden = mostradas >= total;
            mais.classList.remove('rd-carregando-mais');
            var texto = mais.querySelector('[data-rd-mais-texto]');
            if (texto) texto.textContent = 'Mostrando ' + NUM.format(mostradas) + ' de ' + NUM.format(total) + ' · role para ver mais';
        }
        var vazio = lista.nextElementSibling;
        if (vazio && vazio.classList.contains('rd-checklist-vazio')) vazio.hidden = total > 0;
    }

    function iniciarListas(raiz) {
        raiz.querySelectorAll('[data-rd-checklist]').forEach(function (lista) {
            if (lista.__rdJanela) return;
            lista.__rdJanela = true;
            janelaLista(lista, true);
            var mais = lista.querySelector('[data-rd-mais]');
            if (!mais || typeof IntersectionObserver !== 'function') return;
            new IntersectionObserver(function (entradas) {
                if (!entradas.some(function (e) { return e.isIntersecting; }) || mais.hidden || mais.classList.contains('rd-carregando-mais')) return;
                mais.classList.add('rd-carregando-mais');
                var texto = mais.querySelector('[data-rd-mais-texto]');
                if (texto) texto.textContent = 'Carregando mais…';
                // Um instante para o "carregando" ser visto; as opções já estão no documento.
                setTimeout(function () {
                    if (!lista.isConnected) return;
                    lista.__rdLimite += LOTE;
                    janelaLista(lista, false);
                }, 220);
            }, { root: lista, rootMargin: '0px 0px 60px 0px' }).observe(mais);
        });
    }

    function pintarTotalUf(escopo, uf, d) {
        escopo.querySelectorAll('[data-rd-uf-total]').forEach(function (el) {
            var alvo = el.getAttribute('data-rd-uf-total');
            if (alvo && alvo !== uf) return;
            el.textContent = (alvo ? ' · ' : '') + NUM.format(d.uf_total) + ' processos em ' + d.dias + ' dias no índice';
        });
    }

    // Modal aberto pelo painel do radar (fora do formulário): busca só o total da UF, com cache.
    function garantirTotalUf(raiz) {
        var vazio = raiz.querySelector('#rd-cobertura [data-rd-uf-total="SP"]');
        if (!vazio || vazio.textContent || !raiz.dataset.rdContagens) return;
        postarContagens(raiz.dataset.rdContagens, { uf: 'SP' }).then(function (d) {
            if (raiz.isConnected) pintarTotalUf(raiz.querySelector('#rd-cobertura'), 'SP', d);
        }).catch(function () { /* total é complemento: sem ele o modal segue funcionando */ });
    }

    // ── Inicialização (religada pelo SPA em cada visita, guarda por nó) ────────────────────────
    window.initRadarDistribuicao = function () {
        var raiz = document.querySelector(RAIZ);
        if (!raiz || raiz.__rd) return;
        raiz.__rd = true;

        // Snapshot do histórico pode voltar com um <dialog open> não modal: começa tudo fechado.
        raiz.querySelectorAll('dialog[open]').forEach(function (d) { d.removeAttribute('open'); });
        travarRolagem(false);
        marcarSelecionado(raiz);
        aplicarListaRadares(raiz);
        focarErros(raiz.querySelector('[data-rd-painel]'));
        iniciarListas(raiz);
        iniciarContagens(raiz);
        raiz.dataset.rdUrl = location.href;

        function talvezPreCarregar(e) {
            var t = e.target;
            if (!t || !t.closest) return;
            var cobertura = t.closest('[data-rd-cobertura-abrir]');
            var vaga = raiz.querySelector('[data-rd-mapa-vaga]');
            if (cobertura && vaga && !vaga.querySelector('svg')) obterMapa(vaga.dataset.url).catch(function () {});
            var link = t.closest('a[data-link][href]');
            if (!link || !raiz.contains(link)) return;
            var url = new URL(link.href, location.origin);
            if (url.origin !== location.origin || !ROTA.test(url.pathname)) return;
            e.stopPropagation();
            var atual = new URL(raiz.dataset.rdUrl || location.href, location.origin);
            if (url.pathname + url.search !== atual.pathname + atual.search) preCarregar(url.href);
        }
        raiz.addEventListener('animationend', function (e) {
            if (e.target.classList && e.target.classList.contains('rd-entra')) e.target.classList.remove('rd-entra');
        });
        raiz.addEventListener('mouseover', talvezPreCarregar);
        raiz.addEventListener('focusin', talvezPreCarregar);

        raiz.addEventListener('input', function (e) {
            if (e.target.id === 'rd-busca-radar') aplicarListaRadares(raiz);
            if (e.target.name === 'orgao_contem' && e.target.form) pedirContagens(e.target.form, 500);
            if (e.target.matches('[data-rd-checklist-busca]')) {
                var listaBusca = e.target.closest('.rd-busca').nextElementSibling;
                if (listaBusca && listaBusca.matches('[data-rd-checklist]')) { listaBusca.scrollTop = 0; janelaLista(listaBusca, true); }
            }
            if (e.target.id === 'rd-cob-busca') filtrarUfs(e.target.closest('dialog'));
        });
        raiz.addEventListener('change', function (e) {
            if (e.target.id === 'rd-ordem') aplicarListaRadares(raiz);
            if (e.target.matches('[data-rd-uf]')) alternarUf(e.target.closest('dialog'), e.target.value, e.target.checked);
            if (e.target.type === 'checkbox' && e.target.form && e.target.form.id === 'rd-form') {
                e.target.form.__rdListaAtiva = e.target.closest('.rd-checklist');
                pedirContagens(e.target.form, 300);
            }
        });

        raiz.addEventListener('click', function (e) {
            var t = e.target;

            var botaoMenu = t.closest('[data-rd-menu-botao]');
            if (botaoMenu) {
                if (botaoMenu.getAttribute('aria-expanded') === 'true') fecharMenu(raiz, false);
                else abrirMenu(botaoMenu);
                return;
            }
            if (t.closest('[role="menu"] [role="menuitem"]')) setTimeout(function () { fecharMenu(raiz, false); }, 0);

            var repetir = t.closest('[data-rd-contagem-repetir]');
            if (repetir) { pedirContagens(repetir.form, 0); return; }

            var detalhe = t.closest('[data-rd-detalhe]');
            if (detalhe) {
                var linha = document.getElementById(detalhe.getAttribute('aria-controls'));
                var abrir = detalhe.getAttribute('aria-expanded') !== 'true';
                detalhe.setAttribute('aria-expanded', abrir ? 'true' : 'false');
                if (linha) linha.hidden = !abrir;
                return;
            }

            var dica = t.closest('[data-rd-toggletip]');
            if (dica) {
                var texto = document.getElementById(dica.getAttribute('aria-controls'));
                var ver = dica.getAttribute('aria-expanded') !== 'true';
                dica.setAttribute('aria-expanded', ver ? 'true' : 'false');
                if (texto) texto.hidden = !ver;
                return;
            }

            var abreCobertura = t.closest('[data-rd-cobertura-abrir]');
            if (abreCobertura) { abrirCobertura(raiz, abreCobertura); return; }

            var abreDialogo = t.closest('[data-rd-dialogo]');
            if (abreDialogo) {
                var botaoMenuDono = raiz.querySelector('[data-rd-menu-botao][aria-expanded="true"]');
                abrirDialogo(document.getElementById(abreDialogo.dataset.rdDialogo), botaoMenuDono || abreDialogo);
                return;
            }

            var dialogo = t.closest('dialog.rd-modal');
            if (dialogo) {
                if (t.closest('[data-rd-modal-fechar]')) { fecharDialogo(dialogo); return; }
                // Clique no fundo (fora da caixa) cancela, exceto na confirmação destrutiva.
                if (t === dialogo && !dialogo.hasAttribute('data-rd-sem-fundo')) { fecharDialogo(dialogo); return; }
                if (t.closest('[data-rd-cob-aplicar]')) { aplicarCobertura(dialogo); return; }
                var remover = t.closest('[data-rd-cob-remover]');
                if (remover) {
                    alternarUf(dialogo, remover.getAttribute('data-rd-cob-remover'), false);
                    var caixa = dialogo.querySelector('[data-rd-uf][value="' + remover.getAttribute('data-rd-cob-remover') + '"]');
                    if (caixa) caixa.focus();
                    return;
                }
                var naMapa = t.closest('[data-rd-mapa-uf], [data-rd-mapa-rotulo]');
                if (naMapa) {
                    var uf = naMapa.getAttribute('data-rd-mapa-uf') || naMapa.getAttribute('data-rd-mapa-rotulo');
                    alternarUf(dialogo, uf);
                }
            }
        });

        raiz.addEventListener('keydown', function (e) {
            var dialogoAberto = e.target.closest && e.target.closest('dialog.rd-modal[open]');
            if (dialogoAberto) conterFoco(e, dialogoAberto);
            if (teclaMenu(raiz, e)) return;
            var regiao = e.target.closest && e.target.closest('[data-rd-mapa-uf][role="checkbox"]');
            if (regiao && (e.key === ' ' || e.key === 'Enter')) {
                e.preventDefault();
                alternarUf(regiao.closest('dialog'), regiao.getAttribute('data-rd-mapa-uf'));
            }
            if (e.key === 'Escape' && e.target.closest('[data-rd-toggletip]')) {
                var dica = e.target.closest('[data-rd-toggletip]');
                dica.setAttribute('aria-expanded', 'false');
                var texto = document.getElementById(dica.getAttribute('aria-controls'));
                if (texto) texto.hidden = true;
            }
        });

        raiz.addEventListener('submit', function (e) {
            var form = e.target;
            if (form.matches('[data-rd-busca-form]') && typeof window.navigateTo === 'function') {
                e.preventDefault();
                var url = new URL(form.action, location.origin);
                new FormData(form).forEach(function (valor, chave) {
                    if (String(valor).trim() !== '') url.searchParams.set(chave, String(valor).trim());
                });
                window.navigateTo(url.pathname + url.search);
                return;
            }
            // Formulário de radar sem cobertura válida não sai: o servidor recusaria do mesmo jeito.
            if (form.id === 'rd-form') {
                var uf = form.querySelector('[name="uf"]');
                if (uf && !uf.value) {
                    e.preventDefault();
                    var abridor = form.querySelector('[data-rd-cobertura-abrir]');
                    if (abridor) abrirCobertura(raiz, abridor);
                }
            }
        });

        // `close` não borbulha: captura na raiz pega também o diálogo do painel trocado depois.
        raiz.addEventListener('close', function (e) {
            if (e.target.matches && e.target.matches('dialog.rd-modal')) aoFecharDialogo(e);
        }, true);

        function foraDoMenu(e) {
            var aberto = raiz.querySelector('[data-rd-menu] [role="menu"]:not([hidden])');
            if (aberto && !aberto.parentElement.contains(e.target)) fecharMenu(raiz, false);
        }
        document.addEventListener('click', foraDoMenu, true);

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.radarDistribuicao = function () {
            document.removeEventListener('click', foraDoMenu, true);
            travarRolagem(false);
            ++versao;
            if (busca) busca.abort();
        };
    };

    window.initRadarDistribuicao();
})();

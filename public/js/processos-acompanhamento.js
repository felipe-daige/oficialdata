/**
 * Rede Oficial do domínio processual. Um renderer, sem transporte nem chamadas a provedores.
 * Documento/parte, CNJ, colagem, OAB e vigilância alimentam este mesmo componente Blade.
 * A API de cartão preserva os consumidores existentes; mapa() recebe estados explícitos por fonte.
 */
(function () {
    'use strict';
    if (window.ProcessosAcompanhamento) return;
    var SVG = 'http://www.w3.org/2000/svg';
    var handles = new Set();
    var POSICOES = [[], [[80, 50]], [[18, 50], [82, 50]], [[18, 24], [82, 24], [82, 78]],
        [[18, 24], [82, 24], [18, 78], [82, 78]],
        [[18, 22], [82, 22], [18, 52], [82, 52], [18, 82]],
        [[18, 22], [82, 22], [18, 52], [82, 52], [18, 82], [82, 82]]];
    var ROTULOS = { consultando: 'Consultando', aguardando: 'Na fila', concluida: 'Resposta recebida',
        vazio: 'Nenhum encontrado', parcial: 'Resposta parcial', erro: 'Sem resposta',
        indisponivel: 'Indisponível', sem_atualizacao: 'Andamento indisponível', encerrada: 'Etapa encerrada', sem_detalhe: 'Consulte o resumo da coleta' };
    var ESTADOS = { agora: 'consultando', processando: 'consultando', pronto: 'concluida', prontos: 'concluida',
        recebida: 'concluida', espera: 'aguardando', na_fila: 'aguardando', atencao: 'parcial', falha: 'erro' };

    function tempo(segundos) {
        var s = Math.max(0, Math.floor(Number(segundos) || 0));
        var pad = function (n) { return String(n).padStart(2, '0'); };
        return (s >= 3600 ? Math.floor(s / 3600) + ':' : '') + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60);
    }
    function pagina(fontes, indice) {
        var total = (fontes || []).length, paginas = Math.max(1, Math.ceil(total / 6));
        var p = Math.max(0, Math.min(Number(indice) || 0, paginas - 1));
        return { visiveis: (fontes || []).slice(p * 6, p * 6 + 6), pagina: p, paginas: paginas, total: total };
    }
    function normalizar(fontes, contador, final) {
        return (fontes || []).map(function (f, i) {
            // Contagem concluída não é prova de resposta: unidades sem desfecho ficam neutras.
            var estado = ESTADOS[f.estado] || f.estado;
            if (!estado) estado = final ? 'sem_detalhe' : contador && i < contador.feitos ? 'encerrada'
                : contador && i === contador.feitos ? 'consultando' : 'aguardando';
            var qtd = f.quantidade;
            var detalhe = f.rotulo || f.resumo || ROTULOS[estado] || 'Aguardando atualização';
            if (qtd !== null && qtd !== undefined) detalhe += ' · ' + qtd + (qtd === 1 ? ' processo' : ' processos');
            return { chave: String(f.chave || f.sigla || f.nome || i), sigla: f.curto || f.sigla || f.nome || 'Fonte',
                nome: f.nome || f.sigla || 'Fonte', estado: estado, detalhe: detalhe,
                sucesso: ['concluida', 'vazio'].includes(estado), atencao: ['parcial', 'erro', 'indisponivel', 'sem_atualizacao'].includes(estado) };
        });
    }
    function elemento(tag, classe, texto) {
        var e = document.createElement(tag);
        if (classe) e.className = classe;
        if (texto !== undefined) e.textContent = texto;
        return e;
    }
    function urlSegura(href, imagem) {
        try {
            var u = new URL(href, window.location.href);
            return u.origin === window.location.origin && /^https?:$/.test(u.protocol)
                && (imagem ? /^\/images\//.test(u.pathname) : /^\/app(?:\/|$)/.test(u.pathname)) ? u.href : null;
        } catch (_) { return null; }
    }
    function ligar(ref) {
        var root = typeof ref === 'string' ? document.getElementById(ref) || document.querySelector(ref) : ref;
        if (!root) return null;
        if (root.__processosAcompanhamento) return root.__processosAcompanhamento;
        var q = function (s) { return root.querySelector(s); };
        var dados = {}, fontes = [], indice = 0, selecionada = null, removida = false;
        var qtexto = function (s, valor) { var e = q(s); if (e && e.textContent !== String(valor || '')) e.textContent = valor || ''; };
        var exibir = function (s, mostrar) { var e = q(s); if (e) e.hidden = !mostrar; };
        var removers = [];
        function on(el, tipo, fn) { el.addEventListener(tipo, fn); removers.push(function () { el.removeEventListener(tipo, fn); }); }

        function criarFonte(f, logos) {
            var b = elemento('button', 'rede-node'); b.type = 'button'; b.dataset.fonte = f.chave; b.dataset.tribunal = f.chave;
            b.setAttribute('data-motion-sem-pressao', '');
            b.appendChild(elemento('span', 'rede-number'));
            var resultado = elemento('span', 'rede-outcome'); resultado.setAttribute('aria-hidden', 'true'); b.appendChild(resultado);
            var marca = elemento('span', 'rede-mark', f.sigla); marca.setAttribute('aria-hidden', 'true');
            var institucional = String(f.sigla).match(/^(TJ[A-Z]{2,3}|TRF[1-6]|TRT\d{1,2}|STJ|STF|TST)/i);
            var logo = (logos || {})[f.sigla] || (institucional && (logos || {})[institucional[0].toUpperCase()]);
            var src = logo && urlSegura(logo.logo, true);
            if (src) {
                marca.textContent = ''; marca.classList.add('rede-mark-imagem'); marca.setAttribute('data-logo-tribunal', '');
                if (/^#[a-f0-9]{3,8}$/i.test(logo.fundo || '')) marca.style.setProperty('background-color', logo.fundo, 'important');
                var img = elemento('img'); img.src = src; img.alt = ''; img.decoding = 'async';
                if (Number(logo.simbolo_largura) > 0) {
                    var janela = elemento('span', 'processos-acompanhamento__logo-janela'); janela.style.aspectRatio = Number(logo.simbolo_largura) + ' / 32';
                    janela.appendChild(img); marca.appendChild(janela);
                } else marca.appendChild(img);
            }
            b.appendChild(marca); var texto = elemento('span'); texto.appendChild(elemento('strong')); texto.appendChild(elemento('small')); b.appendChild(texto);
            return b;
        }
        function conexoes() {
            if (removida) return;
            var mapa = q('.rede-map'), svg = q('.rede-conexoes'), selo = q('.rede-selo');
            if (!mapa || !svg || !selo) return;
            var r = mapa.getBoundingClientRect(), h = selo.getBoundingClientRect();
            if (window.matchMedia('(max-width:760px)').matches || !r.width || !r.height) { svg.replaceChildren(); return; }
            svg.setAttribute('viewBox', '0 0 ' + r.width + ' ' + r.height);
            var cx = h.left - r.left + h.width / 2, cy = h.top - r.top + h.height / 2;
            var tracos = Array.from(q('.rede-nodes').children).map(function (b) {
                var a = b.getBoundingClientRect(), x = a.left - r.left + a.width / 2, y = a.top - r.top + a.height / 2;
                var path = document.createElementNS(SVG, 'path');
                path.setAttribute('d', 'M' + cx + ' ' + cy + ' C' + x + ' ' + cy + ',' + cx + ' ' + y + ',' + x + ' ' + y);
                path.setAttribute('class', b.classList.contains('processando') ? 'processando' : b.dataset.desfecho === 'sucesso' ? 'recebida' : b.dataset.desfecho === 'indeterminado' ? 'falha' : '');
                return path;
            });
            svg.replaceChildren.apply(svg, tracos);
        }
        function inspecao() {
            var f = fontes.find(function (x) { return x.chave === selecionada; });
            exibir('[data-acomp-inspecao]', !!f);
            if (f) {
                qtexto('[data-acomp-inspecao] strong', f.nome);
                qtexto('[data-acomp-inspecao] p', f.detalhe + (f.atencao ? '. Isso não comprova ausência de processos.' : ''));
            }
        }
        function mapa(lista, opcoes) {
            opcoes = opcoes || {};
            dados.fontes = lista || [];
            if (opcoes.logos) dados.logos = opcoes.logos;
            fontes = normalizar(lista, dados.contador, dados.final);
            if (opcoes.pagina !== undefined) indice = opcoes.pagina;
            if (opcoes.selecionada !== undefined) selecionada = opcoes.selecionada;
            var pg = pagina(fontes, indice); indice = pg.pagina;
            root.dataset.acompFontes = String(fontes.length);
            var nos = q('.rede-nodes'); if (!nos) return;
            var antigos = new Map(Array.from(nos.children).map(function (n) { return [n.dataset.fonte, n]; }));
            var visiveis = new Set();
            pg.visiveis.forEach(function (f, i) {
                visiveis.add(f.chave);
                var b = antigos.get(f.chave) || criarFonte(f, opcoes.logos || dados.logos);
                b.classList.toggle('processando', f.estado === 'consultando');
                b.dataset.estado = f.estado;
                if (f.sucesso || f.atencao) b.dataset.desfecho = f.sucesso ? 'sucesso' : 'indeterminado'; else b.removeAttribute('data-desfecho');
                b.querySelector('.rede-number').textContent = String(indice * 6 + i + 1).padStart(2, '0');
                b.querySelector('.rede-outcome').textContent = f.sucesso ? '✓' : f.atencao ? '!' : '';
                b.querySelector('strong').textContent = f.nome;
                var small = b.querySelector('small'); if (small.textContent !== f.detalhe) small.textContent = f.detalhe;
                b.setAttribute('aria-pressed', String(f.chave === selecionada)); b.setAttribute('aria-label', f.nome + ': ' + f.detalhe);
                var p = POSICOES[pg.visiveis.length][i]; b.style.left = p[0] + '%'; b.style.top = p[1] + '%';
                // Fontes podem entrar no meio da busca. A ordem do DOM guia o teclado e a grade no celular.
                if (nos.children[i] !== b) nos.insertBefore(b, nos.children[i] || null);
            });
            antigos.forEach(function (b, key) { if (!visiveis.has(key)) b.remove(); });
            exibir('.rede-map-nav', pg.paginas > 1);
            q('[data-rede-anterior]').disabled = indice === 0; q('[data-rede-proxima]').disabled = indice === pg.paginas - 1;
            qtexto('[data-rede-pagina]', (indice * 6 + 1) + '–' + Math.min(pg.total, indice * 6 + 6) + ' de ' + pg.total + ' fontes');
            inspecao(); conexoes();
        }
        function atualizar(d, opcoes) {
            if (removida) return;
            d = d || {}; opcoes = opcoes || {};
            if (d.centro) d = Object.assign({}, d, { centro: Object.assign({}, dados.centro || {}, d.centro) });
            dados = Object.assign({}, dados, d);
            if (opcoes.final !== undefined) dados.final = opcoes.final;
            if (opcoes.atencao !== undefined) dados.atencao = opcoes.atencao;
            root.dataset.acompFinal = String(!!dados.final); root.dataset.acompAtencao = String(!!dados.atencao);
            qtexto('[data-acomp-titulo]', dados.frase || dados.titulo);
            qtexto('[data-acomp-detalhe]', dados.detalhe);
            qtexto('[data-acomp-estado]', dados.estado || (dados.final ? 'Busca encerrada' : 'Consultando tribunais'));
            var centro = dados.centro || {};
            ['rotulo', 'tipo', 'nome', 'documento'].forEach(function (k) { if (centro[k] !== undefined) qtexto('[data-acomp-centro-' + k + ']', centro[k]); });
            var c = dados.contador;
            qtexto('[data-acomp-contador]', c && Number(c.total) > 0 ? c.feitos + ' de ' + c.total + (c.unidade ? ' ' + c.unidade : ' etapas encerradas') : '');
            if (c && c.decorrido !== undefined) {
                exibir('[data-acomp-relogio]', true); qtexto('[data-acomp-tempo]', tempo(c.decorrido));
                qtexto('[data-acomp-tempo-rotulo]', dados.final ? 'duração da busca' : 'tempo decorrido');
            }
            // Estimativa só com pelo menos duas unidades medidas e nunca depois do encerramento.
            var restante = !dados.final && c && c.feitos >= 2 && c.feitos < c.total && c.decorrido > 0
                ? Math.ceil((c.decorrido / c.feitos) * (c.total - c.feitos) / 60) : null;
            exibir('[data-acomp-restam]', restante !== null); qtexto('[data-acomp-restam]', restante ? 'restam ~' + restante + ' min' : '');
            var fracao = dados.fracao === null || dados.fracao === undefined ? null : Math.max(0, Math.min(1, Number(dados.fracao)));
            var barra = q('[data-acomp-barra]');
            barra.hidden = !!dados.final && fracao === null;
            if (fracao === null) barra.removeAttribute('value'); else barra.value = Math.round(fracao * 100);
            q('[data-acomp-anel]').setAttribute('stroke-dasharray', (fracao === null ? 0 : fracao * 100) + ' 100');
            var lista = dados.fontes;
            if (Object.prototype.hasOwnProperty.call(d, 'unidades')) lista = d.unidades;
            if (Object.prototype.hasOwnProperty.call(d, 'fontes') || Object.prototype.hasOwnProperty.call(d, 'unidades')) dados.fontes = lista || [];
            // Sem desfecho por origem, mostrar a etapa conhecida e jamais inventar tribunais verdes.
            if (!(lista || []).length) lista = [{ chave: 'etapa', sigla: centro.fonte || 'BUSCA', nome: centro.fonte || 'Preparando a busca',
                estado: dados.final ? (dados.atencao ? 'sem_atualizacao' : 'encerrada') : 'consultando',
                rotulo: dados.frase || dados.titulo || 'Aguardando andamento' }];
            mapa(lista);
            qtexto('[data-acomp-legenda]', fontes.length + (fontes.length === 1 ? ' fonte / etapa' : ' fontes / etapas'));
            qtexto('[data-acomp-resumo]', dados.resumo || dados.achados || (dados.final ? 'Confira o desfecho de cada fonte.' : 'Os resultados aparecem conforme são recebidos.'));
            var linhas = q('[data-acomp-linhas]');
            if (Object.prototype.hasOwnProperty.call(d, 'linhas')) {
                linhas.replaceChildren.apply(linhas, (d.linhas || []).map(function (l) { return elemento('li', '', typeof l === 'string' ? l : l.texto || ''); }));
                linhas.hidden = !linhas.children.length;
            }
            if (Object.prototype.hasOwnProperty.call(d, 'acoes')) {
                var acoes = q('[data-acomp-acoes]'); acoes.replaceChildren();
                (d.acoes || []).forEach(function (a) {
                    var href = urlSegura(a.href); if (!href) return;
                    var link = elemento('a', 'rede-btn processos-acompanhamento__acao', a.rotulo); link.href = href; link.setAttribute('data-link', ''); acoes.appendChild(link);
                });
                acoes.hidden = !acoes.children.length;
            }
        }
        function desligar() {
            if (removida) return;
            removida = true; removers.forEach(function (f) { f(); });
            if (resize) resize.disconnect(); handles.delete(handle); delete root.__processosAcompanhamento;
        }
        var handle = { nos: { card: root }, atualizar: atualizar, mapa: mapa,
            concluir: function (d) { atualizar(Object.assign({ fracao: 1 }, d), { final: true, atencao: fontes.some(function (f) { return f.atencao; }) }); },
            falhar: function (d) { atualizar(d, { final: true, atencao: true }); },
            semMedida: function () { atualizar({ fracao: null, contador: null }); }, desligar: desligar };
        root.__processosAcompanhamento = handle; handles.add(handle);
        on(root, 'click', function (ev) {
            var alvo = ev.target.closest && ev.target.closest('button'); if (!alvo) return;
            if (alvo.hasAttribute('data-rede-anterior')) { indice--; mapa(dados.fontes || []); }
            else if (alvo.hasAttribute('data-rede-proxima')) { indice++; mapa(dados.fontes || []); }
            else if (alvo.dataset.fonte) {
                selecionada = selecionada === alvo.dataset.fonte ? null : alvo.dataset.fonte;
                root.querySelectorAll('[data-fonte]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.fonte === selecionada)); });
                inspecao();
            }
        });
        on(window, 'resize', conexoes);
        var resize = typeof ResizeObserver === 'function' ? new ResizeObserver(conexoes) : null;
        if (resize) resize.observe(q('.rede-map'));
        try { atualizar(JSON.parse(q('[data-acomp-dados]').textContent)); } catch (_) { atualizar({}); }
        return handle;
    }
    function montar(alvo, opcoes) {
        var molde = document.querySelector('[data-processos-acompanhamento-molde]');
        if (!alvo || !molde) return null;
        var copia = molde.content.cloneNode(true), card = copia.querySelector('[data-processos-acompanhamento]');
        var prefixo = (opcoes || {}).prefixo || 'processos-dinamico', de = card.dataset.prefixo;
        copia.querySelectorAll('[id],[aria-labelledby]').forEach(function (el) {
            ['id', 'aria-labelledby'].forEach(function (a) { var v = el.getAttribute(a); if (v) el.setAttribute(a, v.replace(de, prefixo)); });
        });
        card.dataset.prefixo = prefixo; alvo.appendChild(copia); return ligar(card);
    }
    function hidratar() {
        handles.forEach(function (h) { if (!h.nos.card.isConnected) h.desligar(); });
        document.querySelectorAll('[data-processos-acompanhamento]').forEach(ligar);
    }
    window.ProcessosAcompanhamento = { ligar: ligar, montar: montar, normalizar: normalizar, pagina: pagina, tempo: tempo };
    document.addEventListener('DOMContentLoaded', hidratar);
    document.addEventListener('spa:navegou', hidratar);
    window.addEventListener('pageshow', hidratar);
    if (document.readyState !== 'loading') hidratar();
    if (typeof MutationObserver === 'function') new MutationObserver(function () {
        handles.forEach(function (h) { if (!h.nos.card.isConnected) h.desligar(); });
    }).observe(document.documentElement, { childList: true, subtree: true });
})();

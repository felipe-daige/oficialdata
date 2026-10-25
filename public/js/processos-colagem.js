/**
 * Tela do acompanhamento de uma colagem de CNJ — /app/processos/listas/{id}.
 *
 * O servidor classifica tudo (`AcompanhamentoColagem::snapshot`); aqui só se pinta o retrato:
 * cabeçalho, mapa de tribunais no molde da Rede Oficial (classes `.rede-*` de rede-oficial.css),
 * "Não entraram", a lista com filtro e a linha do tempo. Enquanto `estado = andamento`, consulta
 * `data-status-url` a cada 3 s; ao concluir, para, congela o relógio e mostra o botão da gaveta,
 * que chega uma vez e fica com as ondas (exceção registrada em movimento.md, 24/10/2026).
 *
 * Regras que este arquivo guarda:
 *  - Texto vindo do servidor entra por `textContent`, nunca por innerHTML.
 *  - Nada de laço pedindo atenção além do tracejado das conexões (já da Rede Oficial) e das ondas
 *    do botão; os marcadores de estado da lista são estáticos.
 *  - Timers e listeners saem em `window._cleanupFunctions.colagem` (navegação do SPA).
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
 */
(function () {
    'use strict';

    var INTERVALO_MS = 3000;
    var POR_PAGINA = 6;
    // Posições (% do mapa) por quantidade de cartões — a mesma tabela `LAYOUTS` de
    // public/js/consulta-lote-detalhe.js (Rede Oficial), para os dois mapas se comportarem igual.
    var LAYOUTS = [[], [[50, 15]], [[17, 50], [83, 50]], [[50, 15], [84, 54], [16, 54]], [[22, 20], [78, 20], [78, 84], [22, 84]],
        [[50, 15], [86, 47], [73, 85], [27, 85], [14, 47]], [[22, 20], [76, 21], [87, 50], [73, 84], [24, 87], [11, 49]]];
    var ORDEM = { em_busca: 0, atencao: 1, prontos: 2, na_fila: 3 };
    var FILTROS = [['todos', 'Todos'], ['em_busca', 'Em busca'], ['prontos', 'Prontos'], ['atencao', 'Atenção'], ['na_fila', 'Na fila']];
    var SVG_NS = 'http://www.w3.org/2000/svg';
    var FUSO = 'America/Sao_Paulo';

    var atual = null; // { root, s, timer, relogio, filtro, tribunal, pagina, chegou, removedores }

    // ── Puras (expostas para teste) ─────────────────────────────────────────────────────────────

    function formatarTempo(seg) {
        var s = Math.max(0, Math.floor(Number(seg) || 0));
        var h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), r = s % 60;
        var dois = function (n) { return String(n).padStart(2, '0'); };
        return h > 0 ? h + ':' + dois(m) + ':' + dois(r) : dois(m) + ':' + dois(r);
    }

    function restamTexto(seg) {
        if (seg === null || seg === undefined) return null;
        if (seg < 60) return 'restam menos de 1 min';
        return 'restam ~' + Math.ceil(seg / 60) + ' min';
    }

    function filtrar(itens, filtro) {
        return (itens || [])
            .map(function (item, i) { return { item: item, i: i }; })
            .filter(function (x) {
                if (ORDEM[x.item.grupo] === undefined) return false;
                return filtro === 'todos' || !filtro || x.item.grupo === filtro;
            })
            .sort(function (a, b) { return (ORDEM[a.item.grupo] - ORDEM[b.item.grupo]) || (a.i - b.i); })
            .map(function (x) { return x.item; });
    }

    function paginaDeTribunais(tribunais, pagina) {
        var lista = tribunais || [];
        var paginas = Math.max(1, Math.ceil(lista.length / POR_PAGINA));
        var p = Math.min(Math.max(0, pagina || 0), paginas - 1);
        return { visiveis: lista.slice(p * POR_PAGINA, p * POR_PAGINA + POR_PAGINA), total: lista.length, paginas: paginas, pagina: p };
    }

    function plural(n, um, varios) { return n === 1 ? um : varios; }

    function reais(v) {
        var partes = (Number(v) || 0).toFixed(2).split('.');
        return 'R$ ' + partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + partes[1];
    }

    function partes(iso, opcoes) {
        var out = {};
        new Intl.DateTimeFormat('pt-BR', Object.assign({ timeZone: FUSO, hourCycle: 'h23' }, opcoes))
            .formatToParts(new Date(iso)).forEach(function (p) { out[p.type] = p.value; });
        return out;
    }

    function dataHora(iso) {
        var p = partes(iso, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
        return p.day + '/' + p.month + '/' + p.year + ' às ' + p.hour + ':' + p.minute;
    }

    function hora(iso) {
        var p = partes(iso, { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        return p.hour + ':' + p.minute + ':' + p.second;
    }

    /** Hora do evento; em outro dia (de São Paulo) que não hoje, o dia e a hora — quem volta dias depois. */
    function horaDoEvento(iso, agora) {
        var dia = function (d) { var p = partes(d, { day: '2-digit', month: '2-digit', year: 'numeric' }); return p.year + p.month + p.day; };
        if (dia(iso) === dia(agora || new Date())) return hora(iso);
        var p = partes(iso, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
        return p.day + '/' + p.month + ' ' + p.hour + ':' + p.minute;
    }

    /** Nota do rodapé: só promete busca enquanto anda; só cita a gaveta que ainda existe (gêmea no Blade). */
    function notaRodape(s) {
        var andando = s.estado !== 'concluida';
        return ((andando ? 'Pode sair desta tela: a busca continua em segundo plano. ' : '')
            + (s.gaveta && s.gaveta.url ? 'A lista fica na gaveta “' + s.gaveta.nome + '”.' : '')).trim();
    }

    // ── Pintura ─────────────────────────────────────────────────────────────────────────────────

    function q(sel) { return atual && atual.root ? atual.root.querySelector(sel) : null; }

    /** Só escreve quando muda: reescrever o mesmo texto a cada poll faz o leitor de tela repetir. */
    function texto(sel, valor) { var e = q(sel); if (e && e.textContent !== valor) e.textContent = valor; return e; }

    function no(tag, classe, valor) {
        var e = document.createElement(tag);
        if (classe) e.className = classe;
        if (valor !== undefined && valor !== null) e.textContent = valor;
        return e;
    }

    function linhas(el, partesTexto) {
        if (!el) return;
        var filhos = [];
        partesTexto.forEach(function (t, i) {
            if (i > 0) filhos.push(document.createElement('br'));
            filhos.push(document.createTextNode((i > 0 ? ' ' : '') + t));
        });
        el.replaceChildren.apply(el, filhos);
    }

    function pintarCabecalho(s) {
        var c = s.contagem, concluida = s.estado === 'concluida';
        var naoEntraram = (c.atencao || 0) + (c.fora || 0); // o mesmo conjunto do painel "Não entraram"
        var semMapa = !s.tribunais || s.tribunais.length === 0;
        atual.root.dataset.estado = s.estado;
        texto('[data-colagem-status]', concluida && s.encerrada_em ? 'Busca concluída em ' + dataHora(s.encerrada_em) : 'Consultando tribunais');
        linhas(q('[data-colagem-titulo]'), concluida && c.acompanhados === 0
            ? [c.ja_no_acervo + ' ' + plural(c.ja_no_acervo, 'processo já monitorado entrou', 'processos já monitorados entraram') + ' na gaveta.']
            : concluida
                ? [c.prontos + ' ' + plural(c.prontos, 'processo pronto', 'processos prontos') + ' na gaveta.']
                : ['Tribunais conectados.', 'Sua gaveta toma forma.']);
        texto('[data-colagem-frase]', !concluida
            ? 'Cada processo aparece abaixo assim que o tribunal responde. Pode sair desta tela: a busca continua.'
            : naoEntraram === 1 ? 'O que não entrou está abaixo do mapa, com o motivo.'
                : naoEntraram > 1 ? 'Os ' + naoEntraram + ' que não entraram estão abaixo do mapa, com o motivo.'
                    : c.acompanhados === 0 ? 'Nenhuma busca nova foi necessária: todos já eram monitorados.'
                        : 'Todos estão no acervo e monitorados.');
        var mapa = q('.rede-map'), rodapeMapa = q('.rede-caption-bottom');
        if (mapa) mapa.hidden = semMapa;
        if (rodapeMapa) rodapeMapa.hidden = semMapa;
        texto('[data-colagem-tempo-rotulo]', concluida ? 'duração da busca' : 'tempo decorrido');
        var restam = restamTexto(concluida ? null : s.restam_segundos);
        var elRestam = texto('[data-colagem-restam]', restam || '');
        if (elRestam) elRestam.hidden = !restam;
        atualizarTempo();

        var cta = q('[data-colagem-cta]');
        if (cta) cta.hidden = !concluida;
        if (concluida && !atual.chegou) {
            atual.chegou = true;
            var link = q('.colagem-cta');
            if (link) link.classList.add('colagem-cta--chegando', 'colagem-cta--ondas');
        }
        texto('[data-colagem-cta-sub]', s.gaveta.processos + ' ' + plural(s.gaveta.processos, 'processo monitorado', 'processos monitorados'));

        var pct = c.acompanhados > 0 ? Math.round(100 * c.concluidos / c.acompanhados) : 100;
        var anel = q('[data-colagem-anel]');
        if (anel) anel.setAttribute('stroke-dasharray', pct + ' 100');
        texto('[data-colagem-centro-total]', c.concluidos + ' de ' + c.acompanhados + ' ' + plural(c.acompanhados, 'concluído', 'concluídos'));
        texto('[data-colagem-legenda]', s.tribunais.length + ' ' + plural(s.tribunais.length, 'tribunal', 'tribunais') + ' · '
            + c.acompanhados + ' ' + plural(c.acompanhados, 'processo', 'processos'));
        texto('[data-colagem-rodape]', c.concluidos + ' de ' + c.acompanhados + ' ' + plural(c.acompanhados, 'processo concluído', 'processos concluídos')
            + ' · ' + s.movimentacoes + ' ' + plural(s.movimentacoes, 'movimentação registrada', 'movimentações registradas'));
        texto('[data-colagem-rodape-nota]', concluida ? 'Toque num tribunal para ver só os processos dele.' : 'Os processos prontos já podem ser abertos.');
        var nota = notaRodape(s);
        var elNota = texto('[data-colagem-nota]', nota);
        if (elNota) elNota.hidden = nota === '';
    }

    function atualizarTempo() {
        if (!atual) return;
        var s = atual.s;
        var inicio = Date.parse(s.confirmada_em);
        var fim = s.encerrada_em ? Date.parse(s.encerrada_em) : Date.now();
        if (!isFinite(inicio) || !isFinite(fim)) return;
        texto('[data-colagem-tempo]', formatarTempo((fim - inicio) / 1000));
    }

    function pintarMapa(s) {
        var mapa = q('.rede-map'), nos = q('.rede-nodes');
        if (!mapa || !nos) return;
        var pg = paginaDeTribunais(s.tribunais, atual.pagina);
        atual.pagina = pg.pagina;
        var nav = q('.rede-map-nav');
        if (nav) nav.hidden = pg.paginas <= 1;
        var ant = q('[data-rede-anterior]'), prox = q('[data-rede-proxima]');
        if (ant) ant.disabled = pg.pagina === 0;
        if (prox) prox.disabled = pg.pagina >= pg.paginas - 1;
        texto('[data-rede-pagina]', (pg.pagina * POR_PAGINA + 1) + '–' + Math.min(pg.total, (pg.pagina + 1) * POR_PAGINA) + ' de ' + pg.total + ' tribunais');

        var atuais = {};
        Array.prototype.forEach.call(nos.children, function (e) { if (e.dataset) atuais[e.dataset.tribunal] = e; });
        var layout = LAYOUTS[Math.min(pg.visiveis.length, 6)];
        var ordem = [];
        pg.visiveis.forEach(function (t, i) {
            var e = atuais[t.sigla] || criarNo(t, (s && s.logos) || {});
            delete atuais[t.sigla];
            e.querySelector('[data-numero]').textContent = String(pg.pagina * POR_PAGINA + i + 1).padStart(2, '0');
            e.querySelector('strong').textContent = t.nome ? t.sigla + ' · ' + t.nome : t.sigla;
            e.querySelector('small').textContent = t.resumo;
            e.classList.toggle('processando', t.estado === 'consultando');
            if (t.estado === 'pronto') e.setAttribute('data-desfecho', 'sucesso');
            else if (t.estado === 'atencao') e.setAttribute('data-desfecho', 'indeterminado');
            else e.removeAttribute('data-desfecho');
            e.querySelector('.rede-outcome').textContent = t.estado === 'pronto' ? '✓' : t.estado === 'atencao' ? '!' : '';
            e.setAttribute('aria-pressed', atual.tribunal === t.sigla ? 'true' : 'false');
            e.setAttribute('aria-label', (t.nome ? t.sigla + ', ' + t.nome : t.sigla) + ': ' + t.resumo + '. Filtrar a lista por este tribunal.');
            e.dataset.estado = t.estado;
            e.style.left = layout[i] ? layout[i][0] + '%' : '';
            e.style.top = layout[i] ? layout[i][1] + '%' : '';
            ordem.push(e);
        });
        Object.keys(atuais).forEach(function (k) { atuais[k].remove(); });
        ordem.forEach(function (e) { if (e.parentNode !== nos) nos.appendChild(e); });
        desenharConexoes();
    }

    /**
     * Placa da logo do tribunal (arquivo local, `LogoTribunal`), a mesma do `<x-logo-tribunal>`:
     * fundo da marca e `data-logo-tribunal`, que dá o relevo no tema escuro. Marca com `simbolo_largura`
     * mostra só o símbolo do lockup, por uma janela na altura da placa. Decorativa: a sigla vem ao lado.
     */
    function logoTribunal(m, classe) {
        var placa = no('span', classe);
        placa.setAttribute('aria-hidden', 'true');
        placa.setAttribute('data-logo-tribunal', '');
        if (placa.style.setProperty) placa.style.setProperty('background-color', m.fundo || '#ffffff', 'important');
        var img = document.createElement('img');
        img.src = m.logo;
        img.alt = '';
        img.decoding = 'async';
        if (m.simbolo_largura) {
            var janela = no('span', 'colagem-logo-janela');
            janela.style.aspectRatio = m.simbolo_largura + ' / 32';
            janela.appendChild(img);
            placa.appendChild(janela);
        } else {
            placa.appendChild(img);
        }
        return placa;
    }

    function criarNo(t, logos) {
        var b = no('button', 'rede-node');
        b.type = 'button';
        b.dataset.tribunal = t.sigla;
        b.setAttribute('data-motion-sem-pressao', '');
        var numero = no('span', 'rede-number');
        numero.setAttribute('data-numero', '');
        b.appendChild(numero);
        var borda = document.createElementNS(SVG_NS, 'svg');
        borda.setAttribute('class', 'rede-source-border');
        borda.setAttribute('aria-hidden', 'true');
        var rect = document.createElementNS(SVG_NS, 'rect');
        ['x', 'y'].forEach(function (k) { rect.setAttribute(k, '1'); });
        rect.setAttribute('rx', '12');
        rect.setAttribute('pathLength', '100');
        borda.appendChild(rect);
        b.appendChild(borda);
        var resultado = no('span', 'rede-outcome');
        resultado.setAttribute('aria-hidden', 'true');
        b.appendChild(resultado);
        var logo = logos && logos[t.sigla];
        var marca = logo ? logoTribunal(logo, 'rede-mark rede-mark-imagem') : no('span', 'rede-mark', t.sigla);
        marca.setAttribute('aria-hidden', 'true');
        b.appendChild(marca);
        var corpo = no('span');
        corpo.appendChild(no('strong'));
        corpo.appendChild(no('small'));
        b.appendChild(corpo);
        return b;
    }

    /** Um traço por cartão, do selo ao cartão. No celular os cartões empilham e o traço some. */
    function desenharConexoes() {
        var mapa = q('.rede-map'), svg = q('.rede-conexoes'), selo = q('.rede-selo'), nos = q('.rede-nodes');
        if (!mapa || !svg || !selo || !nos) return;
        var compacto = !!(window.matchMedia && window.matchMedia('(max-width: 520px)').matches);
        var r = mapa.getBoundingClientRect(), hub = selo.getBoundingClientRect();
        if (compacto || !r.width || !r.height) { svg.replaceChildren(); return; }
        svg.setAttribute('viewBox', '0 0 ' + r.width + ' ' + r.height);
        var cx = hub.left - r.left + hub.width / 2, cy = hub.top - r.top + hub.height / 2;
        var tracos = [];
        Array.prototype.forEach.call(nos.children, function (n) {
            var b = n.getBoundingClientRect();
            var x = b.left - r.left + b.width / 2, y = b.top - r.top + b.height / 2;
            var borda = n.querySelector('.rede-source-border');
            if (borda && borda.firstElementChild) {
                borda.setAttribute('viewBox', '0 0 ' + n.offsetWidth + ' ' + n.offsetHeight);
                borda.firstElementChild.setAttribute('width', Math.max(0, n.offsetWidth - 2));
                borda.firstElementChild.setAttribute('height', Math.max(0, n.offsetHeight - 2));
            }
            var classe = { consultando: 'processando', pronto: 'recebida', atencao: 'falha' }[n.dataset.estado] || '';
            var arco = document.createElementNS(SVG_NS, 'path');
            if (classe) arco.setAttribute('class', classe);
            arco.setAttribute('d', 'M' + x + ' ' + y + ' C' + ((x + cx) / 2) + ' ' + y + ' ' + ((x + cx) / 2) + ' ' + cy + ' ' + cx + ' ' + cy);
            tracos.push(arco);
        });
        svg.replaceChildren.apply(svg, tracos);
    }

    function marcador(grupo) {
        var m = no('span', 'colagem-marca colagem-marca--' + grupo);
        m.setAttribute('aria-hidden', 'true');
        m.textContent = grupo === 'prontos' ? '✓' : grupo === 'atencao' ? '!' : '';
        return m;
    }

    function linhaProcesso(item, comMotivo) {
        var li = no('li', 'colagem-linha');
        li.appendChild(marcador(item.grupo));
        var corpo = no('div', 'colagem-linha__corpo');
        var topo = no('div', 'colagem-linha__topo');
        topo.appendChild(no('span', 'colagem-numero', item.numero_formatado));
        if (item.tribunal) {
            var trib = no('span', 'colagem-tribunal');
            var logo = atual && atual.s && atual.s.logos && atual.s.logos[item.tribunal];
            if (logo) trib.appendChild(logoTribunal(logo, 'colagem-logo'));
            trib.appendChild(no('span', null, item.tribunal));
            topo.appendChild(trib);
        }
        corpo.appendChild(topo);
        var detalhe;
        if (comMotivo) {
            detalhe = [item.motivo, item.valor_devolvido ? reais(item.valor_devolvido) + ' devolvido' : (item.grupo === 'fora' ? 'nada cobrado' : null)];
        } else if (item.grupo === 'prontos') {
            var movs = item.movimentacoes === null || item.movimentacoes === undefined ? null
                : item.movimentacoes + ' ' + plural(item.movimentacoes, 'movimentação', 'movimentações');
            detalhe = item.etapa ? [item.etapa] : [item.classe, item.polos, movs];
        } else if (item.grupo === 'atencao') {
            detalhe = [item.motivo, item.valor_devolvido ? reais(item.valor_devolvido) + ' devolvido' : null];
        } else {
            detalhe = [item.grupo === 'em_busca' ? (item.etapa || 'Consultando o tribunal') : 'Na fila'];
        }
        corpo.appendChild(no('p', 'colagem-linha__detalhe', detalhe.filter(Boolean).join(' · ')));
        li.appendChild(corpo);
        if (!comMotivo && item.grupo === 'prontos' && item.url) {
            var abrir = no('a', 'colagem-abrir', 'Abrir');
            abrir.href = item.url;
            abrir.setAttribute('data-link', '');
            abrir.setAttribute('aria-label', 'Abrir o processo ' + item.numero_formatado);
            li.appendChild(abrir);
        }
        return li;
    }

    function pintarListas(s) {
        var c = s.contagem;
        var fora = (s.itens || []).filter(function (i) { return i.grupo === 'atencao' || i.grupo === 'fora'; });
        var caixa = q('[data-colagem-nao-entraram]');
        if (caixa) caixa.hidden = fora.length === 0;
        texto('[data-colagem-nao-entraram-n]', String(fora.length));
        var listaFora = q('[data-colagem-nao-entraram-lista]');
        if (listaFora) listaFora.replaceChildren.apply(listaFora, fora.map(function (i) { return linhaProcesso(i, true); }));
        atual.copiaveis = fora.map(function (i) { return i.numero_formatado; });

        var filtros = q('[data-colagem-filtros]');
        if (filtros) {
            var contagens = { todos: c.acompanhados, em_busca: c.em_busca, prontos: c.prontos, atencao: c.atencao, na_fila: c.na_fila };
            var botoes = FILTROS.map(function (f) {
                var b = no('button', 'colagem-filtro');
                b.type = 'button';
                b.dataset.filtro = f[0];
                b.setAttribute('aria-pressed', atual.filtro === f[0] ? 'true' : 'false');
                b.appendChild(document.createTextNode(f[1] + ' '));
                b.appendChild(no('span', 'colagem-filtro__n', String(contagens[f[0]] || 0)));
                return b;
            });
            if (atual.tribunal) {
                var limpar = no('button', 'colagem-filtro colagem-filtro--tribunal', atual.tribunal + ' ×');
                limpar.type = 'button';
                limpar.dataset.limparTribunal = '1';
                limpar.setAttribute('aria-label', 'Mostrar todos os tribunais');
                botoes.push(limpar);
            }
            filtros.replaceChildren.apply(filtros, botoes);
        }

        var lista = q('[data-colagem-lista]');
        if (lista) {
            var visiveis = filtrar(s.itens, atual.filtro).filter(function (i) { return !atual.tribunal || i.tribunal === atual.tribunal; });
            var linhasLista = visiveis.map(function (i) { return linhaProcesso(i, false); });
            if (linhasLista.length === 0) linhasLista = [no('li', 'colagem-vazio', 'Nenhum processo neste filtro.')];
            lista.replaceChildren.apply(lista, linhasLista);
        }

        var info = q('[data-colagem-acervo-info]');
        if (info) {
            info.hidden = c.ja_no_acervo === 0;
            info.textContent = c.ja_no_acervo === 1
                ? '1 número já estava no acervo e entrou na gaveta, sem cobrança.'
                : c.ja_no_acervo + ' números já estavam no acervo e entraram na gaveta, sem cobrança.';
        }

        var eventos = q('[data-colagem-eventos]');
        if (eventos) {
            eventos.replaceChildren.apply(eventos, (s.eventos || []).map(function (ev) {
                var li = no('li', 'colagem-evento');
                var quando = no('time', 'colagem-evento__hora', horaDoEvento(ev.em));
                quando.setAttribute('datetime', ev.em);
                li.appendChild(quando);
                li.appendChild(no('span', null, ev.texto));
                return li;
            }));
        }
    }

    function pintar(s) {
        atual.s = s;
        pintarCabecalho(s);
        pintarMapa(s);
        pintarListas(s);
    }

    // ── Ciclo de vida ───────────────────────────────────────────────────────────────────────────

    function agendar() {
        if (!atual || atual.timer) return;
        atual.timer = setTimeout(consultar, INTERVALO_MS);
    }

    function consultar() {
        if (!atual) return;
        var meu = atual;
        meu.timer = null;
        fetch(meu.root.dataset.statusUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                // 404: a lista não é (mais) desta conta — parar. Outro erro (500 no deploy, 429):
                // tentar de novo no próximo tique, nunca desistir calado.
                if (r.status === 404) return null;
                if (!r.ok) throw new Error('status ' + r.status);
                return r.json();
            })
            .then(function (s) {
                if (atual !== meu) return;
                if (s === null) { parar(); return; }
                if (!s || !s.id) { agendar(); return; }
                pintar(s);
                if (s.estado === 'concluida') parar(); else agendar();
            })
            .catch(function () { if (atual === meu) agendar(); });
    }

    function parar() {
        if (!atual) return;
        if (atual.timer) clearTimeout(atual.timer);
        if (atual.relogio) clearInterval(atual.relogio);
        atual.timer = null;
        atual.relogio = null;
    }

    function destruir() {
        if (!atual) return;
        parar();
        atual.removedores.forEach(function (f) { f(); });
        atual.root.__colagemIniciada = false;
        atual = null;
    }

    function ligar(alvo, tipo, fn) {
        if (!alvo || !alvo.addEventListener) return;
        alvo.addEventListener(tipo, fn);
        atual.removedores.push(function () { alvo.removeEventListener(tipo, fn); });
    }

    function aoClicar(e) {
        var alvo = e.target && e.target.closest ? e.target : null;
        if (!alvo) return;
        var filtro = alvo.closest('[data-filtro]');
        if (filtro) { atual.filtro = filtro.dataset.filtro; pintarListas(atual.s); return; }
        if (alvo.closest('[data-limpar-tribunal]')) { atual.tribunal = null; pintarMapa(atual.s); pintarListas(atual.s); return; }
        var noTribunal = alvo.closest('.rede-node');
        if (noTribunal) {
            atual.tribunal = atual.tribunal === noTribunal.dataset.tribunal ? null : noTribunal.dataset.tribunal;
            pintarMapa(atual.s);
            pintarListas(atual.s);
            return;
        }
        if (alvo.closest('[data-rede-anterior]')) { atual.pagina--; pintarMapa(atual.s); return; }
        if (alvo.closest('[data-rede-proxima]')) { atual.pagina++; pintarMapa(atual.s); return; }
        if (alvo.closest('[data-colagem-copiar]')) copiar();
    }

    function copiar() {
        var aviso = q('[data-colagem-copiado]');
        var dizer = function (t) { if (aviso) aviso.textContent = t; };
        var textoCopia = (atual.copiaveis || []).join('\n');
        if (!navigator.clipboard || !navigator.clipboard.writeText) { dizer('Não foi possível copiar.'); return; }
        navigator.clipboard.writeText(textoCopia)
            .then(function () { dizer('Copiado.'); })
            .catch(function () { dizer('Não foi possível copiar.'); });
    }

    function iniciar() {
        var root = document.getElementById('colagem-root');
        if (!root) return;
        if (root.__colagemIniciada && atual && atual.root === root) return;
        if (atual) destruir();
        var bruto = document.getElementById('colagem-snapshot');
        var s;
        try { s = JSON.parse((bruto && bruto.textContent) || '{}'); } catch (e) { s = null; }
        if (!s || !s.id) return;

        root.__colagemIniciada = true;
        atual = { root: root, s: s, timer: null, relogio: null, filtro: 'todos', tribunal: null, pagina: 0, chegou: false, removedores: [], copiaveis: [] };
        ligar(root, 'click', aoClicar);
        var redesenhar = function () { desenharConexoes(); };
        ligar(window, 'resize', redesenhar);

        pintar(s);
        if (s.estado !== 'concluida') {
            agendar();
            atual.relogio = setInterval(atualizarTempo, 1000);
        }

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.colagem = destruir;
    }

    window.ColagemAcompanhamento = { formatarTempo: formatarTempo, restamTexto: restamTexto, filtrar: filtrar, paginaDeTribunais: paginaDeTribunais, horaDoEvento: horaDoEvento };
    window.iniciarColagem = iniciar;

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    else iniciar();
})();

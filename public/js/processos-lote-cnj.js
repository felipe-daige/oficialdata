/**
 * Drawer "Colar vários números" — /app/processos e /app/processos/acervo.
 *
 * Fluxo: colar a lista -> conferir (leitura pura, não cobra) -> confirmar (cobra, cria a gaveta e
 * ativa o monitoramento) -> acompanhar a busca número a número pelo mesmo `/app/processos/status`
 * que a tela já usa. Quem decide o que é válido, cobrável ou já monitorado é o SERVIDOR
 * (`LoteColadoCnj`); aqui o regex só alimenta a contagem ao vivo.
 *
 * Regras que este arquivo guarda:
 *  - Confirmar só existe depois de uma conferência e some a qualquer mudança no texto, no cliente ou
 *    na frequência: o valor mostrado é o da lista conferida, e o servidor recusa (409) se ele mudar.
 *  - Todo texto vindo do usuário ou do servidor entra por `textContent`, nunca por innerHTML.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
(function () {
    'use strict';

    var RE_CNJ = /\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4}/g;
    var TERMINAIS = ['concluido', 'indisponivel', 'nao_localizado', 'erro'];
    var INTERVALO_POLL_MS = 3000;
    var LIMITE_POLL_MS = 40 * 60 * 1000;
    var LOTE_STATUS = 200;

    var conferencia = null; // resposta da última conferência válida, ou null
    var ocupado = false;    // POST em voo (conferir/confirmar)
    var timerPoll = null;
    var pollGeracao = 0;

    function $(id) { return document.getElementById(id); }

    function distintos(texto) {
        var vistos = {}, lista = [];
        (String(texto || '').match(RE_CNJ) || []).forEach(function (m) {
            var d = m.replace(/\D/g, '');
            if (!vistos[d]) { vistos[d] = true; lista.push(d); }
        });
        return lista;
    }

    /** Só para a contagem ao vivo e para a colagem na busca; o servidor é quem decide. */
    function contar(texto) { return distintos(texto).length; }

    function dinheiro(valor) {
        var n = Number(valor) || 0;
        var partes = n.toFixed(2).split('.');
        return 'R$ ' + partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + partes[1];
    }

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return (meta && (meta.content || (meta.getAttribute && meta.getAttribute('content')))) || '';
    }

    function enviar(url, corpo) {
        return fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'application/json',
            },
            body: JSON.stringify(corpo),
        }).then(function (resp) {
            return resp.json().catch(function () { return {}; }).then(function (json) {
                return { status: resp.status, json: json || {} };
            });
        });
    }

    function painel(id, abrir) {
        if (typeof window.modalPainel === 'function') window.modalPainel(id, abrir);
    }

    function no(tag, texto, estilo) {
        var el = document.createElement(tag);
        if (texto != null) el.textContent = texto;
        if (estilo) Object.keys(estilo).forEach(function (k) { el.style[k] = estilo[k]; });
        return el;
    }

    function limpar(el) {
        if (!el) return;
        if (el.replaceChildren) el.replaceChildren(); else el.textContent = '';
    }

    function nomePadraoDaGaveta() {
        var partes = {};
        new Intl.DateTimeFormat('pt-BR', {
            timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
        }).formatToParts(new Date()).forEach(function (p) { partes[p.type] = p.value; });
        return 'Lista de ' + partes.day + '/' + partes.month + '/' + partes.year + ' ' + partes.hour + ':' + partes.minute;
    }

    function pararPoll() {
        pollGeracao++;
        if (timerPoll) clearTimeout(timerPoll);
        timerPoll = null;
    }

    function mostrarAviso(texto) {
        var aviso = $('lote-cnj-aviso');
        if (!aviso) return;
        aviso.textContent = texto || '';
        aviso.hidden = !texto;
    }

    function atualizarContagem() {
        var campo = $('lote-cnj-texto');
        var alvo = $('lote-cnj-contagem');
        if (!campo || !alvo) return;
        var n = contar(campo.value);
        alvo.textContent = n + (n === 1 ? ' número reconhecido' : ' números reconhecidos');
    }

    /** Qualquer mudança depois de conferir invalida o valor mostrado. */
    function invalidar(avisar) {
        var tinha = conferencia !== null;
        conferencia = null;
        var confirmar = $('lote-cnj-confirmar');
        if (confirmar) { confirmar.hidden = true; confirmar.disabled = true; }
        if (tinha) {
            limpar($('lote-cnj-resumo'));
            limpar($('lote-cnj-custo'));
            if (avisar !== false) mostrarAviso('A lista mudou. Confira de novo para ver o valor.');
        }
    }

    function bloco(titulo, itens, quantidade, comMotivo) {
        var caixa = no('div', null, { marginTop: '8px', border: '1px solid var(--ui-border)', borderRadius: '6px', padding: '10px 12px' });
        var detalhes = no('details');
        var sumario = no('summary', titulo + ': ' + quantidade, { cursor: 'pointer', fontWeight: '600', minHeight: '28px' });
        detalhes.appendChild(sumario);
        itens.forEach(function (item) {
            var linha = no('p', null, { margin: '4px 0 0', fontSize: '14px', overflowWrap: 'anywhere' });
            linha.appendChild(no('span', item.numero_formatado || item.numero, { fontFamily: 'monospace' }));
            var extra = [];
            if (item.tribunal) extra.push(item.tribunal);
            if (comMotivo && item.motivo) extra.push(item.motivo);
            if (extra.length) linha.appendChild(no('span', ' — ' + extra.join(' · '), { color: 'var(--ui-text-muted, #6b7280)' }));
            detalhes.appendChild(linha);
        });
        caixa.appendChild(detalhes);
        return caixa;
    }

    function desenharResumo(r) {
        var resumo = $('lote-cnj-resumo');
        limpar(resumo);
        if (!resumo) return;
        var por = function (...grupos) {
            return (r.itens || []).filter(function (i) { return grupos.indexOf(i.grupo) !== -1; });
        };
        var c = r.contagem || {};
        var prontos = por('buscar'), acervo = por('religar', 'monitorado'), fora = por('nao_atendido'), ruins = por('invalido');
        resumo.appendChild(bloco('Prontos para buscar', prontos, c.buscar != null ? c.buscar : prontos.length, false));
        resumo.appendChild(bloco('Já no seu acervo (sem cobrança)', acervo, c.no_acervo != null ? c.no_acervo : acervo.length, false));
        resumo.appendChild(bloco('Tribunal ainda não atendido', fora, c.nao_atendido != null ? c.nao_atendido : fora.length, true));
        resumo.appendChild(bloco('Número com erro de digitação', ruins, c.invalido != null ? c.invalido : ruins.length, true));
    }

    function desenharCusto(r) {
        var custo = $('lote-cnj-custo');
        limpar(custo);
        if (!custo) return;
        custo.appendChild(no('strong', dinheiro(r.custo_agora) + ' agora'));
        custo.appendChild(no('span', ' · estimativa de ' + dinheiro(r.custo_mensal_estimado) + '/mês'));
        if (r.saldo_suficiente === false) {
            var aviso = no('p', 'Saldo insuficiente para toda a lista. ', { margin: '6px 0 0', fontSize: '14px' });
            var link = no('a', 'Recarregar saldo', { textDecoration: 'underline', color: 'var(--ui-action)' });
            link.href = '/app/saldo';
            link.setAttribute('data-link', '');
            aviso.appendChild(link);
            custo.appendChild(aviso);
        }
    }

    function aplicarConferencia(r) {
        conferencia = r;
        desenharResumo(r);
        desenharCusto(r);
        var c = r.contagem || {};
        var acionaveis = (c.buscar || 0) + (c.no_acervo || 0);
        var confirmar = $('lote-cnj-confirmar');
        if (!confirmar) return;
        confirmar.textContent = (c.buscar || 0) > 0
            ? 'Buscar e monitorar ' + c.buscar + (c.buscar === 1 ? ' processo' : ' processos') + ' · ' + dinheiro(r.custo_agora)
            : 'Criar gaveta com ' + acionaveis + (acionaveis === 1 ? ' processo' : ' processos') + ' · ' + dinheiro(r.custo_agora);
        confirmar.hidden = false;
        confirmar.disabled = acionaveis === 0 || r.saldo_suficiente === false;
    }

    function periodoAtual() {
        var v = $('lote-cnj-periodo') ? $('lote-cnj-periodo').value : '';
        return v === '' || v == null ? null : Number(v);
    }

    function conferir() {
        if (ocupado) return Promise.resolve();
        var texto = $('lote-cnj-texto').value;
        if (contar(texto) === 0) {
            invalidar(false);
            mostrarAviso('Cole ao menos um número de processo.');
            return Promise.resolve();
        }
        ocupado = true;
        var botao = $('lote-cnj-conferir');
        botao.disabled = true;
        mostrarAviso('');
        return enviar('/app/processos/lote-cnj/conferir', { texto: texto, periodo: periodoAtual() })
            .then(function (res) {
                if (res.status >= 200 && res.status < 300 && res.json.ok) {
                    aplicarConferencia(res.json);
                } else {
                    invalidar(false);
                    mostrarAviso(res.json.erro || 'Não foi possível conferir a lista. Tente de novo.');
                }
            })
            .catch(function () { invalidar(false); mostrarAviso('Sem conexão. Tente de novo.'); })
            .then(function () { ocupado = false; botao.disabled = false; });
    }

    function travarFormulario(travar) {
        ['lote-cnj-texto', 'lote-cnj-gaveta', 'lote-cnj-cliente', 'lote-cnj-periodo', 'lote-cnj-conferir'].forEach(function (id) {
            if ($(id)) $(id).disabled = travar;
        });
    }

    function confirmar() {
        if (ocupado || !conferencia) return Promise.resolve();
        var botao = $('lote-cnj-confirmar');
        var rotulo = botao.textContent;
        var cliente = $('lote-cnj-cliente') ? $('lote-cnj-cliente').value : '';
        ocupado = true;
        botao.disabled = true;
        botao.textContent = 'Ativando…';
        mostrarAviso('');
        return enviar('/app/processos/lote-cnj', {
            texto: $('lote-cnj-texto').value,
            gaveta_nome: ($('lote-cnj-gaveta').value || '').trim() || nomePadraoDaGaveta(),
            cliente_id: cliente ? Number(cliente) : null,
            periodo: periodoAtual(),
            preco_confirmado: conferencia.custo_agora,
        }).then(function (res) {
            if (res.status === 409) {
                ocupado = false;
                invalidar(false);
                return conferir().then(function () { mostrarAviso('O preço mudou. Confira o valor atualizado.'); });
            }
            if (res.status >= 200 && res.status < 300 && res.json.ok) {
                ocupado = false;
                return depoisDeAtivar(res.json);
            }
            botao.textContent = rotulo;
            botao.disabled = false;
            mostrarAviso(res.json.erro || 'Não foi possível ativar a lista. Nada foi cobrado.');
        }).catch(function () {
            botao.textContent = rotulo;
            botao.disabled = false;
            mostrarAviso('Sem conexão. Confira se a lista foi criada antes de tentar de novo.');
        }).then(function () { ocupado = false; });
    }

    function depoisDeAtivar(r) {
        var botao = $('lote-cnj-confirmar');
        botao.hidden = true;
        travarFormulario(true);
        var resumo = [];
        if (typeof r.cobrado === 'number') resumo.push('Cobrado ' + dinheiro(r.cobrado) + '.');
        if (r.pausados_saldo) resumo.push(r.pausados_saldo + ' pausado(s) por falta de saldo.');
        var falhas = r.falhas || [];
        var progresso = $('lote-cnj-progresso');
        limpar(progresso);
        falhas.forEach(function (f) {
            var linha = no('p', null, { margin: '4px 0 0', fontSize: '14px' });
            linha.appendChild(no('span', f.numero, { fontFamily: 'monospace' }));
            linha.appendChild(no('span', ' — não ativado: ' + (f.erro || 'erro')));
            progresso.appendChild(linha);
        });
        if (resumo.length) mostrarAviso(resumo.join(' '));
        var abrirGaveta = $('lote-cnj-abrir-gaveta');
        if (abrirGaveta) abrirGaveta.dataset.url = r.gaveta_url || '';
        var ids = r.processo_ids || [];
        if (!ids.length) { terminar(); return; }
        iniciarPoll(ids, progresso);
    }

    function terminar() {
        var abrirGaveta = $('lote-cnj-abrir-gaveta');
        if (abrirGaveta) abrirGaveta.hidden = false;
        var botao = $('lote-cnj-conferir');
        if (botao) botao.disabled = true;
    }

    function textoDoEstado(p) {
        var g = p.progresso;
        if (!g) return p.pausado_motivo ? 'Pausado' : (p.coletado ? 'Concluído' : 'Na fila');
        if (g.estado === 'concluido') return 'Concluído';
        if (g.estado === 'indisponivel') return 'Tribunal indisponível';
        if (g.estado === 'nao_localizado') return 'Não localizado';
        if (g.estado === 'erro') return g.mensagem || 'Erro na busca';
        return (g.label || 'Buscando') + (typeof g.pct === 'number' ? ' · ' + Math.round(g.pct) + '%' : '');
    }

    function terminal(p) {
        if (p.pausado_motivo) return true;
        if (p.progresso) return TERMINAIS.indexOf(p.progresso.estado) !== -1;
        return !!(p.coletado || p.verificado_em);
    }

    function desenharProgresso(alvo, processos) {
        var linhas = {};
        limpar(alvo);
        processos.forEach(function (p) {
            var linha = no('p', null, { margin: '4px 0 0', fontSize: '14px', overflowWrap: 'anywhere' });
            linha.appendChild(no('span', p.numero_formatado || ('#' + p.id), { fontFamily: 'monospace' }));
            linha.appendChild(no('span', ' — ' + textoDoEstado(p)));
            alvo.appendChild(linha);
            linhas[p.id] = linha;
        });
    }

    function iniciarPoll(ids, alvo) {
        pararPoll();
        var geracao = pollGeracao;
        var inicio = Date.now();
        var ultimo = [];

        function lotes() {
            var grupos = [];
            for (var i = 0; i < ids.length; i += LOTE_STATUS) grupos.push(ids.slice(i, i + LOTE_STATUS));
            return grupos;
        }

        function rodar() {
            if (geracao !== pollGeracao) return;
            Promise.all(lotes().map(function (g) {
                return fetch('/app/processos/status?ids=' + g.join(','), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                }).then(function (r) { return r.json(); });
            })).then(function (respostas) {
                if (geracao !== pollGeracao) return;
                ultimo = [];
                respostas.forEach(function (j) { ultimo = ultimo.concat((j && j.processos) || []); });
                desenharProgresso(alvo, ultimo);
                var acabou = ultimo.length > 0 && ultimo.every(terminal);
                if (acabou || Date.now() - inicio >= LIMITE_POLL_MS) { terminar(); return; }
                timerPoll = setTimeout(rodar, INTERVALO_POLL_MS);
            }).catch(function () {
                if (geracao !== pollGeracao) return;
                if (Date.now() - inicio >= LIMITE_POLL_MS) { terminar(); return; }
                timerPoll = setTimeout(rodar, INTERVALO_POLL_MS);
            });
        }
        rodar();
    }

    function abrir(texto) {
        iniciar();
        pararPoll();
        conferencia = null;
        ocupado = false;
        travarFormulario(false);
        var campo = $('lote-cnj-texto');
        if (!campo) return;
        campo.value = texto == null ? '' : String(texto);
        $('lote-cnj-gaveta').value = nomePadraoDaGaveta();
        limpar($('lote-cnj-resumo'));
        limpar($('lote-cnj-custo'));
        limpar($('lote-cnj-progresso'));
        mostrarAviso('');
        var confirmar = $('lote-cnj-confirmar');
        if (confirmar) { confirmar.hidden = true; confirmar.disabled = true; }
        var abrirGaveta = $('lote-cnj-abrir-gaveta');
        if (abrirGaveta) abrirGaveta.hidden = true;
        atualizarContagem();
        painel('modal-lote-cnj', true);
        if (campo.focus) campo.focus();
    }

    function iniciar() {
        var modal = $('modal-lote-cnj');
        if (!modal || modal.__loteCnjBound) return;
        modal.__loteCnjBound = true;

        var texto = $('lote-cnj-texto');
        var removedores = [];
        function ligar(el, tipo, fn) {
            if (!el) return;
            el.addEventListener(tipo, fn);
            removedores.push(function () { if (el.removeEventListener) el.removeEventListener(tipo, fn); });
        }

        ligar(texto, 'input', function () { atualizarContagem(); invalidar(); });
        ligar($('lote-cnj-cliente'), 'change', function () { invalidar(); });
        ligar($('lote-cnj-periodo'), 'change', function () { invalidar(); });
        ligar($('lote-cnj-conferir'), 'click', conferir);
        ligar($('lote-cnj-confirmar'), 'click', confirmar);
        ligar($('lote-cnj-abrir-gaveta'), 'click', function () {
            var url = ($('lote-cnj-abrir-gaveta').dataset || {}).url;
            if (!url) return;
            painel('modal-lote-cnj', false);
            try { var u = new URL(url, window.location.origin); url = u.pathname + u.search; } catch (e) { /* mantém a url */ }
            if (typeof window.navigateTo === 'function') window.navigateTo(url); else window.location.href = url;
        });
        ligar($('btn-lote-cnj'), 'click', function () { abrir(''); });
        // Atalho dentro do modal "Buscar processos": fecha a busca e abre o drawer vazio.
        ligar($('link-lote-cnj'), 'click', function () { painel('modal-buscar-processos', false); abrir(''); });

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.loteCnj = function () {
            pararPoll();
            removedores.forEach(function (f) { f(); });
            modal.__loteCnjBound = false;
        };
    }

    window.LoteCnj = { abrir: abrir, contar: contar };
    window.iniciarLoteCnj = iniciar;

    // O SPA troca só o #app: o poll de uma tela que saiu não pode seguir batendo no servidor.
    if (!window.__loteCnjNav) {
        window.__loteCnjNav = true;
        document.addEventListener('spa:navegou', function () { pararPoll(); iniciar(); });
    }
    iniciar();
})();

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
 *  - Fechar o drawer não interrompe nada: com o Confirmar em voo ou o progresso em acompanhamento,
 *    reabrir mostra o andamento como estava. Só o botão "Conferir lista" (que vira "Colar outra
 *    lista" depois de ativar) recomeça; navegar para outra tela também, porque o drawer é outro.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
(function () {
    'use strict';

    var RE_CNJ = /\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4}/g;
    var TERMINAIS = ['concluido', 'indisponivel', 'nao_localizado', 'erro'];
    var SEM_CONFIRMACAO = 'Não foi possível confirmar a resposta. Confira o acervo antes de tentar de novo: parte da lista pode ter sido criada.';
    var INTERVALO_POLL_MS = 3000;
    var LIMITE_POLL_MS = 40 * 60 * 1000;
    var LOTE_STATUS = 200;

    var conferencia = null; // última conferência válida (com o texto/cliente/frequência que a geraram), ou null
    var ocupado = false;    // POST em voo (conferir/confirmar)
    var geracao = 0;        // sobe a cada invalidação: resposta de outra geração é descartada
    var finalizado = false; // lista ativada: formulário fica travado até reabrir
    var falhasAtuais = [];  // `falhas` do último confirmar
    var timerPoll = null;
    var pollGeracao = 0;
    var acompanhando = false; // poll do progresso ativo (segue com o drawer fechado)
    var telaGeracao = 0;      // sobe a cada navegação do SPA: resposta da tela anterior é descartada
    var ROTULO_CONFERIR = 'Conferir lista';
    var ROTULO_RECOMECAR = 'Colar outra lista';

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

    /**
     * Mensagem que o servidor mandou: a do serviço (`erro`) ou, no 422 de validação do Laravel, a
     * primeira de `errors` (`errors.texto[0]`, `errors.gaveta_nome[0]`). Sem nenhuma, o `padrao`.
     */
    function mensagemDoServidor(json, padrao) {
        if (json && json.erro) return String(json.erro);
        var erros = json && json.errors;
        if (erros && typeof erros === 'object') {
            for (var campo in erros) {
                if (!Object.prototype.hasOwnProperty.call(erros, campo)) continue;
                var lista = erros[campo];
                var primeira = Array.isArray(lista) ? lista[0] : lista;
                if (primeira) return String(primeira);
            }
        }
        return padrao;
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
        acompanhando = false;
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
        geracao++;
        var confirmar = $('lote-cnj-confirmar');
        if (confirmar) { confirmar.hidden = true; confirmar.disabled = true; }
        if (tinha) {
            limpar($('lote-cnj-resumo'));
            limpar($('lote-cnj-custo'));
            if (avisar !== false) mostrarAviso('A lista mudou. Confira de novo para ver o valor.');
        }
    }

    function bloco(titulo, itens, quantidade, comMotivo, semCobrancaSePossivel) {
        // "(sem cobrança)" só é verdade quando NENHUM item do bloco paga: o `religar` sem histórico é cobrado.
        if (semCobrancaSePossivel && itens.some(function (i) { return Number(i.preco) > 0; })) {
            titulo = titulo.replace(' (sem cobrança)', '');
        }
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
            if (Number(item.preco) > 0) extra.push(dinheiro(item.preco));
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
        resumo.appendChild(bloco('Já no seu acervo (sem cobrança)', acervo, c.no_acervo != null ? c.no_acervo : acervo.length, false, true));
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
            // O servidor diz POR QUE não cabe: o caixa da conta (`saldo`) ou o teto do membro
            // (`cota`). Recarregar só resolve o primeiro, e só o dono recarrega
            // (`data-pode-recarregar`, a mesma regra da sidebar).
            var porSaldo = r.saldo_motivo !== 'cota';
            var texto = r.saldo_mensagem || (porSaldo ? 'O saldo da conta não cobre este total.' : 'Seu limite de gasto nesta conta não cobre este total.');
            var aviso = no('p', texto, { margin: '6px 0 0', fontSize: '14px' });
            if (porSaldo && (custo.dataset || {}).podeRecarregar === '1') {
                aviso.appendChild(no('span', ' '));
                var link = no('a', 'Recarregar saldo', { textDecoration: 'underline', color: 'var(--ui-action)' });
                link.href = '/app/saldo';
                link.setAttribute('data-link', '');
                aviso.appendChild(link);
            }
            custo.appendChild(aviso);
        }
    }

    function aplicarConferencia(r, pedido) {
        conferencia = Object.assign({}, r, { pedido: pedido });
        desenharResumo(r);
        desenharCusto(r);
        var c = r.contagem || {};
        var acionaveis = (c.buscar || 0) + (c.no_acervo || 0);
        var confirmar = $('lote-cnj-confirmar');
        if (!confirmar) return;
        var ligados = (r.itens || []).filter(function (i) { return i.grupo === 'buscar' || i.grupo === 'religar'; }).length;
        confirmar.textContent = ligados > 0
            ? 'Buscar e monitorar ' + ligados + (ligados === 1 ? ' processo' : ' processos') + ' · ' + dinheiro(r.custo_agora)
            : 'Criar gaveta com ' + acionaveis + (acionaveis === 1 ? ' processo' : ' processos') + ' · ' + dinheiro(r.custo_agora);
        confirmar.hidden = false;
        confirmar.disabled = acionaveis === 0 || r.saldo_suficiente === false;
        var resumoEl = $('lote-cnj-resumo');
        if (resumoEl && resumoEl.scrollIntoView) resumoEl.scrollIntoView({ block: 'nearest' });
    }

    function periodoAtual() {
        var v = $('lote-cnj-periodo') ? $('lote-cnj-periodo').value : '';
        return v === '' || v == null ? null : Number(v);
    }

    function travarFormulario(travar) {
        ['lote-cnj-texto', 'lote-cnj-gaveta', 'lote-cnj-cliente', 'lote-cnj-periodo', 'lote-cnj-conferir'].forEach(function (id) {
            if ($(id)) $(id).disabled = travar;
        });
    }

    function conferir() {
        // Depois de ativar, o mesmo botão ("Colar outra lista") recomeça com o drawer limpo.
        if (finalizado && !ocupado) { reiniciar(''); return Promise.resolve(); }
        if (ocupado || finalizado) return Promise.resolve();
        var texto = $('lote-cnj-texto').value;
        // Só o vazio é barrado aqui: lixo vai ao servidor, que mostra os números com erro de digitação.
        if (texto.trim() === '') {
            invalidar(false);
            mostrarAviso('Cole ao menos um número de processo.');
            return Promise.resolve();
        }
        var pedido = {
            texto: texto,
            cliente_id: $('lote-cnj-cliente').value ? Number($('lote-cnj-cliente').value) : null,
            periodo: periodoAtual(),
        };
        var minha = ++geracao;
        ocupado = true;
        travarFormulario(true);
        mostrarAviso('');
        return enviar('/app/processos/lote-cnj/conferir', { texto: pedido.texto, periodo: pedido.periodo })
            .then(function (res) {
                if (minha !== geracao) return; // a lista mudou enquanto o servidor conferia
                if (res.status >= 200 && res.status < 300 && res.json.ok) {
                    aplicarConferencia(res.json, pedido);
                } else {
                    invalidar(false);
                    mostrarAviso(mensagemDoServidor(res.json, 'Não foi possível conferir a lista. Tente de novo.'));
                }
            })
            .catch(function () { if (minha === geracao) { invalidar(false); mostrarAviso('Sem conexão. Tente de novo.'); } })
            .then(function () { ocupado = false; if (!finalizado) travarFormulario(false); });
    }

    function confirmar() {
        if (ocupado || !conferencia) return Promise.resolve();
        var botao = $('lote-cnj-confirmar');
        var rotulo = botao.textContent;
        var c = conferencia; // o que o usuário viu: texto, cliente, frequência e preço
        var minhaTela = telaGeracao;
        ocupado = true;
        travarFormulario(true);
        botao.disabled = true;
        botao.textContent = 'Ativando…';
        mostrarAviso('');
        function reabrir() { botao.textContent = rotulo; botao.disabled = false; }
        return enviar('/app/processos/lote-cnj', {
            texto: c.pedido.texto,
            gaveta_nome: ($('lote-cnj-gaveta').value || '').trim() || nomePadraoDaGaveta(),
            cliente_id: c.pedido.cliente_id,
            periodo: c.pedido.periodo,
            preco_confirmado: c.custo_agora,
        }).then(function (res) {
            // Navegou no meio: o drawer desta resposta não existe mais.
            if (minhaTela !== telaGeracao) return;
            if (res.status === 409) {
                ocupado = false;
                invalidar(false);
                return conferir().then(function () {
                    // Se a reconferência falhou, o erro dela já está na tela: não o sobrescreve.
                    if (conferencia) mostrarAviso('O preço mudou. Confira o valor atualizado.');
                });
            }
            if (res.status >= 200 && res.status < 300 && res.json.ok) {
                ocupado = false;
                return depoisDeAtivar(res.json);
            }
            reabrir();
            mostrarAviso(res.status === 422
                ? mensagemDoServidor(res.json, 'Não foi possível ativar a lista.') + ' Nada foi cobrado.'
                : SEM_CONFIRMACAO);
        }).catch(function () {
            if (minhaTela !== telaGeracao) return;
            reabrir();
            mostrarAviso(SEM_CONFIRMACAO);
        }).then(function () {
            if (minhaTela !== telaGeracao) return;
            ocupado = false;
            if (!finalizado) travarFormulario(false);
        });
    }

    function digitos(n) { return String(n || '').replace(/\D/g, ''); }

    function falhaDe(p) {
        var d = digitos(p.numero_formatado || p.numero_cnj);
        for (var i = 0; i < falhasAtuais.length; i++) if (digitos(falhasAtuais[i].numero) === d && d) return falhasAtuais[i];
        return null;
    }

    function depoisDeAtivar(r) {
        finalizado = true;
        var botao = $('lote-cnj-confirmar');
        botao.hidden = true;
        travarFormulario(true);
        recomecarDisponivel();
        var resumo = [];
        if (typeof r.cobrado === 'number') resumo.push('Cobrado ' + dinheiro(r.cobrado) + '.');
        if (r.pausados_saldo) resumo.push(r.pausados_saldo + ' pausado(s) por falta de saldo.');
        falhasAtuais = r.falhas || [];
        var progresso = $('lote-cnj-progresso');
        desenharProgresso(progresso, []);
        if (progresso && progresso.scrollIntoView) progresso.scrollIntoView({ block: 'nearest' });
        if (resumo.length) mostrarAviso(resumo.join(' '));
        var abrirGaveta = $('lote-cnj-abrir-gaveta');
        if (abrirGaveta) abrirGaveta.dataset.url = r.gaveta_url || '';
        var ids = r.processo_ids || [];
        if (!ids.length) { terminar(); return; }
        iniciarPoll(ids, progresso);
    }

    function terminar() {
        acompanhando = false;
        var abrirGaveta = $('lote-cnj-abrir-gaveta');
        if (abrirGaveta) abrirGaveta.hidden = false;
        recomecarDisponivel();
    }

    /** Lista ativada: o botão de conferir passa a recomeçar (e é o único que recomeça). */
    function recomecarDisponivel() {
        var botao = $('lote-cnj-conferir');
        if (!botao) return;
        botao.textContent = ROTULO_RECOMECAR;
        botao.disabled = false;
    }

    function textoDoEstado(p) {
        var f = falhaDe(p);
        if (f) return 'não ativado: ' + (f.erro || 'erro');
        var g = p.progresso;
        if (!g) return p.pausado_motivo ? 'Pausado' : (p.coletado ? 'Concluído' : 'Na fila');
        if (g.estado === 'concluido') return 'Concluído';
        if (g.estado === 'indisponivel') return 'Tribunal indisponível';
        if (g.estado === 'nao_localizado') return 'Não localizado';
        if (g.estado === 'erro') return g.mensagem || 'Erro na busca';
        // O ProgressoVarredura emite `etapa_label` (e não `label`).
        return (g.etapa_label || g.label || 'Buscando') + (typeof g.pct === 'number' ? ' · ' + Math.round(g.pct) + '%' : '');
    }

    function terminal(p) {
        if (falhaDe(p) || p.pausado_motivo) return true;
        if (p.progresso) return TERMINAIS.indexOf(p.progresso.estado) !== -1;
        return !!(p.coletado || p.verificado_em);
    }

    function linhaProgresso(alvo, numero, estado) {
        var linha = no('p', null, { margin: '4px 0 0', fontSize: '14px', overflowWrap: 'anywhere' });
        linha.appendChild(no('span', numero, { fontFamily: 'monospace' }));
        linha.appendChild(no('span', ' — ' + estado));
        alvo.appendChild(linha);
    }

    /** Linhas do poll + as `falhas` que não têm processo para consultar (o redesenho não as apaga). */
    function desenharProgresso(alvo, processos) {
        limpar(alvo);
        var vistos = {};
        processos.forEach(function (p) {
            vistos[digitos(p.numero_formatado || p.numero_cnj)] = true;
            linhaProgresso(alvo, p.numero_formatado || ('#' + p.id), textoDoEstado(p));
        });
        falhasAtuais.forEach(function (f) {
            if (!vistos[digitos(f.numero)]) linhaProgresso(alvo, f.numero, 'não ativado: ' + (f.erro || 'erro'));
        });
    }

    function iniciarPoll(ids, alvo) {
        pararPoll();
        acompanhando = true;
        var minha = pollGeracao;
        var inicio = Date.now();
        var primeiro = true;

        function lotes() {
            var grupos = [];
            for (var i = 0; i < ids.length; i += LOTE_STATUS) grupos.push(ids.slice(i, i + LOTE_STATUS));
            return grupos;
        }

        function rodar() {
            if (minha !== pollGeracao) return;
            Promise.all(lotes().map(function (g) {
                return fetch('/app/processos/status?ids=' + g.join(','), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                }).then(function (r) { return r.json(); });
            })).then(function (respostas) {
                if (minha !== pollGeracao) return;
                var ultimo = [];
                respostas.forEach(function (j) { ultimo = ultimo.concat((j && j.processos) || []); });
                desenharProgresso(alvo, ultimo);
                // Só na 1ª resposta: as linhas nascem abaixo dos blocos do resumo, fora da dobra do drawer.
                if (primeiro && alvo && alvo.scrollIntoView) alvo.scrollIntoView({ block: 'nearest' });
                primeiro = false;
                var acabou = ultimo.length > 0 && ultimo.every(terminal);
                if (acabou || Date.now() - inicio >= LIMITE_POLL_MS) { terminar(); return; }
                timerPoll = setTimeout(rodar, INTERVALO_POLL_MS);
            }).catch(function () {
                if (minha !== pollGeracao) return;
                if (Date.now() - inicio >= LIMITE_POLL_MS) { terminar(); return; }
                timerPoll = setTimeout(rodar, INTERVALO_POLL_MS);
            });
        }
        rodar();
    }

    function aberto() {
        var modal = $('modal-lote-cnj');
        return !!modal && !(modal.classList && modal.classList.contains('hidden'));
    }

    /** Fechar só esconde: o Confirmar em voo e o acompanhamento do progresso seguem. */
    function fechar() {
        painel('modal-lote-cnj', false);
    }

    function abrir(texto) {
        iniciar();
        var semTexto = texto == null || String(texto) === '';
        // Lote em andamento, ou ativado e reaberto pelo botão: mostra como estava, sem apagar a
        // lista. Uma colagem nova DEPOIS do fim abre uma lista nova.
        if (ocupado || acompanhando || (finalizado && semTexto)) {
            painel('modal-lote-cnj', true);
            return;
        }
        reiniciar(texto);
        painel('modal-lote-cnj', true);
        var campo = $('lote-cnj-texto');
        if (campo && campo.focus) campo.focus();
    }

    /** Drawer limpo, pronto para colar: o único caminho que descarta conferência, progresso e gaveta. */
    function reiniciar(texto) {
        pararPoll();
        conferencia = null;
        geracao++;
        ocupado = false;
        finalizado = false;
        falhasAtuais = [];
        travarFormulario(false);
        var conferirBtn = $('lote-cnj-conferir');
        if (conferirBtn) conferirBtn.textContent = ROTULO_CONFERIR;
        var campo = $('lote-cnj-texto');
        if (!campo) return;
        campo.value = texto == null ? '' : String(texto);
        $('lote-cnj-gaveta').value = nomePadraoDaGaveta();
        limpar($('lote-cnj-resumo'));
        limpar($('lote-cnj-custo'));
        limpar($('lote-cnj-progresso'));
        mostrarAviso('');
        var confirmarBtn = $('lote-cnj-confirmar');
        if (confirmarBtn) { confirmarBtn.hidden = true; confirmarBtn.disabled = true; }
        var abrirGaveta = $('lote-cnj-abrir-gaveta');
        if (abrirGaveta) abrirGaveta.hidden = true;
        atualizarContagem();
    }

    function iniciar() {
        var modal = $('modal-lote-cnj');
        if (!modal || modal.__loteCnjBound) return;
        modal.__loteCnjBound = true;

        var removedores = [];
        function ligar(el, tipo, fn) {
            if (!el) return;
            el.addEventListener(tipo, fn);
            removedores.push(function () { if (el.removeEventListener) el.removeEventListener(tipo, fn); });
        }

        ligar($('lote-cnj-texto'), 'input', function () { atualizarContagem(); invalidar(); });
        ligar($('lote-cnj-cliente'), 'change', function () { invalidar(); });
        ligar($('lote-cnj-periodo'), 'change', function () { invalidar(); });
        ligar($('lote-cnj-conferir'), 'click', conferir);
        ligar($('lote-cnj-confirmar'), 'click', confirmar);
        ligar($('btn-fechar-lote-cnj'), 'click', fechar);
        ligar($('lote-cnj-abrir-gaveta'), 'click', function () {
            var url = ($('lote-cnj-abrir-gaveta').dataset || {}).url;
            if (!url) return;
            painel('modal-lote-cnj', false);
            try { var u = new URL(url, window.location.origin); url = u.pathname + u.search; } catch (e) { /* mantém a url */ }
            if (typeof window.navigateTo === 'function') window.navigateTo(url); else window.location.href = url;
        });

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.loteCnj = function () {
            pararPoll();
            removedores.forEach(function (f) { f(); });
            modal.__loteCnjBound = false;
        };
    }

    window.LoteCnj = { abrir: abrir, contar: contar };
    window.iniciarLoteCnj = iniciar;

    // Abertura por DELEGAÇÃO no document, registrada uma vez só: o <script> mora no cabeçalho e
    // carrega ANTES do markup do drawer (que vem de `_modais`), então ligar o botão direto no
    // elemento falhava na primeira carga (F5 / URL direta) e só funcionava depois de navegar pelo SPA.
    // Esc idem: o modal é `:esc-externo`, o componente não o fecha.
    if (!window.__loteCnjDelegado) {
        window.__loteCnjDelegado = true;
        document.addEventListener('click', function (e) {
            var alvo = e && e.target && e.target.closest ? e.target.closest('#btn-lote-cnj, #link-lote-cnj') : null;
            if (!alvo) return;
            if (alvo.id === 'link-lote-cnj') painel('modal-buscar-processos', false);
            abrir('');
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && aberto()) fechar();
        });
        // O SPA troca só o #app: o poll de uma tela que saiu não pode seguir batendo no servidor, e o
        // drawer da tela nova nasce vazio — o estado deste arquivo volta ao começo junto com ele.
        document.addEventListener('spa:navegou', function () {
            pararPoll();
            telaGeracao++;
            geracao++;
            conferencia = null;
            ocupado = false;
            finalizado = false;
            falhasAtuais = [];
            iniciar();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    else iniciar();
})();

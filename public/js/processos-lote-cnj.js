/**
 * Drawer "Colar vários números" — /app/processos, /app/processos/acervo e a tela da colagem.
 *
 * Fluxo: colar a lista -> conferir SOZINHO (leitura pura, não cobra) -> confirmar (cobra, cria a
 * gaveta e ativa o monitoramento) -> o drawer fecha, volta vazio e NAVEGA para a tela própria da
 * colagem (`acompanhamento_url`, /app/processos/listas/{id}; sem ela, a gaveta).
 *
 * Desde 24/10/2026 (spec colar-varios-cnj-conferencia.md):
 *  - colar confere na hora; digitar confere depois de uma pausa, sem trocar a face no meio;
 *  - o campo tem duas faces: o TEXTO e a LISTA conferida, com uma etiqueta por número;
 *  - número com erro se corrige ou se tira na própria linha (sem palpite de número "certo");
 *  - gaveta/cliente/frequência ficam recolhidos; a gaveta é uma busca entre as existentes;
 *  - saldo curto diz quanto falta; a lista fica guardada no navegador (rascunho).
 *
 * Regras que este arquivo guarda:
 *  - Quem decide o que é válido, cobrável ou já monitorado é o SERVIDOR (`LoteColadoCnj`). O
 *    fatiamento daqui repete o de `NumeroCnj::extrairTodos` só para casar cada pedaço do texto com
 *    o item que o servidor devolveu.
 *  - Confirmar só fica habilitado com uma conferência do texto ATUAL; qualquer mudança no texto ou
 *    na frequência descarta a conferência (o valor mostrado é o da lista conferida, e o servidor
 *    recusa com 409 se ele mudar).
 *  - Todo texto vindo do usuário ou do servidor entra por `textContent`, nunca por innerHTML.
 *  - Fechar o drawer com o Confirmar em voo não interrompe nada: a resposta ainda leva à tela da
 *    colagem. Navegar para outra tela antes da resposta descarta a navegação (o drawer é outro).
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md, colar-varios-cnj-conferencia.md
 * e colar-varios-cnj-acompanhamento.md
 */
(function () {
    'use strict';

    var RE_CNJ = /\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4}/g;
    var SEM_CONFIRMACAO = 'Não foi possível confirmar a resposta. Confira o acervo antes de tentar de novo: parte da lista pode ter sido criada.';
    var PAUSA_DIGITACAO = 1000;  // ms sem tecla para conferir o que foi digitado
    var RASCUNHO_VALIDADE = 7 * 24 * 3600 * 1000;
    var ROTULO_CTA = 'Buscar e monitorar';

    // Cor de cada grupo: barra/bolinha (sólida) e etiqueta (tinta). Tokens, para claro e escuro.
    var CORES = {
        ok: { solida: 'var(--ui-tint-green-text)', bg: 'var(--ui-tint-green-bg)', borda: 'var(--ui-tint-green-border)', texto: 'var(--ui-tint-green-text)' },
        az: { solida: 'var(--ui-tint-action-text)', bg: 'var(--ui-tint-action-bg)', borda: 'var(--ui-tint-action-border)', texto: 'var(--ui-tint-action-text)' },
        am: { solida: 'var(--ui-tint-amber-text)', bg: 'var(--ui-tint-amber-bg)', borda: 'var(--ui-tint-amber-border)', texto: 'var(--ui-tint-amber-text)' },
        vm: { solida: 'var(--ui-tint-red-text)', bg: 'var(--ui-tint-red-bg)', borda: 'var(--ui-tint-red-border)', texto: 'var(--ui-tint-red-text)' },
        cz: { solida: 'var(--ui-border-strong)', bg: 'var(--ui-surface-muted)', borda: 'var(--ui-border)', texto: 'var(--ui-text-muted)' },
    };
    // Filtros da lista, na ordem dos chips. `grupos` = grupos do servidor; `repetido` é daqui.
    var FILTROS = [
        { chave: 'entram', rotulo: 'Entram', cor: 'ok', grupos: ['buscar'] },
        { chave: 'acervo', rotulo: 'Já no acervo', cor: 'az', grupos: ['religar', 'monitorado'] },
        { chave: 'fora', rotulo: 'Fora da cobertura', cor: 'am', grupos: ['nao_atendido'] },
        { chave: 'erro', rotulo: 'Com erro', cor: 'vm', grupos: ['invalido'] },
        { chave: 'repetido', rotulo: 'Repetidos', cor: 'cz', grupos: ['repetido'] },
    ];

    var conferencia = null; // última conferência válida: { r, pedido, linhas }, ou null
    var ocupado = false;    // Confirmar em voo
    var geracao = 0;        // sobe a cada invalidação: resposta de outra geração é descartada
    var telaGeracao = 0;    // sobe a cada navegação do SPA: resposta da tela anterior é descartada
    var timerConferir = null;
    var timerRascunho = null;
    var face = 'texto';     // 'texto' | 'lista'
    var filtro = null;      // chave de FILTROS ou null (todos)
    var corrigindo = null;  // pedaço com erro sendo corrigido na linha
    var opcaoAtiva = -1;    // opção destacada na busca de gavetas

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

    /**
     * Os pedaços do texto na ordem colada, como `NumeroCnj::extrairTodos` os fatia: separa por
     * espaço, quebra de linha, vírgula e ponto e vírgula, e tira a pontuação das bordas.
     */
    function fatiar(texto) {
        var pedacos = [];
        String(texto || '').replace(/[ \t]/g, ' ').split(/[\s,;]+/).forEach(function (bruto) {
            var p = bruto.replace(/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu, '');
            if (p) pedacos.push({ pedaco: p, digitos: p.replace(/\D/g, '') });
        });
        return pedacos;
    }

    /**
     * Casa os pedaços com os itens do servidor. Válido casa pelos 20 dígitos; inválido, pelo pedaço
     * como foi colado (é assim que o servidor o devolve). Pedaço que o servidor ignorou (CPF, CNPJ,
     * telefone) não vira linha; item que nenhum pedaço casou entra no fim — nada some em silêncio.
     */
    function montarLinhas(texto, itens) {
        var porNumero = {}, usados = {}, primeira = {}, linhas = [];
        (itens || []).forEach(function (item, i) {
            var chave = (item.grupo === 'invalido' ? 'i:' : 'v:') + item.numero;
            if (!(chave in porNumero)) porNumero[chave] = i;
        });
        fatiar(texto).forEach(function (p) {
            var chave = null;
            if (p.digitos.length === 20 && ('v:' + p.digitos) in porNumero) chave = 'v:' + p.digitos;
            else if (('i:' + p.pedaco) in porNumero) chave = 'i:' + p.pedaco;
            if (chave === null) return;
            var pos = linhas.length + 1;
            if (chave in primeira) {
                linhas.push({ pos: pos, pedaco: p.pedaco, item: itens[porNumero[chave]], repetidoDe: primeira[chave] });
                return;
            }
            primeira[chave] = pos;
            usados[porNumero[chave]] = true;
            linhas.push({ pos: pos, pedaco: p.pedaco, item: itens[porNumero[chave]], repetidoDe: null });
        });
        (itens || []).forEach(function (item, i) {
            if (!usados[i]) linhas.push({ pos: linhas.length + 1, pedaco: item.numero_formatado || item.numero, item: item, repetidoDe: null });
        });
        return linhas;
    }

    function grupoDaLinha(l) { return l.repetidoDe ? 'repetido' : l.item.grupo; }

    function dinheiro(valor) {
        var n = Number(valor) || 0;
        var partes = n.toFixed(2).split('.');
        return 'R$ ' + partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.') + ',' + partes[1];
    }

    function plural(n, um, varios) { return n + ' ' + (n === 1 ? um : varios); }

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

    function no(tag, texto, estilo, classe) {
        var el = document.createElement(tag);
        if (texto != null) el.textContent = texto;
        if (estilo) Object.keys(estilo).forEach(function (k) { el.style[k] = estilo[k]; });
        if (classe) el.className = classe;
        return el;
    }

    function botao(texto, classe, aoClicar) {
        var b = no('button', texto, null, classe);
        b.type = 'button';
        if (aoClicar) b.addEventListener('click', aoClicar);
        return b;
    }

    function limpar(el) {
        if (!el) return;
        if (el.replaceChildren) el.replaceChildren(); else el.textContent = '';
    }

    function agendar(fn, ms) { return setTimeout(fn, ms); }
    function desagendar(t) { if (t) clearTimeout(t); return null; }

    function nomePadraoDaGaveta() {
        var partes = {};
        new Intl.DateTimeFormat('pt-BR', {
            timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit', year: 'numeric',
            hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
        }).formatToParts(new Date()).forEach(function (p) { partes[p.type] = p.value; });
        return 'Lista de ' + partes.day + '/' + partes.month + '/' + partes.year + ' ' + partes.hour + ':' + partes.minute;
    }

    function mostrarAviso(texto) {
        var aviso = $('lote-cnj-aviso');
        if (!aviso) return;
        aviso.textContent = texto || '';
        aviso.hidden = !texto;
    }

    function status(texto) {
        var alvo = $('lote-cnj-contagem');
        if (alvo) alvo.textContent = texto;
    }

    function atualizarContagem() {
        var campo = $('lote-cnj-texto');
        if (!campo) return;
        var n = contar(campo.value);
        status(n + (n === 1 ? ' número reconhecido' : ' números reconhecidos'));
    }

    // ── Botão principal ─────────────────────────────────────────────────────────────────────────

    function ctaPadrao() {
        var cta = $('lote-cnj-confirmar');
        if (!cta) return;
        limpar(cta);
        cta.textContent = ROTULO_CTA;
        cta.hidden = false;
        cta.disabled = true;
        if ($('lote-cnj-prazo')) $('lote-cnj-prazo').hidden = true;
    }

    function rotularCta(r) {
        var cta = $('lote-cnj-confirmar');
        if (!cta) return;
        var c = r.contagem || {};
        var acionaveis = (c.buscar || 0) + (c.no_acervo || 0);
        var ligados = (r.itens || []).filter(function (i) { return i.grupo === 'buscar' || i.grupo === 'religar'; }).length;
        var lidos = (r.itens || []).filter(leAgora).length;
        limpar(cta);
        // "Buscar" só quando algum número é lido agora; religado com histórico só volta a ser monitorado.
        cta.appendChild(no('span', lidos > 0
            ? ROTULO_CTA + ' ' + plural(ligados, 'processo', 'processos')
            : ligados > 0 ? 'Voltar a monitorar ' + plural(ligados, 'processo', 'processos')
                : 'Criar gaveta com ' + plural(acionaveis, 'processo', 'processos')));
        cta.appendChild(no('span', dinheiro(r.custo_agora), null, 'lc-cta-valor'));
        cta.hidden = false;
        cta.disabled = acionaveis === 0 || r.saldo_suficiente === false;
        if ($('lote-cnj-prazo')) $('lote-cnj-prazo').hidden = lidos === 0;
    }

    /** Lido na confirmação (o servidor diz em `le_agora`; sem o campo, novo sim e religado não). */
    function leAgora(i) {
        if (i.le_agora != null) return !!i.le_agora;
        return i.grupo === 'buscar';
    }

    // ── Conferência: invalidar, agendar, pedir ──────────────────────────────────────────────────

    /** Qualquer mudança no texto ou na frequência descarta o valor mostrado. */
    function invalidar() {
        conferencia = null;
        geracao++;
        corrigindo = null;
        ctaPadrao();
        limpar($('lote-cnj-resumo'));
        limpar($('lote-cnj-custo'));
        if ($('lote-cnj-conferir')) $('lote-cnj-conferir').hidden = true;
        // A lista à mostra é da conferência que acabou de cair: fica esmaecida e sem clique até a nova.
        var lista = $('lote-cnj-linhas');
        if (lista) { lista.style.opacity = '.55'; lista.style.pointerEvents = 'none'; }
    }

    function agendarConferir(gatilho) {
        timerConferir = desagendar(timerConferir);
        var texto = $('lote-cnj-texto') ? $('lote-cnj-texto').value : '';
        if (texto.trim() === '') { mostrarFace('texto'); return; }
        if (gatilho === 'digitar') {
            timerConferir = agendar(function () { timerConferir = null; conferir('digitar'); }, PAUSA_DIGITACAO);
            return;
        }
        conferir(gatilho);
    }

    function pedidoAtual(texto) {
        return {
            texto: texto,
            cliente_id: $('lote-cnj-cliente') && $('lote-cnj-cliente').value ? Number($('lote-cnj-cliente').value) : null,
            periodo: periodoAtual(),
        };
    }

    function periodoAtual() {
        var v = $('lote-cnj-periodo') ? $('lote-cnj-periodo').value : '';
        return v === '' || v == null ? null : Number(v);
    }

    /**
     * `gatilho`: 'colar' e 'programatico' mostram a lista na hora; 'digitar' só quando o campo perde
     * o foco (não troca a face no meio da digitação); 'botao' é o "Conferir de novo".
     */
    function conferir(gatilho) {
        if (ocupado) return Promise.resolve();
        timerConferir = desagendar(timerConferir);
        var campo = $('lote-cnj-texto');
        var texto = campo ? campo.value : '';
        // Só o vazio é barrado aqui: lixo vai ao servidor, que mostra os números com erro de digitação.
        if (texto.trim() === '') {
            invalidar();
            mostrarAviso('Cole ao menos um número de processo.');
            return Promise.resolve();
        }
        var pedido = pedidoAtual(texto);
        var minha = ++geracao;
        mostrarAviso('');
        if ($('lote-cnj-conferir')) $('lote-cnj-conferir').hidden = true;
        status('Conferindo…');
        return enviar('/app/processos/lote-cnj/conferir', { texto: pedido.texto, periodo: pedido.periodo })
            .then(function (res) {
                if (minha !== geracao) return; // a lista mudou enquanto o servidor conferia
                if (res.status >= 200 && res.status < 300 && res.json.ok) {
                    aplicarConferencia(res.json, pedido, gatilho);
                } else {
                    falhouConferir(mensagemDoServidor(res.json, 'Não foi possível conferir a lista. Tente de novo.'));
                }
            })
            .catch(function () { if (minha === geracao) falhouConferir('Sem conexão. Tente de novo.'); });
    }

    function falhouConferir(mensagem) {
        invalidar();
        mostrarFace('texto');
        atualizarContagem();
        mostrarAviso(mensagem);
        if ($('lote-cnj-conferir')) $('lote-cnj-conferir').hidden = false;
    }

    function aplicarConferencia(r, pedido, gatilho) {
        var linhas = montarLinhas(pedido.texto, r.itens || []);
        conferencia = { r: r, pedido: pedido, linhas: linhas };
        if (filtro && !contagemDoFiltro(filtro)) filtro = null;
        var repetidos = linhas.filter(function (l) { return l.repetidoDe; }).length;
        status('Conferido · ' + plural((r.itens || []).length, 'número', 'números')
            + (repetidos ? ' (' + plural(repetidos, 'repetido ignorado', 'repetidos ignorados') + ')' : '')
            + '. Nada é cobrado antes de você confirmar.');
        desenharResumo();
        desenharLinhas();
        desenharCusto(r);
        rotularCta(r);
        var campo = $('lote-cnj-texto'), ativo = document.activeElement;
        var digitando = gatilho === 'digitar' && campo && ativo === campo;
        // O foco vai junto quando estava no campo (colou) ou se perdeu (a linha corrigida sumiu).
        if (!digitando) mostrarFace('lista', ativo === campo || !ativo || ativo === document.body);
    }

    // ── Faces do campo: texto × lista conferida ────────────────────────────────────────────────

    function mostrarFace(qual, levarFoco) {
        face = qual === 'lista' && conferencia ? 'lista' : 'texto';
        var campo = $('lote-cnj-texto'), lista = $('lote-cnj-linhas'), editar = $('lote-cnj-editar');
        if (campo) campo.hidden = face === 'lista';
        if (lista) lista.hidden = face !== 'lista';
        if (editar) editar.hidden = face !== 'lista';
        if (face === 'lista' && levarFoco && lista && lista.focus) lista.focus();
    }

    function editarTexto() {
        corrigindo = null;
        mostrarFace('texto');
        var campo = $('lote-cnj-texto');
        if (!campo) return;
        if (campo.focus) campo.focus();
        if (campo.setSelectionRange) { var n = campo.value.length; campo.setSelectionRange(n, n); }
    }

    // ── Resumo: barra proporcional + filtros ───────────────────────────────────────────────────

    function contagemDoFiltro(chave) {
        if (!conferencia) return 0;
        var f = FILTROS.filter(function (x) { return x.chave === chave; })[0];
        return conferencia.linhas.filter(function (l) { return f.grupos.indexOf(grupoDaLinha(l)) !== -1; }).length;
    }

    function desenharResumo() {
        var resumo = $('lote-cnj-resumo');
        limpar(resumo);
        if (!resumo || !conferencia) return;
        var tribunais = tribunaisDaLista();
        if (tribunais.length) {
            var tribs = no('div', null, null, 'lc-tribs');
            tribs.appendChild(no('span', tribunais.length === 1 ? 'Tribunal:' : 'Tribunais:', null, 'lc-tribs-rotulo'));
            tribunais.forEach(function (t) {
                var todosFora = t.fora === t.n;
                var b = no('span', null, null, 'lc-trib-b');
                var logo = placaLogo(t.sigla, 24);
                if (logo) b.appendChild(logo); else b.style.paddingLeft = '9px';
                b.appendChild(no('span', t.sigla + ' ' + t.n + (t.fora ? (todosFora ? ' · fora' : ' · ' + t.fora + ' fora') : '')));
                if (t.fora) { b.style.backgroundColor = CORES.am.bg; b.style.borderColor = CORES.am.borda; b.style.color = CORES.am.texto; }
                tribs.appendChild(b);
            });
            resumo.appendChild(tribs);
        }
        var presentes = FILTROS.map(function (f) { return { f: f, n: contagemDoFiltro(f.chave) }; })
            .filter(function (x) { return x.n > 0; });
        var barra = no('div', null, null, 'lc-barra');
        barra.setAttribute('role', 'img');
        barra.setAttribute('aria-label', presentes.map(function (x) { return x.f.rotulo + ' ' + x.n; }).join(', '));
        presentes.forEach(function (x) { barra.appendChild(no('span', null, { flex: String(x.n), backgroundColor: CORES[x.f.cor].solida })); });
        resumo.appendChild(barra);
        var chips = no('div', null, null, 'lc-chips');
        presentes.forEach(function (x) {
            var chip = botao(null, 'lc-chip', function () {
                filtro = filtro === x.f.chave ? null : x.f.chave;
                desenharResumo();
                desenharLinhas();
                mostrarFace('lista');
            });
            chip.setAttribute('aria-pressed', filtro === x.f.chave ? 'true' : 'false');
            chip.appendChild(no('i', null, { backgroundColor: CORES[x.f.cor].solida }));
            chip.appendChild(no('span', x.f.rotulo + ' ' + x.n));
            if (x.f.chave === 'erro') chip.style.color = CORES.vm.texto;
            chips.appendChild(chip);
        });
        resumo.appendChild(chips);
    }

    // ── Lista conferida: uma linha por número, com etiqueta ────────────────────────────────────

    /**
     * [cor, texto longo, texto curto] da etiqueta. O tribunal tem coluna própria na linha, então a
     * etiqueta diz só o que acontece com o número, em português de cliente ("religar" é do código).
     * `religar` = já está no acervo com o monitoramento desligado: volta a ser monitorado; com
     * histórico não é lido de novo agora (R$ 0), sem histórico paga a primeira leitura.
     */
    function etiqueta(l) {
        var i = l.item;
        if (l.repetidoDe) return ['cz', 'Repetido do #' + l.repetidoDe, 'Repetido'];
        switch (i.grupo) {
            // Curtas para caber numa linha ao lado do número e do tribunal; o valor está no rodapé.
            case 'buscar': return ['ok', 'Novo · vamos buscar', 'Novo'];
            case 'religar': return ['az', 'Volta a ser monitorado', 'Volta a monitorar'];
            case 'monitorado': return ['az', 'Já monitorado · sem custo', 'Já monitorado'];
            case 'nao_atendido': return ['am', 'Fora da cobertura', 'Fora'];
            default: return ['vm', 'Número com erro', 'Erro'];
        }
    }

    // ── Logos dos tribunais (arquivos locais, `App\Support\LogoTribunal::mapa()` em `data-logos`) ──

    var logosEl = null, logosCache = {};
    function logosDosTribunais() {
        var el = $('lote-cnj-dados');
        if (!el) return {};
        if (el !== logosEl) {
            logosEl = el;
            try { logosCache = JSON.parse((el.dataset || {}).logos || '{}') || {}; } catch (e) { logosCache = {}; }
        }
        return logosCache;
    }

    /**
     * Placa da logo, a mesma do `<x-logo-tribunal>`: fundo da marca por `--logo-fundo` e
     * `data-logo-tribunal` (relevo no tema escuro). Marca com `simbolo_largura` (lockup) mostra só o
     * símbolo, por uma janela. Decorativa: a sigla vem escrita ao lado. Sem logo, nada.
     */
    function placaLogo(sigla, lado) {
        var m = sigla ? logosDosTribunais()[sigla] : null;
        if (!m || !m.logo) return null;
        var interno = lado - 4;
        var placa = no('span', null, { width: lado + 'px', height: lado + 'px' }, 'lc-logo');
        placa.setAttribute('aria-hidden', 'true');
        placa.setAttribute('data-logo-tribunal', sigla);
        if (placa.style.setProperty) placa.style.setProperty('--logo-fundo', m.fundo || '#ffffff');
        var img = no('img', null, null, null);
        img.src = m.logo;
        img.alt = '';
        img.decoding = 'async';
        if (m.simbolo_largura) {
            var janela = no('span', null, { width: Math.round(m.simbolo_largura * interno / 32) + 'px', height: interno + 'px' }, 'lc-logo-janela');
            img.style.height = interno + 'px';
            img.style.width = 'auto';
            img.style.maxWidth = 'none';
            janela.appendChild(img);
            placa.appendChild(janela);
        } else {
            img.style.width = interno + 'px';
            img.style.height = interno + 'px';
            placa.appendChild(img);
        }
        return placa;
    }

    /** Tribunais da lista (sem repetidos nem números com erro), do que tem mais para o que tem menos. */
    function tribunaisDaLista() {
        var porSigla = {}, ordem = [];
        (conferencia ? conferencia.linhas : []).forEach(function (l) {
            if (l.repetidoDe || l.item.grupo === 'invalido' || !l.item.tribunal) return;
            var s = l.item.tribunal;
            if (!porSigla[s]) { porSigla[s] = { sigla: s, n: 0, fora: 0 }; ordem.push(porSigla[s]); }
            porSigla[s].n++;
            if (l.item.grupo === 'nao_atendido') porSigla[s].fora++;
        });
        return ordem.sort(function (a, b) { return b.n - a.n; });
    }

    function ordemDeExibicao(linhas) {
        // O que precisa de atenção sobe; o resto segue a ordem colada.
        var peso = function (l) { var g = grupoDaLinha(l); return g === 'invalido' ? 0 : g === 'nao_atendido' ? 1 : 2; };
        return linhas.slice().sort(function (a, b) { return peso(a) - peso(b) || a.pos - b.pos; });
    }

    function desenharLinhas() {
        var alvo = $('lote-cnj-linhas');
        limpar(alvo);
        if (!alvo || !conferencia) return;
        alvo.style.opacity = '';
        alvo.style.pointerEvents = '';
        var f = filtro ? FILTROS.filter(function (x) { return x.chave === filtro; })[0] : null;
        ordemDeExibicao(conferencia.linhas).forEach(function (l) {
            if (f && f.grupos.indexOf(grupoDaLinha(l)) === -1) return;
            alvo.appendChild(linha(l));
        });
    }

    function linha(l) {
        var g = grupoDaLinha(l);
        var el = no('div', null, null, 'lc-linha');
        el.dataset.grupo = g;
        if (g === 'invalido') el.style.backgroundColor = CORES.vm.bg;
        if (g === 'nao_atendido') el.style.backgroundColor = CORES.am.bg;
        el.appendChild(no('span', String(l.pos), null, 'lc-pos'));

        if (g === 'invalido' && corrigindo === l.pedaco) {
            var campo = no('input', null, null, 'lc-input lc-mono');
            campo.type = 'text';
            campo.value = l.pedaco;
            campo.setAttribute('aria-label', 'Corrigir o número ' + l.pos);
            var aplicar = function () { substituir(l.pedaco, campo.value); };
            campo.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); aplicar(); }
                if (e.key === 'Escape') { e.stopPropagation(); corrigindo = null; desenharLinhas(); }
            });
            el.appendChild(campo);
            var acoesCorrigir = no('span', null, null, 'lc-acoes');
            acoesCorrigir.appendChild(botao('Conferir', 'lc-mini', aplicar));
            acoesCorrigir.appendChild(botao('Cancelar', 'lc-mini', function () { corrigindo = null; desenharLinhas(); }));
            el.appendChild(acoesCorrigir);
            el.appendChild(no('span', 'Confira os 20 dígitos. Não sugerimos o número certo: um palpite poderia monitorar o processo de outra pessoa.', { color: CORES.vm.texto }, 'lc-motivo'));
            setTimeout(function () { if (campo.focus) campo.focus(); }, 0);
            return el;
        }

        var classeNum = 'lc-num' + (g === 'invalido' ? ' lc-num--erro' : '') + (g === 'repetido' ? ' lc-num--repetido' : '');
        el.appendChild(no('span', l.item.numero_formatado && g !== 'invalido' ? l.item.numero_formatado : l.pedaco, null, classeNum));
        // Tribunal em coluna própria, em toda linha que o tem (com erro o número não diz o tribunal).
        var trib = no('span', null, null, 'lc-trib');
        var logo = placaLogo(l.item.tribunal, 24);
        if (logo) trib.appendChild(logo);
        trib.appendChild(no('span', l.item.tribunal || '—'));
        el.appendChild(trib);
        // Etiqueta e ações juntas à direita: se a linha quebrar, quebram juntas, alinhadas à direita.
        var dir = no('span', null, null, 'lc-dir');
        var e = etiqueta(l), cor = CORES[e[0]];
        var p = no('span', null, { backgroundColor: cor.bg, borderColor: cor.borda, color: cor.texto }, 'lc-p');
        p.appendChild(no('span', e[1], null, 'lc-longo'));
        p.appendChild(no('span', e[2], null, 'lc-curto'));
        dir.appendChild(p);

        if (g === 'invalido') {
            dir.appendChild(botao('Corrigir', 'lc-mini', function () { corrigindo = l.pedaco; desenharLinhas(); }));
            dir.appendChild(botao('Tirar', 'lc-mini', function () { substituir(l.pedaco, ''); }));
        }
        el.appendChild(dir);
        if (g === 'nao_atendido' && l.item.motivo) {
            el.appendChild(no('span', l.item.motivo + ' Fica de fora, sem cobrança.', { color: CORES.am.texto }, 'lc-motivo'));
        }
        return el;
    }

    /**
     * Troca (ou tira, com `novo` vazio) todas as ocorrências do pedaço no texto e confere de novo.
     * Tirar apaga a linha inteira quando ela só tinha o pedaço.
     */
    function substituir(pedaco, novo) {
        var campo = $('lote-cnj-texto');
        if (!campo || !pedaco) return;
        novo = String(novo || '').trim();
        var linhasTexto = campo.value.split('\n'), saida = [];
        linhasTexto.forEach(function (ln) {
            if (ln.indexOf(pedaco) === -1) { saida.push(ln); return; }
            var trocada = ln.split(pedaco).join(novo);
            if (novo === '' && trocada.replace(/[\s,;.\-()•*]/g, '') === '') return;
            saida.push(trocada);
        });
        campo.value = saida.join('\n');
        corrigindo = null;
        aposMudarTexto();
        agendarConferir('programatico');
    }

    // ── Rodapé: conta, saldo curto ─────────────────────────────────────────────────────────────

    function desenharCusto(r) {
        var custo = $('lote-cnj-custo');
        limpar(custo);
        if (!custo) return;
        var itens = r.itens || [];
        var novos = itens.filter(function (i) { return i.grupo === 'buscar'; }).length;
        var religados = itens.filter(function (i) { return i.grupo === 'religar'; }).length;
        var monitorados = itens.filter(function (i) { return i.grupo === 'monitorado'; }).length;
        var ligados = novos + religados;

        var l1 = no('div', null, { display: 'flex', justifyContent: 'space-between', alignItems: 'baseline', gap: '12px', flexWrap: 'wrap' });
        var esq = no('span', null, { color: 'var(--ui-text-soft)', fontSize: '15px' });
        if (ligados > 0) {
            esq.appendChild(no('span', plural(ligados, 'processo', 'processos') + ' '));
            var partes = [];
            if (novos) partes.push(plural(novos, 'novo', 'novos'));
            if (religados) partes.push(plural(religados, 'volta a ser monitorado', 'voltam a ser monitorados'));
            esq.appendChild(no('span', '(' + partes.join(' + ') + ')', { color: 'var(--ui-text-muted)' }));
        } else if (monitorados > 0) {
            esq.textContent = 'Nada a buscar: só entram na gaveta';
        } else {
            esq.textContent = 'Nenhum número desta lista pode ser monitorado agora';
        }
        l1.appendChild(esq);
        l1.appendChild(no('strong', dinheiro(r.custo_agora) + ' agora', { fontSize: '17px', color: 'var(--ui-text)' }));
        custo.appendChild(l1);

        var extras = [];
        if (ligados > 0) extras.push('Depois, cerca de ' + dinheiro(r.custo_mensal_estimado) + '/mês');
        if (monitorados > 0) extras.push(plural(monitorados, 'já monitorado entra', 'já monitorados entram') + ' sem custo');
        if (extras.length) custo.appendChild(no('p', extras.join(' · '), { margin: '2px 0 0', fontSize: '14px', color: 'var(--ui-text-muted)' }));

        if (r.saldo_suficiente === false) custo.appendChild(avisoSaldo(r, custo));
    }

    function avisoSaldo(r, custo) {
        // O servidor diz POR QUE não cabe: o caixa da conta (`saldo`) ou o teto do membro (`cota`).
        // Recarregar só resolve o primeiro, e só o dono recarrega (`data-pode-recarregar`).
        var porSaldo = r.saldo_motivo !== 'cota';
        var dono = (custo.dataset || {}).podeRecarregar === '1';
        var caixa = no('div', null, { marginTop: '10px', borderRadius: '6px', padding: '10px 12px', fontSize: '14px', lineHeight: '1.45',
            backgroundColor: CORES.am.bg, border: '1px solid ' + CORES.am.borda, color: CORES.am.texto });
        if (porSaldo && r.saldo_falta != null) {
            caixa.appendChild(no('strong', 'Faltam ' + dinheiro(r.saldo_falta), { display: 'block', fontSize: '16px' }));
            var conta = 'Total ' + dinheiro(r.custo_agora) + ' · saldo da conta ' + dinheiro(r.saldo_atual);
            if (r.recarga_minima && Number(r.saldo_falta) < Number(r.recarga_minima)) conta += ' · a recarga mínima é ' + dinheiro(r.recarga_minima);
            caixa.appendChild(no('span', conta, { display: 'block' }));
        } else {
            caixa.appendChild(no('span', r.saldo_mensagem || (porSaldo ? 'O saldo da conta não cobre este total.' : 'Seu limite de gasto nesta conta não cobre este total.'), { display: 'block' }));
        }
        if (porSaldo && dono) {
            var linhaLink = no('p', null, { margin: '6px 0 0' });
            var link = no('a', 'Recarregar saldo', { fontWeight: '600', textDecoration: 'underline', color: 'var(--ui-action)' });
            link.href = '/app/saldo';
            link.setAttribute('data-link', '');
            linhaLink.appendChild(link);
            linhaLink.appendChild(no('span', ' · a lista fica guardada: ao voltar, ela reaparece aqui.'));
            caixa.appendChild(linhaLink);
        } else if (porSaldo) {
            caixa.appendChild(no('span', 'Peça ao responsável pela conta para recarregar.', { display: 'block', marginTop: '4px' }));
        }
        return caixa;
    }

    // ── Opções recolhidas: gaveta, cliente, frequência ─────────────────────────────────────────

    function textoDaOpcao(sel) {
        try {
            var op = sel.options[sel.selectedIndex];
            return (op.getAttribute && op.getAttribute('data-curto')) || String(op.text || '').trim();
        } catch (e) { return ''; }
    }

    function atualizarResumoOpcoes() {
        if ($('lote-cnj-resumo-gaveta')) $('lote-cnj-resumo-gaveta').textContent = (($('lote-cnj-gaveta') || {}).value || '').trim() || nomePadraoDaGaveta();
        if ($('lote-cnj-resumo-cliente') && $('lote-cnj-cliente')) $('lote-cnj-resumo-cliente').textContent = textoDaOpcao($('lote-cnj-cliente')) || 'Sem cliente';
        if ($('lote-cnj-resumo-periodo') && $('lote-cnj-periodo')) $('lote-cnj-resumo-periodo').textContent = textoDaOpcao($('lote-cnj-periodo')) || 'Automática';
    }

    function alternarOpcoes(abrir) {
        var opcoes = $('lote-cnj-opcoes'), resumo = $('lote-cnj-opcoes-resumo'), b = $('lote-cnj-alterar');
        if (!opcoes) return;
        var mostrar = abrir == null ? opcoes.hidden : abrir;
        opcoes.hidden = !mostrar;
        if (resumo) resumo.hidden = mostrar;
        if (b) b.setAttribute('aria-expanded', mostrar ? 'true' : 'false');
        atualizarResumoOpcoes();
        if (mostrar && $('lote-cnj-gaveta') && $('lote-cnj-gaveta').focus) $('lote-cnj-gaveta').focus();
    }

    // ── Gaveta: busca entre as existentes (combobox) ───────────────────────────────────────────

    function gavetasDaConta() {
        try {
            var lista = JSON.parse((($('lote-cnj-dados') || {}).dataset || {}).gavetas || '[]');
            return Array.isArray(lista) ? lista : [];
        } catch (e) { return []; }
    }

    function semAcento(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }

    function dicaGaveta() {
        var dica = $('lote-cnj-gaveta-dica'), campo = $('lote-cnj-gaveta');
        if (!dica || !campo) return;
        var nome = String(campo.value || '').trim();
        // Casamento EXATO (aparado), o mesmo do `ProcessoGaveta::paraNome`.
        var existe = gavetasDaConta().filter(function (g) { return g.nome === nome; })[0];
        dica.textContent = nome === ''
            ? 'Sem nome, usamos "' + nomePadraoDaGaveta() + '".'
            : existe ? 'Já existe, com ' + plural(Number(existe.processos) || 0, 'processo', 'processos') + ': os desta lista entram junto.'
                : 'Gaveta nova.';
    }

    function opcoesDeGaveta() {
        var termo = semAcento(($('lote-cnj-gaveta') || {}).value || '').trim();
        return gavetasDaConta().filter(function (g) { return !termo || semAcento(g.nome).indexOf(termo) !== -1; }).slice(0, 8);
    }

    function fecharGavetas() {
        var lista = $('lote-cnj-gavetas'), campo = $('lote-cnj-gaveta');
        if (lista) { lista.hidden = true; limpar(lista); }
        if (campo) { campo.setAttribute('aria-expanded', 'false'); campo.setAttribute('aria-activedescendant', ''); }
        opcaoAtiva = -1;
    }

    function abrirGavetas() {
        var lista = $('lote-cnj-gavetas'), campo = $('lote-cnj-gaveta');
        if (!lista || !campo) return;
        var opcoes = opcoesDeGaveta();
        limpar(lista);
        if (!opcoes.length) { fecharGavetas(); return; }
        if (opcaoAtiva >= opcoes.length) opcaoAtiva = opcoes.length - 1;
        opcoes.forEach(function (g, i) {
            var op = no('button', null, null, 'lc-op');
            op.type = 'button';
            op.id = 'lote-cnj-gaveta-op-' + i;
            op.tabIndex = -1;
            op.setAttribute('role', 'option');
            op.setAttribute('aria-selected', i === opcaoAtiva ? 'true' : 'false');
            op.appendChild(no('span', g.nome));
            op.appendChild(no('small', plural(Number(g.processos) || 0, 'processo', 'processos')));
            // mousedown sem default: o campo não perde o foco antes do clique escolher.
            op.addEventListener('mousedown', function (e) { if (e.preventDefault) e.preventDefault(); });
            op.addEventListener('click', function () { escolherGaveta(g.nome); });
            lista.appendChild(op);
        });
        lista.hidden = false;
        campo.setAttribute('aria-expanded', 'true');
        campo.setAttribute('aria-activedescendant', opcaoAtiva >= 0 ? 'lote-cnj-gaveta-op-' + opcaoAtiva : '');
    }

    function escolherGaveta(nome) {
        var campo = $('lote-cnj-gaveta');
        if (campo) campo.value = nome;
        fecharGavetas();
        dicaGaveta();
        atualizarResumoOpcoes();
        salvarRascunhoDepois();
    }

    function teclaNaGaveta(e) {
        var lista = $('lote-cnj-gavetas');
        var aberta = lista && !lista.hidden;
        var n = opcoesDeGaveta().length;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!n) return;
            if (e.preventDefault) e.preventDefault();
            opcaoAtiva = !aberta ? 0 : (opcaoAtiva + (e.key === 'ArrowDown' ? 1 : -1) + n) % n;
            abrirGavetas();
        } else if (e.key === 'Enter' && aberta && opcaoAtiva >= 0) {
            if (e.preventDefault) e.preventDefault();
            escolherGaveta(opcoesDeGaveta()[opcaoAtiva].nome);
        } else if (e.key === 'Escape' && aberta) {
            // Esc fecha a lista, não o drawer (o Esc do drawer escuta no document).
            if (e.stopPropagation) e.stopPropagation();
            fecharGavetas();
        }
    }

    // ── Rascunho no navegador ──────────────────────────────────────────────────────────────────

    function chaveRascunho() {
        var chave = (($('lote-cnj-dados') || {}).dataset || {}).rascunhoChave;
        return chave ? 'oficialdata:lote-cnj:' + chave : null;
    }

    function lerRascunho() {
        var chave = chaveRascunho();
        if (!chave) return null;
        try {
            var r = JSON.parse(window.localStorage.getItem(chave) || 'null');
            if (!r || !String(r.texto || '').trim()) return null;
            if (!r.em || Date.now() - r.em > RASCUNHO_VALIDADE) { apagarRascunho(); return null; }
            return r;
        } catch (e) { return null; }
    }

    function apagarRascunho() {
        timerRascunho = desagendar(timerRascunho);
        var chave = chaveRascunho();
        if (!chave) return;
        try { window.localStorage.removeItem(chave); } catch (e) { /* sem storage: sem rascunho */ }
    }

    function salvarRascunho() {
        timerRascunho = null;
        var chave = chaveRascunho(), campo = $('lote-cnj-texto');
        if (!chave || !campo) return;
        if (!String(campo.value || '').trim()) { apagarRascunho(); return; }
        try {
            window.localStorage.setItem(chave, JSON.stringify({
                texto: campo.value,
                gaveta: ($('lote-cnj-gaveta') || {}).value || '',
                cliente: ($('lote-cnj-cliente') || {}).value || '',
                periodo: ($('lote-cnj-periodo') || {}).value || '',
                em: Date.now(),
            }));
        } catch (e) { /* sem storage: sem rascunho */ }
    }

    function salvarRascunhoDepois() {
        timerRascunho = desagendar(timerRascunho);
        timerRascunho = agendar(salvarRascunho, 400);
    }

    function quando(ms) {
        try {
            var fmt = function (d, opts) { return new Intl.DateTimeFormat('pt-BR', Object.assign({ timeZone: 'America/Sao_Paulo' }, opts)).format(d); };
            var d = new Date(ms), hoje = fmt(new Date(), { day: '2-digit', month: '2-digit' }), dia = fmt(d, { day: '2-digit', month: '2-digit' });
            var hora = fmt(d, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
            return (dia === hoje ? 'hoje' : 'em ' + dia) + ' às ' + hora;
        } catch (e) { return ''; }
    }

    function oferecerRascunho() {
        var caixa = $('lote-cnj-rascunho');
        if (!caixa) return;
        var r = lerRascunho();
        caixa.hidden = !r;
        if (!r) return;
        var n = contar(r.texto);
        var info = plural(n, 'número', 'números');
        var em = quando(r.em);
        if (em) info += ' · colada ' + em;
        if ($('lote-cnj-rascunho-info')) $('lote-cnj-rascunho-info').textContent = info;
    }

    function continuarRascunho() {
        var r = lerRascunho();
        if ($('lote-cnj-rascunho')) $('lote-cnj-rascunho').hidden = true;
        if (!r) return;
        $('lote-cnj-texto').value = r.texto;
        if (r.gaveta && $('lote-cnj-gaveta')) $('lote-cnj-gaveta').value = r.gaveta;
        if ($('lote-cnj-cliente')) $('lote-cnj-cliente').value = r.cliente || '';
        if ($('lote-cnj-periodo')) $('lote-cnj-periodo').value = r.periodo || '';
        dicaGaveta();
        atualizarResumoOpcoes();
        aposMudarTexto();
        return conferir('programatico');
    }

    function descartarRascunho() {
        apagarRascunho();
        if ($('lote-cnj-rascunho')) $('lote-cnj-rascunho').hidden = true;
    }

    // ── Confirmar ──────────────────────────────────────────────────────────────────────────────

    function travarFormulario(travar) {
        ['lote-cnj-texto', 'lote-cnj-gaveta', 'lote-cnj-cliente', 'lote-cnj-periodo', 'lote-cnj-conferir', 'lote-cnj-alterar', 'lote-cnj-editar'].forEach(function (id) {
            if ($(id)) $(id).disabled = travar;
        });
    }

    function confirmar() {
        if (ocupado || !conferencia) return Promise.resolve();
        var botaoCta = $('lote-cnj-confirmar');
        var c = conferencia; // o que o usuário viu: texto, cliente, frequência e preço
        var minhaTela = telaGeracao;
        ocupado = true;
        travarFormulario(true);
        limpar(botaoCta);
        botaoCta.disabled = true;
        botaoCta.textContent = 'Ativando…';
        mostrarAviso('');
        function reabrir() { rotularCta(c.r); }
        return enviar('/app/processos/lote-cnj', {
            texto: c.pedido.texto,
            gaveta_nome: ($('lote-cnj-gaveta').value || '').trim() || nomePadraoDaGaveta(),
            cliente_id: c.pedido.cliente_id,
            periodo: c.pedido.periodo,
            preco_confirmado: c.r.custo_agora,
        }).then(function (res) {
            // Navegou no meio: o drawer desta resposta não existe mais.
            if (minhaTela !== telaGeracao) return;
            if (res.status === 409) {
                ocupado = false;
                travarFormulario(false);
                invalidar();
                return conferir('programatico').then(function () {
                    // Se a reconferência falhou, o erro dela já está na tela: não o sobrescreve.
                    if (conferencia) mostrarAviso('O preço mudou. Confira o valor atualizado.');
                });
            }
            if (res.status >= 200 && res.status < 300 && res.json.ok) {
                ocupado = false;
                apagarRascunho();
                return irParaAcompanhamento(res.json);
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
            travarFormulario(false);
        });
    }

    /** Lista ativada: o drawer fecha, volta vazio e a tela da colagem assume o acompanhamento. */
    function irParaAcompanhamento(r) {
        var url = r.acompanhamento_url || r.gaveta_url || '';
        reiniciar('');
        painel('modal-lote-cnj', false);
        if (!url) return;
        try { var u = new URL(url, window.location.origin); url = u.pathname + u.search; } catch (e) { /* mantém a url */ }
        if (typeof window.navigateTo === 'function') window.navigateTo(url); else window.location.href = url;
    }

    // ── Abrir, fechar, reiniciar ───────────────────────────────────────────────────────────────

    function aberto() {
        var modal = $('modal-lote-cnj');
        return !!modal && !(modal.classList && modal.classList.contains('hidden'));
    }

    /** Fechar só esconde: o Confirmar em voo segue e, ao responder, leva à tela da colagem. */
    function fechar() {
        // Só GUARDA: fechar com o campo vazio (rascunho oferecido e ignorado) não o apaga.
        if (String((($('lote-cnj-texto') || {}).value) || '').trim()) salvarRascunho();
        painel('modal-lote-cnj', false);
    }

    function abrir(texto) {
        iniciar();
        // Confirmar em voo: mostra como estava, sem apagar a lista.
        if (ocupado) {
            painel('modal-lote-cnj', true);
            return;
        }
        var vazio = texto == null || String(texto) === '';
        reiniciar(texto);
        if (vazio) oferecerRascunho();
        painel('modal-lote-cnj', true);
        var campo = $('lote-cnj-texto');
        if (campo && campo.focus) campo.focus();
        if (!vazio) {
            salvarRascunho();
            agendarConferir('programatico');
        }
    }

    /** Drawer limpo, pronto para colar: o único caminho que descarta conferência e gaveta. */
    function reiniciar(texto) {
        timerConferir = desagendar(timerConferir);
        ocupado = false;
        filtro = null;
        travarFormulario(false);
        invalidar();
        mostrarAviso('');
        var campo = $('lote-cnj-texto');
        if (!campo) return;
        campo.value = texto == null ? '' : String(texto);
        $('lote-cnj-gaveta').value = nomePadraoDaGaveta();
        if ($('lote-cnj-rascunho')) $('lote-cnj-rascunho').hidden = true;
        fecharGavetas();
        dicaGaveta();
        alternarOpcoes(false);
        mostrarFace('texto');
        atualizarContagem();
    }

    /** Depois de qualquer mudança no texto (digitada, colada, corrigida na linha). */
    function aposMudarTexto() {
        if ($('lote-cnj-rascunho')) $('lote-cnj-rascunho').hidden = true;
        atualizarContagem();
        invalidar();
        salvarRascunhoDepois();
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

        ligar($('lote-cnj-texto'), 'input', function (e) {
            aposMudarTexto();
            agendarConferir(e && e.inputType === 'insertFromPaste' ? 'colar' : 'digitar');
        });
        // Digitou e saiu do campo: a conferência que já chegou vira lista; a que falta, sai agora.
        ligar($('lote-cnj-texto'), 'blur', function () {
            if (conferencia) { mostrarFace('lista'); return; }
            if (timerConferir) conferir('programatico');
        });
        // Colar com a lista à mostra acrescenta ao texto, sem precisar voltar a ele.
        ligar($('lote-cnj-linhas'), 'paste', function (e) {
            var colado = e && e.clipboardData && e.clipboardData.getData ? e.clipboardData.getData('text') : '';
            if (!colado || ocupado) return;
            if (e.preventDefault) e.preventDefault();
            var campo = $('lote-cnj-texto');
            campo.value = campo.value.replace(/\s*$/, '') + '\n' + colado;
            aposMudarTexto();
            agendarConferir('programatico');
        });
        ligar($('lote-cnj-editar'), 'click', editarTexto);
        ligar($('lote-cnj-cliente'), 'change', function () {
            // Cliente não muda o preço: só o que vai na confirmação.
            if (conferencia) conferencia.pedido.cliente_id = $('lote-cnj-cliente').value ? Number($('lote-cnj-cliente').value) : null;
            atualizarResumoOpcoes();
            salvarRascunhoDepois();
        });
        ligar($('lote-cnj-periodo'), 'change', function () {
            // A estimativa mensal depende da frequência: confere de novo.
            atualizarResumoOpcoes();
            salvarRascunhoDepois();
            var tinha = conferencia !== null;
            invalidar();
            if (tinha || String(($('lote-cnj-texto') || {}).value || '').trim()) agendarConferir('programatico');
        });
        ligar($('lote-cnj-gaveta'), 'input', function () { opcaoAtiva = -1; abrirGavetas(); dicaGaveta(); atualizarResumoOpcoes(); salvarRascunhoDepois(); });
        ligar($('lote-cnj-gaveta'), 'focus', abrirGavetas);
        ligar($('lote-cnj-gaveta'), 'blur', fecharGavetas);
        ligar($('lote-cnj-gaveta'), 'keydown', teclaNaGaveta);
        ligar($('lote-cnj-alterar'), 'click', function () { alternarOpcoes(); });
        ligar($('lote-cnj-conferir'), 'click', function () { return conferir('botao'); });
        ligar($('lote-cnj-confirmar'), 'click', confirmar);
        ligar($('btn-fechar-lote-cnj'), 'click', fechar);
        ligar($('lote-cnj-rascunho-continuar'), 'click', continuarRascunho);
        ligar($('lote-cnj-rascunho-descartar'), 'click', descartarRascunho);

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.loteCnj = function () {
            removedores.forEach(function (f) { f(); });
            timerConferir = desagendar(timerConferir);
            if (timerRascunho) salvarRascunho();
            modal.__loteCnjBound = false;
        };
    }

    window.LoteCnj = { abrir: abrir, contar: contar, fatiar: fatiar, montarLinhas: montarLinhas };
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
        // O SPA troca só o #app: o drawer da tela nova nasce vazio — o estado deste arquivo volta ao
        // começo junto com ele, e a resposta de um Confirmar da tela anterior não navega mais.
        document.addEventListener('spa:navegou', function () {
            telaGeracao++;
            geracao++;
            conferencia = null;
            ocupado = false;
            filtro = null;
            corrigindo = null;
            timerConferir = desagendar(timerConferir);
            iniciar();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    else iniciar();
})();

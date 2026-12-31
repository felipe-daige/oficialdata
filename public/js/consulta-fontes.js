// Consulta Avulsa por Fontes (à la carte, vertical advocacia).
// Fontes: checkboxes server-rendered (preço em data-preco). Alvos: busca AJAX em
// participantes + clientes (endpoints já existentes da Nova Consulta). Preço live é
// client-side (soma dos data-preco × alvos) com CONFERÊNCIA server-side no submit —
// o backend segue autoritativo (executar revalida seleção, saldo e preço).
(function () {
    'use strict';

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function brl(v) {
        return 'R$ ' + Number(v || 0).toFixed(2).replace('.', ',');
    }

    function debounce(fn, ms) {
        var t;
        return function () {
            var args = arguments;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(null, args); }, ms);
        };
    }

    // ===== Tooltip dos badges do card de fonte (`data-tip`) =====
    // O `title` nativo não servia aqui: demora ~1s para aparecer, some sozinho depois de alguns
    // segundos e — o pior — os badges vivem DENTRO do <label> do card, que também tinha `title`;
    // o browser mantém o tooltip do ancestral enquanto o mouse não sai do elemento, então passar o
    // mouse no chip mostrava a descrição da fonte, ou nada. O cursor virava "?" prometendo uma
    // explicação que não vinha.
    //
    // Caixa ÚNICA pendurada no <body> com position:fixed: o card tem altura fixa com
    // overflow:hidden (e o modal também), então um tooltip filho seria recortado pela borda.
    var tipEl = null;
    var tipAlvo = null;
    var tipTimer = null;
    var tipLigado = false;

    function tipCaixa() {
        if (tipEl) return tipEl;
        tipEl = document.createElement('div');
        tipEl.id = 'fonte-tooltip';
        tipEl.setAttribute('role', 'tooltip');
        // Hex inline (regra do design system: Tailwind v4 compila cor em oklch) e pointer-events
        // none para a caixa nunca roubar o clique do checkbox que está embaixo dela.
        tipEl.style.cssText = 'position:fixed;top:0;left:0;z-index:9999;max-width:300px;padding:8px 10px;'
            + 'border-radius:6px;background-color:#111827;color:#f9fafb;font-size:14px;line-height:1.5;'
            + 'box-shadow:0 10px 30px rgba(15,23,42,.30);pointer-events:none;opacity:0;'
            + 'transition:opacity .12s ease;display:none;text-align:left';
        document.body.appendChild(tipEl);
        return tipEl;
    }

    function tipEsconder() {
        clearTimeout(tipTimer);
        tipAlvo = null;
        if (!tipEl) return;
        tipEl.style.opacity = '0';
        tipEl.style.display = 'none';
    }

    function tipMostrar(alvo) {
        var texto = alvo.getAttribute('data-tip') || '';
        if (!texto) return;
        var caixa = tipCaixa();
        caixa.textContent = '';

        var titulo = alvo.getAttribute('data-tip-titulo');
        if (titulo) {
            var h = document.createElement('div');
            h.textContent = titulo;
            h.style.cssText = 'font-weight:700;margin-bottom:3px;color:#ffffff';
            caixa.appendChild(h);
        }
        var corpo = document.createElement('div');
        corpo.textContent = texto;
        // pre-line: o "+N" manda uma observação por linha.
        corpo.style.cssText = 'white-space:pre-line;color:#e5e7eb';
        caixa.appendChild(corpo);

        // Medir com display:block antes de posicionar — offsetWidth de elemento oculto é 0.
        caixa.style.display = 'block';
        var r = alvo.getBoundingClientRect();
        var lg = caixa.offsetWidth;
        var al = caixa.offsetHeight;
        var margem = 8;
        var x = r.left + (r.width / 2) - (lg / 2);
        x = Math.max(margem, Math.min(x, window.innerWidth - lg - margem));
        // Acima do badge; se não couber (card no topo do modal), joga para baixo.
        var y = r.top - al - 6;
        if (y < margem) y = Math.min(r.bottom + 6, window.innerHeight - al - margem);
        caixa.style.left = Math.round(x) + 'px';
        caixa.style.top = Math.round(y) + 'px';
        caixa.style.opacity = '1';
    }

    // Um único par de listeners no document, mesmo que o SPA reinicialize a tela: os badges são
    // server-rendered e a delegação cobre qualquer card que apareça depois.
    function ligarTooltips() {
        if (tipLigado) return;
        tipLigado = true;

        document.addEventListener('mouseover', function (e) {
            if (!e.target || !e.target.closest) return;
            var alvo = e.target.closest('[data-tip]');
            if (alvo === tipAlvo) return;
            clearTimeout(tipTimer);
            if (!alvo) { tipEsconder(); return; }
            tipAlvo = alvo;
            // Badge responde rápido; o card inteiro espera mais, senão a caixa pisca a cada
            // movimento do mouse pela grade.
            var espera = parseInt(alvo.getAttribute('data-tip-delay') || '80', 10);
            tipTimer = setTimeout(function () {
                if (tipAlvo === alvo && document.contains(alvo)) tipMostrar(alvo);
            }, espera);
        });

        document.addEventListener('mouseout', function (e) {
            if (!tipAlvo) return;
            var para = e.relatedTarget;
            if (para && tipAlvo.contains && tipAlvo.contains(para)) return;
            tipEsconder();
        });

        // Rolagem do modal, clique e Escape: a caixa é fixed e ficaria "solta" no lugar antigo.
        document.addEventListener('scroll', tipEsconder, true);
        document.addEventListener('click', tipEsconder, true);
        window.addEventListener('resize', tipEsconder);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tipEsconder(); });
        // Touch: o tooltip não tem como ser fechado com o dedo — melhor nunca abrir.
        document.addEventListener('touchstart', tipEsconder, { passive: true });
    }

    window.initConsultaFontes = function () {
        var container = document.getElementById('consulta-fontes-container');
        if (!container) return;
        // Tooltips ficam FORA do guard de inicialização: os listeners são no document e têm guard
        // próprio, e re-navegação SPA reaproveita o mesmo par.
        ligarTooltips();
        if (container.dataset.initialized === '1') return;
        container.dataset.initialized = '1';

        // Alvos selecionados: chave "tipo:id" → dados canônicos + metadados PF transitórios.
        var alvos = {};

        var busca = document.getElementById('fontes-busca-alvo');
        var resultados = document.getElementById('fontes-resultados-alvo');
        var selecionados = document.getElementById('fontes-selecionados');
        var btnExecutar = document.getElementById('fontes-executar');
        // Cotação de cartório recusada porque o caixa do ONR não cobre o emolumento (`bloqueado` do
        // preco-cartorio). Guarda a FRASE: é ela que substitui o motivo embaixo do botão travado.
        var bloqueioOnr = '';
        // A mesma recusa em partes (título, texto, botão do suporte), quando o servidor manda.
        var bloqueioOnrAviso = null;

        // Caixa do bloqueio do ONR: título, texto e o botão que abre a conversa com o suporte.
        // Link externo sem `data-link` (o SPA só navega /app/*). Sem o aviso estruturado (resposta
        // antiga em cache), cai na frase corrida.
        function desenharAvisoOnr(el) {
            if (!bloqueioOnrAviso) { el.textContent = bloqueioOnr; return; }
            var titulo = document.createElement('strong');
            titulo.className = 'block font-semibold';
            titulo.textContent = bloqueioOnrAviso.titulo;
            var texto = document.createElement('span');
            texto.className = 'mt-0.5 block';
            texto.textContent = bloqueioOnrAviso.texto;
            var botao = document.createElement('a');
            botao.href = bloqueioOnrAviso.acao_url;
            botao.target = '_blank';
            botao.rel = 'noopener noreferrer';
            botao.setAttribute('data-no-active', '');
            botao.className = 'mt-2 inline-flex items-center rounded px-3 py-2 text-sm font-semibold text-white hover:opacity-90';
            botao.style.backgroundColor = 'var(--ui-action)';
            botao.style.color = '#fff';
            botao.textContent = bloqueioOnrAviso.acao_label;
            el.replaceChildren(titulo, texto, botao);
        }
        var avisoSaldo = document.getElementById('fontes-saldo-aviso');
        var capGratis = document.getElementById('fontes-cap-gratis');
        var avisoCap = document.getElementById('fontes-cap-aviso');

        /**
         * Grátis do dia na revisão, com o número do servidor (`cap_gratuito` da cotação): lote só
         * grátis conta todos os alvos, lote misto conta os alvos com fonte grátis. Passou do limite:
         * aviso âmbar e o envio trava, em vez do 402 depois do clique. Sem limite (assinante): nada.
         */
        function pintarCapGratuito(cap) {
            var conta = !!(cap && !cap.ilimitado && Number(cap.limite) > 0);
            var bloqueado = conta && !!cap.bloqueado;
            if (capGratis) {
                capGratis.classList.toggle('hidden', !conta || bloqueado);
                capGratis.innerHTML = conta && !bloqueado
                    ? window.seloConsumo({ tipo: 'gratis', usado: Number(cap.limite) - Number(cap.sobram), limite: Number(cap.limite) })
                        + '<span>Depois Desta Consulta</span>'
                    : '';
            }
            if (avisoCap) {
                avisoCap.querySelector('[data-mensagem]').textContent = bloqueado ? (cap.mensagem || '') : '';
                avisoCap.classList.toggle('hidden', !bloqueado);
            }

            return bloqueado;
        }

        // ===== Janela de dados do alvo (híbrida com o card da lista) =====
        // A janela NÃO tem formulário próprio: `renderSelecionados` move para dentro dela o card
        // deste alvo e o devolve à lista ao fechar. `alvoNoModal` é a única chave de estado.
        var mAlvoDados = document.getElementById('modal-alvo-dados');
        var mAlvoDadosFontes = document.getElementById('alvo-dados-fontes');
        var mAlvoDadosDoc = document.getElementById('alvo-dados-doc');
        var mAlvoDadosCorpo = document.getElementById('alvo-dados-corpo');
        var mAlvoDadosTitulo = document.getElementById('alvo-dados-titulo');
        var mAlvoDadosTipo = document.getElementById('alvo-dados-tipo');
        var mAlvoDadosProgresso = document.getElementById('alvo-dados-progresso');
        var mAlvoDadosMotivo = document.getElementById('alvo-dados-motivo');
        var mAlvoDadosProximo = document.getElementById('alvo-dados-proximo');
        var mAlvoDadosPular = document.getElementById('alvo-dados-pular');
        var mAlvoDadosFechar = document.getElementById('alvo-dados-fechar');
        var barraPendentes = document.getElementById('fontes-pendentes-barra');
        var textoPendentes = document.getElementById('fontes-pendentes-texto');
        var btnPendentes = document.getElementById('fontes-pendentes-abrir');
        var alvoNoModal = null;
        var retornoEdicaoParametros = null;
        var fonteEmEdicao = null;
        // Janela aberta pelo próprio "Consultar agora" (Felipe, 15/12/2026): a pessoa já pediu a
        // consulta, então o botão final da janela consulta em vez de só fechar. Antes ela escrevia
        // o motivo, clicava Concluir e tinha de achar o "Consultar agora" de novo (lote 1567).
        // `consultarAoConcluir` vale enquanto a janela está aberta; `executarAposDados` guarda o
        // pedido até a cotação nova chegar, preso à versão da tela em que foi feito.
        var consultarAoConcluir = false;
        var executarAposDados = null;
        // Alvos que o usuário mandou seguir sem preencher (Pular, X, Esc, clique fora). Sem esta
        // memória a janela reabriria no `sincronizar` seguinte — e sincronizar roda a cada tecla.
        var janelaPulada = {};
        // Seleção de consultas que produziu os "pulados" atuais: marcar uma consulta NOVA muda o
        // que é exigido, então o que foi pulado antes vira uma pergunta diferente e volta a valer.
        var selecaoDosPulados = null;
        // Seeds de perfil PF em voo. A fila espera: escolher um CPF dispara `sincronizar` na hora e
        // a resposta do perfil durável (nome, nascimento, filiação) chega depois — sem esta trava a
        // janela abriria pedindo exatamente os campos que o servidor ia preencher meio segundo
        // depois, e o usuário digitaria por cima do que já se sabia.
        var seedsEmVoo = 0;
        // Identifica esta montagem da consulta desde o modal até o job. A resposta paga de CPF é
        // vinculada a esta aba e não pode ser reaproveitada em outra compra.
        var consultaTabId = 'fontes-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
        var resumoCndUfs = [];
        // Cota do plano aplicada ao ORCAMENTO, fonte a fonte: `{chave: {chave, alvos, onr}}`.
        // O servidor ja debitava a celula coberta a R$ 0 (cartorio: emolumento + taxa do degrau),
        // mas a revisao imprimia o preco de tabela em TODAS as linhas e o Resumo mostrava "Preco
        // por alvo" cheio ao lado de um Total menor: o cliente lia um valor que nao vai ser
        // debitado. `null` = ainda nao conferido no servidor, e nesse caso a tela nao promete
        // inclusao nenhuma (prometer sem o numero do servidor e pior que mostrar o preco cheio).
        var franquiaPorFonte = null;
        var franquiaValorCoberto = 0;
        var franquiaCelulasCobertas = 0;
        var franquiaPorEixo = {};

        // Paleta de ação (2026-08-16): navy #1e4679 é o azul do wordmark e da sidebar — liga a
        // tela à marca. O chip de categoria ativo foge do sólido escuro e vai a pastel: a faixa
        // de filtros fica acima do catálogo e, em bloco escuro, competia com ele.
        var COR_ACAO = 'var(--ui-action)';
        var COR_ACAO_CHIP_BG = '#dbeafe';
        var COR_ACAO_CHIP_TEXTO = '#1d4ed8';
        var COR_ACAO_CHIP_BORDA = '#93c5fd';

        // Trilha de 3 etapas (catálogo → alvos e dados → revisão). O passo vive no DOM
        // (`data-etapa` do container): a seleção inteira é estado de memória (checkboxes marcados +
        // o mapa `alvos`), então trocar de rota por etapa a jogaria fora.
        var etapaAtual = 1;
        var fluxoPorAlvo = container.dataset.fluxoAlvos === '1';
        var alvosDetalhes = document.getElementById('cfa-alvos-detalhes');
        if (alvosDetalhes) alvosDetalhes.open = false;

        if (fluxoPorAlvo) {
            var faixaTipo = document.getElementById('catalogo-trava-tipo');
            var filtrosCatalogo = container.querySelector('.catalogo-filtros');
            if (faixaTipo && filtrosCatalogo) filtrosCatalogo.after(faixaTipo);
        }
        // O card do catálogo NÃO é mais remontado aqui (12/11/2026): o blade já desenha o layout
        // da vitrine de APIs (marca, estado, categoria, nome, descrição, preço e origem) nos dois
        // fluxos. A remontagem antiga movia peças por `parentElement` e quebrava com qualquer
        // mudança de markup.
        // Contratar monitoramento pelo alvo (fase B1): mesma etapa do fluxo novo, com frequência.
        var monitoramentoPorAlvo = fluxoPorAlvo && container.dataset.modoMonitoramento === '1';
        var rotuloExecutarPiloto = monitoramentoPorAlvo ? 'Contratar monitoramento' : 'Consultar agora';
        var cotacaoPiloto = { estado: 'vazia', total: null, mensagem: '' };
        // Pix da primeira consulta pago: a próxima cotação confirmada dispara a consulta sozinha.
        var executarAposPix = false;
        // Chegada pelo ATALHO da etapa 1 (matrícula, telefone, placa): a pessoa já disse o que quer
        // consultar, então a tela de fontes não é decisão dela — vai direto aos dados que faltam e
        // depois à confirmação com o preço. Uma vez por chegada; qualquer desvio (saldo, erro de
        // cotação, Voltar) a devolve à tela normal com o motivo visível. Nunca envia sozinho.
        var atalhoPendente = null;
        var chaveRascunhoAlvos = container.dataset.rascunhoChave;
        // UF → preço da Pesquisa Prévia no tier de quem compra (servidor, `precosPorUf`).
        var PRECOS_PREVIA_UF = jsonData(container, 'precosPreviaUf', {}) || {};
        // A prévia roda NESTE alvo? Então a UF é a pergunta "em qual estado procurar imóveis",
        // e cada estado mostra quanto custa — o emolumento varia 16x entre UFs.
        function previaRodaNoAlvo(alvo) {
            return fontesMarcadas().some(function (cb) {
                return cb.value === 'pesquisa_previa_bens'
                    && jsonData(cb, 'tiposPessoa', []).indexOf(alvo.tipoPessoa) !== -1;
            });
        }
        function guardarFontesDoPiloto() {
            if (!fluxoPorAlvo) return;
            try { sessionStorage.setItem(chaveRascunhoAlvos + ':fontes', JSON.stringify(fontesMarcadas().map(function (cb) { return cb.value; }))); } catch (e) {}
        }
        // A recarga conserva dados pessoais apenas em memória desta aba, por até 30 minutos.
        // O rascunho persistente abaixo continua com sua lista fechada de campos públicos.
        function prepararRecarga(e) {
            var link = e.target.closest('a[href]');
            if (!link || e.ctrlKey || e.metaKey || e.shiftKey || link.target === '_blank') return;
            var url = new URL(link.href, window.location.origin);
            if (url.origin !== window.location.origin || (url.pathname !== '/app/saldo' && url.pathname.indexOf('/app/checkout/') !== 0)) return;
            guardarAlvosDoPiloto();
            guardarFontesDoPiloto();
            guardarDadosDoPiloto();
            var finalidade = document.getElementById('fontes-sensivel-finalidade');
            var frequencia = container.querySelector('input[name="consulta-frequencia"]:checked');
            clearTimeout(window.__consultaRetornoPagamentoTimer);
            window.__consultaRetornoPagamento = {
                chave: chaveRascunhoAlvos, em: Date.now(),
                origem: window.location.pathname + window.location.search,
                alvos: JSON.parse(JSON.stringify(alvos)),
                fontes: fontesMarcadas().map(function (cb) { return cb.value; }),
                finalidade: finalidade ? finalidade.value : '',
                frequencia: frequencia ? frequencia.value : null,
                etapa: etapaAtual
            };
            window.__consultaRetornoPagamentoTimer = setTimeout(function () { window.__consultaRetornoPagamento = null; }, 30 * 60 * 1000);
            url.searchParams.set('return_to', window.location.pathname + window.location.search + window.location.hash);
            link.href = url.pathname + url.search;
        }
        document.addEventListener('click', prepararRecarga, true);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaRetornoPagamento = function () {
            document.removeEventListener('click', prepararRecarga, true);
        };
        // Dados complementares que sobrevivem ao F5. LISTA FECHADA de campos que descrevem imóvel,
        // lugar ou registro público — nunca dado da pessoa (nome da mãe, nascimento, RG, título,
        // telefone, e-mail, placa), que segue sem sair da memória da página (decisão LGPD do
        // rascunho, docs/produtos/consulta-cnpj/fluxo-por-alvo.md). Refazer matrícula, cartório e
        // município a cada F5 era o custo; o cartório vai por ORDINAL e errar ali custa emolumento.
        var CAMPOS_RASCUNHO = ['cnpj_abrangencia', 'imovel_matricula', 'imovel_cartorio', 'imovel_municipio', 'imovel_uf',
            'municipio', 'uf', 'comarca', 'municipio_sede', 'uf_sede', 'nire', 'cno', 'car', 'cib',
            'nirf', 'codigo_imovel', 'sql', 'parcela_codigo', 'imovel_prefeitura', 'inscricao_imobiliaria',
            'imovel_logradouro', 'imovel_numero', 'imovel_cidade'];
        var RASCUNHO_DADOS_TTL = 24 * 60 * 60 * 1000;

        function guardarDadosDoPiloto() {
            if (!fluxoPorAlvo) return;
            var porAlvo = {};
            Object.keys(alvos).forEach(function (ref) {
                var d = alvos[ref] && alvos[ref].dadosPf;
                if (!d) return;
                if (Array.isArray(d.cnd_estadual_ufs)) (porAlvo[ref] = porAlvo[ref] || {}).cnd_estadual_ufs = d.cnd_estadual_ufs.slice();
                CAMPOS_RASCUNHO.forEach(function (campo) {
                    var v = d[campo];
                    if (typeof v !== 'string' || v === '' || v.length > 120) return;
                    (porAlvo[ref] = porAlvo[ref] || {})[campo] = v;
                });
            });
            try {
                if (Object.keys(porAlvo).length) sessionStorage.setItem(chaveRascunhoAlvos + ':dados', JSON.stringify({ em: Date.now(), alvos: porAlvo }));
                else sessionStorage.removeItem(chaveRascunhoAlvos + ':dados');
            } catch (e) {}
        }

        function dadosSalvosDoPiloto() {
            if (!fluxoPorAlvo) return {};
            try {
                var salvo = JSON.parse(sessionStorage.getItem(chaveRascunhoAlvos + ':dados') || 'null');
                if (!salvo || !salvo.alvos || Date.now() - salvo.em > RASCUNHO_DADOS_TTL) return {};
                return salvo.alvos;
            } catch (e) { return {}; }
        }

        if (fluxoPorAlvo) {
            // F5, fechar a aba ou trocar de app no celular: `pagehide`/`visibilitychange` são os
            // eventos que ainda disparam nesses casos (`beforeunload` falha no mobile).
            var guardarAoSair = function () { guardarDadosDoPiloto(); guardarFontesDoPiloto(); };
            var guardarAoOcultar = function () { if (document.visibilityState === 'hidden') guardarAoSair(); };
            window.addEventListener('pagehide', guardarAoSair);
            document.addEventListener('visibilitychange', guardarAoOcultar);
            window._cleanupFunctions = window._cleanupFunctions || {};
            window._cleanupFunctions.consultaFontesRascunhoDados = function () {
                // Navegação SPA para fora também guarda: voltar pela trilha reabre com os dados.
                guardarAoSair();
                window.removeEventListener('pagehide', guardarAoSair);
                document.removeEventListener('visibilitychange', guardarAoOcultar);
            };
        }

        // Relação de alvos da etapa 1 + o `?alvo=` da URL, alinhados ao mapa `alvos` atual. Sem
        // isto, um alvo tirado aqui VOLTAVA no F5 (o servidor remonta a lista pela URL) e de novo
        // ao voltar para a etapa Alvos (que lê o rascunho). Não persiste dado sensível.
        function guardarAlvosDoPiloto() {
            if (!fluxoPorAlvo) return;
            var refs = Object.keys(alvos);
            try {
                var itens = refs.map(function (ref) {
                    var a = alvos[ref];
                    return { ref: ref, nome: a.nome, doc: a.documento, tipoPessoa: a.tipoPessoa, uf: a.uf };
                });
                sessionStorage.setItem(chaveRascunhoAlvos, JSON.stringify({ em: Date.now(), itens: itens }));
            } catch (e) {}
            try {
                var url = new URL(window.location.href);
                if (url.searchParams.has('alvo')) {
                    if (refs.length) url.searchParams.set('alvo', refs.join(','));
                    else url.searchParams.delete('alvo');
                    window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
                }
            } catch (e) {}
        }

        // Tira UM alvo da consulta sem voltar à etapa 1. É o mesmo caminho do × do card: o
        // `sincronizar` recalcula compatibilidade, preço e pendências, e consulta que ficar sem
        // nenhum alvo compatível abre o `#modal-sem-alvo` (manter, tirar a consulta ou desfazer —
        // por isso o estado anterior é guardado ANTES). Consulta nenhuma é desmarcada em silêncio.
        function removerAlvo(chave) {
            if (!alvos[chave]) return;
            guardarAlvosAntesDaMudanca();
            delete alvos[chave];
            delete janelaPulada[chave];
            sincronizar();
            guardarAlvosDoPiloto();
            guardarDadosDoPiloto();
        }

        function voltarAosAlvos() {
            guardarFontesDoPiloto();
            guardarDadosDoPiloto();
            guardarAlvosDoPiloto();
            if (window.navigateTo) window.navigateTo('/app/consultas'); else window.location.href = '/app/consultas';
        }
        // Alvos do topo da etapa Consultas: um chip por alvo, com o DOCUMENTO e o selo "Sua
        // empresa". Antes era só a lista de nomes, cortada em três — a empresa própria cadastrada
        // com o nome do escritório e o CPF da dona não era reconhecível como "eu mesma", e tirá-la
        // obrigava a voltar à etapa 1 (caso real de 2026-10-02).
        function renderAlvosDoPiloto(refs) {
            var resumo = document.getElementById('cfa-alvos-resumo');
            var lista = document.getElementById('cfa-alvos-chips');
            var contagem = document.getElementById('cfa-alvos-contagem');
            if (contagem) {
                var unico = refs.length === 1 ? alvos[refs[0]] : null;
                contagem.textContent = unico ? (unico.nome || (unico.documento ? formatarDoc(unico.documento) : refs[0]))
                    : (refs.length ? refs.length + ' alvos selecionados' : 'Escolher quem consultar');
                contagem.closest('summary').setAttribute('aria-label', 'Ver detalhes: ' + contagem.textContent);
            }
            if (resumo) {
                resumo.textContent = refs.length ? '' : 'Nenhum alvo selecionado. Volte para escolher quem consultar.';
                resumo.hidden = refs.length > 0;
            }
            if (!lista) return;
            lista.replaceChildren();
            lista.hidden = refs.length === 0;
            refs.forEach(function (ref) {
                var a = alvos[ref];
                var nome = a.nome || (a.documento ? formatarDoc(a.documento) : ref);
                var li = document.createElement('li');
                li.className = 'cfa-alvo-chip';
                var texto = document.createElement('span');
                texto.className = 'cfa-alvo-chip-texto';
                var forte = document.createElement('b');
                forte.textContent = nome;
                texto.appendChild(forte);
                if (a.documento) {
                    var doc = document.createElement('span');
                    doc.className = 'cfa-alvo-chip-doc';
                    doc.textContent = (a.tipoPessoa === 'PF' ? 'CPF ' : 'CNPJ ') + formatarDoc(a.documento);
                    texto.appendChild(doc);
                }
                li.appendChild(texto);
                if (a.propria) {
                    var selo = document.createElement('span');
                    selo.className = 'cfa-alvo-chip-selo';
                    selo.textContent = 'Sua empresa';
                    li.appendChild(selo);
                }
                var x = document.createElement('button');
                x.type = 'button';
                x.className = 'cfa-alvo-chip-remover';
                x.setAttribute('aria-label', 'Tirar ' + nome + ' desta consulta');
                x.title = 'Tirar este alvo da consulta';
                x.textContent = '×';
                x.addEventListener('click', function () { removerAlvo(ref); });
                li.appendChild(x);
                lista.appendChild(li);
            });

            // 🔴 No fluxo por alvo o card com "Onde consultar" fica oculto: só abre na janela de dados
            // quando falta campo obrigatório. A reconsulta do lote 930 (SINTEGRA + CND Estadual em MS
            // para empresa de SC) sairia sem o usuário ver o lugar. O aviso mora aqui, sob os chips.
            var avisosLugar = document.getElementById('cfa-alvos-lugar');
            if (!avisosLugar) {
                avisosLugar = document.createElement('div');
                avisosLugar.id = 'cfa-alvos-lugar';
                lista.insertAdjacentElement('afterend', avisosLugar);
            }
            avisosLugar.replaceChildren();
            refs.forEach(function (ref) {
                var a = alvos[ref];
                var local = localUsadoPor(a);
                if (!local.length) return;
                pedirSedeReceita(ref);
                var aviso = avisoSedeReceita(ref, a, local, refs.length > 1);
                if (aviso) avisosLugar.appendChild(aviso);
            });
        }

        function renderFontesDoPiloto() {
            if (!fluxoPorAlvo) return;
            var lista = document.getElementById('cfa-lista');
            if (!lista) return;
            var refs = Object.keys(alvos);
            renderAlvosDoPiloto(refs);
            var marcadas = fontesMarcadas();
            document.getElementById('cfa-contagem').textContent = String(marcadas.length);
            document.getElementById('cfa-contagem-label').textContent = marcadas.length === 1 ? 'fonte selecionada' : 'fontes selecionadas';
            var detalhes = document.getElementById('cfa-detalhes');
            var semSelecaoAnterior = detalhes.hidden;
            document.getElementById('cfa-vazio').hidden = marcadas.length > 0;
            detalhes.hidden = marcadas.length === 0;
            if (marcadas.length && semSelecaoAnterior) detalhes.open = window.matchMedia('(min-width: 1101px)').matches;
            container.querySelector('.cfa-layout').classList.toggle('cfa-sem-fontes', marcadas.length === 0);
            if (!marcadas.length) document.getElementById('cfa-detalhes').open = false;
            var verSelecao = document.getElementById('cfa-ver-selecao');
            if (verSelecao) {
                verSelecao.hidden = marcadas.length === 0;
                verSelecao.textContent = 'Selecionados (' + marcadas.length + ')';
                if (!marcadas.length) fecharRelacaoPiloto(false);
            }
            renderFontesNoContexto(marcadas);
            lista.replaceChildren();
            // Lista enxuta (23/11/2026): marca da fonte, nome numa linha e preço por alvo. A
            // compatibilidade só aparece quando a fonte NÃO vale para todos os alvos; "1 de 1"
            // em toda linha era ruído. Editar e Remover viraram ícones com rótulo acessível.
            marcadas.forEach(function (cb) {
                var nomeFonte = cb.dataset.nome || cb.value;
                var item = document.createElement('div');
                item.className = 'cfa-item';
                var texto = document.createElement('div');
                texto.className = 'cfa-item-texto';
                var nome = document.createElement('strong');
                nome.textContent = nomeFonte;
                nome.title = nomeFonte;
                var detalhe = document.createElement('p');
                var label = cb.closest('label');
                var atendidos = alvosAtendidosPor(jsonData(label || cb, 'tiposPessoa', []));
                detalhe.textContent = (cb.dataset.precoAPartirDe === '1' ? 'A partir de ' : '') + brl(cb.dataset.preco) + ' por alvo';
                if (refs.length && atendidos < refs.length) {
                    var compat = document.createElement('span');
                    compat.className = 'cfa-item-aviso';
                    compat.textContent = atendidos ? ' · vale para ' + atendidos + ' de ' + refs.length + ' alvos' : ' · não se aplica aos alvos';
                    detalhe.appendChild(compat);
                }
                var remover = document.createElement('button');
                remover.type = 'button';
                remover.className = 'cfa-remover cfa-item-acao';
                remover.title = 'Remover';
                remover.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>';
                remover.setAttribute('aria-label', 'Remover ' + nomeFonte);
                var editar = document.createElement('button');
                editar.type = 'button'; editar.className = 'cfa-editar cfa-item-acao';
                editar.title = 'Editar dados';
                editar.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 4 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15v5Z"/></svg>';
                editar.dataset.fonte = cb.value;
                editar.setAttribute('aria-label', 'Editar parâmetros de ' + (cb.dataset.nome || cb.value));
                editar.addEventListener('click', function () {
                    if (btnExecutar.dataset.ocupado) return;
                    var compativeis = Object.keys(alvos).filter(function (ref) {
                        return jsonData(cb, 'tiposPessoa', []).indexOf(alvos[ref].tipoPessoa) !== -1;
                    });
                    if (!compativeis.length) { mostrarAviso('Escolha um alvo compatível para editar os dados desta consulta.'); return; }
                    retornoEdicaoParametros = { origem: 'selecao', fonte: cb.value };
                    fonteEmEdicao = cb.value;
                    fecharRelacaoPiloto(false);
                    abrirDadosAlvo(compativeis[0]);
                });
                remover.addEventListener('click', function () {
                    cb.checked = false;
                    cb.dispatchEvent(new Event('change', { bubbles: true }));
                    var proximo = lista.querySelector('button');
                    (proximo || document.getElementById('cfa-editar-alvos')).focus();
                });
                texto.append(nome, detalhe);
                item.append(logoDaFonte(cb, 32), texto, editar, remover);
                lista.appendChild(item);
            });
        }

        // Marca da fonte fora do card (topo e lista de selecionados): COPIA a marca que o card do
        // catálogo já desenhou (brasão hospedado ou placa de sigla) em vez de remontar a regra de
        // logo no JS. A cópia mantém o lado original e é reduzida por `scale`, assim a sigla da
        // placa encolhe junto e não estoura a caixa menor.
        function logoDaFonte(cb, px) {
            var caixa = document.createElement('span');
            caixa.className = 'cfa-logo';
            caixa.setAttribute('aria-hidden', 'true');
            caixa.style.width = px + 'px';
            caixa.style.height = px + 'px';
            var label = cb.closest('label');
            var origem = label ? label.querySelector('.fonte-opt-logo') : null;
            if (origem) {
                var lado = parseFloat(origem.style.width) || origem.offsetWidth || 56;
                var copia = origem.cloneNode(true);
                copia.removeAttribute('title');
                copia.removeAttribute('aria-label');
                copia.setAttribute('aria-hidden', 'true');
                copia.style.opacity = '';
                copia.style.position = 'absolute';
                copia.style.left = '0';
                copia.style.top = '0';
                copia.style.width = lado + 'px';
                copia.style.height = lado + 'px';
                copia.style.transformOrigin = '0 0';
                copia.style.transform = 'scale(' + (px / lado) + ')';
                copia.querySelectorAll('img').forEach(function (img) { img.loading = 'eager'; });
                caixa.appendChild(copia);
            } else {
                caixa.classList.add('cfa-logo--sigla');
                caixa.textContent = (cb.dataset.nome || cb.value).replace(/\([^)]*\)/g, '').split(/[\s_]+/)
                    .filter(Boolean).slice(0, 2).map(function (p) { return p.charAt(0); }).join('').toUpperCase();
            }
            return caixa;
        }

        // Nome sem o parêntese do órgão: "CND Federal (Receita/PGFN)" vira "CND Federal" na faixa
        // do topo, que é linha única ao lado do nome do alvo. O nome inteiro segue no title e na
        // lista de selecionados.
        function nomeCurtoFonte(cb) {
            var nome = cb.dataset.nome || cb.value;
            return nome.replace(/\s*\([^)]*\)/g, '').trim() || nome;
        }

        // Faixa "quais fontes" ao lado do nome do alvo, no topo da etapa Fontes.
        function renderFontesNoContexto(marcadas) {
            var botao = document.getElementById('cfa-alvo-fontes');
            if (!botao) return;
            var logos = botao.querySelector('.cfa-alvo-fontes-logos');
            var texto = botao.querySelector('.cfa-alvo-fontes-texto');
            logos.replaceChildren();
            texto.replaceChildren();
            botao.disabled = marcadas.length === 0;
            if (!marcadas.length) {
                texto.textContent = 'Nenhuma fonte escolhida';
                botao.removeAttribute('title');
                botao.removeAttribute('aria-label');
                return;
            }
            var maxLogos = 4;
            marcadas.slice(0, maxLogos).forEach(function (cb) { logos.appendChild(logoDaFonte(cb, 28)); });
            if (marcadas.length > maxLogos) {
                var mais = document.createElement('span');
                mais.className = 'cfa-logo cfa-logo--mais';
                mais.textContent = '+' + (marcadas.length - maxLogos);
                logos.appendChild(mais);
            }
            var nomes = marcadas.map(nomeCurtoFonte);
            var forte = document.createElement('b');
            if (marcadas.length === 1) {
                forte.textContent = nomes[0];
                texto.appendChild(forte);
            } else {
                forte.textContent = marcadas.length + ' fontes';
                var lista = document.createElement('span');
                lista.textContent = ' ' + nomes.join(', ');
                texto.append(forte, lista);
            }
            botao.title = marcadas.map(function (cb) { return cb.dataset.nome || cb.value; }).join('\n');
            botao.setAttribute('aria-label', (marcadas.length === 1 ? '1 fonte: ' : marcadas.length + ' fontes: ') + nomes.join(', ') + '. Ver selecionados');
        }
        var editarAlvosPiloto = document.getElementById('cfa-editar-alvos');
        if (editarAlvosPiloto) editarAlvosPiloto.addEventListener('click', voltarAosAlvos);

        // Relação das fontes escolhidas: painel sobre a barra, aberto pelo "Ver lista". Fica fora
        // da grade para o catálogo ocupar o eixo da tela; posição lida da barra a cada abertura,
        // porque a altura dela muda (motivo do bloqueio, largura móvel).
        // Quem abriu o painel: a barra (`#cfa-ver-selecao`) ou a faixa de fontes do topo
        // (`#cfa-alvo-fontes`). Aberto pelo topo, o painel desce colado na faixa em vez de surgir
        // no rodapé, longe do clique; sem espaço útil entre a faixa e a barra, volta para a barra.
        var origemRelacao = 'barra';
        function botaoDaRelacao() {
            return document.getElementById(origemRelacao === 'topo' ? 'cfa-alvo-fontes' : 'cfa-ver-selecao');
        }
        function posicionarRelacaoPiloto() {
            var painel = document.getElementById('cfa-relacao');
            var barra = document.getElementById('etapas-barra');
            if (!painel || !barra || barra.hidden) return;
            var r = barra.getBoundingClientRect();
            var ancora = origemRelacao === 'topo' ? document.getElementById('cfa-alvo-fontes') : null;
            var a = ancora && !ancora.hidden ? ancora.getBoundingClientRect() : null;
            if (a && a.bottom > alturaBarrasDoTopo() && r.top - a.bottom >= 240) {
                painel.style.top = (a.bottom + 8) + 'px';
                painel.style.bottom = 'auto';
                painel.style.right = 'auto';
                painel.style.left = Math.max(8, Math.min(a.left, window.innerWidth - painel.offsetWidth - 8)) + 'px';
                painel.style.maxHeight = Math.max(100, r.top - a.bottom - 24) + 'px';
                return;
            }
            painel.style.top = '';
            painel.style.left = '';
            painel.style.bottom = Math.max(8, window.innerHeight - r.top + 8) + 'px';
            painel.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
            painel.style.maxHeight = Math.max(100, r.top - alturaBarrasDoTopo() - 24) + 'px';
        }
        function fecharRelacaoPiloto(devolverFoco) {
            var painel = document.getElementById('cfa-relacao');
            var botao = botaoDaRelacao();
            if (!painel || !painel.classList.contains('cfa-relacao--aberta')) return;
            painel.classList.remove('cfa-relacao--aberta');
            painel.removeAttribute('role');
            painel.removeAttribute('aria-modal');
            ['cfa-ver-selecao', 'cfa-alvo-fontes'].forEach(function (id) {
                var b = document.getElementById(id);
                if (b) b.setAttribute('aria-expanded', 'false');
            });
            if (botao && devolverFoco && !botao.hidden && !botao.disabled) botao.focus();
        }
        function abrirRelacaoPiloto(origem) {
            var painel = document.getElementById('cfa-relacao');
            origemRelacao = origem === 'topo' ? 'topo' : 'barra';
            var botao = botaoDaRelacao();
            if (!painel || !botao) return;
            document.getElementById('cfa-detalhes').open = true;
            painel.classList.add('cfa-relacao--aberta');
            painel.setAttribute('role', 'dialog');
            painel.setAttribute('aria-modal', 'true');
            botao.setAttribute('aria-expanded', 'true');
            posicionarRelacaoPiloto();
            var alvoFoco = painel.querySelector('.cfa-remover') || painel.querySelector('summary');
            if (alvoFoco) alvoFoco.focus();
        }
        var verSelecaoPiloto = document.getElementById('cfa-ver-selecao');
        var fontesTopoPiloto = document.getElementById('cfa-alvo-fontes');
        var relacaoPiloto = document.getElementById('cfa-relacao');
        if (verSelecaoPiloto && relacaoPiloto) {
            verSelecaoPiloto.addEventListener('click', function () {
                if (relacaoPiloto.classList.contains('cfa-relacao--aberta')) fecharRelacaoPiloto(true); else abrirRelacaoPiloto('barra');
            });
            if (fontesTopoPiloto) {
                fontesTopoPiloto.addEventListener('click', function () {
                    if (relacaoPiloto.classList.contains('cfa-relacao--aberta')) fecharRelacaoPiloto(true); else abrirRelacaoPiloto('topo');
                });
            }
            // O cabeçalho do <details> vira o "fechar" do painel (a lista não recolhe dentro dele).
            relacaoPiloto.querySelector('summary').addEventListener('click', function (e) {
                e.preventDefault();
                fecharRelacaoPiloto(true);
            });
            var aoTeclarRelacao = function (e) {
                if (!relacaoPiloto.classList.contains('cfa-relacao--aberta')) return;
                if (e.key === 'Escape') fecharRelacaoPiloto(true);
                if (e.key === 'Tab') {
                    var itens = Array.prototype.slice.call(relacaoPiloto.querySelectorAll('summary,button:not(:disabled)'));
                    var primeiro = itens[0], ultimo = itens[itens.length - 1];
                    if (e.shiftKey && document.activeElement === primeiro) { e.preventDefault(); ultimo.focus(); }
                    else if (!e.shiftKey && document.activeElement === ultimo) { e.preventDefault(); primeiro.focus(); }
                }
            };
            var aoClicarFora = function (e) {
                if (!relacaoPiloto.classList.contains('cfa-relacao--aberta')) return;
                if (relacaoPiloto.contains(e.target) || verSelecaoPiloto.contains(e.target)) return;
                if (fontesTopoPiloto && fontesTopoPiloto.contains(e.target)) return;
                if (!document.body.contains(e.target)) return; // item removido da lista no próprio clique
                fecharRelacaoPiloto(false);
            };
            var aoRedimensionar = function () {
                if (relacaoPiloto.classList.contains('cfa-relacao--aberta')) posicionarRelacaoPiloto();
            };
            document.addEventListener('keydown', aoTeclarRelacao);
            document.addEventListener('click', aoClicarFora);
            window.addEventListener('resize', aoRedimensionar);
            window.addEventListener('scroll', aoRedimensionar, { passive: true });
            window._cleanupFunctions = window._cleanupFunctions || {};
            window._cleanupFunctions.consultaFontesRelacaoPiloto = function () {
                document.removeEventListener('keydown', aoTeclarRelacao);
                document.removeEventListener('click', aoClicarFora);
                window.removeEventListener('resize', aoRedimensionar);
                window.removeEventListener('scroll', aoRedimensionar);
            };
        }
        var paineis = container.querySelectorAll('[data-etapa-painel]');
        var btnContinuar = document.getElementById('etapa-continuar');
        var btnVoltar = document.getElementById('etapa-voltar');
        var barraAcoes = document.getElementById('etapas-barra');
        var barraInfo = document.getElementById('etapas-barra-info');
        var continuarMotivo = document.getElementById('etapa-continuar-motivo');
        var chipsVazio = document.getElementById('consultas-selecao-vazia');
        var chipsBox = document.getElementById('consultas-selecao-chips');
        var salvarBloco = document.getElementById('salvar-plano-bloco');
        var salvarSlotPiloto = document.getElementById('cfa-salvar-slot');
        if (fluxoPorAlvo && salvarBloco && salvarSlotPiloto) salvarSlotPiloto.appendChild(salvarBloco);
        var avisoCompat = document.getElementById('fontes-compat-aviso');

        // ===== Recorrência (etapa 3) =====
        // O que o servidor sabe e a tela não: quais fontes da seleção podem virar assinatura e
        // quanto custa o CICLO (que é menor que a compra de hoje sempre que há fonte sensível ou
        // que exige dado do alvo). Chega no `calcular-custo` e fica aqui até o próximo cálculo;
        // `null` = ainda não conferido, e nesse caso a tela não promete o segundo número.
        var previewMonitoravel = null;
        var jaMonitorados = jsonData(container, 'jaMonitorados', []);
        // Subconjunto por PLANO legado: esses não são mesclados (escrever `fontes` neles os
        // converteria em à la carte e o ciclo passaria a cobrar por fonte). A frase é outra.
        var jaMonitoradosPorPlano = jsonData(container, 'jaMonitoradosPlano', []);
        // Assinatura da seleção que produziu o `previewMonitoravel` atual — ver `atualizarResumo`.
        var selecaoDoPreviewMonitoravel = null;
        // Os campos do filtro (`#consulta-filtro-*`, `#consultas-filtro-vazio`) são lidos pelo
        // módulo do catálogo, não daqui.

        function jsonData(el, nome, fallback) {
            try { return JSON.parse((el && el.dataset[nome]) || JSON.stringify(fallback)); } catch (e) { return fallback; }
        }

        // Aviso da tela, no lugar do window.alert. Mensagem no formato "Frase: a, b, c." vira
        // frase + lista com marcador — quatro campos faltando em linha corrida é um parágrafo que
        // o usuário atravessa sem identificar nenhum dos inputs.
        var avisoBox = document.getElementById('modal-aviso');
        var AVISO_TONS = {
            alerta: { fundo: '#fffbeb', cor: '#b45309', path: 'M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z' },
            sucesso: { fundo: '#ecfdf5', cor: '#047857', path: 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z' }
        };
        function mostrarAviso(mensagem, titulo, tom) {
            var texto = document.getElementById('modal-aviso-texto');
            var lista = document.getElementById('modal-aviso-lista');
            var tit = document.getElementById('modal-aviso-titulo');
            if (!avisoBox || !texto || !lista) { window.alert(mensagem); return; }

            if (tit) tit.textContent = titulo || 'Não foi possível continuar';

            // Ícone segue o tom: triângulo âmbar avisa que algo travou, check verde confirma. O
            // mesmo triângulo em cima de "Pronto" faria toda confirmação parecer erro.
            var estilo = AVISO_TONS[tom] || AVISO_TONS.alerta;
            var icone = document.getElementById('modal-aviso-icone');
            var svg = document.getElementById('modal-aviso-svg');
            var path = document.getElementById('modal-aviso-path');
            if (icone) icone.style.backgroundColor = estilo.fundo;
            if (svg) svg.style.color = estilo.cor;
            if (path) path.setAttribute('d', estilo.path);
            lista.innerHTML = '';
            lista.classList.add('hidden');

            var corte = String(mensagem).indexOf(':');
            var itens = corte === -1 ? [] : String(mensagem).slice(corte + 1).replace(/\.\s*$/, '')
                .split(',').map(function (s) { return s.trim(); }).filter(Boolean);

            if (itens.length > 1) {
                texto.textContent = String(mensagem).slice(0, corte) + ':';
                itens.forEach(function (item) {
                    var li = document.createElement('li');
                    li.className = 'flex items-start gap-1.5 text-sm font-semibold text-gray-800';
                    var ponto = document.createElement('span');
                    ponto.textContent = '•';
                    ponto.style.color = 'var(--ui-tint-amber-text)';
                    var nome = document.createElement('span');
                    nome.textContent = item;
                    li.appendChild(ponto);
                    li.appendChild(nome);
                    lista.appendChild(li);
                });
                lista.classList.remove('hidden');
            } else {
                texto.textContent = mensagem;
            }

            avisoBox.classList.remove('hidden');
        }
        function fecharAviso() { if (avisoBox) avisoBox.classList.add('hidden'); }
        var avisoOk = document.getElementById('modal-aviso-ok');
        if (avisoOk) avisoOk.addEventListener('click', fecharAviso);
        var avisoBackdrop = document.getElementById('modal-aviso-backdrop');
        if (avisoBackdrop) avisoBackdrop.addEventListener('click', fecharAviso);
        // Esc fecha só o aviso: ele está por cima do modal de consultas, e fechar os dois de uma
        // tecla apagaria a seleção que o usuário acabou de montar.
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && avisoBox && !avisoBox.classList.contains('hidden')) {
                e.stopPropagation();
                fecharAviso();
            }
        }, true);

        function tiposAlvos() {
            return Object.keys(alvos).map(function (chave) { return alvos[chave].tipoPessoa; })
                .filter(function (tipo, i, arr) { return tipo && arr.indexOf(tipo) === i; });
        }

        // `some`, não `every`: a fonte que serve UM dos tipos presentes tem trabalho a fazer no
        // lote. Com `every`, bastava um CPF no carrinho para toda fonte PJ-only sair da vitrine —
        // e um CNPJ para as PF-only ficarem inalcançáveis. A unidade da decisão é o par
        // (fonte, alvo): docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md.
        function fonteAceitaAlvos(cb) {
            var tipos = tiposAlvos();
            if (!tipos.length) return true;
            var aceitos = jsonData(cb, 'tiposPessoa', ['PJ']);
            return tipos.some(function (tipo) { return aceitos.indexOf(tipo) !== -1; });
        }

        // Quantos dos alvos selecionados esta fonte atende, pelo contrato OPERACIONAL da classe.
        function alvosAtendidosPor(operacionais) {
            var n = 0;
            Object.keys(alvos).forEach(function (chave) {
                if (operacionais.indexOf(alvos[chave].tipoPessoa) !== -1) n++;
            });
            return n;
        }

        // Espelho INFORMATIVO da cobertura: com consultas já escolhidas, diz quais delas não vão
        // rodar num documento deste tipo. Continua distinguindo fora do escopo da fonte (nunca vai
        // atender esse tipo) × em manutenção (atende, está parada agora). Devolve null quando
        // todas as marcadas atendem o tipo.
        //
        // 🔴 NÃO trava mais o alvo. Enquanto travava, o resultado dependia da ORDEM dos cliques:
        // marcar a fonte antes do alvo bloqueava o alvo, e marcar o alvo antes da fonte desmarcava
        // a fonte — dois caminhos, dois conjuntos, nenhum aviso de que havia diferença. Hoje cada
        // par (fonte, alvo) decide sozinho, e o que não se aplica só não é cobrado.
        function avisoTipoAlvo(tipoPessoa) {
            var foraEscopo = [];
            var manutencao = [];
            fontesMarcadas().forEach(function (cb) {
                var label = cb.closest('label.fonte-opt');
                var operacionais = jsonData(label || cb, 'tiposPessoa', ['PJ']);
                if (operacionais.indexOf(tipoPessoa) !== -1) return;
                var planejados = jsonData(label || cb, 'tiposPlanejados', operacionais);
                var nome = cb.dataset.nome || cb.value;
                if (planejados.indexOf(tipoPessoa) !== -1) manutencao.push(nome);
                else foraEscopo.push(nome);
            });
            if (!foraEscopo.length && !manutencao.length) return null;

            var doc = tipoPessoa === 'PF' ? 'CPF' : 'CNPJ';
            var partes = [];
            if (foraEscopo.length) partes.push(doc + ' não é aceito por: ' + foraEscopo.join(', '));
            if (manutencao.length) partes.push(doc + ' em manutenção em: ' + manutencao.join(', '));
            return partes.join(' · ') + '. Essas consultas não rodam neste documento e não são cobradas por ele.';
        }

        // Alguma consulta marcada roda num documento deste tipo? É o gate de SELEÇÃO do alvo:
        // com a resposta `false`, escolher esse CPF/CNPJ montaria um lote que não executa nada.
        function algumaFonteMarcadaAceita(tipoPessoa) {
            return fontesMarcadas().some(function (cb) {
                var label = cb.closest('label.fonte-opt');
                return jsonData(label || cb, 'tiposPessoa', ['PJ']).indexOf(tipoPessoa) !== -1;
            });
        }

        // A MESMA informação em uma frase de meia linha, para a lista. O texto completo (com o
        // nome de cada consulta) tem duas linhas e é idêntico em todas as linhas do mesmo tipo de
        // documento: repetido em 100 alvos, ele virava a cor dominante da tela e escondia os
        // nomes, que são o que se procura ali. Na lista fica o número; o texto inteiro vai para o
        // `title` e continua inteiro na ficha do alvo selecionado.
        function avisoTipoAlvoCurto(tipoPessoa) {
            var n = 0;
            fontesMarcadas().forEach(function (cb) {
                var label = cb.closest('label.fonte-opt');
                var operacionais = jsonData(label || cb, 'tiposPessoa', ['PJ']);
                if (operacionais.indexOf(tipoPessoa) === -1) n++;
            });
            if (!n) return null;

            // Só o número e o documento. A frase inteira ("1 consulta não roda em CPF · 1 consulta
            // não roda em CNPJ — elas não são cobradas nesses alvos") repetia a mesma construção
            // duas vezes numa faixa que é ressalva, não aviso: quem lê precisa do número e de onde,
            // e o resto está no `title` e no card de cada consulta.
            return n + ' em ' + (tipoPessoa === 'PF' ? 'CPF' : 'CNPJ');
        }

        // Ficha de parâmetros VIVA, por alvo: `chave do alvo => repintar`. O valor digitado num
        // requisito não passa por `renderSelecionados` (ele recria o DOM e mataria o foco no meio
        // da digitação), então sem este registro a ficha continuaria dizendo "Falta preencher"
        // depois de o campo já ter sido preenchido. Repovoado a cada render.
        var blocosParametros = {};

        // Pintor VIVO da ficha, por alvo: `chave do alvo => repintar a ficha inteira`.
        //
        // 🔴 Existe por causa de uma corrida real, e não por elegância. `montarFichaAlvo` dispara um
        // GET e repinta no `then`. Entre o disparo e a resposta o `renderSelecionados` roda de novo
        // (escolher o alvo já provoca dois: o do clique e o do `carregarAlvos`), e o `box` daquele
        // primeiro render vira lixo desconectado. O `then` antigo repintava esse `box` morto e —
        // pior — reescrevia `blocosParametros[chave]` apontando para ele: a partir daí a ficha de
        // parâmetros na tela nunca mais respondia à tecla, e só voltava a acordar quando o usuário
        // mexia numa consulta (que refaz o DOM inteiro).
        //
        // Com o registro, o `then` repinta quem está NA TELA agora, não quem ele mesmo criou.
        var pintoresFicha = {};

        // Cada linha de alvo renderizada registra aqui o próprio re-avaliador de estado: mudar a
        // seleção de consultas trava/libera as linhas JÁ na tela, sem refazer a busca.
        var linhasAtualizaveis = [];

        function atualizarLinhasAlvos() {
            linhasAtualizaveis.forEach(function (aplicar) { aplicar(); });
            sincronizarAvisoTipos();
        }

        // "Quais consultas não rodam neste tipo de documento" é resposta da SELEÇÃO, não de cada
        // pessoa: só existem CPF e CNPJ, e a frase é idêntica em todas as linhas do mesmo tipo.
        // Repetida em cem linhas, ela virava a cor dominante da lista e disputava com o nome, que
        // é o que se procura ali. Aqui ela é dita uma vez, acima da lista; o texto completo (com
        // o nome de cada consulta) fica no `title` desta faixa e no `title` de cada linha.
        function sincronizarAvisoTipos() {
            var faixa = document.getElementById('fontes-tipo-aviso');
            if (!faixa) return;
            var partes = [];
            var completos = [];
            ['PF', 'PJ'].forEach(function (tipoPessoa) {
                var curto = avisoTipoAlvoCurto(tipoPessoa);
                if (!curto) return;
                partes.push(curto);
                completos.push(avisoTipoAlvo(tipoPessoa));
            });
            // O FATO em tinta forte, a consequência em tinta fraca: quem varre a lista precisa
            // ler "3 consultas não rodam em CNPJ" de relance, e só quem parar precisa do resto.
            var fato = document.getElementById('fontes-tipo-aviso-fato');
            var nota = document.getElementById('fontes-tipo-aviso-nota');
            var doc = tipoFiltradoPelasFontes === 'PF' ? 'CPF' : 'CNPJ';
            // "Não roda em: 1 em CPF · 1 em CNPJ" — o rótulo é dito uma vez e os números seguem.
            if (fato) fato.textContent = partes.length ? 'Não roda em: ' + partes.join(' · ') : '';
            if (nota) {
                // O que sobra da frase longa é a única parte que decide alguma coisa: se vai pagar.
                nota.textContent = partes.length
                    ? (' · sem cobrança' + (tipoFiltradoPelasFontes ? ' · só ' + doc + ' na lista' : ''))
                    : '';
            }
            faixa.title = completos.join(' ');
            faixa.classList.toggle('hidden', !partes.length);
        }

        // Requisitos de ALVO e de PESSOA FÍSICA (rótulo, tipo de input, máscara, janela das datas)
        // moram em `public/js/campos-consulta.js`, carregado pelo layout. Esta tela e a fase 2 do
        // drawer do canvas de investigação desenham o MESMO formulário — duas cópias divergiriam
        // numa máscara ou num rótulo, e parâmetro fora de formato volta 606/607 FATURADO da origem.
        // Acrescentar fonte que peça campo novo = 1 linha lá + 1 no validador do controller.
        var REGISTRO_CAMPOS = window.CamposConsulta;
        var UFS = REGISTRO_CAMPOS.UFS;
        // Fontes que perguntam "em quais estados?" e por isso fatiam o lote por UF. Lista do
        // BACKEND (`CndEstadualMultiUf::CHAVES`, servida em `#cnd-multiuf-chaves`): escrevê-la à
        // mão aqui foi o que deixou a CND própria com card e sem seletor de estado. O fallback
        // mantém a revenda funcionando caso a tag falte numa tela que inclua só o catálogo.
        var CND_MULTI_CHAVES = (function () {
            try {
                var bruto = JSON.parse(document.getElementById('cnd-multiuf-chaves').textContent);
                if (Array.isArray(bruto) && bruto.length) return bruto;
            } catch (e) {}
            return ['cnd_estadual'];
        })();
        var MASCARAS = REGISTRO_CAMPOS.MASCARAS;
        var CAMPOS_ALVO = REGISTRO_CAMPOS.CAMPOS_ALVO;
        var CHAVES_CAMPO_ALVO = REGISTRO_CAMPOS.CHAVES_CAMPO_ALVO;
        var CAMPOS_PF = REGISTRO_CAMPOS.CAMPOS_PF;
        var DATA_MINIMA = REGISTRO_CAMPOS.DATA_MINIMA;
        var dataHojeIso = REGISTRO_CAMPOS.dataHojeIso;
        var dataCivilValida = REGISTRO_CAMPOS.dataCivilValida;

        // Municípios com cartório de registro de imóveis no ONR, por UF. Carregado sob demanda e
        // guardado na sessão da página — a lista é pública e praticamente estática.
        //
        // Por que existe: o município é o do CARTÓRIO e vai como TEXTO para o portal. Digitado
        // errado, a cotação não acha nada e a fonte fica indisponível — e antes do gate de preço
        // isso só aparecia depois de o cliente ter pagado. Escolher de uma lista mata a classe
        // inteira de erro.
        // 🔴 A chave é UF + FONTE, não a UF sozinha: a cobertura do ONR muda por serviço. A certidão
        // de inteiro teor alcança 257 municípios (17 UFs) que não oferecem visualização de matrícula
        // — no Amapá são 14 dos 15, Macapá entre eles. Com uma lista só, quem pedia certidão via o
        // campo marcado em vermelho ("sem cartório cadastrado") num município que o portal atende.
        var municipiosPorUf = {};
        // Requisições em voo, pela mesma chave. Sem isto, `input` e `change` do mesmo select
        // disparavam DUAS buscas da mesma lista antes de qualquer resposta chegar — e o endpoint é
        // `throttle:60,1` porque cada miss é uma raspagem de 5 postbacks no portal do ONR.
        var municipiosEmVoo = {};
        /**
         * Qual lista de municípios vale para conferir o campo.
         *
         * Com os DOIS documentos marcados vale a MENOR (a da matrícula, que é subconjunto da
         * certidão): validar contra a maior deixava o campo verde num município que só emite
         * certidão, e a metade "matrícula" do pedido era recusada depois do checkout, sem aviso.
         * Sem nada marcado vale a maior, que não marca município válido como inexistente.
         */
        function fonteDaListaCartorio() {
            var marcadas = fontesMarcadas().map(function (cb) { return cb.value; });

            if (marcadas.indexOf('registradores_matricula') !== -1) {
                return 'registradores_matricula';
            }

            return fonteCartorioSelecionada() || 'registradores_certidao';
        }
        // Municípios do IBGE por UF, para o "Município da consulta". Arquivo estático no servidor
        // (`App\Support\MunicipiosIbge`): carrega uma vez por UF e fica na sessão da página.
        var municipiosIbgePorUf = {};
        var municipiosIbgeEmVoo = {};
        function carregarMunicipiosIbge(uf, aoTer) {
            if (municipiosIbgePorUf[uf]) { aoTer(municipiosIbgePorUf[uf]); return; }
            if (municipiosIbgeEmVoo[uf]) { municipiosIbgeEmVoo[uf].push(aoTer); return; }
            municipiosIbgeEmVoo[uf] = [aoTer];
            var entregar = function (lista) {
                var fila = municipiosIbgeEmVoo[uf] || [];
                delete municipiosIbgeEmVoo[uf];
                fila.forEach(function (fn) { fn(lista); });
            };
            fetch('/app/consulta/nova/fontes/municipios?uf=' + encodeURIComponent(uf), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    var lista = (d && d.municipios) || [];
                    if (lista.length) municipiosIbgePorUf[uf] = lista;
                    entregar(lista.length ? lista : null);
                })
                .catch(function () { entregar(null); });
        }

        /**
         * Campo de município com painel de escolha — a peça nasceu no município do cartório (lista
         * do ONR) e serve também ao "Município da consulta" (lista do IBGE). `origem` diz de onde
         * vem a lista: `nomes(uf)` lê o cache, `carregar(uf, aoTer)` busca (aoTer(null) = falhou),
         * `uf()` dá a UF quando não há campo de UF ao lado, e `avisoInexistente` é o texto do
         * nome fora da lista.
         */
        function montarPainelMunicipio(mun, ufCampo, origem) {
            mun.input.setAttribute('autocomplete', 'off');
            mun.input.setAttribute('role', 'combobox');
            mun.wrap.style.position = 'relative';

            var painel = document.createElement('div');
            // `municipio-painel`: o CSS do celular engorda as opções — 24px de linha é
            // alvo de mouse, e errar o município aqui protocola no cartório errado.
            painel.className = 'municipio-painel absolute left-0 right-0 z-30 hidden max-h-52 overflow-y-auto '
                + 'rounded border border-gray-300 bg-white text-sm shadow-lg';
            // O wrap é um `<label>`: clicar dentro dele devolve o foco ao input e
            // reabriria o painel logo depois de escolher. O default morre aqui.
            painel.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); });
            mun.wrap.appendChild(painel);

            var visiveis = [];
            var ativo = -1;
            // Escolher dispara um `input` sintético (para cotar o preço). Sem esta
            // trava, o próprio handler de `input` reabria o painel logo depois de
            // fechá-lo: clicava na opção e a lista voltava por cima do campo.
            var escolhendo = false;

            function ufAtual() {
                return String((ufCampo ? ufCampo.input.value : origem.uf()) || '').toUpperCase();
            }

            function nomesDaUf() {
                return origem.nomes(ufAtual()) || [];
            }

            function fechar() {
                painel.classList.add('hidden');
                ativo = -1;
            }

            function pintar() {
                Array.prototype.forEach.call(painel.children, function (el, i) {
                    el.style.background = i === ativo ? '#f3f4f6' : '';
                });
            }

            function escolher(nome) {
                escolhendo = true;
                mun.input.value = nome;
                fechar();
                // Evento sintético: quem cota o preço e quem monta o payload escutam
                // `input`. Sem disparar, escolher da lista não aqueceria a cotação e o
                // usuário levaria a espera de ~9s no clique do Executar.
                mun.input.dispatchEvent(new Event('input', { bubbles: true }));
                escolhendo = false;
                conferir();
            }

            function abrir(filtro) {
                // Painel só aparece sob o campo que está com o foco: `input` sintético
                // (limpeza na troca de UF) não pode abrir lista em campo que ninguém
                // está usando.
                if (document.activeElement !== mun.input) return;

                var nomes = nomesDaUf();
                if (!nomes.length) {
                    fechar();
                    return;
                }

                var alvo = normalizarBusca(filtro || '');
                visiveis = alvo === ''
                    ? nomes
                    : nomes.filter(function (n) { return normalizarBusca(n).indexOf(alvo) !== -1; });

                painel.innerHTML = '';
                if (!visiveis.length) {
                    fechar();
                    return;
                }

                visiveis.forEach(function (nome) {
                    var op = document.createElement('div');
                    op.className = 'cursor-pointer px-2 py-1 hover:bg-gray-100';
                    op.textContent = nome;
                    // `mousedown`, não `click`: o clique só chega depois do `blur`, que
                    // já teria fechado o painel — a opção nunca seria selecionável.
                    op.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        escolher(nome);
                    });
                    painel.appendChild(op);
                });

                ativo = -1;
                // Ancorado no input, não no wrap: o rótulo em cima e o aviso embaixo
                // mudam de altura, e o painel ficava sobrando ou cobrindo o campo.
                painel.style.top = (mun.input.offsetTop + mun.input.offsetHeight + 2) + 'px';
                painel.classList.remove('hidden');
            }

            // Ao focar/clicar num campo JÁ preenchido, mostra a lista inteira: filtrar
            // pelo nome completo devolveria uma opção só — a que já está lá — e o painel
            // viraria enfeite justamente para quem quer TROCAR de município.
            function abrirParaFoco() {
                var digitado = normalizarBusca(mun.input.value);
                var exato = digitado !== '' && nomesDaUf().some(function (n) { return normalizarBusca(n) === digitado; });
                abrir(exato ? '' : mun.input.value);
            }

            function conferir() {
                var nomes = nomesDaUf();
                var digitado = normalizarBusca(mun.input.value);
                // Sem lista carregada ou campo vazio não há o que afirmar — silêncio é
                // melhor que um alerta que o usuário não sabe como resolver.
                if (!nomes.length || digitado === '') {
                    mun.erro.classList.add('hidden');
                    mun.input.style.borderColor = '';
                    return;
                }

                var existe = nomes.some(function (n) { return normalizarBusca(n) === digitado; });
                mun.erro.textContent = existe ? '' : origem.avisoInexistente;
                mun.erro.classList.toggle('hidden', existe);
                mun.input.style.borderColor = existe ? '' : 'var(--ui-tint-amber-border)';
            }

            function recarregar(trocaDeUf) {
                var uf = ufAtual();
                mun.input.placeholder = uf.length === 2 ? 'Clique para ver os municípios' : 'Escolha a UF primeiro';
                if (uf.length !== 2) {
                    fechar();
                    return;
                }
                origem.carregar(uf, function (nomes) {
                    // Trocou a UF e o município que estava lá não existe na nova: limpa.
                    // Deixar "Taquaritinga" com a UF em MG cota o cartório errado, e o
                    // emolumento do cartório errado não volta.
                    //
                    // `nomes === null` = a busca falhou. Aí NÃO dá para dizer se o
                    // município pertence à UF nova — e, na dúvida, limpar é o lado
                    // seguro: campo vazio trava a cotação, campo errado protocola no
                    // cartório errado.
                    var digitado = normalizarBusca(mun.input.value);
                    var pertence = nomes === null
                        ? digitado === ''
                        : (digitado === '' || nomes.some(function (n) { return normalizarBusca(n) === digitado; }));
                    if (trocaDeUf && !pertence) {
                        escolhendo = true;
                        mun.input.value = '';
                        mun.input.dispatchEvent(new Event('input', { bubbles: true }));
                        escolhendo = false;
                    }
                    conferir();
                    if (document.activeElement === mun.input) abrirParaFoco();
                });
            }

            mun.input.addEventListener('focus', abrirParaFoco);
            mun.input.addEventListener('click', abrirParaFoco);
            mun.input.addEventListener('input', function () { if (!escolhendo) abrir(mun.input.value); });
            mun.input.addEventListener('blur', function () { fechar(); conferir(); });
            mun.input.addEventListener('change', conferir);

            mun.input.addEventListener('keydown', function (e) {
                if (painel.classList.contains('hidden')) {
                    if (e.key === 'ArrowDown') abrir('');
                    return;
                }
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    ativo += e.key === 'ArrowDown' ? 1 : -1;
                    if (ativo < 0) ativo = visiveis.length - 1;
                    if (ativo >= visiveis.length) ativo = 0;
                    pintar();
                    if (painel.children[ativo]) painel.children[ativo].scrollIntoView({ block: 'nearest' });
                } else if (e.key === 'Enter' && ativo >= 0) {
                    e.preventDefault();
                    escolher(visiveis[ativo]);
                } else if (e.key === 'Escape') {
                    fechar();
                }
            });

            if (ufCampo) {
                ufCampo.input.addEventListener('input', function () { recarregar(true); });
                ufCampo.input.addEventListener('change', function () { recarregar(true); });
            }
            recarregar(false);
        }

        function chaveMunicipios(uf) {
            return uf + '|' + fonteDaListaCartorio();
        }
        function carregarMunicipiosCartorio(uf, aoTer) {
            if (!uf || uf.length !== 2) return;
            var chave = chaveMunicipios(uf);
            if (municipiosPorUf[chave]) { aoTer(municipiosPorUf[chave]); return; }
            if (municipiosEmVoo[chave]) { municipiosEmVoo[chave].push(aoTer); return; }
            municipiosEmVoo[chave] = [aoTer];

            fetch('/app/consulta/nova/fontes/municipios-cartorio?uf=' + encodeURIComponent(uf)
                + '&fonte=' + encodeURIComponent(fonteDaListaCartorio()), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); })
                .then(function (d) {
                    var lista = (d && d.municipios) || [];
                    var fila = municipiosEmVoo[chave] || [];
                    delete municipiosEmVoo[chave];

                    // 🔴 Só CACHEIA lista não vazia. Um 429 do `throttle:60,1` ou um JSON de erro
                    // devolvem `[]`, e array vazio é truthy: ficava cacheado e o painel nunca mais
                    // abria naquela UF na sessão, com o placeholder mentindo "Clique para ver os
                    // municípios". Sem cache, a próxima tentativa refaz a busca.
                    if (lista.length) municipiosPorUf[chave] = lista;

                    fila.forEach(function (cb) { cb(lista); });
                })
                // 🔴 A fila TAMBÉM é chamada no erro, com lista vazia. Antes ela era descartada, e
                // quem dependia do callback nunca rodava — inclusive a limpeza do município ao
                // trocar de UF: "Taquaritinga" sobrevivia com a UF em MG e a cotação saía para o
                // cartório errado, cujo emolumento não volta. Sem lista o campo vira texto livre e
                // o gate de preço no servidor segue impedindo a venda sem cotação.
                .catch(function () {
                    var fila = municipiosEmVoo[chave] || [];
                    delete municipiosEmVoo[chave];
                    fila.forEach(function (cb) { cb(null); });
                });
        }

        // Qual documento de cartório está selecionado, para a prévia cotar o preço CERTO.
        //
        // Visualização e certidão de inteiro teor pedem os mesmos 4 campos do imóvel, mas saem do
        // mesmo cartório por emolumentos bem diferentes (R$ 23,08 × R$ 76,98 em Taquaritinga). A
        // prévia é por ALVO, não por fonte, então precisa escolher — e escolhe a MAIS CARA das
        // marcadas: prometer a mais barata é a versão do bug do lote #297, em que a tela dizia um
        // número e o saldo pagava outro.
        var FONTES_CARTORIO = ['registradores_certidao', 'registradores_matricula'];

        function fonteCartorioSelecionada() {
            var marcadas = fontesMarcadas().map(function (cb) { return cb.value; });

            for (var i = 0; i < FONTES_CARTORIO.length; i++) {
                if (marcadas.indexOf(FONTES_CARTORIO[i]) !== -1) return FONTES_CARTORIO[i];
            }

            return null;
        }

        // Sequência do POST de custo: a resposta mais recente é a única que vale. Ver a guarda no
        // `.then()` — sem ela, um `422` de estado intermediário chegando atrasado trava o Executar.
        var seqCalcularCusto = 0;

        // Campos que ESTE alvo precisa ter — só das consultas que rodam NELE.
        //
        // 🔴 A união das exigências de TODAS as marcadas (o que isto fazia) é o mesmo colapso que a
        // matriz desfez no backend, de novo: marcar `cadastro_pf` (exige nascimento) junto de uma
        // fonte PJ travava a etapa 3 dos alvos CNPJ por um campo que nenhuma consulta pede deles.
        // Ver docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md.
        function requisitosDoAlvo(alvo) {
            var reqs = [];
            var junta = function (lista) {
                lista.forEach(function (campo) { if (reqs.indexOf(campo) === -1) reqs.push(campo); });
            };
            fontesMarcadas().forEach(function (cb) {
                if (jsonData(cb, 'tiposPessoa', []).indexOf(alvo.tipoPessoa) === -1) return;
                // Com o seletor de estados aberto, a UF da fonte VEM DELE — o lote é fatiado por
                // estado e cada fatia recebe o seu. Continuar cobrando o campo `uf` da ficha faria
                // a tela exigir a sede do alvo para um pedido que é justamente "a CND de outro
                // estado". Fora do fluxo por alvo não há seletor, e aí o campo segue obrigatório.
                var reqsAlvo = jsonData(cb, 'requisitosAlvo', []);
                if (CND_MULTI_CHAVES.indexOf(cb.value) !== -1 && cndMultiAtiva(alvo)) {
                    reqsAlvo = reqsAlvo.filter(function (campo) { return campo !== 'uf'; });
                }
                junta(reqsAlvo);
                if (alvo.tipoPessoa === 'PF') junta(jsonData(cb, 'requisitosPf', []));

                // Município que deixa de ser escopo e vira obrigatório: CND Municipal em qualquer
                // UF, CEAT só em SP (TRT2 × TRT15). Em branco a fonte saía "não se aplica" depois de
                // a consulta rodar — lote 748. Ver `EscopoConsulta::MUNICIPIO_OBRIGATORIO`.
                var ufsMunicipio = jsonData(cb, 'municipioObrigatorio', null);
                if (ufsMunicipio !== null) {
                    var ufAlvo = String(((alvo.dadosPf || {}).uf) || alvo.uf || '').toUpperCase();
                    if (ufsMunicipio.length === 0 || ufsMunicipio.indexOf(ufAlvo) !== -1) junta(['municipio']);
                }
            });

            return reqs;
        }

        /**
         * Grupos alternativos de documento de identidade (RG × CIN) que as fontes marcadas pedem
         * PARA ESTE ALVO — espelha `advocacia.requisitos_pf_alternativos`. `requisitosDoAlvo` não
         * enxerga isto de propósito: é uma lista E, e RG×CIN é um OU exclusivo que uma lista única
         * não expressa (por isso o campo nunca aparecia na tela — buraco do lote 704, 2026-09-21).
         *
         * União de TODOS os grupos das fontes marcadas — não deduplicada por conteúdo, porque cada
         * fonte pode exigir um ramo diferente (RG sozinho no TJSP, RG completo no atestado da
         * SSP-SP) e a tela precisa desenhar o campo que falta pra CADA uma.
         *
         * @return {Array<Array<string>>}
         */
        function gruposDocumentoDoAlvo(alvo) {
            if (alvo.tipoPessoa !== 'PF') return [];
            var grupos = [];
            fontesMarcadas().forEach(function (cb) {
                if (jsonData(cb, 'tiposPessoa', []).indexOf('PF') === -1) return;
                jsonData(cb, 'requisitosPfAlternativos', []).forEach(function (grupo) {
                    grupos.push(grupo);
                });
            });

            return grupos;
        }

        /**
         * Nomes das fontes marcadas cujo grupo de documento este alvo AINDA não satisfaz — cada
         * fonte julgada pelo SEU PRÓPRIO grupo, nunca pela união (marcar TJSP + antecedentes_sp e
         * preencher só `rg` satisfaz o TJSP, mas não dispensa o RG completo do atestado). Vazio =
         * satisfeito (nenhuma fonte marcada exige, ou todas já têm um ramo completo).
         */
        function fontesComDocumentoPendente(alvo) {
            if (alvo.tipoPessoa !== 'PF') return [];
            var dados = alvo.dadosPf || {};
            var nomes = [];

            fontesMarcadas().forEach(function (cb) {
                if (jsonData(cb, 'tiposPessoa', []).indexOf('PF') === -1) return;
                var grupos = jsonData(cb, 'requisitosPfAlternativos', []);
                if (!grupos.length) return;

                var satisfeito = grupos.some(function (grupo) {
                    return grupo.every(function (campo) { return String(dados[campo] || '').trim() !== ''; });
                });
                if (satisfeito) return;

                var nome = cb.dataset.nome || cb.value;
                if (nomes.indexOf(nome) === -1) nomes.push(nome);
            });

            return nomes;
        }

        /** Mesma regra do backend (`AplicabilidadeMatriz::documentoIdentidadeSatisfeito`). */
        function documentoIdentidadeSatisfeito(alvo) {
            return fontesComDocumentoPendente(alvo).length === 0;
        }

        function ambientalPJ(alvo) {
            return alvo.tipoPessoa === 'PJ' && fontesMarcadas().some(function (cb) {
                return cb.value === 'ambiental_documento';
            });
        }

        function abrangenciaAmbiental(alvo) {
            return alvo.dadosPf && alvo.dadosPf.cnpj_abrangencia === 'estabelecimento' ? 'estabelecimento' : 'raiz';
        }

        function seletorAmbiental(alvo) {
            var label = document.createElement('label');
            label.className = 'mt-2 block text-sm font-medium';
            label.textContent = 'Embargos e autuações ambientais';
            var select = document.createElement('select');
            select.className = 'mt-1 block w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-base focus:ring-2';
            select.dataset.campo = 'cnpj_abrangencia';
            select.add(new Option('Todos os estabelecimentos', 'raiz'));
            select.add(new Option('Só este CNPJ', 'estabelecimento'));
            select.value = abrangenciaAmbiental(alvo);
            select.addEventListener('change', function () {
                alvo.dadosPf.cnpj_abrangencia = select.value;
                guardarDadosDoPiloto();
                atualizarResumo();
            });
            label.appendChild(select);

            return label;
        }

        /**
         * Campos de "onde consultar" que as fontes marcadas honram, para ESTE alvo.
         *
         * Espelha `requisitosDoAlvo` — inclusive o recorte por tipo de pessoa, para uma fonte PJ
         * não pedir escopo num alvo CPF —, mas o resultado NÃO trava o Executar: escopo em branco
         * é o caso normal (vale o cadastro). Quem bloqueia continua sendo só `requisitosDoAlvo`.
         */
        function cndMultiAtiva(alvo) {
            return fluxoPorAlvo && !monitoramentoPorAlvo && fontesMarcadas().some(function (cb) {
                return CND_MULTI_CHAVES.indexOf(cb.value) !== -1 && jsonData(cb, 'tiposPessoa', []).indexOf(alvo.tipoPessoa) !== -1;
            });
        }

        /**
         * Cobertura por estado publicada pelo catálogo (`#mapa-uf-cobertura`, a mesma tabela que o
         * mapa do card pinta e que o gate do backend consulta). Lida uma vez.
         */
        var coberturaUfMemo = null;
        function coberturaUfTabela() {
            if (coberturaUfMemo === null) {
                try { coberturaUfMemo = JSON.parse(document.getElementById('mapa-uf-cobertura').textContent); }
                catch (e) { coberturaUfMemo = {}; }
            }
            return coberturaUfMemo;
        }

        /**
         * Estados que o seletor pode oferecer para ESTE alvo: a UNIÃO dos atendidos por cada CND
         * marcada.
         *
         * União, não interseção: com as duas CNDs marcadas, um estado que só a revenda cobre
         * continua sendo compra legítima — a própria simplesmente não roda lá, e o backend já
         * exclui POR CHAVE. Interseção esconderia estados que o usuário pode comprar.
         *
         * 🔴 Só `disponivel`. "Em homologação" tem caminho medido e não emite sozinho: oferecer
         * seria vender o que o gate recusa depois, que era o que acontecia quando a lista era as
         * 27 fixas. Sem tabela (tela que inclua a grade sem o mapa) cai nas 27 e quem barra segue
         * sendo o backend.
         */
        function ufsPermitidasCnd(alvo) {
            var tabela = coberturaUfTabela();
            var marcadas = fontesMarcadas().filter(function (cb) {
                return CND_MULTI_CHAVES.indexOf(cb.value) !== -1
                    && jsonData(cb, 'tiposPessoa', []).indexOf(alvo.tipoPessoa) !== -1;
            });
            var conhecidas = marcadas.filter(function (cb) { return tabela[cb.value]; });
            if (!conhecidas.length) return UFS.slice();
            var permitidas = {};
            conhecidas.forEach(function (cb) {
                var ufs = tabela[cb.value].ufs || {};
                Object.keys(ufs).forEach(function (uf) {
                    if ((ufs[uf] || {}).e === 'd') permitidas[uf] = true;
                });
            });
            return UFS.filter(function (uf) { return permitidas[uf]; });
        }

        /**
         * Tira da seleção o estado que deixou de ser oferecido — trocar a CND marcada muda a lista.
         * Sem isto, marcar as 27 com a revenda e depois deixar só a própria mandava 18 estados que
         * o backend devolve em 422, com o usuário sem ver o que ficou errado.
         */
        function podarUfsCnd(alvo) {
            if (!alvo || !alvo.dadosPf || !Array.isArray(alvo.dadosPf.cnd_estadual_ufs)) return false;
            var permitidas = ufsPermitidasCnd(alvo);
            var antes = alvo.dadosPf.cnd_estadual_ufs;
            var depois = antes.filter(function (uf) { return permitidas.indexOf(uf) !== -1; });
            if (depois.length === antes.length) return false;
            alvo.dadosPf.cnd_estadual_ufs = depois;
            return true;
        }

        function montarCndUfs(a, chave, noModal) {
            var permitidasUf = ufsPermitidasCnd(a);
            podarUfsCnd(a);
            var caixa = document.createElement('section');
            caixa.className = 'cnd-ufs';
            var titulo = document.createElement('h3');
            titulo.textContent = 'Em quais estados consultar a CND?';
            caixa.appendChild(titulo);
            var ajuda = document.createElement('p');
            ajuda.textContent = permitidasUf.length === UFS.length
                ? 'Selecione uma ou várias UFs, inclusive fora da sede. As demais consultas mantêm seu próprio local.'
                : 'A lista traz apenas os estados atendidos pelas CNDs marcadas (' + permitidasUf.length + ' de 27). As demais consultas mantêm seu próprio local.';
            caixa.appendChild(ajuda);
            var resumo = document.createElement('div');
            resumo.className = 'cnd-ufs__resumo';
            resumo.setAttribute('aria-live', 'polite');
            function pintarResumo() {
                var ufs = a.dadosPf.cnd_estadual_ufs || [];
                resumo.textContent = ufs.length ? ufs.length + (ufs.length === 1 ? ' UF selecionada: ' : ' UFs selecionadas: ') + ufs.join(' · ') : 'Nenhuma UF selecionada.';
            }
            pintarResumo();
            if (!noModal) {
                caixa.appendChild(resumo);
                var editar = document.createElement('button');
                editar.type = 'button'; editar.textContent = 'Escolher estados';
                editar.addEventListener('click', function () { abrirDadosAlvo(chave); });
                caixa.appendChild(editar);
                return caixa;
            }
            var marcas = {};
            try { marcas = JSON.parse(document.getElementById('cnd-estados-marcas').textContent); } catch (e) {}
            var busca = document.createElement('input');
            busca.type = 'search'; busca.placeholder = 'Buscar por nome ou sigla';
            busca.setAttribute('aria-label', 'Buscar estado por nome ou sigla');
            caixa.appendChild(busca);
            var ferramentas = document.createElement('div'); ferramentas.className = 'cnd-ufs__acoes';
            var grade = document.createElement('div'); grade.className = 'cnd-ufs__grade';
            grade.setAttribute('role', 'group'); grade.setAttribute('aria-label', 'Estados da CND Estadual');
            function mudar(ufs) {
                a.dadosPf.cnd_estadual_ufs = permitidasUf.filter(function (uf) { return ufs.indexOf(uf) !== -1; });
                grade.querySelectorAll('input').forEach(function (input) { input.checked = ufs.indexOf(input.value) !== -1; });
                pintarResumo();
                resumoCndUfs = [];
                atualizarResumo();
                pintarChromeModalAlvo();
                pintarBarraPendentes();
                guardarDadosDoPiloto();
            }
            // "Usar UF da sede" some quando a sede não é atendida: o botão prometia uma seleção que
            // a lista abaixo não tem, e clicar não fazia nada visível.
            [['Selecionar todas as ' + permitidasUf.length + (permitidasUf.length === 1 ? ' UF' : ' UFs'), permitidasUf],
                ['Usar UF da sede', permitidasUf.indexOf(a.uf) !== -1 ? [a.uf] : null], ['Limpar', []]]
                .filter(function (acao) { return acao[1] !== null; }).forEach(function (acao) {
                var b = document.createElement('button'); b.type = 'button'; b.textContent = acao[0];
                b.addEventListener('click', function () { mudar(acao[1]); }); ferramentas.appendChild(b);
            });
            caixa.appendChild(ferramentas);
            permitidasUf.forEach(function (uf) {
                var marca = marcas[uf] || {}, label = document.createElement('label'); label.className = 'cnd-ufs__opcao';
                var input = document.createElement('input'); input.type = 'checkbox'; input.value = uf;
                input.checked = (a.dadosPf.cnd_estadual_ufs || []).indexOf(uf) !== -1;
                input.setAttribute('aria-label', uf + ' · ' + (marca.nome || uf));
                input.addEventListener('change', function () {
                    mudar(Array.from(grade.querySelectorAll('input:checked')).map(function (el) { return el.value; }));
                }); label.appendChild(input);
                if (marca.logo) {
                    var placa = document.createElement('span'); placa.className = 'cnd-ufs__marca';
                    var img = document.createElement('img'); img.src = '/' + marca.logo.replace(/^\/+/, ''); img.alt = ''; img.loading = 'lazy';
                    placa.appendChild(img); label.appendChild(placa);
                }
                var texto = document.createElement('span'), sigla = document.createElement('strong'), nome = document.createElement('small');
                sigla.textContent = uf; nome.textContent = marca.nome || uf; texto.append(sigla, nome); label.appendChild(texto); grade.appendChild(label);
            });
            // Grade vazia seria um gate sem saída: a barra cobra "Estados da CND Estadual" e não há
            // o que marcar. Diz o que fazer em vez de mostrar um quadro em branco.
            if (!permitidasUf.length) {
                var vazio = document.createElement('p');
                vazio.textContent = 'Nenhum estado atendido pelas CNDs marcadas neste alvo. Desmarque a CND ou escolha a outra para liberar estados.';
                grade.appendChild(vazio);
            }
            busca.addEventListener('input', function () {
                var normal = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
                grade.querySelectorAll('label').forEach(function (label) {
                    label.hidden = normal(label.textContent).indexOf(normal(busca.value.trim())) === -1;
                });
            });
            caixa.appendChild(resumo); caixa.appendChild(grade);
            var nota = document.createElement('p'); nota.textContent = 'Cada UF terá resultado próprio. Disponibilidade, cota e valor serão conferidos antes da confirmação.';
            caixa.appendChild(nota);
            return caixa;
        }

        function escopoDoAlvo(alvo) {
            var campos = [];
            fontesMarcadas().forEach(function (cb) {
                if (CND_MULTI_CHAVES.indexOf(cb.value) !== -1 && cndMultiAtiva(alvo)) return;
                if (jsonData(cb, 'tiposPessoa', []).indexOf(alvo.tipoPessoa) === -1) return;
                jsonData(cb, 'escopoTerritorial', []).forEach(function (campo) {
                    if (campos.indexOf(campo) === -1) campos.push(campo);
                });
            });

            return campos;
        }

        // Rótulo humano de um campo de entrada, venha ele da grade do alvo ou da ficha PF. É o
        // espelho de `advocacia.rotulos_campos`, que nomeia o mesmo campo na mensagem de exclusão
        // da matriz — a chave crua (`imovel_matricula`) não aparece em lugar nenhum da tela.
        function rotuloCampo(chave) {
            if (chave === 'cnd_estadual_ufs') return 'Estados da CND Estadual';
            // Chave SINTÉTICA do grupo alternativo (RG × CIN) inteiro — não é campo de
            // formulário, então não está em CAMPOS_ALVO/CAMPOS_PF. Mesma grafia do rótulo do
            // backend (`advocacia.rotulos_campos.documento_identidade_pf`), para as duas telas
            // nunca dizerem coisas diferentes do mesmo requisito.
            if (chave === 'documento_identidade_pf') return 'RG (ou expedição da CIN)';

            for (var i = 0; i < CAMPOS_ALVO.length; i++) {
                if (CAMPOS_ALVO[i].chave === chave) return CAMPOS_ALVO[i].label;
            }
            for (var j = 0; j < CAMPOS_PF.length; j++) {
                if (CAMPOS_PF[j].chave === chave) return CAMPOS_PF[j].label;
            }

            return chave;
        }

        // Quais consultas marcadas pedem ESTE campo DESTE alvo. Mesmo recorte por tipo de pessoa
        // de `requisitosDoAlvo`: uma fonte PJ não justifica campo nenhum num alvo CPF.
        function fontesQuePedem(alvo, campo) {
            var nomes = [];
            fontesMarcadas().forEach(function (cb) {
                if (jsonData(cb, 'tiposPessoa', []).indexOf(alvo.tipoPessoa) === -1) return;
                var pede = jsonData(cb, 'requisitosAlvo', []).indexOf(campo) !== -1
                    || (alvo.tipoPessoa === 'PF' && jsonData(cb, 'requisitosPf', []).indexOf(campo) !== -1);
                if (!pede) return;
                var nome = cb.dataset.nome || cb.value;
                if (nomes.indexOf(nome) === -1) nomes.push(nome);
            });

            return nomes;
        }

        // Ordem de leitura = ordem dos inputs na tela (grade do alvo e depois a ficha PF).
        // `requisitosDoAlvo` devolve na ordem em que as fontes foram varridas, que muda a cada
        // clique no catálogo — a ficha embaralhando as linhas parece outra ficha.
        function ordenarCampos(campos) {
            var ordem = CHAVES_CAMPO_ALVO.concat(CAMPOS_PF.map(function (c) { return c.chave; }));

            return campos.slice().sort(function (a, b) {
                var ia = ordem.indexOf(a);
                var ib = ordem.indexOf(b);

                return (ia === -1 ? 999 : ia) - (ib === -1 ? 999 : ib);
            });
        }

        // Data de input `date` chega ISO (2026-08-20) e vai ISO para o provedor; na ficha ela é
        // LIDA por gente, e 2026-08-20 num campo "Nascimento" faz o usuário conferir errado.
        function valorLegivel(valor) {
            valor = String(valor == null ? '' : valor).trim();
            if (/^\d{4}-\d{2}-\d{2}$/.test(valor)) {
                return valor.slice(8, 10) + '/' + valor.slice(5, 7) + '/' + valor.slice(0, 4);
            }

            return valor;
        }

        function dadosPfCompletos() {
            return Object.keys(alvos).every(function (chave) {
                var alvo = alvos[chave];
                var dados = alvo.dadosPf || {};

                return requisitosDoAlvo(alvo).every(function (campo) {
                    return String(dados[campo] || '').trim() !== '';
                }) && documentoIdentidadeSatisfeito(alvo);
            });
        }

        // Consultas que o usuário TIROU no modal (para a faixa que diz o que saiu e por quê).
        var fontesTiradasPorAlvo = [];
        // Consultas que o usuário mandou MANTER mesmo sem alvo compatível ainda — ele vai
        // escolher o alvo que falta. Sem esta lista, o modal reabriria a cada sincronização.
        var fontesMantidasSemAlvo = [];
        // Alvos como estavam antes da última mudança, para a saída "Desfazer este alvo".
        var alvosAntesDaMudanca = null;
        // Coletadas a cada varredura do catálogo e consumidas no fim dela.
        var pendentesSemAlvo = [];

        // A faixa que explica a trava e oferece a saída. Três estados, não dois:
        //   1. seleção alcança os dois documentos → nada a dizer, faixa some;
        //   2. seleção de um tipo só, trava ligada → diz o que travou e oferece liberar;
        //   3. escape ligado → diz que o lote é misto e oferece voltar a travar.
        //
        // O 3º existe porque sem ele o escape era irreversível dentro da mesma seleção: quem
        // clicasse por engano só destravava esvaziando o carrinho inteiro.
        function pintarFaixaTravaTipo(travados) {
            var faixa = document.getElementById('catalogo-trava-tipo');
            if (!faixa) return;

            var fato = document.getElementById('catalogo-trava-tipo-fato');
            var nota = document.getElementById('catalogo-trava-tipo-nota');
            var botao = document.getElementById('catalogo-trava-tipo-liberar');
            if (fluxoPorAlvo) {
                var tipos = tiposAlvos();
                var unico = tipos.length === 1 ? tipos[0] : null;
                var exclusivas = unico ? Array.prototype.filter.call(container.querySelectorAll('label.fonte-opt'), function (label) {
                    var aceitos = jsonData(label, 'tiposPlanejados', jsonData(label, 'tiposPessoa', []));
                    return aceitos.length === 1 && aceitos[0] !== unico;
                }).length : 0;
                faixa.classList.toggle('hidden', !exclusivas);
                if (fato) fato.textContent = unico ? 'Sua seleção contém apenas ' + (unico === 'PJ' ? 'empresas.' : 'pessoas.') : '';
                if (nota) nota.textContent = exclusivas + (exclusivas === 1 ? ' fonte exclusiva de ' : ' fontes exclusivas de ')
                    + docDe(outroTipo(unico)) + (exclusivas === 1 ? ' não se aplica.' : ' não se aplicam.');
                if (botao) botao.textContent = unico === 'PJ' ? 'Adicionar pessoa' : 'Adicionar empresa';
                return;
            }
            var bruto = tipoUnicoBrutoDaSelecao();

            faixa.classList.toggle('hidden', bruto === null);
            if (bruto === null) return;

            var doOutro = docDe(outroTipo(bruto));

            if (travaTipoLiberada) {
                if (fato) fato.textContent = 'Consultando CPF e CNPJ no mesmo lote.';
                if (nota) nota.textContent = 'Cada consulta roda só nos alvos que ela aceita, as demais não são cobradas.';
                if (botao) botao.textContent = 'voltar a travar em ' + docDe(bruto);

                return;
            }

            if (fato) fato.textContent = 'Consultas de ' + doOutro + ' travadas pela sua seleção.';
            if (nota) nota.textContent = travados === 1
                ? '1 consulta só roda em ' + doOutro + ' e não teria em quem rodar.'
                : travados + ' consultas só rodam em ' + doOutro + ' e não teriam em quem rodar.';
            if (botao) botao.textContent = 'também vou consultar ' + doOutro;
        }

        var botaoTravaTipo = document.getElementById('catalogo-trava-tipo-liberar');
        if (botaoTravaTipo) {
            botaoTravaTipo.addEventListener('click', function () {
                if (fluxoPorAlvo) { voltarAosAlvos(); return; }
                travaTipoLiberada = !travaTipoLiberada;
                sincronizar();
            });
        }

        function atualizarCompatibilidade() {
            var tipos = tiposAlvos();
            var nAlvos = Object.keys(alvos).length;
            var marcadasParciais = 0;
            // Tipo que a seleção alcança (null = alcança os dois, ou o escape está ligado). Sai
            // do laço de propósito: é uma varredura das marcadas, e recalculá-la por card faria
            // N² leituras de dataset numa grade de 123 consultas.
            var tipoUnico = tipoUnicoDaSelecao();
            var travadosPorTipo = 0;
            pendentesSemAlvo = [];
            if (nAlvos === 0) {
                fontesTiradasPorAlvo = [];
                fontesMantidasSemAlvo = [];
            }

            container.querySelectorAll('#fontes-grid .fonte-opt').forEach(function (label) {
                var cb = label.querySelector('input[name="fontes[]"]');
                var operacionais = jsonData(label, 'tiposPessoa', []);
                var planejados = jsonData(label, 'tiposPlanejados', operacionais);
                var atendePlanejado = tipos.length === 0 || tipos.some(function (tipo) {
                    return planejados.indexOf(tipo) !== -1;
                });
                if (!cb) {
                    label.classList.toggle('hidden', !atendePlanejado);
                    return;
                }
                var selecionavelBase = label.dataset.selecionavelBase === '1';
                var atendidos = nAlvos === 0 ? 0 : alvosAtendidosPor(operacionais);

                // Fonte que não roda em NENHUM alvo selecionado não tem o que vender: aí sim
                // trava e, se estava marcada, sai. Cobertura PARCIAL permanece marcada e conta a
                // verdade no rótulo — era exatamente aqui que a seleção do usuário sumia sozinha,
                // com um aviso mandando ele "separar os alvos" na mão.
                var semTrabalho = nAlvos > 0 && atendidos === 0;
                // 🔴 A consulta NÃO sai mais sozinha. Sair era a decisão certa para um caso só
                // (o usuário marcou por engano) e errada para o outro (marcou uma consulta de CPF
                // e outra de CNPJ de propósito, e ainda vai escolher o segundo alvo). Quem decide
                // agora é o `#modal-sem-alvo`, com as três saídas; até lá a marcação fica de pé.
                if (semTrabalho && cb.checked && fontesMantidasSemAlvo.indexOf(cb.value) === -1) {
                    pendentesSemAlvo.push(cb);
                }

                // Capacidade planejada continua visível como manutenção; fonte que nenhum dos
                // tipos presentes alcança some. O backend ainda valida `chavesDisponiveis()`,
                // portanto nunca confiamos só neste disabled.
                label.classList.toggle('hidden', !atendePlanejado);

                // TRAVA POR TIPO: a seleção só alcança um documento, e esta consulta não aceita
                // esse documento. Apaga e tira o clique — montar a seleção com metade das
                // consultas sem alvo possível só era descoberto na etapa 2.
                //
                // 🔴 `!cb.checked` não é defesa teórica. Card marcado do outro tipo faria
                // `tipoUnico` virar null por construção, mas se algum dia deixar de fazer, o
                // usuário ficaria com uma consulta marcada que ele não consegue desmarcar — o
                // mesmo beco que fez `semTrabalho` parar de desabilitar.
                // ⚠️ `operacionais.length > 0` é guarda, não firula: o default de `jsonData` é
                // `[]`, e um card que (por bug de render) não declarasse `data-tipos-pessoa`
                // cairia no `indexOf === -1` e travaria sozinho — apagado, sem clique e sem
                // nenhum motivo verdadeiro. Card que não declara tipo nunca trava.
                var travadaPorTipo = tipoUnico !== null
                    && !cb.checked
                    && operacionais.length > 0
                    && operacionais.indexOf(tipoUnico) === -1;

                if (travadaPorTipo) travadosPorTipo++;
                label.classList.toggle('catalogo-travada-tipo', travadaPorTipo);
                // `aria-disabled` no rótulo além do `disabled` no input: o leitor de tela anuncia
                // o card inteiro, e só o input desabilitado deixaria o nome da consulta sendo lido
                // como se fosse escolhível.
                if (travadaPorTipo) label.setAttribute('aria-disabled', 'true');
                else label.removeAttribute('aria-disabled');

                // `semTrabalho` não desabilita mais: desabilitado, o usuário não conseguiria nem
                // desmarcar a consulta que o modal acabou de deixar marcada.
                cb.disabled = !selecionavelBase || travadaPorTipo;

                var cobertura = label.querySelector('.fonte-opt-cobertura');
                var parcial = !semTrabalho && nAlvos > 1 && atendidos > 0 && atendidos < nAlvos;
                // Consulta marcada que não roda em NENHUM alvo escolhido diz isso no próprio card:
                // ela ficou de pé por decisão do usuário, e o card é onde ele volta para conferir.
                var zerada = semTrabalho && cb.checked;
                if (parcial && cb.checked) marcadasParciais++;
                if (cobertura) {
                    // A trava vem PRIMEIRO: um card apagado sem dizer por quê é o pior dos
                    // estados, e ela é o único dos três que impede o clique.
                    cobertura.textContent = travadaPorTipo
                        ? 'Só ' + docDe(outroTipo(tipoUnico))
                        : (zerada
                            ? 'Falta um alvo ' + (jsonData(label, 'tiposPessoa', ['PJ']).indexOf('PF') !== -1 ? 'CPF' : 'CNPJ')
                            : (parcial ? 'Roda em ' + atendidos + ' de ' + nAlvos + ' alvos' : ''));
                    cobertura.title = travadaPorTipo
                        ? 'Esta consulta só roda em ' + docDe(outroTipo(tipoUnico))
                            + ', e a sua seleção só alcança ' + docDe(tipoUnico)
                            + '. Use “também vou consultar ' + docDe(outroTipo(tipoUnico)) + '” acima do catálogo para liberar.'
                        : (zerada
                            ? 'Nenhum dos alvos escolhidos tem o tipo de documento que esta consulta aceita.'
                            : (parcial
                                ? 'Os demais alvos não têm o tipo de documento que esta consulta aceita. Ela não roda neles e não é cobrada por eles.'
                                : ''));
                    cobertura.classList.toggle('hidden', !parcial && !zerada && !travadaPorTipo);

                    // 🔴 A linha nova PAGA a própria altura encurtando a descrição de 2 para 1
                    // linha. O card é uma coluna flex com altura mínima e `overflow:hidden`, e sem
                    // esta troca quem era esmagado era o RÓTULO DO GRUPO no topo ("CERTIDÕES
                    // JUDICIAIS") — ele não tem `flex-shrink:0` e some inteiro, o que ficou visível
                    // no primeiro render desta feature. O clamp é inline no blade, então só outro
                    // inline o vence.
                    var descricao = label.querySelector('.fonte-opt-descricao');
                    if (descricao) {
                        var comLinha = parcial || zerada || travadaPorTipo;
                        descricao.style.webkitLineClamp = comLinha ? '1' : '2';
                        descricao.style.setProperty('-webkit-line-clamp', comLinha ? '1' : '2');
                    }
                }
            });

            pintarFaixaTravaTipo(travadosPorTipo);

            container.querySelectorAll('.kit-preset, .preset-pessoal').forEach(function (card) {
                var chaves = jsonData(card, 'fontes', []);
                // Kit some só quando NENHUMA das suas consultas alcança os alvos. Exigir que
                // TODAS alcançassem fazia o kit desaparecer inteiro por causa de uma fonte — e o
                // usuário concluía que o kit tinha saído do produto.
                var aproveitavel = chaves.length > 0 && chaves.some(function (chave) {
                    var cb = container.querySelector('input[name="fontes[]"][value="' + chave + '"]');
                    return cb && fonteAceitaAlvos(cb);
                });
                card.classList.toggle('hidden', tipos.length > 0 && !aproveitavel);

                // Mesma trava dos cards de consulta, pelo MESMO critério: o kit inteiro é de outro
                // documento. Sem ela, aplicar um kit de CNPJ com a seleção travada em CPF montava
                // o lote misto por baixo do gate — o clique que a trava existe para pedir.
                //
                // ⚠️ Kit MISTO nunca trava: ele tem consultas dos dois documentos, então tem
                // trabalho a fazer de qualquer jeito. Travá-lo repetiria o `every` de 2026-08-17
                // numa superfície nova.
                var kitTravado = tipoUnico !== null && chaves.length > 0 && !chaves.some(function (chave) {
                    var cb = container.querySelector('input[name="fontes[]"][value="' + chave + '"]');

                    return cb && jsonData(cb.closest('label.fonte-opt') || cb, 'tiposPessoa', ['PJ']).indexOf(tipoUnico) !== -1;
                });

                card.classList.toggle('catalogo-travada-tipo', kitTravado);
                // O clicável é o próprio card no kit pronto e o `.preset-aplicar` no plano salvo
                // (que tem um segundo botão, o de excluir, e esse continua vivo de propósito).
                var aplicar = card.matches('button') ? card : card.querySelector('.preset-aplicar');
                if (aplicar) aplicar.disabled = kitTravado;
                if (kitTravado) card.setAttribute('aria-disabled', 'true');
                else card.removeAttribute('aria-disabled');
            });

            // Todos os kits incompatíveis com o alvo → some o bloco inteiro (senão sobra a moldura
            // vazia com o título "Kits prontos" e nada dentro).
            var kitsBloco = document.getElementById('kits-bloco');
            if (kitsBloco) {
                var algumKitVisivel = Array.prototype.slice.call(kitsBloco.querySelectorAll('.kit-preset'))
                    .some(function (card) { return !card.classList.contains('hidden'); });
                kitsBloco.classList.toggle('hidden', !algumKitVisivel);
            }

            // Decisão pendente: o modal explica e oferece as três saídas. Só abre quando há alvo
            // escolhido (é a escolha do alvo que cria o conflito) e nunca por cima de si mesmo.
            if (pendentesSemAlvo.length) abrirModalSemAlvo(pendentesSemAlvo);

            var caixaTiradas = document.getElementById('fontes-removidas-aviso');
            if (caixaTiradas) {
                // 🔴 Desmarcar em silêncio é o que fazia a barra passar de "2 consultas" para
                // "1 consulta" sem ninguém entender: medido com uma fonte só-CPF e outra só-CNPJ
                // marcadas juntas, bastava escolher o primeiro CNPJ para a de CPF sumir.
                var aindaFora = fontesTiradasPorAlvo.filter(function (nome) {
                    return !fontesMarcadas().some(function (cb) { return (cb.dataset.nome || cb.value) === nome; });
                });
                fontesTiradasPorAlvo = aindaFora;
                caixaTiradas.textContent = aindaFora.length
                    ? (aindaFora.length === 1
                        ? ('“' + aindaFora[0] + '” saiu da seleção: nenhum dos alvos escolhidos é do tipo de documento que ela aceita. Escolha um alvo desse tipo e marque a consulta de novo.')
                        : (aindaFora.length + ' consultas saíram da seleção (' + aindaFora.join(', ') + '): nenhum dos alvos escolhidos é do tipo de documento que elas aceitam.'))
                    : '';
                caixaTiradas.classList.toggle('hidden', !aindaFora.length);
            }

            if (avisoCompat) {
                // O aviso deixou de anunciar perda ("foram desmarcadas") e passou a explicar o
                // recorte, que é o que o usuário precisa saber antes de pagar.
                if (marcadasParciais > 0) {
                    avisoCompat.textContent = marcadasParciais === 1
                        ? 'Uma das consultas marcadas não atende todos os alvos: ela roda só onde couber, e você paga apenas o que rodar.'
                        : marcadasParciais + ' das consultas marcadas não atendem todos os alvos: cada uma roda só onde couber, e você paga apenas o que rodar.';
                    avisoCompat.classList.remove('hidden');
                } else {
                    avisoCompat.classList.add('hidden');
                }
            }
        }

        function fontesMarcadas() {
            return Array.prototype.slice.call(container.querySelectorAll('input[name="fontes[]"]:checked'));
        }

        // Teto de fontes por consulta, lido de `ConsultaController::MAX_FONTES_POR_CONSULTA`. O
        // servidor recusa o excesso de qualquer forma; conferir aqui é o que dá ao usuário um
        // título próprio e a conta de quantas desmarcar, em vez do aviso genérico do 422.
        var MAX_FONTES = parseInt(container.dataset.maxFontes || '0', 10) || 0;
        function excedeLimiteFontes(qtd) {
            if (!MAX_FONTES || qtd <= MAX_FONTES) return false;
            mostrarAviso('Você marcou ' + qtd + ' fontes, mas o limite é ' + MAX_FONTES + ' por consulta. '
                + 'Desmarque ' + (qtd - MAX_FONTES) + ' para continuar.', 'Limite de fontes atingido');
            return true;
        }

        // ===== Catálogo: filtro, paginação, chips e "selecionar todas" =====
        // Comportamento COMPARTILHADO com `/app/monitoramento`, em `catalogo-fontes.js` (carregado
        // pelo layout). Morava aqui, e o monitoramento tinha uma cópia empobrecida dele: quando a
        // régua de paginação quebrou lá (2026-08-16), o conserto já existia neste arquivo há meses
        // e ninguém tinha como saber. O markup sempre foi um só — o partial `_catalogo-fontes`.
        //
        // O que este arquivo continua governando: a SELEÇÃO (preço, kits, alvos, etapas, executar).
        if (!window.CatalogoFontes) {
            console.error('catalogo-fontes.js não carregou: o catálogo de /app/consultas fica sem filtro e sem paginação.');

            return;
        }
        if (!window.TrilhaEtapas) {
            console.error('trilha-etapas.js não carregou: a trilha de /app/consultas não pinta o passo atual.');

            return;
        }

        var catalogo = window.CatalogoFontes.montar({
            container: container,
            chaveCleanup: 'consultaFontesPaginacao',
            // Rótulo dos toggles ("selecionar todas"/"limpar") acompanha o que está filtrado.
            aoAplicarFiltro: atualizarTogglesLabels,
            // Marcar/desmarcar tudo muda a seleção: preço, resumo e gate da trilha vêm junto.
            aoAlternarTodas: sincronizar
        });

        // Nomes locais que o resto do arquivo já usava. Ficam como fachada fina do módulo em vez de
        // trocar 15 chamadas espalhadas por 3 mil linhas — e é aqui que se vê o que é do catálogo.
        function todasCheckboxes() { return catalogo.checkboxesDoFiltro(); }
        function aplicarFiltrosConsultas() { catalogo.aplicar(); }
        function filtrarDoZero() { catalogo.filtrarDoZero(); }
        function mostrarPaginaDoCard(cb) { catalogo.mostrarPaginaDoCard(cb); }

        // Também usado pelo autocomplete de município do cartório (mesma dobra sem acento).
        function normalizarBusca(valor) { return window.CatalogoFontes.normalizar(valor); }

        // ===== Trilha de etapas =====

        // Por que a etapa N ainda não pode ser aberta. Devolve '' quando libera. É a MESMA
        // condição que trava o Executar (fontes+alvos+dados PF+finalidade sensível), só que
        // repartida entre os passos — descobrir na revisão que falta um campo do alvo obriga a
        // voltar, e era exatamente o que a tela de uma página só fazia.
        function bloqueioDaEtapa(n) {
            if (n >= 2 && fontesMarcadas().length === 0) {
                return 'Escolha pelo menos uma consulta no catálogo para continuar.';
            }
            if (n >= 3) {
                if (Object.keys(alvos).length === 0) return 'Escolha pelo menos um CPF ou CNPJ para consultar.';
                // Consulta marcada sem NENHUM alvo do tipo que ela aceita não roda em lugar nenhum.
                // Deixar passar levaria à revisão um lote que promete mais do que executa — e é o
                // caso de quem marcou uma consulta de CPF e outra de CNPJ e escolheu só um dos
                // dois. Ou entra o alvo que falta, ou a consulta sai (as duas saídas estão no
                // `#modal-sem-alvo` e continuam a um clique daqui).
                var orfas = fontesMarcadas().filter(function (cb) {
                    var label = cb.closest('label.fonte-opt');
                    return alvosAtendidosPor(jsonData(label || cb, 'tiposPessoa', ['PJ'])) === 0;
                });
                if (orfas.length) {
                    var doc = tipoQueFalta(orfas[0]) === 'PF' ? 'CPF' : 'CNPJ';
                    return orfas.length === 1
                        ? ('Escolha um alvo ' + doc + ' para “' + nomeDaFonte(orfas[0]) + '” ou tire essa consulta da seleção.')
                        : ('Escolha os alvos que faltam (' + orfas.map(nomeDaFonte).join(', ') + ') ou tire essas consultas da seleção.');
                }
                if (!sensivelOk()) return 'Declare a finalidade da consulta a dado sensível (mínimo ' + minimoFinalidade() + ' caracteres) para continuar.';
                if (!dadosPfCompletos()) return fluxoPorAlvo ? 'Preencha os dados necessários para consultar (campos marcados com *).' : 'Complete os dados da pessoa física nos alvos (campos marcados com *) para continuar.';
            }
            return '';
        }

        // Altura do que fica GRUDADO no topo da janela: a topbar da área logada (trilha + saldo,
        // `[data-topbar]`) no desktop e a `.mobile-auth-topbar` no celular. Descontar só a do
        // celular deixava o destino da rolagem escondido atrás da faixa do desktop.
        function alturaBarrasDoTopo() {
            var total = 0;
            ['.mobile-auth-topbar', '[data-topbar]'].forEach(function (seletor) {
                var el = document.querySelector(seletor);
                if (!el) return;
                var estilo = window.getComputedStyle(el);
                if (estilo.display === 'none') return;
                if (estilo.position !== 'fixed' && estilo.position !== 'sticky') return;
                total += el.getBoundingClientRect().height;
            });
            return total;
        }

        // Rolagem até um bloco, livre das barras grudadas no topo.
        function rolarPara(el) {
            if (!el) return;
            var topo = el.getBoundingClientRect().top + window.scrollY;
            window.scrollTo({ top: Math.max(0, topo - alturaBarrasDoTopo() - 8), behavior: 'smooth' });
        }

        // Ligado por `irParaEtapa(2)`; consumido pelo `carregarAlvos` quando a lista renderiza.
        var rolarAoCarregarAlvos = false;

        function irParaEtapa(n) {
            if (fluxoPorAlvo) {
                // Dados e conferência são seções desta página, não uma terceira etapa.
                rolarPara(n > 1 ? document.getElementById('etapa-alvos') : document.getElementById('etapa-catalogo'));
                return;
            }
            n = Math.min(3, Math.max(1, parseInt(n, 10) || 1));
            // Voltar é sempre livre; avançar respeita o gate do passo pedido e de todos os
            // anteriores (pular do 1 direto pro 3 pelo passo da trilha não pode furar o alvo).
            if (n > etapaAtual && bloqueioDaEtapa(n) !== '') return;
            if (fluxoPorAlvo && n === 3) n = 2;
            etapaAtual = n;
            container.dataset.etapa = String(n);
            atualizarEtapas();
            // Depois de `etapaAtual` mudar: o `renderRevisao` só monta quando o painel está à vista.
            renderRevisao();
            // Chegar na revisão recota preço, saldo e o estado do Executar. É o passo onde o usuário
            // confirma a cobrança e o único sem campo para mexer — herdar um estado velho aqui é o
            // que produzia botão travado sem saída.
            if (n === 3 || fluxoPorAlvo) atualizarResumo();
            // O topo da tela é onde está o cabeçalho do passo novo; sem isso o usuário troca de
            // etapa e continua olhando o rodapé da anterior. As barras grudadas no topo (topbar do
            // desktop, topbar do celular) entram na conta em `rolarPara`.
            //
            // Na etapa 2 o destino é a LISTA, não o topo do passo. A lista já nasce aberta, mas
            // ficava abaixo da faixa da seleção e da busca: quem entrava no passo via cabeçalho e
            // tinha que rolar para achar a única decisão que existe aqui (contra quem rodar).
            // Exceção: com consulta sensível marcada, o cartão vermelho da LGPD é gate e abre a
            // etapa — pular por cima dele com rolagem automática esconderia o campo que trava o
            // Executar. Nesse caso o destino continua sendo o topo.
            var destino = container;
            if (n === 2) {
                var blocoSensivel = document.getElementById('fontes-sensivel-bloco');
                var sensivelVisivel = blocoSensivel && !blocoSensivel.classList.contains('hidden');
                var faixa = document.getElementById('faixa-escolhidas');
                if (!sensivelVisivel && faixa) {
                    destino = faixa;
                    // 🔴 A lista chega por fetch. Enquanto ela não voltou, a etapa 2 é curta: o
                    // documento inteiro tem menos altura do que a rolagem pedida e o browser
                    // clampa no fim da página (medido: parava em 56px, com o card ainda a 300px
                    // da vista). Por isso a rolagem é pedida DUAS vezes — agora, para quem já tem
                    // a lista carregada, e de novo quando ela terminar de renderizar.
                    rolarAoCarregarAlvos = true;
                }
            }
            rolarPara(destino);

            // Entrar no passo 2 é o momento em que "quem falta preencher" passa a ter resposta na
            // tela — e ele NÃO passa por `sincronizar` (o gate de etapa lá dentro veria o passo
            // velho de qualquer jeito). Sem esta linha, quem escolhe os alvos primeiro e volta ao
            // catálogo para marcar a consulta que exige placa entrava na etapa 2 sem janela
            // nenhuma; era o caminho mais comum, e era o que fazia o modal "não aparecer".
            if (n === 2) talvezAbrirFilaPendentes();
        }

        // Pinta a trilha, mostra o painel do passo e ajusta a barra de ação.
        function atualizarEtapas() {
            renderFontesDoPiloto();
            var nFontes = fontesMarcadas().length;
            var nAlvos = Object.keys(alvos).length;

            paineis.forEach(function (painel) {
                painel.style.display = fluxoPorAlvo
                    ? (painel.dataset.etapaPainel === '1' || (painel.dataset.etapaPainel === '3' && nFontes > 0) ? '' : 'none')
                    : (painel.dataset.etapaPainel === String(etapaAtual) ? '' : 'none');
            });

            // A etapa de alvos já nasce com a base aberta. A carga só começa quando o painel
            // aparece (inclusive via prefill), evitando buscar 100 registros durante o catálogo.
            // `carregarAlvos` escreve "Carregando…" antes do fetch, então o guard também impede
            // requisições duplicadas se outro sincronismo acontecer enquanto a primeira responde.
            if (!fluxoPorAlvo && etapaAtual === 2 && modoTodos && resultados && resultados.children.length === 0) {
                carregarAlvos(busca.value.trim());
            }

            var resumos = {
                1: nFontes === 0 ? 'Nenhuma escolhida' : nFontes + (nFontes === 1 ? ' consulta' : ' consultas'),
                2: nAlvos === 0 ? 'Nenhum alvo' : nAlvos + (nAlvos === 1 ? ' alvo' : ' alvos'),
                // O passo 3 resume a FREQUÊNCIA, não o preço. Vazio ele era o único passo sem
                // resposta — o usuário via "Revisão e frequência" e nada embaixo, sem saber que
                // "Apenas uma vez" já estava escolhido por ele. A contagem de execuções continua
                // fora daqui de propósito: quem confirma e cobra é o cartão de preço, e o mesmo
                // número em dois lugares vira dois números concorrentes.
                3: frequenciaRotulo()
            };

            // Contador acima do formulário. É PROGRESSO, não navegação — a trilha lateral já é a
            // navegação, e repetir o mesmo desenho faria o usuário procurar qual dos dois clica.
            // Por isso: título da etapa, "Etapa N de 3", barra e uma linha do que se faz aqui.
            //
            // Quem pinta é o `trilha-etapas.js` do layout, o mesmo módulo do monitoramento: a
            // trilha das duas telas é a mesma peça e tinha duas implementações — a de lá pintava
            // só a bolinha do número.
            window.TrilhaEtapas.pintar({
                prefixo: 'etapa',
                etapa: fluxoPorAlvo ? 2 : etapaAtual,
                total: fluxoPorAlvo ? 2 : 3,
                titulos: fluxoPorAlvo ? { 1: 'Alvos', 2: 'Fontes' } : { 1: 'Consultas', 2: 'Alvos e dados', 3: 'Revisão' },
                ajudas: fluxoPorAlvo ? { 1: 'Escolha quem consultar.', 2: 'Escolha as consultas para os selecionados.', 3: 'Complete os dados necessários e confira o preço antes de executar.' } : {
                    1: 'Escolha as consultas que vão rodar.',
                    2: 'Escolha os CPFs/CNPJs e complete o que a consulta exigir.',
                    3: 'Confira o que vai ser executado e o preço antes de cobrar.'
                },
                resumos: fluxoPorAlvo ? { 1: resumos[2], 2: resumos[1] } : resumos,
                // Passo à frente do gate não é clicável: o clique morto ensina menos que o cursor.
                alcancavel: function (n) { return fluxoPorAlvo ? (n < 3 || bloqueioDaEtapa(2) === '') : n <= etapaAtual || bloqueioDaEtapa(n) === ''; }
            });

            if (fluxoPorAlvo) {
                container.querySelectorAll('.cfa-trilha .etapa-passo').forEach(function (passo) {
                    var numero = passo.querySelector('.etapa-passo-numero');
                    numero.textContent = passo.dataset.irEtapa;
                    // A aparência segue a trilha de alvos, sem o check verde do fluxo tradicional.
                    ['background-color', 'border-color', 'opacity'].forEach(function (prop) { passo.style.removeProperty(prop); });
                    numero.style.removeProperty('background-color');
                    numero.style.removeProperty('color');
                });
            }

            if (barraAcoes) barraAcoes.hidden = nFontes === 0 && (!fluxoPorAlvo || etapaAtual === 1);
            if (btnVoltar) btnVoltar.classList.toggle('hidden', !fluxoPorAlvo && etapaAtual === 1);

            var bloqueio = bloqueioDaEtapa(etapaAtual + 1);
            if (btnContinuar) {
                btnContinuar.classList.toggle('hidden', etapaAtual === 3 || (fluxoPorAlvo && etapaAtual === 2));
                btnContinuar.textContent = fluxoPorAlvo ? 'Revisar consulta' : (etapaAtual === 1 ? 'Continuar para os alvos' : 'Revisar e executar');
                btnContinuar.disabled = bloqueio !== '';
            }
            if (continuarMotivo) {
                // Só cobra o que falta depois de o usuário ter começado: barra vermelha em tela
                // recém-aberta é ruído, não instrução.
                var mostrar = etapaAtual < 3 && bloqueio !== '' && (fluxoPorAlvo && etapaAtual === 1 ? nFontes > 0 : (nFontes > 0 || nAlvos > 0));
                continuarMotivo.textContent = mostrar ? bloqueio : '';
                continuarMotivo.classList.toggle('hidden', !mostrar);
            }
            if (barraInfo) {
                if (fluxoPorAlvo) {
                    atualizarAcaoPiloto();
                } else if (etapaAtual === 1) {
                    var rotuloLocal = rotuloPrecoLocal(precoLocalPorAlvo(fontesMarcadas()));
                    barraInfo.textContent = nFontes + (nFontes === 1 ? ' consulta' : ' consultas') + ' · '
                        + rotuloLocal.valor + (rotuloLocal.sufixo ? ' ' + rotuloLocal.sufixo : '');
                } else if (etapaAtual === 2) {
                    barraInfo.textContent = nFontes + (nFontes === 1 ? ' consulta' : ' consultas') + ' × '
                        + nAlvos + (nAlvos === 1 ? ' alvo' : ' alvos');
                } else {
                    barraInfo.textContent = 'Confira o resumo e execute, o Executar está no cartão de preço.';
                }
            }
            // "Salvar como plano" é ação do catálogo: no passo dos alvos vira botão sem contexto.
            if (salvarBloco) salvarBloco.style.display = etapaAtual === 1 ? '' : 'none';
        }

        // Resumo no FECHO da revisão (`<summary>` do `#cfa-revisao`). Fechado, ele só dizia
        // "Revisar…" — e quem está decidindo se abre quer saber quantas consultas há e quanto
        // sai. Lê o mesmo total do cartão Resumo, então nunca anuncia um número próprio.
        function atualizarSumarioRevisao() {
            var destino = document.getElementById('cfa-revisao-resumo');
            if (!destino) return;
            var n = fontesMarcadas().length;
            var m = Object.keys(alvos).length;
            if (!n || !m) { destino.textContent = ''; return; }
            var partes = [n + (n === 1 ? ' consulta' : ' consultas'), m + (m === 1 ? ' alvo' : ' alvos')];
            var total = document.getElementById('fontes-resumo-total');
            if (total && total.textContent.trim()) partes.push(total.textContent.trim());
            destino.textContent = ' · ' + partes.join(' · ');
        }

        // Lista da revisão: as consultas escolhidas primeiro, depois uma linha por alvo com o que
        // vai rodar nele. Montada a partir das MESMAS fontes do payload (checkboxes marcados +
        // mapa `alvos`) — revisão que se escreve sozinha diverge do que é enviado.
        function renderRevisao() {
            atualizarSumarioRevisao();
            var caixa = document.getElementById('revisao-lista');
            if (!caixa) return;
            // Só monta quando o painel está À VISTA: é O(fontes × alvos) de DOM, e com o catálogo
            // inteiro marcado (85) sobre 10 alvos eram 850 chips reconstruídos a cada clique de
            // checkbox, atrás de um `display:none`. `irParaEtapa` chama isto ao entrar na etapa 3.
            if (!fluxoPorAlvo && etapaAtual !== 3) return;
            caixa.innerHTML = '';

            var fontes = fontesMarcadas();
            var chaves = Object.keys(alvos);

            // PESQUISA processual × CERTIDÃO: as duas custam o mesmo e vivem no mesmo catálogo, e
            // esta é a última tela antes do débito. O aviso NOMEIA as marcadas — "algumas das suas
            // consultas" mandaria o usuário conferir 13 chips para achar quais.
            var pesquisas = fontes.filter(function (cb) {
                return cb.dataset.pesquisaProcessual === '1';
            });
            var aviso = document.getElementById('revisao-aviso-pesquisa');
            if (aviso) {
                aviso.classList.toggle('hidden', pesquisas.length === 0);
                if (pesquisas.length) {
                    var titulo = document.getElementById('revisao-aviso-pesquisa-titulo');
                    var quais = document.getElementById('revisao-aviso-pesquisa-quais');
                    if (titulo) {
                        titulo.textContent = pesquisas.length === 1
                            ? '1 das consultas marcadas é PESQUISA processual, não certidão.'
                            : pesquisas.length + ' das consultas marcadas são PESQUISAS processuais, não certidões.';
                    }
                    if (quais) {
                        quais.textContent = 'São elas: ' + pesquisas.map(function (cb) {
                            return cb.dataset.nome || cb.value;
                        }).join(' · ');
                    }
                }
            }

            // ===== AS CONSULTAS, PRIMEIRO =====
            // A revisão abria pelo alvo e as consultas desciam para chips cinzas no rodapé de
            // cada linha. Quem confere uma compra confere a LISTA DO QUE COMPROU: nome, preço
            // por alvo e em quantos alvos roda. O alvo a alvo continua logo abaixo.
            var caixaFontes = document.getElementById('revisao-fontes-lista');
            var cardFontes = document.getElementById('revisao-fontes-card');
            var contagemFontes = document.getElementById('revisao-fontes-contagem');
            if (caixaFontes) {
                caixaFontes.replaceChildren();
                if (cardFontes) cardFontes.hidden = fontes.length === 0;
                if (contagemFontes) {
                    contagemFontes.textContent = fontes.length
                        ? fontes.length + (fontes.length === 1 ? ' consulta · ' : ' consultas · ')
                            + chaves.length + (chaves.length === 1 ? ' alvo' : ' alvos')
                        : '';
                }
                fontes.forEach(function (cb) {
                    var aceitos = jsonData(cb, 'tiposPessoa', []);
                    var rodaEm = chaves.filter(function (c) {
                        return aceitos.indexOf(alvos[c].tipoPessoa) !== -1;
                    }).length;

                    var linha = document.createElement('div');
                    linha.className = 'flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 px-4 py-2.5';

                    var esquerda = document.createElement('span');
                    esquerda.className = 'flex min-w-0 flex-1 flex-wrap items-baseline gap-x-2 gap-y-1';
                    var nomeFonte = document.createElement('strong');
                    nomeFonte.className = 'min-w-0 text-sm font-semibold text-gray-900';
                    nomeFonte.textContent = cb.dataset.nome || cb.value;
                    esquerda.appendChild(nomeFonte);
                    // O mesmo recado do aviso em bloco, colado NA consulta: quem varre a lista
                    // não volta ao topo para lembrar quais eram pesquisa e quais eram certidão.
                    if (cb.dataset.pesquisaProcessual === '1') {
                        var selo = document.createElement('span');
                        selo.className = 'inline-flex flex-shrink-0 items-center rounded border px-1.5 py-0.5 text-sm font-semibold';
                        selo.style.backgroundColor = 'var(--ui-tint-amber-bg)';
                        selo.style.color = 'var(--ui-tint-amber-text)';
                        selo.style.borderColor = 'var(--ui-tint-amber-border)';
                        selo.textContent = 'pesquisa, não certidão';
                        esquerda.appendChild(selo);
                    }
                    // Cobertura parcial é decisão de compra, não erro: a consulta não roda nem
                    // cobra nos alvos de tipo incompatível, e isso tem de caber no olho aqui.
                    if (rodaEm < chaves.length) {
                        var parcial = document.createElement('span');
                        parcial.className = 'flex-shrink-0 text-sm font-semibold';
                        parcial.style.color = 'var(--ui-tint-amber-text)';
                        parcial.textContent = rodaEm === 0
                            ? 'não roda em nenhum alvo'
                            : 'roda em ' + rodaEm + ' de ' + chaves.length + ' alvos';
                        esquerda.appendChild(parcial);
                    }
                    linha.appendChild(esquerda);

                    // Preço da linha. Coberta pela cota, o preço de tabela deixa de ser o que vai
                    // ser debitado: ele fica riscado e ao lado vem a palavra que o cliente precisa
                    // ler ANTES de decidir. Cartório na cota NÃO é grátis (emolumento + taxa do
                    // degrau, 2026-10-27), então ali a frase é outra e o preço não se risca.
                    var naCota = franquiaPorFonte ? franquiaPorFonte[cb.value] : null;
                    var cobertos = naCota ? (Number(naCota.alvos) || 0) : 0;
                    var cartorio = !!(naCota && naCota.onr);
                    // Sem `flex-shrink-0`: no celular o selo da cota estourava a largura do cartão
                    // (que é `overflow-hidden`) e a frase do cartório saía cortada no meio. Cada
                    // peça fica inteira (`whitespace-nowrap`) e a quebra acontece ENTRE elas.
                    var preco = document.createElement('span');
                    preco.className = 'min-w-0 text-sm';
                    var valor = document.createElement('span');
                    valor.className = 'whitespace-nowrap font-mono ' + (cobertos > 0 && !cartorio ? 'text-gray-400' : 'text-gray-700');
                    if (cobertos > 0 && !cartorio) valor.style.textDecoration = 'line-through';
                    valor.textContent = (cb.dataset.precoAPartirDe === '1' ? 'a partir de ' : '')
                        + brl(cb.dataset.preco) + '/alvo';
                    if (!(cartorio && cobertos >= rodaEm)) preco.appendChild(valor);
                    if (cobertos > 0) {
                        // O selo da plataforma, com as usadas da cota desta fonte (número do servidor).
                        var d = cb.dataset;
                        var selo = document.createElement('span');
                        selo.className = 'ml-2 inline-flex flex-wrap items-center gap-2';
                        selo.innerHTML = window.seloConsumo({ tipo: cartorio ? 'cartorio' : 'cota',
                            usado: d.cotaUsado, limite: d.cotaLimite, diaria: d.cotaDiaria === '1' });
                        var resto = cartorio
                            ? (cobertos >= rodaEm ? 'Só emolumentos' : 'Em ' + cobertos + ' de ' + rodaEm + ' alvos')
                            : (cobertos >= rodaEm ? '' : 'Em ' + cobertos + ' de ' + rodaEm + ' alvos');
                        if (resto) {
                            var nota = document.createElement('span');
                            nota.className = 'whitespace-nowrap text-gray-500';
                            nota.textContent = resto;
                            selo.appendChild(nota);
                        }
                        preco.appendChild(selo);
                    }
                    linha.appendChild(preco);

                    caixaFontes.appendChild(linha);
                });
            }

            if (!fontes.length || !chaves.length) {
                var vazio = document.createElement('p');
                vazio.className = 'px-4 py-8 text-center text-sm text-gray-500';
                vazio.textContent = 'Volte e escolha consultas e alvos.';
                caixa.appendChild(vazio);
                return;
            }

            chaves.forEach(function (chave) {
                var a = alvos[chave];
                var linha = document.createElement('div');
                linha.className = 'px-4 py-3';

                var topo = document.createElement('div');
                topo.className = 'flex items-center gap-2';
                var doc = document.createElement('span');
                doc.className = 'inline-flex flex-shrink-0 items-center rounded px-1.5 py-0.5 text-sm font-bold text-white';
                doc.style.backgroundColor = a.tipoPessoa === 'PF' ? '#6b7280' : '#374151';
                doc.textContent = a.tipoPessoa === 'PF' ? 'CPF' : 'CNPJ';
                var nome = document.createElement('span');
                nome.className = 'min-w-0 flex-1 truncate text-sm font-semibold text-gray-900';
                nome.textContent = a.label || a.nome || a.documento || '';
                // Conta o que roda NESTE alvo, não o tamanho do carrinho: em lote misto os dois
                // números divergem, e é o primeiro que vira dinheiro.
                var rodamAqui = fontes.filter(function (cb) {
                    return jsonData(cb, 'tiposPessoa', []).indexOf(a.tipoPessoa) !== -1;
                }).length;

                var conta = document.createElement('span');
                conta.className = 'flex-shrink-0 text-sm text-gray-500';
                conta.textContent = rodamAqui === fontes.length
                    ? fontes.length + (fontes.length === 1 ? ' consulta' : ' consultas')
                    : rodamAqui + ' de ' + fontes.length + ' consultas';
                topo.appendChild(doc);
                topo.appendChild(nome);
                topo.appendChild(conta);
                var editar = document.createElement('button');
                editar.type = 'button'; editar.className = 'cfa-editar revisao-editar';
                editar.textContent = 'Editar dados'; editar.dataset.alvo = chave;
                editar.setAttribute('aria-label', 'Editar dados de ' + (a.nome || a.label || a.documento));
                editar.addEventListener('click', function () {
                    if (btnExecutar.dataset.ocupado) return;
                    retornoEdicaoParametros = { origem: 'revisao', alvo: chave };
                    fonteEmEdicao = null;
                    abrirDadosAlvo(chave);
                });
                topo.classList.add('cfa-revisao-alvo-topo');
                topo.appendChild(editar);
                linha.appendChild(topo);

                // Alvo que não roda nada sai do lote no servidor (não vira job, não conta, não é
                // cobrado). Dizer isso aqui evita que ele descubra pelo resultado vazio.
                if (rodamAqui === 0) {
                    var semNada = document.createElement('p');
                    semNada.className = 'mt-1 text-sm font-semibold leading-snug';
                    semNada.style.color = 'var(--ui-tint-amber-text)';
                    semNada.textContent = 'Nenhuma das consultas marcadas aceita este documento, este alvo não será consultado nem cobrado.';
                    linha.appendChild(semNada);
                }

                var lista = document.createElement('div');
                lista.className = 'mt-1.5 flex flex-wrap gap-1';
                fontes.forEach(function (cb) {
                    // Default `[]`, igual ao filtro e à compatibilidade. Com `['PJ']` um atributo
                    // ausente ou corrompido fazia a REVISÃO afirmar que a fonte roda para CNPJ e
                    // omitir o "não se aplica" — e a revisão existe justamente para não divergir
                    // do que vai ser executado. Vazio degrada para o aviso visível.
                    var aceitos = jsonData(cb, 'tiposPessoa', []);
                    var roda = aceitos.indexOf(a.tipoPessoa) !== -1;
                    var chip = document.createElement('span');
                    chip.className = 'inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-sm';
                    // Fonte que não aceita o documento deste alvo não roda nem cobra — dizer isso
                    // aqui é mais barato que o usuário descobrir no resultado.
                    chip.style.backgroundColor = roda ? 'var(--ui-surface-muted)' : 'var(--ui-tint-amber-bg)';
                    chip.style.color = roda ? 'var(--ui-text-soft)' : 'var(--ui-tint-amber-text)';
                    chip.style.borderColor = roda ? 'var(--ui-border-soft)' : 'var(--ui-tint-amber-border)';
                    // O sufixo repete no chip o que o aviso já disse em bloco: quem varre a lista
                    // alvo a alvo não volta ao topo para lembrar quais eram as pesquisas.
                    var ehPesquisa = cb.dataset.pesquisaProcessual === '1';
                    chip.textContent = (cb.dataset.nome || cb.value)
                        + (roda ? (ehPesquisa ? ' · pesquisa, não certidão' : '') : ' · não se aplica');
                    lista.appendChild(chip);
                });
                linha.appendChild(lista);
                caixa.appendChild(linha);
            });
        }

        // Chips das consultas escolhidas (etapa 2). Remover desmarca a checkbox do catálogo e
        // recalcula tudo.
        function renderConsultasSelecionadas() {
            var fontes = fontesMarcadas();
            chipsBox.innerHTML = '';
            if (fontes.length === 0) {
                chipsVazio.classList.remove('hidden');
                chipsBox.classList.add('hidden');
                salvarBloco.classList.add('hidden');
                return;
            }
            chipsVazio.classList.add('hidden');
            chipsBox.classList.remove('hidden');
            salvarBloco.classList.remove('hidden');

            fontes.forEach(function (cb) {
                var chip = document.createElement('span');
                chip.className = 'inline-flex items-center gap-1 rounded-full border border-gray-200 bg-gray-50 px-2 py-0.5 text-sm text-gray-700';
                var documentosLabel = cb.dataset.documentosLabel || 'CNPJ';
                // Nome + preço no `title`: o preço de CADA consulta repetido na faixa competia com
                // o total ("R$ X por alvo") que está a dois dedos dali, e era ele que fazia o chip
                // ocupar duas linhas em 390px. O número por consulta mora no catálogo, que é onde
                // se escolhe; aqui a faixa só lembra O QUE foi escolhido.
                chip.title = (cb.dataset.nome || cb.value) + ' · ' + (cb.dataset.cotaRotulo || brl(cb.dataset.preco)) + ' · ' + documentosLabel;
                var nome = document.createElement('span');
                nome.textContent = cb.dataset.nome || cb.value;
                chip.appendChild(nome);
                var documentos = document.createElement('span');
                // Selo soft (não mais sólido branco-no-escuro): numa faixa com 10 chips, 10 selos
                // sólidos gritavam mais que os nomes das consultas.
                documentos.className = 'inline-flex items-center rounded px-1 text-sm font-bold';
                if (documentosLabel === 'CPF e CNPJ') {
                    documentos.style.backgroundColor = 'var(--ui-tint-green-bg)'; documentos.style.color = 'var(--ui-tint-green-text)';
                } else if (documentosLabel === 'CPF') {
                    documentos.style.backgroundColor = 'var(--ui-surface-strong)'; documentos.style.color = 'var(--ui-text-soft)';
                } else {
                    documentos.style.backgroundColor = 'var(--ui-surface)'; documentos.style.color = 'var(--ui-action)';
                }
                documentos.textContent = documentosLabel;
                chip.appendChild(documentos);
                var x = document.createElement('button');
                x.type = 'button';
                // `chip-remover`: o CSS do celular cresce este alvo de toque (6x17px é mira de
                // mouse, não de dedo). Ver o bloco mobile de fontes.blade.php.
                x.className = 'chip-remover text-gray-500 hover:text-gray-700 font-bold';
                x.textContent = '×';
                x.addEventListener('click', function () { cb.checked = false; sincronizar(); });
                chip.appendChild(x);
                chipsBox.appendChild(chip);
            });
        }

        // Soma local da seleção POR ALVO, com a cota do plano já alocada (18/12/2026). O card traz
        // eixo, quanto sobra e o peso (`data-cota-*`); aloca-se na ordem da seleção, como o
        // `FranquiaCota::alocar` da revisão. Sem isto o rodapé dizia "R$ 6,45 por alvo" a quem tinha
        // as duas consultas na cota e a revisão dava R$ 0,00. O preço autoritativo continua sendo o
        // do calcular-custo, que conhece todos os alvos.
        function precoLocalPorAlvo(fontes) {
            var estimativa = window.estimarCotaConsultas(fontes.map(function (cb) {
                var d = cb.dataset;
                var cota = d.cotaEixo ? {
                    eixo: d.cotaEixo, restante: Number(d.cotaRestante), peso: Number(d.cotaPeso),
                    por_bloco: Number(d.cotaBloco) > 1, tamanho_bloco: Number(d.cotaBloco),
                    cartorio: d.cotaCartorio === '1', diaria: d.cotaDiaria === '1',
                } : null;
                return { alvo: 0, valor: Math.round(100 * Number(d.preco || 0)), cota: cota };
            }));
            return { preco: estimativa.total / 100, naCota: estimativa.cobertas, total: fontes.length,
                aCotar: estimativa.aCotar, atos: estimativa.atos };
        }

        function rotuloPrecoLocal(p) {
            if (p.atos > 0 && p.atos === p.total) return { valor: 'só emolumentos', sufixo: '' };
            if (p.aCotar) return { valor: 'Sob consulta', sufixo: 'na revisão' };
            if (p.naCota > 0 && p.preco === 0) return { valor: 'Na Cota do Plano', sufixo: '' };
            return { valor: brl(p.preco), sufixo: 'por alvo' + (p.naCota > 0 ? ', mais ' + p.naCota + ' na cota' : '') };
        }

        // Espelho da seleção no cabeçalho da etapa 2: contagem + preço local com a cota alocada
        // (`precoLocalPorAlvo`). O preço autoritativo continua sendo o do calcular-custo.
        function atualizarContadoresSelecao() {
            var fontes = fontesMarcadas();
            var rotulo = rotuloPrecoLocal(precoLocalPorAlvo(fontes));
            var cont = document.getElementById('etapa2-contagem');
            var pv = document.getElementById('etapa2-preco');
            var sufixo = document.getElementById('etapa2-preco-sufixo');
            if (cont) cont.textContent = String(fontes.length);
            if (pv) {
                pv.textContent = rotulo.valor;
                // "na cota do plano" é frase, não valor: sem a fonte de número e na cor da cota.
                var tudoNaCota = rotulo.sufixo === '' && fontes.length > 0;
                pv.classList.toggle('font-mono', !tudoNaCota);
                pv.style.color = tudoNaCota ? 'var(--ui-tint-green-text)' : '';
                pv.style.fontWeight = tudoNaCota ? '600' : '';
            }
            if (sufixo) {
                sufixo.textContent = rotulo.sufixo;
                sufixo.hidden = rotulo.sufixo === '';
            }
        }

        // Realça (inline style — garante render sem depender de variante Tailwind nova) o card da
        // consulta marcada no catálogo.
        function pintarCards() {
            container.querySelectorAll('label.fonte-opt').forEach(function (label) {
                var cb = label.querySelector('input[name="fontes[]"]');
                var marca = label.querySelector('.fonte-opt-marca');
                if (cb && cb.checked) {
                    // Marcado = SELO + borda navy de 1px + tinta leve. Sem anel grosso: 2px de
                    // `box-shadow` em volta de 12 cards ao mesmo tempo pesava mais que o conteúdo
                    // deles, e o card selecionado parecia um erro de validação. Quem carrega o
                    // sinal agora é o selo — por isso a borda pode ser fina.
                    label.style.borderColor = COR_ACAO;
                    label.style.backgroundColor = 'var(--ui-tint-action-bg)';
                    label.style.boxShadow = '';
                    label.dataset.selecionada = '1';
                    if (marca) { marca.classList.remove('hidden'); marca.classList.add('flex'); }
                } else {
                    label.style.borderColor = '';
                    label.style.backgroundColor = '';
                    label.style.boxShadow = '';
                    label.dataset.selecionada = '0';
                    if (marca) { marca.classList.add('hidden'); marca.classList.remove('flex'); }
                }
            });

            atualizarTogglesLabels();
        }

        // "Selecionar todas"/"Limpar todas" — sempre sobre o RECORTE DO FILTRO, não sobre a página
        // visível (ver `todasCheckboxes`).
        function atualizarTogglesLabels() {
            var tt = document.getElementById('toggle-todas');
            if (tt) {
                var all = todasCheckboxes();
                var todos = all.length > 0 && all.every(function (cb) { return cb.checked; });
                tt.textContent = todos ? 'Limpar todas' : 'Selecionar todas';
            }
        }

        // Tipo de documento que o automatismo abaixo pôs no filtro da lista (null = nenhum).
        var tipoFiltradoPelasFontes = null;

        // Escape da trava por tipo: o usuário declarou que vai consultar CPF **e** CNPJ no mesmo
        // lote. Enquanto ligado, nada trava e a lista de alvos volta a mostrar os dois.
        //
        // 🔴 Existe porque o lote misto é caso REAL (CPF do sócio + CNPJ da empresa, cada consulta
        // rodando no seu alvo) e foi para ele que a matriz por par (fonte, alvo) nasceu em
        // 2026-08-17. Travar sem saída devolveria o `every` que ela veio matar. Some sozinho
        // quando a seleção esvazia — declaração de um lote não vale para o lote seguinte.
        var travaTipoLiberada = false;

        // O ÚNICO tipo de documento que a seleção atual alcança, ou `null` quando ela alcança os
        // dois (ou nenhum). É o eixo das duas regras: filtra a lista de alvos e trava os cards do
        // outro tipo. Uma conta só, para os dois lados nunca discordarem.
        function tipoUnicoBrutoDaSelecao() {
            var aceitaPf = algumaFonteMarcadaAceita('PF');
            var aceitaPj = algumaFonteMarcadaAceita('PJ');

            return aceitaPf && !aceitaPj ? 'PF' : (aceitaPj && !aceitaPf ? 'PJ' : null);
        }

        function tipoUnicoDaSelecao() {
            return travaTipoLiberada ? null : tipoUnicoBrutoDaSelecao();
        }

        var docDe = function (tipoPessoa) { return tipoPessoa === 'PF' ? 'CPF' : 'CNPJ'; };
        var outroTipo = function (tipoPessoa) { return tipoPessoa === 'PF' ? 'PJ' : 'PF'; };

        // Seleção que só roda em UM tipo de documento filtra a lista por esse tipo. Sem isto, a
        // pessoa com uma consulta só-CPF marcada recebia a base inteira apagada — medido: 103 das
        // 123 linhas travadas, todas dizendo a mesma coisa. Só mexe no filtro enquanto ele estiver
        // no automático: escolha manual do usuário manda, e o que este código pôs, este código
        // tira quando a seleção deixa de ser de um tipo só.
        function sincronizarFiltroTipoPorFontes() {
            if (!filtroTipoPessoa || !busca) return;
            var tipoUnico = tipoUnicoDaSelecao();
            if (tipoUnico === tipoFiltradoPelasFontes) return;

            if (tipoFiltradoPelasFontes && filtroTipoPessoa.value === tipoFiltradoPelasFontes) {
                filtroTipoPessoa.value = '';
            }
            tipoFiltradoPelasFontes = tipoUnico;
            if (tipoUnico && filtroTipoPessoa.value === '') filtroTipoPessoa.value = tipoUnico;
            if (etapaAtual === 2) carregarAlvos(busca.value.trim());
        }

        // ===== Modal "falta um alvo para esta consulta" =====
        // Três saídas, porque há três intenções por trás do mesmo estado:
        //   1. quem quer CPF **e** CNPJ escolhe o alvo que falta (a consulta fica de pé);
        //   2. quem marcou a consulta por engano tira ela;
        //   3. quem clicou no alvo errado desfaz o alvo.
        var modalSemAlvo = document.getElementById('modal-sem-alvo');
        var modalSemAlvoFontes = [];

        function nomeDaFonte(cb) { return cb.dataset.nome || cb.value; }

        function tipoQueFalta(cb) {
            var label = cb.closest('label.fonte-opt');
            var aceitos = jsonData(label || cb, 'tiposPessoa', ['PJ']);
            return aceitos.indexOf('PF') !== -1 ? 'PF' : 'PJ';
        }

        // Rótulo dos alvos já escolhidos, por tipo: "1 CNPJ", "2 CPFs e 1 CNPJ".
        function resumoDosAlvos() {
            var n = { PF: 0, PJ: 0 };
            Object.keys(alvos).forEach(function (chave) {
                var t = alvos[chave].tipoPessoa === 'PF' ? 'PF' : 'PJ';
                n[t]++;
            });
            var partes = [];
            if (n.PF) partes.push(n.PF + (n.PF === 1 ? ' CPF' : ' CPFs'));
            if (n.PJ) partes.push(n.PJ + (n.PJ === 1 ? ' CNPJ' : ' CNPJs'));
            return partes.join(' e ') || 'nenhum alvo';
        }

        // Nome do alvo que entrou na última mudança — é o que a saída "Desfazer" vai remover.
        function alvoRecemAdicionado() {
            if (!alvosAntesDaMudanca) return null;
            var novos = Object.keys(alvos).filter(function (chave) {
                return !alvosAntesDaMudanca[chave];
            });
            if (novos.length !== 1) return null;
            return alvos[novos[0]].nome || alvos[novos[0]].label || null;
        }

        function abrirModalSemAlvo(fontes) {
            if (!modalSemAlvo || !modalSemAlvo.classList.contains('hidden')) return;
            modalSemAlvoFontes = fontes.slice();

            var docs = [];
            fontes.forEach(function (cb) {
                var doc = tipoQueFalta(cb) === 'PF' ? 'CPF' : 'CNPJ';
                if (docs.indexOf(doc) === -1) docs.push(doc);
            });
            var docsTexto = docs.join(' e ');

            var def = function (id, texto) {
                var el = document.getElementById(id);
                if (el) el.textContent = texto;
            };

            def('modal-sem-alvo-titulo', fontes.length === 1
                ? ('Falta um ' + docsTexto + ' para esta consulta')
                : ('Faltam alvos para ' + fontes.length + ' consultas'));

            // A frase evita "tipo de documento aceito pela fonte": quem compra uma certidão não
            // pensa em catálogo, pensa em "quero consultar fulano".
            def('modal-sem-alvo-texto', fontes.length === 1
                ? ('“' + nomeDaFonte(fontes[0]) + '” só consulta ' + docsTexto + '. Como você ainda não escolheu nenhum ' + docsTexto + ', ela não teria em quem rodar.')
                : ('Estas consultas só rodam em ' + docsTexto + ', e nenhum dos alvos escolhidos é desse tipo.'));

            def('modal-sem-alvo-tem', resumoDosAlvos());
            def('modal-sem-alvo-precisa', fontes.length === 1
                ? ('1 ' + docsTexto)
                : ('pelo menos 1 ' + docsTexto));

            // Com mais de uma consulta na mesma situação, cada uma se nomeia — "2 consultas" sem
            // dizer quais obriga a fechar o modal para descobrir.
            var lista = document.getElementById('modal-sem-alvo-lista');
            if (lista) {
                lista.innerHTML = '';
                if (fontes.length > 1) {
                    fontes.forEach(function (cb) {
                        var li = document.createElement('li');
                        li.className = 'flex items-center justify-between gap-3 px-3 py-1.5';
                        var nome = document.createElement('span');
                        nome.className = 'min-w-0 truncate text-sm text-gray-700';
                        nome.textContent = nomeDaFonte(cb);
                        li.appendChild(nome);
                        var selo = document.createElement('span');
                        selo.className = 'flex-shrink-0 rounded px-1.5 py-0.5 text-sm font-bold';
                        selo.style.backgroundColor = 'var(--ui-tint-amber-bg)';
                        selo.style.color = 'var(--ui-tint-amber-text)';
                        selo.textContent = tipoQueFalta(cb) === 'PF' ? 'CPF' : 'CNPJ';
                        li.appendChild(selo);
                        lista.appendChild(li);
                    });
                }
                lista.classList.toggle('hidden', fontes.length < 2);
            }

            def('modal-sem-alvo-manter-titulo', 'Escolher um ' + docsTexto + ' agora');
            def('modal-sem-alvo-manter-ajuda', fluxoPorAlvo
                ? 'Volte à seleção de alvos para adicionar o documento que falta. Suas consultas ficam guardadas.'
                : 'Abro a lista já filtrada, só com ' + docsTexto + '. Todas as consultas continuam escolhidas.');
            def('modal-sem-alvo-remover-titulo', fontes.length === 1
                ? 'Tirar essa consulta'
                : 'Tirar essas consultas');
            def('modal-sem-alvo-remover-ajuda', 'Sigo só com o que roda nos alvos que você já escolheu.');

            var recem = alvoRecemAdicionado();
            def('modal-sem-alvo-desfazer-ajuda', recem
                ? ('Tiro “' + recem + '” da seleção e volto para antes desta escolha.')
                : 'Volto para antes desta escolha.');

            var desfazer = document.getElementById('modal-sem-alvo-desfazer');
            // Sem estado anterior guardado não há o que desfazer (entrada por prefill, por
            // exemplo): a opção sai em vez de mentir.
            if (desfazer) desfazer.classList.toggle('hidden', !alvosAntesDaMudanca);

            modalSemAlvo.classList.remove('hidden');
        }

        function fecharModalSemAlvo() {
            if (modalSemAlvo) modalSemAlvo.classList.add('hidden');
            modalSemAlvoFontes = [];
        }

        if (modalSemAlvo) {
            var btnManter = document.getElementById('modal-sem-alvo-manter');
            var btnRemover = document.getElementById('modal-sem-alvo-remover');
            var btnDesfazer = document.getElementById('modal-sem-alvo-desfazer');

            // 1. Mantém a consulta e prepara a busca do alvo que falta: filtra a lista por aquele
            //    tipo de documento e leva o foco para a busca. É o caminho de quem quer os dois.
            if (btnManter) btnManter.addEventListener('click', function () {
                if (fluxoPorAlvo) { fecharModalSemAlvo(); voltarAosAlvos(); return; }
                var tipoAlvo = modalSemAlvoFontes.length ? tipoQueFalta(modalSemAlvoFontes[0]) : null;
                modalSemAlvoFontes.forEach(function (cb) {
                    if (fontesMantidasSemAlvo.indexOf(cb.value) === -1) fontesMantidasSemAlvo.push(cb.value);
                });
                fecharModalSemAlvo();

                // A lista abre PRONTA para a busca que falta: filtro no tipo pedido, campo de
                // texto VAZIO e a lista inteira à mostra. Herdar o termo digitado antes seria
                // entregar a lista filtrada por um nome que a pessoa procurava para OUTRO tipo de
                // documento — ela clicaria em "escolher um CNPJ" e veria "nenhum resultado".
                if (tipoAlvo && filtroTipoPessoa) {
                    filtroTipoPessoa.value = tipoAlvo;
                    // O filtro só existe na tela quando o painel está aberto; deixá-lo aplicado e
                    // escondido é o mesmo que a lista filtrar sozinha, sem dizer por quê.
                    if (filtros) filtros.classList.remove('hidden');
                    // 🔴 `null`, não `tipoAlvo`: daqui em diante este filtro é ESCOLHA (feita no
                    // modal, em nome do usuário) e não automatismo. Registrado como automático, o
                    // `sincronizarFiltroTipoPorFontes` da linha seguinte o considerava seu e o
                    // limpava na mesma hora — medido: o botão abria a lista com os 123 alvos dos
                    // dois tipos, exatamente o que ele existe para evitar.
                    tipoFiltradoPelasFontes = null;
                }
                if (busca) busca.value = '';
                // Lista inteira à mostra: o botão promete "abro a lista já filtrada", e uma lista
                // recolhida obrigaria a um segundo clique para ver o que se prometeu.
                modoTodos = true;
                if (verTodosBtn) {
                    verTodosBtn.setAttribute('aria-expanded', 'true');
                    var chevAberto = verTodosBtn.querySelector('.chev-todos');
                    if (chevAberto) chevAberto.style.transform = 'rotate(180deg)';
                    var labelAberto = verTodosBtn.querySelector('.ver-todos-label');
                    if (labelAberto) labelAberto.textContent = 'Ocultar lista';
                }

                // `sincronizar` ANTES da carga: ele repinta o catálogo e pode pedir a própria
                // busca, e duas requisições em voo respondem fora de ordem — a última a chegar
                // manda, e não é necessariamente a que tem o filtro.
                sincronizar();
                carregarAlvos('');
                rolarPara(document.getElementById('card-alvos'));
                if (busca) busca.focus();
            });

            // 2. Tira a consulta (o comportamento antigo, agora escolhido e nomeado na faixa).
            if (btnRemover) btnRemover.addEventListener('click', function () {
                modalSemAlvoFontes.forEach(function (cb) {
                    cb.checked = false;
                    var nome = nomeDaFonte(cb);
                    if (fontesTiradasPorAlvo.indexOf(nome) === -1) fontesTiradasPorAlvo.push(nome);
                });
                fecharModalSemAlvo();
                sincronizar();
            });

            // 3. Desfaz a última mudança de alvos e recarrega a lista (as linhas guardam o estado
            //    marcado no próprio DOM, então repintá-las é mais barato que consertar cada uma).
            if (btnDesfazer) btnDesfazer.addEventListener('click', function () {
                if (alvosAntesDaMudanca) {
                    Object.keys(alvos).forEach(function (chave) { delete alvos[chave]; });
                    Object.keys(alvosAntesDaMudanca).forEach(function (chave) {
                        alvos[chave] = alvosAntesDaMudanca[chave];
                    });
                }
                fecharModalSemAlvo();
                sincronizar();
                if (busca) carregarAlvos(busca.value.trim());
            });

            var fundo = document.getElementById('modal-sem-alvo-backdrop');
            // Clicar fora = adiar a decisão, não decidir. A consulta continua marcada e o modal
            // volta na próxima mudança de alvo, porque o conflito continua de pé.
            if (fundo) fundo.addEventListener('click', fecharModalSemAlvo);
        }

        // Guarda o estado dos alvos ANTES de uma mudança, para o "Desfazer este alvo".
        function guardarAlvosAntesDaMudanca() {
            alvosAntesDaMudanca = {};
            Object.keys(alvos).forEach(function (chave) { alvosAntesDaMudanca[chave] = alvos[chave]; });
        }

        // Sincroniza TODAS as superfícies após qualquer mudança de seleção de consultas.
        function sincronizar() {
            if (fluxoPorAlvo && Object.keys(alvos).length === 0) {
                guardarAlvosDoPiloto();
                voltarAosAlvos();
                return;
            }

            // O escape é declaração DESTE lote: some quando a seleção esvazia, senão a próxima
            // seleção nasceria destravada por causa de um clique que o usuário já esqueceu.
            if (fontesMarcadas().length === 0) travaTipoLiberada = false;

            // Sem consulta, o retorno ao catálogo inicia uma nova seleção de documentos.
            if (!fluxoPorAlvo && etapaAtual === 2 && fontesMarcadas().length === 0) {
                Object.keys(alvos).forEach(function (chave) { delete alvos[chave]; });
                alvosAntesDaMudanca = null;
                janelaPulada = {};
            }
            // Trocar a CND marcada muda a lista de estados oferecidos; a seleção guardada tem de
            // acompanhar, ANTES de qualquer superfície repintar com um estado que saiu da lista.
            Object.keys(alvos).forEach(function (chaveAlvo) { podarUfsCnd(alvos[chaveAlvo]); });
            guardarFontesDoPiloto();
            atualizarCompatibilidade();
            sincronizarFiltroTipoPorFontes();
            aplicarFiltrosConsultas();
            atualizarLinhasAlvos();
            renderConsultasSelecionadas();
            atualizarContadoresSelecao();
            pintarCards();
            marcarPlanoAtivo();
            renderSelecionados();
            // `atualizarResumo` já chama `atualizarEtapas` no fim da parte síncrona (é o que faz o
            // gate reavaliar enquanto o usuário digita) — não repetir aqui.
            atualizarResumo();
            renderRevisao();
            if (etapaAtual === 2 && fontesMarcadas().length === 0) {
                irParaEtapa(1);
            }
            talvezAbrirFilaPendentes();
        }

        // Assinatura canônica da seleção atual — base única da marca do kit/preset ativo e do
        // toggle de desmarcar (clicar de novo no kit já aplicado).
        function chaveSelecao() {
            return fontesMarcadas().map(function (cb) { return cb.value; }).sort().join('|');
        }

        // Linha do kit/preset cuja lista de fontes bate EXATAMENTE com a seleção atual fica marcada
        // (bolinha preenchida + fundo). Ajustou uma consulta → some a marca, igual ao desconto.
        function marcarPlanoAtivo() {
            var selecao = chaveSelecao();
            container.querySelectorAll('.kit-preset, .preset-pessoal').forEach(function (card) {
                var chaves = jsonData(card, 'fontes', []).slice().sort().join('|');
                var ativo = selecao !== '' && chaves === selecao;
                card.classList.toggle('bg-gray-50', ativo);
                var marca = card.querySelector('.plano-marca');
                if (marca) {
                    marca.style.backgroundColor = ativo ? COR_ACAO : '';
                    marca.classList.toggle('border-gray-900', ativo);
                    marca.classList.toggle('border-gray-300', !ativo);
                }
                var check = card.querySelector('.plano-check');
                if (check) check.classList.toggle('hidden', !ativo);
            });
        }

        // Alguma fonte sensível (dado LGPD art. 11) marcada? Dispara a exigência da declaração.
        function temSensivelMarcada() {
            return fontesMarcadas().some(function (cb) { return cb.dataset.sensivel === '1'; });
        }

        // Mínimo de caracteres da finalidade: vem do `data-minimo` renderizado pelo blade
        // (config `advocacia.sensivel.finalidade_min`), que é o MESMO número que o controller
        // valida. Repetir "10" no JS era a cópia que ia divergir na primeira mudança de política.
        function minimoFinalidade() {
            var ta = document.getElementById('fontes-sensivel-finalidade');
            var min = ta ? parseInt(ta.getAttribute('data-minimo'), 10) : 0;

            return min > 0 ? min : 10;
        }

        // O texto declarado, ou '' — o preview de custo o manda ao servidor porque é ele que
        // decide se a fonte sensível entra na REPETIÇÃO (a declaração viaja congelada na
        // assinatura). Sem mandar, o "Depois" saía R$ 0,00 mesmo com a finalidade preenchida.
        function finalidadeDeclarada() {
            var ta = document.getElementById('fontes-sensivel-finalidade');

            return ta ? ta.value.trim() : '';
        }

        // Declaração de finalidade OK? (sensível exige o mínimo; sem sensível, sempre ok).
        function sensivelOk() {
            if (!temSensivelMarcada()) return true;
            var ta = document.getElementById('fontes-sensivel-finalidade');

            return !!ta && ta.value.trim().length >= minimoFinalidade();
        }

        // Card da declaração LGPD: nomeia as consultas sensíveis marcadas e marca o campo pendente.
        // Chamado pelo `atualizarResumo` (inclusive a cada tecla da finalidade), então tudo aqui é
        // reescrita idempotente de DOM pequeno. Contador e atalhos do motivo são a peça global de
        // todo campo de motivo (`public/js/finalidade-contador.js`, 15/12/2026): o contador próprio
        // daqui ("Motivo preenchido") e os chips "Comece por" eram uma segunda cópia na mesma tela.
        function sincronizarBlocoSensivel() {
            var bloco = document.getElementById('fontes-sensivel-bloco');
            if (!bloco) return;

            var sensiveis = fontesMarcadas().filter(function (cb) { return cb.dataset.sensivel === '1'; });
            bloco.classList.toggle('hidden', sensiveis.length === 0);
            if (sensiveis.length === 0) return;

            var lista = document.getElementById('fontes-sensivel-fontes');
            if (lista) {
                lista.innerHTML = '';
                if (fluxoPorAlvo) lista.textContent = sensiveis.map(function (cb) { return cb.dataset.nome || cb.value; }).join(' · ');
                (fluxoPorAlvo ? [] : sensiveis).forEach(function (cb) {
                    var chip = document.createElement('span');
                    chip.className = 'inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-sm font-semibold';
                    // Chip branco com contorno: o cartão inteiro é vermelho agora, e o
                    // fundo #fef2f2 antigo sumia dentro dele.
                    chip.style.backgroundColor = 'var(--ui-surface)';
                    chip.style.color = 'var(--ui-tint-red-text)';
                    chip.style.border = '1px solid #fca5a5';
                    chip.appendChild(document.createTextNode(cb.dataset.nome || cb.value));

                    // Saída pelo próprio card: sem isto, quem não quer declarar finalidade tinha
                    // de voltar à etapa 1 e caçar a consulta que disparou a exigência.
                    var tirar = document.createElement('button');
                    tirar.type = 'button';
                    tirar.className = 'chip-remover font-bold leading-none';
                    tirar.textContent = '×';
                    tirar.title = 'Tirar esta consulta da seleção';
                    tirar.addEventListener('click', function () {
                        cb.checked = false;
                        sincronizar();
                    });
                    chip.appendChild(tirar);
                    lista.appendChild(chip);
                });
            }

            var ta = document.getElementById('fontes-sensivel-finalidade');
            if (ta && fluxoPorAlvo) {
                var escrito = ta.value.trim().length;
                var minimo = minimoFinalidade();
                ta.setAttribute('aria-invalid', escrito < minimo ? 'true' : 'false');
                bloco.dataset.pendente = escrito < minimo ? '1' : '0';
            }
        }


        // Payload dos alvos — UM construtor só, usado pelo preview de preço e pelo executar.
        //
        // Duas listas separadas já custaram caro duas vezes no mesmo dia: primeiro os campos do
        // imóvel ficaram de fora do POST (a tela dava tudo preenchido, o backend reclamava de campo
        // vazio); depois o preview cotou sem alvo e mostrou o piso da vitrine enquanto o executar
        // debitava o preço real do cartório. Quem calcula preço tem que ver exatamente o que quem
        // cobra vai ver.
        function montarAlvosPayload() {
            var participanteIds = [];
            var clienteIds = [];
            var dadosPf = [];

            Object.keys(alvos).forEach(function (chave) {
                var a = alvos[chave];
                (a.tipo === 'participante' ? participanteIds : clienteIds).push(a.id);
                var payload = {
                    tipo: a.tipo,
                    id: a.id,
                    documento: a.documento || '',
                    // Tipo do documento DESTE alvo. Não precifica nada, mas decide aplicabilidade:
                    // sem ele o preview não sabe que a fonte PJ-only sai da conta neste alvo e
                    // devolveria um total maior do que o débito. Ver
                    // docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md.
                    tipo_pessoa: a.tipoPessoa || '',
                    nome: (a.dadosPf && a.dadosPf.nome) || a.nome || '',
                    birthdate: (a.dadosPf && a.dadosPf.birthdate) || '',
                    nome_mae: (a.dadosPf && a.dadosPf.nome_mae) || '',
                    nome_pai: (a.dadosPf && a.dadosPf.nome_pai) || '',
                    uf_nascimento: (a.dadosPf && a.dadosPf.uf_nascimento) || '',
                    uf: (a.dadosPf && a.dadosPf.uf) || '',
                    titulo_eleitoral: (a.dadosPf && a.dadosPf.titulo_eleitoral) || '',
                    // Documento de identidade do atestado da SSP-SP (não persistidos no perfil).
                    genero: (a.dadosPf && a.dadosPf.genero) || '',
                    rg: (a.dadosPf && a.dadosPf.rg) || '',
                    orgao_expedidor: (a.dadosPf && a.dadosPf.orgao_expedidor) || '',
                    uf_rg: (a.dadosPf && a.dadosPf.uf_rg) || '',
                    rg_digito: (a.dadosPf && a.dadosPf.rg_digito) || '',
                    rg_expedicao: (a.dadosPf && a.dadosPf.rg_expedicao) || '',
                    cin_expedicao: (a.dadosPf && a.dadosPf.cin_expedicao) || ''
                };
                payload.preconsulta_token = (a.dadosPf && a.dadosPf.preconsulta_token) || '';
                if (ambientalPJ(a)) payload.cnpj_abrangencia = abrangenciaAmbiental(a);
                if (cndMultiAtiva(a) && Array.isArray(a.dadosPf.cnd_estadual_ufs)) {
                    payload.cnd_estadual_ufs = a.dadosPf.cnd_estadual_ufs.slice();
                }

                // Campos de ALVO saem de CAMPOS_ALVO — o MESMO array que desenha os inputs. Campo
                // novo aparece aqui sozinho; numa lista escrita à mão, ficaria esquecido.
                CAMPOS_ALVO.forEach(function (campo) {
                    payload[campo.chave] = (a.dadosPf && a.dadosPf[campo.chave]) || '';
                });

                dadosPf.push(payload);
            });

            return { participanteIds: participanteIds, clienteIds: clienteIds, dadosPf: dadosPf };
        }

        function invalidarPreconsultasCpfDaAba() {
            Object.keys(alvos).forEach(function (chave) {
                var dados = alvos[chave] && alvos[chave].dadosPf;
                if (dados) delete dados.preconsulta_token;
            });
            preconsultasCpfDaAba = Object.create(null);
        }

        // "Total" quando o número é o que será debitado; "A partir de" quando ainda é o piso da
        // vitrine (fonte de repasse sem cartório cotado). A palavra é o contrato com o usuário: um
        // piso rotulado como total é autorização para um valor e cobrança de outro.
        function marcarPrecoEstimado(estimado) {
            var rotulo = document.getElementById('fontes-resumo-total-rotulo');
            var nota = document.getElementById('fontes-resumo-estimado');
            if (rotulo) rotulo.textContent = estimado ? 'A partir de' : 'Total';
            if (nota) nota.classList.toggle('hidden', !estimado);
        }

        // Opções dos campos de escopo que são LISTA fechada — hoje só `comarca`, com as 298 do
        // TJMG (`App\Support\ComarcaTjmg`). Servidas pela tela em `#fontes-opcoes-escopo`, porque
        // são o rol da ORIGEM: escrever a lista aqui a deixaria envelhecer sozinha quando o
        // tribunal mudasse de versão, e comarca inexistente é consulta que fica indisponível.
        // Município → comarca competente (só as cidades que NÃO são sede). Serve para o campo
        // nascer preenchido para os 853 municípios, e não só para as 298 sedes.
        var COMARCA_POR_MUNICIPIO = (function () {
            var tag = document.getElementById('fontes-comarca-por-municipio');
            if (!tag) return {};
            try { return JSON.parse(tag.textContent) || {}; } catch (e) { return {}; }
        })();

        var OPCOES_ESCOPO = (function () {
            var tag = document.getElementById('fontes-opcoes-escopo');
            if (!tag) return {};
            try { return JSON.parse(tag.textContent) || {}; } catch (e) { return {}; }
        })();

        // Escopo geográfico das fontes que dependem da UF do alvo (declarado em
        // `advocacia.catalogo_fontes.*.uf_escopo`). Lido uma vez; ausente = catálogo sem escopo.
        var escopoUfPorFonte = (function () {
            var tag = document.getElementById('fontes-escopo-uf');
            if (!tag) return {};
            try { return JSON.parse(tag.textContent) || {}; } catch (e) { return {}; }
        })();

        /**
         * Aviso de alvo fora do escopo da fonte, ANTES do pagamento.
         *
         * Não trava nada de propósito: dívida inscrita em SP, processo no TRF5 e inquérito no MP-SP
         * existem contra empresa de qualquer UF — barrar por domicílio produziria falso negativo. As
         * fontes marcadas com `bloqueia` são as que a própria origem só responde por aquele estado
         * (a JUCESP é o registro das empresas paulistas); elas recusam na execução, sem cobrar, e o
         * texto muda o verbo para dizer isso.
         *
         * Alvo sem UF conhecida NÃO gera aviso: em PJ o cadastro grátis roda antes de tudo e traz a
         * UF autoritativa da RFB, então alertar "pode não ser de SP" antes disso seria ruído em
         * cima de todo mundo.
         */
        function atualizarAvisoEscopo(fontes) {
            var aviso = document.getElementById('fontes-escopo-aviso');
            if (!aviso) return;

            // A UF que vale é a ESCOLHIDA, com o cadastro como default — a mesma precedência do
            // `montarAlvo` no backend. Lendo só o cadastro, o aviso continuaria dizendo "o alvo é
            // de SP" depois de o usuário ter trocado para RJ justamente para alcançar a fonte.
            var ufsDosAlvos = Object.keys(alvos)
                .map(function (k) {
                    var a = alvos[k];
                    return String((a.dadosPf && a.dadosPf.uf) || a.uf || '').toUpperCase();
                })
                .filter(Boolean);

            var linhas = [];
            fontes.forEach(function (cb) {
                var escopo = escopoUfPorFonte[cb.value];
                if (!escopo || ufsDosAlvos.length === 0) return;
                var fora = ufsDosAlvos.filter(function (uf) { return escopo.ufs.indexOf(uf) === -1; });
                if (fora.length === 0) return;
                var ufsFora = fora.filter(function (uf, i) { return fora.indexOf(uf) === i; }).join(', ');
                // Dois pontos depois do nome, não travessão: metade dos nomes de fonte já tem um
                // ("PGE-SP — Dívida Ativa"), e a frase virava uma fila de travessões.
                // Frase própria da fonte vence a genérica: há escopo que não é "onde o alvo mora",
                // e sim "onde o ato aconteceu" — dizer "pode não encontrar" ali descreveria errado.
                if (escopo.aviso) {
                    linhas.push('<strong>' + esc(escopo.nome) + '</strong>: ' + esc(escopo.aviso)
                        + ' ' + (fora.length === 1 ? 'O alvo é de ' : fora.length + ' alvos são de ') + esc(ufsFora) + '.');
                    return;
                }
                linhas.push('<strong>' + esc(escopo.nome) + '</strong>: cobre ' + esc(escopo.ufs.join('/'))
                    + ', e ' + (fora.length === 1 ? 'o alvo é de ' : fora.length + ' alvos são de ') + esc(ufsFora)
                    + (escopo.bloqueia ? '. Não roda para eles, e não é cobrada.' : '. Pode não haver o que encontrar.'));
            });

            aviso.innerHTML = linhas.join('<br>');
            aviso.classList.toggle('hidden', linhas.length === 0);
        }

        /** Chave da frequência marcada na etapa 3. `uma_vez` = não cria assinatura (default). */
        function frequenciaEscolhida() {
            if (fluxoPorAlvo && !monitoramentoPorAlvo) return 'uma_vez';
            var marcado = container.querySelector('input[name="consulta-frequencia"]:checked');
            return marcado ? marcado.value : 'uma_vez';
        }

        /** Dias entre ciclos da escolha atual, ou 0 quando não repete. */
        function frequenciaDias() {
            if (fluxoPorAlvo) return 0;
            var marcado = container.querySelector('input[name="consulta-frequencia"]:checked');
            return marcado ? (parseInt(marcado.dataset.dias, 10) || 0) : 0;
        }

        /**
         * Rótulo da frequência marcada, para o resumo do passo 3 na trilha.
         *
         * Lê o TEXTO DIRETO do rótulo do radio (o complemento cinza "· roda agora e pronto" mora
         * num `<span>` filho e fica de fora) em vez de repetir aqui o mapa
         * `FrequenciaMonitoramento::ROTULO` que o blade já imprime — duas listas do mesmo
         * vocabulário divergem no dia em que entrar uma cadência nova.
         */
        function frequenciaRotulo() {
            var marcado = container.querySelector('input[name="consulta-frequencia"]:checked');
            if (!marcado) return '';

            var rotulo = marcado.parentElement && marcado.parentElement.querySelector('span');
            var texto = '';
            if (rotulo) {
                Array.prototype.forEach.call(rotulo.childNodes, function (no) {
                    if (no.nodeType === 3) texto += no.textContent;
                });
            }

            return texto.trim() || marcado.value;
        }

        /**
         * O segundo número da revisão e os dois avisos que ele exige.
         *
         * 🔴 "Hoje R$ X" e "depois R$ Y" NÃO são o mesmo valor sempre que a seleção tem fonte que
         * não pode ser monitorada: ela roda no lote de agora e fica de fora da assinatura. Quem
         * decide o que é monitorável é o SERVIDOR (`monitoravel` do calcular-custo) — a regra
         * depende do tipo de pessoa do alvo e do catálogo, e recalculá-la aqui a faria divergir.
         * Até a resposta chegar, `previewMonitoravel` é null e a tela não promete valor nenhum.
         */
        function atualizarRecorrencia() {
            var caixa = document.getElementById('fontes-resumo-recorrencia');
            var barradasEl = document.getElementById('freq-barradas');
            var jaEl = document.getElementById('freq-ja-monitorado');
            if (!caixa) return;

            var dias = frequenciaDias();
            var repete = frequenciaEscolhida() !== 'uma_vez' && dias > 0;

            if (btnExecutar && !btnExecutar.dataset.ocupado) {
                btnExecutar.textContent = fluxoPorAlvo
                    ? (quantidadeDadosPendentes() ? 'Preencher dados' : rotuloExecutarPiloto)
                    : (repete ? 'Executar e monitorar' : 'Executar consulta');
            }

            if (!repete) {
                caixa.classList.add('hidden');
                if (barradasEl) barradasEl.classList.add('hidden');
                var renovOcultoEl = document.getElementById('freq-renovacao');
                if (renovOcultoEl) renovOcultoEl.classList.add('hidden');
                if (jaEl) jaEl.classList.add('hidden');
                return;
            }

            var mon = previewMonitoravel;
            var nAlvos = (mon && mon.alvos) || 0;
            // Todos os alvos escolhidos (o `mon.alvos` conta só os que têm fonte monitorável).
            var nAlvosTotal = Object.keys(alvos).length;
            var porCiclo = (mon && mon.custo_ciclo_reais) || 0;

            caixa.classList.remove('hidden');
            document.getElementById('fontes-resumo-ciclo').textContent = mon ? brl(porCiclo) : '-';
            document.getElementById('fontes-resumo-ciclo-detalhe').textContent = mon
                ? 'a cada ' + dias + (dias === 1 ? ' dia' : ' dias') + ' · '
                    + nAlvos + (nAlvos === 1 ? ' alvo monitorado' : ' alvos monitorados')
                : 'conferindo o que pode ser monitorado…';
            // Na cadência mensal a projeção É o valor do ciclo: repetir "Estimativa por mês:
            // R$ 8,00" logo abaixo de "Depois R$ 8,00 · a cada 30 dias" são três linhas dizendo o
            // mesmo número, e o leitor procura a diferença que não existe.
            var mesEl = document.getElementById('fontes-resumo-ciclo-mes');
            var mostrarMes = mon && dias !== 30;
            mesEl.textContent = mostrarMes ? 'Estimativa por mês: ' + brl(porCiclo * (30 / dias)) : '';
            mesEl.style.display = mostrarMes ? '' : 'none';

            // Fonte sensível na repetição: o cliente precisa saber que a finalidade que ele
            // acabou de escrever passa a valer para os próximos ciclos, e não só para hoje.
            var sensivelEl = document.getElementById('freq-sensivel');
            if (sensivelEl) {
                var mostrarSensivel = temSensivelMarcada() && sensivelOk();
                sensivelEl.textContent = mostrarSensivel
                    ? 'A finalidade declarada acima fica guardada nesta assinatura e é registrada a '
                        + 'cada repetição: é ela que autoriza as consultas a dado sensível dos '
                        + 'próximos ciclos. Encerrado o motivo, cancele o monitoramento.'
                    : '';
                sensivelEl.classList.toggle('hidden', !mostrarSensivel);
            }

            // O que ficou de fora da assinatura, NOMEADO. Sem isto o cliente sai achando que
            // vigia a fonte sensível que acabou de consultar.
            if (barradasEl) {
                var barradas = (mon && mon.barradas) || [];
                if (barradas.length) {
                    // `parcial` = a fonte entra na repetição de alguns alvos e não de outros (lote
                    // misto PF+PJ). Dizer "não entra" ali seria falso para metade da seleção.
                    barradasEl.innerHTML = '<strong>Rodam agora, mas não entram na repetição:</strong><br>'
                        + barradas.map(function (b) {
                            var onde = b.parcial
                                ? ' <em>(em ' + b.alvos_barrados + ' de ' + nAlvosTotal + ' alvos)</em>'
                                : '';
                            // Recusa com saída: o servidor diz para onde ir (hoje, a Vigilância). `href`
                            // sai do servidor e só aceita caminho interno; cor herdada do bloco, que já
                            // troca com o tema.
                            // `<br>` antes do link: colado na frase, saía "é na Vigilância Abrir a
                            // Vigilância" — a mesma palavra duas vezes, encostada, sem separação.
                            var destino = (b.destino_url && String(b.destino_url).charAt(0) === '/')
                                ? '<br><a href="' + esc(b.destino_url) + '" data-link style="display:inline-block;margin-top:2px;color:inherit;font-weight:600;text-decoration:underline;text-underline-offset:2px;">'
                                    + esc(b.destino_label || 'Abrir') + '</a>'
                                : '';
                            return esc(b.nome) + onde + ' - ' + esc(b.motivo_label) + destino;
                        }).join('<br>');
                    barradasEl.classList.remove('hidden');
                } else {
                    barradasEl.classList.add('hidden');
                }
            }

            // Sugestão (nunca recusa): certidão que entra na repetição e também renova por vencimento.
            var renovEl = document.getElementById('freq-renovacao');
            if (renovEl) {
                var renovaveis = (mon && mon.renovaveis) || [];
                if (renovaveis.length) {
                    renovEl.textContent = 'Também pode renovar por vencimento: '
                        + renovaveis.map(function (r) { return r.nome; }).join(', ')
                        + '. A renovação emite a certidão de novo quando ela vence.';
                    renovEl.classList.remove('hidden');
                } else {
                    renovEl.classList.add('hidden');
                }
            }

            // Alvo com assinatura viva: o servidor faz merge (une as fontes e reagenda), nunca
            // uma segunda assinatura. Dizer aqui evita o "assinei duas vezes?" na tela do lote.
            if (jaEl) {
                var rotulo = function (k) { return alvos[k].label || alvos[k].nome || alvos[k].documento || k; };
                var escolhidos = Object.keys(alvos);
                var mescla = escolhidos.filter(function (k) {
                    return jaMonitorados.indexOf(k) !== -1 && jaMonitoradosPorPlano.indexOf(k) === -1;
                }).map(rotulo);
                var porPlano = escolhidos.filter(function (k) {
                    return jaMonitoradosPorPlano.indexOf(k) !== -1;
                }).map(rotulo);

                var frases = [];
                if (mescla.length) {
                    frases.push((mescla.length === 1 ? 'Já monitorado: ' : 'Já monitorados: ') + mescla.join(', ')
                        + '. Estas consultas entram na assinatura que já existe, não criamos outra.');
                }
                // Plano legado: a assinatura NÃO é mesclada, e prometer soma aqui seria mentir
                // sobre o que o POST faz.
                if (porPlano.length) {
                    frases.push((porPlano.length === 1 ? 'Já monitorado por um plano: ' : 'Já monitorados por um plano: ')
                        + porPlano.join(', ')
                        + '. A assinatura por plano continua como está, a consulta de hoje roda, mas estas fontes não entram nela.');
                }

                jaEl.textContent = frases.join(' ');
                jaEl.classList.toggle('hidden', frases.length === 0);
            }
        }

        function quantidadeDadosPendentes() {
            return Object.keys(alvos).reduce(function (total, chave) {
                return total + pendenciasDoAlvo(chave).length;
            }, sensivelOk() ? 0 : 1);
        }

        function abrirPendenciasPiloto() {
            janelaPulada = {};
            var chave = alvosPendentes()[0] || Object.keys(alvos)[0];
            if (chave) abrirDadosAlvo(chave);
        }

        function atualizarAcaoPiloto() {
            if (!fluxoPorAlvo || !btnExecutar) return;
            var bloqueio = bloqueioDaEtapa(3);
            if (bloqueioOnr && fonteCartorioSelecionada()) bloqueio = bloqueioOnr;
            var confirmado = cotacaoPiloto.estado === 'confirmada';
            var pendencias = quantidadeDadosPendentes();
            var viaPix = pixPrimeiraConsultaDisponivel(pendencias, bloqueio);
            btnExecutar.disabled = !!btnExecutar.dataset.ocupado || (!pendencias && (!!bloqueio || (!confirmado && !viaPix)));
            var contagem = fontesMarcadas().length;
            // Spinner DENTRO do botão enquanto o servidor confere o valor: o botão cinza parado
            // com "Consultar agora" parecia quebrado, e quem não entende o motivo clica de novo ou
            // desiste. Só redesenha quando o estado muda — a cada tecla o spinner reiniciaria.
            var calculando = !pendencias && !bloqueio && cotacaoPiloto.estado === 'pendente'
                && contagem > 0 && Object.keys(alvos).length > 0;
            var rotuloBotao = calculando ? 'Calculando o valor…' : (pendencias ? 'Preencher dados'
                : (viaPix ? 'Pagar ' + brl(cotacaoPiloto.pix) + ' no Pix e consultar' : rotuloExecutarPiloto));
            if (!btnExecutar.dataset.ocupado && btnExecutar.dataset.rotulo !== rotuloBotao) {
                btnExecutar.dataset.rotulo = rotuloBotao;
                definirBotaoProcessando(btnExecutar, calculando, rotuloBotao);
            }
            if (barraInfo) {
                var valor = document.createElement('strong');
                valor.textContent = (confirmado || viaPix || cotacaoPiloto.semSaldo) ? 'Total ' + brl(cotacaoPiloto.total)
                    : (cotacaoPiloto.estado === 'pendente' ? 'Conferindo valor…' : 'Valor ainda não confirmado');
                var apoio = document.createElement('span');
                apoio.textContent = contagem + (contagem === 1 ? ' fonte' : ' fontes') + ' · '
                    + Object.keys(alvos).length + (Object.keys(alvos).length === 1 ? ' alvo' : ' alvos');
                barraInfo.replaceChildren(valor, apoio);
            }
            if (continuarMotivo) {
                var motivoPiloto = pendencias ? '' : (bloqueio || cotacaoPiloto.mensagem);
                if (motivoPiloto && motivoPiloto === bloqueioOnr) desenharAvisoOnr(continuarMotivo);
                else continuarMotivo.textContent = motivoPiloto;
                continuarMotivo.classList.toggle('hidden', !motivoPiloto || !contagem);
            }
            var recotar = document.getElementById('cfa-recotar');
            if (recotar) recotar.hidden = cotacaoPiloto.estado !== 'erro';
            // Pix da primeira consulta pago: a cotação refeita com o saldo novo dispara a consulta.
            if (executarAposPix && cotacaoPiloto.estado !== 'pendente') {
                executarAposPix = false;
                if (confirmado && !btnExecutar.disabled) setTimeout(function () { btnExecutar.click(); }, 0);
            }
            // "Consultar agora" da janela de dados: segue o clique assim que a cotação da tela em
            // que ele foi dado chegar. Tela mexida depois (versão nova) cancela e o botão volta a
            // esperar a pessoa. Saldo, Pix, confirmação de valor alto e cartório seguem com o
            // handler do botão, igual ao clique à mão. Antes do atalho: os dois juntos abririam a
            // confirmação do atalho e o clique enviaria por baixo dela.
            if (executarAposDados !== null && cotacaoPiloto.estado !== 'pendente') {
                var versaoPedida = executarAposDados;
                executarAposDados = null;
                if (versaoPedida === seqCalcularCusto && !pendencias && !btnExecutar.disabled) {
                    atalhoPendente = null;
                    setTimeout(function () { btnExecutar.click(); }, 0);
                }
            }
            if (alvoNoModal) pintarChromeModalAlvo();
            seguirAtalho(pendencias, bloqueio);
        }

        // Passo seguinte do atalho, reavaliado a cada mudança de estado do botão (cotação nova,
        // janela de dados fechada). Ver `atalhoPendente`.
        function seguirAtalho(pendencias, bloqueio) {
            if (!atalhoPendente || btnExecutar.dataset.ocupado || alvoNoModal) return;
            if (confirmarModal && !confirmarModal.classList.contains('hidden')) return;
            if (!fontesMarcadas().some(function (cb) { return cb.value === atalhoPendente.fonte; })) { atalhoPendente = null; return; }

            if (pendencias) {
                // Abre a janela UMA vez. Se ela pular, a tela normal cobra o dado — reabrir a
                // janela a cada tecla prenderia quem decidiu fazer outra coisa.
                if (!atalhoPendente.dadosAbertos) {
                    abrirPendenciasPiloto();
                    // Só conta como aberta se abriu: no boot a janela ainda pode não existir.
                    atalhoPendente.dadosAbertos = !!alvoNoModal;
                }
                return;
            }
            if (cotacaoPiloto.estado === 'pendente' || cotacaoPiloto.estado === 'vazia') return;
            if (cotacaoPiloto.estado !== 'confirmada' || bloqueio || btnExecutar.disabled) {
                // Saldo, erro de cotação, bloqueio: fica na tela normal, que mostra o motivo.
                atalhoPendente = null;
                return;
            }

            var atalho = atalhoPendente;
            atalhoPendente = null;
            var fontes = fontesMarcadas().map(function (cb) { return cb.value; });
            var alvosPayload = montarAlvosPayload();
            if (!alvosPayload.participanteIds.length && !alvosPayload.clienteIds.length) return;
            var motivos = [{ tipo: 'atalho', texto: descreverAtalho(atalho) }].concat(motivosConfirmacao());
            abrirConfirmacao(motivos, function () {
                enviarConsulta(fontes, alvosPayload.participanteIds, alvosPayload.clienteIds, alvosPayload.dadosPf);
            });
        }

        // "O que vai ser consultado", em linguagem de quem não conhece o catálogo.
        function descreverAtalho(atalho) {
            var cb = container.querySelector('input[name="fontes[]"][value="' + atalho.fonte + '"]');
            var nomeFonte = cb ? (cb.dataset.nome || atalho.fonte) : atalho.fonte;
            var alvo = alvos[atalho.ref];
            var quem = alvo ? (alvo.nome || (alvo.documento ? formatarDoc(alvo.documento) : '')) : '';
            var valor = String(atalho.valor || '');
            var oQue = atalho.campo === 'telefone'
                ? 'Telefone ' + formatarTelefoneAtalho(valor)
                : atalho.campo === 'placa' ? 'Placa ' + valor
                    : atalho.campo === 'imovel_matricula' ? 'Matrícula ' + valor : valor;

            return nomeFonte + ': ' + oQue + (quem ? ' · vinculada a ' + quem : '') + '.';
        }

        function formatarTelefoneAtalho(d) {
            d = String(d).replace(/\D/g, '').replace(/^55(?=\d{10,11}$)/, '');
            if (d.length === 11) return '(' + d.slice(0, 2) + ') ' + d.slice(2, 7) + '-' + d.slice(7);
            if (d.length === 10) return '(' + d.slice(0, 2) + ') ' + d.slice(2, 6) + '-' + d.slice(6);

            return d;
        }

        function atualizarResumo() {
            if (fluxoPorAlvo) cotacaoPiloto = { estado: 'pendente', total: null, mensagem: '' };
            var fontes = fontesMarcadas();
            atualizarAvisoEscopo(fontes);
            var local = precoLocalPorAlvo(fontes);
            var nAlvos = Object.keys(alvos).length;
            // Com várias fichas, a revisão precisa dividir a mesma cota entre alvos compatíveis.
            var conferir = local.aCotar || (nAlvos > 1 && local.naCota > 0);

            document.getElementById('fontes-resumo-fontes').textContent = String(fontes.length);
            document.getElementById('fontes-resumo-alvos').textContent = String(nAlvos);
            document.getElementById('fontes-resumo-unitario').textContent = conferir ? 'A conferir' : brl(local.preco);
            document.getElementById('fontes-resumo-total').textContent = conferir ? 'A conferir' : brl(local.preco * nAlvos);

            // Local (data-preco) é sempre piso: a fonte dinâmica só tem preço com o alvo em mãos.
            // A resposta do servidor corrige isto logo abaixo; até lá, não prometer total.
            marcarPrecoEstimado(fluxoPorAlvo || fontes.some(function (cb) { return cb.dataset.precoAPartirDe === '1'; }));

            // Bloco de declaração LGPD: aparece só quando há fonte sensível na seleção (e se
            // reescreve — consultas nomeadas, contador do mínimo, exemplos).
            sincronizarBlocoSensivel();

            // Ficha de parâmetros dos alvos abertos: mesmo motivo de `atualizarEtapas` logo abaixo
            // — quem digita num requisito chama SÓ esta função, e a ficha tem de acompanhar a tecla
            // (é ela que diz "Falta preencher"). Repintar é trocar meia dúzia de nós de um card já
            // aberto; sem isto, o campo preenchido continuava marcado como pendente na ficha.
            Object.keys(blocosParametros).forEach(function (chaveAlvo) { blocosParametros[chaveAlvo](); });

            // Mesmo motivo do repintor acima: digitar num requisito NÃO passa por
            // `renderSelecionados` (o foco pularia), e é justamente a tecla que apaga a pendência.
            // Sem estas duas linhas o rodapé da janela continuaria cobrando o campo já preenchido e
            // o botão continuaria dizendo "Ir pro próximo" depois do último.
            pintarChromeModalAlvo();
            pintarBarraPendentes();

            var pfCompleto = dadosPfCompletos();
            var finalidadeOk = sensivelOk();
            btnExecutar.disabled = !(fontes.length > 0 && nAlvos > 0 && pfCompleto && finalidadeOk && (!fluxoPorAlvo || bloqueioDaEtapa(3) === ''));

            // O servidor recusaria de qualquer jeito (`CaixaOnr`); travar aqui é não deixar o
            // cliente clicar num pedido que vai voltar com erro.
            if (bloqueioOnr && fonteCartorioSelecionada()) btnExecutar.disabled = true;

            // Feedback do que ainda falta quando já há fontes+alvos mas o botão segue travado. A
            // finalidade sensível e os dados PF são gates independentes (a fonte sensível pede AMBOS).
            var motivoEl = document.getElementById('fontes-executar-motivo');
            if (motivoEl) {
                var motivo = fluxoPorAlvo ? bloqueioDaEtapa(3) : '';
                if (fontes.length > 0 && nAlvos > 0) {
                    if (!finalidadeOk) motivo = 'Declare a finalidade da consulta a dado sensível (mínimo ' + minimoFinalidade() + ' caracteres) para liberar.';
                    else if (!pfCompleto) motivo = fluxoPorAlvo ? 'Preencha os dados necessários para consultar (campos marcados com *).' : 'Complete os dados da pessoa física nos alvos (campos marcados com *) para liberar.';
                }
                if (bloqueioOnr && fonteCartorioSelecionada()) motivo = bloqueioOnr;
                if (motivo && motivo === bloqueioOnr) desenharAvisoOnr(motivoEl);
                else motivoEl.textContent = motivo;
                motivoEl.classList.toggle('hidden', motivo === '');
            }

            atualizarRecorrencia();

            avisoSaldo.classList.add('hidden');
            pintarCapGratuito(null);
            document.getElementById('fontes-resumo-desconto-linha').classList.add('hidden');

            // 🔴 O gate da TRILHA reavalia aqui, e não só no `sincronizar`. Os campos que soltam a
            // etapa 2 — finalidade LGPD, dados PF do alvo — têm handlers que chamam SÓ esta função
            // (de propósito: `sincronizar` refaz o DOM em `renderSelecionados` e o foco pularia no
            // meio da digitação). Sem esta linha o usuário digitava a finalidade inteira e o
            // `#etapa-continuar` continuava travado, com o motivo velho na tela — e como o
            // `#fontes-executar` mora dentro do painel da etapa 3, ficava sem saída até mexer numa
            // fonte ou num alvo. `sincronizar` não repete a chamada (ver lá).
            atualizarEtapas();

            // Conferência server-side do preço/saldo (autoritativa) — só quando há seleção.
            // 🔴 A cada render o estado ganha uma versão nova, mesmo quando o POST ainda não saiu
            // (ele é debounced, ver `conferirCustoNoServidor`): resposta de um estado que o usuário
            // já reescreveu não pode pintar a tela nem travar o botão.
            seqCalcularCusto++;
            // 🔴 O preço do CICLO é um número de servidor: mudou a seleção, o que estava na tela
            // deixou de valer, e mostrar o valor antigo ao lado da seleção nova é anunciar uma
            // cobrança recorrente que não é a que vai acontecer. Invalida na hora e volta a
            // "conferindo…" até a resposta nova chegar (o total à esquerda tem preview local; este
            // não tem, porque quem decide o que é monitorável é o catálogo, não o DOM).
            var assinaturaSelecao = fontes.map(function (cb) { return cb.value; }).sort().join(',')
                + '|' + Object.keys(alvos).sort().join(',');
            if (assinaturaSelecao !== selecaoDoPreviewMonitoravel) {
                previewMonitoravel = null;
                selecaoDoPreviewMonitoravel = assinaturaSelecao;
                atualizarRecorrencia();
                // Mesma razao do preview do ciclo: quem decide o que cabe na cota e o servidor.
                // Seleção nova = cota antiga nao vale mais, e deixar "incluido no plano" na tela
                // enquanto a resposta nova nao chegou prometeria gratuidade sobre outra compra.
                esquecerCota();
            }
            if (fontes.length > 0 && nAlvos > 0) {
                conferirCustoNoServidor(
                    fontes.map(function (cb) { return cb.value; }),
                    nAlvos,
                    tiposAlvos(),
                    // Sem o alvo, o servidor só sabe cotar o piso da vitrine — e o resumo
                    // prometeria menos do que o executar debita.
                    montarAlvosPayload().dadosPf
                );
            }
        }

        /**
         * O que ficou de fora, NOMEADO, antes de o dinheiro sair.
         *
         * 🔴 Lote 517: a CND Municipal comprada para um CNPJ de Maceió/AL não roda (a prefeitura
         * está fora da cobertura) e não é cobrada — mas a cliente só descobriu isso na célula vazia
         * do resultado. O servidor já respondia `fontes_resumo` com a MESMA matriz de
         * aplicabilidade do `/executar`; esta tela é que jogava a resposta fora.
         *
         * Aviso, nunca gate: a fonte continua marcada e o Executar segue vivo. Cobertura parcial
         * ("roda em 1 de 3 alvos") é decisão de compra legítima — quem consulta uma matriz e uma
         * filial em UFs diferentes sabe o que está fazendo.
         */
        /**
         * Linha "Incluido no plano" do Resumo.
         *
         * O valor e MEDIDO pelo servidor (total antes x depois da cota), nunca reconstruido de
         * preco de tabela: celula de cartorio coberta continua pagando emolumento + taxa do
         * degrau, entao "preco cheio x celulas cobertas" anunciaria uma economia que nao existe.
         */
        function pintarCotaResumo() {
            var linha = document.getElementById('fontes-resumo-cota-linha');
            if (!linha) return;
            var mostrar = franquiaCelulasCobertas > 0;
            linha.classList.toggle('hidden', !mostrar);
            if (!mostrar) return;
            var qtd = document.getElementById('fontes-resumo-cota-qtd');
            if (qtd) {
                var grupos = Object.keys(franquiaPorEixo).map(function (eixo) {
                    return window.unidadesCotaTexto(eixo, franquiaPorEixo[eixo]);
                });
                qtd.textContent = '(' + (grupos.length ? grupos.join(' · ') : franquiaCelulasCobertas
                    + (franquiaCelulasCobertas === 1 ? ' consulta' : ' consultas')) + ')';
            }
            var valor = document.getElementById('fontes-resumo-cota-valor');
            if (valor) valor.textContent = franquiaValorCoberto > 0 ? '\u2212' + brl(franquiaValorCoberto) : 'sem custo';
        }

        // Cota conferida deixou de valer (selecao mudou, orcamento falhou): a tela volta a mostrar
        // o preco cheio, que e o pior caso honesto.
        function esquecerCota() {
            franquiaPorFonte = null;
            franquiaValorCoberto = 0;
            franquiaCelulasCobertas = 0;
            franquiaPorEixo = {};
            pintarCotaResumo();
        }

        function pintarNaoRodam(resumo) {
            var el = document.getElementById('fontes-resumo-nao-rodam');
            if (!el) return;

            var fora = resumo.filter(function (f) { return f.aplicaveis < f.total; });
            if (!fora.length) {
                el.classList.add('hidden');
                el.innerHTML = '';
                return;
            }

            var nenhum = fora.filter(function (f) { return f.aplicaveis === 0; });
            var titulo = nenhum.length === fora.length
                ? 'Não vai rodar (e não será cobrada):'
                : 'Atenção antes de executar:';

            el.innerHTML = '<strong>' + titulo + '</strong><br>' + fora.map(function (f) {
                var onde = f.aplicaveis === 0
                    ? ''
                    : ' <em>(roda em ' + f.aplicaveis + ' de ' + f.total + (f.total === 1 ? ' alvo' : ' alvos') + ')</em>';
                // `detalhes` já abre com o nome da fonte — repetir daria "CND Municipal: A CND
                // Municipal ainda não cobre...".
                var motivo = (f.detalhes && f.detalhes.length)
                    ? f.detalhes.join(' ')
                    : esc(f.nome) + ' não se aplica a todos os alvos.';
                return esc(motivo) + onde;
            }).join('<br>');
            el.classList.remove('hidden');
        }

        // 🔴 DEBOUNCED de propósito. Este POST saía a CADA tecla dos campos do alvo e da finalidade
        // LGPD, e a rota tem `throttle:60,1`: digitar o nome da mãe inteiro estourava a cota, o 429
        // caía no `!data.success` e matava o Executar. Na etapa 3 não há campo para mexer, então
        // nenhum render novo o reabilitava — botão morto, sem erro no console e sem motivo na tela.
        // Uma chamada por pausa de digitação em vez de uma por tecla.
        var conferirCustoNoServidor = debounce(function (fontesValores, nAlvos, tipos, dadosPf) {
            var meuPedidoCusto = seqCalcularCusto;

            fetch('/app/consulta/nova/fontes/calcular-custo', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    fontes: fontesValores,
                    quantidade: nAlvos,
                    tab_id: consultaTabId,
                    tipos_pessoa: tipos,
                    dados_pf: dadosPf,
                    finalidade_sensivel: finalidadeDeclarada()
                })
            }).then(function (r) { return r.json(); }).then(function (data) {
                if (meuPedidoCusto !== seqCalcularCusto) return;
                resumoCndUfs = data.success ? (data.cnd_estadual_resumo || []) : [];

                // 🔴 Falha desta rota NÃO trava mais o Executar. 429 do throttle, 5xx e o 422 de
                // estado intermediário ("S" antes de "SP") não são recusa de negócio, e travar
                // aqui deixava o botão morto sem saída. O preview local continua na tela; quem
                // decide preço e saldo antes de debitar é o `/executar`, que devolve erro
                // VISÍVEL. A única trava que sobrevive é saldo insuficiente, logo abaixo, que
                // vem com aviso na tela.
                // 🔴 ANTES do `return` do !success, de propósito: o 422 de "nenhuma consulta se
                // aplica" é justamente o caso em que o usuário MAIS precisa ler o motivo, e ele
                // vem no mesmo `fontes_resumo`. Sair calado aqui deixava a etapa 3 sem explicação
                // nenhuma quando a seleção inteira era impossível. 429/5xx não trazem o campo, o
                // array vazio esconde o bloco e nada muda.
                pintarNaoRodam(data.fontes_resumo || []);

                if (!data.success) {
                    esquecerCota();
                    if (fluxoPorAlvo) {
                        cotacaoPiloto = { estado: 'erro', total: null, mensagem: data.error || data.message || 'Não foi possível confirmar o valor. Tente novamente.' };
                        atualizarAcaoPiloto();
                    }
                    return;
                }
                document.getElementById('fontes-resumo-unitario').textContent = brl(data.preco_bruto_por_alvo_reais || data.preco_por_alvo_reais);
                document.getElementById('fontes-resumo-total').textContent = brl(data.custo_total_reais);
                marcarPrecoEstimado(!!data.preco_estimado);
                // Preço único: a linha do tribunal diz R$ 0,25 e o total pode sair no mínimo da busca.
                document.getElementById('fontes-resumo-piso-busca')?.classList.toggle('hidden', !data.piso_busca_aplicado);
                // Cota do plano, fonte a fonte. Repintar a revisão aqui (e não só no próximo
                // render) é o que risca o preço da linha certa sem o usuário mexer em nada.
                franquiaPorFonte = {};
                (data.franquia_por_fonte || []).forEach(function (f) {
                    if (f && f.chave) franquiaPorFonte[f.chave] = f;
                });
                // Unidades da cota, não células: a busca processual conta 1 por alvo (10/11/2026).
                franquiaPorEixo = data.franquia_por_eixo || {};
                franquiaCelulasCobertas = Number(data.franquia_unidades ?? data.franquia_celulas_cobertas) || 0;
                franquiaValorCoberto = Number(data.franquia_valor_coberto_reais) || 0;
                pintarCotaResumo();
                renderRevisao();
                // O fecho da revisão repete o total: sem isto ele ficaria com o piso local.
                atualizarSumarioRevisao();

                // Linha verde de economia. Duas origens desde 2026-08-17: kit (seleção exata) e
                // desconto do plano de assinatura. Exigir `data.kit` escondia o desconto do plano
                // de quem não usou kit — o total já vinha descontado, mas o cliente não via por quê.
                var linhaDesc = document.getElementById('fontes-resumo-desconto-linha');
                var descontoTotal = data.desconto_total_reais != null
                    ? Number(data.desconto_total_reais)
                    : Number(data.desconto_por_alvo_reais || 0) * nAlvos;
                if (descontoTotal > 0) {
                    var origens = [];
                    if (data.kit) origens.push(data.kit.nome);
                    if (data.desconto_plano_percentual > 0) origens.push('plano ' + data.desconto_plano_percentual + '%');
                    if (Number(data.abatimento_preconsultas_reais || 0) > 0) origens.push('consulta de CPF já paga');
                    document.getElementById('fontes-resumo-kit-nome').textContent = origens.length ? '(' + origens.join(' + ') + ')' : '';
                    document.getElementById('fontes-resumo-desconto').textContent = '−' + brl(descontoTotal);
                    linhaDesc.classList.remove('hidden');
                } else {
                    linhaDesc.classList.add('hidden');
                }

                // Recorte monitorável + custo do CICLO, cotados pelo servidor com a mesma matriz
                // de aplicabilidade do executar. Repintar aqui (e não só no próximo render) é o
                // que faz o segundo número aparecer sem o usuário mexer em nada.
                previewMonitoravel = data.monitoravel || null;
                atualizarRecorrencia();

                if (!data.saldo_suficiente) {
                    avisoSaldo.classList.remove('hidden');
                    btnExecutar.disabled = true;
                }
                var capBloqueado = pintarCapGratuito(data.cap_gratuito);
                if (capBloqueado) btnExecutar.disabled = true;
                if (fluxoPorAlvo) {
                    var valorValido = data.custo_total_reais != null && Number.isFinite(Number(data.custo_total_reais));
                    cotacaoPiloto = {
                        estado: !valorValido ? 'erro' : (data.saldo_suficiente && !data.preco_estimado && !capBloqueado ? 'confirmada' : 'bloqueada'),
                        total: valorValido ? Number(data.custo_total_reais) : null,
                        totalLote: valorValido ? Number(data.total_lote_reais ?? data.custo_total_reais) : null,
                        // Sem saldo o total aparece assim mesmo (Luan, 08/12/2026): conferir não cobra.
                        semSaldo: valorValido && !data.saldo_suficiente && !data.preco_estimado,
                        // Para a confirmação: saldo e quantos alvos cada fonte atende de fato.
                        saldo: data.saldo_disponivel_reais != null ? Number(data.saldo_disponivel_reais) : null,
                        fontesResumo: data.fontes_resumo || [],
                        // Pix da primeira consulta: o servidor diz quanto (ou null = recarga normal).
                        pix: !capBloqueado && !data.saldo_suficiente && data.pix_primeira_consulta_reais != null ? Number(data.pix_primeira_consulta_reais) : null,
                        mensagem: !valorValido ? 'Não foi possível confirmar o valor. Tente novamente.'
                            : capBloqueado ? (data.cap_gratuito.mensagem || '')
                            : (!data.saldo_suficiente && data.pix_primeira_consulta_reais != null
                                ? mensagemPixPrimeiraConsulta(Number(data.pix_primeira_consulta_reais), Number(data.custo_total_reais), Number(data.saldo_disponivel_reais || 0))
                            : !data.saldo_suficiente ? 'Faltam ' + brl(Math.max(0, Number(data.custo_total_reais) - Math.max(0, Number(data.saldo_disponivel_reais) || 0)))
                                + ' de saldo. Adicione saldo para consultar.'
                                : (data.preco_estimado ? 'Complete os dados para confirmar o valor da consulta.' : ''))
                    };
                    atualizarAcaoPiloto();
                }
            }).catch(function () {
                if (fluxoPorAlvo && meuPedidoCusto === seqCalcularCusto) {
                    cotacaoPiloto = { estado: 'erro', total: null, mensagem: 'Não foi possível confirmar o valor. Tente novamente.' };
                    atualizarAcaoPiloto();
                }
            });
        }, 400);

        // Último alvo escolhido abre; os anteriores recolhem — menos os que o usuário abriu à mão
        // (`expandidoManual`), porque desfazer ação dele é pior que a lista ficar comprida.
        function expandirUltimoAlvo(chave) {
            Object.keys(alvos).forEach(function (k) {
                if (k === chave) { alvos[k].expandido = true; return; }
                if (!alvos[k].expandidoManual) alvos[k].expandido = false;
            });
        }

        // Bloco RETRÁTIL com o mosaico de consultas/certidões já feitas. Fechado por padrão: o
        // mosaico lista TODAS as consultas possíveis (dezenas de cards) e, aberto direto,
        // enterrava o resto do formulário de seleção. O estado de abertura mora no alvo
        // (`a.consultasAberto`) porque renderSelecionados() recria o DOM a cada sincronizar().
        function montarConsultasRetratil(a) {
            var wrap = document.createElement('div');
            wrap.className = 'min-w-0 rounded border border-gray-300 bg-white overflow-hidden';

            var aberto = a.consultasAberto === true;
            var realizadas = a.fichaRealizadas || 0;
            var possiveis = a.fichaPossiveis || 0;

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('aria-expanded', aberto ? 'true' : 'false');
            btn.className = 'w-full flex items-start justify-between gap-2 px-3 py-2 bg-gray-50 hover:bg-gray-100 text-left transition-colors';

            var resumoTexto = possiveis > 0
                ? realizadas + ' de ' + possiveis + ' consultas já realizadas'
                : 'Consultas já realizadas neste documento';
            btn.innerHTML = '<span class="min-w-0 flex-1">'
                + '<span class="block text-sm font-semibold text-gray-600">Consultas e certidões</span>'
                + '<span class="block text-sm text-gray-500 mt-0.5">' + esc(resumoTexto)
                + (a.fichaConsultadoEm ? ' · última em ' + esc(a.fichaConsultadoEm) : '') + '</span>'
                + '</span>'
                // Mesmo contrato do `x-card-retratil` (o comentário está lá): verbo explícito e
                // rótulo SEMPRE visível — `hidden sm:inline` deixava a ação só no ícone no celular.
                + '<span class="flex items-center gap-1.5 shrink-0 pt-0.5 text-gray-600">'
                + '<span data-toggle-ver class="text-sm font-semibold whitespace-nowrap">' + (aberto ? 'Ocultar detalhes' : 'Ver detalhes') + '</span>'
                + '<svg class="detalhe-chevron h-4 w-4 shrink-0 transition-transform" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="transform:rotate(' + (aberto ? 90 : 0) + 'deg)"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>'
                + '</span>';

            var corpo = document.createElement('div');
            corpo.className = 'px-3 py-2.5 border-t border-gray-200' + (aberto ? '' : ' hidden');
            // Só injeta o mosaico quando abre: fechado, dezenas de cards no DOM por alvo custam
            // caro numa seleção com muitos documentos.
            if (aberto) corpo.innerHTML = a.fichaHtml;

            btn.addEventListener('click', function () {
                a.consultasAberto = !a.consultasAberto;
                renderSelecionados();
            });

            wrap.appendChild(btn);
            wrap.appendChild(corpo);

            return wrap;
        }

        // Busca o cadastro na Receita (grátis, sem lote) e troca a ficha no lugar. O HTML novo vai
        // para o cache do alvo, então o próximo renderSelecionados() já nasce preenchido.
        function consultarCadastro(raiz, a, btn) {
            var rotulo = btn.innerHTML;
            btn.disabled = true;
            btn.textContent = 'Consultando cadastro na Receita…';

            fetch('/app/consulta/alvo/' + a.tipo + '/' + a.id + '/cadastro', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(function (r) { return r.json(); }).then(function (d) {
                if (d && d.success && d.ficha_html) {
                    a.fichaCadastroHtml = d.ficha_html;
                    raiz.innerHTML = d.ficha_html;
                    ligarFichaCadastro(raiz, a);
                    return;
                }
                falhou((d && d.error) || 'Não deu pra consultar o cadastro agora.');
            }).catch(function () {
                falhou('Não deu pra consultar o cadastro agora.');
            });

            function falhou(msg) {
                btn.disabled = false;
                btn.innerHTML = rotulo;
                var aviso = raiz.querySelector('[data-ficha-cadastro-erro]');
                if (!aviso) {
                    aviso = document.createElement('p');
                    aviso.setAttribute('data-ficha-cadastro-erro', '');
                    aviso.className = 'mt-1 text-sm';
                    aviso.style.color = 'var(--ui-tint-amber-text)';
                    btn.insertAdjacentElement('afterend', aviso);
                }
                aviso.textContent = msg;
            }
        }

        // Liga os controles da ficha cadastral (injetada como HTML pronto do servidor, então os
        // listeners são presos aqui). Editável: SÓ inscrição estadual/municipal — a RFB não
        // publica nenhuma das duas, e o resto da ficha é dela.
        function ligarFichaCadastro(raiz, a) {
            var btnCadastro = raiz.querySelector('[data-ficha-consultar-cadastro]');
            if (btnCadastro) {
                btnCadastro.addEventListener('click', function () { consultarCadastro(raiz, a, btnCadastro); });
                // Ficha vazia busca sozinha, uma vez por alvo: a fonte `cadastro` é R$ 0,00 e o
                // botão fica só como "tentar de novo" se a Receita não responder.
                if (!a.cadastroAutoTentado) {
                    a.cadastroAutoTentado = true;
                    consultarCadastro(raiz, a, btnCadastro);
                }
            }

            var caixa = raiz.querySelector('[data-ficha-inscricoes]');
            if (!caixa) return;

            // IE pelo CCC (só admin tem o botão ativo). O servidor grava quando o campo está vazio;
            // aqui só reflete no input e no cache do alvo, que sobrevive ao re-render.
            var btnIe = caixa.querySelector('[data-ficha-consultar-ie]');
            if (btnIe) {
                btnIe.addEventListener('click', function () {
                    var aviso = caixa.querySelector('[data-ficha-inscricoes-status]');
                    var rotulo = btnIe.textContent;
                    btnIe.disabled = true;
                    btnIe.textContent = 'Consultando…';
                    aviso.textContent = 'Consultando o Cadastro Centralizado de Contribuintes…';
                    aviso.style.color = 'var(--ui-text-muted)';
                    aviso.classList.remove('hidden');

                    fetch(btnIe.getAttribute('data-url'), {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    }).then(function (r) { return r.json(); }).then(function (d) {
                        btnIe.disabled = false;
                        btnIe.textContent = rotulo;
                        if (!d || !d.success) {
                            aviso.textContent = (d && d.error) || 'Não deu pra consultar a IE agora.';
                            aviso.style.color = 'var(--ui-tint-amber-text)';
                            return;
                        }
                        var situacao = d.situacao_ie ? ' · ' + d.situacao_ie : '';
                        var registros = d.registros || [];
                        var inputIe = caixa.querySelector('[data-ficha-inscricao="inscricao_estadual"]');
                        var opcoes = caixa.querySelector('[data-ficha-ie-opcoes]');
                        if (opcoes) opcoes.remove();

                        // Grava a IE escolhida pelo endpoint de inscrições (o mesmo do blur do campo).
                        function usar(ie) {
                            fetch(caixa.getAttribute('data-salvar-url'), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                                body: JSON.stringify({ inscricao_estadual: ie })
                            }).then(function (r) { return r.json(); }).then(function (x) {
                                if (!x || !x.salvo) {
                                    aviso.textContent = (x && x.error) || 'Não deu pra guardar a IE agora.';
                                    aviso.style.color = 'var(--ui-tint-amber-text)';
                                    return;
                                }
                                if (inputIe) inputIe.value = ie;
                                a.inscricoes = a.inscricoes || {};
                                a.inscricoes.inscricao_estadual = ie;
                                var lista = caixa.querySelector('[data-ficha-ie-opcoes]');
                                if (lista) lista.remove();
                                aviso.textContent = '✓ IE ' + ie + ' guardada no cadastro';
                                aviso.style.color = 'var(--ui-tint-green-text)';
                            }).catch(function () {
                                aviso.textContent = 'Não deu pra guardar a IE agora, tente de novo.';
                                aviso.style.color = 'var(--ui-tint-amber-text)';
                            });
                        }

                        // Uma linha por IE do CCC, com "Usar esta". Aparece quando o servidor NÃO gravou
                        // por conta própria: ambíguo (várias sem Normal clara) ou divergente do cadastro.
                        function mostrarOpcoes() {
                            var ul = document.createElement('ul');
                            ul.setAttribute('data-ficha-ie-opcoes', '');
                            ul.className = 'mt-1.5 divide-y divide-gray-100 rounded border border-gray-200';
                            registros.forEach(function (r) {
                                var li = document.createElement('li');
                                li.className = 'flex items-center justify-between gap-2 px-2 py-1.5 text-sm';
                                var txt = document.createElement('span');
                                txt.className = 'min-w-0 text-gray-700';
                                txt.innerHTML = '<span class="font-mono font-semibold"></span> <span class="text-gray-500"></span>';
                                txt.firstChild.textContent = r.ie;
                                txt.lastChild.textContent = '· ' + (r.tipo_ie || '') + ' · ' + (r.situacao_ie || '');
                                var b = document.createElement('button');
                                b.type = 'button';
                                b.className = 'shrink-0 rounded border border-gray-300 bg-white px-2 py-1 text-sm font-semibold text-gray-700 hover:bg-gray-50';
                                b.textContent = (inputIe && inputIe.value.trim() === r.ie) ? 'Em uso' : 'Usar esta';
                                b.disabled = b.textContent === 'Em uso';
                                b.addEventListener('click', function () { usar(r.ie); });
                                li.appendChild(txt);
                                li.appendChild(b);
                                ul.appendChild(li);
                            });
                            aviso.insertAdjacentElement('afterend', ul);
                        }

                        if (d.gravou) {
                            if (inputIe) inputIe.value = d.inscricao_estadual;
                            a.inscricoes = a.inscricoes || {};
                            a.inscricoes.inscricao_estadual = d.inscricao_estadual;
                            aviso.textContent = '✓ IE ' + d.inscricao_estadual + ' (' + d.uf + situacao + ') guardada no cadastro';
                            aviso.style.color = 'var(--ui-tint-green-text)';
                            if (registros.length > 1) mostrarOpcoes();
                        } else if (d.ambiguo) {
                            aviso.textContent = 'O CCC tem ' + registros.length + ' inscrições estaduais em ' + d.uf
                                + ' para este CNPJ. Nenhuma foi gravada: escolha a IE da operação.';
                            aviso.style.color = 'var(--ui-tint-amber-text)';
                            mostrarOpcoes();
                        } else if (d.divergente) {
                            aviso.textContent = 'No CCC a IE em ' + d.uf + ' é ' + d.inscricao_estadual + situacao + ', diferente da preenchida. Nada foi alterado.';
                            aviso.style.color = 'var(--ui-tint-amber-text)';
                            mostrarOpcoes();
                        } else {
                            aviso.textContent = '✓ IE confere com o CCC (' + d.uf + situacao + ')';
                            aviso.style.color = 'var(--ui-tint-green-text)';
                            if (registros.length > 1) mostrarOpcoes();
                        }
                    }).catch(function () {
                        btnIe.disabled = false;
                        btnIe.textContent = rotulo;
                        aviso.textContent = 'Não deu pra consultar a IE agora, tente de novo.';
                        aviso.style.color = 'var(--ui-tint-amber-text)';
                    });
                });
            }

            var status = caixa.querySelector('[data-ficha-inscricoes-status]');
            var inputs = Array.prototype.slice.call(caixa.querySelectorAll('[data-ficha-inscricao]'));

            // Valor digitado mora no alvo: renderSelecionados() recria o DOM a cada sincronizar()
            // e a ficha volta do cache HTML, com o value original do servidor.
            a.inscricoes = a.inscricoes || {};
            inputs.forEach(function (input) {
                var campo = input.getAttribute('data-ficha-inscricao');
                if (a.inscricoes[campo] !== undefined) input.value = a.inscricoes[campo];
                input.addEventListener('input', function () { a.inscricoes[campo] = input.value; });
                input.addEventListener('change', salvar);
            });

            function salvar() {
                var corpo = {};
                inputs.forEach(function (input) {
                    corpo[input.getAttribute('data-ficha-inscricao')] = input.value.trim();
                });

                status.textContent = 'Salvando…';
                status.style.color = 'var(--ui-text-muted)';
                status.classList.remove('hidden');

                fetch(caixa.getAttribute('data-salvar-url'), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(corpo)
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.salvo) {
                        // Sem sincronizar() aqui: ele reconstrói o DOM da ficha e o aviso sumiria
                        // no mesmo tick. O gate da CND Municipal por IM é server-side (aplicavelPara),
                        // então o front não tem o que reavaliar.
                        status.textContent = '✓ Guardado no cadastro deste CNPJ';
                        status.style.color = 'var(--ui-tint-green-text)';
                    } else {
                        status.textContent = (d && d.error) || 'Não deu pra guardar agora.';
                        status.style.color = 'var(--ui-tint-amber-text)';
                    }
                }).catch(function () {
                    status.textContent = 'Não deu pra guardar agora, tente de novo.';
                    status.style.color = 'var(--ui-tint-amber-text)';
                });
            }
        }

        /**
         * Ficha dos PARÂMETROS do alvo — "o que vai para as consultas", sempre à vista na etapa 2.
         *
         * Lista exatamente o que sai daqui para as fontes marcadas: o documento (que toda fonte
         * recebe) mais os campos que as fontes EXIGEM, lidos de `requisitosDoAlvo` — a MESMA lista
         * que trava o botão Executar. Ficha e gate divergindo é o beco sem saída de sempre: a tela
         * cobra um campo que ela não mostra, ou mostra um que ninguém pede.
         *
         * 🔴 Só os OBRIGATÓRIOS. Campo opcional em branco não vira parâmetro de chamada nenhuma, e
         * anunciá-lo aqui faria a ficha prometer um dado que não é enviado. O escopo territorial
         * (`escopoDoAlvo`) fica de fora pelo mesmo motivo: em branco ele vale o cadastro, e quem
         * decide é a origem — só entra quando alguma fonte de fato o exige (o MPT pede a UF), e aí
         * ele já chega por `requisitosDoAlvo`.
         *
         * O valor em branco NÃO some: a linha fica com "Falta preencher" em âmbar, porque a
         * ausência é a informação — é ela que segura a execução.
         */
        function montarParametrosAlvo(a) {
            var caixa = document.createElement('div');
            caixa.className = 'min-w-0 rounded border border-gray-300 bg-white overflow-hidden';
            // Hex inline (mesmo motivo da ficha cadastral): `border-*` de cor do Tailwind v4
            // compila oklch e não pinta em todo browser.
            caixa.style.borderTop = '2px solid #1e4679';

            var nFontes = fontesMarcadas().filter(function (cb) {
                return jsonData(cb, 'tiposPessoa', []).indexOf(a.tipoPessoa) !== -1;
            }).length;

            var cab = document.createElement('div');
            cab.className = 'px-3 py-2 bg-gray-50 border-b border-gray-200';
            cab.innerHTML = '<p class="text-sm font-semibold text-gray-600">Dados enviados nas consultas</p>'
                + '<p class="text-sm text-gray-500 mt-0.5">'
                + (nFontes > 0
                    ? 'É só isto que vai para ' + (nFontes === 1 ? 'a consulta marcada' : 'as ' + nFontes + ' consultas marcadas')
                        + ' deste ' + (a.tipoPessoa === 'PF' ? 'CPF' : 'CNPJ') + '.'
                    : 'Nenhuma consulta marcada roda neste documento ainda.')
                + '</p>';
            caixa.appendChild(cab);

            var corpo = document.createElement('div');
            corpo.className = 'px-3 py-2.5';

            var dl = document.createElement('dl');
            dl.className = 'grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-2';

            function linha(rotulo, valor, fontes, mono) {
                var item = document.createElement('div');
                item.className = 'min-w-0';

                var dt = document.createElement('dt');
                dt.className = 'text-sm text-gray-500';
                dt.textContent = rotulo;
                item.appendChild(dt);

                var dd = document.createElement('dd');
                dd.className = 'text-sm font-medium break-words mt-0.5'
                    + (mono ? ' font-mono tabular-nums' : '');
                if (valor === '') {
                    dd.textContent = 'Falta preencher';
                    dd.style.color = 'var(--ui-tint-amber-text)';
                } else {
                    dd.textContent = valor;
                    dd.className += ' text-gray-800';
                }
                item.appendChild(dd);

                if (fontes && fontes.length) {
                    var quem = document.createElement('p');
                    quem.className = 'mt-0.5 truncate text-sm text-gray-500';
                    // `title` com a lista inteira: o rodapé trunca, e saber QUEM pede o campo é o
                    // que diz ao usuário o que ele perde se desmarcar a fonte em vez de preencher.
                    quem.title = fontes.join(', ');
                    quem.textContent = fontes.join(', ');
                    item.appendChild(quem);
                }

                dl.appendChild(item);
            }

            // O documento é o parâmetro de TODA fonte — nenhuma consulta sai sem ele, e é por ele
            // que o usuário confere que está consultando quem pensa que está.
            linha(a.tipoPessoa === 'PF' ? 'CPF' : 'CNPJ', formatarDoc(a.documento), [], true);

            if (ambientalPJ(a)) {
                linha('Busca ambiental', abrangenciaAmbiental(a) === 'raiz' ? 'Todos os estabelecimentos' : 'Só este CNPJ', [], false);
            }

            ordenarCampos(requisitosDoAlvo(a)).forEach(function (campo) {
                linha(
                    rotuloCampo(campo),
                    valorLegivel(a.dadosPf ? a.dadosPf[campo] : ''),
                    fontesQuePedem(a, campo),
                    campo !== 'nome' && campo !== 'nome_mae' && campo !== 'nome_pai'
                );
            });

            corpo.appendChild(dl);
            caixa.appendChild(corpo);

            return caixa;
        }

        // Ficha do alvo ANTES de executar. Um GET só devolve as duas peças:
        //   1. ficha cadastral (o que o sistema já sabe do documento, sem custo) — sempre à vista;
        //   2. mosaico de certidões/consultas já feitas — retrátil, fechado por padrão.
        // O partial de certidões é o MESMO do "Ver detalhes" da lista de busca (fonte única).
        // Resultado fica em cache no alvo: renderSelecionados() reconstrói o DOM a cada
        // sincronizar(), e sem cache cada mudança de fonte refaria o GET.
        function montarFichaAlvo(a, chave) {
            var box = document.createElement('div');
            box.className = 'mt-2 space-y-2 border-t border-gray-200 pt-2';

            function pintar() {
                box.innerHTML = '';

                // 🔴 Os parâmetros vêm PRIMEIRO e não esperam o GET: eles saem da seleção de
                // fontes cruzada com o que o alvo já tem, tudo em memória. Enquanto a ficha
                // cadastral carrega (ou falha), o usuário continua vendo o que será enviado — e é
                // esse o dado que decide se ele pode executar.
                var caixaParametros = document.createElement('div');
                caixaParametros.appendChild(montarParametrosAlvo(a));
                box.appendChild(caixaParametros);
                blocosParametros[chave] = function () {
                    caixaParametros.innerHTML = '';
                    caixaParametros.appendChild(montarParametrosAlvo(a));
                };

                // `appendChild`, nunca `innerHTML =`: sobrescrever a caixa apagaria os parâmetros
                // acima justamente nos dois estados em que não há mais nada na tela.
                function aviso(texto, classe) {
                    var p = document.createElement('p');
                    p.className = 'text-sm ' + classe;
                    p.textContent = texto;

                    return p;
                }

                if (a.fichaEstado === 'erro') {
                    box.appendChild(aviso('Falha ao carregar a ficha.', 'text-red-500'));
                    return;
                }
                if (a.fichaEstado !== 'ok' && a.fichaEstado !== 'vazio') {
                    box.appendChild(aviso('Carregando ficha…', 'text-gray-500'));
                    return;
                }

                // Ficha cadastral: para PJ é a identidade do CNPJ (razão social, situação, regime,
                // CNAE…). Para PF os campos editáveis logo acima já são a ficha — repetir só
                // duplicaria o nome.
                if (a.tipoPessoa === 'PJ' && a.fichaCadastroHtml) {
                    var cadastro = document.createElement('div');
                    cadastro.innerHTML = a.fichaCadastroHtml;
                    ligarFichaCadastro(cadastro, a);
                    box.appendChild(cadastro);
                }

                if (a.fichaEstado === 'ok') {
                    box.appendChild(montarConsultasRetratil(a));
                } else {
                    var vazio = document.createElement('p');
                    vazio.className = 'rounded border border-dashed border-gray-200 px-3 py-3 text-center text-sm text-gray-500';
                    vazio.textContent = 'Sem consulta anterior, nenhuma certidão emitida ainda para este documento.';
                    box.appendChild(vazio);
                }
            }
            // Último render vence: quem chegar depois substitui o registro, e o `then` de um GET
            // disparado por um render antigo passa a pintar a ficha nova.
            pintoresFicha[chave] = pintar;
            pintar();

            // A ficha na tela pode ser de um render posterior ao que disparou este GET — pintar o
            // `pintar` local repintaria um nó já desconectado. Sem registro (alvo removido ou card
            // recolhido) não há nada para pintar, e a resposta só atualiza o cache do alvo.
            function repintarFichaViva() {
                if (pintoresFicha[chave]) pintoresFicha[chave]();
            }

            if (!a.fichaEstado) {
                a.fichaEstado = 'carregando';
                fetch('/app/consulta/alvo/' + a.tipo + '/' + a.id + '/certidoes', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (r) { return r.json(); }).then(function (data) {
                    if (data && data.success) a.fichaCadastroHtml = data.ficha_html || '';
                    if (data && data.success && data.tem_consulta && data.html) {
                        a.fichaEstado = 'ok';
                        a.fichaHtml = data.html;
                        a.fichaRealizadas = data.consultas_realizadas || 0;
                        a.fichaPossiveis = data.consultas_possiveis || 0;
                        a.fichaConsultadoEm = data.consultado_em || null;
                    } else {
                        a.fichaEstado = 'vazio';
                    }
                    repintarFichaViva();
                }).catch(function () { a.fichaEstado = 'erro'; repintarFichaViva(); });
            }

            return box;
        }

        /** Slug no mesmo formato do servidor (`FonteInfoSimplesBase::normalizarCidade`). */
        function slugCidade(valor) {
            return normalizarBusca(valor).replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        }

        /**
         * Comarca sugerida pelo município do alvo — o mesmo palpite que a fonte faz no servidor
         * (`CertidaoTjmgFonte::comarcaId`), trazido para a tela só para o campo já nascer
         * preenchido no caso comum. Vazio = "não sei qual", e o usuário escolhe.
         *
         * 🔴 Duas tentativas, nesta ordem, e a primeira é a que faltava: o MAPA dos 853 municípios
         * (`COMARCA_POR_MUNICIPIO`), que sabe que Acaiaca se julga em Ponte Nova. Antes daqui a
         * tela só casava nome de cidade com nome de comarca, então funcionava para as 298 sedes e
         * deixava as outras 556 com um campo obrigatório em branco e uma lista de 298 nomes para
         * adivinhar — enquanto o servidor tinha a resposta o tempo todo.
         *
         * 🔴 Só sugere em MG (ou sem UF nenhuma). Nomes de município se repetem entre estados, e
         * casar "Cachoeira" de outra UF com a comarca mineira homônima tornaria a fonte aplicável
         * sozinha — cobrando uma certidão que não fala do alvo. Fora de MG a escolha é explícita.
         */
        function comarcaSugerida(a) {
            var opcoes = OPCOES_ESCOPO.comarca || [];
            if (!opcoes.length) return '';

            var uf = String(a.dadosPf.uf || a.uf || '').trim().toUpperCase();
            if (uf !== '' && uf !== 'MG') return '';

            var bruto = a.dadosPf.municipio || a.municipio || '';
            var municipio = normalizarBusca(bruto);
            if (municipio === '') return '';

            var doMapa = COMARCA_POR_MUNICIPIO[slugCidade(bruto)];
            if (doMapa) {
                for (var j = 0; j < opcoes.length; j++) {
                    if (opcoes[j].valor === doMapa) return opcoes[j].valor;
                }
            }

            for (var i = 0; i < opcoes.length; i++) {
                if (normalizarBusca(opcoes[i].label) === municipio) return opcoes[i].valor;
            }

            return '';
        }

        function renderSelecionados() {
            selecionados.innerHTML = '';
            // O corpo da janela é repintado JUNTO com a lista: os dois mostram o mesmo card, e
            // deixar o nó antigo aqui daria dois cards vivos escutando o mesmo alvo.
            if (mAlvoDadosCorpo) mAlvoDadosCorpo.innerHTML = '';
            // Alvo removido (o × do card) enquanto estava na janela: sem este reset a janela ficaria
            // aberta e vazia, apontando para um alvo que não existe mais.
            if (alvoNoModal && !alvos[alvoNoModal]) fecharDadosAlvo();
            blocosParametros = {};
            pintoresFicha = {};
            Object.keys(alvos).forEach(function (chave) {
                var a = alvos[chave];
                a.dadosPf = a.dadosPf || {};

                // O escopo nasce igual ao CADASTRO do alvo: o campo existe para MUDAR de estado,
                // não para redigitar o que o sistema já sabe. Idempotente — só preenche o que está
                // em branco, então a escolha do usuário nunca é sobrescrita a cada repintura.
                // Em PF não há UF de cadastro; ali o valor vem do perfil durável do CPF
                // (`seedPerfilPf`) ou fica em branco, como sempre foi.
                if (!a.dadosPf.uf && a.uf) a.dadosPf.uf = a.uf;
                if (!a.dadosPf.municipio && a.municipio) a.dadosPf.municipio = a.municipio;
                if (!a.dadosPf.comarca) a.dadosPf.comarca = comarcaSugerida(a);

                // Campo obrigatório vazio FORÇA o card aberto: recolhido, o gate do botão Executar
                // ("Complete os dados da pessoa física") aponta para um campo que ninguém vê.
                // Usa a MESMA lista do gate (`requisitosDoAlvo`, por célula) — as duas divergindo
                // é literalmente o beco sem saída que o comentário acima descreve.
                //
                // 🔴 As duas listas abaixo são POR ALVO e nascem aqui dentro. Antes o corpo lia
                // `requisitos`/`requisitosAlvo` soltas, que não existiam em lugar nenhum do arquivo:
                // a primeira volta do `CAMPOS_ALVO.forEach` estourava ReferenceError, o chip nunca
                // era desenhado (etapa 2 sem formulário) e `atualizarResumo`/`renderRevisao` — que
                // rodam DEPOIS no `sincronizar` — nunca chegavam a rodar, deixando o Continuar
                // travado sem motivo na tela.
                var requisitosDeste = requisitosDoAlvo(a);
                // Escopo NÃO entra em `requisitosDeste`: ele desenha campo, não cria obrigação.
                // Misturar os dois faria o gate do Executar cobrar um valor que em branco é
                // legítimo, e o card ficaria preso aberto para sempre.
                var escopoAlvo = escopoDoAlvo(a);
                // Lugar que alguma fonte marcada usa — como escopo ou como requisito (o município
                // da CND Municipal é obrigatório). É o que vale conferir contra a sede da Receita.
                var localDoAlvo = localUsadoPor(a);
                if (localDoAlvo.length) pedirSedeReceita(chave);
                var requisitosAlvo = requisitosDeste.filter(function (campo) {
                    return CHAVES_CAMPO_ALVO.indexOf(campo) !== -1;
                });
                var requisitos = requisitosDeste.filter(function (campo) {
                    return CHAVES_CAMPO_ALVO.indexOf(campo) === -1;
                });
                var pendentes = requisitosDeste
                    .filter(function (campo) { return String(a.dadosPf[campo] || '').trim() === ''; });
                // Documento de identidade (RG × CIN): campos que a UNIÃO das fontes marcadas pede
                // (renderizados sempre, preenchidos ou não — igual a `requisitos`), e o marcador
                // sintético que força o card aberto enquanto NENHUMA fonte tiver o ramo completo.
                var camposDocumento = [];
                gruposDocumentoDoAlvo(a).forEach(function (grupo) {
                    grupo.forEach(function (campo) {
                        if (camposDocumento.indexOf(campo) === -1) camposDocumento.push(campo);
                    });
                });
                if (!documentoIdentidadeSatisfeito(a)) pendentes = pendentes.concat(['documento_identidade_pf']);
                // Card DESTE alvo indo para a janela: ele sai da lista (que fica com um lembrete
                // no lugar) e vira o corpo do modal, sem moldura própria nem cabeçalho — a janela
                // já diz de quem é o formulário, e repetir o nome come a altura útil em 390px.
                var noModal = alvoNoModal === chave;
                var aberto = noModal || a.expandido === true || pendentes.length > 0;

                var chip = document.createElement('div');
                chip.className = noModal
                    ? 'text-sm text-gray-700'
                    : 'rounded border border-gray-300 bg-gray-50 px-3 py-2 text-sm text-gray-700';

                var cabecalho = document.createElement('div');
                cabecalho.className = 'flex items-center gap-2';
                var titulo = document.createElement('strong');
                titulo.className = 'min-w-0 flex-1 truncate text-sm text-gray-800';
                titulo.textContent = a.label;
                cabecalho.appendChild(titulo);
                var tipo = document.createElement('span');
                tipo.className = 'rounded px-1.5 py-0.5 text-sm font-bold text-white';
                tipo.style.backgroundColor = a.tipoPessoa === 'PF' ? '#6b7280' : '#374151';
                tipo.textContent = a.tipoPessoa;
                cabecalho.appendChild(tipo);

                // Chevron idêntico pros dois tipos: PJ não tem requisito nenhum, mas tem ficha —
                // era daí que vinha a divergência ("CPF abre, CNPJ não").
                var toggle = document.createElement('button');
                toggle.type = 'button';
                toggle.className = 'alvo-toggle flex flex-shrink-0 items-center gap-1 text-sm font-semibold text-gray-500 hover:text-gray-900';
                toggle.innerHTML = '<span class="alvo-toggle-label">' + (aberto ? 'Ocultar' : 'Ver ficha') + '</span>'
                    + '<svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="transform:rotate(' + (aberto ? 90 : 0) + 'deg)"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>';
                toggle.title = pendentes.length > 0
                    ? 'Há campo obrigatório em branco, o card fica aberto até você preencher.'
                    : '';
                // Porta de entrada MANUAL da janela: só aparece no card que tem campo obrigatório em
                // branco. Alvo completo não ganha botão — abrir uma janela para conferir o que já
                // está preenchido é um clique sem decisão, e o card aberto já mostra tudo.
                if (!noModal && pendentes.length > 0) {
                    var abrirJanelaBtn = document.createElement('button');
                    abrirJanelaBtn.type = 'button';
                    abrirJanelaBtn.className = 'flex-shrink-0 rounded px-2 py-1 text-sm font-semibold text-white';
                    abrirJanelaBtn.style.backgroundColor = '#b45309';
                    abrirJanelaBtn.textContent = 'Preencher (' + pendentes.length + ')';
                    abrirJanelaBtn.title = 'Abrir só os dados deste alvo, um de cada vez.';
                    abrirJanelaBtn.addEventListener('click', function () { abrirDadosAlvo(chave); });
                    cabecalho.appendChild(abrirJanelaBtn);
                }

                toggle.addEventListener('click', function () {
                    if (pendentes.length > 0) return; // forçado aberto: recolher esconderia o bloqueio
                    a.expandido = !a.expandido;
                    a.expandidoManual = a.expandido;
                    renderSelecionados();
                });
                cabecalho.appendChild(toggle);

                var x = document.createElement('button');
                x.type = 'button';
                x.className = 'alvo-remover text-gray-500 hover:text-gray-700 font-bold';
                x.textContent = '×';
                x.addEventListener('click', function () { removerAlvo(chave); });
                cabecalho.appendChild(x);
                if (noModal) cabecalho.classList.add('hidden');
                chip.appendChild(cabecalho);

                // Corpo colapsável — requisitos (quando a fonte pedir) + ficha de certidões.
                var corpo = document.createElement('div');
                if (!aberto) corpo.className = 'hidden';
                chip.appendChild(corpo);
                if (ambientalPJ(a)) corpo.appendChild(seletorAmbiental(a));
                if (cndMultiAtiva(a)) corpo.appendChild(montarCndUfs(a, chave, noModal));

                // Campos que identificam o OBJETO da consulta (ano-base, imóvel urbano ou rural),
                // não a pessoa: valem para CPF e CNPJ, então são requisito de ALVO e não da ficha PF.
                // Um mapa evita repetir o mesmo bloco de input a cada fonte nova.
                // Grid, não empilhado: com 4 campos (matrícula do imóvel) a coluna única virava uma
                // torre de inputs estreitos, cada um com 220px de largura máxima e o resto vazio.
                var gridAlvo = document.createElement('div');
                gridAlvo.className = 'mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2';
                var temCampoAlvo = false;
                // Os campos deste chip, por chave: município e UF se conversam (a lista de
                // municípios depende da UF escolhida logo ao lado).
                var camposDoChip = {};

                CAMPOS_ALVO.forEach(function (campo) {
                    var obrigatorio = requisitosAlvo.indexOf(campo.chave) !== -1;
                    // Campo de escopo aparece por conta das fontes marcadas, sem ser requisito —
                    // e vira obrigatório quando alguma fonte de fato exige (o MPT pede a UF).
                    var deEscopo = !obrigatorio && escopoAlvo.indexOf(campo.chave) !== -1;
                    if (!obrigatorio && !deEscopo) return;
                    temCampoAlvo = true;
                    var wrap = document.createElement('label');
                    wrap.className = 'block ' + (campo.largura || '');
                    var rotulo = document.createElement('span');
                    rotulo.className = 'mb-0.5 block text-sm text-gray-500';
                    // Sem `*` no escopo: asterisco em campo que pode ficar em branco treina o
                    // usuário a ignorar o asterisco dos campos que realmente travam a execução.
                    var ufDaPrevia = campo.chave === 'uf' && previaRodaNoAlvo(a);
                    rotulo.textContent = (ufDaPrevia ? 'Em qual estado procurar imóveis?' : campo.label) + (obrigatorio ? ' *' : '');
                    // UF é escolha entre 27, não digitação: o `select` mata de uma vez a UF
                    // inexistente, o caixa-baixa e — o que doía — o estado intermediário de 1 letra.
                    // Digitando, cada tecla emitia um alvo com `uf: "S"`, que não cota cartório
                    // nenhum; era o que travava o botão Executar e o que deixava a lista de
                    // municípios sem carregar (ela só busca com a UF de 2 letras).
                    // `lista` é o mesmo argumento da UF levado ao campo de rol fechado: a comarca do
                    // TJMG tem 298 valores exatos, e digitar um que a origem não conhece deixa a
                    // fonte indisponível DEPOIS de a consulta inteira estar montada.
                    var ehSelect = campo.controle === 'uf' || campo.controle === 'lista';
                    var input = document.createElement(ehSelect ? 'select' : 'input');
                    if (ehSelect) {
                        var vazia = document.createElement('option');
                        vazia.value = '';
                        vazia.textContent = 'Selecione…';
                        input.appendChild(vazia);
                        var opcoesCampo = campo.controle === 'uf'
                            ? UFS.map(function (sigla) {
                                if (!ufDaPrevia) return { valor: sigla, label: sigla };
                                var preco = PRECOS_PREVIA_UF[sigla];
                                return { valor: sigla, label: sigla + (preco != null ? ' - ' + brl(preco) : ', prévia indisponível') };
                            })
                            : (OPCOES_ESCOPO[campo.chave] || []);
                        opcoesCampo.forEach(function (opcao) {
                            var op = document.createElement('option');
                            op.value = opcao.valor;
                            op.textContent = opcao.label;
                            input.appendChild(op);
                        });
                    } else {
                        input.type = campo.tipo || 'text';
                        if (campo.tipo === 'number') {
                            input.min = campo.min;
                            input.max = typeof campo.max === 'function' ? campo.max() : campo.max;
                        } else {
                            input.maxLength = campo.maxLength || 40;
                            if (campo.inputMode) input.inputMode = campo.inputMode;
                        }
                        if (campo.placeholder) input.placeholder = campo.placeholder;
                    }
                    input.value = a.dadosPf[campo.chave] || '';
                    input.className = 'w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none';

                    // Aviso inline: UF fora da lista chegaria ao provedor e voltaria 606/607 FATURADO.
                    var erro = document.createElement('span');
                    erro.className = 'mt-0.5 block text-sm hidden';
                    erro.style.color = 'var(--ui-tint-amber-text)';

                    input.addEventListener('input', function () {
                        var mascara = MASCARAS[campo.mascara] || MASCARAS.texto;
                        // Valor de `<select>` nunca passa por máscara: ele já é uma das opções, e
                        // reescrevê-lo só serviria para não bater com nenhum `option`.
                        var mascarado = ehSelect ? input.value : mascara(input.value);

                        // 🔴 Só reescreve quando a máscara REALMENTE mudou o texto. Reatribuir
                        // `value` a cada tecla fecha a lista de sugestões do navegador — era esse o
                        // motivo de o autocomplete de município nunca abrir: a lista era carregada
                        // e populada certo, e o próprio handler a derrubava na tecla seguinte.
                        if (mascarado !== input.value) {
                            var pos = input.selectionStart;
                            var antes = input.value.length;
                            input.value = mascarado;
                            // Cursor: máscara que insere separador (SQL) empurra o caret; sem isto, digitar
                            // no meio do campo joga o cursor para o fim a cada tecla.
                            if (['text', 'tel', 'search', 'url', 'password'].indexOf(input.type) !== -1 && pos !== null) {
                                input.setSelectionRange(pos + (input.value.length - antes), pos + (input.value.length - antes));
                            }
                        }
                        a.dadosPf[campo.chave] = input.value;

                        // 🔴 A checagem inline era SÓ de UF e escrita à mão aqui. Todo o resto —
                        // placa, telefone, e-mail, SQL, cartório, título — ficava mudo até o POST,
                        // e o erro voltava como 422 genérico depois do clique em Executar, longe do
                        // input que o causou. Agora quem sabe validar cada campo é o registro
                        // (`campos-consulta.js`), o mesmo que o drawer do canvas consome.
                        var problema = REGISTRO_CAMPOS && REGISTRO_CAMPOS.validarCampo
                            ? REGISTRO_CAMPOS.validarCampo(campo.chave, input.value)
                            : '';
                        erro.textContent = problema;
                        erro.classList.toggle('hidden', problema === '');
                        input.style.borderColor = problema === '' ? '' : 'var(--ui-tint-amber-border)';

                        atualizarResumo();
                    });
                    wrap.appendChild(rotulo);
                    wrap.appendChild(input);
                    wrap.appendChild(erro);
                    gridAlvo.appendChild(wrap);
                    camposDoChip[campo.chave] = { input: input, erro: erro, wrap: wrap };
                });

                // Autocomplete do município do cartório: lista real do ONR para a UF escolhida ao
                // lado. Avisa, ainda na tela, quando o nome digitado não existe no cadastro — antes
                // era um "não foi possível cotar" genérico, e o usuário repetia o mesmo erro.
                //
                // 🔴 Painel PRÓPRIO, não `<datalist>`. O nativo só sugere enquanto se digita, nunca
                // abre a lista inteira ao clicar, e some assim que qualquer handler reescreve o
                // `value` — três motivos para o usuário achar que "não expande" e digitar à mão o
                // nome do município, que é a origem do cartório errado (emolumento sem estorno).
                // Aqui: clicou, abriu com os 280 municípios; digitou, filtra sem acento nem caixa.
                if (camposDoChip.imovel_municipio && camposDoChip.imovel_uf) {
                    montarPainelMunicipio(camposDoChip.imovel_municipio, camposDoChip.imovel_uf, {
                        // Mesma chave da carga (UF + fonte): marcar a certidão depois de a lista
                        // da visualização ter carregado não pode continuar conferindo o campo
                        // contra a lista curta.
                        nomes: function (uf) { return municipiosPorUf[chaveMunicipios(uf)]; },
                        carregar: carregarMunicipiosCartorio,
                        avisoInexistente: 'Município sem cartório cadastrado nesta UF, escolha um da lista.'
                    });
                }

                // "Município da consulta" (escopo): a mesma peça, com os 5.571 municípios do IBGE.
                // Era texto livre — em branco ou com grafia que a origem não conhece, a CEAT de SP e
                // a CND Municipal saíam "não se aplica" depois de a consulta rodar (lote 748).
                if (camposDoChip.municipio) {
                    montarPainelMunicipio(camposDoChip.municipio, camposDoChip.uf || null, {
                        uf: function () { return (a.dadosPf && a.dadosPf.uf) || a.uf || ''; },
                        nomes: function (uf) { return municipiosIbgePorUf[uf]; },
                        carregar: carregarMunicipiosIbge,
                        avisoInexistente: 'Município não encontrado nesta UF, escolha um da lista.'
                    });
                }

                // Lista dos cartórios do município. Era o ÚLTIMO dos quatro campos do imóvel sem
                // lista: a UF é select, o município ganhou painel depois do lote 302, e o cartório
                // seguia sendo um inteiro de 1 a 999 adivinhado. Errar aqui não devolve erro —
                // devolve a matrícula de OUTRO cartório, com emolumento que não estorna.
                //
                // 🔴 `<datalist>` aqui e painel próprio no município NÃO é incoerência: são 280
                // municípios contra 1 a 10 cartórios, e o defeito do nativo (não abrir a lista
                // inteira no clique) só machuca em lista longa. Trocar isto por painel custaria
                // 180 linhas para o mesmo resultado.
                //
                // O campo continua DIGITÁVEL: cobertura não medida e portal mudo devolvem lista
                // vazia, e travar a venda por falta de autocomplete seria pior que a adivinhação
                // que ele substitui. Quem impede a compra sem cotação é o servidor.
                if (camposDoChip.imovel_cartorio && camposDoChip.imovel_municipio && camposDoChip.imovel_uf) {
                    (function (cart, mun, ufCampo) {
                        var lista = document.createElement('datalist');
                        lista.id = 'cartorios-' + Math.random().toString(36).slice(2);
                        cart.wrap.appendChild(lista);
                        cart.input.setAttribute('list', lista.id);
                        cart.input.setAttribute('autocomplete', 'off');

                        var conhecidos = [];
                        var emVoo = '';

                        function conferir() {
                            var digitado = String(cart.input.value || '').trim();
                            // Sem lista ou sem valor não há o que afirmar. Silêncio é melhor que um
                            // alerta que o usuário não sabe resolver — mesma regra do município.
                            if (!conhecidos.length || digitado === '') {
                                cart.erro.classList.add('hidden');
                                cart.input.style.borderColor = '';
                                return;
                            }

                            var existe = conhecidos.some(function (c) { return String(c.numero) === digitado; });
                            cart.erro.textContent = existe ? '' : 'Este município não tem ' + digitado + 'º RI, escolha um da lista.';
                            cart.erro.classList.toggle('hidden', existe);
                            cart.input.style.borderColor = existe ? '' : 'var(--ui-tint-amber-border)';
                        }

                        function pintar() {
                            lista.innerHTML = '';
                            conhecidos.forEach(function (c) {
                                var op = document.createElement('option');
                                // O VALUE é o ordinal, que é o que o pedido recebe; o rótulo
                                // ("01º RI - TAQUARITINGA - SP") vai no texto. O browser insere o
                                // value, então a validação `^[1-9]\d{0,2}$` segue valendo intacta.
                                op.value = String(c.numero);
                                op.label = c.rotulo;
                                op.textContent = c.rotulo;
                                lista.appendChild(op);
                            });
                            cart.input.placeholder = conhecidos.length ? 'Escolha da lista' : '1 = 1º RI';
                        }

                        function recarregar() {
                            var uf = String(ufCampo.input.value || '').toUpperCase();
                            var municipio = String(mun.input.value || '').trim();

                            if (uf.length !== 2 || municipio === '') {
                                conhecidos = [];
                                pintar();
                                conferir();
                                return;
                            }

                            var pedido = uf + '|' + municipio + '|' + fonteDaListaCartorio();
                            if (pedido === emVoo) return;
                            emVoo = pedido;

                            fetch('/app/consulta/nova/fontes/cartorios-cartorio?uf=' + encodeURIComponent(uf)
                                + '&municipio=' + encodeURIComponent(municipio)
                                + '&fonte=' + encodeURIComponent(fonteDaListaCartorio()), {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' }
                            }).then(function (r) { return r.json(); })
                                .then(function (d) {
                                    if (pedido !== emVoo) return;
                                    conhecidos = (d && d.cartorios) || [];
                                    pintar();
                                    conferir();
                                })
                                // 🔴 Falha volta ao texto livre em vez de travar: 429 do throttle,
                                // portal fora do ar e município sem cobertura são todos "não sei",
                                // e "não sei" não pode virar "você não pode comprar".
                                .catch(function () {
                                    if (pedido !== emVoo) return;
                                    conhecidos = [];
                                    pintar();
                                    conferir();
                                });
                        }

                        mun.input.addEventListener('change', recarregar);
                        mun.input.addEventListener('blur', recarregar);
                        ufCampo.input.addEventListener('change', recarregar);
                        cart.input.addEventListener('blur', conferir);
                        cart.input.addEventListener('change', conferir);
                        recarregar();
                    })(camposDoChip.imovel_cartorio, camposDoChip.imovel_municipio, camposDoChip.imovel_uf);
                }

                // Prévia do preço do cartório. Faz duas coisas ao mesmo tempo: mostra o valor REAL
                // (que varia por município — R$ 31 em BH, R$ 73 no Rio) e aquece o cache da cotação,
                // que é uma cascata lenta no portal do ONR. Sem isto, a espera de ~9s cai no clique
                // do Executar, com o botão parado e nenhuma explicação.
                if (camposDoChip.imovel_uf && camposDoChip.imovel_municipio && camposDoChip.imovel_cartorio) {
                    (function (ufC, munC, cartC) {
                        var linha = document.createElement('p');
                        linha.className = 'mt-1 hidden text-sm sm:col-span-2';
                        gridAlvo.appendChild(linha);

                        var timer = null;
                        var ultimoPedido = '';

                        function mostrar(texto, cor) {
                            linha.textContent = texto;
                            linha.style.color = cor;
                            linha.classList.remove('rounded', 'border', 'px-3', 'py-2');
                            linha.style.backgroundColor = '';
                            linha.style.borderColor = '';
                            linha.classList.remove('hidden');
                        }

                        function cotar() {
                            var uf = String(ufC.input.value || '').toUpperCase();
                            var municipio = String(munC.input.value || '').trim();
                            var cartorio = String(cartC.input.value || '').trim();

                            if (uf.length !== 2 || municipio === '' || cartorio === '') {
                                linha.classList.add('hidden');
                                return;
                            }

                            var fonteCotada = fonteCartorioSelecionada();

                            // Nenhum documento de cartório marcado: não há o que cotar (os campos do
                            // imóvel podem estar na tela por causa de outra fonte).
                            if (!fonteCotada) {
                                linha.classList.add('hidden');
                                return;
                            }

                            var pedido = uf + '|' + municipio + '|' + cartorio + '|' + fonteCotada;
                            if (pedido === ultimoPedido) return;
                            ultimoPedido = pedido;
                            // Imóvel ou documento novo: a recusa anterior era de outra cotação.
                            if (bloqueioOnr) { bloqueioOnr = ''; bloqueioOnrAviso = null; atualizarResumo(); }

                            mostrar('Consultando a tabela de emolumentos do cartório…', '#6b7280');

                            fetch('/app/consulta/nova/fontes/preco-cartorio?uf=' + encodeURIComponent(uf)
                                + '&municipio=' + encodeURIComponent(municipio)
                                + '&cartorio=' + encodeURIComponent(cartorio)
                                + '&fonte=' + encodeURIComponent(fonteCotada), {
                                headers: { 'X-Requested-With': 'XMLHttpRequest' }
                            }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                                .then(function (res) {
                                    // Resposta de um alvo já reescrito pelo usuário não pode pintar a tela.
                                    if (pedido !== ultimoPedido) return;

                                    if (!res.ok || !res.data.success) {
                                        bloqueioOnr = res.data && res.data.bloqueado ? (res.data.error || '') : '';
                                        bloqueioOnrAviso = bloqueioOnr && res.data.aviso ? res.data.aviso : null;
                                        if (bloqueioOnr) {
                                            desenharAvisoOnr(linha);
                                            linha.style.color = 'var(--ui-tint-red-text, #b91c1c)';
                                            linha.classList.add('rounded', 'border', 'px-3', 'py-2');
                                            linha.style.backgroundColor = 'var(--ui-tint-red-bg, #fef2f2)';
                                            linha.style.borderColor = 'var(--ui-tint-red-border, #fecaca)';
                                            linha.classList.remove('hidden');
                                            atualizarResumo();
                                            return;
                                        }
                                        mostrar(res.data.error || 'Não foi possível cotar este cartório.', '#b45309');
                                        return;
                                    }

                                    var p = res.data.preco;
                                    // Preço fechado, sem abrir quanto é emolumento e quanto é nossa
                                    // taxa (decisão comercial de 2026-08-12). O backend também não
                                    // manda mais a quebra — não adianta procurar aqui.
                                    // Nomear o documento: com duas fontes de cartório na vitrine, um
                                    // número solto não diz de qual delas é — e elas diferem em 3,3×.
                                    var rotulo = fonteCotada === 'registradores_certidao'
                                        ? 'Certidão de inteiro teor neste cartório: R$ '
                                        : 'Visualização da matrícula neste cartório: R$ ';

                                    // Prazo do cartório DESTE pedido, quando ele publica um. A
                                    // vitrine promete "4h úteis", que é o prazo de Taquaritinga —
                                    // outros cartórios publicam 5 dias para o mesmo documento, e
                                    // descobrir isso depois de pagar é o que faz o cliente pedir de
                                    // novo (outro emolumento, não estornável).
                                    var prazo = res.data.prazo
                                        ? ' · sai em até ' + res.data.prazo
                                        : '';

                                    mostrar(rotulo + p.total.toFixed(2).replace('.', ',') + prazo, '#047857');
                                })
                                .catch(function () {
                                    if (pedido === ultimoPedido) linha.classList.add('hidden');
                                });
                        }

                        function agendar() {
                            clearTimeout(timer);
                            // Espera a digitação parar: cada cotação nova é uma cascata no portal.
                            timer = setTimeout(cotar, 700);
                        }

                        [ufC, munC, cartC].forEach(function (c) {
                            c.input.addEventListener('input', agendar);
                            c.input.addEventListener('change', agendar);
                        });
                        cotar();
                    })(camposDoChip.imovel_uf, camposDoChip.imovel_municipio, camposDoChip.imovel_cartorio);
                }

                if (temCampoAlvo) corpo.appendChild(gridAlvo);

                // Uma linha dizendo o que o campo faz. Sem ela, "UF da consulta" pré-preenchido
                // com o estado da sede parece um dado do cadastro que a tela repetiu — e o usuário
                // não descobre que pode trocá-lo, que é a razão de o campo existir.
                if (escopoAlvo.length > 0) {
                    var notaEscopo = document.createElement('p');
                    notaEscopo.className = 'mt-1 text-sm leading-snug text-gray-500';
                    // O texto nomeia só os campos que ESTÃO na tela: há fonte que usa o município
                    // sem usar a UF (bombeiros de SP), e prometer um campo que não existe manda o
                    // usuário procurar o que não está lá.
                    var quais = [];
                    if (escopoAlvo.indexOf('uf') !== -1) quais.push('a UF');
                    if (escopoAlvo.indexOf('municipio') !== -1) quais.push('o município');
                    if (escopoAlvo.indexOf('comarca') !== -1) quais.push('a comarca');
                    var oQue = quais.length > 1
                        ? quais.slice(0, -1).join(', ') + ' ou ' + quais[quais.length - 1]
                        : quais[0];
                    notaEscopo.textContent = 'Onde consultar: troque ' + oQue
                        + ' para consultar fora da sede do alvo, o cadastro é apenas a sugestão inicial.';
                    corpo.appendChild(notaEscopo);

                    // A comarca precisa da sua própria linha: o campo se explica menos que a UF, e
                    // a consequência de errá-lo é pior — a certidão sai válida, só que falando de
                    // outra comarca, e o cliente pagou por ela.
                    if (escopoAlvo.indexOf('comarca') !== -1) {
                        var notaComarca = document.createElement('p');
                        notaComarca.className = 'mt-0.5 text-sm leading-snug text-gray-500';
                        notaComarca.textContent = 'A certidão do TJMG é emitida por comarca e cobre só a comarca pedida. '
                            + 'Preenchemos a comarca competente pela cidade do alvo, são 298 para os 853 municípios '
                            + 'de Minas, e a de Acaiaca, por exemplo, é Ponte Nova. Confira, e troque se o alvo '
                            + 'responde em outra.';
                        corpo.appendChild(notaComarca);
                    }
                }

                // Lugar desta consulta ≠ sede da Receita: dito ANTES de executar, com o atalho de
                // volta. Consultar fora da sede é legítimo (a contraparte opera em outro estado), por
                // isso é aviso e não trava. Repinta no próprio lugar quando a UF ou o município mudam:
                // o handler do campo não redesenha o card, para não roubar o foco de quem digita.
                if (localDoAlvo.length) {
                    var slotAvisoSede = document.createElement('div');
                    var pintarAvisoSede = function () {
                        slotAvisoSede.innerHTML = '';
                        var aviso = avisoSedeReceita(chave, a, localDoAlvo);
                        if (aviso) slotAvisoSede.appendChild(aviso);
                    };
                    pintarAvisoSede();
                    corpo.appendChild(slotAvisoSede);
                    ['uf', 'municipio'].forEach(function (campo) {
                        if (!camposDoChip[campo]) return;
                        camposDoChip[campo].input.addEventListener('input', pintarAvisoSede);
                        camposDoChip[campo].input.addEventListener('change', pintarAvisoSede);
                    });
                }

                if (a.tipoPessoa === 'PF') {
                    // A lista mora em `CAMPOS_PF` (escopo do módulo): quem desenha os inputs e quem
                    // NOMEIA o campo na ficha de parâmetros leem a MESMA fonte — dois rótulos para o
                    // mesmo campo é exatamente o que `advocacia.rotulos_campos` existe para impedir.
                    var campos = CAMPOS_PF;
                    var grid = document.createElement('div');
                    grid.className = 'mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2';

                    // F6: ao sair de um campo (blur), guarda a identidade PF no perfil durável por CPF
                    // — não espera a consulta executar. Feedback visível abaixo dos campos.
                    var salvoStatus = document.createElement('p');
                    salvoStatus.className = 'mt-1 text-sm hidden';

                    // Nome da pesquisa e nome do cadastro são duas versões visíveis da mesma
                    // pessoa. Quando divergem, a tela pede confirmação explícita (marcada por
                    // padrão) antes de sincronizar a ficha principal; nascimento/filiação seguem
                    // somente no perfil privado do CPF.
                    if (typeof a.sincronizarNomeFicha === 'undefined') a.sincronizarNomeFicha = true;
                    var sincronizarNomeBox = document.createElement('label');
                    sincronizarNomeBox.className = 'mt-2 hidden items-start gap-2 rounded border px-2.5 py-2 cursor-pointer';
                    sincronizarNomeBox.style.borderColor = 'var(--ui-tint-action-border)';
                    sincronizarNomeBox.style.backgroundColor = 'var(--ui-tint-action-bg)';
                    var sincronizarNomeCheck = document.createElement('input');
                    sincronizarNomeCheck.type = 'checkbox';
                    sincronizarNomeCheck.className = 'mt-0.5 h-4 w-4 rounded border-gray-300';
                    sincronizarNomeCheck.checked = a.sincronizarNomeFicha !== false;
                    var sincronizarNomeTexto = document.createElement('span');
                    sincronizarNomeTexto.className = 'text-sm leading-snug';
                    sincronizarNomeTexto.style.color = 'var(--ui-action)';
                    sincronizarNomeBox.appendChild(sincronizarNomeCheck);
                    sincronizarNomeBox.appendChild(sincronizarNomeTexto);

                    function nomeNormalizado(valor) {
                        return String(valor || '').trim().replace(/\s+/g, ' ');
                    }

                    function nomeDivergeDaFicha() {
                        var informado = nomeNormalizado(a.dadosPf.nome);
                        var atual = nomeNormalizado(a.nome);
                        return informado !== '' && informado !== atual;
                    }

                    function repintarSincronizacaoNome() {
                        var diverge = nomeDivergeDaFicha();
                        sincronizarNomeBox.classList.toggle('hidden', !diverge);
                        sincronizarNomeBox.classList.toggle('flex', diverge);
                        if (!diverge) return;
                        sincronizarNomeTexto.textContent = 'Também atualizar a ficha deste '
                            + (a.tipo === 'cliente' ? 'cliente' : 'participante') + ': “'
                            + (nomeNormalizado(a.nome) || 'sem nome') + '” → “'
                            + nomeNormalizado(a.dadosPf.nome) + '”.';
                    }

                    sincronizarNomeCheck.addEventListener('change', function () {
                        a.sincronizarNomeFicha = sincronizarNomeCheck.checked;
                    });

                    function salvarPerfilPfChip() {
                        var docDig = String(a.documento || '').replace(/\D/g, '');
                        if (docDig.length !== 11) return;
                        // Nascimento fora da janela civil não sobe: o autosave é por `change`, e o
                        // `change` do campo de data dispara com o ano pela metade. Gravar `0002-…`
                        // no perfil durável contamina toda consulta futura deste CPF.
                        var nascimento = String(a.dadosPf.birthdate || '').trim();
                        if (nascimento !== '' && !dataCivilValida(nascimento)) {
                            // Avisa em vez de sumir: sem isto o usuário só descobriria a data pela
                            // metade no 422 do Confirmar, depois de montar o lote inteiro.
                            salvoStatus.textContent = 'Nascimento incompleto, informe uma data entre 01/01/1900 e hoje.';
                            salvoStatus.style.color = 'var(--ui-tint-amber-text)';
                            salvoStatus.classList.remove('hidden');

                            return;
                        }
                        salvoStatus.textContent = 'Salvando…';
                        salvoStatus.style.color = 'var(--ui-text-muted)';
                        salvoStatus.classList.remove('hidden');
                        fetch('/app/consulta/nova/perfil-pf', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                            body: JSON.stringify({
                                documento: docDig,
                                nome: a.dadosPf.nome || '',
                                birthdate: nascimento,
                                nome_mae: a.dadosPf.nome_mae || '',
                                nome_pai: a.dadosPf.nome_pai || '',
                                uf_nascimento: a.dadosPf.uf_nascimento || '',
                                uf: a.dadosPf.uf || '',
                                titulo_eleitoral: a.dadosPf.titulo_eleitoral || '',
                                alvo_tipo: a.tipo,
                                alvo_id: a.id,
                                atualizar_nome_ficha: nomeDivergeDaFicha() && a.sincronizarNomeFicha !== false
                            })
                        }).then(function (r) {
                            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
                        }).then(function (res) {
                            var d = res.data;
                            if (!res.ok) {
                                salvoStatus.textContent = mensagemResposta(d, 'Não foi possível guardar os dados.');
                                salvoStatus.style.color = 'var(--ui-tint-amber-text)';
                                return;
                            }
                            if (d && d.salvo) {
                                if (d.nome_atualizado && d.nome_ficha) {
                                    a.nome = d.nome_ficha;
                                    a.label = d.nome_ficha + ' · ' + formatarDoc(a.documento);
                                    titulo.textContent = a.label;
                                    repintarSincronizacaoNome();
                                }
                                salvoStatus.textContent = d.nome_atualizado
                                    ? '✓ Dados guardados e nome atualizado na ficha'
                                    : '✓ Guardado para as próximas consultas deste CPF';
                                salvoStatus.style.color = 'var(--ui-tint-green-text)';
                            } else {
                                salvoStatus.classList.add('hidden');
                            }
                        }).catch(function () {
                            salvoStatus.textContent = 'Não deu pra guardar agora, será salvo ao consultar.';
                            salvoStatus.style.color = 'var(--ui-tint-amber-text)';
                        });
                    }

                    function montarCampoPf(campo) {
                        var wrap = document.createElement('label');
                        wrap.className = campo.largura || '';
                        var rotulo = document.createElement('span');
                        rotulo.className = 'mb-0.5 block text-sm text-gray-500';
                        rotulo.textContent = campo.label + (requisitos.indexOf(campo.chave) !== -1 || camposDocumento.indexOf(campo.chave) !== -1 ? ' *' : '');
                        // Campo com `opcoes` vira select: a origem que só aceita valores fechados
                        // (gênero da SSP-SP) não pode receber texto livre — errar é 611 billable.
                        var input;
                        if (campo.opcoes) {
                            input = document.createElement('select');
                            campo.opcoes.forEach(function (opcao) {
                                var op = document.createElement('option');
                                op.value = opcao.valor;
                                op.textContent = opcao.label;
                                input.appendChild(op);
                            });
                        } else {
                            input = document.createElement('input');
                            input.type = campo.tipo;
                            if (campo.tipo === 'text') input.maxLength = campo.max || 200;
                            if (campo.inputMode) input.inputMode = campo.inputMode;
                            if (campo.placeholder) input.placeholder = campo.placeholder;
                            // O range não impede a digitação (nenhum browser trava o campo de
                            // data), mas marca `:invalid` e dá o aviso nativo enquanto o ano está
                            // incompleto — quem barra de fato é `dataCivilValida` no salvamento.
                            if (campo.tipo === 'date') {
                                input.min = DATA_MINIMA;
                                input.max = dataHojeIso();
                            }
                        }
                        input.value = a.dadosPf[campo.chave] || '';
                        input.className = 'w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none';
                        var erroPf = document.createElement('span');
                        erroPf.className = 'mt-1 block text-sm hidden';
                        erroPf.style.color = 'var(--ui-tint-amber-text)';
                        input.addEventListener('input', function () {
                            if (!campo.opcoes && campo.tipo !== 'date') {
                                var pos = input.selectionStart;
                                var antes = input.value.length;
                                var valor = REGISTRO_CAMPOS.mascaraDe(campo.chave)(input.value);
                                if (input.maxLength > 0) valor = valor.slice(0, input.maxLength);
                                if (valor !== input.value) {
                                    input.value = valor;
                                    if (pos !== null) input.setSelectionRange(
                                        Math.max(0, pos + valor.length - antes),
                                        Math.max(0, pos + valor.length - antes)
                                    );
                                }
                            }
                            var problema = campo.tipo === 'date' && input.value && !dataCivilValida(input.value)
                                ? 'Informe uma data válida entre 01/01/1900 e hoje.'
                                : REGISTRO_CAMPOS.validarCampo(campo.chave, input.value);
                            erroPf.textContent = problema;
                            erroPf.classList.toggle('hidden', !problema);
                            input.setAttribute('aria-invalid', problema ? 'true' : 'false');
                            a.dadosPf[campo.chave] = input.value;
                            if (campo.chave === 'nome') repintarSincronizacaoNome();
                            atualizarResumo();
                        });
                        // Select não emite `input` em todo browser — sem isto o gênero escolhido
                        // não chegava ao alvo e a fonte ficava INDISPONÍVEL sem motivo aparente.
                        if (campo.opcoes) {
                            input.addEventListener('change', function () {
                                a.dadosPf[campo.chave] = input.value;
                                atualizarResumo();
                            });
                        }
                        input.addEventListener('change', salvarPerfilPfChip);
                        wrap.appendChild(rotulo);
                        wrap.appendChild(input);
                        wrap.appendChild(erroPf);

                        return wrap;
                    }

                    // 🔴 Abrir o chip mostra SÓ o que as consultas marcadas exigem. A ficha PF tem
                    // 13 campos e nenhuma seleção pede os 13: despejar todos fazia o usuário
                    // procurar os 2 obrigatórios no meio de 11 que não travam nada — e o alerta
                    // "complete os campos com *" apontava para uma parede de inputs iguais.
                    // O resto continua alcançável em um clique (não some, recolhe).
                    var obrigatorios = campos.filter(function (campo) {
                        return requisitos.indexOf(campo.chave) !== -1 || camposDocumento.indexOf(campo.chave) !== -1;
                    });
                    var opcionais = campos.filter(function (campo) {
                        return requisitos.indexOf(campo.chave) === -1 && camposDocumento.indexOf(campo.chave) === -1;
                    });

                    obrigatorios.forEach(function (campo) { grid.appendChild(montarCampoPf(campo)); });
                    if (obrigatorios.length) corpo.appendChild(grid);

                    // 🔴 RG × CIN é OU exclusivo, não E — sem esta nota, dois campos com `*` lado a
                    // lado leriam como "os dois são obrigatórios" e o usuário preencheria trabalho
                    // à toa (ou pior, travaria achando que falta o segundo). Buraco do lote 704
                    // (2026-09-21): a fonte cobrava e só avisava da falta DEPOIS, porque o campo
                    // nem aparecia aqui — `requisitos_pf` sozinho não sabe expressar o OU.
                    //
                    // A frase respeita o GRUPO (RG completo do atestado da SSP-SP é 3 campos, não
                    // 1) — achatar tudo numa lista só de campos leria "RG OU Dígito do RG", que
                    // sugere o dígito sozinho bastar. Grupos idênticos (duas fontes pedindo o
                    // mesmo par) não se repetem na frase.
                    var gruposTexto = [];
                    gruposDocumentoDoAlvo(a).forEach(function (grupo) {
                        var texto = grupo.map(rotuloCampo).join(' + ');
                        if (gruposTexto.indexOf(texto) === -1) gruposTexto.push(texto);
                    });
                    if (gruposTexto.length) {
                        var notaDocumento = document.createElement('p');
                        notaDocumento.className = 'mt-2 text-sm';
                        var docPendente = fontesComDocumentoPendente(a).length > 0;
                        notaDocumento.style.color = docPendente ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-soft)';
                        notaDocumento.textContent = 'Documento de identidade: informe '
                            + gruposTexto.join(' OU ') + ', não precisa preencher os dois.';
                        corpo.appendChild(notaDocumento);
                    }

                    // O aviso fica COLADO nos campos que ele cobra. Depois do bloco opcional (onde
                    // estava) ele aparecia a meia tela dos inputs com *, apontando para cima.
                    var faltantes = requisitos.filter(function (campo) {
                        return String(a.dadosPf[campo] || '').trim() === '';
                    });
                    // Na janela o rodapé já NOMEIA os campos que faltam ("Falta preencher: …"), o
                    // que é mais do que este aviso diz — deixá-lo aqui é a mesma cobrança duas
                    // vezes, e a de cima é a pior das duas.
                    if (faltantes.length && !noModal) {
                        var alerta = document.createElement('p');
                        alerta.className = 'mt-2 text-sm';
                        alerta.style.color = 'var(--ui-tint-amber-text)';
                        alerta.textContent = 'Complete os campos com * para executar as fontes escolhidas.';
                        corpo.appendChild(alerta);
                    }

                    if (opcionais.length && !fluxoPorAlvo) {
                        var gridOpcional = document.createElement('div');
                        gridOpcional.className = 'mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2';
                        opcionais.forEach(function (campo) { gridOpcional.appendChild(montarCampoPf(campo)); });
                        if (!a.opcionaisAbertos) gridOpcional.classList.add('hidden');

                        var toggleOpcionais = document.createElement('button');
                        toggleOpcionais.type = 'button';
                        // LINHA de contorno com chevron, não texto em negrito: colapsado precisa de
                        // affordance — em `text-sm font-semibold` solto ele lia como legenda e ficava
                        // indistinguível do "CPF incorreto?" logo abaixo. Ocupa a largura, então os
                        // dois empilham sozinhos e a margem lateral inline saiu junto.
                        toggleOpcionais.className = 'alvo-toggle mt-3 flex w-full items-center justify-between gap-2 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-semibold text-gray-700 hover:bg-gray-50';
                        toggleOpcionais.style.cursor = 'pointer';
                        toggleOpcionais.setAttribute('aria-expanded', a.opcionaisAbertos ? 'true' : 'false');
                        var rotuloOpcionais = document.createElement('span');
                        rotuloOpcionais.className = 'min-w-0 text-left';
                        rotuloOpcionais.textContent = 'Outros dados da pessoa';
                        var contagemOpcionais = document.createElement('span');
                        contagemOpcionais.className = 'ml-1.5 font-normal text-gray-500';
                        contagemOpcionais.textContent = opcionais.length + ' campos, opcional';
                        rotuloOpcionais.appendChild(contagemOpcionais);
                        var chevron = document.createElement('span');
                        chevron.className = 'flex-shrink-0 text-gray-500';
                        chevron.setAttribute('aria-hidden', 'true');
                        chevron.textContent = a.opcionaisAbertos ? '▴' : '▾';
                        toggleOpcionais.appendChild(rotuloOpcionais);
                        toggleOpcionais.appendChild(chevron);
                        toggleOpcionais.addEventListener('click', function () {
                            // Estado no alvo, não no DOM: renderSelecionados() recria o chip a cada
                            // sincronizar() e o bloco fecharia sozinho no meio da digitação.
                            a.opcionaisAbertos = !a.opcionaisAbertos;
                            renderSelecionados();
                        });
                        corpo.appendChild(toggleOpcionais);
                        corpo.appendChild(gridOpcional);
                    }

                    repintarSincronizacaoNome();
                    if (!fluxoPorAlvo) corpo.appendChild(sincronizarNomeBox);
                    corpo.appendChild(salvoStatus);

                    // Documento não participa do autosave: trocar CPF é trocar a identidade do
                    // alvo. O modal separado exige confirmação e o servidor só aceita antes de
                    // existir qualquer histórico operacional.
                    var corrigirCpf = document.createElement('button');
                    corrigirCpf.type = 'button';
                    corrigirCpf.className = 'mt-2 inline-flex min-h-8 items-center text-sm font-semibold hover:underline';
                    corrigirCpf.style.color = 'var(--ui-action)';
                    corrigirCpf.textContent = 'CPF incorreto? Corrigir cadastro';
                    corrigirCpf.addEventListener('click', function () { abrirCorrecaoCpfModal(chave); });
                    if (!fluxoPorAlvo) corpo.appendChild(corrigirCpf);
                }

                var faltantesAlvo = requisitosAlvo.filter(function (campo) {
                    return String(a.dadosPf[campo] || '').trim() === '';
                });
                if (faltantesAlvo.length && !noModal) {
                    var alertaAlvo = document.createElement('p');
                    alertaAlvo.className = 'mt-2 text-sm';
                    alertaAlvo.style.color = 'var(--ui-tint-amber-text)';
                    alertaAlvo.textContent = 'Complete os campos com * para executar as fontes escolhidas.';
                    corpo.appendChild(alertaAlvo);
                }

                // Ficha só é montada quando o card está aberto — evita GET de certidões para alvo
                // recolhido (colar 50 documentos disparava 50 requisições invisíveis).
                //
                // 🔴 E NUNCA dentro da janela. A ficha traz três blocos altos (parâmetros
                // enviados, ficha cadastral do CNPJ, consultas anteriores) que na janela empurram
                // os campos para fora da dobra em 390px — o print da primeira versão mostrava
                // "Falta preencher" repetido cinco vezes num resumo logo abaixo dos mesmos cinco
                // inputs. A janela responde uma pergunta só ("o que falta preencher aqui"); a
                // conferência do conjunto é da lista, onde a ficha continua inteira.
                if (aberto && !noModal && !fluxoPorAlvo) corpo.appendChild(montarFichaAlvo(a, chave));

                if (noModal && mAlvoDadosCorpo) {
                    // Lembrete no lugar do card: sem ele o alvo simplesmente sumiria da lista
                    // enquanto a janela está aberta, e quem arrasta a janela para o lado acha que
                    // perdeu a seleção.
                    var lembrete = document.createElement('div');
                    lembrete.className = 'rounded border border-dashed border-gray-300 bg-gray-50 px-3 py-2 text-sm text-gray-500';
                    lembrete.textContent = a.label + ', preenchendo os dados na janela aberta.';
                    selecionados.appendChild(lembrete);
                    mAlvoDadosCorpo.appendChild(chip);
                } else {
                    selecionados.appendChild(chip);
                }
            });

            pintarBarraPendentes();
            pintarChromeModalAlvo();
        }

        /**
         * ===== Janela "dados deste alvo" — o lado guiado do híbrido =====
         *
         * Ela resolve UM caso: o alvo acabou de entrar e as consultas marcadas exigem dele um campo
         * que ninguém preencheu. Fora daí a etapa 2 segue como sempre — lista de cards, todos
         * conferíveis de uma vez, que é o que o lote precisa.
         *
         * 🔴 O que a janela NÃO faz: formulário próprio. Ela hospeda o card real (ver
         * `renderSelecionados`). Sem isso seriam dois formulários para o mesmo alvo, e o segundo
         * nasceria sem o painel de municípios, sem a lista de cartórios e sem a cotação de
         * emolumento — os três lugares onde errar custa dinheiro que não estorna.
         */

        // Campos OBRIGATÓRIOS em branco deste alvo. É a mesma lista de `dadosPfCompletos`, que
        // trava o Executar: a janela cobra exatamente o que o botão cobra, nunca mais.
        function pendenciasDoAlvo(chave) {
            var a = alvos[chave];
            if (!a) return [];

            var faltando = requisitosDoAlvo(a).filter(function (campo) {
                return String((a.dadosPf || {})[campo] || '').trim() === '';
            });

            // Documento de identidade (RG × CIN): entra como UM item sintético — é o grupo
            // inteiro que falta, não um campo isolado (ver `documentoIdentidadeSatisfeito`).
            if (!documentoIdentidadeSatisfeito(a)) faltando = faltando.concat(['documento_identidade_pf']);
            if (cndMultiAtiva(a) && !(a.dadosPf.cnd_estadual_ufs || []).length) faltando.push('cnd_estadual_ufs');

            return faltando;
        }

        function alvosPendentes() {
            return Object.keys(alvos).filter(function (chave) {
                return pendenciasDoAlvo(chave).length > 0;
            });
        }

        function proximoAlvoPendente() {
            var fila = alvosPendentes().filter(function (chave) {
                var fonte = fontesMarcadas().find(function (cb) { return cb.value === fonteEmEdicao; });
                return chave !== alvoNoModal && !janelaPulada[chave]
                    && (!fonte || jsonData(fonte, 'tiposPessoa', []).indexOf(alvos[chave].tipoPessoa) !== -1);
            });

            return fila.length ? fila[0] : null;
        }

        // Abre/fecha pelo esqueleto: ele alterna `hidden`/`flex` (a caixa precisa do `display:flex`
        // para centralizar) e devolve o scroll do corpo só quando nenhum outro painel continua aberto.
        function painelDadosAlvo(abrir) {
            if (!mAlvoDados) return;
            if (typeof window.modalPainel === 'function') {
                window.modalPainel('modal-alvo-dados', abrir);
            } else {
                mAlvoDados.classList.toggle('hidden', !abrir);
                mAlvoDados.classList.toggle('flex', abrir);
                document.body.style.overflow = abrir ? 'hidden' : '';
            }
        }

        function abrirDadosAlvo(chave) {
            if (!mAlvoDados || !mAlvoDadosCorpo || !alvos[chave]) return;
            // Abrir de propósito desfaz o "pulei este": senão o botão do card e o da faixa abririam
            // a janela e o `sincronizar` seguinte a fecharia de novo.
            delete janelaPulada[chave];
            alvoNoModal = chave;
            painelDadosAlvo(true);
            renderSelecionados();

            // Foco no primeiro campo VAZIO, que é o motivo de a janela ter aberto. Cair no primeiro
            // campo qualquer faria o usuário passar por cima dos preenchidos até achar o que falta.
            setTimeout(function () {
                var campos = Array.prototype.slice.call(mAlvoDadosCorpo.querySelectorAll('input, select, textarea'));
                var editaveis = campos.filter(function (el) { return el.type !== 'checkbox' && !el.disabled; });
                var vazio = editaveis.filter(function (el) { return String(el.value || '').trim() === ''; });
                var el = vazio.length ? vazio[0] : editaveis[0];
                if (fluxoPorAlvo && !pendenciasDoAlvo(chave).length && !sensivelOk()) el = document.getElementById('fontes-sensivel-finalidade');
                if (el) el.focus();
            }, 60);
        }

        function fecharDadosAlvo() {
            if (!mAlvoDados) return;
            // Fechou com campo ainda em branco = pulou, seja pelo botão, pelo X, por Esc ou pelo
            // clique fora. O card continua aberto na lista e a faixa continua cobrando; o que não
            // acontece mais é a janela voltar sozinha por cima de quem acabou de dispensá-la.
            if (alvoNoModal && pendenciasDoAlvo(alvoNoModal).length > 0) janelaPulada[alvoNoModal] = true;
            alvoNoModal = null;
            // Voltar, X, Esc e clique fora desistem do pedido; só o "Consultar agora" da janela o
            // leva adiante, e ele lê o valor antes de chegar aqui.
            consultarAoConcluir = false;
            painelDadosAlvo(false);
            // Devolve o card à lista. Os valores já estão no alvo (cada tecla escreve em
            // `a.dadosPf`), então não há nada a salvar aqui — fechar nunca perde digitação.
            renderSelecionados();
            renderRevisao();
            var retorno = retornoEdicaoParametros;
            retornoEdicaoParametros = null; fonteEmEdicao = null;
            if (retorno && retorno.origem === 'selecao') {
                // Espera o clique que fechou a janela terminar de propagar: a guarda de clique
                // fora da relação não pode interpretá-lo como um novo pedido para fechá-la.
                requestAnimationFrame(function () {
                    if (!container.isConnected || alvoNoModal) return;
                    abrirRelacaoPiloto();
                    var edicao = Array.from(document.querySelectorAll('#cfa-lista .cfa-editar')).find(function (b) { return b.dataset.fonte === retorno.fonte; });
                    if (edicao) edicao.focus({ preventScroll: true });
                });
            } else if (retorno && retorno.origem === 'revisao') {
                var botao = Array.from(document.querySelectorAll('.revisao-editar')).find(function (b) { return b.dataset.alvo === retorno.alvo; });
                if (botao) botao.focus({ preventScroll: true });
            } else if (fluxoPorAlvo && btnExecutar) btnExecutar.focus({ preventScroll: true });
        }

        /**
         * Abre a janela no primeiro alvo que ainda deve dados. Chamada no fim de `sincronizar`, e
         * não no clique que escolhe o alvo.
         *
         * 🔴 O gatilho no clique cobria UM caminho e deixava os outros mudos, que é por que a
         * janela "não aparecia": quem escolhe o alvo primeiro e SÓ DEPOIS marca a consulta que
         * exige placa (ou volta ao catálogo e acrescenta uma) não seleciona alvo nenhum naquele
         * momento — nada disparava. O mesmo valia para quem chega com alvo pronto (link do alerta,
         * Busca de Bens, `?kit=`, "monitorar esta seleção") e para o lote. Aqui a pergunta deixa de
         * ser "acabou de entrar um alvo?" e passa a ser "existe alguém devendo dado agora?", que é
         * a pergunta que o botão Executar já faz.
         */
        function talvezAbrirFilaPendentes() {
            if (!mAlvoDados || alvoNoModal || etapaAtual !== 2) return;
            if (seedsEmVoo > 0) return;
            // `#modal-sem-alvo` (z-70) decide se a CONSULTA fica de pé; enquanto ele está na tela,
            // abrir outra janela por baixo empilha duas decisões diferentes sobre a mesma seleção.
            if (modalSemAlvo && !modalSemAlvo.classList.contains('hidden')) return;
            // Modal de associação/correção aberto: o alvo ainda está sendo criado.
            if (mAssoc && !mAssoc.classList.contains('hidden')) return;
            if (mCorrigirCpf && !mCorrigirCpf.classList.contains('hidden')) return;

            // Consulta nova na seleção = exigência nova: o que foi pulado respondia a outra
            // pergunta, e continuar calado deixaria o Executar travado sem nada na tela pedindo.
            var assinatura = fontesMarcadas().map(function (cb) { return cb.value; }).sort().join('|');
            if (assinatura !== selecaoDosPulados) {
                janelaPulada = {};
                selecaoDosPulados = assinatura;
            }

            var fila = alvosPendentes().filter(function (chave) { return !janelaPulada[chave]; });
            if (fila.length) abrirDadosAlvo(fila[0]);
        }

        // Cabeçalho e rodapé da janela. Repintados a cada tecla (via `atualizarResumo`), porque é o
        // contador de pendências que diz ao usuário se ainda falta alguém depois deste alvo.
        function pintarChromeModalAlvo() {
            if (!mAlvoDados || !alvoNoModal) return;
            var a = alvos[alvoNoModal];
            if (!a) return;
            var seletorAlvo = document.getElementById('alvo-dados-selecionar');
            if (seletorAlvo) {
                var fonteAtual = fontesMarcadas().find(function (cb) { return cb.value === fonteEmEdicao; });
                var refsEdicao = Object.keys(alvos).filter(function (ref) {
                    return !fonteAtual || jsonData(fonteAtual, 'tiposPessoa', []).indexOf(alvos[ref].tipoPessoa) !== -1;
                });
                seletorAlvo.parentElement.hidden = refsEdicao.length < 2;
                var assinaturaEdicao = refsEdicao.join('|');
                if (seletorAlvo.dataset.refs !== assinaturaEdicao) {
                    seletorAlvo.replaceChildren.apply(seletorAlvo, refsEdicao.map(function (ref) {
                        var op = document.createElement('option'); op.value = ref; op.textContent = alvos[ref].label || alvos[ref].nome || alvos[ref].documento;
                        return op;
                    }));
                    seletorAlvo.dataset.refs = assinaturaEdicao;
                }
                seletorAlvo.value = alvoNoModal;
            }

            // Nome no título, documento no chip: `a.label` traz os dois e a linha de 24px quebrava
            // em duas alturas com qualquer nome comum.
            mAlvoDadosTitulo.textContent = a.nome || a.label;
            if (mAlvoDadosDoc) mAlvoDadosDoc.textContent = a.documento ? formatarDoc(a.documento) : '';
            mAlvoDadosTipo.textContent = a.tipoPessoa;

            // Quem PEDIU o dado. A janela cobrava um campo sem dizer qual consulta o exige — e é a
            // resposta que decide se vale preencher ou desmarcar a consulta. Só as marcadas que
            // rodam NESTE alvo e que declaram requisito (mesmo recorte de `requisitosDoAlvo`).
            if (mAlvoDadosFontes) {
                var pedem = fontesMarcadas().filter(function (cb) {
                    if (jsonData(cb, 'tiposPessoa', []).indexOf(a.tipoPessoa) === -1) return false;
                    var exige = jsonData(cb, 'requisitosAlvo', []).length > 0
                        || (a.tipoPessoa === 'PF' && jsonData(cb, 'requisitosPf', []).length > 0);

                    return exige;
                }).map(function (cb) { return cb.dataset.nome || cb.value; });

                mAlvoDadosFontes.textContent = '';
                if (pedem.length) {
                    mAlvoDadosFontes.appendChild(document.createTextNode(
                        'Para: '
                    ));
                    var nomes = document.createElement('strong');
                    nomes.textContent = pedem.join(' · ');
                    mAlvoDadosFontes.appendChild(nomes);
                }
                mAlvoDadosFontes.classList.toggle('hidden', pedem.length === 0);
            }

            var chaves = Object.keys(alvos);
            var pendentes = alvosPendentes();
            mAlvoDadosProgresso.textContent = 'Alvo ' + (chaves.indexOf(alvoNoModal) + 1) + ' de ' + chaves.length
                + (pendentes.length ? ' · ' + pendentes.length + ' ainda sem dados' : ' · nenhum dado pendente');

            // Nomeia os campos que faltam, não "complete os campos": com quatro inputs do imóvel na
            // tela, o aviso genérico obriga a caçar o asterisco.
            var faltam = pendenciasDoAlvo(alvoNoModal).map(rotuloCampo);
            if (fluxoPorAlvo && !sensivelOk()) faltam.push('Motivo da consulta');
            // Último passo de uma janela aberta pelo "Consultar agora": o botão consulta, e o valor
            // aparece aqui, porque o rodapé da tela que o mostrava está atrás da janela.
            var consultarAqui = fluxoPorAlvo && consultarAoConcluir && !faltam.length
                && !proximoAlvoPendente() && !quantidadeDadosPendentes();
            var avisoValor = consultarAqui && cotacaoPiloto.estado !== 'confirmada' && cotacaoPiloto.estado !== 'pendente'
                && cotacaoPiloto.mensagem;
            mAlvoDadosMotivo.textContent = faltam.length ? 'Falta preencher: ' + faltam.join(', ') + '.'
                : consultarAqui ? 'Tudo preenchido. ' + (cotacaoPiloto.estado === 'confirmada' ? 'Total ' + brl(cotacaoPiloto.total) + '.'
                    : (cotacaoPiloto.estado === 'pendente' ? 'Conferindo o valor…' : (avisoValor || '')))
                : (fluxoPorAlvo ? (proximoAlvoPendente() ? 'Dados deste alvo completos. Continue para o próximo.' : 'Tudo preenchido. Conclua para voltar às fontes.') : '');
            mAlvoDadosMotivo.classList.toggle('hidden', !mAlvoDadosMotivo.textContent);
            var tomAlerta = faltam.length || avisoValor;
            mAlvoDadosMotivo.style.backgroundColor = tomAlerta ? 'var(--ui-tint-amber-bg)' : 'var(--ui-tint-green-bg)';
            mAlvoDadosMotivo.style.color = tomAlerta ? 'var(--ui-tint-amber-text)' : 'var(--ui-tint-green-text)';

            if (fluxoPorAlvo) mAlvoDadosProximo.disabled = faltam.length > 0 || !sensivelOk();
            mAlvoDadosProximo.textContent = mAlvoDadosProximo.disabled
                ? 'Preencha os dados'
                : (proximoAlvoPendente() ? 'Próximo alvo' : (consultarAqui ? rotuloExecutarPiloto : 'Concluir'));
            // O "↓ Role para ver mais" é o do componente (`x-modal-rolagem`), igual em todo modal.
            if (window.mpRolagemAtualizar) window.mpRolagemAtualizar();
        }

        // Faixa da LISTA — a fila que o lote produz. Some com a janela aberta: ela repetiria, atrás
        // do modal, exatamente o que está na frente do usuário.
        function pintarBarraPendentes() {
            if (!barraPendentes) return;
            var pendentes = alvosPendentes();
            var mostrar = pendentes.length > 0 && !alvoNoModal;
            // `hidden` e `flex` juntos: as duas são utilitárias de display e a que vence depende da
            // ordem no CSS buildado, não da que foi adicionada por último.
            barraPendentes.classList.toggle('hidden', !mostrar);
            barraPendentes.classList.toggle('flex', mostrar);
            if (!mostrar) return;

            textoPendentes.textContent = pendentes.length === 1
                ? '1 alvo ainda não tem os dados que as consultas marcadas exigem.'
                : pendentes.length + ' alvos ainda não têm os dados que as consultas marcadas exigem.';
        }

        var selecionarAlvoDaEdicao = document.getElementById('alvo-dados-selecionar');
        if (selecionarAlvoDaEdicao) selecionarAlvoDaEdicao.addEventListener('change', function () {
            if (alvos[this.value]) abrirDadosAlvo(this.value);
        });
        if (mAlvoDadosProximo) {
            mAlvoDadosProximo.addEventListener('click', function () {
                if (fluxoPorAlvo && (pendenciasDoAlvo(alvoNoModal).length || !sensivelOk())) return;
                var proximo = proximoAlvoPendente();
                if (!proximo) {
                    // Lido antes de fechar: `fecharDadosAlvo` apaga o pedido (Voltar e Esc também
                    // passam por lá). A versão da tela vai junto, ver `executarAposDados`.
                    var consultar = fluxoPorAlvo && consultarAoConcluir && !quantidadeDadosPendentes();
                    fecharDadosAlvo();
                    if (consultar) {
                        executarAposDados = seqCalcularCusto;
                        atualizarAcaoPiloto();
                    }
                    return;
                }
                // Avançar deixando este alvo incompleto também é pular: sem marcar, a fila central
                // voltaria a ele assim que o próximo fechasse, e o usuário andaria em círculo.
                if (alvoNoModal && pendenciasDoAlvo(alvoNoModal).length > 0) janelaPulada[alvoNoModal] = true;
                abrirDadosAlvo(proximo);
            });
        }
        if (mAlvoDadosPular) mAlvoDadosPular.addEventListener('click', fecharDadosAlvo);
        if (mAlvoDadosFechar) mAlvoDadosFechar.addEventListener('click', fecharDadosAlvo);
        // Clique no FUNDO fecha (= pulou). O esqueleto `<x-modal-painel>` nasce com `:fundo=false`
        // porque o `modalPainel(id,false)` dele não devolveria o card à lista — quem fecha tem de ser
        // o `fecharDadosAlvo`, que marca o pulo e chama `renderSelecionados`.
        if (mAlvoDados) {
            mAlvoDados.addEventListener('click', function (e) {
                if (e.target === mAlvoDados) fecharDadosAlvo();
            });
        }
        if (btnPendentes) {
            btnPendentes.addEventListener('click', function () {
                var pendentes = alvosPendentes();
                if (pendentes.length) abrirDadosAlvo(pendentes[0]);
            });
        }
        // Esc desfaz UMA camada por vez, de cima para baixo. Sem esta ordem, a tecla ou não faz
        // nada (a correção de CPF nunca teve Esc próprio: cedê-la a ele deixava a pilha inteira
        // presa) ou faz demais — o painel de municípios tem o Esc dele, que só fecha a lista, e o
        // mesmo evento sobe até aqui e levaria a janela junto, cancelando a escolha do cartório.
        // 🔴 Fase de CAPTURA (o `true` no fim). Em bubbling este handler chega tarde demais para
        // ver a camada que deve ceder: o Esc no campo de município roda o handler do próprio input
        // primeiro, que esconde o painel, e a checagem aqui embaixo já o encontrava fechado —
        // resultado medido, a tecla fechava a lista E a janela junto, cancelando a escolha do
        // cartório no meio. Na captura o estado ainda é o de antes de qualquer um agir.
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape' || !alvoNoModal) return;

            if (mCorrigirCpf && !mCorrigirCpf.classList.contains('hidden')) {
                fecharCorrecaoCpfModal();
                return;
            }
            // Painel do ONR aberto: a tecla é dele (fecha só a lista) e a janela fica.
            if (mAlvoDadosCorpo && mAlvoDadosCorpo.querySelector('.municipio-painel:not(.hidden)')) return;

            fecharDadosAlvo();
        }, true);

        // A lista completa já nasce aberta. Além de remover um clique sem decisão, isso deixa o
        // card LGPD imediatamente acima das pessoas às quais a declaração se aplica.
        var modoTodos = true;
        var verTodosBtn = document.getElementById('fontes-ver-todos');
        var filtros = document.getElementById('fontes-filtros');
        var filtroUf = document.getElementById('filtro-uf');
        var filtroSituacao = document.getElementById('filtro-situacao');
        var filtroRelacao = document.getElementById('filtro-relacao');
        var filtroTipoPessoa = document.getElementById('filtro-tipo-pessoa');

        // ---- Badges/indicadores da linha rica (mesma semântica/hex do layout antigo de consultas) ----
        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

        // Termo digitado no momento da renderização — usado só para o realce visual.
        var termoRealce = '';

        // Minúsculas SEM acento preservando o comprimento (1 char vira 1 char): o realce marca
        // posições da string original, então normalizar encurtando desalinharia as marcas.
        function dobrarTexto(s) {
            return String(s == null ? '' : s).toLowerCase()
                .replace(/[áàâãäå]/g, 'a').replace(/[éèêë]/g, 'e').replace(/[íìîï]/g, 'i')
                .replace(/[óòôõö]/g, 'o').replace(/[úùûü]/g, 'u').replace(/[ç]/g, 'c')
                .replace(/[ñ]/g, 'n');
        }

        // Marca no nome o pedaço que o usuário digitou. Numa lista de 50 razões sociais quase
        // iguais ("… COMERCIO DE PECAS LTDA"), é o realce que diz POR QUE aquela linha está ali.
        function realcar(texto, termo) {
            var original = String(texto == null ? '' : texto);
            var termos = String(termo || '').trim().split(/[\s,;]+/).filter(function (t) { return t.length >= 2; });
            if (!termos.length || !original) return esc(original);

            var base = dobrarTexto(original);
            var faixas = [];
            termos.forEach(function (t) {
                var alvo = dobrarTexto(t);
                var de = base.indexOf(alvo);
                while (de !== -1) {
                    faixas.push([de, de + alvo.length]);
                    de = base.indexOf(alvo, de + alvo.length);
                }
            });
            if (!faixas.length) return esc(original);

            faixas.sort(function (a, b) { return a[0] - b[0]; });
            var unidas = [faixas[0]];
            faixas.slice(1).forEach(function (f) {
                var ultima = unidas[unidas.length - 1];
                if (f[0] <= ultima[1]) ultima[1] = Math.max(ultima[1], f[1]);
                else unidas.push(f);
            });

            var html = '';
            var cursor = 0;
            unidas.forEach(function (f) {
                html += esc(original.slice(cursor, f[0]))
                    + '<mark style="background-color:#fef08a;color:inherit;padding:0 1px;border-radius:2px">'
                    + esc(original.slice(f[0], f[1])) + '</mark>';
                cursor = f[1];
            });
            return html + esc(original.slice(cursor));
        }
        function badgeHtml(label, hex, extra) {
            return '<span class="inline-flex shrink-0 items-center whitespace-nowrap px-2 py-0.5 rounded text-sm font-bold text-white" style="background-color:' + (hex || '#9ca3af') + '"' + (extra || '') + '>' + esc(label) + '</span>';
        }
        function relacaoHex(papel) { return papel === 'fornecedor' ? '#2563eb' : papel === 'cliente' ? '#0f766e' : papel === 'escrituracao' ? '#475569' : '#7c3aed'; }

        function linhaResultado(tipo, item) {
            var doc = item.documento_formatado || item.documento || '';
            var nome = item.razao_social || item.nome || doc;
            var label = nome + ' · ' + doc;
            var chave = tipo + ':' + item.id;
            var jaSel = !!alvos[chave];
            var documento = String(item.documento || '').replace(/\D/g, '');
            var ehCpf = item.is_cpf === true || item.tipo_documento === 'PF'
                || item.tipo_pessoa === 'PF' || documento.length === 11;
            var tipoPessoa = ehCpf ? 'PF' : 'PJ';
            var selecionavelBase = item.pode_consultar !== false && (documento.length === 11 || documento.length === 14);
            var selecionavel = selecionavelBase;

            // A linha diz três coisas em DUAS alturas: quem é (nome), o que grita (risco ou a
            // origem da diligência) e o resto numa única linha de apoio — documento · CPF/CNPJ ·
            // registro · vínculo · movimento fiscal. Antes cada fato tinha o seu próprio bloco
            // (pill soft do registro, badge sólido do documento, linha do vínculo com ícone,
            // linha da relação com outro badge): quatro alturas e cinco cores por pessoa. Numa
            // lista de 100 alvos com razões sociais parecidas, era o excesso que impedia de achar
            // quem se procura.
            var risco = '';
            var nivel = item.alerta_nivel || '';
            if ((nivel === 'critico' || nivel === 'alto' || nivel === 'medio') && item.alerta_label) {
                risco = badgeHtml(item.alerta_label, item.alerta_hex || '#dc2626');
            }

            // 🔴 Alvo DESCOBERTO numa diligência não é uma linha comum da base. As outras chegam
            // sozinhas (nota fiscal importada, SPED); esta o usuário foi atrás, no canvas de
            // investigação. Cinza-apagado no meio de 100 fornecedores é o oposto do que ela é —
            // por isso um selo em navy da marca (a mesma cor de ação da plataforma), na linha do
            // NOME, ao lado do risco. `investigacao.nome` diz de QUAL diligência ela saiu.
            var investigacao = item.investigacao || null;
            var seloInvestigacao = '';
            if (investigacao) {
                var deQual = investigacao.nome ? ' · ' + investigacao.nome : '';
                seloInvestigacao = '<span class="inline-flex flex-shrink-0 items-center gap-1 whitespace-nowrap rounded px-1.5 py-0.5 text-sm font-bold text-white"'
                    + ' style="background-color:#1e4679" title="' + esc('Descoberto na investigação' + deQual) + '">'
                    + '<svg class="h-3 w-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>'
                    + 'Investigação</span>';
            }

            // O que esta linha É na conta do usuário. A empresa própria É o usuário (mesmo
            // `user_id`, cadastro separado só para carregar CNPJ/IE): chamá-la de "Cliente" fazia
            // o dono da conta procurar quem seria esse cliente.
            var registroLabel = tipo === 'cliente'
                ? (item.is_empresa_propria ? 'Sua empresa' : 'Cliente')
                : 'Participante';

            var meta = [];
            meta.push('<span class="font-mono text-gray-600">' + esc(doc) + '</span>');
            meta.push(esc(ehCpf ? 'CPF' : 'CNPJ'));
            meta.push(esc(registroLabel));

            // A diligência quase sempre É sobre o cliente ao qual o alvo ficou vinculado (a raiz
            // investigada vira o cliente), e nesse caso "Descoberto em X · Vinculado a X" repete o
            // mesmo nome duas vezes na mesma linha. Quando coincidem, uma frase só resolve as
            // duas perguntas: de onde saiu e de quem é.
            var nomeInvestigacao = investigacao && investigacao.nome ? investigacao.nome : '';
            var nomeVinculo = (item.cliente && (item.cliente.label || item.cliente.razao_social)) || '';
            var investigacaoEhOVinculo = !!nomeInvestigacao && !!nomeVinculo
                && nomeInvestigacao.trim().toUpperCase() === nomeVinculo.trim().toUpperCase();

            if (nomeInvestigacao) {
                // A raiz da diligência guardada como alvo é ela PRÓPRIA a investigação: dizer
                // "Descoberto investigando João" na linha do João é repetir o nome que está dois
                // centímetros acima, e ainda sugere que ele saiu da rede de outra pessoa.
                var ehARaiz = nomeInvestigacao.trim().toUpperCase() === String(nome).trim().toUpperCase();
                meta.push(ehARaiz
                    ? '<span style="color:#1e4679">Alvo desta investigação</span>'
                    : ('<span style="color:#1e4679">Descoberto investigando <span class="font-semibold">'
                        + esc(nomeInvestigacao) + '</span></span>'));
            }

            // A QUEM este alvo pertence. Participante existe sempre no contexto de um cliente
            // (`participantes.cliente_id` é NOT NULL) e a lista não mostrava esse vínculo em lugar
            // nenhum: quem tem a carteira toda pendurada na própria empresa via só contrapartes
            // soltas, sem o cliente associado. No alvo de investigação o vínculo é a resposta de
            // "descoberto investigando QUEM", então ele nunca é omitido aqui.
            var vincLabel = '';
            if (tipo === 'participante' && item.cliente) {
                vincLabel = item.cliente.label || item.cliente.razao_social || '';
                // Uma empresa, uma vez: quando o resumo fiscal já nomeia a MESMA empresa, repetir
                // o vínculo é a mesma informação duas vezes na mesma linha. Não vale para o alvo
                // de investigação, que não tem movimento fiscal para nomear coisa alguma.
                var jaNoResumo = !investigacao && !!(item.fiscal_resumo && item.fiscal_resumo.empresa_label
                    && item.fiscal_resumo.empresa_label.trim().toUpperCase() === vincLabel.trim().toUpperCase());
                if (vincLabel && !jaNoResumo && !investigacaoEhOVinculo) {
                    var ehPropria = item.cliente.is_empresa_propria === true;
                    var rotuloVinculo = investigacao
                        ? 'Vinculado a'
                        : (ehPropria ? 'Sua empresa:' : 'Cliente:');
                    meta.push(esc(rotuloVinculo) + ' <span class="font-medium text-gray-700">' + esc(vincLabel) + '</span>');
                }
            }

            if (item.fiscal_resumo) {
                var fr = item.fiscal_resumo;
                // O papel fiscal é o único pedaço colorido da linha de apoio: é ele que distingue
                // fornecedor de cliente na relação com a empresa do usuário.
                meta.push('<span class="font-semibold" style="color:' + relacaoHex(fr.papel) + '">' + esc(fr.papel_label) + '</span>'
                    + ' ' + esc(fr.empresa_label)
                    + (fr.total_formatado ? ' <span class="font-semibold text-gray-700">' + esc(fr.total_formatado) + '</span>' : ''));
            } else if (!investigacao) {
                // Sem nota vinculada no acervo do usuário. Texto, não pill: é ausência de fato,
                // não um estado que mereça moldura. Alvo de investigação não passa por aqui —
                // "sem movimentação fiscal" seria dizer que falta algo que nunca foi esperado dele.
                meta.push('<span class="text-gray-500">Sem movimentação fiscal</span>');
            }

            var metaHtml = meta.join(' <span style="color:#d1d5db">·</span> ');

            var row = document.createElement('div');
            // `alvo-linha` carrega a faixa de seleção (borda esquerda navy) e o hover — ver o
            // <style> de fontes.blade.php. `data-sel` é o que a CSS lê.
            row.className = 'alvo-linha px-3 py-2';
            row.dataset.sel = jaSel ? '1' : '0';
            if (investigacao) row.dataset.investigacao = '1';
            // F4: participante pode ser promovido a Cliente (a invariante consolida/carimba no back).
            // Ícone + rótulo: em 390px o rótulo some (regra de celular) e sobra o ícone, que é o
            // que devolve largura para o NOME — com os dois botões escritos por extenso, as ações
            // desciam para uma terceira linha em cada uma das cem linhas da lista.
            var tornarClienteBtn = tipo === 'participante'
                ? '<button type="button" class="alvo-tornar-cliente flex-shrink-0 inline-flex items-center gap-1 px-1.5 py-1 text-sm font-medium text-indigo-600 hover:text-indigo-800" title="Cadastrar como cliente" aria-label="Cadastrar como cliente">'
                    + '<svg class="h-4 w-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM4 21v-1a6 6 0 0112 0v1M19 8v6M22 11h-6"/></svg>'
                    + '<span class="alvo-tc-label">Tornar cliente</span>'
                + '</button>'
                : '';
            row.innerHTML =
                '<div class="flex items-start gap-3">'
                    + '<input type="checkbox" class="alvo-check mt-0.5 h-5 w-5 flex-shrink-0 rounded border-gray-300 text-gray-800 focus:ring-gray-500"' + (jaSel ? ' checked' : '') + '>'
                    + '<button type="button" class="alvo-sel flex-1 min-w-0 text-left">'
                        + '<div class="flex items-center gap-1.5 min-w-0">'
                            + '<span class="text-sm font-semibold text-gray-900 truncate">' + realcar(nome, termoRealce) + '</span>'
                            + risco
                            + seloInvestigacao
                            // Motivo do bloqueio na linha do NOME (aparece só na linha travada):
                            // na linha de apoio ele é o último item e o `truncate` o cortava no
                            // meio, justo o pedaço que explica por que não dá para clicar.
                            + '<span class="alvo-bloqueio hidden flex-shrink-0 rounded px-1 text-sm font-medium" style="background-color:#fffbeb;color:#b45309"></span>'
                        + '</div>'
                        + '<div class="alvo-meta mt-0.5 truncate text-sm text-gray-500">' + metaHtml + '</div>'
                    + '</button>'
                    + tornarClienteBtn
                    + '<button type="button" class="alvo-exp flex-shrink-0 inline-flex items-center gap-1 px-1.5 py-1 text-sm font-medium text-gray-500 hover:text-gray-900" title="Detalhes"><span class="alvo-exp-label hidden sm:inline">Ver detalhes</span><svg class="alvo-chev h-4 w-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg></button>'
                + '</div>'
                + '<div class="alvo-detalhe hidden mt-2 pl-8"></div>';

            var selBtn = row.querySelector('.alvo-sel');
            var check = row.querySelector('.alvo-check');
            var bloqueioEl = row.querySelector('.alvo-bloqueio');

            // Reaplica o gate a cada mudança na seleção de consultas. `selecionavel` é lido pelo
            // toggleAlvo — o guard server-side em `executar` continua sendo a defesa real.
            function aplicarEstado() {
                check.checked = !!alvos[chave];
                row.dataset.sel = check.checked ? '1' : '0';
                // Cobertura PARCIAL é aviso, não trava: a consulta que não atende este documento
                // só não roda nem cobra nele, e barrar por isso seria falso impedimento.
                //
                // Cobertura ZERO é outra coisa. Nenhuma das consultas marcadas roda neste tipo de
                // documento, então escolher este alvo monta um lote que não executa nada: a tela
                // aceitava o clique, contava o alvo na barra e só na revisão o número não fechava.
                // Aqui o alvo sai de alcance — apagado, sem clique e com o motivo escrito.
                var aviso = selecionavelBase ? avisoTipoAlvo(tipoPessoa) : null;
                var doc = ehCpf ? 'CPF' : 'CNPJ';
                var semNenhuma = selecionavelBase
                    && fontesMarcadas().length > 0
                    && !algumaFonteMarcadaAceita(tipoPessoa);
                selecionavel = selecionavelBase && !semNenhuma;
                check.disabled = !selecionavel;
                check.className = 'alvo-check mt-0.5 h-5 w-5 flex-shrink-0 rounded border-gray-300 text-gray-800 focus:ring-gray-500 '
                    + (selecionavel ? 'cursor-pointer' : 'cursor-not-allowed opacity-50');
                selBtn.className = 'alvo-sel flex-1 min-w-0 text-left' + (selecionavel ? '' : ' cursor-not-allowed opacity-70');
                selBtn.title = semNenhuma
                    ? ('Nenhuma das consultas escolhidas roda em ' + doc + '.')
                    : (aviso || '');
                row.dataset.inapto = semNenhuma ? '1' : '0';
                if (bloqueioEl) {
                    bloqueioEl.textContent = semNenhuma ? ('nenhuma consulta roda em ' + doc) : '';
                    bloqueioEl.classList.toggle('hidden', !semNenhuma);
                }
            }
            aplicarEstado();
            linhasAtualizaveis.push(aplicarEstado);

            function toggleAlvo() {
                if (!selecionavel) return;
                // Antes de mexer: é este estado que a saída "Desfazer este alvo" do modal restaura.
                guardarAlvosAntesDaMudanca();
                if (alvos[chave]) {
                    delete alvos[chave];
                } else {
                    alvos[chave] = {
                        tipo: tipo,
                        id: item.id,
                        label: label,
                        documento: documento,
                        tipoPessoa: ehCpf ? 'PF' : 'PJ',
                        nome: nome,
                        // Escopo territorial do CADASTRO. Alimenta duas coisas: o aviso de "alvo
                        // de outra UF" e o pré-preenchimento de "onde consultar" no card do alvo.
                        // Não decide sozinho a execução — quem manda é a escolha do usuário
                        // (`dadosPf.uf`), e o cadastro é só o default dela.
                        uf: String(item.uf || '').toUpperCase(),
                        municipio: String(item.municipio || ''),
                        dadosPf: ehCpf ? { nome: nome } : {}
                    };
                    expandirUltimoAlvo(chave);
                }
                var on = !!alvos[chave];
                check.checked = on;
                row.dataset.sel = on ? '1' : '0';
                sincronizar();
                // A janela quem abre é `talvezAbrirFilaPendentes` no fim do `sincronizar`. Aqui só
                // o seed, que precisa terminar antes: o perfil durável costuma trazer nascimento e
                // filiação, e sem esperar a janela pediria o que o servidor ia preencher sozinho.
                if (on && ehCpf) seedPerfilPf(chave, documento);
                // Mantém a busca e a lista abertas após selecionar — dá pra escolher/re-selecionar
                // sem redigitar o documento (antes o estado resetava ao fechar o formulário).
            }
            // Clique no nome/corpo alterna a seleção; a própria checkbox também.
            selBtn.addEventListener('click', toggleAlvo);
            check.addEventListener('click', function (e) { e.stopPropagation(); toggleAlvo(); });

            // F4: "Tornar cliente" abre o modal em modo promover (só p/ participante).
            var tcBtn = row.querySelector('.alvo-tornar-cliente');
            if (tcBtn) tcBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                abrirAssocModal(documento, ehCpf ? 'PF' : 'PJ', true);
            });

            var expBtn = row.querySelector('.alvo-exp');
            var expLabel = row.querySelector('.alvo-exp-label');
            var detalhe = row.querySelector('.alvo-detalhe');
            var chev = row.querySelector('.alvo-chev');
            var detalheCarregado = false;
            expBtn.addEventListener('click', function () {
                var aberto = !detalhe.classList.contains('hidden');
                if (aberto) {
                    detalhe.classList.add('hidden'); chev.style.transform = '';
                    if (expLabel) expLabel.textContent = 'Ver detalhes';
                    return;
                }
                detalhe.classList.remove('hidden'); chev.style.transform = 'rotate(90deg)';
                if (expLabel) expLabel.textContent = 'Ocultar';
                if (detalheCarregado) return;

                // Carrega o partial completo de certidões (mesmo mosaico da ficha) via AJAX.
                detalhe.innerHTML = '<p class="mt-2 text-sm text-gray-500">Carregando certidões…</p>';
                fetch('/app/consulta/alvo/' + tipo + '/' + item.id + '/certidoes', {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (r) { return r.json(); }).then(function (data) {
                    detalheCarregado = true;
                    if (data && data.success && data.tem_consulta && data.html) {
                        detalhe.innerHTML = '<div class="mt-2 rounded border border-gray-200 overflow-hidden">' + data.html + '</div>';
                    } else {
                        detalhe.innerHTML = '<p class="mt-2 text-sm text-gray-500 rounded border border-dashed border-gray-200 px-3 py-3 text-center">Sem consulta anterior: nenhuma certidão emitida ainda para este documento.</p>';
                    }
                }).catch(function () {
                    detalhe.innerHTML = '<p class="mt-2 text-sm text-red-500">Falha ao carregar certidões.</p>';
                });
            });

            return row;
        }

        // Carrega alvos aplicando busca + filtros (UF/situação/relação). termo curto+sem filtros
        // e fora do modo "todos" → esconde. per_page maior no modo todos.
        //
        // `opcoes.append` = clique em "Carregar mais": mantém o que já está na tela e busca a
        // página seguinte. Sem isso a lista terminava num corte mudo — o usuário via 100 linhas
        // sem nenhum sinal de que existiam mais, e concluía que a busca não achava.
        var paginaAlvos = 1;
        // Clientes não paginam (vêm todos na 1ª chamada); guardar o tamanho mantém a contagem
        // do rodapé honesta quando o "Carregar mais" traz só mais participantes.
        var clientesNaLista = 0;

        function normalizarBuscaAlvo(valor) {
            var texto = String(valor || '').toLocaleLowerCase('pt-BR');

            return typeof texto.normalize === 'function'
                ? texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                : texto;
        }

        // Participantes e clientes chegam de endpoints diferentes. Esta nota permite intercalar
        // as duas bases pela qualidade do casamento, em vez de sempre jogar todo cliente depois
        // de todo participante. Menor = mais relevante.
        function relevanciaAlvo(item, termo) {
            var buscaNormalizada = normalizarBuscaAlvo(termo).trim();
            if (!buscaNormalizada) return 4;

            var documentoBusca = String(termo || '').replace(/\D/g, '');
            var documentoItem = String(item.documento || '').replace(/\D/g, '');
            if (documentoBusca.length >= 3 && documentoItem === documentoBusca) return 0;

            var campos = [item.razao_social, item.nome, item.nome_fantasia, item.municipio]
                .map(normalizarBuscaAlvo)
                .filter(Boolean);

            if (campos.some(function (campo) { return campo === buscaNormalizada; })) return 0;
            if (campos.some(function (campo) { return campo.indexOf(buscaNormalizada) === 0; })) return 1;
            if (campos.some(function (campo) { return campo.indexOf(buscaNormalizada) !== -1; })) return 2;

            return 3;
        }

        function carregarAlvos(termo, opcoes) {
            var append = !!(opcoes && opcoes.append);
            var uf = filtroUf ? filtroUf.value : '';
            var situacao = filtroSituacao ? filtroSituacao.value : '';
            var relacao = filtroRelacao ? filtroRelacao.value : '';
            var tipoPessoa = filtroTipoPessoa ? filtroTipoPessoa.value : '';
            var temFiltro = uf || situacao || relacao || tipoPessoa;

            if (!modoTodos && !temFiltro && (!termo || termo.length < 2)) {
                resultados.classList.add('hidden');
                return;
            }

            if (!append) paginaAlvos = 1;

            var headers = { 'X-Requested-With': 'XMLHttpRequest' };
            var perPage = modoTodos ? 100 : 25;
            var qs = 'permitir_cpf=1&per_page=' + perPage + '&page=' + paginaAlvos;
            if (tipoPessoa) qs += '&tipo_documento=' + encodeURIComponent(tipoPessoa);
            if (termo) qs += '&busca=' + encodeURIComponent(termo);
            if (uf) qs += '&uf=' + encodeURIComponent(uf);
            if (situacao) qs += '&situacao_cadastral=' + encodeURIComponent(situacao);
            if (relacao) qs += '&relacao=' + encodeURIComponent(relacao);

            // Clientes (CNPJ próprio) só entram quando não há filtro de relação (relação é conceito
            // de participante). Busca textual repassa. Na 2ª página em diante não repete: a lista
            // de clientes vem inteira de uma vez e duplicaria as linhas já renderizadas.
            var pedidos = [
                fetch('/app/consulta/nova/participantes?' + qs, { headers: headers })
                    .then(function (r) { return r.json(); }).catch(function () { return { data: [] }; })
            ];
            if (!relacao && !append) {
                var cqs = termo ? 'busca=' + encodeURIComponent(termo) : '';
                if (tipoPessoa) cqs += (cqs ? '&' : '') + 'tipo_pessoa=' + encodeURIComponent(tipoPessoa);
                pedidos.push(fetch('/app/consulta/nova/clientes?' + cqs, { headers: headers })
                    .then(function (r) { return r.json(); }).catch(function () { return { data: [] }; }));
            } else {
                pedidos.push(Promise.resolve({ data: [] }));
            }

            if (append) {
                var rodapeAntigo = resultados.querySelector('.alvos-rodape');
                if (rodapeAntigo) rodapeAntigo.innerHTML = '<p class="px-3 py-2 text-sm text-gray-500">Carregando…</p>';
            } else {
                resultados.innerHTML = '<p class="px-3 py-2 text-sm text-gray-500">Carregando…</p>';
            }
            resultados.classList.remove('hidden');

            Promise.all(pedidos).then(function (res) {
                var participantes = (res[0].data || []).filter(function (p) { return p.pode_consultar !== false; });
                var clientes = (res[1].data || res[1].clientes || []).filter(function (c) {
                    var tamanho = String(c.documento || '').replace(/\D/g, '').length;
                    return tamanho === 11 || tamanho === 14;
                });
                var paginacao = res[0].pagination || {};
                var participantesAproximados = !!(res[0].busca && res[0].busca.aproximada);
                var clientesAproximados = !!(res[1].busca && res[1].busca.aproximada);

                // A aproximação é fallback da lista inteira, não de cada tabela isolada.
                // Ex.: HIDRATOP existe exatamente em clientes, enquanto participantes devolve
                // HIDRARA/HIDRAMAT por semelhança. Havendo casamento real em qualquer base, as
                // sugestões da outra não entram na lista.
                var temCasamentoReal = !!termo && (
                    (participantes.length > 0 && !participantesAproximados)
                    || (clientes.length > 0 && !clientesAproximados)
                );
                if (temCasamentoReal && participantesAproximados) participantes = [];
                if (temCasamentoReal && clientesAproximados) clientes = [];

                var aproximada = !!termo && !temCasamentoReal
                    && (participantesAproximados || clientesAproximados);

                // Realce das linhas: o termo desta resposta, não o que o usuário já digitou depois.
                termoRealce = termo || '';

                if (append) {
                    var rodape = resultados.querySelector('.alvos-rodape');
                    if (rodape) rodape.remove();
                } else {
                    // Lista recriada: os re-avaliadores das linhas antigas apontam para nós fora do DOM.
                    linhasAtualizaveis = [];
                    resultados.innerHTML = '';

                    // "Achei parecidos, não o que você escreveu" precisa estar dito na tela: sem
                    // isso o usuário seleciona o homônimo achando que é quem ele digitou.
                    //
                    // 🔴 Só quando SOBROU alguém para mostrar. Com o filtro de tipo ligado, a
                    // busca aproximada volta com candidatos e o filtro os corta todos: a tela
                    // ficava com "estes são os nomes mais parecidos" em cima de uma lista vazia —
                    // e a mensagem de "nenhum encontrado" nem aparecia, porque o próprio aviso já
                    // contava como conteúdo da lista.
                    if (aproximada && termo && (participantes.length || clientes.length)) {
                        // Mesma gramática visual da faixa de tipos: filete âmbar, ícone, o fato em
                        // tinta forte e o resto em tinta fraca. A frase inteira em laranja sobre
                        // creme lia como erro da busca — e não é: é o resultado, com uma ressalva.
                        var avisoAprox = document.createElement('div');
                        avisoAprox.className = 'flex items-start gap-2 border-b border-gray-200 bg-gray-50 px-3 py-2';
                        avisoAprox.setAttribute('style', 'box-shadow: inset 3px 0 0 #f59e0b');
                        avisoAprox.innerHTML =
                            '<svg class="mt-px h-3.5 w-3.5 flex-shrink-0" style="color:#b45309" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">'
                                + '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.5M12 16h.01M12 3a9 9 0 100 18 9 9 0 000-18z"/></svg>'
                            + '<p class="min-w-0 text-sm leading-snug">'
                                + '<span class="font-semibold text-gray-800">Nenhum resultado exato para “' + esc(termo) + '”.</span> '
                                + '<span class="text-gray-500">Estes são os nomes mais parecidos: confira o documento antes de selecionar.</span>'
                            + '</p>';
                        resultados.appendChild(avisoAprox);
                    }
                }

                var alvosOrdenados = participantes.map(function (p, indice) {
                    return { tipo: 'participante', item: p, ordem: indice };
                }).concat(clientes.map(function (c, indice) {
                    return { tipo: 'cliente', item: c, ordem: participantes.length + indice };
                }));

                if (termo && !append) {
                    alvosOrdenados.sort(function (a, b) {
                        return relevanciaAlvo(a.item, termo) - relevanciaAlvo(b.item, termo)
                            || a.ordem - b.ordem;
                    });
                }

                alvosOrdenados.forEach(function (alvo) {
                    resultados.appendChild(linhaResultado(alvo.tipo, alvo.item));
                });

                // Alvo digitado na hora: o termo é um CPF/CNPJ (11/14 dígitos) que não está na
                // base do usuário → oferece "consultar novo documento" (F2 criar-alvo-avulso).
                var termoDoc = String(termo || '').replace(/\D/g, '');
                if (!append && (termoDoc.length === 11 || termoDoc.length === 14)) {
                    var jaListado = participantes.concat(clientes).some(function (x) {
                        return String(x.documento || '').replace(/\D/g, '') === termoDoc;
                    });
                    if (!jaListado) resultados.appendChild(linhaAdicionarNovo(termoDoc));
                }

                // Vazio é medido pelas LINHAS, não pelos filhos do container: faixas de aviso
                // também são filhos, e uma delas bastava para a lista se dar por preenchida.
                if (!resultados.querySelectorAll('.alvo-check, .alvo-linha').length) {
                    var vazio = document.createElement('div');
                    vazio.className = 'px-3 py-6 text-center';
                    var filtroLigado = filtroTipoPessoa && filtroTipoPessoa.value;
                    // Quando o filtro de tipo é quem esvaziou a lista, dizer isso é o que evita a
                    // conclusão errada ("não tenho esse cliente na base") — ele está lá, é de
                    // outro tipo de documento.
                    vazio.innerHTML = '<p class="text-sm text-gray-500">'
                        + (termo ? 'Nenhum ' + (filtroLigado === 'PF' ? 'CPF' : (filtroLigado === 'PJ' ? 'CNPJ' : 'CPF/CNPJ'))
                            + ' encontrado para “' + esc(termo) + '”.'
                            : 'Nenhum CPF/CNPJ encontrado com esses filtros.')
                        + '</p>'
                        + (filtroLigado
                            ? '<p class="mt-1 text-sm text-gray-500">A lista está filtrada por '
                                + (filtroLigado === 'PF' ? 'CPF' : 'CNPJ')
                                + ' porque as consultas escolhidas só rodam nesse tipo de documento.</p>'
                            : '');
                    resultados.appendChild(vazio);
                }

                if (!append) clientesNaLista = clientes.length;
                montarRodapeAlvos(termo, paginacao);
                resultados.classList.remove('hidden');

                // Entrada na etapa 2: agora que a lista tem altura, a rolagem pedida lá alcança.
                if (rolarAoCarregarAlvos) {
                    rolarAoCarregarAlvos = false;
                    rolarPara(document.getElementById('faixa-escolhidas'));
                }
            });
        }

        // Rodapé da lista: quantos apareceram de quantos existem, e o botão que traz o resto.
        // A contagem é o que responde "o filtro não acha?" — ou existem 3, ou existem 300 e o
        // usuário está olhando os 100 primeiros.
        function montarRodapeAlvos(termo, paginacao) {
            var total = Number(paginacao.total || 0) + clientesNaLista;
            var perPage = Number(paginacao.per_page || 0);
            var pagina = Number(paginacao.current_page || 1);
            var ultima = Number(paginacao.last_page || 1);
            var naTela = resultados.querySelectorAll('.alvo-check').length;

            if (!naTela) return;

            var rodape = document.createElement('div');
            rodape.className = 'alvos-rodape flex items-center justify-between gap-2 bg-gray-50 px-3 py-2';

            var texto = document.createElement('span');
            texto.className = 'text-sm text-gray-500';
            texto.textContent = total > naTela
                ? ('Mostrando ' + naTela + ' de ' + total + (termo ? ' encontrados' : ''))
                : (naTela + (naTela === 1 ? ' resultado' : ' resultados'));
            rodape.appendChild(texto);

            if (pagina < ultima) {
                var mais = document.createElement('button');
                mais.type = 'button';
                mais.className = 'rounded border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50';
                mais.textContent = 'Carregar mais ' + Math.min(perPage, total - naTela);
                mais.addEventListener('click', function () {
                    paginaAlvos = pagina + 1;
                    carregarAlvos(termo, { append: true });
                });
                rodape.appendChild(mais);
            }

            resultados.appendChild(rodape);
        }

        var buscar = debounce(carregarAlvos, 300);
        busca.addEventListener('input', function () { buscar(busca.value.trim()); });

        // A lista nasce aberta; o controle agora alterna entre ocultar e mostrar novamente.
        if (verTodosBtn) verTodosBtn.addEventListener('click', function () {
            modoTodos = !modoTodos;
            var chev = verTodosBtn.querySelector('.chev-todos');
            var label = verTodosBtn.querySelector('.ver-todos-label');
            verTodosBtn.setAttribute('aria-expanded', modoTodos ? 'true' : 'false');
            verTodosBtn.setAttribute('aria-label', modoTodos ? 'Ocultar lista de alvos' : 'Ver todos os alvos');
            verTodosBtn.title = modoTodos ? 'Ocultar lista de alvos' : 'Ver todos os alvos';
            if (modoTodos) {
                if (filtros) filtros.classList.remove('hidden');
                if (chev) chev.style.transform = 'rotate(180deg)';
                if (label) label.textContent = 'Ocultar lista';
                carregarAlvos(busca.value.trim());
            } else {
                if (filtros) filtros.classList.add('hidden');
                if (chev) chev.style.transform = '';
                if (label) label.textContent = 'Ver todos';
                resultados.classList.add('hidden');
            }
        });

        [filtroUf, filtroSituacao, filtroRelacao, filtroTipoPessoa].forEach(function (sel) {
            if (sel) sel.addEventListener('change', function () { carregarAlvos(busca.value.trim()); });
        });

        // ===== Entrada em massa: cola lista de CPF/CNPJ, casa SÓ contra a base (sem criar) =====
        var colarBtn = document.getElementById('fontes-colar-lista');
        var lotePanel = document.getElementById('fontes-lote-panel');
        var loteInput = document.getElementById('fontes-lote-input');
        var loteAdd = document.getElementById('fontes-lote-add');
        var loteResultado = document.getElementById('fontes-lote-resultado');

        // Todos os nós do lote precisam existir juntos (mesmo bloco do blade). Guardar em conjunto
        // evita TypeError se um refactor da view remover só um deles e deixar o botão.
        var loteCompleto = colarBtn && lotePanel && loteInput && loteAdd && loteResultado;

        if (loteCompleto) {
            colarBtn.addEventListener('click', function () {
                lotePanel.classList.toggle('hidden');
                if (!lotePanel.classList.contains('hidden')) loteInput.focus();
            });
        }

        // Registra um alvo casado SEM disparar sincronizar/carregarAlvos (o loop faz 1 vez no fim).
        function registrarAlvoLote(data) {
            var chave = data.tipo + ':' + data.id;
            if (alvos[chave]) return false; // já selecionado
            var docFmt = formatarDoc(data.documento);
            var nome = data.nome || docFmt;
            var dadosPf = {};
            if (data.tipo_pessoa === 'PF') {
                // A identidade RFB (data.dados_pf) entra PRIMEIRO — o nome civil oficial dela é o que
                // o antecedentes exige EXATO. Só depois o nome de cadastro preenche o que faltar.
                Object.keys(data.dados_pf || {}).forEach(function (campo) {
                    dadosPf[campo] = data.dados_pf[campo];
                });
                if (String(dadosPf.nome || '').trim() === '') dadosPf.nome = data.nome || '';
            }
            alvos[chave] = {
                tipo: data.tipo, id: data.id,
                label: nome + ' · ' + docFmt,
                documento: String(data.documento || '').replace(/\D/g, ''),
                tipoPessoa: data.tipo_pessoa,
                nome: data.nome || '',
                uf: String(data.uf || '').toUpperCase(),
                municipio: String(data.municipio || ''),
                dadosPf: dadosPf
            };
            return true;
        }

        function renderResultadoLote(res, adicionados) {
            loteResultado.innerHTML = '';
            loteResultado.classList.remove('hidden');
            function linha(txt, corBg, corFg) {
                var p = document.createElement('p');
                p.className = 'rounded px-2 py-1.5 leading-snug';
                p.style.backgroundColor = corBg; p.style.color = corFg;
                p.innerHTML = txt;
                loteResultado.appendChild(p);
            }
            var r = res.resumo || {};
            if (adicionados > 0) linha('<strong>' + adicionados + '</strong> adicionado(s) à seleção.', '#ecfdf5', '#047857');
            var jaSelecionados = Math.max(0, Number(r.encontrados || 0) - adicionados);
            if (jaSelecionados > 0) linha('<strong>' + jaSelecionados + '</strong> já estava(m) na seleção.', '#f3f4f6', '#4b5563');
            if (r.nao_encontrados > 0) {
                var docs = (res.nao_encontrados || []).map(function (x) { return esc(formatarDoc(x.documento)); }).join(', ');
                linha('<strong>' + r.nao_encontrados + '</strong> não estão na sua base (cadastre-os um a um para consultar): <span class="font-mono">' + docs + '</span>', '#fffbeb', '#b45309');
            }
            if (r.invalidos > 0) {
                var inv = (res.invalidos || []).map(function (x) { return esc(formatarDoc(x.documento)) + ' <span class="opacity-70">(' + esc(x.motivo) + ')</span>'; }).join(', ');
                linha('<strong>' + r.invalidos + '</strong> inválido(s): <span class="font-mono">' + inv + '</span>', '#fef2f2', '#991b1b');
            }
        }

        if (loteCompleto) {
            loteAdd.addEventListener('click', function () {
                // Entrada em massa também é "última mudança de alvos" para o Desfazer do modal.
                guardarAlvosAntesDaMudanca();
                var texto = (loteInput.value || '').trim();
                if (!texto) { loteInput.focus(); return; }
                loteAdd.disabled = true;
                loteAdd.textContent = 'Processando…';
                fetch('/app/consulta/nova/alvo/resolver-lote', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ documentos: texto })
                }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                    .then(function (res) {
                        if (!res.ok || !res.data.success) { mostrarAviso((res.data && res.data.error) || 'Falha ao processar a lista.'); return; }
                        var ultimaChave = null;
                        var adicionados = (res.data.encontrados || []).reduce(function (total, alvo) {
                            if (!registrarAlvoLote(alvo)) return total;
                            ultimaChave = alvo.tipo + ':' + alvo.id;
                            return total + 1;
                        }, 0);
                        // Lote de 50: só o último abre — os outros ficam recolhidos (os incompletos
                        // são forçados abertos no render, que é justamente onde há trabalho a fazer).
                        if (ultimaChave) expandirUltimoAlvo(ultimaChave);
                        if (adicionados > 0) {
                            sincronizar();
                            carregarAlvos(busca.value.trim());
                        }
                        renderResultadoLote(res.data, adicionados);
                    }).catch(function () { mostrarAviso('Falha de rede ao processar a lista.'); })
                    .finally(function () { loteAdd.disabled = false; loteAdd.textContent = 'Adicionar em lote'; });
            });
        }

        // ===== Alvo digitado na hora (CPF/CNPJ fora do sistema): resolve/cria + associação =====
        function formatarDoc(d) {
            d = String(d || '').replace(/\D/g, '');
            if (d.length === 11) return d.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
            if (d.length === 14) return d.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
            return d;
        }

        // Linha "consultar novo documento" no fim da lista quando o termo é um CPF/CNPJ inédito.
        function linhaAdicionarNovo(doc) {
            var tipoPessoa = doc.length === 11 ? 'PF' : 'PJ';
            var row = document.createElement('button');
            row.type = 'button';
            row.innerHTML = '<span class="flex items-center gap-2.5">'
                + '<span class="flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full text-white text-sm font-bold" style="background-color:#1f2937">+</span>'
                + '<span class="min-w-0"><span class="block text-sm font-semibold text-gray-900">Consultar novo ' + (doc.length === 11 ? 'CPF' : 'CNPJ') + '</span>'
                + '<span class="block text-sm text-gray-500 font-mono">' + esc(formatarDoc(doc)) + '</span></span>'
                + '</span>'
                + '<span class="alvo-bloqueio hidden mt-1 block pl-8 text-sm leading-snug" style="color:#b45309"></span>';

            // Mesmo tratamento da linha de cadastro existente: a consulta que não atende o tipo do
            // documento AVISA, não impede — criar o alvo segue liberado, e ela só não roda nele.
            var bloqueioEl = row.querySelector('.alvo-bloqueio');
            function aplicarEstado() {
                // Mesmo gate da linha de cadastro existente: se NENHUMA consulta marcada roda
                // neste tipo de documento, criar o alvo não teria o que executar.
                var semNenhuma = fontesMarcadas().length > 0 && !algumaFonteMarcadaAceita(tipoPessoa);
                var doc = tipoPessoa === 'PF' ? 'CPF' : 'CNPJ';
                var aviso = semNenhuma
                    ? ('Nenhuma das consultas escolhidas roda em ' + doc + '.')
                    : avisoTipoAlvo(tipoPessoa);
                row.disabled = semNenhuma;
                row.dataset.inapto = semNenhuma ? '1' : '0';
                row.className = 'alvo-linha w-full text-left px-3 py-2 block'
                    + (semNenhuma ? ' cursor-not-allowed' : '');
                row.title = aviso || '';
                bloqueioEl.textContent = aviso || '';
                bloqueioEl.classList.toggle('hidden', !aviso);
            }
            aplicarEstado();
            linhasAtualizaveis.push(aplicarEstado);

            row.addEventListener('click', function () { resolverAlvoDigitado(doc); });
            return row;
        }

        // Adiciona à seleção um alvo que o backend resolveu (existente) ou criou.
        function adicionarAlvoResolvido(data, dadosIniciais) {
            guardarAlvosAntesDaMudanca();
            var chave = data.tipo + ':' + data.id;
            var docFmt = formatarDoc(data.documento);
            var nome = data.nome || docFmt;
            alvos[chave] = {
                tipo: data.tipo, id: data.id,
                label: nome + ' · ' + docFmt,
                documento: String(data.documento || '').replace(/\D/g, ''),
                tipoPessoa: data.tipo_pessoa,
                nome: data.nome || '',
                uf: String(data.uf || '').toUpperCase(),
                municipio: String(data.municipio || ''),
                dadosPf: data.tipo_pessoa === 'PF' ? { nome: data.nome || '' } : {}
            };
            Object.keys(dadosIniciais || {}).forEach(function (campo) {
                alvos[chave].dadosPf[campo] = dadosIniciais[campo];
            });
            expandirUltimoAlvo(chave);
            sincronizar();
            if (data.tipo_pessoa === 'PF') seedPerfilPf(chave, data.documento);
            // Mantém o termo e refresca a lista (o documento novo vira uma linha real, já marcada) —
            // sem resetar o estado nem forçar redigitar.
            carregarAlvos(busca.value.trim());
        }

        // Prefilla o alvo PF com a identidade já conhecida (durável, por CPF): não re-pede o que
        // uma consulta anterior resolveu. Só preenche campo vazio — nunca sobrescreve o digitado.
        function seedPerfilPf(chave, documento, aoTerminar) {
            var doc = String(documento || '').replace(/\D/g, '');
            var encerrado = false;
            var pronto = function () {
                if (encerrado) return;
                encerrado = true;
                seedsEmVoo = Math.max(0, seedsEmVoo - 1);
                if (aoTerminar) aoTerminar();
                // A resposta pode ter apagado a última pendência deste CPF — ou deixado outras de
                // pé. Quem decide é a fila, agora que o dado do servidor já está no alvo.
                talvezAbrirFilaPendentes();
            };
            if (doc.length !== 11) return;
            seedsEmVoo++;
            fetch('/app/consulta/nova/perfil-pf?documento=' + encodeURIComponent(doc), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var alvo = alvos[chave];
                    if (!alvo || !data || !data.dados_pf) return;
                    alvo.dadosPf = alvo.dadosPf || {};
                    Object.keys(data.dados_pf).forEach(function (k) {
                        if (String(alvo.dadosPf[k] || '').trim() === '') alvo.dadosPf[k] = data.dados_pf[k];
                    });
                    renderSelecionados();
                    sincronizar();
                })
                // 🔴 A janela de dados só decide DEPOIS do seed: o perfil durável costuma trazer
                // nome, nascimento e filiação do CPF, e abrir antes mostraria campos em branco que
                // a resposta preenche meio segundo depois — pedindo o que já se sabe.
                .then(pronto)
                .catch(function () { pronto(); });
        }

        // ---- Sede oficial (Receita) do CNPJ, ANTES de executar ----
        // CND Estadual, CND Municipal e SINTEGRA valem para um LUGAR, e a escolha da tela vence a
        // Receita dentro do job. Sem a sede conhecida aqui, o município obrigatório da CND Municipal
        // era chute e o cadastro local velho passava como certo — foi o lote 930 (2026-10-14):
        // empresa de Itajaí/SC consultada em Dourados/MS, CND da SEFAZ-MS entregue como se fosse a
        // dela. A ficha é a pública cacheada (grátis); o teto por página poupa o throttle da rota,
        // que é o mesmo do preenchimento do nome. Além dele, o cadastral do job segue corrigindo.
        var SEDES_MAX_POR_PAGINA = 20;
        // `x || …`: se um pedido já entrou na fila antes desta linha rodar, não é zerado aqui.
        var sedesPedidas = sedesPedidas || 0;
        var sedesEmVoo = sedesEmVoo || 0;
        var filaSedes = filaSedes || [];

        function pedirSedeReceita(chave) {
            // `var` sobe sem valor: os chips podem ser desenhados antes de a execução passar pelas
            // declarações acima, e aí a fila ainda seria `undefined`.
            filaSedes = filaSedes || [];
            sedesPedidas = sedesPedidas || 0;
            sedesEmVoo = sedesEmVoo || 0;
            var a = alvos[chave];
            if (!a || a.tipoPessoa !== 'PJ' || a.sedeReceitaPedida) return;
            if (String(a.documento || '').replace(/\D/g, '').length !== 14) return;
            if (sedesPedidas >= SEDES_MAX_POR_PAGINA) return;
            a.sedeReceitaPedida = true;
            sedesPedidas++;
            filaSedes.push(chave);
            drenarSedes();
        }

        function drenarSedes() {
            while (sedesEmVoo < 2 && filaSedes.length) buscarSede(filaSedes.shift());
        }

        function buscarSede(chave) {
            var a = alvos[chave];
            if (!a) return;
            sedesEmVoo++;
            fetch('/app/consulta/nova/alvo/prefill', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ documento: a.documento })
            }).then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    var alvo = alvos[chave];
                    var sede = data && data.success ? data.sede : null;
                    if (!alvo || !sede || !sede.uf) return;
                    alvo.sedeReceita = { uf: String(sede.uf).toUpperCase(), municipio: String(sede.municipio || '') };
                    if (aplicarSedeNaSugestao(alvo) || sedeDivergente(alvo, escopoDoAlvo(alvo))) {
                        renderSelecionados();
                        sincronizar();
                    }
                })
                .catch(function () {})
                .then(function () { sedesEmVoo--; drenarSedes(); });
        }

        // A sugestão ainda INTOCADA (em branco ou igual ao cadastro local) passa a ser a sede da
        // Receita. O que o usuário digitou fica como está — quem decide é ele, e o aviso abaixo
        // mostra a diferença. Devolve se mudou algo.
        function aplicarSedeNaSugestao(a) {
            var sede = a.sedeReceita;
            a.dadosPf = a.dadosPf || {};
            var ufAtual = String(a.dadosPf.uf || '').toUpperCase();
            var ufIntocada = ufAtual === '' || ufAtual === String(a.uf || '').toUpperCase();
            var munAtual = String(a.dadosPf.municipio || '');
            var munIntocado = munAtual === '' || normalizarBusca(munAtual) === normalizarBusca(a.municipio || '');
            var comarcaAntes = comarcaSugerida(a);
            var mudou = false;

            if (ufIntocada && ufAtual !== sede.uf) {
                a.dadosPf.uf = sede.uf;
                mudou = true;
            }
            if (munIntocado && sede.municipio && String(a.dadosPf.uf || '').toUpperCase() === sede.uf
                && normalizarBusca(munAtual) !== normalizarBusca(sede.municipio)) {
                a.dadosPf.municipio = sede.municipio;
                mudou = true;
            }
            // A comarca sugerida pelo município antigo não vale para o novo: em branco, a repintura
            // sugere de novo. A escolhida pelo usuário fica.
            if (mudou && a.dadosPf.comarca && a.dadosPf.comarca === comarcaAntes) a.dadosPf.comarca = '';

            return mudou;
        }

        // O lugar desta consulta difere da sede da Receita, nos campos que as fontes marcadas usam?
        function sedeDivergente(a, escopoAlvo) {
            var sede = a.sedeReceita;
            if (!sede) return null;
            var uf = String((a.dadosPf || {}).uf || '').toUpperCase();
            var municipio = String((a.dadosPf || {}).municipio || '');
            var usaMunicipio = escopoAlvo.indexOf('municipio') !== -1;
            var outraUf = escopoAlvo.indexOf('uf') !== -1 && uf !== '' && uf !== sede.uf;
            var outroMunicipio = usaMunicipio && municipio !== '' && sede.municipio !== ''
                && normalizarBusca(municipio) !== normalizarBusca(sede.municipio);
            if (!outraUf && !outroMunicipio) return null;

            return {
                sede: (sede.municipio ? sede.municipio + '/' : '') + sede.uf,
                consulta: (usaMunicipio && municipio ? municipio + '/' : '') + (uf || sede.uf)
            };
        }

        // Lugar que alguma fonte marcada usa neste alvo — como escopo ou como requisito (o município
        // da CND Municipal é obrigatório). É o que vale conferir contra a sede da Receita.
        function localUsadoPor(a) {
            var escopo = escopoDoAlvo(a);
            var requisitos = requisitosDoAlvo(a);
            return ['uf', 'municipio'].filter(function (campo) {
                return escopo.indexOf(campo) !== -1 || requisitos.indexOf(campo) !== -1;
            });
        }

        function avisoSedeReceita(chave, a, escopoAlvo, comNome) {
            var div = sedeDivergente(a, escopoAlvo);
            if (!div) return null;
            var aviso = document.createElement('div');
            aviso.className = 'mt-2 rounded px-2.5 py-2 text-sm leading-snug';
            aviso.style.backgroundColor = 'var(--ui-tint-amber-bg)';
            aviso.style.borderLeft = '3px solid var(--ui-tint-amber-border)';
            aviso.style.color = 'var(--ui-tint-amber-text)';
            aviso.setAttribute('data-aviso-sede', '');
            var texto = document.createElement('p');
            texto.textContent = (comNome ? (a.nome || formatarDoc(a.documento || '')) + ': a' : 'A')
                + ' Receita Federal registra a sede em ' + div.sede + '. Esta consulta vai para '
                + div.consulta + ', e as certidões e cadastros estaduais e municipais sairão de lá.';
            aviso.appendChild(texto);
            var usar = document.createElement('button');
            usar.type = 'button';
            usar.className = 'mt-1 text-sm font-semibold underline underline-offset-2';
            usar.style.color = 'inherit';
            usar.textContent = 'Consultar na sede (' + div.sede + ')';
            usar.addEventListener('click', function () {
                var alvo = alvos[chave];
                if (!alvo || !alvo.sedeReceita) return;
                var comarcaAntes = comarcaSugerida(alvo);
                alvo.dadosPf.uf = alvo.sedeReceita.uf;
                if (alvo.sedeReceita.municipio) alvo.dadosPf.municipio = alvo.sedeReceita.municipio;
                if (alvo.dadosPf.comarca && alvo.dadosPf.comarca === comarcaAntes) alvo.dadosPf.comarca = '';
                renderSelecionados();
                sincronizar();
            });
            aviso.appendChild(usar);

            return aviso;
        }

        // Peek: já existe → adiciona direto; novo → abre modal de associação; inválido → alerta.
        function resolverAlvoDigitado(doc) {
            fetch('/app/consulta/nova/alvo/resolver', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ documento: doc })
            }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                .then(function (res) {
                    if (!res.ok || !res.data.success) { mostrarAviso((res.data && res.data.error) || 'Documento inválido.'); return; }
                    if (res.data.status === 'novo') { abrirAssocModal(res.data.documento, res.data.tipo_pessoa); }
                    else { adicionarAlvoResolvido(res.data); }
                }).catch(function () { mostrarAviso('Falha de rede ao resolver o documento.'); });
        }

        // ---- Modal de correção do CPF ----
        var mCorrigirCpf = document.getElementById('modal-corrigir-cpf');
        var mCorrigirCpfAtual = document.getElementById('corrigir-cpf-atual');
        var mCorrigirCpfNovo = document.getElementById('corrigir-cpf-novo');
        var mCorrigirCpfErro = document.getElementById('corrigir-cpf-erro');
        var mCorrigirCpfConfirmar = document.getElementById('corrigir-cpf-confirmar');
        var corrigirCpfChave = null;

        function mensagemResposta(data, padrao) {
            if (data && data.error) return data.error;
            if (data && data.errors) {
                var primeira = Object.keys(data.errors)[0];
                if (primeira && data.errors[primeira] && data.errors[primeira][0]) return data.errors[primeira][0];
            }
            return (data && data.message) || padrao;
        }

        function fecharCorrecaoCpfModal() {
            if (!mCorrigirCpf) return;
            mCorrigirCpf.classList.add('hidden');
            corrigirCpfChave = null;
            mCorrigirCpfNovo.value = '';
            mCorrigirCpfErro.classList.add('hidden');
            // Ela abre de DENTRO do card do alvo, que pode estar na janela de dados: soltar a
            // rolagem do body aqui deixaria a página correndo atrás do modal que continua aberto.
            document.body.style.overflow = alvoNoModal ? 'hidden' : '';
        }

        function abrirCorrecaoCpfModal(chave) {
            var alvo = alvos[chave];
            if (!mCorrigirCpf || !alvo || alvo.tipoPessoa !== 'PF') return;
            corrigirCpfChave = chave;
            mCorrigirCpfAtual.textContent = formatarDoc(alvo.documento);
            mCorrigirCpfNovo.value = '';
            mCorrigirCpfErro.classList.add('hidden');
            mCorrigirCpfConfirmar.disabled = true;
            mCorrigirCpf.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
            setTimeout(function () { mCorrigirCpfNovo.focus(); }, 50);
        }

        if (mCorrigirCpfNovo) {
            mCorrigirCpfNovo.addEventListener('input', function () {
                var digitos = String(mCorrigirCpfNovo.value || '').replace(/\D/g, '').slice(0, 11);
                mCorrigirCpfNovo.value = formatarDoc(digitos);
                var alvo = corrigirCpfChave ? alvos[corrigirCpfChave] : null;
                mCorrigirCpfConfirmar.disabled = digitos.length !== 11
                    || !alvo
                    || digitos === String(alvo.documento || '').replace(/\D/g, '');
                mCorrigirCpfErro.classList.add('hidden');
            });
        }

        ['corrigir-cpf-fechar', 'corrigir-cpf-cancelar'].forEach(function (id) {
            var botao = document.getElementById(id);
            if (botao) botao.addEventListener('click', fecharCorrecaoCpfModal);
        });

        if (mCorrigirCpfConfirmar) {
            mCorrigirCpfConfirmar.addEventListener('click', function () {
                var chave = corrigirCpfChave;
                var alvo = chave ? alvos[chave] : null;
                var novoCpf = String(mCorrigirCpfNovo.value || '').replace(/\D/g, '');
                if (!alvo || novoCpf.length !== 11) return;

                var labelBotao = mCorrigirCpfConfirmar.textContent;
                mCorrigirCpfConfirmar.disabled = true;
                mCorrigirCpfConfirmar.textContent = 'Corrigindo…';
                mCorrigirCpfErro.classList.add('hidden');

                fetch('/app/consulta/nova/alvo/corrigir-cpf', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({
                        alvo_tipo: alvo.tipo,
                        alvo_id: alvo.id,
                        documento_atual: alvo.documento,
                        novo_documento: novoCpf,
                        confirmado: true
                    })
                }).then(function (r) {
                    return r.json().then(function (data) { return { ok: r.ok, data: data }; });
                }).then(function (res) {
                    mCorrigirCpfConfirmar.textContent = labelBotao;
                    if (!res.ok || !res.data.success) {
                        mCorrigirCpfErro.textContent = mensagemResposta(res.data, 'Não foi possível corrigir o CPF.');
                        mCorrigirCpfErro.classList.remove('hidden');
                        mCorrigirCpfConfirmar.disabled = false;
                        return;
                    }

                    // Os dados privados eram do CPF ANTERIOR. Não os transportar é essencial:
                    // nascimento/filiação prefillados poderiam pertencer a outra pessoa. Mantém
                    // apenas o nome que o usuário acabou de confirmar na ficha principal e busca
                    // do zero o perfil durável do CPF correto.
                    alvo.documento = res.data.documento;
                    alvo.label = (res.data.nome || alvo.nome || formatarDoc(alvo.documento))
                        + ' · ' + formatarDoc(alvo.documento);
                    alvo.dadosPf = { nome: res.data.nome || alvo.nome || '' };

                    fecharCorrecaoCpfModal();
                    renderSelecionados();
                    sincronizar();
                    seedPerfilPf(chave, alvo.documento);
                    busca.value = formatarDoc(alvo.documento);
                    carregarAlvos(busca.value.trim());
                    mostrarAviso(res.data.message, 'CPF corrigido', 'sucesso');
                }).catch(function () {
                    mCorrigirCpfConfirmar.textContent = labelBotao;
                    mCorrigirCpfErro.textContent = 'Falha de rede. Tente novamente.';
                    mCorrigirCpfErro.classList.remove('hidden');
                    mCorrigirCpfConfirmar.disabled = false;
                });
            });
        }

        // ---- Modal de associação ----
        var mAssoc = document.getElementById('modal-alvo-assoc');
        var mAssocDoc = document.getElementById('alvo-assoc-doc');
        var mAssocTipo = document.getElementById('alvo-assoc-tipo');
        var mAssocNome = document.getElementById('alvo-assoc-nome');
        var mAssocNomeBloco = document.getElementById('alvo-assoc-nome-bloco');
        var mAssocClienteSel = document.getElementById('alvo-assoc-cliente');
        var mAssocErro = document.getElementById('alvo-assoc-erro');
        var mAssocConfirmar = document.getElementById('alvo-assoc-confirmar');
        var mAssocTitulo = document.getElementById('alvo-assoc-titulo');
        var mAssocSubtitulo = document.getElementById('alvo-assoc-subtitulo');
        var mAssocOpcoes = document.getElementById('alvo-assoc-opcoes');
        var mAssocPromoverNota = document.getElementById('alvo-assoc-promover-nota');
        var mAssocFinalidadeBloco = document.getElementById('alvo-assoc-finalidade-bloco');
        var mAssocFinalidade = document.getElementById('alvo-assoc-finalidade');
        var mAssocPrefillStatus = document.getElementById('alvo-assoc-prefill-status');
        var mAssocPrefillSpinner = document.getElementById('alvo-assoc-prefill-spinner');
        var mAssocPrefillTexto = document.getElementById('alvo-assoc-prefill-texto');
        var mAssocDescobrirCpf = document.getElementById('alvo-assoc-descobrir-cpf');
        var mAssocDescobrirCpfAjuda = document.getElementById('alvo-assoc-descobrir-cpf-ajuda');
        var mAssocDescobrirCpfBtn = document.getElementById('alvo-assoc-descobrir-cpf-btn');
        var mAssocFechar = document.getElementById('alvo-assoc-fechar');
        var mAssocCancelar = document.getElementById('alvo-assoc-cancelar');
        var mAssocResumo = document.getElementById('alvo-assoc-resumo');
        var assocDoc = null;
        var assocTipoPessoa = 'PJ';
        var assocPromover = false;
        var assocDadosPf = {};
        var assocPreconsultaToken = null;
        var assocIdempotencia = null;
        var assocPrefillSeq = 0;
        var assocNomeEditado = false;
        var assocCpfEmVoo = false;
        var assocSalvando = false;
        // Sobrevive ao fechar/reabrir o modal enquanto esta aba existir. A ficha completa segue
        // no servidor; aqui ficam apenas os campos já exibidos e o token opaco da compra.
        var preconsultasCpfDaAba = Object.create(null);
        var clientesAssocCarregados = false;

        function definirBotaoProcessando(botao, processando, texto) {
            if (!botao) return;
            botao.setAttribute('aria-busy', processando ? 'true' : 'false');
            if (!processando) {
                if (typeof texto === 'string') botao.textContent = texto;
                return;
            }

            botao.textContent = '';
            var spinner = document.createElement('span');
            spinner.className = 'mr-2 inline-block h-4 w-4 align-[-0.2em] animate-spin rounded-full border-2';
            // `currentColor`: serve ao botão sólido (texto branco) e ao de contorno (texto navy).
            spinner.style.borderColor = 'currentColor';
            spinner.style.borderTopColor = 'transparent';
            spinner.setAttribute('aria-hidden', 'true');
            botao.appendChild(spinner);
            botao.appendChild(document.createTextNode(texto));
        }

        function atualizarTravaAssoc() {
            var bloqueado = assocCpfEmVoo || assocSalvando;
            if (mAssoc) mAssoc.setAttribute('aria-busy', bloqueado ? 'true' : 'false');
            if (mAssocFechar) mAssocFechar.disabled = bloqueado;
            if (mAssocCancelar) mAssocCancelar.disabled = bloqueado;
            assocValidar();
        }

        // promover=true (F4): documento que JÁ é participante → só "cadastrar como Cliente"
        // (esconde as opções a/b/c). A finalidade (F5) aparece p/ PF em qualquer modo.
        function abrirAssocModal(doc, tipoPessoa, promover, nota) {
            if (!mAssoc) return;
            assocDoc = doc;
            assocTipoPessoa = tipoPessoa || 'PJ';
            assocPromover = !!promover;
            assocDadosPf = {};
            assocPreconsultaToken = null;
            assocIdempotencia = 'cpf-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 14);
            assocNomeEditado = false;
            assocCpfEmVoo = false;
            assocSalvando = false;
            mAssocDoc.textContent = formatarDoc(doc);
            mAssocTipo.textContent = assocTipoPessoa === 'PF' ? 'CPF' : 'CNPJ';
            mAssocNome.value = '';
            if (mAssocFinalidade) {
                mAssocFinalidade.value = '';
                // Valor trocado por código não dispara evento: o contador e o atalho marcado da
                // peça global do motivo ficariam com o texto da abertura anterior.
                if (window.campoMotivo) window.campoMotivo.atualizar(mAssocFinalidade);
            }
            mAssocErro.classList.add('hidden');
            if (mAssocPrefillStatus) mAssocPrefillStatus.classList.add('hidden');
            if (mAssocDescobrirCpf) mAssocDescobrirCpf.classList.add('hidden');
            mAssocConfirmar.disabled = true;
            // Volta à opção PADRÃO a cada abertura. Quem é o padrão decide `VinculoParticipante::padrao()`
            // no blade (`checked`); aqui só se lê `defaultChecked`, para a regra não morar em dois lugares.
            Array.prototype.forEach.call(mAssoc.querySelectorAll('input[name="alvo-assoc"]'), function (r) { r.checked = r.defaultChecked; });
            if (mAssocClienteSel) mAssocClienteSel.classList.add('hidden');
            // Finalidade (LGPD) só na CRIAÇÃO de PF nova; promover participante existente dispensa.
            if (mAssocFinalidadeBloco) mAssocFinalidadeBloco.classList.toggle('hidden', assocTipoPessoa !== 'PF' || assocPromover);
            // Nome: no promover o cliente herda o razao_social do participante — campo desnecessário.
            if (mAssocNomeBloco) mAssocNomeBloco.classList.toggle('hidden', assocPromover);

            if (assocPromover) {
                if (mAssocOpcoes) mAssocOpcoes.classList.add('hidden');
                // Bloco instrutivo é HTML estático no blade — só mostra (não sobrescreve o conteúdo).
                if (mAssocPromoverNota) mAssocPromoverNota.classList.remove('hidden');
                if (mAssocTitulo) mAssocTitulo.textContent = 'Salvar como Cliente';
                if (mAssocSubtitulo) mAssocSubtitulo.textContent = 'Reclassificar este participante como Cliente da sua carteira.';
                mAssocConfirmar.textContent = 'Salvar como Cliente';
                if (mAssocResumo) mAssocResumo.textContent = 'O documento passa a aparecer em Clientes. Nada é apagado.';
            } else {
                if (mAssocOpcoes) mAssocOpcoes.classList.remove('hidden');
                if (mAssocPromoverNota) mAssocPromoverNota.classList.add('hidden');
                if (mAssocTitulo) mAssocTitulo.textContent = 'Novo alvo de consulta';
                if (mAssocSubtitulo) mAssocSubtitulo.textContent = 'Este documento ainda não está na sua base. Diga como quer guardá-lo.';
                mAssocConfirmar.textContent = 'Adicionar alvo';
                if (mAssocResumo) mAssocResumo.textContent = 'Depois de salvar, o alvo já entra selecionado na sua consulta.';
                carregarClientesAssoc();
            }

            painelAssoc(true);
            atualizarTravaAssoc();
            if (!assocPromover && assocTipoPessoa === 'PF' && preconsultasCpfDaAba[doc]) {
                var preconsulta = preconsultasCpfDaAba[doc];
                assocPreconsultaToken = preconsulta.token;
                assocDadosPf = Object.assign({}, preconsulta.dadosPf);
                preencherNomeAssoc({
                    nome: preconsulta.nome,
                    dados_pf: assocDadosPf,
                    origem: 'Identidade já consultada nesta aba · sem nova cobrança'
                });
                if (mAssocDescobrirCpf) mAssocDescobrirCpf.classList.add('hidden');
            } else if (!assocPromover) {
                carregarPrefillAssoc(doc, assocTipoPessoa);
            }
        }
        // Abre/fecha pelo esqueleto `<x-modal-painel>`: ele alterna `hidden`/`flex`, trava o scroll
        // do corpo e centraliza sobre a área de conteúdo. Mexer só na classe deixava a caixa sem
        // `display:flex` (sem centralizar) e a página rolando atrás.
        function painelAssoc(abrir) {
            if (!mAssoc) return;
            if (typeof window.modalPainel === 'function') {
                window.modalPainel('modal-alvo-assoc', abrir);
            } else {
                mAssoc.classList.toggle('hidden', !abrir);
                mAssoc.classList.toggle('flex', abrir);
            }
        }

        function fecharAssocModal() {
            if (assocCpfEmVoo || assocSalvando) {
                assocStatus(
                    assocCpfEmVoo
                        ? 'Aguarde a consulta do CPF terminar para não perder uma resposta já cobrada.'
                        : 'Aguarde o cadastro do alvo terminar.',
                    null,
                    true
                );
                return;
            }
            assocPrefillSeq++;
            painelAssoc(false);
            assocDoc = null;
            assocPromover = false;
            assocDadosPf = {};
            assocPreconsultaToken = null;
        }

        function assocStatus(texto, tom, processando) {
            if (!mAssocPrefillStatus) return;
            if (mAssocPrefillTexto) mAssocPrefillTexto.textContent = texto || '';
            else mAssocPrefillStatus.textContent = texto || '';
            // Tokens, não hex: `#047857` sobre o fundo escuro do dark mode ficava ilegível.
            mAssocPrefillStatus.style.color = tom === 'sucesso' ? 'var(--ui-tint-green-text)'
                : (tom === 'erro' ? 'var(--ui-tint-amber-text)' : 'var(--ui-text-muted)');
            mAssocPrefillStatus.setAttribute('aria-busy', processando ? 'true' : 'false');
            // `style.display`, nunca a classe `hidden`: qualquer utilitária de display no elemento
            // vence `.hidden` no CSS buildado, e o spinner girava em TODO estado (inclusive
            // "Informe o nome…", que não espera nada).
            if (mAssocPrefillSpinner) mAssocPrefillSpinner.style.display = processando ? 'inline-block' : 'none';
            mAssocPrefillStatus.classList.toggle('hidden', !texto);
        }

        function preencherNomeAssoc(data) {
            if (!data || !data.nome || !mAssocNome) return;
            assocDadosPf = Object.assign({}, data.dados_pf || { nome: data.nome });
            assocDadosPf.nome = data.nome;
            if (assocPreconsultaToken) assocDadosPf.preconsulta_token = assocPreconsultaToken;

            if (!assocNomeEditado || !mAssocNome.value.trim()) {
                mAssocNome.value = data.nome;
                assocStatus(data.origem || 'Nome preenchido automaticamente.', 'sucesso');
            } else {
                assocStatus('Identidade localizada; mantivemos o nome que você digitou.', 'sucesso');
            }
            assocValidar();
        }

        function carregarPrefillAssoc(doc, tipoPessoa) {
            var seq = ++assocPrefillSeq;
            assocStatus(tipoPessoa === 'PJ'
                ? 'Consultando a razão social gratuitamente…'
                : 'Verificando dados já conhecidos nesta conta…', null, true);

            fetch('/app/consulta/nova/alvo/prefill', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ documento: doc, tab_id: consultaTabId })
            }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                .then(function (res) {
                    if (seq !== assocPrefillSeq || assocDoc !== doc) return;
                    if (!res.ok || !res.data.success) {
                        assocStatus('Não foi possível preencher agora. Você pode informar manualmente.', 'erro');
                        return;
                    }
                    if (res.data.status === 'preenchido' && res.data.nome) {
                        preencherNomeAssoc(res.data);
                        return;
                    }
                    if (tipoPessoa === 'PF' && res.data.status === 'oferecer_consulta') {
                        var oferta = res.data.consulta_cpf || {};
                        if (oferta.estado === 'restrita') {
                            assocStatus('Buscar Nome pelo CPF');
                            (mAssocPrefillTexto || mAssocPrefillStatus)?.insertAdjacentHTML('beforeend', window.acessoRestrito(oferta));
                        } else if (oferta.disponivel && mAssocDescobrirCpf) {
                            var preco = Number(oferta.preco_reais || 0);
                            mAssocDescobrirCpfBtn.dataset.preco = String(preco);
                            mAssocDescobrirCpfAjuda.textContent = 'Trazemos o nome e os dados básicos a partir do CPF.';
                            if (oferta.cota) {
                                mAssocDescobrirCpfAjuda.insertAdjacentHTML('afterbegin', window.seloCota(oferta.cota, { precoNoBotao: preco }) + ' ');
                            }
                            mAssocDescobrirCpfBtn.textContent = oferta.incluso_no_plano
                                ? 'Buscar pelo CPF, ' + (oferta.cota ? 'Usar Cota' : 'Incluído')
                                : 'Buscar pelo CPF, ' + brl(preco);
                            mAssocDescobrirCpf.classList.remove('hidden');
                            assocStatus('Informe o nome ou use a busca opcional abaixo.');
                        } else {
                            assocStatus('A busca automática está indisponível. Informe o nome manualmente.', 'erro');
                        }
                        return;
                    }

                    assocStatus(tipoPessoa === 'PJ'
                        ? 'Razão social não localizada agora. Informe manualmente.'
                        : 'Nome ainda não conhecido nesta conta. Informe manualmente.', 'erro');
                }).catch(function () {
                    if (seq !== assocPrefillSeq || assocDoc !== doc) return;
                    assocStatus('Não foi possível preencher agora. Você pode informar manualmente.', 'erro');
                });
        }

        function carregarClientesAssoc() {
            if (clientesAssocCarregados || !mAssocClienteSel) return;
            fetch('/app/consulta/nova/clientes', { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    var lista = (data && (data.data || data.clientes)) || [];
                    lista.forEach(function (c) {
                        var d = String(c.documento || '').replace(/\D/g, '');
                        if (d.length !== 11 && d.length !== 14) return;
                        var opt = document.createElement('option');
                        opt.value = c.id;
                        opt.textContent = (c.razao_social || c.nome || d);
                        mAssocClienteSel.appendChild(opt);
                    });
                    clientesAssocCarregados = true;
                }).catch(function () {});
        }

        // Nome obrigatório ao CRIAR alvo novo. Na promoção (F4) o cliente herda o `razao_social` do
        // participante que já existe, e o campo nem aparece — pedir de novo seria re-digitar o que
        // já está no banco.
        function assocNomeOk() {
            if (assocPromover) return true;
            return !!(mAssocNome && mAssocNome.value.trim().length > 0);
        }

        // Finalidade (LGPD) obrigatória só ao CRIAR PF nova; PJ e promoção de existente dispensam.
        function assocFinalidadeOk() {
            if (assocPromover || assocTipoPessoa !== 'PF') return true;
            return !!(mAssocFinalidade && mAssocFinalidade.value.trim().length >= 10);
        }

        function assocValidar() {
            if (!mAssoc) return;
            var associacaoOk;
            if (assocPromover) {
                associacaoOk = true; // fixo em novo_cliente
            } else {
                var sel = mAssoc.querySelector('input[name="alvo-assoc"]:checked');
                var val = sel ? sel.value : '';
                if (mAssocClienteSel) mAssocClienteSel.classList.toggle('hidden', val !== 'cliente');
                associacaoOk = val === 'propria' || val === 'novo_cliente'
                    || (val === 'cliente' && mAssocClienteSel && mAssocClienteSel.value);
            }
            mAssocConfirmar.disabled = assocCpfEmVoo || assocSalvando
                || !(associacaoOk && assocNomeOk() && assocFinalidadeOk());
        }

        if (mAssoc) {
            Array.prototype.forEach.call(mAssoc.querySelectorAll('input[name="alvo-assoc"]'), function (r) {
                r.addEventListener('change', assocValidar);
            });
            if (mAssocClienteSel) mAssocClienteSel.addEventListener('change', assocValidar);
            if (mAssocNome) mAssocNome.addEventListener('input', function () {
                assocNomeEditado = true;
                assocValidar();
            });
            if (mAssocFinalidade) mAssocFinalidade.addEventListener('input', assocValidar);
            // Esc passa pelo `fecharAssocModal`, que recusa enquanto há chamada PAGA em voo — por
            // isso o esqueleto foi montado com `:esc-externo`. Listener em `document` sobrevive à
            // re-navegação do SPA: a guarda `isConnected` aposenta o de uma visita anterior.
            (function (caixa) {
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Escape' || !caixa.isConnected || caixa.classList.contains('hidden')) return;
                    var corrigir = document.getElementById('modal-corrigir-cpf');
                    if (corrigir && !corrigir.classList.contains('hidden')) return; // o de cima fecha primeiro
                    fecharAssocModal();
                });
            })(mAssoc);
            if (mAssocDescobrirCpfBtn) mAssocDescobrirCpfBtn.addEventListener('click', function () {
                if (!assocDoc || assocTipoPessoa !== 'PF') return;
                if (!assocFinalidadeOk()) {
                    mAssocErro.textContent = 'Declare a finalidade da consulta (mínimo de 10 caracteres) antes de buscar dados pessoais.';
                    mAssocErro.classList.remove('hidden');
                    if (mAssocFinalidade) mAssocFinalidade.focus();
                    return;
                }

                var seq = assocPrefillSeq;
                var cpfConsultado = assocDoc;
                var label = mAssocDescobrirCpfBtn.textContent;
                assocCpfEmVoo = true;
                mAssocDescobrirCpfBtn.disabled = true;
                definirBotaoProcessando(mAssocDescobrirCpfBtn, true, 'Consultando…');
                atualizarTravaAssoc();
                mAssocErro.classList.add('hidden');
                assocStatus('Consultando a identidade. Isso pode levar alguns segundos…', null, true);

                fetch('/app/consulta/nova/alvo/descobrir-cpf', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({
                        documento: assocDoc,
                        finalidade: mAssocFinalidade.value.trim(),
                        idempotency_key: assocIdempotencia,
                        preco_confirmado: Number(mAssocDescobrirCpfBtn.dataset.preco),
                        tab_id: consultaTabId
                    })
                }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                    .then(function (res) {
                        if (res.ok && res.data.success) {
                            window.atualizarSaldoCota(res.data.cota);
                            var token = res.data.preconsulta_token || null;
                            var dados = {
                                nome: res.data.nome || '',
                                birthdate: res.data.nascimento || '',
                                nome_mae: res.data.mae || '',
                                nome_pai: res.data.pai || ''
                            };
                            if (token) dados.preconsulta_token = token;
                            preconsultasCpfDaAba[cpfConsultado] = {
                                token: token,
                                nome: res.data.nome || '',
                                dadosPf: dados
                            };
                        }
                        if (seq !== assocPrefillSeq || assocDoc !== cpfConsultado) return;
                        assocCpfEmVoo = false;
                        mAssocDescobrirCpfBtn.disabled = false;
                        definirBotaoProcessando(mAssocDescobrirCpfBtn, false, label);
                        atualizarTravaAssoc();
                        if (!res.ok || !res.data.success) {
                            mAssocErro.textContent = mensagemResposta(res.data, 'Não foi possível consultar este CPF. Informe o nome manualmente.');
                            mAssocErro.classList.remove('hidden');
                            assocStatus('A busca não foi concluída. O preenchimento manual continua disponível.', 'erro');
                            return;
                        }

                        assocPreconsultaToken = preconsultasCpfDaAba[cpfConsultado].token;
                        assocDadosPf = Object.assign({}, preconsultasCpfDaAba[cpfConsultado].dadosPf);
                        preencherNomeAssoc({
                            nome: res.data.nome,
                            dados_pf: assocDadosPf,
                            origem: res.data.do_cache
                                ? 'Identidade já conhecida nesta conta · sem nova cobrança'
                                : 'Identidade localizada · consulta concluída'
                        });
                        mAssocDescobrirCpf.classList.add('hidden');
                    }).catch(function () {
                        if (seq !== assocPrefillSeq || assocDoc !== cpfConsultado) return;
                        assocCpfEmVoo = false;
                        mAssocDescobrirCpfBtn.disabled = false;
                        definirBotaoProcessando(mAssocDescobrirCpfBtn, false, label);
                        atualizarTravaAssoc();
                        mAssocErro.textContent = 'Falha de rede. Informe o nome manualmente ou tente novamente.';
                        mAssocErro.classList.remove('hidden');
                        assocStatus('A busca não foi concluída. O preenchimento manual continua disponível.', 'erro');
                    });
            });
            [mAssocFechar, mAssocCancelar].forEach(function (b) {
                if (b) b.addEventListener('click', fecharAssocModal);
            });
            mAssocConfirmar.addEventListener('click', function () {
                if (!assocDoc) return;
                var associacao;
                if (assocPromover) {
                    associacao = 'novo_cliente';
                } else {
                    var sel = mAssoc.querySelector('input[name="alvo-assoc"]:checked');
                    if (!sel) return;
                    associacao = sel.value;
                }
                var payload = { documento: assocDoc, associacao: associacao, nome: mAssocNome.value.trim() };
                if (! assocPromover && assocTipoPessoa === 'PF' && mAssocFinalidade) payload.finalidade = mAssocFinalidade.value.trim();
                if (associacao === 'cliente' && ! assocPromover) payload.cliente_id = mAssocClienteSel.value;

                var promoverAgora = assocPromover;
                assocDadosPf.nome = mAssocNome.value.trim();
                var dadosAssocConfirmados = Object.assign({}, assocDadosPf);
                var labelBtn = mAssocConfirmar.textContent;
                assocSalvando = true;
                mAssocConfirmar.disabled = true;
                definirBotaoProcessando(mAssocConfirmar, true, 'Salvando…');
                atualizarTravaAssoc();
                mAssocErro.classList.add('hidden');
                assocStatus('Salvando o alvo e verificando duplicidades…', null, true);
                fetch('/app/consulta/nova/alvo/resolver', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify(payload)
                }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                    .then(function (res) {
                        assocSalvando = false;
                        definirBotaoProcessando(mAssocConfirmar, false, labelBtn);
                        atualizarTravaAssoc();
                        if (!res.ok || !res.data.success) {
                            mAssocErro.textContent = (res.data && res.data.error) || 'Não foi possível concluir.';
                            mAssocErro.classList.remove('hidden');
                            assocStatus('O alvo não foi salvo. Revise os dados e tente novamente.', 'erro');
                            mAssocConfirmar.disabled = false;
                            return;
                        }
                        fecharAssocModal();
                        if (promoverAgora) {
                            // F4: o participante pode ter virado cliente — refresca a lista e informa o resultado.
                            carregarAlvos(busca.value.trim());
                            if (res.data.mensagem) mostrarAviso(res.data.mensagem, 'Pronto', 'sucesso');
                        } else {
                            adicionarAlvoResolvido(res.data, dadosAssocConfirmados);
                        }
                    }).catch(function () {
                        assocSalvando = false;
                        definirBotaoProcessando(mAssocConfirmar, false, labelBtn);
                        atualizarTravaAssoc();
                        mAssocErro.textContent = 'Falha de rede. Tente novamente.';
                        mAssocErro.classList.remove('hidden');
                        assocStatus('O alvo não foi salvo por falha de rede.', 'erro');
                        mAssocConfirmar.disabled = false;
                    });
            });
        }

        container.querySelectorAll('input[name="fontes[]"]').forEach(function (cb) {
            cb.addEventListener('change', sincronizar);
        });

        // 🔴 Clique em QUALQUER ponto do card seleciona a fonte. O card é um `<label>`, e o browser
        // não repassa o clique ao checkbox quando ele cai em conteúdo interativo: o botão de
        // cobertura ("27 UFs" na Pesquisa Prévia) tem 44px de altura no fluxo por alvo e ocupa boa
        // parte do rodapé, então clicar ali abria a lista de estados e a fonte NÃO entrava na
        // seleção — o usuário lia como "o card não marca". Botão, link e campo seguem com o
        // comportamento próprio (os de cobertura já chamam `stopPropagation`); o resto do card
        // passa por aqui, uma vez por clique, porque o `preventDefault` desliga o repasse nativo.
        function selecionarPeloCard(e) {
            var label = e.target.closest('label.fonte-opt--selecionavel');
            if (!label || !container.contains(label)) return;
            if (e.target.closest('button, a, select, textarea, input, summary')) return;
            var cb = label.querySelector('input[name="fontes[]"]');
            if (!cb || cb.disabled) return;
            e.preventDefault();
            cb.checked = !cb.checked;
            cb.dispatchEvent(new Event('change', { bubbles: true }));
        }
        container.addEventListener('click', selecionarPeloCard);

        // Digitar a finalidade re-habilita o botão (a declaração LGPD entra no gate do submit).
        var finalidadeSensivel = document.getElementById('fontes-sensivel-finalidade');
        if (finalidadeSensivel) finalidadeSensivel.addEventListener('input', atualizarResumo);

        // Busca, selects, chips, "limpar filtros", faixa de atalhos e "selecionar todas" são
        // ligados pelo módulo do catálogo (`catalogo.ligarControles`), no fim deste init.

        // Aplica uma lista de chaves à seleção (substitui a atual). Usado por kits e presets.
        function aplicarSelecao(chaves) {
            container.querySelectorAll('input[name="fontes[]"]').forEach(function (cb) {
                cb.checked = chaves.indexOf(cb.value) !== -1 && fonteAceitaAlvos(cb);
            });
            sincronizar();
        }

        // Kits globais e presets pessoais: preenchem a seleção inteira. Desconto (só kit exato) é
        // confirmado pelo calcular-custo — se o usuário ajustar depois, a linha de desconto some.
        container.querySelectorAll('.kit-preset, .preset-aplicar').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var host = btn.classList.contains('preset-aplicar') ? btn.closest('.preset-pessoal') : btn;
                var chaves = [];
                try { chaves = JSON.parse((host && host.dataset.fontes) || '[]'); } catch (e) { return; }
                // Clicar de novo no kit/preset JÁ ativo desmarca tudo (toggle). Usa a MESMA
                // comparação de `marcarPlanoAtivo`: o que está com a bolinha preenchida é o que
                // limpa — sem isso o segundo clique reaplicava a mesma coisa e não dava feedback.
                var selecao = chaveSelecao();
                var ativo = selecao !== '' && chaves.slice().sort().join('|') === selecao;
                aplicarSelecao(ativo ? [] : chaves);
            });
        });

        // Navegação da trilha: barra do rodapé + passos do topo + o "Editar" do cabeçalho da
        // etapa 2. Tudo passa por irParaEtapa, que é quem aplica o gate.
        if (btnContinuar) btnContinuar.addEventListener('click', function () { irParaEtapa(etapaAtual + 1); });
        if (btnVoltar) btnVoltar.addEventListener('click', function () { if (fluxoPorAlvo && etapaAtual === 1) voltarAosAlvos(); else irParaEtapa(etapaAtual - 1); });
        container.querySelectorAll('[data-ir-etapa]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var n = Number(btn.dataset.irEtapa);
                if (fluxoPorAlvo && btn.classList.contains('etapa-passo')) {
                    if (n === 1) { voltarAosAlvos(); return; }
                    n = n === 2 ? 1 : 2;
                }
                irParaEtapa(n);
            });
        });

        // Controles do próprio catálogo (busca com debounce de 150ms, selects, chips de categoria,
        // "limpar filtros", "Ocultar/Mostrar atalhos" e "selecionar todas"): tudo do módulo, ligado
        // de uma vez. O que este arquivo mantém é o que MEXE NA SELEÇÃO — kits, presets e alvos.
        catalogo.ligarControles({ debounce: debounce });

        // Excluir preset pessoal — modal de confirmação estilizado (substitui window.confirm).
        var listaPresets = document.getElementById('meus-planos-lista');
        var modalExcluir = document.getElementById('modal-excluir-plano');
        var excluirPendente = null; // { id, card }

        function abrirConfirmExcluir(card, id, nome) {
            excluirPendente = { id: id, card: card };
            var nomeEl = document.getElementById('excluir-plano-nome');
            if (nomeEl) nomeEl.textContent = nome || 'este plano';
            if (modalExcluir) modalExcluir.classList.remove('hidden');
        }

        function fecharConfirmExcluir() {
            excluirPendente = null;
            if (modalExcluir) modalExcluir.classList.add('hidden');
        }

        if (listaPresets) {
            listaPresets.addEventListener('click', function (e) {
                var alvo = e.target.closest('.preset-excluir');
                if (!alvo) return;
                e.stopPropagation();
                var card = alvo.closest('.preset-pessoal');
                var nomeEl = card && card.querySelector('.preset-nome');
                abrirConfirmExcluir(card, alvo.dataset.id, nomeEl ? nomeEl.textContent : '');
            });
        }

        var btnExcluirCancelar = document.getElementById('excluir-plano-cancelar');
        if (btnExcluirCancelar) btnExcluirCancelar.addEventListener('click', fecharConfirmExcluir);
        var backdropExcluir = document.getElementById('modal-excluir-backdrop');
        if (backdropExcluir) backdropExcluir.addEventListener('click', fecharConfirmExcluir);

        var btnExcluirConfirmar = document.getElementById('excluir-plano-confirmar');
        if (btnExcluirConfirmar) btnExcluirConfirmar.addEventListener('click', function () {
            if (!excluirPendente) return;
            var pend = excluirPendente;
            btnExcluirConfirmar.disabled = true;
            fetch('/app/consulta/meus-planos/' + pend.id + '/excluir', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(function (data) {
                btnExcluirConfirmar.disabled = false;
                if (data.success) {
                    if (pend.card) pend.card.remove();
                    atualizarContagemPlanosSalvos();
                    // Sem presets → volta o texto de vazio (a faixa de atalhos continua na tela).
                    if (listaPresets && !listaPresets.children.length) {
                        var vazio = document.getElementById('meus-planos-vazio');
                        if (vazio) vazio.classList.remove('hidden');
                        var legendaVazia = document.getElementById('meus-planos-legenda');
                        if (legendaVazia) legendaVazia.classList.add('hidden');
                    }
                    fecharConfirmExcluir();
                }
            }).catch(function () {
                btnExcluirConfirmar.disabled = false;
                mostrarAviso('Falha ao excluir o plano. Tente novamente.');
            });
        });

        // Salvar seleção atual como preset pessoal.
        var btnSalvar = document.getElementById('btn-salvar-plano');
        var salvarForm = document.getElementById('salvar-plano-form');
        var salvarNome = document.getElementById('salvar-plano-nome');
        if (btnSalvar) {
            btnSalvar.addEventListener('click', function () { salvarForm.classList.remove('hidden'); btnSalvar.classList.add('hidden'); salvarNome.focus(); });
            document.getElementById('salvar-plano-cancelar').addEventListener('click', function () { salvarForm.classList.add('hidden'); btnSalvar.classList.remove('hidden'); salvarNome.value = ''; });
            document.getElementById('salvar-plano-confirmar').addEventListener('click', function () {
                var nome = salvarNome.value.trim();
                var fontes = fontesMarcadas().map(function (cb) { return cb.value; });
                if (!nome || !fontes.length) { salvarNome.focus(); return; }
                if (excedeLimiteFontes(fontes.length)) return;
                fetch('/app/consulta/meus-planos', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ nome: nome, fontes: fontes })
                }).then(function (r) { return r.json(); }).then(function (data) {
                    if (!data.success) { mostrarAviso(data.error || data.message || 'Não foi possível salvar o plano.'); return; }
                    adicionarPresetCard(data.preset);
                    salvarForm.classList.add('hidden');
                    btnSalvar.classList.remove('hidden');
                    salvarNome.value = '';
                }).catch(function () { mostrarAviso('Falha de rede ao salvar o plano.'); });
            });
        }

        function atualizarContagemPlanosSalvos() {
            var contagem = container.querySelector('.modo-aba[data-modo="planos"] .modo-aba-contagem');
            if (contagem && listaPresets) contagem.textContent = String(listaPresets.children.length);
        }

        // Injeta o card do preset na aba própria (ou nos kits do fluxo tradicional), sem reload.
        function adicionarPresetCard(preset) {
            if (!listaPresets) return;
            var vazio = document.getElementById('meus-planos-vazio');
            if (vazio) vazio.classList.add('hidden'); // some o texto de vazio ao ter o 1º preset
            var legenda = document.getElementById('meus-planos-legenda');
            if (legenda) legenda.classList.remove('hidden');

            var plural = preset.fontes.length === 1 ? ' consulta' : ' consultas';
            var card = document.createElement('div');
            card.className = 'preset-pessoal kit-card relative flex';
            card.dataset.id = preset.id;
            card.dataset.fontes = JSON.stringify(preset.fontes);
            card.title = preset.nome + ' · ' + preset.fontes.length + plural + ' · ' + brl(preset.preco_total) + ' por alvo';

            var aplicar = document.createElement('button');
            aplicar.type = 'button';
            // Espelha o markup do blade (o card da aba, não a pílula antiga da faixa de atalhos).
            aplicar.className = 'preset-aplicar flex min-w-0 flex-1 flex-col text-left';
            aplicar.innerHTML = '<span class="flex w-full items-start gap-2.5">'
                + '<span class="plano-marca mt-0.5 flex h-[18px] w-[18px] flex-shrink-0 items-center justify-center rounded-full border border-gray-300">'
                + '<svg class="plano-check hidden h-2.5 w-2.5 text-white" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"></path></svg></span>'
                + '<span class="min-w-0 flex-1"><span class="kit-eyebrow">Plano salvo</span>'
                + '<span class="preset-nome kit-nome truncate"></span></span></span>'
                + '<span class="kit-rodape">'
                + '<span class="kit-contagem">' + preset.fontes.length + plural + '</span>'
                + '<span class="kit-preco"><strong class="font-mono text-[15px] font-bold text-gray-900">' + brl(preset.preco_total) + '</strong>'
                + '<span class="text-sm text-gray-500">/alvo</span></span></span>';
            aplicar.querySelector('.preset-nome').textContent = preset.nome;
            aplicar.addEventListener('click', function () { aplicarSelecao(preset.fontes); });

            var excluir = document.createElement('button');
            excluir.type = 'button';
            excluir.className = 'preset-excluir';
            excluir.title = 'Excluir plano';
            excluir.dataset.id = preset.id;
            excluir.textContent = '×';

            card.appendChild(aplicar);
            card.appendChild(excluir);
            listaPresets.appendChild(card);
            atualizarContagemPlanosSalvos();
            marcarPlanoAtivo();
            // Salvar acontece no rodapé, com o usuário no catálogo: sem trocar de aba o plano
            // recém-criado nasce numa tela que ele não está vendo, e a ação parece não ter feito
            // nada. A aba mostra o card com o nome que ele acabou de digitar.
            if (catalogo.mostrarModo) catalogo.mostrarModo(fluxoPorAlvo ? 'planos' : 'kits');
        }

        // Prefill de re-emissão (?fonte=&documento= → data-prefill server-resolved): marca as
        // fontes e adiciona o alvo, deixando o resumo pronto pro 1 clique em Executar.
        if (container.dataset.prefill) {
            try {
                var prefill = JSON.parse(container.dataset.prefill);
                // "Consultar novamente" de um lote: as fontes e os dados DAQUELE lote mandam. O
                // rascunho da sessão é da última consulta montada nesta aba — outra, talvez de
                // outro alvo — e trocaria a seleção do lote sem ninguém perceber.
                var reconsultaDoLote = prefill.reconsulta && prefill.reconsulta.lote_id ? prefill.reconsulta : null;
                var regiao = prefill.imovel || {};
                var cndRegional = !reconsultaDoLote && prefill.fontes?.length === 1 && UFS.indexOf(regiao.uf) !== -1
                    && (prefill.fontes[0] === 'cnd_estadual' || (prefill.fontes[0] === 'cnd_municipal' && regiao.municipio));
                if (fluxoPorAlvo && !reconsultaDoLote && !cndRegional) {
                    try {
                        var fontesSalvas = JSON.parse(sessionStorage.getItem(chaveRascunhoAlvos + ':fontes') || 'null');
                        if (Array.isArray(fontesSalvas)) prefill.fontes = fontesSalvas.filter(function (chave) { return typeof chave === 'string' && /^[a-z0-9_]+$/.test(chave); });
                    } catch (e) {}
                }
                // Entrada explícita da etapa Alvos; dados privados não vão na URL.
                var entradaInicial = null;
                if (fluxoPorAlvo) {
                    try {
                        var entradaSalva = JSON.parse(sessionStorage.getItem(chaveRascunhoAlvos + ':entrada') || 'null');
                        var camposEntrada = { registradores_matricula: 'imovel_matricula', registradores_certidao: 'imovel_matricula', titular_telefone: 'telefone', titular_email: 'email', confirmacao_veicular: 'placa' };
                        if (!cndRegional && entradaSalva && Date.now() - entradaSalva.em < 300000
                            && camposEntrada[entradaSalva.fonte] === entradaSalva.campo
                            && typeof entradaSalva.valor === 'string' && entradaSalva.valor.length <= 120
                            && (prefill.alvos || []).length === 1
                            && prefill.alvos[0].tipo + ':' + prefill.alvos[0].id === entradaSalva.ref) {
                            entradaInicial = entradaSalva;
                            prefill.fontes = [entradaInicial.fonte];
                        }
                        sessionStorage.removeItem(chaveRascunhoAlvos + ':entrada');
                    } catch (e) {}
                }
                // 🔴 `cb.disabled` é gate de VENDA, não decoração: fonte que entrou em manutenção
                // depois de o link ser gerado (alerta de vencimento, ?kit=, Busca de Bens) não pode
                // voltar marcada. Marcar por código ignora o `disabled`, e `fontesMarcadas()` casa
                // `:checked` sem `:not(:disabled)` — a fonte parada entraria na prévia de preço e
                // no payload do executar. Pior com o auto-avanço logo abaixo, que pularia o
                // catálogo e esconderia justamente o card com a tarja "Em manutenção".
                (prefill.fontes || []).forEach(function (chave) {
                    var cb = container.querySelector('input[name="fontes[]"][value="' + chave + '"]');
                    if (cb && !cb.disabled) cb.checked = true;
                });
                // Diz de onde veio a seleção: sem isto a tela parecia uma consulta nova qualquer,
                // e a UF trazida do lote (que pode ser a errada) passava sem ser conferida.
                if (reconsultaDoLote) {
                    var avisoReconsulta = document.createElement('div');
                    avisoReconsulta.setAttribute('role', 'status');
                    avisoReconsulta.setAttribute('data-aviso-reconsulta', '');
                    avisoReconsulta.className = 'mb-3 rounded border border-gray-200 bg-white px-3 py-2 text-sm leading-snug text-gray-700';
                    var textoReconsulta = document.createElement('p');
                    textoReconsulta.textContent = 'Refazendo a consulta #' + reconsultaDoLote.lote_id
                        + (reconsultaDoLote.criado_em ? ' de ' + reconsultaDoLote.criado_em : '')
                        + '. Os alvos, as fontes e os dados daquela consulta já vêm marcados. '
                        + 'Desmarque o que não precisa repetir e confira o lugar antes de executar.';
                    avisoReconsulta.appendChild(textoReconsulta);
                    var linkLoteOrigem = document.createElement('a');
                    linkLoteOrigem.href = '/app/consulta/lote/' + encodeURIComponent(reconsultaDoLote.lote_id);
                    linkLoteOrigem.setAttribute('data-link', '');
                    linkLoteOrigem.setAttribute('data-no-active', '');
                    linkLoteOrigem.className = 'mt-1 inline-block text-sm font-semibold underline underline-offset-2';
                    linkLoteOrigem.style.color = 'var(--ui-action)';
                    linkLoteOrigem.textContent = 'Ver a consulta #' + reconsultaDoLote.lote_id;
                    avisoReconsulta.appendChild(linkLoteOrigem);
                    (container.querySelector('[data-fontes-shell]') || container).prepend(avisoReconsulta);
                }
                if (entradaInicial) {
                    var fonteEntrada = container.querySelector('input[name="fontes[]"][value="' + entradaInicial.fonte + '"]');
                    if (fluxoPorAlvo && fonteEntrada && !fonteEntrada.disabled) {
                        atalhoPendente = { fonte: entradaInicial.fonte, campo: entradaInicial.campo, valor: entradaInicial.valor, ref: entradaInicial.ref, dadosAbertos: false };
                    }
                    if (!fonteEntrada || fonteEntrada.disabled) {
                        var avisoEntrada = document.createElement('p');
                        avisoEntrada.setAttribute('role', 'status');
                        avisoEntrada.className = 'text-sm text-gray-600';
                        avisoEntrada.textContent = 'A fonte desta busca está indisponível para sua conta no momento. Nenhuma consulta foi iniciada.';
                        container.prepend(avisoEntrada);
                    }
                }
                if (prefill.alvo && prefill.alvo.id) {
                    prefill.alvo.dadosPf = prefill.alvo.tipoPessoa === 'PF'
                        ? Object.assign({ nome: prefill.alvo.nome || '' }, prefill.alvo.dadosPf || {})
                        : {};
                    // Campos do imóvel vindos da Busca de Bens (matrícula, UF, município, nº do
                    // RI). O dossiê já imprimiu esses valores; sem trazê-los, o usuário redigita —
                    // e o cartório, que vai por ORDINAL, é onde o erro custa emolumento.
                    // Merge, não substituição: o `nome` do PF acima não pode ser perdido.
                    Object.keys(prefill.imovel || {}).forEach(function (campo) {
                        prefill.alvo.dadosPf[campo] = prefill.imovel[campo];
                    });
                    var chavePrefill = prefill.alvo.tipo + ':' + prefill.alvo.id;
                    alvos[chavePrefill] = prefill.alvo;
                    expandirUltimoAlvo(chavePrefill);
                }
                // `?alvo=participante:12,cliente:3` — a carteira inteira do "Monitorar esta
                // seleção" da tela do lote. A identidade durável vem do servidor; só os dados
                // ainda desconhecidos seguram na etapa de preenchimento.
                var dadosSalvos = reconsultaDoLote ? {} : dadosSalvosDoPiloto();
                (prefill.alvos || []).forEach(function (a) {
                    if (!a || !a.id || !a.tipo) return;
                    var chave = a.tipo + ':' + a.id;
                    if (alvos[chave]) return;
                    // CNPJ também traz dados do servidor: o lugar escolhido e os requisitos (ano,
                    // matrícula…) com que o lote refeito saiu. Fora da reconsulta chega vazio.
                    a.dadosPf = a.tipoPessoa === 'PF'
                        ? Object.assign({ nome: a.nome || '' }, a.dadosPf || {})
                        : Object.assign({}, a.dadosPf || {});
                    // Só campo da lista fechada volta, mesmo que o storage tenha sido mexido à mão.
                    var salvoDoAlvo = dadosSalvos[chave] || {};
                    if (Array.isArray(salvoDoAlvo.cnd_estadual_ufs)) a.dadosPf.cnd_estadual_ufs = salvoDoAlvo.cnd_estadual_ufs.filter(function (uf) { return UFS.indexOf(uf) !== -1; });
                    CAMPOS_RASCUNHO.forEach(function (campo) {
                        if (typeof salvoDoAlvo[campo] === 'string' && salvoDoAlvo[campo].length <= 120) a.dadosPf[campo] = salvoDoAlvo[campo];
                    });
                    if (entradaInicial && entradaInicial.ref === chave) {
                        a.dadosPf[entradaInicial.campo] = entradaInicial.valor;
                    }
                    alvos[chave] = a;
                });

                // A região escolhida na ficha prevalece sobre o rascunho de um único alvo.
                var refs = Object.keys(alvos);
                if (refs.length === 1 && cndRegional) {
                    var dadosCnd = alvos[refs[0]].dadosPf;
                    if (prefill.fontes[0] === 'cnd_estadual') {
                        dadosCnd.uf = regiao.uf;
                        dadosCnd.cnd_estadual_ufs = [regiao.uf];
                    } else if (prefill.fontes[0] === 'cnd_municipal' && regiao.municipio) {
                        dadosCnd.uf = regiao.uf;
                        dadosCnd.municipio = regiao.municipio;
                    }
                }

                // `?frequencia=mensal` — quem chegou pelo "Monitorar esta seleção" da tela do
                // lote já decidiu repetir. O servidor só passa chave válida (e nunca `uma_vez`
                // por engano); o radio pode estar desabilitado pelo teto do plano, e aí a escolha
                // simplesmente não vale.
                if ((!fluxoPorAlvo || monitoramentoPorAlvo) && prefill.frequencia) {
                    var radioFreq = container.querySelector('input[name="consulta-frequencia"][value="' + prefill.frequencia + '"]');
                    if (radioFreq && !radioFreq.disabled) radioFreq.checked = true;
                }
            } catch (e) { /* prefill inválido: tela abre limpa */ }

            // Abre no passo mais adiantado que o gate permitir: com fonte e alvo já resolvidos pelo
            // servidor (alerta de vencimento, Busca de Bens, ?kit=), parar no catálogo obrigaria o
            // usuário a refazer o caminho que o link já andou. Falta de campo obrigatório segura no
            // passo 2, que é onde o campo mora.
            for (var etapaPrefill = 2; !fluxoPorAlvo && etapaPrefill <= 3; etapaPrefill++) {
                if (bloqueioDaEtapa(etapaPrefill) === '') etapaAtual = etapaPrefill;
            }
            container.dataset.etapa = String(etapaAtual);
        }

        var retornoPagamento = window.__consultaRetornoPagamento;
        if (retornoPagamento && retornoPagamento.chave === chaveRascunhoAlvos
            && retornoPagamento.origem === window.location.pathname + window.location.search
            && Date.now() - retornoPagamento.em < 30 * 60 * 1000) {
            Object.keys(alvos).forEach(function (ref) { delete alvos[ref]; });
            Object.keys(retornoPagamento.alvos).forEach(function (ref) { alvos[ref] = retornoPagamento.alvos[ref]; });
            container.querySelectorAll('input[name="fontes[]"]').forEach(function (cb) {
                cb.checked = !cb.disabled && retornoPagamento.fontes.indexOf(cb.value) !== -1;
            });
            var finalidadeRetorno = document.getElementById('fontes-sensivel-finalidade');
            if (finalidadeRetorno) {
                finalidadeRetorno.value = retornoPagamento.finalidade;
                if (window.campoMotivo) window.campoMotivo.atualizar(finalidadeRetorno);
            }
            container.querySelectorAll('input[name="consulta-frequencia"]').forEach(function (radio) {
                radio.checked = !radio.disabled && radio.value === retornoPagamento.frequencia;
            });
            etapaAtual = retornoPagamento.etapa;
            container.dataset.etapa = String(etapaAtual);
            atalhoPendente = null; // Retornar nunca deve iniciar consulta nem abrir confirmação sozinho.
        }
        window.__consultaRetornoPagamento = null;
        clearTimeout(window.__consultaRetornoPagamentoTimer);

        // Trocar a frequência não mexe em fonte nem em alvo, então não passa por `sincronizar`:
        // só o cartão de preço muda (o segundo número, os avisos e o rótulo do botão).
        Array.prototype.slice.call(container.querySelectorAll('input[name="consulta-frequencia"]'))
            .forEach(function (radio) {
                radio.addEventListener('change', function () {
                    atualizarRecorrencia();
                    // ...e o resumo do passo 3 na trilha, que é onde a escolha fica visível depois
                    // de o usuário rolar a página ou voltar para a etapa 1.
                    atualizarEtapas();
                });
            });

        if (fluxoPorAlvo) {
            var finalidadeSlot = document.getElementById('cfa-finalidade-modal');
            var finalidadeBloco = document.getElementById('fontes-sensivel-bloco');
            if (finalidadeSlot && finalidadeBloco) finalidadeSlot.appendChild(finalidadeBloco);
        }
        var conferirPiloto = document.getElementById('cfa-conferir-resumo');
        if (conferirPiloto) conferirPiloto.addEventListener('click', function () {
            document.getElementById('cfa-revisao').open = true;
            rolarPara(document.getElementById('etapa-revisao'));
        });
        var recotarPiloto = document.getElementById('cfa-recotar');
        if (recotarPiloto) recotarPiloto.addEventListener('click', atualizarResumo);

        btnExecutar.addEventListener('click', function () {
            // Antes das pendências e do Pix: pagar para depois ouvir que a seleção não passa
            // seria a pior ordem possível.
            if (!btnExecutar.dataset.ocupado && excedeLimiteFontes(fontesMarcadas().length)) return;
            if (fluxoPorAlvo && !btnExecutar.dataset.ocupado && quantidadeDadosPendentes()) {
                // Antes de abrir: a janela já nasce sabendo que o último botão dela consulta.
                consultarAoConcluir = true;
                abrirPendenciasPiloto();
                if (!alvoNoModal) consultarAoConcluir = false;
                return;
            }
            if (fluxoPorAlvo && !btnExecutar.dataset.ocupado && !btnExecutar.disabled
                && pixPrimeiraConsultaDisponivel(0, bloqueioDaEtapa(3))) {
                abrirPixPrimeiraConsulta(cotacaoPiloto.pix);
                return;
            }
            if (btnExecutar.dataset.ocupado || (fluxoPorAlvo && (btnExecutar.disabled || cotacaoPiloto.estado !== 'confirmada'))) return;
            var fontes = fontesMarcadas().map(function (cb) { return cb.value; });
            var alvosPayload = montarAlvosPayload();
            var participanteIds = alvosPayload.participanteIds;
            var clienteIds = alvosPayload.clienteIds;
            var dadosPf = alvosPayload.dadosPf;
            if (!fontes.length || (!participanteIds.length && !clienteIds.length) || !dadosPfCompletos() || (fluxoPorAlvo && bloqueioDaEtapa(3) !== '')) return;

            var motivos = fluxoPorAlvo ? motivosConfirmacao() : [];
            if (motivos.length) {
                abrirConfirmacao(motivos, function () { enviarConsulta(fontes, participanteIds, clienteIds, dadosPf); });
                return;
            }
            enviarConsulta(fontes, participanteIds, clienteIds, dadosPf);
        });

        // ============ Pix da primeira consulta (20/11/2026) ============
        //
        // Conta que nunca depositou paga no Pix o que falta para ESTE lote (piso R$ 5), em vez do
        // depósito mínimo da recarga. O QR é o mesmo depósito avulso do Asaas (`/app/pagamento/asaas`,
        // `primeira_consulta`); quando o saldo entra, a cotação refaz e a consulta dispara sozinha.
        // Fechar a janela antes não perde nada: o pagamento vira saldo e o botão volta a "Consultar".
        // O Pix tem piso de R$ 5: quando a consulta custa menos, a tela diz para onde vai a diferença.
        function mensagemPixPrimeiraConsulta(valor, total, saldo) {
            var sobra = Math.round((valor - (total - saldo)) * 100) / 100;
            return 'Primeira consulta, sem depósito mínimo: pague ' + brl(valor) + ' no Pix'
                + (sobra > 0.009 ? ' (mínimo do Pix). ' + brl(sobra) + ' ficam de saldo na sua conta.' : '.');
        }

        function pixPrimeiraConsultaDisponivel(pendencias, bloqueio) {
            return !pendencias && !bloqueio && cotacaoPiloto.estado === 'bloqueada'
                && Number(cotacaoPiloto.pix) > 0 && !monitoramentoPorAlvo;
        }

        function abrirPixPrimeiraConsulta(valor) {
            if (!window.PixPrimeiraConsulta) return;
            window.PixPrimeiraConsulta.abrir(valor, function () { executarAposPix = true; atualizarResumo(); });
        }

        // ============ Confirmação condicional do piloto ============
        //
        // O total confirmado pelo servidor já está no rodapé ANTES de o botão liberar — ele é a
        // confirmação do caso comum (81% dos lotes têm 1 alvo). Modal em todo clique ensinaria a
        // fechar sem ler. Pede confirmação só quando errar custa caro; limites no data-* vindos de
        // config/consulta_alvo.php. Não é regra de cobrança: o `/executar` decide preço e saldo.
        var confirmarModal = document.getElementById('cfa-confirmar-modal');
        var aoConfirmar = null;

        function limiteConfirmacao(nome, padrao) {
            var v = parseFloat(container.dataset[nome]);
            return Number.isFinite(v) ? v : padrao;
        }

        function execucoesPrevistas() {
            var resumo = cotacaoPiloto.fontesResumo || [];
            if (resumo.length) {
                return resumo.reduce(function (t, f) { return t + (Number(f.aplicaveis) || 0); }, 0);
            }
            return fontesMarcadas().length * Object.keys(alvos).length;
        }

        function fontesRepasseMarcadas() {
            return fontesMarcadas().filter(function (cb) { return cb.dataset.precoAPartirDe === '1'; });
        }

        function motivosConfirmacao() {
            if (!confirmarModal) return [];
            var motivos = [];
            resumoCndUfs.forEach(function (r) { motivos.push({ tipo: 'cnd_ufs', uf: r.uf,
                texto: (r.uf === 'outras' ? 'Demais fontes' : 'CND ' + r.uf) + ': '
                    + (!r.executa ? 'indisponível, sem cobrança. ' + r.exclusoes.join(' ') : brl(r.total) + (r.cota ? ', ' + r.cota + ' na cota' : ''))
            }); });
            var total = Number(cotacaoPiloto.total) || 0;
            var saldo = cotacaoPiloto.saldo;
            var repasse = fontesRepasseMarcadas();

            if (repasse.length) {
                var nomes = repasse.map(function (cb) { return cb.dataset.nome || cb.value; }).join(', ');
                motivos.push({ tipo: 'repasse', texto: nomes + ' inclui taxa de cartório. Depois do pedido ela não é devolvida, mesmo com dado errado.' });
            }
            var valorMin = limiteConfirmacao('confirmarValor', 50);
            if (valorMin > 0 && total >= valorMin) {
                motivos.push({ tipo: 'valor', texto: 'O total passa de ' + brl(valorMin) + '.' });
            }
            var fracao = limiteConfirmacao('confirmarFracaoSaldo', 0.5);
            if (fracao > 0 && saldo != null && saldo > 0 && total >= saldo * fracao) {
                motivos.push({ tipo: 'saldo', texto: 'Esta consulta usa ' + Math.round(total / saldo * 100) + '% do seu saldo.' });
            }
            var execMin = limiteConfirmacao('confirmarExecucoes', 20);
            var execucoes = execucoesPrevistas();
            if (execMin > 0 && execucoes >= execMin) {
                var nAlvos = Object.keys(alvos).length;
                var nFontes = fontesMarcadas().length;
                motivos.push({ tipo: 'volume', texto: nAlvos + (nAlvos === 1 ? ' alvo' : ' alvos') + ' e ' + nFontes
                    + (nFontes === 1 ? ' fonte' : ' fontes') + ' somam ' + execucoes + ' consultas.' });
            }
            return motivos;
        }

        function pintarCartorioConfirmacao(temRepasse) {
            var caixa = document.getElementById('cfa-confirmar-cartorio');
            var lista = document.getElementById('cfa-confirmar-cartorio-lista');
            if (!caixa || !lista) return;
            var itens = [];
            if (temRepasse) {
                Object.keys(alvos).forEach(function (chave) {
                    var a = alvos[chave];
                    var d = a.dadosPf || {};
                    if (!d.imovel_matricula && !d.imovel_cartorio) return;
                    var li = document.createElement('li');
                    li.className = 'px-3 py-2 text-sm leading-snug';
                    var nome = document.createElement('span');
                    nome.className = 'block font-medium text-gray-900';
                    nome.textContent = (d.nome || a.nome || a.documento || '');
                    var det = document.createElement('span');
                    det.className = 'block text-gray-600';
                    det.textContent = 'Matrícula ' + (d.imovel_matricula || '-') + ' · ' + (d.imovel_cartorio || '-')
                        + ' · ' + (d.imovel_municipio || '-') + '/' + (d.imovel_uf || '-');
                    li.append(nome, det);
                    itens.push(li);
                });
            }
            lista.replaceChildren.apply(lista, itens);
            caixa.classList.toggle('hidden', !itens.length);
        }

        function abrirConfirmacao(motivos, callback) {
            aoConfirmar = callback;
            var ul = document.getElementById('cfa-confirmar-motivos');
            ul.replaceChildren.apply(ul, motivos.map(function (m) {
                var li = document.createElement('li');
                li.className = 'flex gap-2';
                var marca = document.createElement('span');
                marca.setAttribute('aria-hidden', 'true');
                marca.className = 'mt-2 h-1.5 w-1.5 flex-shrink-0 rounded-full';
                marca.style.backgroundColor = m.tipo === 'repasse' ? 'var(--ui-tint-amber-text)' : 'var(--ui-action)';
                if (m.uf && m.uf !== 'outras') {
                    var estados = {};
                    try { estados = JSON.parse(document.getElementById('cnd-estados-marcas').textContent); } catch (e) {}
                    if (estados[m.uf] && estados[m.uf].logo) {
                        marca.className = 'cnd-ufs__marca'; marca.style.backgroundColor = '#ffffff';
                        var logo = document.createElement('img'); logo.alt = '';
                        logo.src = '/' + estados[m.uf].logo.replace(/^\/+/, ''); marca.appendChild(logo);
                        li.style.alignItems = 'center';
                    }
                }
                var texto = document.createElement('span');
                texto.textContent = m.texto;
                li.append(marca, texto);
                return li;
            }));
            pintarCartorioConfirmacao(motivos.some(function (m) { return m.tipo === 'repasse'; }));
            var total = Number(cotacaoPiloto.total) || 0;
            document.getElementById('cfa-confirmar-total').textContent = brl(total);
            document.getElementById('cfa-confirmar-saldo').textContent = cotacaoPiloto.saldo != null
                ? brl(cotacaoPiloto.saldo - total) : '-';
            confirmarModal.classList.remove('hidden');
            var ok = document.getElementById('cfa-confirmar-ok');
            ok.disabled = false;
            ok.focus();
        }

        function fecharConfirmacao() {
            if (!confirmarModal) return;
            confirmarModal.classList.add('hidden');
            aoConfirmar = null;
            btnExecutar.focus();
        }

        if (confirmarModal) {
            document.getElementById('cfa-confirmar-backdrop').addEventListener('click', fecharConfirmacao);
            document.getElementById('cfa-confirmar-voltar').addEventListener('click', fecharConfirmacao);
            document.getElementById('cfa-confirmar-ok').addEventListener('click', function () {
                var cb = aoConfirmar;
                // Desliga antes de enviar: dois cliques no Confirmar não podem virar dois lotes.
                this.disabled = true;
                confirmarModal.classList.add('hidden');
                aoConfirmar = null;
                if (cb) cb();
            });
            var escConfirmar = function (e) {
                if (e.key === 'Escape' && !confirmarModal.classList.contains('hidden')) {
                    e.stopPropagation();
                    fecharConfirmacao();
                }
            };
            document.addEventListener('keydown', escConfirmar, true);
            window._cleanupFunctions = window._cleanupFunctions || {};
            window._cleanupFunctions.consultaFontesConfirmar = function () {
                document.removeEventListener('keydown', escConfirmar, true);
            };
        }

        function enviarConsulta(fontes, participanteIds, clienteIds, dadosPf) {
            // O saldo ou a seleção podem ter mudado com o modal aberto (cotação refeita).
            if (btnExecutar.dataset.ocupado || (fluxoPorAlvo && cotacaoPiloto.estado !== 'confirmada')) return;
            btnExecutar.disabled = true;
            // `ocupado` trava o rótulo: sem ele, um `atualizarRecorrencia` disparado no meio do
            // envio (resposta atrasada do calcular-custo) reescreveria "Iniciando…" com o texto
            // do botão parado.
            btnExecutar.dataset.ocupado = '1';
            // O rótulo do envio sobrescreve o do piloto: esquecer o último faz o
            // `atualizarAcaoPiloto` redesenhar quando o envio terminar.
            delete btnExecutar.dataset.rotulo;
            definirBotaoProcessando(btnExecutar, true, 'Iniciando…');

            // Fonte de repasse confere a tabela do cartório antes de cobrar, e isso é uma cascata
            // no portal do ONR. Com o cache quente sai na hora; frio, passa de 5 s. Trocar o texto
            // do botão é o que separa "está conferindo" de "travou" — sem isso o usuário clica de
            // novo, e clique repetido numa tela de cobrança é a última coisa que se quer.
            var avisoDemora = setTimeout(function () {
                definirBotaoProcessando(btnExecutar, true, 'Conferindo o cartório…');
            }, 1200);

            fetch('/app/consulta/nova/fontes/executar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    participante_ids: participanteIds,
                    cliente_ids: clienteIds,
                    fontes: fontes,
                    dados_pf: dadosPf,
                    finalidade_sensivel: (function () {
                        var ta = document.getElementById('fontes-sensivel-finalidade');
                        return temSensivelMarcada() && ta ? ta.value.trim() : '';
                    })(),
                    // `uma_vez` = consulta avulsa de sempre; qualquer outra contrata a repetição
                    // no MESMO POST (pipeline única, F2 de 2026-08-17).
                    frequencia: frequenciaEscolhida(),
                    fluxo: monitoramentoPorAlvo ? 'monitoramento' : (fluxoPorAlvo ? 'alvos' : (container.dataset.modoMonitoramento === '1' ? 'monitoramento' : null)),
                    total_confirmado: resumoCndUfs.length || (franquiaCelulasCobertas > 0
                        && cotacaoPiloto.estado === 'confirmada' && frequenciaEscolhida() === 'uma_vez')
                        ? cotacaoPiloto.totalLote : null,
                    tab_id: consultaTabId
                })
            }).then(function (r) { return r.json().then(function (data) { return { ok: r.ok, data: data }; }); })
                .then(function (res) {
                    clearTimeout(avisoDemora);
                    if (res.ok && res.data.success && res.data.redirect_url) {
                        // Busca processual nacional que não iniciou em algum alvo (nada cobrado nele).
                        if (res.data.aviso && typeof window.showToast === 'function') {
                            window.showToast(esc(res.data.aviso), 'warning', 8000);
                        }
                        if (fluxoPorAlvo) {
                            // Remove os listeners ANTES: o `pagehide` do redirect regravaria os dados.
                            if (window._cleanupFunctions && window._cleanupFunctions.consultaFontesRascunhoDados) {
                                window.removeEventListener('pagehide', guardarAoSair);
                                document.removeEventListener('visibilitychange', guardarAoOcultar);
                                delete window._cleanupFunctions.consultaFontesRascunhoDados;
                            }
                            try { sessionStorage.removeItem(chaveRascunhoAlvos); sessionStorage.removeItem(chaveRascunhoAlvos + ':fontes'); sessionStorage.removeItem(chaveRascunhoAlvos + ':dados'); } catch (e) {}
                        }
                        if (typeof window.navigateTo === 'function') {
                            // Mantém o shell e usa a entrada suave do SPA. O lote posiciona
                            // a rolagem quando o canvas de acompanhamento estiver montado.
                            return window.navigateTo(res.data.redirect_url);
                        }
                        window.location.href = res.data.redirect_url;
                        return;
                    }
                    if (res.data && res.data.preconsulta_invalida) {
                        invalidarPreconsultasCpfDaAba();
                        delete btnExecutar.dataset.ocupado;
                        definirBotaoProcessando(btnExecutar, false);
                        mostrarAviso('O crédito da consulta de CPF expirou ou já foi usado. O total foi recalculado; revise-o antes de executar novamente.');
                        sincronizar();
                        return;
                    }
                    // `message` no meio: o `$request->validate()` do executar devolve 422 sem a
                    // chave `error`, e cair direto no texto genérico esconde qual campo o servidor
                    // recusou — este é agora o ÚNICO lugar onde o usuário fica sabendo, já que o
                    // calcular-custo não trava mais o botão.
                    mostrarAviso(res.data.error || res.data.message || 'Não foi possível iniciar a consulta.');
                    delete btnExecutar.dataset.ocupado;
                    definirBotaoProcessando(btnExecutar, false);
                    atualizarResumo();
                })
                .catch(function () {
                    clearTimeout(avisoDemora);
                    mostrarAviso('Falha de rede ao iniciar a consulta. Tente novamente.');
                    delete btnExecutar.dataset.ocupado;
                    definirBotaoProcessando(btnExecutar, false);
                    atualizarResumo();
                });
        }

        sincronizar();
    };

    // Carga direta (full page load) — no SPA o inline script da view chama initConsultaFontes.
    if (document.readyState !== 'loading') {
        window.initConsultaFontes();
    } else {
        document.addEventListener('DOMContentLoaded', window.initConsultaFontes);
    }
})();

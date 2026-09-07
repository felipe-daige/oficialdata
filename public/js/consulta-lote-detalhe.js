(function() {
    'use strict';

    function parseEtapas(raw) {
        if (!raw) return [];

        try {
            var parsed = JSON.parse(raw);
            return Array.isArray(parsed) ? parsed : [];
        } catch (_) {
            return [];
        }
    }

    function normalizarEtapa(valor) {
        var etapa = parseInt(valor, 10);
        if (isNaN(etapa) || etapa < 0) return null;
        return etapa;
    }

    function getSequenciaEtapas(etapas) {
        return (Array.isArray(etapas) ? etapas : []).reduce(function(lista, etapa) {
            var numero = normalizarEtapa(etapa && etapa.numero);
            if (numero !== null) {
                lista.push(numero);
            }
            return lista;
        }, []);
    }

    function getEtapaPosicaoNaSequencia(etapa, sequencia) {
        var numero = normalizarEtapa(etapa);
        if (numero === null) return null;

        var posicao = sequencia.indexOf(numero);
        if (posicao !== -1) {
            return posicao;
        }

        if (sequencia.length && numero > 0) {
            var positivos = sequencia.filter(function(item) { return item > 0; });
            if (positivos.length) {
                var ultimaEtapaPositiva = positivos[positivos.length - 1];
                if (numero > ultimaEtapaPositiva) {
                    return sequencia.indexOf(ultimaEtapaPositiva);
                }
            }
        }

        return numero === 0 ? 999999 : numero;
    }

    function getEtapaAnteriorNaSequencia(etapa, sequencia) {
        var numero = normalizarEtapa(etapa);
        if (numero === null) return null;

        var posicao = sequencia.indexOf(numero);
        if (posicao > 0) {
            return sequencia[posicao - 1];
        }

        if (numero > 1) {
            return numero - 1;
        }

        return null;
    }

    // Texto padrão do slot `detalhe` — o mesmo que o servidor já grava no `<x-progresso-card>`
    // (Blade), repetido aqui porque `resolveDetalhe` precisa dele como "não tenho nada de novo
    // para dizer", inclusive para RESTAURAR depois que uma origem lenta deixa de ser a atual.
    var DETALHE_PADRAO = 'Consultamos as fontes oficiais em tempo real — alguns órgãos podem levar alguns segundos.';

    function initConsultaLoteDetalhe() {
        var root = document.getElementById('consulta-lote-detalhe-root');
        if (!root) return;
        if (root.dataset.initialized === '1') return;
        root.dataset.initialized = '1';

        var etapas = parseEtapas(root.dataset.etapas);
        var sequenciaEtapas = getSequenciaEtapas(etapas);
        var statusInicial = String(root.dataset.status || 'pendente');
        var tabId = root.dataset.tabId || '';
        var streamUrl = root.dataset.streamUrl || '';
        var statusUrl = root.dataset.statusUrl || '';
        var resultadosUrl = root.dataset.resultadosUrl || '';
        var detailUrl = root.dataset.detailUrl || window.location.pathname;
        var awaitResult = root.dataset.awaitResult === '1';
        // Epoch (segundos) do início do lote — base do "restam Xs" do contador. Vindo do servidor,
        // o tempo decorrido fica correto mesmo se a página for recarregada no meio do processamento.
        var iniciadoEm = parseInt(root.dataset.iniciadoEm, 10);

        // O cartão de espera é o <x-progresso-card> do design system (`prefixo="consulta-lote"`);
        // este arquivo não conhece mais os ids dele. `ligar()` devolve null quando o cartão não
        // está na página (lote finalizado sem retry pendente) — todo uso abaixo é guardado.
        // Spec: docs/plataforma/design-system/progresso-card.md
        var cartao = window.ProgressoCard ? window.ProgressoCard.ligar('consulta-lote-card') : null;

        var state = {
            eventSource: null,
            statusPollHandle: null,
            resultsPollHandle: null,
            ultimaEtapaConcluida: null,
            progressoAtual: statusInicial === 'finalizado' ? 100 : 0,
            mensagemAtual: '',
            // Espelha exatamente a regra do aviso de origem lenta (era `updateAvisoLento`): a
            // AUSÊNCIA do campo numa mensagem não é notícia de que a demora acabou, é só uma
            // mensagem que não fala de fonte nenhuma (ex.: o polling de status do lote, que não
            // carrega fonte_lenta). Sem isto o aviso piscava a cada tique do polling.
            avisoLentoFonte: null,
        };

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaLoteDetalhe = function() {
            if (state.eventSource) {
                try { state.eventSource.close(); } catch (_) {}
                state.eventSource = null;
            }

            if (state.statusPollHandle) {
                clearTimeout(state.statusPollHandle);
                state.statusPollHandle = null;
            }

            if (state.resultsPollHandle) {
                clearTimeout(state.resultsPollHandle);
                state.resultsPollHandle = null;
            }
        };

        function closeEventSource() {
            if (!state.eventSource) return;

            try { state.eventSource.close(); } catch (_) {}
            state.eventSource = null;
        }

        function stopStatusPolling() {
            if (!state.statusPollHandle) return;
            clearTimeout(state.statusPollHandle);
            state.statusPollHandle = null;
        }

        function stopResultsPolling() {
            if (!state.resultsPollHandle) return;
            clearTimeout(state.resultsPollHandle);
            state.resultsPollHandle = null;
        }

        function resolveProgressMessage(snapshot, fallback) {
            if (snapshot && snapshot.mensagem) return snapshot.mensagem;
            if (snapshot && snapshot.etapa_label) return snapshot.etapa_label;
            if (state.mensagemAtual) return state.mensagemAtual;
            return fallback || '';
        }

        function resolveProgressPercent(snapshot, fallback) {
            if (snapshot && snapshot.status === 'concluido') return 100;
            if (snapshot && snapshot.progresso !== null && snapshot.progresso !== undefined && snapshot.progresso !== '') {
                return snapshot.progresso;
            }
            return state.progressoAtual !== null && state.progressoAtual !== undefined
                ? state.progressoAtual
                : (fallback || 0);
        }

        function atualizarUltimaEtapaConcluida(valor) {
            var etapa = normalizarEtapa(valor);
            if (etapa === null) return state.ultimaEtapaConcluida;

            var atualPosicao = getEtapaPosicaoNaSequencia(state.ultimaEtapaConcluida, sequenciaEtapas);
            var novaPosicao = getEtapaPosicaoNaSequencia(etapa, sequenciaEtapas);

            if (state.ultimaEtapaConcluida === null || (novaPosicao !== null && novaPosicao > atualPosicao)) {
                state.ultimaEtapaConcluida = etapa;
            }

            return state.ultimaEtapaConcluida;
        }

        function inferirUltimaEtapaConcluida(snapshot) {
            var etapaExplicita = normalizarEtapa(snapshot.ultima_etapa_concluida);
            if (etapaExplicita !== null) {
                return atualizarUltimaEtapaConcluida(etapaExplicita);
            }

            var etapaAtual = normalizarEtapa(snapshot.etapa);
            var totalEtapas = normalizarEtapa(snapshot.total_etapas);

            if (snapshot.status === 'concluido' && etapaAtual !== null) {
                return atualizarUltimaEtapaConcluida(etapaAtual);
            }

            if (snapshot.status === 'finalizado') {
                var etapaFinal = etapaAtual !== null ? etapaAtual : totalEtapas;
                if (etapaFinal !== null) {
                    return atualizarUltimaEtapaConcluida(etapaFinal);
                }

                return state.ultimaEtapaConcluida;
            }

            if ((snapshot.status === 'processando' || snapshot.status === 'erro') && etapaAtual !== null) {
                var etapaAnterior = etapaAtual === 0
                    ? (totalEtapas !== null ? totalEtapas : getEtapaAnteriorNaSequencia(etapaAtual, sequenciaEtapas))
                    : getEtapaAnteriorNaSequencia(etapaAtual, sequenciaEtapas);

                if (etapaAnterior !== null) {
                    return atualizarUltimaEtapaConcluida(etapaAnterior);
                }
            }

            return state.ultimaEtapaConcluida;
        }

        /**
         * Unidades do cartão = os GRUPOS de etapa (2 a 5, do seeder — `data-etapas`), não a fonte
         * individual. O grupo é conhecido por completo desde o load da página (numero+label fixos);
         * a fonte individual só é conhecida uma a uma, conforme o stream avança, e nunca com a
         * lista completa — não dá para desenhar "espera" num item cujo nome ainda não chegou. Por
         * isso é o grupo, não a fonte, que sustenta os 3 estados do chip (pronto/agora/espera).
         */
        function computeUnidades(snapshot) {
            if (!Array.isArray(etapas) || etapas.length < 2) return null;

            var etapaAtual = normalizarEtapa(snapshot.etapa);
            var ultimaEtapaConcluida = inferirUltimaEtapaConcluida(snapshot);
            var etapaAtualPosicao = getEtapaPosicaoNaSequencia(etapaAtual, sequenciaEtapas);
            var ultimaEtapaPosicao = getEtapaPosicaoNaSequencia(ultimaEtapaConcluida, sequenciaEtapas);

            return etapas.map(function(etapa) {
                var numero = normalizarEtapa(etapa && etapa.numero);
                var posicao = getEtapaPosicaoNaSequencia(numero, sequenciaEtapas);
                var estado = 'espera';

                if (snapshot.status === 'finalizado') {
                    estado = 'pronto';
                } else if (ultimaEtapaPosicao !== null && posicao !== null && posicao <= ultimaEtapaPosicao) {
                    estado = 'pronto';
                } else if (etapaAtualPosicao !== null && posicao === etapaAtualPosicao) {
                    estado = 'agora';
                }

                var label = (etapa && etapa.label) || ('Etapa ' + numero);

                return { sigla: label, nome: label, estado: estado };
            });
        }

        /**
         * `X de Y fontes`, no grão FINO (a fonte, não o grupo) — fonte_indice/fonte_total contam
         * todas as fontes do alvo, atravessando os grupos. Sem `decorrido`: o payload não traz
         * idade da fonte, e o cartão só estima "restam" a partir dele — usar `iniciadoEm` (o
         * início do LOTE) daria um "restam" contando tempo de fontes que já passaram.
         *
         * `undefined` (não `null`) quando esta mensagem não fala de fonte nenhuma: é o caso do
         * polling de status do lote, que reflete o LOTE, não o progresso fino da fonte — `null`
         * apagaria o contador da última fonte real vista pelo SSE.
         */
        function computeContador(snapshot) {
            var indice = snapshot ? normalizarEtapa(snapshot.fonte_indice) : null;
            if (indice === null) return undefined;

            var total = snapshot ? normalizarEtapa(snapshot.fonte_total) : null;
            if (!total) return undefined;

            return {
                feitos: indice,
                total: total,
                unidade: 'fontes',
                decorrido: Number.isFinite(iniciadoEm) && iniciadoEm > 0
                    ? Math.max(0, Math.floor(Date.now() / 1000) - iniciadoEm)
                    : 0,
            };
        }

        /**
         * Aviso de origem lenta como DETALHE do cartão (não uma caixa âmbar própria: o cartão já é
         * âmbar enquanto roda). Porta a regra exata do antigo `updateAvisoLento`: ausência do campo
         * é falta de informação (ex.: o polling de status, que não carrega fonte alguma), não
         * notícia de que a demora acabou — senão o texto piscava a cada tique do polling.
         */
        function resolveDetalhe(snapshot) {
            if (snapshot && snapshot.fonte_lenta && snapshot.fonte_aviso_lento) {
                state.avisoLentoFonte = snapshot.fonte_nome || true;

                var fonte = snapshot.fonte_nome ? String(snapshot.fonte_nome) + ': ' : '';
                return '⏳ ' + fonte + String(snapshot.fonte_aviso_lento)
                    + '. Estamos aguardando o órgão oficial — não feche a página.';
            }

            if (!snapshot || !snapshot.fonte_nome) return state.detalheAtual || DETALHE_PADRAO;

            // Mesma fonte, sem o campo agora: ainda esperando ela, o aviso continua valendo.
            if (state.avisoLentoFonte && state.avisoLentoFonte === snapshot.fonte_nome) {
                return state.detalheAtual || DETALHE_PADRAO;
            }

            // Fonte diferente e rápida: a anterior perdeu validade.
            state.avisoLentoFonte = null;
            return DETALHE_PADRAO;
        }

        function scheduleReload(delayMs) {
            stopStatusPolling();
            stopResultsPolling();
            closeEventSource();

            window.setTimeout(function() {
                if (typeof window.navigateTo === 'function') {
                    window.navigateTo(detailUrl, { updateHistory: false });
                    return;
                }

                window.location.href = detailUrl;
            }, delayMs);
        }

        async function resultsReady() {
            if (!resultadosUrl) return false;

            try {
                var response = await fetch(resultadosUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                var data = await response.json().catch(function() { return {}; });
                return response.ok && data.success && Number(data.total || 0) > 0;
            } catch (_) {
                return false;
            }
        }

        async function pollResultsReadiness() {
            stopResultsPolling();

            var ready = await resultsReady();
            if (ready) {
                scheduleReload(250);
                return;
            }

            state.resultsPollHandle = window.setTimeout(pollResultsReadiness, 3000);
        }

        function handleSnapshot(snapshot) {
            if (!snapshot || typeof snapshot !== 'object') return;

            if (snapshot.status === 'finalizado') {
                if (cartao) {
                    cartao.concluir({
                        frase: 'Consulta concluída.',
                        detalhe: 'Carregando o resultado consolidado…',
                        unidades: computeUnidades(snapshot),
                    });
                }
                pollResultsReadiness();
                return;
            }

            if (snapshot.status === 'erro' || snapshot.status === 'timeout') {
                if (cartao) {
                    cartao.falhar({
                        frase: snapshot.error_message || resolveProgressMessage(snapshot, 'Erro no processamento.'),
                        detalhe: 'A página vai atualizar automaticamente.',
                        unidades: computeUnidades(snapshot),
                    });
                }
                scheduleReload(500);
                return;
            }

            var percentual = resolveProgressPercent(snapshot);
            state.progressoAtual = Math.max(0, Math.min(100, Number(percentual) || 0));

            var frase = resolveProgressMessage(snapshot, 'Processando...');
            state.mensagemAtual = frase;
            state.detalheAtual = resolveDetalhe(snapshot);

            if (cartao) {
                cartao.atualizar({
                    frase: frase,
                    detalhe: state.detalheAtual,
                    fracao: state.progressoAtual / 100,
                    contador: computeContador(snapshot),
                    unidades: computeUnidades(snapshot),
                });
            }
        }

        function scheduleStatusPolling(delayMs) {
            stopStatusPolling();
            state.statusPollHandle = window.setTimeout(pollStatusOnce, delayMs);
        }

        async function pollStatusOnce() {
            if (!statusUrl) return;

            try {
                var response = await fetch(statusUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                var data = await response.json().catch(function() { return {}; });
                if (!response.ok || !data.success) {
                    scheduleStatusPolling(5000);
                    return;
                }

                handleSnapshot(data);

                if (!['finalizado', 'erro', 'timeout'].includes(String(data.status || ''))) {
                    scheduleStatusPolling(5000);
                }
            } catch (_) {
                scheduleStatusPolling(5000);
            }
        }

        function openProgressStream() {
            if (!tabId || !streamUrl) return;

            closeEventSource();
            state.eventSource = new EventSource(streamUrl + '?tab_id=' + encodeURIComponent(tabId), { withCredentials: true });

            state.eventSource.onmessage = function(event) {
                var raw = event.data;
                if (!raw || raw === ':ping') return;

                try {
                    handleSnapshot(JSON.parse(raw));
                } catch (_) {
                    // ignora payload malformado
                }
            };

            state.eventSource.onerror = function() {
                closeEventSource();
            };
        }

        // Pinta os chips de grupo já no load, antes do 1º tique do SSE — sem etapa corrente ainda,
        // então todos nascem "espera" (mesmo resultado do antigo `renderSteps` com etapa=null).
        // Só toca `unidades`: frase/detalhe/fracao ficam com o que o servidor já escreveu no Blade.
        if (cartao) {
            cartao.atualizar({ unidades: computeUnidades({ status: statusInicial, etapa: null }) });
        }

        if (statusInicial === 'pendente' || statusInicial === 'processando') {
            openProgressStream();
            scheduleStatusPolling(5000);
            return;
        }

        if (statusInicial === 'finalizado' && awaitResult) {
            // O cartão não está no DOM neste estado (a mesma condição do Blade que o renderiza
            // exclui `aguardaPersistencia`) — só resta esperar o resultado ficar disponível. Quem
            // fala com o usuário aqui é o aviso "Aguardando resultado final" da própria página.
            pollResultsReadiness();
        }
    }

    window.initConsultaLoteDetalhe = initConsultaLoteDetalhe;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initConsultaLoteDetalhe);
    } else {
        initConsultaLoteDetalhe();
    }
})();

/**
 * Acompanhamento (throttle) da importação de XML NF-e na própria view de detalhe/histórico.
 * Espelha o padrão do EFD (efd-importacao-progresso.js): a espera é o <x-progresso-card> do
 * design system — este arquivo só traduz o payload do SSE para a API do handle — e ao
 * concluir/errar RECARREGA a página, com o resultado consolidado renderizado pelo servidor
 * a partir do banco. Spec: docs/plataforma/design-system/progresso-card.md
 *
 * SSE: /app/importacao/xml/progresso/stream?tab_id=... (cache progresso:{user}:{tab}).
 * Sem tab_id (revisita pelo histórico durante o processamento) → re-check periódico.
 */
(function () {
    'use strict';

    function initXmlImportacaoProgresso() {
        const container = document.getElementById('xml-progresso-root');
        if (!container || container.dataset.initialized === '1') return;
        container.dataset.initialized = '1';

        const tabId = container.dataset.tabId || '';

        // A espera é o <x-progresso-card> do design system (`prefixo="xml-progresso"`): este
        // arquivo não desenha mais barra, percentual nem cronômetro, e não conhece os ids.
        // Spec: docs/plataforma/design-system/progresso-card.md
        const cartao = window.ProgressoCard ? window.ProgressoCard.ligar('xml-progresso-card') : null;

        // Epoch (segundos) do início da importação — base do "restam Xs" do contador.
        const iniciadoEm = parseInt(container.dataset.iniciadoEm, 10);

        const MAX_RECONEXOES = 3;
        const DELAY_RECONEXAO_BASE = 3000;

        let eventSource = null;
        let reconnectAttempts = 0;
        let reconnectTimer = null;
        let finalizado = false;

        function aplicar(payload) {
            if (!cartao) return;

            const status = payload.status || 'processando';
            const pct = parseInt(payload.progresso);
            const fracao = Number.isNaN(pct) ? null : Math.max(0, Math.min(100, pct)) / 100;

            if (status === 'erro' || status === 'timeout') {
                cartao.falhar({
                    frase: payload.mensagem || 'Falha ao importar os arquivos.',
                    detalhe: 'A página vai atualizar automaticamente.',
                    fracao: fracao,
                });

                return;
            }

            if (status === 'concluido') {
                cartao.concluir({
                    frase: payload.mensagem || 'Importação concluída.',
                    detalhe: 'Carregando o resultado…',
                });

                return;
            }

            cartao.atualizar({
                frase: payload.mensagem,
                fracao: fracao,
                contador: computeContador(payload),
            });
        }

        /**
         * `3 de 10 arquivos · restam 12s`. Os números vêm de `arquivos_feitos`/`total_arquivos`,
         * publicados pelo ProcessarXmlImportacaoJob — antes existiam só interpolados na frase
         * ("Processando 3 de 10..."), onde o cartão não tinha como lê-los.
         *
         * `undefined` PRESERVA o contador anterior; um tique sem os campos não pode apagá-lo.
         */
        function computeContador(payload) {
            const total = Number(payload && payload.total_arquivos);
            if (!Number.isFinite(total) || total < 2) return undefined;

            const feitos = Number(payload && payload.arquivos_feitos);
            if (!Number.isFinite(feitos)) return undefined;

            return {
                feitos: feitos,
                total: total,
                unidade: 'arquivos',
                decorrido: Number.isFinite(iniciadoEm) && iniciadoEm > 0
                    ? Math.max(0, Math.floor(Date.now() / 1000) - iniciadoEm)
                    : 0,
            };
        }

        function finalizar() {
            if (finalizado) return;
            finalizado = true;
            if (eventSource) {
                eventSource.close();
                eventSource = null;
            }
            if (reconnectTimer) {
                clearTimeout(reconnectTimer);
                reconnectTimer = null;
            }
            window.location.reload();
        }

        function conectar() {
            if (eventSource) eventSource.close();

            const url = '/app/importacao/xml/progresso/stream?tab_id=' + encodeURIComponent(tabId);
            eventSource = new EventSource(url);

            eventSource.onopen = function () {
                reconnectAttempts = 0;
            };

            eventSource.onmessage = function (event) {
                try {
                    const payload = JSON.parse(event.data);
                    aplicar(payload);
                    if (['concluido', 'erro', 'timeout'].indexOf(payload.status) !== -1) {
                        finalizar();
                    }
                } catch (e) {
                    console.error('[XML progresso] erro ao parsear SSE', e);
                }
            };

            eventSource.onerror = function () {
                if (finalizado) return;

                const tentativa = reconnectAttempts;
                if (eventSource) {
                    eventSource.close();
                    eventSource = null;
                }

                if (tentativa < MAX_RECONEXOES) {
                    reconnectAttempts++;
                    reconnectTimer = setTimeout(function () {
                        reconnectTimer = null;
                        if (!finalizado) conectar();
                    }, DELAY_RECONEXAO_BASE * Math.pow(2, tentativa));
                } else {
                    // Desfecho de CONEXÃO, não da importação: ela continua no servidor. Por isso
                    // `falhar()` (tarja âmbar, spinner parado) e não uma barra vermelha — o cartão
                    // congela onde parou e a linha diz o que fazer.
                    if (cartao) {
                        cartao.falhar({
                            estado: 'Sem conexão',
                            frase: 'Conexão perdida com o servidor.',
                            detalhe: 'A importação continua rodando — atualize a página para ver o resultado.',
                        });
                    }
                }
            };
        }

        function onVisibilityChange() {
            if (document.hidden || finalizado) return;
            if (!eventSource || eventSource.readyState === EventSource.CLOSED) {
                reconnectAttempts = 0;
                conectar();
            }
        }

        if (tabId) {
            document.addEventListener('visibilitychange', onVisibilityChange);
            conectar();
        } else {
            // Revisita pelo histórico sem tab_id: não há stream ao vivo desta sessão.
            // Faz um re-check periódico — quando o servidor marcar concluído/erro, esta
            // mesma view deixa de renderizar o bloco de progresso e mostra o resultado.
            if (cartao) cartao.atualizar({ frase: 'Processando no servidor…' });
            reconnectTimer = setTimeout(function () { window.location.reload(); }, 8000);
        }

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.xmlImportacaoProgresso = function () {
            finalizado = true;
            document.removeEventListener('visibilitychange', onVisibilityChange);
            if (eventSource) {
                eventSource.close();
                eventSource = null;
            }
            if (reconnectTimer) {
                clearTimeout(reconnectTimer);
                reconnectTimer = null;
            }
            // Para o cronômetro interno do cartão: o SPA troca só o #app e o intervalo
            // sobreviveria à navegação, escrevendo num nó que já saiu da página.
            if (cartao) cartao.desligar();
            container.dataset.initialized = '0';
        };
    }

    window.initXmlImportacaoProgresso = initXmlImportacaoProgresso;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initXmlImportacaoProgresso, { once: true });
    } else {
        initXmlImportacaoProgresso();
    }
})();

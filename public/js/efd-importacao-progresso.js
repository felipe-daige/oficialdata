(function () {
    'use strict';

    function initEfdImportacaoProgresso() {
        const container = document.getElementById('efd-progresso-root');
        if (!container || container.dataset.initialized === '1') return;
        container.dataset.initialized = '1';

        const tabId = container.dataset.tabId || '';
        const tipoEfd = container.dataset.tipo || '';
        const importacaoId = container.dataset.importacaoId || '';

        if (!importacaoId) {
            console.error('[EFD progresso] importacao_id ausente — abortando SSE');
            return;
        }

        const MAX_RECONEXOES = 3;
        const DELAY_RECONEXAO_BASE = 3000;

        // A espera é o <x-progresso-card> do design system (`prefixo="efd-progresso"`): este
        // arquivo não desenha mais barra, percentual, cronômetro nem chips — só traduz o payload
        // do SSE para a API do handle. Spec: docs/plataforma/design-system/progresso-card.md
        const cartao = window.ProgressoCard ? window.ProgressoCard.ligar('efd-progresso-card') : null;

        // Epoch (segundos) do início da importação — base do "restam Xs" do contador.
        const iniciadoEm = parseInt(container.dataset.iniciadoEm, 10);

        // Blocos que ESTA importação percorre, com rótulo, vindos do blade (`data-blocos`). Antes
        // a lista vivia duas vezes: os chips no blade e as chaves no `getBlocosPermitidos()` daqui.
        const blocosDefinidos = (function () {
            try {
                const parsed = JSON.parse(container.dataset.blocos || '[]');

                return Array.isArray(parsed) ? parsed.filter(function (b) { return b && b.key; }) : [];
            } catch (e) {
                return [];
            }
        })();

        let eventSource = null;
        let reconnectAttempts = 0;
        let reconnectTimer = null;
        let finalizado = false;

        function getBlocosPermitidos() {
            return blocosDefinidos.map(function (b) { return b.key; });
        }

        function rotuloDoBloco(chave) {
            for (let i = 0; i < blocosDefinidos.length; i++) {
                if (blocosDefinidos[i].key === chave) return blocosDefinidos[i].label || chave;
            }

            return chave;
        }

        /**
         * Estado do bloco → estado de chip do cartão. O design system tem TRÊS
         * (`pronto`/`agora`/`espera`) e o motor emite cinco.
         *
         * `erro` não vira chip vermelho porque o cartão não tem essa cor: o bloco que quebrou é o
         * que estava rodando, fica em `agora`, e quem anuncia a falha é a tarja do cartão mais a
         * linha do `falhar()` — que é onde o design system reservou espaço pra isso.
         * `skip` (bloco ausente do arquivo) fica em `espera`: nunca rodou, e pintá-lo de pronto
         * diria que processamos algo que não existia.
         */
        function estadoDeChip(status) {
            if (status === 'concluido') return 'pronto';
            if (status === 'processando' || status === 'inicio' || status === 'erro') return 'agora';

            return 'espera';
        }

        /**
         * Estado de CADA bloco a partir do payload. Porta, sem mudar uma regra, o que o antigo
         * `atualizarEtapas()` fazia direto no DOM:
         *  - as chaves cruas do SPED (`0`, `0200`, `A`, `C`, `D`) são apelidos das descritivas;
         *  - `participantes` ausente com outro bloco já presente significa que ele PASSOU (o motor
         *    não emite bloco vazio), e sozinho significa que está rodando agora;
         *  - status final `concluido` fecha todos, menos os `skip`;
         *  - status final de erro marca o bloco corrente como o que quebrou.
         */
        function statusPorBloco(payload) {
            const blocos = Object.assign({}, payload.notas_blocos || {});
            if (blocos['0'] && !blocos.participantes) blocos.participantes = blocos['0'];
            if (blocos['0200'] && !blocos.catalogo) blocos.catalogo = blocos['0200'];
            if (blocos['A'] && !blocos.notas_servicos) blocos.notas_servicos = blocos['A'];
            if (blocos['C'] && !blocos.notas_mercadorias) blocos.notas_mercadorias = blocos['C'];
            if (blocos['D'] && !blocos.notas_transportes) blocos.notas_transportes = blocos['D'];

            const isFinalConcluido = payload.status === 'concluido';
            const isFinalErro = payload.status === 'erro' || payload.status === 'timeout';
            const mapa = {};

            getBlocosPermitidos().forEach(function (b) {
                if (b === 'participantes') {
                    const bp = blocos.participantes;
                    if (bp) {
                        if (isFinalErro && (payload.bloco === 'participantes' || !payload.bloco)) {
                            mapa[b] = 'erro';

                            return;
                        }
                        mapa[b] = (bp.status === 'concluido' || parseInt(bp.progresso) === 100 || isFinalConcluido)
                            ? 'concluido' : bp.status;

                        return;
                    }

                    const temOutro = Object.keys(blocos).some(function (k) {
                        return k !== 'participantes' && getBlocosPermitidos().indexOf(k) !== -1;
                    });
                    mapa[b] = temOutro ? 'concluido' : 'processando';

                    return;
                }

                if (blocos[b]) {
                    if (isFinalErro && payload.bloco === b) {
                        mapa[b] = 'erro';

                        return;
                    }
                    mapa[b] = (blocos[b].status !== 'skip' && (isFinalConcluido || blocos[b].status === 'concluido' || parseInt(blocos[b].progresso) === 100))
                        ? 'concluido'
                        : blocos[b].status;

                    return;
                }

                mapa[b] = isFinalConcluido ? 'concluido' : 'pendente';
            });

            return mapa;
        }

        function computeUnidades(payload) {
            if (blocosDefinidos.length < 2) return null;

            const mapa = statusPorBloco(payload);

            return blocosDefinidos.map(function (b) {
                return {
                    sigla: b.label || b.key,
                    nome: b.label || b.key,
                    estado: estadoDeChip(mapa[b.key]),
                };
            });
        }

        /**
         * `3 de 6 blocos`. Diferente do clearance e do XML, aqui NÃO vem do payload: o motor emite
         * o estado de cada bloco (`notas_blocos`), e a posição é quantos deles já fecharam. Contar
         * `skip` como feito seria mentira pequena e diária — o bloco não existia no arquivo.
         *
         * Sem `decorrido`: o percentual do EFD reinicia a cada bloco e os blocos têm custo muito
         * desigual (o C de um SPED grande leva minutos, o de retenções leva segundos), então
         * "restam" pela média seria um número que erra por ordens de grandeza. Contador sem
         * estimativa é honesto; com estimativa inventada, não.
         */
        function computeContador(payload) {
            if (blocosDefinidos.length < 2) return undefined;

            const mapa = statusPorBloco(payload);
            let feitos = 0;
            blocosDefinidos.forEach(function (b) {
                if (mapa[b.key] === 'concluido') feitos++;
            });

            return { feitos: feitos, total: blocosDefinidos.length, unidade: 'blocos', decorrido: 0 };
        }

        /** Empresa • tipo • período: o que o payload sabe do arquivo, quando sabe. */
        function detalheDoArquivo(payload) {
            const dados = payload.dados || {};
            const periodo = dados.data_inicial_do_documento && dados.data_final_do_documento
                ? dados.data_inicial_do_documento + ' - ' + dados.data_final_do_documento
                : '';
            const texto = [dados.nome_empresa || '', dados.tipo_documento || '', periodo]
                .filter(Boolean).join(' • ');

            // `undefined` preserva o detalhe que já está no cartão — um tique sem os dados do
            // arquivo não pode apagar a linha que um tique anterior escreveu.
            return texto || undefined;
        }

        function aplicar(payload) {
            if (!cartao) return;

            const status = payload.status || 'processando';
            const pct = parseInt(payload.progresso);
            const fracao = Number.isNaN(pct) ? null : Math.max(0, Math.min(100, pct)) / 100;

            if (status === 'erro' || status === 'timeout') {
                cartao.falhar({
                    frase: payload.mensagem || 'Falha ao processar o arquivo.',
                    detalhe: 'A página vai atualizar automaticamente.',
                    fracao: fracao,
                    unidades: computeUnidades(payload),
                    linhas: payload.bloco ? ['Interrompido em: ' + rotuloDoBloco(payload.bloco)] : [],
                });

                return;
            }

            if (status === 'concluido') {
                cartao.concluir({
                    frase: payload.mensagem || 'Importação concluída.',
                    detalhe: 'Carregando o resultado…',
                    unidades: computeUnidades(payload),
                });

                return;
            }

            cartao.atualizar({
                frase: payload.mensagem,
                detalhe: detalheDoArquivo(payload),
                // O percentual é POR BLOCO — o motor reinicia a contagem a cada um. A barra volta a
                // zero quando o bloco troca, como no card antigo (que zerava explicitamente).
                fracao: fracao,
                contador: computeContador(payload),
                unidades: computeUnidades(payload),
            });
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

            const url = '/app/importacao/efd/progresso/stream?importacao_id=' + encodeURIComponent(importacaoId);
            eventSource = new EventSource(url);

            eventSource.onopen = function () {
                reconnectAttempts = 0;
            };

            eventSource.onmessage = function (event) {
                try {
                    const payload = JSON.parse(event.data);
                    aplicar(payload);

                    if (payload.status === 'concluido') {
                        const temResumo = !!(payload.resumo_final || (payload.dados && payload.dados.resumo_final));
                        if (!temResumo) return;
                        finalizar();
                    } else if (payload.status === 'erro' || payload.status === 'timeout') {
                        finalizar();
                    }
                } catch (e) {
                    console.error('[EFD progresso] erro ao parsear SSE', e);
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
                    const delay = DELAY_RECONEXAO_BASE * Math.pow(2, tentativa);
                    reconnectTimer = setTimeout(function () {
                        reconnectTimer = null;
                        if (!finalizado) conectar();
                    }, delay);
                } else {
                    // Desfecho de CONEXÃO, não da importação: o motor continua lendo o SPED no
                    // servidor. Tarja âmbar e spinner parado dizem exatamente isso; barra vermelha
                    // diria que a importação falhou, o que não sabemos.
                    if (cartao) {
                        cartao.falhar({
                            estado: 'Sem conexão',
                            frase: 'Conexão perdida com o servidor.',
                            detalhe: 'A importação continua rodando — atualize a página para ver o progresso.',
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
        document.addEventListener('visibilitychange', onVisibilityChange);

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.efdImportacaoProgresso = function () {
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

        // Chips já no load, todos em espera. O card antigo imprimia a lista de blocos no HTML
        // (os `.etapa-item` vinham do blade), então ela existia antes do primeiro tique; com as
        // unidades vindas do JS, sem esta linha a pessoa abriria a tela num cartão sem mapa
        // nenhum até o SSE falar — e o mapa do que vai ser processado é metade do que o cartão
        // responde.
        // Todos em ESPERA, sem passar pela inferência: com payload vazio ela deduz que
        // `participantes` está rodando (nenhum outro bloco apareceu ainda), e o cartão anunciaria
        // trabalho antes do primeiro tique. O blade antigo pintava a lista inteira de cinza.
        if (cartao && blocosDefinidos.length > 1) {
            cartao.atualizar({
                unidades: blocosDefinidos.map(function (b) {
                    return { sigla: b.label || b.key, nome: b.label || b.key, estado: 'espera' };
                }),
            });
        }

        conectar();
    }

    window.initEfdImportacaoProgresso = initEfdImportacaoProgresso;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initEfdImportacaoProgresso, { once: true });
    } else {
        initEfdImportacaoProgresso();
    }
})();

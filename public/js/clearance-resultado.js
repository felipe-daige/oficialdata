// NÃO renomear para `initClearanceResultado`: esse nome é reatribuído lá embaixo
// (`window.initClearanceResultado = bootClearanceResultado`), e como uma declaração de função no
// topo do arquivo É a propriedade global de mesmo nome, a reatribuição trocava ESTA função por
// `bootClearanceResultado` — que a chama. Resultado: recursão infinita ("Maximum call stack size
// exceeded"), o script inteiro morria e a tela de resultado ficava sem SSE (barra travada em 0%)
// e sem auto-reload. Bug real, 2026-07-13.
function initClearanceResultadoPagina() {
    const root = document.getElementById('clearance-resultado-root');
    if (!root) return;
    if (root.dataset.clearanceResultadoInitialized === '1') return;
    root.dataset.clearanceResultadoInitialized = '1';

    const statusInicial = String(root.dataset.status || 'pendente');
    const tabId = root.dataset.tabId || '';
    const streamUrl = root.dataset.streamUrl || '';
    const jsonUrl = root.dataset.jsonUrl || '';
    const awaitResult = root.dataset.awaitResult === '1';
    const pollResult = root.dataset.pollResult === '1';
    const initialProgressSnapshot = parseProgressSnapshot(root.dataset.progressSnapshot || '');
    // Etapas nomeadas do lote (ClearanceEtapas). Fonte da verdade do strip — ver getDefaultStepLabel.
    const etapasDefinidas = parseEtapasDefinidas(root.dataset.etapas || '[]');

    // A espera é o <x-progresso-card> do design system (`prefixo="clearance-resultado"`); este
    // arquivo não conhece mais os ids dele, nem desenha barra, cronômetro ou strip próprios.
    // `ligar()` devolve null quando o cartão não está na página (lote já finalizado no load) —
    // todo uso abaixo é guardado. Spec: docs/plataforma/design-system/progresso-card.md
    const cartao = window.ProgressoCard ? window.ProgressoCard.ligar('clearance-resultado-card') : null;

    // Epoch (segundos) do início do lote — base do "restam Xs" do contador. Vindo do SERVIDOR, o
    // decorrido continua certo se a pessoa recarregar a página no meio do processamento.
    const iniciadoEm = parseInt(root.dataset.iniciadoEm, 10);

    let currentEventSource = null;
    let currentTimeoutHandle = null;
    let currentPollHandle = null;
    let reloadScheduled = false;
    // O cartão nasce indeterminado: 0% e sem frase própria até o primeiro tique dizer algo. Ler
    // o texto do DOM (como antes) só fazia sentido quando o percentual morava num <span> daqui.
    let lastProgressPercent = 0;
    let lastProgressMessage = '';

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.clearanceResultado = function () {
        closeEventSource();
        stopPolling();
        // Para o cronômetro interno do cartão: o SPA troca só o #app e o intervalo sobreviveria à
        // navegação, escrevendo num nó que já saiu da página.
        if (cartao) cartao.desligar();
    };

    function closeEventSource() {
        if (currentEventSource) {
            try { currentEventSource.close(); } catch (_) {}
            currentEventSource = null;
        }

        if (currentTimeoutHandle) {
            clearTimeout(currentTimeoutHandle);
            currentTimeoutHandle = null;
        }
    }

    function stopPolling() {
        if (currentPollHandle) {
            clearTimeout(currentPollHandle);
            currentPollHandle = null;
        }
    }

    /**
     * Um tique de progresso no cartão. `frase` é a mensagem do payload; barra, contador e chips
     * saem dos encaixes abaixo. Campo omitido PRESERVA o valor anterior — é por isso que os
     * `undefined` de `computeContador` não apagam o contador no tique que não traz os números.
     */
    function pintar(percent, mensagem, data) {
        const value = Math.max(0, Math.min(100, Number(percent) || 0));
        lastProgressPercent = value;
        if (mensagem) lastProgressMessage = mensagem;

        if (!cartao) return;

        cartao.atualizar({
            frase: mensagem,
            fracao: value / 100,
            contador: computeContador(data),
            unidades: computeUnidades(data),
        });
    }

    /**
     * `3 de 17 documentos · restam 40s` — o encaixe que responde "quando acaba".
     *
     * Os números vêm de `documentos_feitos`/`total_documentos`, publicados por
     * `ProcessarClearanceJob::progresso()`. Antes existiam SÓ interpolados na frase
     * ("Documento X de Y"), onde o cartão não tinha como lê-los.
     *
     * Devolve `undefined` (preserva), nunca `null` (apaga): o tique de fechamento do lote não
     * carrega os campos, e apagar ali faria o contador piscar fora bem no fim.
     *
     * `total < 2` não conta: na busca avulsa é UM documento, e "1 de 1" ao lado da tarja é ruído,
     * não posição. A regra é do DADO, não da tela — as duas views usam o mesmo componente.
     */
    function computeContador(data) {
        const total = Number(data && data.total_documentos);
        if (!Number.isFinite(total) || total < 2) return undefined;

        const feitos = Number(data && data.documentos_feitos);
        if (!Number.isFinite(feitos)) return undefined;

        return {
            feitos: feitos,
            total: total,
            unidade: 'documentos',
            decorrido: Number.isFinite(iniciadoEm) && iniciadoEm > 0
                ? Math.max(0, Math.floor(Date.now() / 1000) - iniciadoEm)
                : 0,
        };
    }

    /**
     * As etapas do lote (`ClearanceEtapas`, via `data-etapas`) são as UNIDADES do cartão — os
     * chips respondem "em que fase estamos" no grão de GRUPO, e substituem o strip que este
     * arquivo desenhava à mão.
     *
     * O estado sai de `etapa` + `status`, como antes: `trilha_etapas` e `etapas_puladas` são lidos
     * do cache pelo controller mas NINGUÉM os publica no clearance (só a Consulta CNPJ emite), e
     * `renderTrailSteps` devolvia `false` em toda execução real.
     */
    function computeUnidades(data) {
        if (etapasDefinidas.length < 2) return null;

        const atual = Number(data && data.etapa);
        const terminou = Boolean(data) && (data.status === 'finalizado' || data.status === 'concluido');

        return etapasDefinidas.map((etapa) => {
            const numero = Number(etapa.numero);
            let estado = 'espera';

            if (terminou || (!Number.isNaN(atual) && numero < atual)) {
                estado = 'pronto';
            } else if (numero === atual) {
                estado = 'agora';
            }

            return { sigla: etapa.label, nome: etapa.label, estado: estado };
        });
    }

    // Trilha vinda do servidor (ClearanceEtapas): [{numero, chave, label}]. É a fonte da verdade
    // dos rótulos — mesmo padrão do Consulta CNPJ (consulta-lote-detalhe.js lê root.dataset.etapas).
    // Sem ela o código caía nos defaults hardcoded abaixo e imprimia "Etapa N".
    function parseEtapasDefinidas(raw) {
        try {
            const parsed = JSON.parse(raw || '[]');
            return Array.isArray(parsed) ? parsed.filter((e) => e && e.numero && e.label) : [];
        } catch (_) {
            return [];
        }
    }

    function parseProgressSnapshot(raw) {
        if (!raw) return null;

        try {
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' ? parsed : null;
        } catch (_) {
            return null;
        }
    }

    function resolveProgressPercent(data) {
        const status = String(data && data.status ? data.status : 'processando');
        if (status === 'finalizado') return 100;

        if (!data || data.progresso === undefined || data.progresso === null || data.progresso === '') {
            return lastProgressPercent;
        }

        const rawPercent = Number(data.progresso);
        if (Number.isNaN(rawPercent)) return lastProgressPercent;

        return Math.max(0, Math.min(100, Math.round(rawPercent)));
    }

    function resolveProgressMessage(data) {
        if (data && typeof data.mensagem === 'string' && data.mensagem.trim() !== '') {
            return data.mensagem;
        }

        return lastProgressMessage || 'Processando...';
    }

    function scheduleReload(delayMs) {
        if (reloadScheduled) return;
        reloadScheduled = true;
        stopPolling();
        window.setTimeout(() => {
            window.location.reload();
        }, delayMs);
    }

    function handleProgressSnapshot(data) {
        if (!data || typeof data !== 'object') return;

        const status = String(data.status || 'processando');
        const percent = resolveProgressPercent(data);
        const mensagem = resolveProgressMessage(data);

        if (status === 'finalizado') {
            if (cartao) {
                cartao.concluir({
                    frase: mensagem || 'Resultados prontos.',
                    detalhe: 'Carregando o resultado consolidado…',
                    unidades: computeUnidades(data),
                });
            }
            closeEventSource();

            if (awaitResult && jsonUrl) {
                pollResultReadiness();
                return;
            }

            scheduleReload(500);
            return;
        }

        if (status === 'erro' || status === 'timeout') {
            if (cartao) {
                // Tarja ÂMBAR e o progresso congelado onde parou: o que já foi verificado antes da
                // falha continua sendo verdade, e é chamada PAGA — apagar a medida esconderia o
                // que o lote entregou até ali.
                cartao.falhar({
                    frase: mensagem || 'Falha no processamento.',
                    detalhe: 'A página vai atualizar automaticamente.',
                    fracao: percent / 100,
                    unidades: computeUnidades(data),
                });
            }
            closeEventSource();
            scheduleReload(500);
            return;
        }

        // `processando` e `concluido` seguem EM ANDAMENTO na tela. `concluido` é o fim do
        // processamento; o fim da persistência é o `finalizado`, e é ele que fecha o cartão —
        // dar tarja verde no `concluido` anunciaria pronto enquanto o resultado ainda é montado.
        pintar(percent, mensagem, data);
    }

    async function pollResultReadiness() {
        if (!jsonUrl) return;

        stopPolling();

        try {
            const response = await fetch(jsonUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const data = await response.json().catch(() => ({}));
            const resultadoPronto = data.resultado_pronto === true;
            const isErro = data.status_lote === 'erro';

            if ((response.ok && resultadoPronto) || isErro) {
                scheduleReload(250);
                return;
            }
        } catch (_) {
            // Mantém o polling silencioso e tenta novamente.
        }

        currentPollHandle = window.setTimeout(pollResultReadiness, 3000);
    }

    function openProgressStream() {
        if (!tabId || !streamUrl) return;

        closeEventSource();

        currentEventSource = new EventSource(`${streamUrl}?tab_id=${encodeURIComponent(tabId)}`, { withCredentials: true });

        currentTimeoutHandle = window.setTimeout(() => {
            closeEventSource();
            scheduleReload(250);
        }, 120000);

        currentEventSource.onmessage = (event) => {
            let data;
            try {
                data = JSON.parse(event.data);
            } catch (_) {
                return;
            }

            handleProgressSnapshot(data);
        };
    }

    if (statusInicial === 'processando' || statusInicial === 'pendente') {
        // Chips já no load. Sem isto a fase só apareceria no primeiro tique do SSE — e a abertura
        // da tela é justamente quando a pessoa decide se espera ou fecha a aba.
        if (cartao) cartao.atualizar({ unidades: computeUnidades({ status: statusInicial, etapa: null }) });
        handleProgressSnapshot(initialProgressSnapshot);
        openProgressStream();
        if (pollResult && jsonUrl) {
            pollResultReadiness();
        }
        return;
    }

    if (awaitResult && jsonUrl) {
        pollResultReadiness();
    }
}

// Bloco "quem é seu cliente?": nenhum CNPJ do documento está na carteira — o usuário
// escolhe o lado que vira Cliente; o outro fica como Participante.
function initClassificarPartes() {
    const bloco = document.getElementById('classificar-partes-bloco');
    if (!bloco || bloco.dataset.classificarInitialized === '1') return;
    bloco.dataset.classificarInitialized = '1';

    const feedback = document.getElementById('classificar-partes-feedback');
    const dispensar = document.getElementById('classificar-partes-dispensar');
    const botoes = Array.from(bloco.querySelectorAll('[data-classificar-lado]'));
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';

    if (dispensar) {
        dispensar.addEventListener('click', () => bloco.remove());
    }

    botoes.forEach((btn) => {
        btn.addEventListener('click', async () => {
            botoes.forEach((b) => { b.disabled = true; });
            btn.textContent = 'Cadastrando...';
            if (feedback) feedback.textContent = '';

            try {
                const response = await fetch(bloco.dataset.endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        chave_acesso: bloco.dataset.chave,
                        lado: btn.dataset.classificarLado,
                    }),
                });
                const data = await response.json().catch(() => ({}));

                if (response.ok && data.success) {
                    btn.textContent = 'Cliente cadastrado ✓';
                    btn.style.backgroundColor = '#15803d';
                    if (feedback) {
                        feedback.textContent = (data.cliente_nome || 'Cliente')
                            + ' agora é seu cliente; a outra parte ficou como participante. Recarregando...';
                    }
                    window.setTimeout(() => window.location.reload(), 1200);
                } else {
                    botoes.forEach((b) => { b.disabled = false; });
                    btn.textContent = 'Este é meu cliente';
                    if (feedback) feedback.textContent = data.error || ('Erro ao cadastrar (HTTP ' + response.status + ').');
                }
            } catch (err) {
                botoes.forEach((b) => { b.disabled = false; });
                btn.textContent = 'Este é meu cliente';
                if (feedback) feedback.textContent = err.message || 'Falha de rede.';
            }
        });
    });
}

function bootClearanceResultado() {
    initClearanceResultadoPagina();
    initClassificarPartes();
}

// Export p/ o SPA reinicializar a tela (hoje as rotas de resultado não estão mapeadas em spa.js,
// mas o contrato fica). Nome distinto do da função acima — ver comentário no topo do arquivo.
window.initClearanceResultado = bootClearanceResultado;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootClearanceResultado);
} else {
    bootClearanceResultado();
}

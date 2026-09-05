/**
 * BI Dashboard - JavaScript
 * Gerencia os gráficos e filtros do BI Fiscal
 */

(function() {
    'use strict';

    // Estado global
    let charts = {};
    let currentTab = 'faturamento';
    let csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    let participantesData = null;
    let tipoAtivo = 'fornecedores';
    // Paginação client-side da tabela de participantes (sem reload, sem rolar a tela)
    let participantesListaAtual = [];
    let participantesPagina = 1;
    const PARTICIPANTES_POR_PAGINA = 10;
    let participanteAberto = null;
    let menuUltimaNotaAberto = null;
    let _initRetries = 0;
    // Padrão DS de carregamento, em MODO SILENCIOSO: só o escurecimento das regiões que
    // recarregam, sem o pill "Atualizando…/Atualizado".
    //
    // Mexer num filtro do BI (período, cliente, tab) dispara um ciclo inteiro, e são dezenas
    // por sessão — gesto de alta frequência, onde a régua manda o retorno ser o mínimo que
    // ainda comunica. O pill falhava nas duas pontas: "Atualizando…" repetia num canto o que a
    // tela já estava mostrando no meio, e "Atualizado" anunciava o sucesso de uma coisa que a
    // pessoa acabou de ver acontecer, para sumir sozinho 1400ms depois. Dois piscas por filtro.
    //
    // O erro continua falando: falha não tem sinal ambiente, e sem o pill um filtro que não
    // carregou fica indistinguível de um filtro sem resultado.
    //
    // Alvos: KPIs consolidados ([data-carregando]) + conteúdo das tabs. Reset cobre
    // TODAS as tabs (não só a visível) — senão trocar de tab durante um fetch deixa a
    // tab anterior escurecida pra sempre.
    let statusUi = { status() {}, carregando() {}, iniciar() {}, sucesso() {}, erro() {} };
    let carregandoPendentes = 0;
    let cargaComErro = false;

    // Avisos de cobertura, por origem. Duas funções distintas os produzem (fonte e consulta) e um
    // card único os pinta — por origem, e não numa lista só, porque cada uma é recalculada no seu
    // próprio ciclo e sobrescrever a lista inteira apagaria o aviso da outra.
    const avisos = { fonte: [], consulta: [] };

    // loadData e updateResumoKpis correm em paralelo: refcount pra o pill só fechar
    // quando a última requisição do ciclo terminar.
    function iniciarCarga() {
        if (carregandoPendentes === 0) {
            cargaComErro = false;
            statusUi.iniciar();
        }
        carregandoPendentes += 1;
    }

    function terminarCarga(ok) {
        if (!ok) cargaComErro = true;
        carregandoPendentes = Math.max(0, carregandoPendentes - 1);
        if (carregandoPendentes > 0) return;
        if (cargaComErro) {
            statusUi.erro();
        } else {
            statusUi.sucesso();
        }
    }

    /**
     * Injeta opções responsive do ApexCharts para mobile/tablet.
     * Chamada por renderChart() antes de criar o gráfico.
     */
    function mobileChartOptions(options) {
        if (!options.responsive) {
            options.responsive = [];
        }
        // Tablet breakpoint (<=1024px)
        options.responsive.push({
            breakpoint: 1024,
            options: {
                chart: { height: 288 },
                xaxis: { labels: { style: { fontSize: '11px' } } },
                legend: { fontSize: '12px' }
            }
        });
        // Mobile breakpoint (<=640px)
        options.responsive.push({
            breakpoint: 640,
            options: {
                chart: { height: 224 },
                xaxis: {
                    labels: {
                        style: { fontSize: '10px' },
                        rotate: -60,
                        maxHeight: 60
                    }
                },
                legend: { position: 'bottom', fontSize: '11px' },
                dataLabels: { enabled: false },
                plotOptions: { pie: { donut: { size: '60%' } } },
                tooltip: { style: { fontSize: '11px' } }
            }
        });
        return options;
    }

    /**
     * Configura o comportamento scroll-fade: esconde gradiente quando scroll atinge o fim.
     */
    function setupScrollFade(container) {
        if (!container) return;
        function checkScroll() {
            const atEnd = container.scrollLeft + container.clientWidth >= container.scrollWidth - 10;
            container.classList.toggle('scrolled-end', atEnd);
        }
        container.addEventListener('scroll', checkScroll, { passive: true });
        // Check inicial (pode já estar sem overflow)
        checkScroll();
    }

    // Inicialização
    function init() {
        // Ler tab padrão definida pelo servidor
        const tabNav = document.querySelector('[data-default-tab]');
        const defaultTab = (tabNav && tabNav.dataset.defaultTab) ? tabNav.dataset.defaultTab : 'faturamento';

        currentTab = defaultTab;
        _initRetries = 0;

        if (window.StatusCarregando) {
            statusUi = window.StatusCarregando.criar(
                document.getElementById('bi-container'),
                '[data-carregando], .bi-tab-content',
                { silencioso: true }
            );
        }
        carregandoPendentes = 0;
        cargaComErro = false;

        // Tabs e filtros não dependem de ApexCharts — configurar imediatamente
        setupTabs();
        setupFilters();
        setupExport();

        setupParticipantes();

        // Setup scroll fade para containers com scroll horizontal
        document.querySelectorAll('.scroll-fade-right, .scroll-fade-right-white').forEach(setupScrollFade);

        // Carregar dados da tab padrão; renderChart() já lida com retry interno se ApexCharts ainda não estiver pronto
        switchTab(defaultTab);

        // Boot: preenche KPIs consolidados + avisos de cobertura (renderCobertura).
        // Sem isto, o card/faixa de cobertura só apareceriam após mexer num filtro.
        updateResumoKpis();
    }

    // Configura as tabs
    function setupTabs() {
        document.querySelectorAll('.bi-tab').forEach(tab => {
            if (tab._biListenerAdded) return;
            tab._biListenerAdded = true;
            tab.addEventListener('click', function() {
                const tabName = this.dataset.tab;
                switchTab(tabName);
            });
        });
    }

    // Troca de tab
    function switchTab(tabName) {
        // Atualiza tabs
        document.querySelectorAll('.bi-tab').forEach(tab => {
            if (tab.dataset.tab === tabName) {
                tab.classList.add('active', 'border-gray-800', 'text-gray-900');
                tab.classList.remove('border-transparent', 'text-gray-500');
            } else {
                tab.classList.remove('active', 'border-gray-800', 'text-gray-900');
                tab.classList.add('border-transparent', 'text-gray-500');
            }
        });

        // Atualiza conteúdo
        document.querySelectorAll('.bi-tab-content').forEach(content => {
            content.classList.add('hidden');
        });
        const targetContent = document.getElementById('tab-' + tabName);
        if (targetContent) {
            targetContent.classList.remove('hidden');
        }

        currentTab = tabName;
        loadData(tabName);
    }

    // Configura filtros
    function setupFilters() {
        const filtroCliente = document.getElementById('filtro-cliente');
        const filtroPeriodo = document.getElementById('filtro-periodo');

        if (filtroCliente && !filtroCliente._biListenerAdded) {
            filtroCliente._biListenerAdded = true;
            filtroCliente.addEventListener('change', () => { loadData(currentTab); updateResumoKpis(); });
        }

        if (filtroPeriodo && !filtroPeriodo._biListenerAdded) {
            filtroPeriodo._biListenerAdded = true;
            filtroPeriodo.addEventListener('change', () => { loadData(currentTab); updateResumoKpis(); });
        }
    }

    // Configura botões de exportação CSV
    function setupExport() {
        document.querySelectorAll('[data-export]').forEach(btn => {
            btn.addEventListener('click', () => {
                const aba = btn.getAttribute('data-export');
                const params = getFilterParams();
                window.location.href = `/app/bi/exportar?aba=${encodeURIComponent(aba)}&${params}`;
            });
        });
        // Botões PDF/Planilha do header usam onclick inline na blade (cache-robusto,
        // não dependem deste arquivo — bi.js fica 1h em cache sem ?v=). Ver
        // feedback_bi_js_no_cache_bust.
    }

    // Atualiza KPIs do resumo geral via AJAX
    async function updateResumoKpis() {
        const params = getFilterParams();
        iniciarCarga();
        try {
            const response = await fetch(`/app/bi/resumo?${params}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
            if (!response.ok) { terminarCarga(false); return; }
            const resumo = await response.json();
            setKpi('kpi-faturamento', formatCompactCurrency(resumo.total_vendas || 0));
            setKpi('kpi-faturamento-notas', (resumo.total_notas || 0).toLocaleString('pt-BR') + ' notas emitidas');
            setKpi('kpi-faturamento-aliquota', (resumo.aliquota_media || 0) + '%');
            setKpi('kpi-aquisicoes', formatCompactCurrency(resumo.total_compras || 0));
            setKpi('kpi-aquisicoes-merc', formatCompactCurrency(resumo.total_compras_mercadoria || 0));
            setKpi('kpi-aquisicoes-frete', formatCompactCurrency(resumo.total_frete || 0));
            setKpi('kpi-tributacao', formatCompactCurrency(resumo.total_tributos || 0));
            setKpi('kpi-tributacao-arecolher', formatCompactCurrency(resumo.total_a_recolher || 0));
            setKpi('kpi-sec-fornecedores', resumo.total_fornecedores || 0);
            setKpi('kpi-sec-clientes', resumo.total_clientes || 0);
            // Métricas EFD-específicas (barra secundária: notas recebidas, carga bruta,
            // participantes ativos, em risco, sem itens). O Saldo NÃO vem mais daqui —
            // migrou pra resumo.* (fonte única XML+EFD) acima.
            const efd = resumo.kpis_efd || {};
            setKpi('kpi-aquisicoes-notas', (efd.total_entradas_notas || 0).toLocaleString('pt-BR') + ' notas recebidas');
            setKpi('kpi-tributacao-efd', formatCompactCurrency(efd.carga_tributaria || 0));
            setKpi('kpi-saldo', formatCompactCurrency(resumo.saldo_liquido || 0));
            setKpi('kpi-saldo-entradas', formatCompactCurrency(resumo.total_compras || 0));
            setKpi('kpi-saldo-saidas', formatCompactCurrency(resumo.total_vendas || 0));
            setKpi('kpi-sec-participantes', efd.participantes_ativos || 0);
            setKpi('kpi-sec-risco', efd.notas_em_risco || 0);
            setKpi('kpi-sec-sem-itens', efd.notas_sem_itens || 0);
            renderCobertura(resumo.cobertura);
            renderCoberturaConsulta(resumo.cobertura_consulta);
            terminarCarga(true);
        } catch (e) {
            console.error('Erro ao atualizar resumo KPIs:', e);
            terminarCarga(false);
        }
    }

    // Avisos de cobertura de fonte: card Aquisições (meses sem EFD ICMS/IPI) +
    // faixa-resumo no topo. Dados vêm de /app/bi/resumo (resumo.cobertura).
    function renderCobertura(cob) {
        cob = cob || { parcial: false, meses_sem_fiscal: [], meses_sem_contrib: [], meses_gap_total: [] };
        const semFiscal = cob.meses_sem_fiscal || [];
        const semContrib = cob.meses_sem_contrib || [];

        // #1 — card Aquisições
        const cardEl = document.getElementById('kpi-aquisicoes-cobertura');
        if (cardEl) {
            if (semFiscal.length > 0) {
                const labels = semFiscal.map(m => m.label).join(', ');
                cardEl.textContent = `⚠ ${semFiscal.length} ${semFiscal.length === 1 ? 'mês sem' : 'meses sem'} EFD ICMS/IPI — entradas incompletas`;
                cardEl.setAttribute('title', `Meses sem o arquivo fiscal: ${labels}`);
                cardEl.classList.remove('hidden');
            } else {
                cardEl.classList.add('hidden');
                cardEl.removeAttribute('title');
            }
        }

        // #2 — item do card de cobertura.
        //
        // Título curto e detalhe separado, em vez do parágrafo corrido de antes: fechado, o card
        // mostra só a contagem; aberto, o título é o que a pessoa varre e o detalhe é o que ela
        // lê se decidir agir. A lista de meses vive no detalhe porque só serve para agir.
        avisos.fonte = [];
        if (cob.parcial) {
            const partes = [];
            if (semFiscal.length) partes.push(`${semFiscal.length} ${semFiscal.length === 1 ? 'mês' : 'meses'} só PIS/COFINS (sem EFD ICMS/IPI): ${semFiscal.map(m => m.label).join(', ')}`);
            if (semContrib.length) partes.push(`${semContrib.length} ${semContrib.length === 1 ? 'mês' : 'meses'} só ICMS/IPI (sem EFD PIS/COFINS): ${semContrib.map(m => m.label).join(', ')}`);
            avisos.fonte.push({
                titulo: 'Cobertura parcial do período',
                detalhe: `${partes.join(' · ')}. Importe o arquivo faltante para completar os números.`,
            });
        }
        renderAvisos();
    }

    // Aviso de cobertura de CONSULTA: participantes nunca consultados (risco não
    // avaliado) e sem UF (distribuição geográfica incompleta). Honestidade — evita
    // o falso "tudo certo" quando o cadastro não foi enriquecido por consulta CNPJ.
    function renderCoberturaConsulta(cc) {
        cc = cc || { total: 0, sem_consulta: 0, sem_consulta_cpf: 0, sem_consulta_cnpj: 0, sem_uf: 0, sem_uf_cpf: 0, sem_uf_cnpj: 0 };

        avisos.consulta = [];

        if ((cc.sem_consulta || 0) > 0) {
            const cnpj = cc.sem_consulta_cnpj || 0, cpf = cc.sem_consulta_cpf || 0;
            avisos.consulta.push({
                titulo: `${cc.sem_consulta} de ${cc.total} participantes nunca consultados`,
                detalhe: `${cnpj} CNPJ · ${cpf} CPF. Risco não avaliado — a distribuição de risco desta tela ignora esses participantes.`,
            });
        }

        // Só vira aviso quando há CNPJ sem UF. CPF (pessoa física) não TEM UF de estabelecimento:
        // contá-lo como pendência é inventar um problema que não existe, e a versão anterior
        // chegava a fechar a frase com "consulte os 0 CNPJ para enriquecer" — instrução vazia,
        // do tipo que ensina a pessoa a ignorar o aviso inteiro.
        const ufCnpj = cc.sem_uf_cnpj || 0;
        if (ufCnpj > 0) {
            avisos.consulta.push({
                titulo: `${ufCnpj} CNPJ sem UF de estabelecimento`,
                detalhe: 'A distribuição geográfica fica incompleta. Consulte esses CNPJ para enriquecer o cadastro.',
            });
        }

        renderAvisos();
    }

    // Pinta o card único de cobertura a partir dos dois conjuntos de avisos.
    //
    // Um card só porque é uma pergunta só: o que falta para estes números estarem completos. O
    // detalhe fica fechado por padrão — a lista de meses e a quebra CNPJ/CPF só interessam a
    // quem decidiu agir, e no topo de uma tela de dados isso é parede de texto.
    //
    // Nenhum estado de abertura é salvo entre navegações de propósito: o card fechado é a
    // condição normal, e reabrir sozinho a cada visita anula o motivo de ele existir.
    function renderAvisos() {
        const card = document.getElementById('bi-avisos');
        const lista = document.getElementById('bi-avisos-lista');
        const contagem = document.getElementById('bi-avisos-contagem');
        if (!card || !lista || !contagem) return;

        const itens = [].concat(avisos.fonte || [], avisos.consulta || []);

        if (!itens.length) {
            card.classList.add('hidden');
            lista.textContent = '';
            return;
        }

        lista.textContent = '';
        itens.forEach((item) => {
            const li = document.createElement('li');
            li.className = 'px-4 py-3';

            const titulo = document.createElement('p');
            titulo.className = 'text-[12px] font-semibold text-gray-800 leading-5';
            titulo.textContent = item.titulo;

            const detalhe = document.createElement('p');
            detalhe.className = 'mt-0.5 text-[12px] leading-5 text-gray-600';
            detalhe.textContent = item.detalhe;

            li.appendChild(titulo);
            li.appendChild(detalhe);
            lista.appendChild(li);
        });

        contagem.textContent = itens.length === 1 ? '1 ponto de atenção' : `${itens.length} pontos de atenção`;
        card.classList.remove('hidden');
    }

    // Obtém parâmetros de filtro
    function getFilterParams() {
        const clienteId = document.getElementById('filtro-cliente')?.value;
        const meses = parseInt(document.getElementById('filtro-periodo')?.value || 0);

        const params = new URLSearchParams();
        if (clienteId) params.append('cliente_id', clienteId);

        if (meses > 0) {
            const dataFim = new Date();
            const dataInicio = new Date();
            dataInicio.setMonth(dataInicio.getMonth() - meses);
            params.append('data_inicio', dataInicio.toISOString().split('T')[0]);
            params.append('data_fim', dataFim.toISOString().split('T')[0]);
        }

        return params.toString();
    }

    // Carrega dados da API
    async function loadData(tabName) {
        const params = getFilterParams();
        let endpoint = '';

        switch (tabName) {
            case 'faturamento':
                endpoint = '/app/bi/faturamento';
                break;
            case 'compras':
                endpoint = '/app/bi/compras';
                break;
            case 'tributos':
                endpoint = '/app/bi/tributos';
                break;
            case 'efd':
                endpoint = '/app/bi/efd';
                break;
            case 'participantes':
                endpoint = '/app/bi/participantes';
                break;
            case 'riscos':
                endpoint = '/app/bi/riscos';
                break;
            case 'tributario-efd':
                endpoint = '/app/bi/tributario-efd';
                break;
            case 'apuracao-notas':
                endpoint = '/app/bi/apuracao-notas';
                break;
            case 'cfop':
                endpoint = '/app/bi/cfop';
                break;
        }

        iniciarCarga();
        try {
            const response = await fetch(`${endpoint}?${params}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            });

            // Paywall não é falha de carregamento: a tab renderizou o que devia.
            if (response.status === 403) { showTabPaywall(tabName); terminarCarga(true); return; }
            if (!response.ok) throw new Error('Erro ao carregar dados');

            const data = await response.json();
            renderCharts(tabName, data);
            hideEmptyState(tabName);
            terminarCarga(true);
        } catch (error) {
            console.error('Erro ao carregar tab ' + tabName + ':', error);
            showTabError(tabName);
            terminarCarga(false);
        }
    }

    // Renderiza gráficos baseado na tab
    function renderCharts(tabName, data) {
        switch (tabName) {
            case 'faturamento':
                renderFaturamentoCharts(data);
                break;
            case 'compras':
                renderComprasCharts(data);
                break;
            case 'tributos':
                renderTributosCharts(data);
                break;
            case 'efd':
                renderEfdCharts(data);
                break;
            case 'participantes':
                renderParticipantesCharts(data);
                break;
            case 'riscos':
                renderRiscosCharts(data);
                break;
            case 'tributario-efd':
                renderTributarioEfdCharts(data);
                break;
            case 'apuracao-notas':
                renderApuracaoNotasCharts(data);
                break;
            case 'cfop':
                renderCfopCharts(data);
                break;
        }
    }

    // Gráficos de Faturamento
    function renderFaturamentoCharts(data) {
        // Faturamento Mensal
        if (data.faturamento_mensal && data.faturamento_mensal.length > 0) {
            renderChart('chart-faturamento', {
                chart: { type: 'area', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Faturamento',
                    data: data.faturamento_mensal.map(d => d.faturamento)
                }],
                xaxis: {
                    categories: data.faturamento_mensal.map(d => d.mes_formatado)
                },
                yaxis: {
                    labels: {
                        formatter: (val) => formatAxisCurrency(val)
                    }
                },
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 2 },
                fill: { type: 'gradient', gradient: { opacityFrom: 0.4, opacityTo: 0.1 } },
                colors: ['#374151'],
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { setEmptyChart('chart-faturamento'); }

        // Top Clientes
        if (data.top_clientes && data.top_clientes.length > 0) {
            renderChart('chart-top-clientes', {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Valor',
                    data: data.top_clientes.map(d => d.total)
                }],
                xaxis: {
                    categories: data.top_clientes.map(d => truncate(d.razao_social || d.cnpj, 20)),
                    labels: { rotate: -45, style: { fontSize: '10px' } }
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                plotOptions: { bar: { horizontal: false, columnWidth: '60%' } },
                dataLabels: { enabled: false },
                colors: ['#047857'],
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { setEmptyChart('chart-top-clientes'); }

        // Faturamento por UF
        if (data.faturamento_por_uf && data.faturamento_por_uf.length > 0) {
            renderChart('chart-faturamento-uf', {
                chart: { type: 'donut', height: 320 },
                series: data.faturamento_por_uf.map(d => d.total),
                labels: data.faturamento_por_uf.map(d => d.uf),
                legend: { position: 'bottom' },
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { renderUfEmptyState(); }
    }

    // Empty-state do "Faturamento por UF": a UF do destinatário (EFD) só existe
    // depois de enriquecer o cadastro via consulta de CNPJ — o plano grátis já
    // traz a UF. Mostra a dica + atalho grande para consultar.
    function renderUfEmptyState() {
        const el = document.getElementById('chart-faturamento-uf');
        if (!el) return;
        el.innerHTML = `
            <div class="flex flex-col items-center justify-center h-full text-center px-4 py-6">
                <svg class="w-10 h-10 text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"></path>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path>
                </svg>
                <p class="text-sm font-medium text-gray-600 mb-1">Faturamento por UF indisponível</p>
                <p class="text-xs text-gray-400 mb-4 max-w-xs">A UF do destinatário vem do cadastro. Faça uma <strong>consulta de CNPJ</strong> para enriquecer seus participantes — o <strong>plano grátis</strong> já traz a UF.</p>
                <a href="/app/consultas" data-link class="inline-flex items-center gap-2 px-6 py-3 rounded bg-gray-800 text-white text-sm font-semibold hover:bg-gray-700 transition shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    Consultar CNPJs (plano grátis)
                </a>
            </div>`;
    }

    // Gráficos de Compras
    function renderComprasCharts(data) {
        // Entradas vs Saídas
        if (data.entradas_vs_saidas && data.entradas_vs_saidas.length > 0) {
            renderChart('chart-entradas-saidas', {
                chart: { type: 'bar', height: 320, stacked: false, toolbar: { show: false } },
                series: [
                    { name: 'Entradas', data: data.entradas_vs_saidas.map(d => d.entradas) },
                    { name: 'Saídas', data: data.entradas_vs_saidas.map(d => d.saidas) }
                ],
                xaxis: {
                    categories: data.entradas_vs_saidas.map(d => d.mes_formatado)
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                plotOptions: { bar: { horizontal: false, columnWidth: '50%' } },
                dataLabels: { enabled: false },
                colors: ['#047857', '#b45309'],
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { setEmptyChart('chart-entradas-saidas'); }

        // Top Fornecedores
        if (data.top_fornecedores && data.top_fornecedores.length > 0) {
            renderChart('chart-top-fornecedores', {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Valor',
                    data: data.top_fornecedores.map(d => d.total)
                }],
                xaxis: {
                    categories: data.top_fornecedores.map(d => truncate(d.razao_social || d.cnpj, 20)),
                    labels: { rotate: -45, style: { fontSize: '10px' } }
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                plotOptions: { bar: { horizontal: false, columnWidth: '60%' } },
                dataLabels: { enabled: false },
                colors: ['#b45309'],
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { setEmptyChart('chart-top-fornecedores'); }

        // Devoluções
        if (data.devolucoes && data.devolucoes.length > 0) {
            renderChart('chart-devolucoes', {
                chart: { type: 'line', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Devoluções',
                    data: data.devolucoes.map(d => d.valor_devolucoes)
                }],
                xaxis: {
                    categories: data.devolucoes.map(d => d.mes_formatado)
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                stroke: { curve: 'smooth', width: 2 },
                markers: { size: 4 },
                colors: ['#dc2626'],
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { setEmptyChart('chart-devolucoes'); }
    }

    // Gráficos de Tributos
    function renderTributosCharts(data) {
        // Carga Tributária Mensal
        if (data.carga_tributaria && data.carga_tributaria.length > 0) {
            renderChart('chart-carga-tributaria', {
                chart: { type: 'bar', height: 320, toolbar: { show: false }, fontFamily: 'inherit' },
                series: [
                    { name: 'Faturamento', data: data.carga_tributaria.map(d => d.faturamento) },
                    { name: 'Tributos', data: data.carga_tributaria.map(d => d.tributos_total) }
                ],
                plotOptions: { bar: { columnWidth: '42%', borderRadius: 4, borderRadiusApplication: 'end' } },
                stroke: { show: false },
                dataLabels: { enabled: false },
                colors: ['#cbd5e1', '#334155'],
                grid: {
                    borderColor: '#f1f5f9',
                    strokeDashArray: 4,
                    xaxis: { lines: { show: false } },
                    padding: { left: 8, right: 8, top: 0 }
                },
                xaxis: {
                    categories: data.carga_tributaria.map(d => d.mes_formatado),
                    axisBorder: { show: false },
                    axisTicks: { show: false },
                    labels: { style: { colors: '#94a3b8', fontSize: '11px' } }
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val), style: { colors: '#94a3b8', fontSize: '11px' } }
                },
                legend: { position: 'top', horizontalAlign: 'right', fontSize: '12px', labels: { colors: '#64748b' }, markers: { radius: 12 } },
                tooltip: { y: { formatter: (val) => formatCurrency(val) } }
            });
        } else { setEmptyChart('chart-carga-tributaria'); }

        // Tributos por Tipo
        if (data.tributos_por_tipo && data.tributos_por_tipo.length > 0) {
            const tributosFiltrados = data.tributos_por_tipo.filter(d => d.valor > 0);
            if (tributosFiltrados.length > 0) {
                renderChart('chart-tributos-tipo', {
                    chart: { type: 'pie', height: 320 },
                    series: tributosFiltrados.map(d => d.valor),
                    labels: tributosFiltrados.map(d => d.tipo),
                    legend: { position: 'bottom' },
                    colors: ['#374151', '#047857', '#b45309', '#dc2626', '#7c3aed', '#0891b2', '#ea580c', '#65a30d', '#db2777', '#4f46e5'],
                    tooltip: {
                        y: { formatter: (val) => formatCurrency(val) }
                    }
                });
            } else { setEmptyChart('chart-tributos-tipo'); }
        } else { setEmptyChart('chart-tributos-tipo'); }

        // Alíquota Efetiva
        if (data.carga_tributaria && data.carga_tributaria.length > 0) {
            renderChart('chart-aliquota-efetiva', {
                chart: { type: 'area', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Alíquota Efetiva',
                    data: data.carga_tributaria.map(d => d.aliquota_efetiva)
                }],
                xaxis: {
                    categories: data.carga_tributaria.map(d => d.mes_formatado)
                },
                yaxis: {
                    labels: { formatter: (val) => val.toFixed(2) + '%' },
                    min: 0,
                    max: 50
                },
                dataLabels: { enabled: false },
                stroke: { curve: 'smooth', width: 2 },
                fill: { type: 'gradient', gradient: { opacityFrom: 0.4, opacityTo: 0.1 } },
                colors: ['#374151'],
                tooltip: {
                    y: { formatter: (val) => val.toFixed(2) + '%' }
                }
            });
        } else { setEmptyChart('chart-aliquota-efetiva'); }
    }

    // Gráficos EFD
    function renderEfdCharts(data) {
        const kpis = data.kpis || {};

        // Atualiza KPIs consolidados (dados EFD)
        setKpi('kpi-aquisicoes-notas', (kpis.total_entradas_notas || 0).toLocaleString('pt-BR') + ' notas recebidas');
        setKpi('kpi-tributacao-efd', formatCompactCurrency(kpis.carga_tributaria || 0));
        setKpi('kpi-saldo-entradas', formatCompactCurrency(kpis.total_entradas_valor || 0));
        setKpi('kpi-saldo-saidas', formatCompactCurrency(kpis.total_saidas_valor || 0));

        const saldo = kpis.saldo_liquido || 0;
        const saldoEl = document.getElementById('kpi-saldo');
        if (saldoEl) {
            saldoEl.textContent = formatCompactCurrency(saldo);
            saldoEl.className = saldoEl.className.replace(/text-(gray|rose)-\d+/g, '');
            saldoEl.classList.add(saldo >= 0 ? 'text-gray-900' : 'text-rose-600');
        }

        // Barra de métricas secundárias
        setKpi('kpi-sec-participantes', kpis.participantes_ativos || 0);
        setKpi('kpi-sec-sem-itens', kpis.notas_sem_itens || 0);

        const riscoVal = kpis.notas_em_risco || 0;
        const riscoEl = document.getElementById('kpi-sec-risco');
        if (riscoEl) {
            riscoEl.textContent = riscoVal;
            riscoEl.className = riscoEl.className.replace(/text-(rose|gray)-\d+/g, '');
            riscoEl.classList.add(riscoVal > 0 ? 'text-rose-600' : 'text-gray-900');
        }

        // Fluxo Mensal
        if (data.fluxo_mensal && data.fluxo_mensal.length > 0) {
            renderChart('chart-efd-fluxo', {
                chart: { type: 'bar', height: 320, stacked: false, toolbar: { show: false } },
                series: [
                    { name: 'Entradas', data: data.fluxo_mensal.map(d => d.entradas) },
                    { name: 'Saídas', data: data.fluxo_mensal.map(d => d.saidas) }
                ],
                xaxis: {
                    categories: data.fluxo_mensal.map(d => d.label)
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                plotOptions: { bar: { horizontal: false, columnWidth: '50%' } },
                dataLabels: { enabled: false },
                colors: ['#047857', '#b45309'],
                tooltip: {
                    y: { formatter: (val) => formatCurrency(val) }
                }
            });
        } else { setEmptyChart('chart-efd-fluxo'); }

        // Volume por Bloco
        const blocos = data.volume_blocos || {};
        const ns = blocos.notas_servicos || blocos.A || { notas: 0, valor: 0 };
        const nm = blocos.notas_mercadorias || blocos.C || { notas: 0, valor: 0 };
        const nt = blocos.notas_transportes || blocos.D || { notas: 0, valor: 0 };
        const totalBlocos = (ns.notas || 0) + (nm.notas || 0) + (nt.notas || 0);
        const blcoEl = document.getElementById('chart-efd-blocos');
        if (blcoEl) {
            if (totalBlocos === 0) {
                blcoEl.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">Sem dados</div>';
            } else {
                renderChart('chart-efd-blocos', {
                    chart: { type: 'donut', height: 320 },
                    series: [ns.valor, nm.valor, nt.valor],
                    labels: ['Serviços', 'Mercadorias', 'Transportes'],
                    legend: { position: 'bottom' },
                    tooltip: {
                        y: { formatter: (val) => formatCurrency(val) }
                    }
                });
            }
        }

        // Tributos por Tipo EFD
        if (data.tributos_por_tipo) {
            const tributosEfd = data.tributos_por_tipo.filter(d => d.valor > 0);
            if (tributosEfd.length > 0) {
                renderChart('chart-efd-tributos', {
                    chart: { type: 'pie', height: 320 },
                    series: tributosEfd.map(d => d.valor),
                    labels: tributosEfd.map(d => d.tipo),
                    legend: { position: 'bottom' },
                    colors: ['#374151', '#b45309', '#dc2626'],
                    tooltip: {
                        y: { formatter: (val) => formatCurrency(val) }
                    }
                });
            } else {
                const tributosEl = document.getElementById('chart-efd-tributos');
                if (tributosEl) {
                    tributosEl.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">Sem dados tributários</div>';
                }
            }
        }

        // Top Fornecedores EFD
        if (data.top_fornecedores && data.top_fornecedores.length > 0) {
            renderChart('chart-efd-fornecedores', {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Valor',
                    data: data.top_fornecedores.map(d => d.total_valor)
                }],
                xaxis: {
                    categories: data.top_fornecedores.map(d => truncate(d.razao_social || d.cnpj_cpf, 20)),
                    labels: { rotate: -45, style: { fontSize: '10px' } }
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                plotOptions: { bar: { horizontal: false, columnWidth: '60%' } },
                dataLabels: { enabled: false },
                colors: ['#b45309'],
                tooltip: {
                    custom: function({ series, seriesIndex, dataPointIndex }) {
                        const d = data.top_fornecedores[dataPointIndex];
                        const irregularBadge = d.irregular ? ' <span style="color:#ef4444">[IRREGULAR]</span>' : '';
                        return '<div class="p-2 text-xs">'
                            + '<b>' + (d.razao_social || d.cnpj_cpf) + '</b>' + irregularBadge
                            + '<br>' + formatCurrency(d.total_valor) + ' (' + d.total_notas + ' notas)'
                            + '</div>';
                    }
                }
            });
        } else { setEmptyChart('chart-efd-fornecedores'); }

        // Top Clientes EFD
        if (data.top_clientes && data.top_clientes.length > 0) {
            renderChart('chart-efd-clientes', {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                series: [{
                    name: 'Valor',
                    data: data.top_clientes.map(d => d.total_valor)
                }],
                xaxis: {
                    categories: data.top_clientes.map(d => truncate(d.razao_social || d.cnpj_cpf, 20)),
                    labels: { rotate: -45, style: { fontSize: '10px' } }
                },
                yaxis: {
                    labels: { formatter: (val) => formatAxisCurrency(val) }
                },
                plotOptions: { bar: { horizontal: false, columnWidth: '60%' } },
                dataLabels: { enabled: false },
                colors: ['#047857'],
                tooltip: {
                    custom: function({ series, seriesIndex, dataPointIndex }) {
                        const d = data.top_clientes[dataPointIndex];
                        const irregularBadge = d.irregular ? ' <span style="color:#ef4444">[IRREGULAR]</span>' : '';
                        return '<div class="p-2 text-xs">'
                            + '<b>' + (d.razao_social || d.cnpj_cpf) + '</b>' + irregularBadge
                            + '<br>' + formatCurrency(d.total_valor) + ' (' + d.total_notas + ' notas)'
                            + '</div>';
                    }
                }
            });
        } else { setEmptyChart('chart-efd-clientes'); }
    }

    // Gráficos e lógica da tab Participantes
    function renderParticipantesCharts(data) {
        participantesData = data;
        tipoAtivo = 'fornecedores';
        participanteAberto = null;

        renderConcentracaoAlertas(data.concentracao || {});
        renderTabelaParticipantes(data.fornecedores || []);
    }

    function setupParticipantes() {
        const btnF = document.getElementById('btn-fornecedores');
        const btnC = document.getElementById('btn-clientes');
        const fechar = document.getElementById('fechar-ficha');
        const tbody = document.getElementById('tabela-participantes');

        if (btnF) btnF.onclick = () => setTipoParticipante('fornecedores');
        if (btnC) btnC.onclick = () => setTipoParticipante('clientes');
        if (fechar) fechar.onclick = fecharFicha;

        if (tbody) {
            tbody.onclick = (e) => {
                const btn = e.target.closest('.btn-ficha');
                if (!btn) return;
                const row = btn.closest('.participante-row');
                if (row) abrirFicha(parseInt(row.dataset.id, 10));
            };
        }

        const fichaTbody = document.getElementById('ficha-ultimas-notas');
        if (fichaTbody) {
            fichaTbody.onclick = (e) => {
                const menuBtn = e.target.closest('.btn-acoes-nota');
                if (menuBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    alternarMenuUltimaNota(menuBtn);
                    return;
                }

                const actionLink = e.target.closest('.nota-acao-link');
                if (!actionLink) return;

                e.preventDefault();
                e.stopPropagation();

                const action = actionLink.dataset.action;
                const participanteId = parseInt(actionLink.dataset.participanteId, 10);
                const sefazUrl = actionLink.dataset.sefazUrl;

                fecharMenuUltimaNota();

                const notaId = parseInt(actionLink.dataset.notaId, 10);

                if (action === 'nota' && notaId) {
                    window.location.href = `/app/notas/efd/${notaId}`;
                    return;
                }

                if (action === 'sefaz' && sefazUrl) {
                    window.open(sefazUrl, '_blank', 'noopener,noreferrer');
                }
            };
        }

        if (!document.body.dataset.biNotaMenuBound) {
            document.body.dataset.biNotaMenuBound = '1';
            document.addEventListener('click', (e) => {
                if (!e.target.closest('.nota-acoes-menu')) {
                    fecharMenuUltimaNota();
                }
            });
        }
    }

    function setTipoParticipante(tipo) {
        tipoAtivo = tipo;
        fecharMenuUltimaNota();
        const btnF = document.getElementById('btn-fornecedores');
        const btnC = document.getElementById('btn-clientes');
        if (btnF && btnC) {
            if (tipo === 'fornecedores') {
                btnF.className = 'px-4 py-2 rounded text-sm font-medium bg-gray-800 text-white hover:bg-gray-700';
                btnC.className = 'px-4 py-2 rounded text-sm font-medium bg-white border border-gray-300 text-gray-600 hover:bg-gray-50';
            } else {
                btnC.className = 'px-4 py-2 rounded text-sm font-medium bg-gray-800 text-white hover:bg-gray-700';
                btnF.className = 'px-4 py-2 rounded text-sm font-medium bg-white border border-gray-300 text-gray-600 hover:bg-gray-50';
            }
        }
        fecharFicha();
        const lista = participantesData ? (participantesData[tipo] || []) : [];
        renderTabelaParticipantes(lista);
    }

    function alternarMenuUltimaNota(button) {
        const menu = button.closest('.nota-acoes-menu');
        if (!menu) return;

        if (menuUltimaNotaAberto && menuUltimaNotaAberto !== menu) {
            menuUltimaNotaAberto.classList.remove('is-open');
            const previousPanel = menuUltimaNotaAberto.querySelector('.nota-acoes-panel');
            if (previousPanel) previousPanel.classList.add('hidden');
        }

        const panel = menu.querySelector('.nota-acoes-panel');
        if (!panel) return;

        const isOpen = menu.classList.contains('is-open');
        if (isOpen) {
            menu.classList.remove('is-open');
            panel.classList.add('hidden');
            menuUltimaNotaAberto = null;
            return;
        }

        menu.classList.add('is-open');
        panel.classList.remove('hidden');
        menuUltimaNotaAberto = menu;
    }

    function fecharMenuUltimaNota() {
        if (!menuUltimaNotaAberto) return;

        menuUltimaNotaAberto.classList.remove('is-open');
        const panel = menuUltimaNotaAberto.querySelector('.nota-acoes-panel');
        if (panel) panel.classList.add('hidden');
        menuUltimaNotaAberto = null;
    }

    function renderConcentracaoAlertas(concentracao) {
        const container = document.getElementById('concentracao-alertas');
        if (!container) return;

        const tipos = [
            { key: 'fornecedores', label: 'Fornecedores' },
            { key: 'clientes', label: 'Clientes' },
        ];

        container.innerHTML = tipos.map(({ key, label }) => {
            const c = concentracao[key] || { top5_percentual: 0, top5_valor: 0, total_valor: 0 };
            const pct = c.top5_percentual || 0;
            let corClasse = 'bg-white border border-gray-300 border-l-4 border-l-green-500 text-gray-700';
            let corBarra = 'bg-green-500';
            if (pct >= 80) {
                corClasse = 'bg-white border border-gray-300 border-l-4 border-l-red-500 text-gray-700';
                corBarra = 'bg-red-500';
            } else if (pct >= 50) {
                corClasse = 'bg-white border border-gray-300 border-l-4 border-l-amber-500 text-gray-700';
                corBarra = 'bg-amber-500';
            }

            return `<div class="rounded p-4 ${corClasse}">
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Concentração ${label}</p>
                <p class="text-lg font-bold text-gray-900 mb-1">${pct}%</p>
                <p class="text-xs text-gray-500 mb-2">Top 5 respondem por ${pct}% do total (${formatCurrency(c.top5_valor)} de ${formatCurrency(c.total_valor)})</p>
                <div class="h-2 rounded-full bg-gray-200">
                    <div class="h-2 rounded-full ${corBarra}" style="width:${Math.min(pct, 100)}%"></div>
                </div>
            </div>`;
        }).join('');
    }

    // Recebe a lista completa, reseta pra página 1 e renderiza a fatia.
    function renderTabelaParticipantes(lista) {
        participantesListaAtual = Array.isArray(lista) ? lista : [];
        participantesPagina = 1;
        renderParticipantesPagina();
    }

    // Renderiza só a página atual da lista (paginação client-side: sem reload, sem rolar a tela).
    function renderParticipantesPagina() {
        const tbody = document.getElementById('tabela-participantes');
        const empty = document.getElementById('participantes-empty');
        if (!tbody) return;

        const lista = participantesListaAtual;

        if (!lista || lista.length === 0) {
            tbody.innerHTML = '';
            if (empty) empty.classList.remove('hidden');
            renderParticipantesPaginacao(0, 0);
            return;
        }
        if (empty) empty.classList.add('hidden');

        const totalPaginas = Math.max(1, Math.ceil(lista.length / PARTICIPANTES_POR_PAGINA));
        if (participantesPagina > totalPaginas) participantesPagina = totalPaginas;
        if (participantesPagina < 1) participantesPagina = 1;

        const inicio = (participantesPagina - 1) * PARTICIPANTES_POR_PAGINA;
        const fim = inicio + PARTICIPANTES_POR_PAGINA;
        const pagina = lista.slice(inicio, fim);

        // maxValor é global (1º colocado), pra barra de proporção ficar consistente entre páginas.
        const maxValor = lista[0].total_valor || 1;

        tbody.innerHTML = pagina.map((p, idx) => {
            const rank = inicio + idx + 1; // rank global, não reinicia por página
            const pctBarra = maxValor > 0 ? Math.round((p.total_valor / maxValor) * 100) : 0;
            const irregularBadge = p.irregular
                ? '<span class="ml-1 px-1.5 py-0.5 rounded text-xs text-white" style="background-color: #dc2626">Irregular</span>'
                : '';
            const regimeBadge = p.regime
                ? `<span class="ml-1 px-1.5 py-0.5 rounded text-xs text-white" style="background-color: #374151">${p.regime}</span>`
                : '';

            return `<tr class="hover:bg-gray-50 transition-colors participante-row" data-id="${p.participante_id}">
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-gray-400 font-mono text-xs">${rank}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3">
                    <div class="font-medium text-gray-900">${p.razao_social || p.cnpj_cpf || '—'}${irregularBadge}${regimeBadge}</div>
                    <div class="text-xs text-gray-400 mt-0.5">${p.cnpj_cpf || ''}</div>
                    <div class="mt-1 h-1.5 rounded-full bg-gray-100 w-full max-w-xs">
                        <div class="h-1.5 rounded-full bg-gray-400" style="width:${pctBarra}%"></div>
                    </div>
                </td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-gray-900">${formatCurrency(p.total_valor)}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-600">${p.total_notas}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-600">${formatCurrency(p.ticket_medio)}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-600">${p.percentual}%</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-center sticky right-0 bg-white">
                    <button class="btn-ficha px-2 py-1 rounded text-xs text-white" style="background-color: #374151">
                        Ver ficha &#9658;
                    </button>
                </td>
            </tr>`;
        }).join('');

        renderParticipantesPaginacao(totalPaginas, lista.length);
    }

    // Monta os controles de paginação (Anterior / página x de y / Próxima).
    function renderParticipantesPaginacao(totalPaginas, totalItens) {
        const box = document.getElementById('participantes-paginacao');
        if (!box) return;

        if (totalPaginas <= 1) {
            box.innerHTML = '';
            box.classList.add('hidden');
            return;
        }
        box.classList.remove('hidden');

        const inicio = (participantesPagina - 1) * PARTICIPANTES_POR_PAGINA + 1;
        const fim = Math.min(participantesPagina * PARTICIPANTES_POR_PAGINA, totalItens);
        const prevDisabled = participantesPagina <= 1;
        const nextDisabled = participantesPagina >= totalPaginas;

        const btnCls = 'px-3 py-1.5 text-[10px] rounded border transition';
        const btnAtivo = 'text-gray-700 bg-white border-gray-300 hover:bg-gray-50';
        const btnInativo = 'text-gray-400 bg-gray-100 border-gray-200 cursor-default';

        box.innerHTML = `
            <span class="text-[10px] text-gray-500 uppercase tracking-wide">Mostrando ${inicio}-${fim} de ${totalItens}</span>
            <div class="flex items-center gap-1">
                <button type="button" id="participantes-prev" class="${btnCls} ${prevDisabled ? btnInativo : btnAtivo}" ${prevDisabled ? 'disabled' : ''}>Anterior</button>
                <span class="px-2 text-[10px] text-gray-500">${participantesPagina}/${totalPaginas}</span>
                <button type="button" id="participantes-next" class="${btnCls} ${nextDisabled ? btnInativo : btnAtivo}" ${nextDisabled ? 'disabled' : ''}>Próxima</button>
            </div>`;

        const prev = document.getElementById('participantes-prev');
        const next = document.getElementById('participantes-next');
        if (prev) prev.onclick = () => { if (participantesPagina > 1) { participantesPagina--; renderParticipantesPagina(); } };
        if (next) next.onclick = () => { if (participantesPagina < totalPaginas) { participantesPagina++; renderParticipantesPagina(); } };
    }

    async function abrirFicha(participanteId) {
        const painel = document.getElementById('ficha-participante');
        const loading = document.getElementById('ficha-loading');
        const content = document.getElementById('ficha-content');
        if (!painel) return;

        // Toggle: clicar 2x no mesmo fecha
        if (participanteAberto === participanteId) {
            fecharFicha();
            return;
        }
        participanteAberto = participanteId;

        // Destaca linha
        document.querySelectorAll('.participante-row').forEach(r => r.classList.remove('bg-gray-50'));
        const linha = document.querySelector(`.participante-row[data-id="${participanteId}"]`);
        if (linha) linha.classList.add('bg-gray-50');

        painel.classList.remove('hidden');
        if (loading) loading.classList.remove('hidden');
        if (content) content.classList.add('hidden');

        painel.scrollIntoView({ behavior: 'smooth', block: 'start' });

        const params = getFilterParams();
        try {
            const resp = await fetch(`/app/bi/participantes/${participanteId}/ficha?${params}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            });
            if (!resp.ok) throw new Error('Erro ao carregar ficha');
            const data = await resp.json();
            if (loading) loading.classList.add('hidden');
            renderFichaParticipante(data);
            if (content) content.classList.remove('hidden');
        } catch (e) {
            if (loading) loading.classList.add('hidden');
            if (painel) painel.innerHTML += '<p class="text-red-500 text-sm mt-2">Erro ao carregar ficha.</p>';
        }
    }

    function fecharFicha() {
        participanteAberto = null;
        fecharMenuUltimaNota();
        const painel = document.getElementById('ficha-participante');
        if (painel) painel.classList.add('hidden');
        document.querySelectorAll('.participante-row').forEach(r => r.classList.remove('bg-gray-50'));
    }

    function renderFichaParticipante(data) {
        const p = data.participante || {};
        const r = data.resumo || {};

        setKpi('ficha-nome', p.razao_social || p.cnpj_cpf || '—');
        setKpi('ficha-cnpj', p.cnpj_cpf || '—');
        setKpi('ficha-total-notas', r.total_notas || 0);
        setKpi('ficha-entradas', formatCompactCurrency(r.total_entradas || 0));
        setKpi('ficha-saidas', formatCompactCurrency(r.total_saidas || 0));
        setKpi('ficha-tributos', formatCompactCurrency(r.carga_tributaria || 0));
        setKpi('ficha-ticket', formatCompactCurrency(r.ticket_medio || 0));
        setKpi('ficha-ultima-consulta', p.ultima_consulta || 'Nunca');

        // Gráfico de evolução
        const evolucao = data.evolucao_mensal || [];
        if (evolucao.length > 0) {
            renderChart('chart-ficha-evolucao', {
                chart: { type: 'bar', height: 256, stacked: false, toolbar: { show: false } },
                series: [
                    { name: 'Entradas', data: evolucao.map(d => d.entradas) },
                    { name: 'Saídas',   data: evolucao.map(d => d.saidas) },
                ],
                xaxis: { categories: evolucao.map(d => d.label) },
                yaxis: { labels: { formatter: (val) => formatAxisCurrency(val) } },
                plotOptions: { bar: { horizontal: false, columnWidth: '50%' } },
                dataLabels: { enabled: false },
                colors: ['#047857', '#b45309'],
                tooltip: { y: { formatter: (val) => formatCurrency(val) } },
            });
        }

        // Tabela últimas notas
        const tbody = document.getElementById('ficha-ultimas-notas');
        if (tbody) {
            fecharMenuUltimaNota();
            const notas = data.ultimas_notas || [];
            if (notas.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="px-3 py-4 text-center text-gray-400">Nenhuma nota</td></tr>';
            } else {
                tbody.innerHTML = notas.map(n => {
                    const corTipoStyle = n.tipo_nota === 'E' ? 'background-color: #047857' : 'background-color: #b45309';
                    const corTipo = 'text-white';
                    const numSerie = (n.numero || '—') + (n.serie ? ' / ' + n.serie : '');
                    const sefazUrl = n.chave_acesso
                        ? `https://www.nfe.fazenda.gov.br/portal/consultaRecaptcha.aspx?tipoConsulta=completa&tipoConteudo=XbSeqxE8pl8=&nfe=${n.chave_acesso}`
                        : null;
                    const sefazItem = sefazUrl
                        ? `<a href="${sefazUrl}"
                               target="_blank"
                               rel="noopener noreferrer"
                               class="nota-acao-link block px-3 py-2 text-xs text-gray-900 hover:bg-gray-50 hover:text-gray-600 hover:underline text-left"
                               data-action="sefaz"
                               data-participante-id="${n.participante_id}"
                               data-sefaz-url="${sefazUrl}">
                                SEFAZ
                           </a>`
                        : `<span class="block px-3 py-2 text-xs text-gray-300 text-left cursor-not-allowed">SEFAZ</span>`;
                    const acaoBtn = `<div class="nota-acoes-menu relative inline-block text-left">
                        <button type="button"
                            class="btn-acoes-nota inline-flex items-center justify-center w-8 h-8 text-gray-600 bg-white border border-gray-300 rounded hover:bg-gray-50 hover:text-gray-900"
                            title="Ações"
                            aria-label="Abrir ações da nota">
                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="5" cy="12" r="1.75"></circle>
                                <circle cx="12" cy="12" r="1.75"></circle>
                                <circle cx="19" cy="12" r="1.75"></circle>
                            </svg>
                        </button>
                        <div class="nota-acoes-panel hidden absolute right-0 z-20 mt-1 min-w-[160px] bg-white border border-gray-300 rounded shadow-sm overflow-hidden">
                            <a href="/app/participante/${n.participante_id}#notas-fiscais" data-link
                               class="nota-acao-link block px-3 py-2 text-xs text-gray-900 hover:bg-gray-50 hover:text-gray-600 hover:underline text-left"
                               data-action="nota"
                               data-participante-id="${n.participante_id}"
                               data-nota-id="${n.id}">
                                Ver Nota
                            </a>
                            ${sefazItem}
                        </div>
                    </div>`;
                    return `<tr class="hover:bg-gray-50">
                        <td class="px-3 py-2 text-gray-900 font-medium whitespace-nowrap">${numSerie}</td>
                        <td class="px-3 py-2 text-gray-600 whitespace-nowrap">${n.data_emissao}</td>
                        <td class="px-3 py-2"><span class="px-1.5 py-0.5 rounded text-xs font-medium ${corTipo}" style="${corTipoStyle}">${n.tipo_nota}</span></td>
                        <td class="px-3 py-2 text-gray-500 whitespace-nowrap">${n.modelo || '—'}</td>
                        <td class="px-3 py-2 text-gray-500">${n.cfop || '—'}</td>
                        <td class="px-3 py-2 text-right font-medium text-gray-800 whitespace-nowrap">${formatCurrency(n.vl_doc)}</td>
                        <td class="px-3 py-2 text-center">${acaoBtn}</td>
                    </tr>`;
                }).join('');
            }
        }
    }

    // =========================================================================
    // Módulo Riscos
    // =========================================================================

    function renderRiscosCharts(data) {
        renderScoreCarteira(data.score_carteira || {});
        renderGapImportacoes(data.gap_importacoes || []);
        renderTabelaIrregulares(data.fornecedores_irregulares || []);
        renderTabelaMudancas(data.mudancas_regime || []);
        renderTabelaNotasRisco(data.notas_em_risco || []);
    }

    function renderScoreCarteira(score) {
        const pctRegular = score.percentual_regular || 0;
        const irregulares = score.irregulares || 0;

        const corPctEl = document.getElementById('score-percentual-regular');
        if (corPctEl) {
            corPctEl.textContent = pctRegular + '%';
            corPctEl.className = corPctEl.className.replace(/text-(green|amber|red)-\d+/, '');
            corPctEl.classList.add(pctRegular >= 90 ? 'text-green-600' : pctRegular >= 70 ? 'text-amber-600' : 'text-red-600');
        }

        const irregEl = document.getElementById('score-irregulares');
        if (irregEl) {
            irregEl.textContent = irregulares;
            irregEl.className = irregEl.className.replace(/text-(gray|red)-\d+/, '');
            irregEl.classList.add(irregulares === 0 ? 'text-gray-900' : 'text-red-600');
        }

        setKpi('score-total-participantes', score.participantes_ativos || 0);
        setKpi('score-valor-risco', formatCompactCurrency(score.valor_total_em_risco || 0));
    }

    function renderGapImportacoes(gaps) {
        const el = document.getElementById('gap-importacoes');
        if (!el || !gaps.length) return;

        const linhas = gaps.map(g => {
            const fiscal = g.tem_fiscal
                ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs text-white" style="background-color: #047857">&#10003; Fiscal</span>'
                : '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs text-white" style="background-color: #9ca3af">&mdash;</span>';
            const contrib = g.tem_contrib
                ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs text-white" style="background-color: #047857">&#10003; Contrib.</span>'
                : '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs text-white" style="background-color: #9ca3af">&mdash;</span>';
            const gapBadge = g.gap
                ? '<span class="inline-flex items-center px-2 py-0.5 rounded text-xs text-white" style="background-color: #dc2626">GAP</span>'
                : '';
            return `<td class="px-3 py-2 text-center align-top">
                <p class="text-xs font-medium text-gray-600 mb-1">${g.label}</p>
                <div class="flex flex-col gap-1 items-center">${fiscal}${contrib}${gapBadge}</div>
            </td>`;
        });

        el.innerHTML = `<table class="min-w-[900px] w-full text-xs"><tbody><tr>${linhas.join('')}</tr></tbody></table>`;
        setupScrollFade(el);
    }

    // =========================================================================
    // Paginação client-side genérica para tabelas renderizadas em container.
    // Fatia o array já carregado e monta um rodapé de paginação num elemento
    // irmão (fora do overflow-x). Sem reload, sem mover a tela.
    // =========================================================================
    const _tabelaPaginadaState = {}; // { [containerId]: { lista, pagina } }

    function renderTabelaPaginada(cfg) {
        // cfg: { containerId, paginacaoId, lista, perPage, emptyHtml, buildTableHtml(pageItems, inicioFatia) }
        const el = document.getElementById(cfg.containerId);
        const box = cfg.paginacaoId ? document.getElementById(cfg.paginacaoId) : null;
        if (!el) return;

        const st = _tabelaPaginadaState[cfg.containerId] || { pagina: 1 };
        st.lista = Array.isArray(cfg.lista) ? cfg.lista : [];
        _tabelaPaginadaState[cfg.containerId] = st;

        function paint() {
            const listaCompleta = st.lista;
            if (!listaCompleta.length) {
                el.innerHTML = cfg.emptyHtml;
                if (box) { box.innerHTML = ''; box.classList.add('hidden'); }
                return;
            }

            const totalPaginas = Math.max(1, Math.ceil(listaCompleta.length / cfg.perPage));
            if (st.pagina > totalPaginas) st.pagina = totalPaginas;
            if (st.pagina < 1) st.pagina = 1;

            const inicioFatia = (st.pagina - 1) * cfg.perPage;
            const pageItems = listaCompleta.slice(inicioFatia, inicioFatia + cfg.perPage);

            el.innerHTML = cfg.buildTableHtml(pageItems, inicioFatia);
            setupScrollFade(el);

            if (!box) return;
            if (totalPaginas <= 1) {
                box.innerHTML = '';
                box.classList.add('hidden');
                return;
            }
            box.classList.remove('hidden');
            const de = inicioFatia + 1;
            const ate = inicioFatia + pageItems.length;
            const prevDisabled = st.pagina <= 1;
            const nextDisabled = st.pagina >= totalPaginas;
            const btnCls = 'px-3 py-1.5 text-[10px] rounded border transition';
            const btnAtivo = 'text-gray-700 bg-white border-gray-300 hover:bg-gray-50';
            const btnInativo = 'text-gray-400 bg-gray-100 border-gray-200 cursor-default';
            box.innerHTML = `
                <span class="text-[10px] text-gray-500 uppercase tracking-wide">Mostrando ${de}-${ate} de ${listaCompleta.length}</span>
                <div class="flex items-center gap-1">
                    <button type="button" class="bi-pag-prev ${btnCls} ${prevDisabled ? btnInativo : btnAtivo}" ${prevDisabled ? 'disabled' : ''}>Anterior</button>
                    <span class="px-2 text-[10px] text-gray-500">${st.pagina}/${totalPaginas}</span>
                    <button type="button" class="bi-pag-next ${btnCls} ${nextDisabled ? btnInativo : btnAtivo}" ${nextDisabled ? 'disabled' : ''}>Próxima</button>
                </div>`;
            const prev = box.querySelector('.bi-pag-prev');
            const next = box.querySelector('.bi-pag-next');
            if (prev) prev.onclick = () => { if (st.pagina > 1) { st.pagina--; paint(); } };
            if (next) next.onclick = () => { if (st.pagina < totalPaginas) { st.pagina++; paint(); } };
        }

        st.pagina = 1; // nova lista → volta pra primeira página
        paint();
    }

    function renderTabelaIrregulares(lista) {
        renderTabelaPaginada({
            containerId: 'tabela-irregulares-container',
            paginacaoId: 'irregulares-paginacao',
            lista,
            perPage: 10,
            emptyHtml: '<p class="text-sm text-gray-500 py-4">Nenhum participante irregular encontrado no período.</p>',
            buildTableHtml: (pageItems) => {
                const linhas = pageItems.map(p => `<tr class="hover:bg-gray-50">
                    <td class="px-2 sm:px-4 py-2 sm:py-3">
                        <div class="font-medium text-gray-900">${p.razao_social || p.cnpj_cpf || '—'}</div>
                        <div class="text-xs text-gray-400">${p.cnpj_cpf || ''}</div>
                    </td>
                    <td class="px-2 sm:px-4 py-2 sm:py-3 text-center">
                        <span class="px-2 py-0.5 rounded text-xs text-white" style="background-color: #dc2626">${p.situacao || '—'}</span>
                    </td>
                    <td class="px-2 sm:px-4 py-2 sm:py-3 text-xs text-gray-500">${p.regime || '—'}</td>
                    <td class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-red-700">${formatCurrency(p.valor_em_risco)}</td>
                    <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-600">${p.total_notas}</td>
                    <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-400 text-xs">${p.ultima_nota || '—'}</td>
                </tr>`).join('');
                return `<table class="min-w-[650px] w-full divide-y divide-gray-200 text-xs sm:text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Participante</th>
                                <th class="px-2 sm:px-4 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Situação</th>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Regime</th>
                                <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor em Risco</th>
                                <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Notas</th>
                                <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Última Nota</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">${linhas}</tbody>
                    </table>`;
            },
        });
    }

    function renderTabelaMudancas(lista) {
        renderTabelaPaginada({
            containerId: 'tabela-mudancas-container',
            paginacaoId: 'mudancas-paginacao',
            lista,
            perPage: 10,
            emptyHtml: '<p class="text-sm text-gray-400 py-4">Nenhuma atualização de cadastro nos últimos 90 dias.</p>',
            buildTableHtml: (pageItems) => {
                const linhas = pageItems.map(p => {
                    const situacaoUpper = (p.situacao_atual || '').toUpperCase();
                    const irregular = p.situacao_atual && !['02', 'ATIVA'].includes(situacaoUpper);
                    const badge = irregular
                        ? `<span class="ml-1 px-1.5 py-0.5 rounded text-xs text-white" style="background-color: #dc2626">Irregular</span>`
                        : '';
                    return `<tr class="hover:bg-gray-50">
                        <td class="px-2 sm:px-4 py-2 sm:py-3">
                            <div class="font-medium text-gray-900">${p.razao_social || p.cnpj_cpf || '—'}${badge}</div>
                            <div class="text-xs text-gray-400">${p.cnpj_cpf || ''}</div>
                        </td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-xs text-gray-600">${p.regime_atual || '—'}</td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-xs text-gray-600">${p.situacao_atual || '—'}</td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-400 text-xs">${p.ultima_atualizacao || '—'}</td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-600">${p.total_notas}</td>
                    </tr>`;
                }).join('');
                return `<table class="min-w-[600px] w-full divide-y divide-gray-200 text-xs sm:text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Participante</th>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Regime</th>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Situação</th>
                                <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Atualizado em</th>
                                <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Notas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">${linhas}</tbody>
                    </table>`;
            },
        });
    }

    function renderTabelaNotasRisco(lista) {
        renderTabelaPaginada({
            containerId: 'tabela-notas-risco-container',
            paginacaoId: 'notas-risco-paginacao',
            lista,
            perPage: 12,
            emptyHtml: '<p class="text-sm text-gray-500 py-4">Nenhuma nota com participante irregular no período.</p>',
            buildTableHtml: (pageItems) => {
                const linhas = pageItems.map(n => {
                    const corTipoStyle = n.tipo_nota === 'E' ? 'background-color: #047857' : 'background-color: #b45309';
                    return `<tr class="hover:bg-gray-50/50 transition-colors">
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-gray-400 text-xs">${n.data_emissao || '—'}</td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3"><span class="px-1.5 py-0.5 rounded text-xs font-medium text-white" style="${corTipoStyle}">${n.tipo_nota}</span></td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3">
                            <div class="font-medium text-gray-900 text-sm">${n.razao_social || n.cnpj_cpf || '—'}</div>
                            <div class="text-xs text-gray-400">${n.cnpj_cpf || ''}</div>
                        </td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-center">
                            <span class="px-2 py-0.5 rounded text-xs text-white" style="background-color: #dc2626">${n.situacao || '—'}</span>
                        </td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-xs text-gray-500">${{notas_servicos:'Serviços',notas_mercadorias:'Mercadorias',notas_transportes:'Transportes'}[n.bloco] || n.bloco}</td>
                        <td class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-gray-900">${formatCurrency(n.vl_doc)}</td>
                    </tr>`;
                }).join('');
                return `<table class="min-w-[650px] w-full divide-y divide-gray-200 text-xs sm:text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Data</th>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tipo</th>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Participante</th>
                                <th class="px-2 sm:px-4 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Situação</th>
                                <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Bloco</th>
                                <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">${linhas}</tbody>
                    </table>`;
            },
        });
    }

    // =========================================================================
    // Módulo Tributário EFD
    // =========================================================================

    function renderTributarioEfdCharts(data) {
        renderTabelaTributarioConsolidado(data.consolidado || {});
        renderGraficoTributarioMensal(data.mensal || []);
        renderGraficoAliquotaEfd(data.aliquota || []);
        renderTabelaTribRegime(data.por_regime || []);
    }

    const FLAG_HEX = { verde: '#16a34a', amarelo: '#b45309', vermelho: '#dc2626', neutro: '#9ca3af', sem_dado: '#9ca3af' };

    function renderApuracaoNotasCharts(data) {
        const mensal = data.mensal || [];
        const t = data.totais || {};
        const totDecl = (t.icms?.declarado || 0) + (t.pis?.declarado || 0) + (t.cofins?.declarado || 0);
        const totComp = (t.icms?.computado || 0) + (t.pis?.computado || 0) + (t.cofins?.computado || 0);
        const delta = totComp - totDecl;
        const pct = totDecl !== 0 ? (delta / totDecl) * 100 : 0;

        setKpi('apn-declarado', formatCurrency(totDecl));
        setKpi('apn-computado', formatCurrency(totComp));
        setKpi('apn-delta', formatCurrency(delta));
        setKpi('apn-delta-pct', pct.toFixed(2) + '%');

        const tbody = document.getElementById('tabela-apn');
        if (tbody) {
            tbody.innerHTML = mensal.map(m => {
                const flags = [m.icms.flag, m.pis.flag, m.cofins.flag];
                let badge;
                if (flags.includes('sem_dado')) {
                    // mês com arquivo de apuração faltando (ex.: PIS/COFINS não importado)
                    const quais = [];
                    if (m.icms.flag === 'sem_dado') quais.push('ICMS');
                    if (m.pis.flag === 'sem_dado' || m.cofins.flag === 'sem_dado') quais.push('PIS/COFINS');
                    badge = `<span class="inline-block px-2 py-0.5 rounded text-white text-[11px] font-medium" style="background-color:#9ca3af" title="Apuração não importada">sem dado: ${quais.join(', ')}</span>`;
                } else {
                    const piorPct = Math.max(Math.abs(m.icms.delta_pct), Math.abs(m.pis.delta_pct), Math.abs(m.cofins.delta_pct));
                    const piorFlag = [m.icms, m.pis, m.cofins].sort((a, b) => Math.abs(b.delta_pct) - Math.abs(a.delta_pct))[0].flag;
                    badge = `<span class="inline-block px-2 py-0.5 rounded text-white text-[11px] font-medium" style="background-color:${FLAG_HEX[piorFlag] || '#9ca3af'}">${piorPct.toFixed(1)}%</span>`;
                }
                return `<tr>
                    <td class="px-3 py-2 text-gray-700">${m.label}</td>
                    <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(m.icms.declarado)}</td>
                    <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(m.icms.computado)}</td>
                    <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(m.pis.declarado)}</td>
                    <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(m.pis.computado)}</td>
                    <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(m.cofins.declarado)}</td>
                    <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(m.cofins.computado)}</td>
                    <td class="px-3 py-2 text-center">${badge}</td>
                </tr>`;
            }).join('');
        }

        if (mensal.length > 0) {
            renderChart('chart-apn-mensal', {
                chart: { type: 'bar', height: 320, toolbar: { show: false } },
                series: [
                    { name: 'Declarado', data: mensal.map(m => Math.round(m.icms.declarado + m.pis.declarado + m.cofins.declarado)) },
                    { name: 'Computado', data: mensal.map(m => Math.round(m.icms.computado + m.pis.computado + m.cofins.computado)) },
                ],
                xaxis: { categories: mensal.map(m => m.label) },
                colors: ['#9ca3af', '#111827'],
                yaxis: { labels: { formatter: (val) => formatAxisCurrency(val) } },
                plotOptions: { bar: { columnWidth: '55%' } },
                dataLabels: { enabled: false },
                tooltip: { y: { formatter: (val) => formatCurrency(val) } },
            });
        } else {
            setEmptyChart('chart-apn-mensal');
        }
    }

    // "Clicar fora limpa o realce": clicar em qualquer lugar que não seja uma
    // barra/ponto dos gráficos de CFOP desfaz a seleção (realce grudado do
    // ApexCharts). Bind único (dataset no body) e self-contained (só window +
    // DOM) → imune à re-execução do IIFE pela navegação SPA.
    function setupCfopDeselect() {
        if (document.body.dataset.biCfopDeselBound) return;
        document.body.dataset.biCfopDeselBound = '1';
        document.addEventListener('click', function (e) {
            if (!window._biCfopSel) return;
            if (e.target.closest('.apexcharts-bar-area, .apexcharts-marker, .apexcharts-series-markers')) return;
            const cfopCharts = window._biCfopCharts || {};
            Object.keys(cfopCharts).forEach(function (id) {
                const c = cfopCharts[id];
                if (!c || !c.w || !c.w.globals) return;
                const sel = c.w.globals.selectedDataPoints || [];
                sel.forEach(function (pts, s) {
                    (pts ? pts.slice() : []).forEach(function (i) {
                        try { c.toggleDataPointSelection(s, i); } catch (err) { /* noop */ }
                    });
                });
            });
            window._biCfopSel = false;
        });
    }

    function renderCfopCharts(data) {
        const ranking = data.ranking || [];

        renderTabelaPaginada({
            containerId: 'tabela-cfop-container',
            paginacaoId: 'cfop-paginacao',
            lista: ranking,
            perPage: 10,
            emptyHtml: '<p class="text-sm text-gray-400 py-4 px-4">Nenhum CFOP no período.</p>',
            buildTableHtml: (pageItems) => {
                const linhas = pageItems.map(r => {
                    const hex = r.tipo === 'entrada' ? '#2563eb' : (r.tipo === 'saida' ? '#16a34a' : '#9ca3af');
                    const tipoLabel = r.tipo === 'entrada' ? 'Entrada' : (r.tipo === 'saida' ? 'Saída' : '—');
                    return `<tr>
                        <td class="px-3 py-2 text-gray-700">${r.descricao}</td>
                        <td class="px-3 py-2 text-center"><span class="inline-block px-2 py-0.5 rounded text-white text-[11px]" style="background-color:${hex}">${tipoLabel}</span></td>
                        <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(r.valor)}</td>
                        <td class="px-3 py-2 text-right text-gray-700">${r.qtd}</td>
                        <td class="px-3 py-2 text-right text-gray-700">${formatCurrency(r.tributos)}</td>
                        <td class="px-3 py-2 text-right text-gray-700">${r.percentual}%</td>
                    </tr>`;
                }).join('');
                return `<table class="min-w-[820px] w-full divide-y divide-gray-200 text-xs sm:text-sm">
                        <thead class="bg-gray-50"><tr>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase">CFOP / Natureza</th>
                            <th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase">Tipo</th>
                            <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase">Valor</th>
                            <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase">Notas</th>
                            <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase">Tributos</th>
                            <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase">% Total</th>
                        </tr></thead>
                        <tbody class="divide-y divide-gray-100">${linhas}</tbody>
                    </table>`;
            },
        });

        // Rastreia se há realce ativo (seleção) em qualquer um dos gráficos CFOP.
        const cfopSelEvent = {
            dataPointSelection: function (event, chartContext, config) {
                const sel = config.selectedDataPoints || [];
                window._biCfopSel = sel.some(function (s) { return s && s.length; });
            },
        };

        const top = ranking.slice(0, 10);
        if (top.length > 0) {
            renderChart('chart-cfop-valor', {
                chart: { type: 'bar', height: 320, toolbar: { show: false }, events: cfopSelEvent },
                plotOptions: { bar: { horizontal: true } },
                series: [{ name: 'Valor', data: top.map(r => Math.round(r.valor)) }],
                xaxis: { categories: top.map(r => r.cfop), labels: { formatter: (val) => formatAxisCurrency(val) } },
                colors: ['#111827'],
                dataLabels: { enabled: false },
                tooltip: { y: { formatter: (val) => formatCurrency(val) } },
            });
        } else {
            setEmptyChart('chart-cfop-valor');
        }

        const t = data.tendencia || { categorias: [], series: [] };
        if (t.series && t.series.length > 0) {
            renderChart('chart-cfop-tendencia', {
                chart: { type: 'line', height: 320, toolbar: { show: false }, events: cfopSelEvent },
                series: t.series,
                xaxis: { categories: t.categorias },
                yaxis: { labels: { formatter: (val) => formatAxisCurrency(val) } },
                tooltip: { y: { formatter: (val) => formatCurrency(val) } },
            });
        } else {
            setEmptyChart('chart-cfop-tendencia');
        }

        // Expõe instâncias num global estável e arma o "clicar fora limpa o realce".
        window._biCfopCharts = {
            'chart-cfop-valor': charts['chart-cfop-valor'],
            'chart-cfop-tendencia': charts['chart-cfop-tendencia'],
        };
        setupCfopDeselect();
    }

    function renderTabelaTributarioConsolidado(consolidado) {
        const el = document.getElementById('tabela-tributario-consolidado');
        if (!el) return;

        const tributos = [
            { label: 'ICMS',   dados: consolidado.icms   || { credito: 0, debito: 0, saldo: 0 } },
            { label: 'PIS',    dados: consolidado.pis    || { credito: 0, debito: 0, saldo: 0 } },
            { label: 'COFINS', dados: consolidado.cofins || { credito: 0, debito: 0, saldo: 0 } },
            { label: 'Total',  dados: consolidado.totais || { credito: 0, debito: 0, saldo: 0 }, bold: true },
        ];

        const linhas = tributos.map(t => {
            const saldo = t.dados.saldo || 0;
            const corSaldo = saldo >= 0 ? 'text-green-700' : 'text-red-700';
            const trClass = t.bold ? 'bg-gray-50 font-semibold' : 'hover:bg-gray-50';
            return `<tr class="${trClass}">
                <td class="px-2 sm:px-4 py-2 sm:py-3 font-medium text-gray-900">${t.label}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-green-700">${formatCurrency(t.dados.credito)}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-red-700">${formatCurrency(t.dados.debito)}</td>
                <td class="px-2 sm:px-4 py-2 sm:py-3 text-right ${corSaldo}">${formatCurrency(saldo)}</td>
            </tr>`;
        }).join('');

        el.innerHTML = `<table class="min-w-[600px] w-full divide-y divide-gray-200 text-xs sm:text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tributo</th>
                        <th class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-green-600">Crédito (Entradas)</th>
                        <th class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-red-600">Débito (Saídas)</th>
                        <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Saldo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">${linhas}</tbody>
            </table>`;
        setupScrollFade(el);
    }

    function renderGraficoTributarioMensal(mensal) {
        const el = document.getElementById('chart-trib-mensal');
        if (!el) return;

        if (!mensal.length) {
            el.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">Sem dados</div>';
            return;
        }

        renderChart('chart-trib-mensal', {
            chart: { type: 'bar', height: 288, stacked: true, toolbar: { show: false } },
            series: [
                { name: 'ICMS',   data: mensal.map(d => d.icms) },
                { name: 'PIS',    data: mensal.map(d => d.pis) },
                { name: 'COFINS', data: mensal.map(d => d.cofins) },
            ],
            xaxis: { categories: mensal.map(d => d.label) },
            yaxis: { labels: { formatter: (val) => formatAxisCurrency(val) } },
            plotOptions: { bar: { horizontal: false, columnWidth: '60%' } },
            dataLabels: { enabled: false },
            colors: ['#374151', '#b45309', '#dc2626'],
            tooltip: { y: { formatter: (val) => formatCurrency(val) } },
        });
    }

    function renderGraficoAliquotaEfd(aliquota) {
        const el = document.getElementById('chart-trib-aliquota');
        if (!el) return;

        if (!aliquota.length) {
            el.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">Sem dados</div>';
            return;
        }

        renderChart('chart-trib-aliquota', {
            chart: { type: 'area', height: 288, toolbar: { show: false } },
            series: [{ name: 'Alíquota Efetiva', data: aliquota.map(d => d.aliquota_efetiva) }],
            xaxis: { categories: aliquota.map(d => d.label) },
            yaxis: { labels: { formatter: (val) => val.toFixed(2) + '%' }, min: 0 },
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            fill: { type: 'gradient', gradient: { opacityFrom: 0.4, opacityTo: 0.1 } },
            colors: ['#374151'],
            tooltip: { y: { formatter: (val) => val.toFixed(2) + '%' } },
        });
    }

    function renderTabelaTribRegime(lista) {
        const el = document.getElementById('tabela-trib-regime');
        if (!el) return;

        if (!lista.length) {
            el.innerHTML = '<p class="text-sm text-gray-400 py-4">Sem dados de notas EFD no período.</p>';
            return;
        }

        const linhas = lista.map(r => `<tr class="hover:bg-gray-50">
            <td class="px-2 sm:px-4 py-2 sm:py-3 font-medium text-gray-900">${r.regime}</td>
            <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-600">${r.total_notas}</td>
            <td class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-gray-900">${formatCurrency(r.vl_total)}</td>
            <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-blue-700">${formatCurrency(r.icms_total)}</td>
            <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-amber-700">${formatCurrency(r.pis_total)}</td>
            <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-red-700">${formatCurrency(r.cofins_total)}</td>
            <td class="px-2 sm:px-4 py-2 sm:py-3 text-right text-gray-500">${r.aliquota_media.toFixed(2)}%</td>
        </tr>`).join('');

        el.innerHTML = `<table class="min-w-[650px] w-full divide-y divide-gray-200 text-xs sm:text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-2 sm:px-4 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Regime</th>
                        <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Notas</th>
                        <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor Total</th>
                        <th class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-gray-900">ICMS</th>
                        <th class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-amber-600">PIS</th>
                        <th class="px-2 sm:px-4 py-2 sm:py-3 text-right font-semibold text-red-600">COFINS</th>
                        <th class="px-2 sm:px-4 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Alíquota Média</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">${linhas}</tbody>
            </table>`;
        setupScrollFade(el);
    }

    // Atualiza elemento KPI pelo ID
    function setKpi(id, value) {
        const el = document.getElementById(id);
        if (el) el.textContent = value;
    }

    // Renderiza um gráfico (cria ou atualiza)
    function renderChart(elementId, options, _retries) {
        const element = document.getElementById(elementId);
        if (!element) return;

        // Guard: ApexCharts CDN ainda não carregou, tentar novamente em 300ms (max 10x)
        if (typeof ApexCharts === 'undefined') {
            _retries = (_retries || 0) + 1;
            if (_retries <= 10) {
                setTimeout(() => renderChart(elementId, options, _retries), 300);
            } else {
                setEmptyChart(elementId, 'Erro ao carregar gráfico');
            }
            return;
        }

        // Destroi gráfico existente
        if (charts[elementId]) {
            try { charts[elementId].destroy(); } catch (e) { /* ignore */ }
            delete charts[elementId];
        }

        // Injeta responsive options para mobile/tablet
        options = mobileChartOptions(options);

        // Cria novo gráfico
        charts[elementId] = new ApexCharts(element, options);
        charts[elementId].render();
    }

    // Utilitários
    // Valor exato SEMPRE com centavos (KPIs, tabelas, tooltips), inclusive grandes.
    function formatCurrency(value) {
        return new Intl.NumberFormat('pt-BR', {
            style: 'currency',
            currency: 'BRL',
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }).format(value);
    }

    // KPIs também exibem o valor completo com centavos (pedido do usuário).
    function formatCompactCurrency(value) {
        return formatCurrency(value);
    }

    // SOMENTE para rótulos de eixo de gráfico, onde o valor completo não cabe:
    // forma abreviada (mi/mil) para não sobrepor os ticks. Tooltips/KPIs usam o valor exato.
    function formatAxisCurrency(value) {
        const abs = Math.abs(value);
        const sign = value < 0 ? '-' : '';
        if (abs >= 1e9) {
            return sign + 'R$ ' + (abs / 1e9).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' bi';
        }
        if (abs >= 1e6) {
            return sign + 'R$ ' + (abs / 1e6).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' mi';
        }
        if (abs >= 1e4) {
            return sign + 'R$ ' + (abs / 1e3).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' mil';
        }
        return formatCurrency(value);
    }

    function truncate(str, length) {
        if (!str) return '';
        return str.length > length ? str.substring(0, length) + '...' : str;
    }

    function setEmptyChart(elementId, message) {
        message = message || 'Sem dados para o período selecionado';
        const el = document.getElementById(elementId);
        if (el) {
            el.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">' + message + '</div>';
        }
    }

    // Aba do BI completo bloqueada pro plano atual (endpoint devolveu 403):
    // skeleton borrado + card explicando o porquê, com CTA pros planos.
    function showTabPaywall(tabName) {
        const tabEl = document.getElementById('tab-' + tabName);
        if (!tabEl) return;
        tabEl.innerHTML = `<div class="relative overflow-hidden rounded" style="min-height:320px">
            <div class="pointer-events-none select-none" style="filter: blur(7px)" aria-hidden="true">
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                    ${'<div class="bg-white rounded border border-gray-300 p-4"><div class="h-3 w-20 rounded bg-gray-200 mb-3"></div><div class="h-6 w-28 rounded bg-gray-300"></div></div>'.repeat(4)}
                </div>
                <div class="bg-white rounded border border-gray-300 p-4"><div class="h-48 rounded bg-gray-100"></div></div>
            </div>
            <div class="absolute inset-0 z-10 flex items-center justify-center p-4" style="background: rgba(243,244,246,.45); backdrop-filter: blur(2px)">
                <div class="bg-white rounded-lg border border-gray-300 shadow-2xl max-w-md w-full overflow-hidden">
                    <div class="h-1.5 w-full" style="background: linear-gradient(90deg, #0b1f3a, #1d4ed8)"></div>
                    <div class="p-6 sm:p-7">
                        <div class="flex items-start gap-4 mb-4">
                            <div class="shrink-0 w-11 h-11 rounded-lg flex items-center justify-center" style="background-color:#eef2ff">
                                <svg class="w-5 h-5" style="color:#0b1f3a" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <span class="whitespace-nowrap inline-block mb-1 px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-widest text-white" style="background-color:#0b1f3a">BI completo</span>
                                <h2 class="text-base font-bold text-gray-900 leading-snug">Esta aba faz parte do BI completo</h2>
                            </div>
                        </div>
                        <p class="text-[13px] text-gray-600 leading-relaxed mb-4">Tributos, riscos, apuração × notas e CFOP são análises do BI completo, disponível nos planos pagos. Seus dados importados continuam intactos — ao assinar, a aba abre na hora com tudo calculado.</p>
                        <ul class="space-y-2 mb-5">
                            ${['Análises avançadas sobre o que você já importou', 'Alertas e divergências apontados automaticamente', 'Exportação em planilha nos planos com Excel/CSV'].map(t => `<li class="flex items-start gap-2 text-[12px] text-gray-700"><svg class="w-4 h-4 shrink-0 mt-px" style="color:#047857" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg><span>${t}</span></li>`).join('')}
                        </ul>
                        <a href="/app/planos" data-link class="block w-full text-center px-5 py-3 rounded text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90 transition-opacity" style="background-color:#0b1f3a">Conhecer os planos</a>
                    </div>
                </div>
            </div>
        </div>`;
    }

    function showTabError(tabName) {
        const tabEl = document.getElementById('tab-' + tabName);
        if (tabEl) {
            tabEl.innerHTML = `<div class="bg-white rounded border border-gray-300 p-6 sm:p-12 text-center">
                <svg class="mx-auto h-10 w-10 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                </svg>
                <p class="mt-3 text-sm text-gray-500">Erro ao carregar dados desta seção.</p>
                <button onclick="document.querySelector('[data-tab=&quot;${tabName}&quot;]')?.click()" class="mt-3 px-4 py-1.5 rounded bg-gray-800 text-white text-xs font-medium hover:bg-gray-700 transition">Tentar novamente</button>
            </div>`;
        }
    }

    function showEmptyState() {
        const emptyState = document.getElementById('bi-empty');
        if (emptyState) emptyState.classList.remove('hidden');
        document.querySelectorAll('.bi-tab-content').forEach(el => el.classList.add('hidden'));
    }

    function hideEmptyState(tabName) {
        const emptyState = document.getElementById('bi-empty');
        if (emptyState) emptyState.classList.add('hidden');
        // Restaurar conteúdo da tab ativa (pode ter sido ocultado por showEmptyState)
        const activeContent = document.getElementById('tab-' + tabName);
        if (activeContent) activeContent.classList.remove('hidden');
    }

    // Limpa todas as instâncias de gráficos e reseta estado do módulo
    function cleanup() {
        Object.keys(charts).forEach(id => {
            try {
                if (charts[id] && typeof charts[id].destroy === 'function') {
                    charts[id].destroy();
                }
            } catch (e) {
                // Ignorar erros ao destruir gráfico com elemento removido
            }
        });
        charts = {};
        currentTab = 'faturamento';
        tipoAtivo = 'fornecedores';
        participantesData = null;
        participantesListaAtual = [];
        participantesPagina = 1;
        // Limpa o estado de paginação das tabelas genéricas (irregulares, mudanças, notas em risco)
        Object.keys(_tabelaPaginadaState).forEach((k) => delete _tabelaPaginadaState[k]);
        participanteAberto = null;
        menuUltimaNotaAberto = null;
        _initRetries = 0;
        if (statusUi.limpar) statusUi.limpar();
        statusUi = { status() {}, carregando() {}, iniciar() {}, sucesso() {}, erro() {} };
        carregandoPendentes = 0;
        cargaComErro = false;

        // O módulo sobrevive à navegação do SPA; sem zerar aqui, os avisos do filtro anterior
        // reapareceriam por um instante antes do primeiro fetch da tela nova.
        avisos.fonte = [];
        avisos.consulta = [];
    }

    // Expõe função de inicialização para SPA (chamada pelo spa.js via tentarExecutarFuncao)
    window.initBi = init;
    window.cleanupBi = cleanup;
})();

// public/js/dashboard.js
// Cockpit do dashboard. Exposto como window.initDashboard() — o spa.js chama essa
// função a cada navegação para /app/dashboard (e na carga inicial), depois de garantir
// que apexcharts.min.js carregou. NÃO usar IIFE auto-executável: arquivos externos são
// deduplicados pelo spa e não re-rodam nas voltas via SPA.
(function () {
    function initDashboardCockpit() {
        const root = document.getElementById('dashboard-cockpit');
        if (!root) return;

        // Idempotência: se um init anterior não foi limpo, limpa antes de re-vincular.
        if (window._cleanupFunctions && window._cleanupFunctions.dashboardCockpit) {
            try { window._cleanupFunctions.dashboardCockpit(); } catch (_) {}
        }

        const $ = (sel) => root.querySelector(sel);
        const fmtN = (v) => Number(v || 0).toLocaleString('pt-BR');
        const fmtR = (v) => 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const fmtCompact = (v) => {
            v = Number(v || 0);
            if (Math.abs(v) >= 1e6) return 'R$ ' + (v / 1e6).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + 'M';
            if (Math.abs(v) >= 1e3) return 'R$ ' + (v / 1e3).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + 'k';
            return fmtR(v);
        };
        const fmtDocumento = (v) => {
            const digits = String(v ?? '').replace(/\D/g, '');
            if (!digits) return 'Documento não informado';
            if (digits.length <= 11) {
                return digits.padStart(11, '0').replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4');
            }
            return digits.padStart(14, '0').replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
        };
        const fmtData = (v) => v
            ? new Date(`${v}T12:00:00`).toLocaleDateString('pt-BR')
            : '';
        const fmtMesAno = (v) => v
            ? new Date(`${v}T12:00:00`).toLocaleDateString('pt-BR', { month: '2-digit', year: 'numeric' })
            : '';
        const escapeHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
        const escapeAttr = escapeHtml;
        const parseJson = (id, fallback) => {
            try {
                const el = document.getElementById(id);
                return el ? JSON.parse(el.textContent || 'null') : fallback;
            } catch (_) {
                return fallback;
            }
        };

        const charts = { tendencia: null, risco: null };
        let metrica = $('[data-control="metrica"]')?.value || 'valor';
        let estado = parseJson('cockpit-initial', null);
        let apexTimer = null;
        let apexTentativas = 0;
        let pendingController = null;

        const apex = () => typeof ApexCharts !== 'undefined';
        const chartBase = {
            fontFamily: 'Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
            toolbar: { show: false },
            animations: { enabled: true, speed: 260 },
            zoom: { enabled: false },
        };
        // Todos os cards do painel do contador são fixos desde que o "Personalizar" saiu; o
        // seletor sobrevive porque `renderRisco`/`renderFornecedores` escondem o próprio card
        // quando não há dado, e desenhar um chart num container `hidden` dá altura 0 no Apex.
        const cardVisivel = (chave) => {
            const card = root.querySelector(`[data-card="${chave}"]`);
            return !!card && !card.classList.contains('hidden');
        };
        const destruirChart = (chave) => {
            if (!charts[chave]) return;
            try { charts[chave].destroy(); } catch (_) {}
            charts[chave] = null;
        };

        // Padrão DS: pill <x-status-carregando> + dim das regiões [data-carregando]
        // (KPIs, tendência, triagem, risco, fornecedores). Atalhos e atividade recente
        // não recarregam no pivot, então não escurecem.
        const ui = window.StatusCarregando
            ? window.StatusCarregando.criar(root)
            : { status() {}, carregando() {} };
        const setStatus = (texto, tipo) => ui.status(texto, tipo);
        const setCarregando = (ativo) => ui.carregando(ativo);

        function renderEscopo() {
            const cliente = $('[data-control="cliente"]');
            const periodo = $('[data-control="periodo"]');
            const clienteLabel = cliente?.selectedOptions?.[0]?.textContent?.trim() || 'Todos os clientes';
            const periodoValor = periodo?.value || estado?.meta?.periodo || '6';
            const referencia = estado?.meta?.referencia || '';
            const sufixo = estado?.meta?.ancorado && referencia ? ` até ${fmtMesAno(referencia)}` : '';
            const texto = `${clienteLabel} — ${periodoValor} meses${sufixo}`;
            const scope = $('[data-dashboard-scope]');
            const meta = $('[data-dashboard-meta]');
            if (scope) scope.textContent = texto;
            if (meta) meta.textContent = `${periodoValor} meses`;
        }

        function renderDefasagem(meta) {
            const banner = $('[data-dashboard-stale]');
            const copy = $('[data-dashboard-stale-copy]');
            if (!banner) return;

            const desatualizado = Boolean(meta?.dados_desatualizados && meta?.referencia);
            banner.classList.toggle('hidden', !desatualizado);
            if (!desatualizado || !copy) return;

            const data = escapeHtml(fmtData(meta.referencia));
            if (meta.ancorado) {
                const periodo = escapeHtml(meta.periodo || 6);
                copy.innerHTML = `A movimentação mais recente é de <strong>${data}</strong>. O recorte de <strong>${periodo} meses</strong> foi ancorado nessa data, não nos meses atuais.`;
                return;
            }

            copy.innerHTML = `A movimentação mais recente é de <strong>${data}</strong>. O período selecionado ainda inclui essa base, mas não há movimentação fiscal mais recente.`;
        }

        function renderTendencia(t) {
            const el = $('#chartTendencia');
            if (!cardVisivel('tendencia')) return;
            if (!el || !apex() || !t) return;
            const saida = metrica === 'qtd' ? t.saida_qtd : t.saida_valor;
            const entrada = metrica === 'qtd' ? t.entrada_qtd : t.entrada_valor;
            const opts = {
                chart: { ...chartBase, type: 'area', height: 268 },
                series: [{ name: 'Saída', data: saida || [] }, { name: 'Entrada', data: entrada || [] }],
                xaxis: { categories: t.meses || [] },
                colors: ['#374151', '#047857'],
                dataLabels: { enabled: false },
                fill: { type: 'solid', opacity: 0.08 },
                grid: { borderColor: '#e5e7eb', strokeDashArray: 3 },
                stroke: { curve: 'smooth', width: 2 },
                legend: { position: 'top', fontSize: '11px' },
                tooltip: { y: { formatter: (v) => metrica === 'qtd' ? fmtN(v) : fmtR(v) } },
                yaxis: { labels: { formatter: (v) => metrica === 'qtd' ? fmtN(v) : fmtCompact(v) } },
            };
            if (charts.tendencia) {
                charts.tendencia.updateOptions(opts, false, true);
            } else {
                charts.tendencia = new ApexCharts(el, opts);
                charts.tendencia.render();
            }
        }

        function renderRisco(dist) {
            const el = $('#chartRisco'); const vazio = $('#risco-vazio');
            if (!cardVisivel('risco')) return;
            if (!el || !apex()) return;
            const has = dist && dist.length;
            if (vazio) vazio.classList.toggle('hidden', !!has);
            el.classList.toggle('hidden', !has);
            if (!has) { destruirChart('risco'); return; }
            const opts = {
                chart: { ...chartBase, type: 'donut', height: 244 },
                series: dist.map((d) => d.valor),
                labels: dist.map((d) => d.label),
                colors: dist.map((d) => d.hex),
                legend: { position: 'bottom', fontSize: '11px' },
                dataLabels: { enabled: true },
                stroke: { width: 2, colors: ['#ffffff'] },
            };
            if (charts.risco) {
                charts.risco.updateOptions(opts, false, true);
            } else {
                charts.risco = new ApexCharts(el, opts);
                charts.risco.render();
            }
        }

        function renderFornecedores(rows) {
            const el = $('#chartFornecedores'); const vazio = $('#fornecedores-vazio');
            if (!cardVisivel('fornecedores')) return;
            if (!el) return;
            const itens = Array.isArray(rows) ? rows.slice(0, 5) : [];
            const has = itens.length > 0;
            if (vazio) vazio.classList.toggle('hidden', !!has);
            el.classList.toggle('hidden', !has);
            if (!has) { el.innerHTML = ''; return; }

            const maiorTotal = Math.max(...itens.map((item) => Number(item.total || 0)), 1);
            el.innerHTML = itens.map((item, index) => {
                const nome = item.razao_social || fmtDocumento(item.cnpj);
                const total = Number(item.total || 0);
                const notas = Number(item.qtd_notas || 0);
                const participacao = Math.max(4, Math.round((total / maiorTotal) * 100));
                const notasLabel = notas === 1 ? '1 nota' : `${fmtN(notas)} notas`;

                return `
                    <div class="py-2 first:pt-0 last:pb-0 border-b border-gray-100 last:border-b-0" data-fornecedor-row>
                        <div class="flex items-start gap-3">
                            <span class="flex-shrink-0 inline-flex items-center justify-center w-5 h-5 rounded text-sm font-bold text-gray-600" style="background-color: #f3f4f6">${index + 1}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-3">
                                    <p class="min-w-0 text-sm font-semibold text-gray-800 leading-4 truncate" title="${escapeAttr(nome)}">${escapeHtml(nome)}</p>
                                    <strong class="flex-shrink-0 text-sm font-semibold text-gray-900 leading-4" title="${escapeAttr(fmtR(total))}">${escapeHtml(fmtCompact(total))}</strong>
                                </div>
                                <p class="text-sm text-gray-400 leading-3 truncate">${escapeHtml(fmtDocumento(item.cnpj))} · ${escapeHtml(notasLabel)}</p>
                                <div class="mt-1 h-1 rounded-full overflow-hidden" style="background-color: #e5e7eb" role="progressbar" aria-label="Participação relativa de ${escapeAttr(nome)}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${participacao}">
                                    <span class="block h-full rounded-full" style="width: ${participacao}%; background-color: #374151"></span>
                                </div>
                            </div>
                        </div>
                    </div>`;
            }).join('');
        }

        function renderKpis(kpis) {
            if (!kpis) return;
            const set = (kpi, valor, sub) => {
                const card = root.querySelector(`[data-kpi="${kpi}"]`);
                if (!card) return;
                const elValor = card.querySelector('[data-kpi-valor]');
                const elSub = card.querySelector('[data-kpi-sub]');
                if (elValor) elValor.textContent = valor;
                if (elSub && sub !== null) elSub.textContent = sub;
            };
            set('volume', fmtN(kpis.volume?.notas), fmtR(kpis.volume?.valor));
            set('saude', fmtN(kpis.saude?.total), Number(kpis.saude?.total || 0) > 0 ? 'pontos de atenção' : 'tudo em dia');
            // saldo/usados_mes JÁ vêm em R$ do SaldoService — nada de converter aqui. O `* 0.20`
            // era a taxa da unidade legada de "créditos", removida do ledger em 2026-07-14
            // (App\Services\SaldoService): sobreviveu neste render e fazia o card mostrar um quinto
            // do saldo real assim que o JS sobrescrevia o valor do Blade — R$ 50,00 para quem tem
            // R$ 250,00. A sidebar e os painéis do advogado/imobiliária sempre mostraram o certo,
            // então os dois números se contradiziam na mesma tela.
            set('saldo', fmtR(kpis.saldo?.disponivel || 0), fmtR(kpis.saldo?.usado_mes || 0) + ' usados este mês');
        }

        // Espelha resources/views/autenticado/dashboard/partials/triagem.blade.php — manter os dois em sincronia.
        function renderTriagem(triagem) {
            const lista = $('#triagem-lista');
            if (!lista) return;
            const itens = Array.isArray(triagem) ? triagem : [];
            const total = itens.length;
            const pendentes = itens.filter((i) => i.count > 0).length;

            if (!total || pendentes === 0) {
                lista.innerHTML = `
                    <div class="flex-1 flex flex-col items-center justify-center text-center px-4 py-10">
                        <span class="inline-flex items-center justify-center w-10 h-10 rounded-full mb-3" style="background-color: #dcfce7">
                            <svg class="w-5 h-5" style="color: #16a34a" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                        </span>
                        <p class="text-sm font-semibold text-gray-700">Carteira em dia</p>
                        <p class="text-sm text-gray-500 mt-0.5">Nenhuma pendência aberta</p>
                    </div>`;
                return;
            }

            const rows = itens.map((i) => {
                if (i.count > 0) {
                    return `
                        <a href="${escapeAttr(i.url)}" data-link class="group relative flex items-center justify-between gap-3 pl-5 pr-4 py-3 hover:bg-gray-50 transition-colors">
                            <span class="absolute left-0 top-1.5 bottom-1.5 w-1 rounded-r" style="background-color: ${escapeAttr(i.hex)}"></span>
                            <span class="min-w-0 text-sm text-gray-800 truncate">${escapeHtml(i.label)}</span>
                            <span class="flex-shrink-0 flex items-center gap-1.5">
                                <span class="inline-flex items-center justify-center min-w-[22px] h-5 px-1.5 rounded-full text-sm font-bold text-white" style="background-color: ${escapeAttr(i.hex)}">${fmtN(i.count)}</span>
                                <svg class="w-3.5 h-3.5 text-gray-300 group-hover:text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </span>
                        </a>`;
                }
                return `
                    <a href="${escapeAttr(i.url)}" data-link class="flex items-center justify-between gap-3 pl-5 pr-4 py-3 hover:bg-gray-50/50 transition-colors">
                        <span class="min-w-0 flex items-center gap-2 text-sm text-gray-400">
                            <span class="w-1.5 h-1.5 rounded-full flex-shrink-0" style="background-color: #d1d5db"></span>
                            <span class="truncate">${escapeHtml(i.label)}</span>
                        </span>
                        <span class="text-sm font-semibold text-gray-300 flex-shrink-0">${fmtN(i.count)}</span>
                    </a>`;
            }).join('');

            const verbo = pendentes === 1 ? 'pede' : 'pedem';
            lista.innerHTML = `
                <div class="divide-y divide-gray-100">${rows}</div>
                <div class="mt-auto border-t border-gray-200 px-4 py-2.5 flex items-center justify-between gap-2">
                    <span class="text-sm text-gray-500">${pendentes} de ${total} ${verbo} ação</span>
                    <a href="/app/alertas" data-link class="text-sm font-semibold text-gray-600 hover:text-gray-900 inline-flex items-center gap-1">
                        Central de alertas
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </a>
                </div>`;
        }

        function renderCharts() {
            if (!estado) return;
            renderFornecedores(estado.top_fornecedores);
            if (!apex()) {
                if (apexTentativas < 20) {
                    clearTimeout(apexTimer);
                    apexTimer = setTimeout(renderCharts, 150);
                    apexTentativas += 1;
                }
                return;
            }
            apexTentativas = 0;
            renderTendencia(estado.tendencia);
            renderRisco(estado.risco_distribuicao);
        }

        function render(dados) {
            if (!dados) return;
            estado = dados;
            renderKpis(dados.kpis);
            renderTriagem(dados.triagem);
            renderEscopo();
            renderDefasagem(dados.meta);
            requestAnimationFrame(renderCharts);
        }

        async function pivotar() {
            const cliente = $('[data-control="cliente"]')?.value || '';
            const periodo = $('[data-control="periodo"]')?.value || '6';
            if (pendingController) pendingController.abort();
            const controller = new AbortController();
            pendingController = controller;
            setStatus('Atualizando...', 'loading');
            setCarregando(true);
            try {
                const params = new URLSearchParams({ cliente, periodo });
                const resp = await fetch(`/app/dashboard/dados?${params.toString()}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });
                if (!resp.ok) throw new Error('Falha ao carregar dashboard');
                render(await resp.json());
                setStatus('Atualizado', 'success');
            } catch (error) {
                if (error && error.name === 'AbortError') return;
                setStatus('Não foi possível atualizar', 'error');
            } finally {
                // Se outro pivot já assumiu (abort), o dim continua até ele terminar.
                if (pendingController === controller) {
                    pendingController = null;
                    setCarregando(false);
                }
            }
        }

        const onChange = (e) => {
            if (e.target.matches('[data-control="cliente"], [data-control="periodo"]')) { renderEscopo(); pivotar(); }
            if (e.target.matches('[data-control="metrica"]')) { metrica = e.target.value; renderTendencia(estado && estado.tendencia); }
        };
        root.addEventListener('change', onChange);

        // Primeira pintura usa o estado embutido (sem refetch).
        renderEscopo();
        render(estado);

        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.dashboardCockpit = function () {
            root.removeEventListener('change', onChange);
            ['tendencia', 'risco'].forEach(destruirChart);
            if (ui.limpar) ui.limpar();
            clearTimeout(apexTimer);
            if (pendingController) pendingController.abort();
        };
    }

    function initDashboardAtalhos() {
        window._cleanupFunctions?.dashboardAtalhos?.();
        const root = document.querySelector('.inicio-rede');
        if (!root) return;
        const map = root.querySelector('.inicio-rede__mapa');
        const svg = root.querySelector('.inicio-rede__linhas');
        const hub = root.querySelector('.inicio-rede__hub');
        const groups = Array.from(root.querySelectorAll('[data-rede-grupo]'));
        const mobile = matchMedia('(max-width: 767px)');
        const supportsPopover = 'showPopover' in HTMLElement.prototype;
        const ns = 'http://www.w3.org/2000/svg';
        let frame = 0;
        let disposed = false;
        function adapt() {
            groups.forEach(group => {
                const links = group.querySelector('.inicio-rede__links');
                if (mobile.matches && supportsPopover) links.setAttribute('popover', 'auto');
                else links.removeAttribute('popover');
            });
            root.classList.toggle('is-ready', supportsPopover);
            schedule();
        }
        function draw() {
            if (disposed) return;
            const bounds = map.getBoundingClientRect();
            svg.setAttribute('viewBox', `0 0 ${bounds.width} ${bounds.height}`);
            svg.replaceChildren();
            const center = element => {
                const rect = element.getBoundingClientRect();
                return { x: rect.left - bounds.left + rect.width / 2, y: rect.top - bounds.top + rect.height / 2, w: rect.width, h: rect.height };
            };
            const origin = center(hub);
            function path(d, slug, child = false) {
                const line = document.createElementNS(ns, 'path');
                line.setAttribute('d', d);
                line.setAttribute('class', `inicio-rede__trilha${child ? ' inicio-rede__trilha--filha' : ''}`);
                line.dataset.redeTrilha = slug;
                svg.append(line);
                if (!child) {
                    const pulse = document.createElementNS(ns, 'path');
                    pulse.setAttribute('d', d);
                    pulse.setAttribute('pathLength', '100');
                    pulse.setAttribute('class', 'inicio-rede__pulso');
                    pulse.dataset.redeTrilha = slug;
                    svg.append(pulse);
                }
            }
            groups.forEach(group => {
                const target = center(group.querySelector('.inicio-rede__titulo'));
                const slug = group.dataset.redeGrupo;
                const direction = target.x < origin.x ? -1 : 1;
                if (Math.abs(target.x - origin.x) < 40) {
                    path(`M${origin.x} ${origin.y} C${origin.x} ${target.y} ${target.x} ${origin.y} ${target.x} ${target.y}`, slug);
                } else {
                    const end = target.x - direction * target.w / 2;
                    const start = origin.x + direction * origin.w / 2;
                    const mid = (start + end) / 2;
                    path(`M${start} ${origin.y} C${mid} ${origin.y} ${mid} ${target.y} ${end} ${target.y}`, slug);
                }
                if (!mobile.matches) group.querySelectorAll('.inicio-rede__links > a').forEach(link => {
                    const leaf = center(link);
                    path(`M${target.x} ${target.y} C${target.x} ${leaf.y} ${leaf.x} ${target.y} ${leaf.x} ${leaf.y}`, slug, true);
                });
            });
        }
        function schedule() {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(draw);
        }
        function highlight(event) {
            const group = event.target.closest('[data-rede-grupo]');
            if (!group || group.contains(event.relatedTarget)) return;
            svg.querySelectorAll('[data-rede-trilha]').forEach(line => line.classList.toggle('is-active', line.dataset.redeTrilha === group.dataset.redeGrupo));
        }
        function clear(event) {
            const group = event.target.closest('[data-rede-grupo]');
            if (group?.contains(event.relatedTarget)) return;
            svg.querySelectorAll('.is-active').forEach(line => line.classList.remove('is-active'));
        }
        // O light-dismiss nativo fecha o popover, mas não consome o toque no link
        // que está atrás. Guardar desde pointerdown: no click ele já pode estar fechado.
        let toqueFora = false;
        const painelAberto = () => root.querySelector('.inicio-rede__links:popover-open');
        const foraDoPainel = event => {
            const panel = painelAberto();
            return panel && !panel.contains(event.target);
        };
        const onPointerDown = event => {
            toqueFora = !!foraDoPainel(event);
            if (!toqueFora) return;
            event.preventDefault();
            event.stopImmediatePropagation();
        };
        const onOutsideClick = event => {
            if (!toqueFora && !foraDoPainel(event)) return;
            toqueFora = false;
            event.preventDefault();
            event.stopImmediatePropagation();
            painelAberto()?.hidePopover();
        };
        const onPointerCancel = () => { toqueFora = false; };
        document.addEventListener('pointerdown', onPointerDown, true);
        document.addEventListener('click', onOutsideClick, true);
        document.addEventListener('pointercancel', onPointerCancel, true);
        root.addEventListener('pointerover', highlight);
        root.addEventListener('focusin', highlight);
        root.addEventListener('pointerout', clear);
        root.addEventListener('focusout', clear);
        mobile.addEventListener('change', adapt);
        const observer = new ResizeObserver(schedule);
        observer.observe(map);
        adapt();
        document.fonts.ready.then(() => { if (!disposed) schedule(); });
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.dashboardAtalhos = () => {
            document.removeEventListener('pointerdown', onPointerDown, true);
            document.removeEventListener('click', onOutsideClick, true);
            document.removeEventListener('pointercancel', onPointerCancel, true);
            disposed = true;
            cancelAnimationFrame(frame);
            observer.disconnect();
            mobile.removeEventListener('change', adapt);
            root.removeEventListener('pointerover', highlight);
            root.removeEventListener('focusin', highlight);
            root.removeEventListener('pointerout', clear);
            root.removeEventListener('focusout', clear);
            root.querySelectorAll(':popover-open').forEach(panel => panel.hidePopover());
        };
    }

    window.initDashboard = function () {
        initDashboardAtalhos();
        initDashboardCockpit();
    };
})();

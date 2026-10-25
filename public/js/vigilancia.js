/*
 * Vigilância de partes — carteira com detalhe + contratação em três etapas na página.
 *
 * Contratos preservados:
 *  - revisão calculada no SERVIDOR (`POST /app/vigilancia/previa`): inclusão na cota, preço efetivo
 *    e recusas; a ativação (`POST /app/vigilancia/lote`) exige o token dessa revisão + aceite;
 *  - resposta perdida não reenvia: o token fica no sessionStorage e "Conferir ativação" só lê o
 *    recibo (`GET recibo-acervo`). Mesmo um reenvio não duplicaria: o lote ignora combinação viva;
 *  - troca de frequência (`PATCH /{id}/cadencia`) e encerramento (`DELETE /{id}`) confirmam antes.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
(function () {
    'use strict';

    window.initVigilancia = function () {
        const page = document.getElementById('vigilancia-page');
        if (!page || page._vigilancia) return;
        page._vigilancia = true;

        let dados;
        try { dados = JSON.parse(document.getElementById('vigilancia-dados')?.textContent || '{}'); } catch (_) { dados = {}; }
        const rotas = dados.rotas || {};
        const vida = new AbortController();
        const on = (el, evento, fn, opcoes) => el && el.addEventListener(evento, fn, Object.assign({ signal: vida.signal }, opcoes || {}));
        const qs = (sel, raiz) => (raiz || page).querySelector(sel);
        const qsa = (sel, raiz) => Array.from((raiz || page).querySelectorAll(sel));
        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const brl = (n) => Number(n || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
        const preco = (n) => (Number(n) <= 0 ? 'sem custo' : brl(n) + (dados.porVerificacao ? '/mês estimados' : '/mês'));
        const precoUnitario = (n) => Number(n) <= 0 ? 'sem custo' : brl(n) + '/verificação';
        const plural = (n, um, varios) => n + ' ' + (n === 1 ? um : varios);
        const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
        const chavePendente = 'vigilancia:pendente:' + (dados.usuario || '');
        let timerStatus = null;

        const observador = new MutationObserver(() => { if (!page.isConnected) descartar(); });
        observador.observe(document.body, { childList: true, subtree: true });
        function descartar() { vida.abort(); clearTimeout(timerStatus); observador.disconnect(); window.vigilanciaConfirmaFechar = null; }
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.vigilancia = descartar;

        async function api(url, opcoes) {
            const o = opcoes || {};
            const resposta = await fetch(url, {
                method: o.method || 'GET',
                credentials: 'same-origin',
                signal: AbortSignal.any ? AbortSignal.any([vida.signal, AbortSignal.timeout(30000)]) : vida.signal,
                headers: Object.assign({ Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
                    o.body ? { 'Content-Type': 'application/json' } : {}),
                body: o.body ? JSON.stringify(o.body) : undefined,
            });
            const corpo = await resposta.json().catch(() => ({}));
            if (!resposta.ok) {
                const erro = new Error([401, 419].includes(resposta.status)
                    ? 'Sua sessão expirou. Entre novamente antes de continuar.'
                    : (corpo.erro || corpo.message || 'Não foi possível concluir. Tente novamente.'));
                erro.status = resposta.status;
                throw erro;
            }
            erro202(resposta, corpo);
            return corpo;
        }
        function erro202(resposta, corpo) { if (resposta.status === 202 && corpo) corpo._pendente = true; }

        function avisar(texto, tipo) {
            if (typeof window.showToast === 'function') { window.showToast(esc(texto), tipo || 'info', tipo === 'error' ? 8000 : 5000); return; }
            const msg = qs('[data-vig-mensagem]'); if (msg) msg.textContent = texto;
        }

        function navegarPara(url) {
            if (typeof window.navigateTo === 'function') { window.navigateTo(url); return; }
            window.location.assign(url);
        }

        // ═══ Confirmação de gestão (x-modal-painel) ═══════════════════════════════════════════
        function confirmar(opcoes) {
            const caixa = document.getElementById('vigilancia-confirma');
            const corpo = document.getElementById('vigilancia-confirma-corpo');
            const sim = document.getElementById('vigilancia-confirma-sim');
            const nao = document.getElementById('vigilancia-confirma-nao');
            const titulo = document.getElementById('vigilancia-confirma-titulo');
            if (!caixa || !corpo || !sim || !nao) return Promise.resolve(window.confirm(opcoes.textoPuro || 'Confirmar?'));
            if (titulo) titulo.textContent = opcoes.titulo || 'Confirmar';
            corpo.innerHTML = opcoes.html;
            sim.textContent = opcoes.acao || 'Confirmar';
            sim.className = 'vig-botao ' + (opcoes.perigo ? 'vig-botao--perigo' : 'vig-botao--principal');
            const origem = document.activeElement;
            if (typeof window.modalPainel === 'function') window.modalPainel('vigilancia-confirma', true);
            else { caixa.classList.remove('hidden'); caixa.classList.add('flex'); }
            return new Promise((resolve) => {
                const fim = (valor) => {
                    if (typeof window.modalPainel === 'function') window.modalPainel('vigilancia-confirma', false);
                    else { caixa.classList.add('hidden'); caixa.classList.remove('flex'); }
                    sim.onclick = null; nao.onclick = null; window.vigilanciaConfirmaFechar = null;
                    if (origem && origem.isConnected) origem.focus();
                    resolve(valor);
                };
                sim.onclick = () => fim(true);
                nao.onclick = () => fim(false);
                window.vigilanciaConfirmaFechar = () => fim(false);
                (opcoes.perigo ? nao : sim).focus();
            });
        }
        on(document, 'keydown', (e) => {
            if (e.key === 'Escape' && typeof window.vigilanciaConfirmaFechar === 'function') { e.preventDefault(); window.vigilanciaConfirmaFechar(); }
        });

        // ═══ Carteira ═════════════════════════════════════════════════════════════════════════
        const lista = qs('.vig-lista');
        const seletor = qs('[data-vig-seletor]');
        function abrirLista(aberta) {
            if (!lista || !seletor) return;
            lista.dataset.aberta = aberta ? 'true' : 'false';
            seletor.setAttribute('aria-expanded', aberta ? 'true' : 'false');
            if (aberta) qs('[data-vig-busca-carteira]')?.focus();
        }
        function selecionarParte(chave, foco) {
            const item = qsa('[data-vig-parte]').find((b) => b.dataset.vigParte === chave);
            if (!item) return false;
            qsa('[data-vig-parte]').forEach((b) => b.setAttribute('aria-current', b === item ? 'true' : 'false'));
            qsa('[data-vig-detalhe]').forEach((a) => { a.hidden = a.dataset.vigDetalhe !== chave; });
            const nome = qs('[data-vig-seletor-nome]');
            if (nome) nome.textContent = item.querySelector('.vig-item__nome')?.textContent || '';
            const u = new URL(window.location.href);
            u.searchParams.set('alvo', chave);
            history.replaceState(history.state, '', u);
            if (window.matchMedia('(max-width: 900px)').matches) {
                abrirLista(false);
                if (foco) qs('[data-vig-detalhe="' + CSS.escape(chave) + '"] h2')?.scrollIntoView({ block: 'start', behavior: 'smooth' });
            }
            return true;
        }
        if (lista) lista.dataset.aberta = 'false';
        on(seletor, 'click', () => abrirLista(lista?.dataset.aberta !== 'true'));
        on(page, 'click', (e) => {
            const item = e.target.closest('[data-vig-parte]');
            if (item) selecionarParte(item.dataset.vigParte, true);
        });
        on(qs('[data-vig-busca-carteira]'), 'input', (e) => {
            const termo = e.target.value.toLocaleLowerCase().trim();
            let visiveis = 0;
            qsa('[data-vig-parte]').forEach((b) => {
                const bate = termo === '' || (b.dataset.busca || '').includes(termo);
                b.parentElement.hidden = !bate;
                if (bate) visiveis++;
            });
            const vazio = qs('[data-vig-carteira-vazia]'); if (vazio) vazio.hidden = visiveis > 0;
        });

        // Troca de frequência: o preço de cada cadência para ESTA assinatura vem do servidor.
        on(page, 'change', async (e) => {
            const select = e.target.closest('[data-vig-cadencia]');
            if (!select) return;
            const anterior = select.dataset.anterior;
            const dias = Number(select.value);
            let precos = {};
            try { precos = JSON.parse(select.dataset.precos || '{}'); } catch (_) {}
            const valor = precos[dias];
            const rotulo = select.options[select.selectedIndex].textContent.trim();
            const porUso = select.dataset.porVerificacao === 'true';
            const ok = await confirmar({
                titulo: 'Trocar a frequência',
                acao: 'Trocar frequência',
                textoPuro: 'Trocar a frequência para ' + rotulo + '?',
                html: '<p><strong>' + esc(select.dataset.nome) + '</strong> em <strong>' + esc(select.dataset.rotulo) + '</strong> passa a ser verificada <strong>' + esc(rotulo.toLocaleLowerCase()) + '</strong>.</p>'
                    + '<p class="vig-confirma__destaque">' + (porUso ? 'Estimativa mensal: ' : 'Nova mensalidade: ') + '<strong>' + (valor === undefined ? 'conferida ao salvar' : esc(brl(valor))) + '</strong><br>'
                    + '<span>' + (porUso ? 'Cada verificação usa o preço avulso vigente. A frequência altera a quantidade de consultas, não o preço unitário.' : 'O ciclo já pago não é refeito; o valor novo vale a partir da próxima cobrança.') + '</span></p>'
                    + (dias < 7 ? '<p>Frequência diária ou a cada 3 dias não usa a cota do plano.</p>' : '')
                    + (dias > Number(anterior) ? '<p>Com menos verificações, um processo novo pode demorar mais para aparecer.</p>' : ''),
            });
            if (!ok) { select.value = anterior; return; }
            select.disabled = true;
            try {
                const r = await api(rotas.base + '/' + encodeURIComponent(select.dataset.id) + '/cadencia', { method: 'PATCH', body: { frequencia_dias: dias } });
                select.dataset.anterior = String(dias);
                const custo = select.closest('[data-vig-assinatura]')?.querySelector('[data-vig-custo]');
                if (custo) custo.textContent = r.por_verificacao ? precoUnitario(r.preco_verificacao) : (Number(r.preco_mensal) <= 0 ? 'sem custo' : brl(r.preco_mensal) + '/mês');
                avisar('Frequência trocada para ' + (r.cadencia || rotulo) + '.', 'success');
            } catch (erro) {
                if (erro.name === 'AbortError') return;
                select.value = anterior;
                avisar(erro.message, 'error');
            } finally { select.disabled = !dados.habilitada; }
        });

        // Encerrar uma combinação.
        on(page, 'click', async (e) => {
            const botao = e.target.closest('[data-vig-encerrar]');
            if (!botao || botao.disabled) return;
            const ok = await confirmar({
                titulo: 'Encerrar vigilância',
                acao: 'Encerrar',
                perigo: true,
                textoPuro: 'Encerrar a vigilância de ' + botao.dataset.nome + ' em ' + botao.dataset.rotulo + '?',
                html: '<p><strong>' + esc(botao.dataset.nome) + '</strong> deixa de ser vigiada em <strong>' + esc(botao.dataset.rotulo) + '</strong>.</p>'
                    + '<p>Você para de ser avisado de processo novo contra ela nesse tribunal e grau. Os processos já no acervo continuam lá.</p>',
            });
            if (!ok) return;
            botao.disabled = true;
            try {
                await api(rotas.base + '/' + encodeURIComponent(botao.dataset.id), { method: 'DELETE' });
                avisar(botao.dataset.rotulo + ' encerrado para ' + botao.dataset.nome + '.', 'success');
                navegarPara(rotas.base + '?alvo=' + encodeURIComponent(botao.dataset.chave));
            } catch (erro) {
                if (erro.name === 'AbortError') return;
                botao.disabled = false;
                avisar(erro.message, 'error');
            }
        });

        // ═══ Contratação em três etapas ═══════════════════════════════════════════════════════
        const telaCarteira = qs('[data-vig-tela="carteira"]');
        const telaContratar = qs('[data-vig-tela="contratar"]');
        const avancar = qs('[data-vig-avancar]');
        const voltar = qs('[data-vig-voltar]');
        const mensagem = qs('[data-vig-mensagem]');
        const aceite = qs('[data-vig-aceite]');
        const jaVigiadas = new Set(dados.jaVigiadas || []);
        const cadencias = dados.cadencias || [];
        const titulos = {
            cliente: ['Quem você quer vigiar?', 'Escolha um ou mais clientes. Você define os tribunais e a frequência na próxima etapa.'],
            cobertura: ['Onde e com que frequência?', 'Selecione os tribunais e graus em que procuraremos processo novo, e o ritmo da verificação.'],
            revisao: ['Tudo certo para ativar?', 'Confira a cobertura, a frequência e o custo antes de ativar.'],
            resultado: ['Resultado da ativação', 'O que foi contratado e o andamento da primeira busca.'],
        };
        const estado = { etapa: 'cliente', partes: new Set(), destinos: new Set(), dias: Number(dados.cadenciaPadrao) || 7, previa: null, ocupado: false, incerto: false, versao: 0 };

        function nota(texto, erro) {
            if (!mensagem) return;
            mensagem.textContent = texto || '';
            mensagem.setAttribute('role', erro ? 'alert' : 'status');
        }

        function entrada() {
            return { alvos: Array.from(estado.partes), destinos: Array.from(estado.destinos), frequencia_dias: estado.dias };
        }

        function nomeDaParte(chave) {
            return qsa('[data-vig-parte-opcao]').find((c) => c.value === chave)?.dataset.nome || chave;
        }

        function precoDestino(destino, dias) {
            const tabela = (dados.precosDestino || {})[destino];
            const v = tabela ? tabela[dias] : undefined;
            if (v !== undefined) return Number(v);
            const geral = cadencias.find((c) => c.dias === dias);
            return geral ? Number(geral.preco) : Number(dados.precoFallback || 0);
        }

        function abrirContratacao(alvo) {
            if (!telaContratar || !dados.habilitada) return;
            // Reabrir a contratação em curso nunca descarta escolhas nem invalida um envio.
            if (!telaContratar.hidden) { qs('[data-vig-titulo]')?.focus(); return; }
            if (!estado.incerto) {
                estado.partes = new Set();
                estado.destinos = new Set();
                estado.dias = Number(dados.cadenciaPadrao) || 7;
                estado.previa = null;
                qsa('[data-vig-parte-opcao]').forEach((c) => { c.checked = false; });
                qsa('[data-vig-destino-opcao]').forEach((c) => { c.checked = false; });
                const radio = qsa('input[name="vig-frequencia"]').find((r) => Number(r.value) === estado.dias);
                if (radio) radio.checked = true;
                estado.etapa = 'cliente';
                if (alvo) {
                    const caixa = qsa('[data-vig-parte-opcao]').find((c) => c.value === alvo);
                    if (caixa) { caixa.checked = true; estado.partes.add(alvo); estado.etapa = 'cobertura'; }
                }
            }
            telaCarteira && (telaCarteira.hidden = true);
            telaContratar.hidden = false;
            nota('');
            render();
            page.scrollIntoView({ block: 'start' });
            qs('[data-vig-titulo]')?.focus();
            const u = new URL(window.location.href);
            u.searchParams.set('nova', '1');
            history.replaceState(history.state, '', u);
        }

        async function fecharContratacao(forcar) {
            if (estado.ocupado) return;
            if (estado.etapa === 'resultado') { navegarPara(rotas.base); return; }
            // Envio sem resposta: sair só esconde. A conferência continua pendente e volta ao
            // reabrir "Nova vigilância" — nunca vira uma contratação nova por engano.
            const temRascunho = !estado.incerto && (estado.partes.size > 0 || estado.destinos.size > 0);
            if (!forcar && temRascunho) {
                const ok = await confirmar({
                    titulo: 'Descartar contratação',
                    acao: 'Descartar',
                    perigo: true,
                    textoPuro: 'Descartar esta contratação e voltar à carteira?',
                    html: '<p>As escolhas desta contratação serão descartadas. Nada foi contratado ainda.</p>',
                });
                if (!ok) return;
            }
            telaContratar.hidden = true;
            page.dataset.contratando = 'false';
            telaCarteira && (telaCarteira.hidden = false);
            const u = new URL(window.location.href);
            u.searchParams.delete('nova');
            history.replaceState(history.state, '', u);
            qs('[data-vig-nova]')?.focus();
        }

        on(page, 'click', (e) => {
            const nova = e.target.closest('[data-vig-nova]');
            if (nova && !nova.disabled) { e.preventDefault(); abrirContratacao(nova.dataset.alvo || ''); return; }
            if (e.target.closest('[data-vig-sair]')) fecharContratacao(false);
        });

        function irPara(etapa) {
            if (estado.ocupado) return;
            if (etapa === 'cliente') { estado.previa = null; estado.etapa = 'cliente'; nota(''); render(); return; }
            if (etapa === 'cobertura') { if (validarPartes()) { estado.previa = null; estado.etapa = 'cobertura'; nota(''); render(); } return; }
            if (etapa === 'revisao') revisar();
        }

        function validarPartes() {
            if (estado.partes.size === 0) { nota('Escolha ao menos um cliente para continuar.', true); qs('[data-vig-busca-parte]')?.focus(); return false; }
            return true;
        }
        function validarDestinos() {
            if (!validarPartes()) return false;
            if (estado.destinos.size === 0) { nota('Escolha ao menos um tribunal e grau.', true); qs('[data-vig-busca-destino]')?.focus(); return false; }
            const novas = combinacoes().novas;
            if (estado.partes.size * estado.destinos.size > dados.loteMax) {
                nota('São ' + (estado.partes.size * estado.destinos.size) + ' combinações. O limite por contratação é ' + dados.loteMax + '; faça em partes.', true);
                return false;
            }
            if (novas === 0) { nota('Todas as combinações escolhidas já estão vigiadas. Escolha outro tribunal, grau ou cliente.', true); return false; }
            return true;
        }

        function combinacoes() {
            let novas = 0, ja = 0, tabela = 0;
            estado.partes.forEach((p) => estado.destinos.forEach((d) => {
                if (jaVigiadas.has(p + '|' + d)) { ja++; return; }
                novas++; tabela += precoDestino(d, estado.dias);
            }));
            return { novas, ja, total: estado.partes.size * estado.destinos.size, tabela: Math.round(tabela * 100) / 100 };
        }

        function rotuloCadencia(dias) {
            const c = cadencias.find((x) => x.dias === dias);
            return c ? c.rotulo : 'a cada ' + dias + ' dias';
        }

        function atualizarCobertura() {
            // Preço por destino na cadência escolhida e "já vigiada" frente às partes escolhidas.
            qsa('[data-vig-preco-destino]').forEach((el) => { el.textContent = preco(precoDestino(el.dataset.vigPrecoDestino, estado.dias)); });
            const partes = Array.from(estado.partes);
            qsa('[data-vig-ja-destino]').forEach((el) => {
                const destino = el.dataset.vigJaDestino;
                const ja = partes.filter((p) => jaVigiadas.has(p + '|' + destino)).length;
                el.hidden = ja === 0;
                el.textContent = ja === 0 ? '' : (partes.length === 1 || ja === partes.length ? 'Já vigiada' : 'Já vigiada para ' + ja + ' de ' + partes.length);
                const caixa = el.closest('label')?.querySelector('input');
                if (caixa) {
                    const todas = partes.length > 0 && ja === partes.length;
                    caixa.disabled = todas;
                    if (todas && caixa.checked) { caixa.checked = false; estado.destinos.delete(destino); }
                }
            });
            // Faixa de cada cadência sobre os destinos ESCOLHIDOS (todos, se nenhum).
            const base = estado.destinos.size ? Array.from(estado.destinos) : Object.keys(dados.precosDestino || {});
            qsa('[data-vig-faixa]').forEach((el) => {
                const dias = Number(el.dataset.vigFaixa);
                const valores = base.map((d) => precoDestino(d, dias));
                if (!valores.length) return;
                const min = Math.min(...valores), max = Math.max(...valores);
                el.textContent = min === max ? preco(max) : (min <= 0 ? 'sem custo' : brl(min)) + ' a ' + brl(max) + (dados.porVerificacao ? '/mês estimados' : '/mês');
            });
            const c = combinacoes();
            const sel = (k, v) => { const el = qs('[data-vig-sel-' + k + ']'); if (el) el.textContent = v; };
            const nomes = partes.map(nomeDaParte);
            sel('partes', nomes.length ? (nomes.length <= 3 ? nomes.join(', ') : nomes.slice(0, 2).join(', ') + ' e mais ' + (nomes.length - 2)) : '—');
            const destinos = qsa('[data-vig-destino-opcao]').filter((x) => estado.destinos.has(x.value)).map((x) => x.dataset.rotulo);
            sel('destinos', destinos.length ? (destinos.length <= 4 ? destinos.join(', ') : destinos.slice(0, 3).join(', ') + ' e mais ' + (destinos.length - 3)) : '—');
            sel('frequencia', rotuloCadencia(estado.dias).replace(/^./, (l) => l.toLocaleUpperCase()));
            sel('combinacoes', c.total ? c.total + (c.ja ? ' (' + plural(c.ja, 'já vigiada', 'já vigiadas') + ')' : '') : '—');
            const valor = qs('[data-vig-sel-valor]');
            if (valor) {
                valor.innerHTML = c.novas
                    ? '<strong>' + plural(c.novas, 'combinação nova', 'combinações novas') + '</strong> · ' + (dados.porVerificacao ? 'estimativa de ' : 'até ') + '<strong>' + esc(brl(c.tabela)) + '/mês</strong> pela tabela'
                      + (c.total > dados.loteMax ? '<br><span>Acima do limite de ' + dados.loteMax + ' por contratação.</span>' : '')
                    : '';
            }
        }

        function render() {
            page.dataset.contratando = telaContratar.hidden ? 'false' : 'true';
            const etapa = estado.etapa;
            qsa('[data-vig-etapa]').forEach((el) => { el.hidden = el.dataset.vigEtapa !== etapa; });
            const [titulo, sub] = titulos[etapa];
            qs('[data-vig-titulo]').textContent = estado.incerto ? 'Confira a ativação anterior' : titulo;
            qs('[data-vig-subtitulo]').textContent = estado.incerto ? 'O envio anterior não teve resposta. Confira o resultado antes de tentar de novo.' : sub;
            const ordem = ['cliente', 'cobertura', 'revisao'];
            const indice = ordem.indexOf(etapa === 'resultado' ? 'revisao' : etapa);
            qsa('[data-vig-ir]').forEach((b) => {
                const i = ordem.indexOf(b.dataset.vigIr);
                b.setAttribute('aria-current', b.dataset.vigIr === etapa ? 'step' : 'false');
                b.dataset.feita = (i < indice || etapa === 'resultado') ? 'true' : 'false';
                b.disabled = estado.ocupado || estado.incerto || etapa === 'resultado'
                    || (i === 1 && estado.partes.size === 0) || (i === 2 && (estado.partes.size === 0 || estado.destinos.size === 0));
            });
            const contaPartes = qs('[data-vig-conta-partes]');
            if (contaPartes) contaPartes.textContent = plural(estado.partes.size, 'selecionado', 'selecionados');
            if (etapa === 'cobertura') atualizarCobertura();

            voltar.hidden = etapa === 'resultado';
            avancar.hidden = false;
            voltar.textContent = etapa === 'cliente' ? 'Cancelar' : (etapa === 'revisao' ? 'Voltar e ajustar' : 'Voltar');
            if (estado.incerto) {
                voltar.hidden = true;
                avancar.textContent = 'Conferir ativação';
                avancar.disabled = estado.ocupado;
            } else if (etapa === 'cliente') {
                avancar.textContent = 'Continuar';
                avancar.disabled = estado.ocupado;
            } else if (etapa === 'cobertura') {
                avancar.textContent = 'Revisar';
                avancar.disabled = estado.ocupado;
            } else if (etapa === 'revisao') {
                avancar.textContent = 'Ativar vigilância';
                avancar.disabled = estado.ocupado || !estado.previa || !estado.previa.novas || !aceite?.checked;
            } else {
                avancar.textContent = 'Voltar à carteira';
                avancar.disabled = false;
            }
            voltar.disabled = estado.ocupado;
            qsa('input, select, button', telaContratar).forEach((el) => {
                if (el === avancar || el === voltar || el.matches('[data-vig-ir]')) return;
                if (estado.ocupado) { el.dataset.vigTravado = el.disabled ? '0' : '1'; el.disabled = true; }
                else if (el.dataset.vigTravado === '1') { el.disabled = false; delete el.dataset.vigTravado; }
                else delete el.dataset.vigTravado;
            });
            if (aceite) aceite.disabled = estado.ocupado || estado.incerto || !estado.previa || !estado.previa.novas;
        }

        // Seleção de partes.
        on(telaContratar, 'change', (e) => {
            const parte = e.target.closest('[data-vig-parte-opcao]');
            if (parte) { parte.checked ? estado.partes.add(parte.value) : estado.partes.delete(parte.value); estado.previa = null; nota(''); render(); return; }
            const destino = e.target.closest('[data-vig-destino-opcao]');
            if (destino) { destino.checked ? estado.destinos.add(destino.value) : estado.destinos.delete(destino.value); estado.previa = null; nota(''); render(); return; }
            if (e.target.name === 'vig-frequencia') { estado.dias = Number(e.target.value); estado.previa = null; render(); return; }
            if (e.target === aceite) render();
        });
        function filtrar(campo, linhas, vazio) {
            on(qs(campo), 'input', (e) => {
                const termo = e.target.value.toLocaleLowerCase().trim();
                let visiveis = 0;
                qsa(linhas).forEach((l) => { const bate = termo === '' || (l.dataset.busca || '').includes(termo); l.hidden = !bate; if (bate) visiveis++; });
                const v = qs(vazio); if (v) v.hidden = visiveis > 0;
            });
        }
        filtrar('[data-vig-busca-parte]', '[data-vig-parte-linha]', '[data-vig-partes-vazia]');
        filtrar('[data-vig-busca-destino]', '[data-vig-tribunal-linha]', '[data-vig-destinos-vazia]');
        on(telaContratar, 'click', (e) => {
            const marcar = e.target.closest('[data-vig-marcar]');
            const limpar = e.target.closest('[data-vig-limpar]');
            const ir = e.target.closest('[data-vig-ir]');
            if (ir && !ir.disabled) { irPara(ir.dataset.vigIr); return; }
            if (!marcar && !limpar) return;
            const tipo = (marcar || limpar).dataset.vigMarcar || (marcar || limpar).dataset.vigLimpar;
            const sel = tipo === 'parte' ? '[data-vig-parte-opcao]' : '[data-vig-destino-opcao]';
            const conjunto = tipo === 'parte' ? estado.partes : estado.destinos;
            // Só o VISÍVEL: com filtro aplicado, selecionar tudo contrataria quem foi filtrado fora.
            qsa(sel).filter((c) => !c.disabled && !c.closest('[hidden]')).forEach((c) => {
                c.checked = !!marcar;
                marcar ? conjunto.add(c.value) : conjunto.delete(c.value);
            });
            estado.previa = null;
            nota('');
            render();
        });

        on(voltar, 'click', () => {
            if (estado.ocupado) return;
            if (estado.etapa === 'cliente') { fecharContratacao(false); return; }
            irPara(estado.etapa === 'revisao' ? 'cobertura' : 'cliente');
            qs('[data-vig-titulo]')?.focus();
        });
        on(avancar, 'click', () => {
            if (estado.ocupado) return;
            if (estado.incerto) { conferirRecibo(); return; }
            if (estado.etapa === 'cliente') { if (validarPartes()) { estado.etapa = 'cobertura'; nota(''); render(); qs('[data-vig-titulo]')?.focus(); } return; }
            if (estado.etapa === 'cobertura') { revisar(); return; }
            if (estado.etapa === 'revisao') { ativar(); return; }
            if (estado.etapa === 'resultado') navegarPara(rotas.base);
        });

        async function revisar() {
            if (!validarDestinos()) { estado.etapa = estado.partes.size ? 'cobertura' : 'cliente'; render(); return; }
            estado.ocupado = true; estado.previa = null; const versao = ++estado.versao;
            render(); nota('Calculando valores e cobertura no servidor…');
            try {
                const previa = await api(rotas.previa, { method: 'POST', body: entrada() });
                if (versao !== estado.versao) return;
                if (!previa.token || !Number.isFinite(Number(previa.mensal_novo))) throw new Error('Revisão indisponível. Tente novamente.');
                estado.previa = previa;
                estado.ultimaPrevia = previa;
                estado.etapa = 'revisao';
                if (aceite) aceite.checked = false;
                renderRevisao();
                nota(previa.novas ? '' : 'Nenhuma combinação nova pode ser ativada: as escolhidas já estão vigiadas ou foram recusadas.', !previa.novas);
            } catch (erro) {
                if (erro.name === 'AbortError') return;
                nota(erro.message, true);
            } finally {
                if (versao === estado.versao) { estado.ocupado = false; render(); qs('[data-vig-titulo]')?.focus(); }
            }
        }

        function renderRevisao() {
            const p = estado.previa;
            const alvo = qs('[data-vig-revisao]');
            if (!p || !alvo) return;
            const porParte = {};
            (p.linhas || []).forEach((l) => { (porParte[l.alvo] = porParte[l.alvo] || []).push(l); });
            const identidades = {};
            (p.partes || []).forEach((i) => { identidades[i.chave] = i; });
            const destinos = Array.from(new Set((p.linhas || []).map((l) => l.rotulo)));
            const saldoCurto = p.mensal_novo > 0 && p.saldo < p.primeiro_ciclo;
            alvo.innerHTML = '<div class="vig-revisao">'
                + '<dl class="vig-revisao__resumo">'
                + '<div><dt>Clientes</dt><dd>' + plural(Object.keys(porParte).length, 'cliente', 'clientes') + '</dd></div>'
                + '<div><dt>Tribunais e graus</dt><dd>' + esc(destinos.join(', ')) + '</dd></div>'
                + '<div><dt>Frequência</dt><dd>' + esc(String(p.cadencia || '').replace(/^./, (l) => l.toLocaleUpperCase())) + '</dd></div>'
                + '<div><dt>Combinações novas</dt><dd>' + p.novas + '</dd></div>'
                + '<div><dt>Incluídas na cota</dt><dd>' + p.incluidas + (p.cota && p.cota.limite > 0 ? ' <small>(' + p.cota.disponiveis + ' de ' + p.cota.limite + ' vagas livres)</small>' : '') + '</dd></div>'
                + (p.existentes ? '<div><dt>Já vigiadas</dt><dd>' + p.existentes + ' <small>sem nova cobrança</small></dd></div>' : '')
                + (p.recusadas ? '<div><dt>Recusadas</dt><dd>' + p.recusadas + '</dd></div>' : '')
                + '</dl>'
                + '<div class="vig-revisao__custo"><div><h3>Custo desta contratação</h3><p>' + (p.por_verificacao ? 'Cada verificação é debitada pelo preço avulso vigente para sua conta. Total da rodada: ' + esc(brl(p.preco_verificacao)) + '. O mês varia com as consultas realizadas. ' : 'Recorrente, debitado do saldo a cada ciclo mensal, a partir da primeira verificação. ') + 'Saldo atual: ' + esc(brl(p.saldo)) + '.</p></div>'
                + '<div class="vig-revisao__valor"><small>' + (p.por_verificacao ? 'Estimativa mensal adicional' : 'Total mensal adicional') + '</small><strong>' + esc(brl(p.mensal_novo)) + '</strong>'
                + (p.incluidas ? '<small>' + plural(p.incluidas, 'combinação incluída', 'combinações incluídas') + ' na cota, sem cobrança</small>' : '') + '</div></div>'
                + (saldoCurto ? '<p class="vig-aviso vig-aviso--ambar">Seu saldo (' + esc(brl(p.saldo)) + ') não cobre o primeiro ciclo (' + esc(brl(p.primeiro_ciclo)) + '). O que não couber fica <strong>pausado</strong> até a recarga. <a href="' + esc(rotas.saldo) + '" data-link data-no-active>Recarregar saldo</a></p>' : '')
                + '<div class="vig-revisao__partes">'
                + Object.keys(porParte).map((chave) => {
                    const id = identidades[chave];
                    return '<section class="vig-revisao__parte"><header><strong>' + esc(id ? id.nome : nomeDaParte(chave)) + '</strong><span>' + esc(id ? id.documento : '') + '</span></header><ul>'
                        + porParte[chave].map((l) => {
                            let texto, classe;
                            if (l.estado === 'recusada') { texto = l.motivo; classe = 'recusada'; }
                            else if (l.estado === 'existente') { texto = 'Já vigiada · sem nova cobrança'; classe = 'existente'; }
                            else if (l.inclusa) { texto = 'Incluída na cota do plano'; classe = 'inclusa'; }
                            else { texto = l.por_verificacao ? precoUnitario(l.preco_verificacao) : (Number(l.mensal) <= 0 ? 'sem custo' : brl(l.mensal) + '/mês'); classe = 'nova'; }
                            return '<li><span>' + esc(l.rotulo) + '</span><span class="vig-revisao__estado vig-revisao__estado--' + classe + '">' + esc(texto) + '</span></li>';
                        }).join('') + '</ul></section>';
                }).join('')
                + '</div></div>';
        }

        function guardarPendente(valor) {
            try { valor ? sessionStorage.setItem(chavePendente, JSON.stringify(valor)) : sessionStorage.removeItem(chavePendente); } catch (_) {}
        }

        async function ativar() {
            if (!estado.previa || !estado.previa.novas) return;
            if (!aceite?.checked) { nota('Confirme que conferiu as condições antes de ativar.', true); aceite?.focus(); return; }
            estado.ocupado = true; render(); nota('Ativando vigilância…');
            const token = estado.previa.token;
            guardarPendente({ token, entrada: entrada() });
            try {
                const r = await api(rotas.ativar, { method: 'POST', body: Object.assign(entrada(), { previa_token: token, aceite: true }) });
                resultado(r);
            } catch (erro) {
                if (erro.name === 'AbortError' && !page.isConnected) return;
                if (erro.status === 409) {
                    guardarPendente(null);
                    estado.previa = null; estado.etapa = 'cobertura';
                    nota(erro.message + ' Suas escolhas foram mantidas; revise de novo.', true);
                } else if (erro.status && erro.status < 500) {
                    guardarPendente(null);
                    if (aceite) aceite.checked = false;
                    nota(erro.message, true);
                } else {
                    // Sem resposta: pode ter ativado. Só lemos o recibo; nada é reenviado.
                    estado.incerto = true;
                    nota('A resposta não chegou. Confira a ativação antes de tentar de novo.', true);
                }
            } finally {
                estado.ocupado = false;
                if (estado.etapa !== 'resultado') render();
            }
        }

        async function conferirRecibo() {
            let pendente = null;
            try { pendente = JSON.parse(sessionStorage.getItem(chavePendente) || 'null'); } catch (_) {}
            const token = pendente?.token || estado.previa?.token;
            if (!token) { estado.incerto = false; estado.etapa = 'cobertura'; render(); return; }
            estado.ocupado = true; render(); nota('Conferindo o resultado do envio anterior…');
            try {
                const r = await api(rotas.recibo + '?token=' + encodeURIComponent(token));
                if (r._pendente || r.estado === 'nao_confirmado') {
                    // O envio não foi registrado: liberar uma nova revisão é seguro (o lote nunca
                    // recontrata combinação viva), e evita prender o usuário aqui.
                    estado.incerto = false; guardarPendente(null);
                    estado.previa = null; estado.etapa = estado.partes.size && estado.destinos.size ? 'cobertura' : 'cliente';
                    nota('Nenhuma ativação foi registrada para aquele envio. Revise e ative novamente.', true);
                    return;
                }
                resultado(r);
            } catch (erro) {
                if (erro.name === 'AbortError') return;
                nota(erro.message + ' Tente conferir novamente.', true);
            } finally {
                estado.ocupado = false;
                if (estado.etapa !== 'resultado') render();
            }
        }

        function resultado(r) {
            guardarPendente(null);
            estado.incerto = false; estado.ocupado = false; estado.etapa = 'resultado';
            const falhas = r.falhas || [];
            const alvo = qs('[data-vig-resultado]');
            alvo.innerHTML = '<div class="vig-resultado">'
                + '<h3>' + plural(r.criadas || 0, 'vigilância ativada', 'vigilâncias ativadas') + '</h3>'
                + '<p>' + (r.ja_ativas ? (r.ja_ativas === 1 ? '1 combinação já estava ativa e não foi cobrada de novo. ' : r.ja_ativas + ' combinações já estavam ativas e não foram cobradas de novo. ') : '')
                + (dados.porVerificacao ? 'Estimativa mensal adicional: ' : 'Valor mensal adicional: ') + '<strong>' + esc(brl(r.mensal_novo)) + '</strong>.</p>'
                + (falhas.length ? '<div class="vig-aviso vig-aviso--ambar"><strong>' + plural(falhas.length, 'combinação recusada', 'combinações recusadas') + ':</strong><ul>'
                    + falhas.map((f) => '<li>' + esc(nomeDaParte(f.parte)) + ' · ' + esc(rotuloDestino(f.tribunal, f.grau)) + ': ' + esc(f.motivo) + '</li>').join('') + '</ul></div>' : '')
                + '<p>Ativar não significa busca concluída: a primeira verificação monta a linha de base, e daí em diante só o que for novo gera aviso.</p>'
                + '</div>';
            nota('');
            render();
            qs('[data-vig-titulo]')?.focus();
            if (r.tab_id) esperar(r.tab_id, r.criadas || 0);
        }

        function rotuloDestino(tribunal, grau) {
            const chave = tribunal + '|' + grau;
            const caixa = qsa('[data-vig-destino-opcao]').find((c) => c.value === chave);
            if (caixa) return caixa.dataset.rotulo;
            // Destino fora da lista da tela: o rótulo vem da revisão do servidor (sigla, não código CNJ).
            const linha = (estado.ultimaPrevia?.linhas || []).find((l) => l.destino === chave);
            return linha ? linha.rotulo : grau + 'º grau';
        }

        function esperar(tab, total) {
            const lugar = document.getElementById('vigilancia-espera');
            if (!lugar || !window.ProcessosAcompanhamento) return;
            const cartao = window.ProcessosAcompanhamento.montar(lugar, { prefixo: 'vig-progresso' });
            if (!cartao) return;
            cartao.atualizar({
                centro: { rotulo: 'Busca de partes', tipo: 'Primeira verificação', nome: estado.partes.size === 1
                    ? nomeDaParte(Array.from(estado.partes)[0]) : estado.partes.size + ' partes selecionadas', fonte: 'Tribunais' },
                frase: 'Buscando os processos que já existem…',
                detalhe: 'Esta primeira busca monta o acervo; depois, só processo novo gera aviso.',
                fontes: Array.from(new Map((estado.ultimaPrevia?.linhas || []).map((l) => [l.destino,
                    { chave: l.destino, sigla: l.rotulo, nome: l.rotulo, estado: 'sem_detalhe', rotulo: 'Andamento informado no resumo da rodada' }])).values()),
                fracao: null,
                contador: { feitos: 0, total, unidade: 'partes', decorrido: 0 },
            });
            let tentativas = 0, falhasStatus = 0;
            const tique = async () => {
                tentativas++;
                try {
                    const d = await api(rotas.status + '?tab=' + encodeURIComponent(tab));
                    falhasStatus = 0;
                    const achados = d.achados > 0 ? '+' + plural(d.achados, 'processo encontrado', 'processos encontrados') : '';
                    if (d.estado === 'erro') {
                        cartao.falhar({ estado: 'Busca interrompida', frase: 'A primeira busca não foi concluída.',
                            detalhe: d.mensagem || 'Confira o estado das combinações na carteira.', achados,
                            acoes: [{ rotulo: 'Ver a carteira', href: rotas.base }] });
                        return;
                    }
                    if (d.estado === 'concluido' && Number(d.total) === 0) {
                        // Rodada sem parte apta (cobrança recusada por saldo, por exemplo) também
                        // termina como "concluído": nada foi buscado, e a tela não diz o contrário.
                        cartao.falhar({
                            estado: 'Sem busca agora',
                            frase: 'Nenhuma busca foi feita nesta rodada.',
                            detalhe: 'Confira na carteira o estado de cada combinação: ela pode ter ficado pausada, por exemplo por saldo.',
                            acoes: [{ rotulo: 'Ver a carteira', href: rotas.base }],
                        });
                        return;
                    }
                    if (d.estado === 'concluido' || (d.estado === 'ausente' && tentativas > 4) || tentativas > 96) {
                        // Fim da rodada não prova resposta das origens: a carteira mostra a última
                        // tentativa e as pausas de cada combinação.
                        const encerrar = d.estado === 'concluido' ? cartao.concluir : cartao.falhar;
                        encerrar({
                            estado: d.estado === 'concluido' ? 'Encerrada' : 'Em andamento',
                            frase: d.estado === 'concluido' ? 'Primeira busca encerrada.' : 'A primeira busca segue na fila.',
                            detalhe: d.estado === 'concluido'
                                ? 'Daqui em diante, só processo novo gera aviso. A última tentativa e eventuais pausas de cada combinação ficam na carteira.'
                                : 'O andamento não está mais disponível aqui. Os processos aparecem no acervo assim que forem encontrados.',
                            achados,
                            acoes: [{ rotulo: 'Ver o acervo', href: rotas.acervo }],
                        });
                        return;
                    }
                    if (d.estado !== 'ausente') {
                        cartao.atualizar({
                            frase: d.mensagem || 'Buscando os processos que já existem…',
                            fracao: d.progresso === null || d.progresso === undefined ? null : d.progresso / 100,
                            contador: { feitos: d.feitos || 0, total: d.total || total, unidade: d.unidade || 'partes', decorrido: d.decorrido || 0 },
                            achados,
                        });
                    }
                } catch (erro) {
                    if (vida.signal.aborted) return;
                    if ([401, 403, 404, 419].includes(erro.status) || ++falhasStatus >= 5) {
                        cartao.falhar({ estado: 'Sem atualização', frase: 'Não foi possível acompanhar a primeira busca agora.',
                            detalhe: [401, 419].includes(erro.status) ? 'Sua sessão expirou. Entre novamente para retomar.'
                                : 'A busca segue no servidor. Recarregue a página para retomar o acompanhamento.' });
                        return;
                    }
                }
                timerStatus = setTimeout(tique, 2500);
            };
            timerStatus = setTimeout(tique, 1500);
        }

        // ═══ Entrada ═════════════════════════════════════════════════════════════════════════
        const params = new URL(window.location.href).searchParams;
        if (params.get('alvo')) selecionarParte(params.get('alvo'), false);
        let pendente = null;
        try { pendente = JSON.parse(sessionStorage.getItem(chavePendente) || 'null'); } catch (_) {}
        if (pendente && pendente.token && pendente.entrada) {
            // Envio anterior sem resposta (aba recarregada no meio): reabre na conferência.
            estado.incerto = true;
            (pendente.entrada.alvos || []).forEach((a) => { estado.partes.add(a); const c = qsa('[data-vig-parte-opcao]').find((x) => x.value === a); if (c) c.checked = true; });
            (pendente.entrada.destinos || []).forEach((d) => { estado.destinos.add(d); const c = qsa('[data-vig-destino-opcao]').find((x) => x.value === d); if (c) c.checked = true; });
            estado.dias = Number(pendente.entrada.frequencia_dias) || estado.dias;
            estado.previa = { token: pendente.token };
            estado.etapa = 'revisao';
            if (telaContratar) { telaCarteira && (telaCarteira.hidden = true); telaContratar.hidden = false; render(); nota('Um envio anterior ficou sem resposta. Confira o resultado antes de continuar.', true); }
        } else if (params.get('nova') === '1') {
            abrirContratacao(params.get('alvo') || '');
        }
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initVigilancia);
    else window.initVigilancia();
})();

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
        // Rascunho da contratação na aba: F5 nas etapas 2 ou 3 não perde clientes, tribunais e
        // frequência. Só a sessionStorage da própria aba; some ao cancelar ou ativar.
        const chaveRascunho = 'vigilancia:rascunho:' + (dados.usuario || '');
        const lerRascunho = () => { try { return JSON.parse(sessionStorage.getItem(chaveRascunho) || 'null'); } catch (_) { return null; } };
        const descartarRascunho = () => { try { sessionStorage.removeItem(chaveRascunho); } catch (_) {} };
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
            if (!caixa || !corpo || !sim || !nao) return window.confirmarAcao(opcoes.textoPuro || opcoes.titulo || 'Confirmar?', opcoes.acao);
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
        // Desenho de 27/10/2026: cabe numa tela de notebook (altura medida em `ajustarAltura`), a
        // etapa 2 traz a frequência em cima com preço ciente da cota — antes ela dizia R$ 3,12/mês
        // e a revisão, R$ 0,00 para a mesma escolha — e a revisão mostra a cobertura num mapa.
        const telaCarteira = qs('[data-vig-tela="carteira"]');
        const telaContratar = qs('[data-vig-tela="contratar"]');
        const avancar = qs('[data-vig-avancar]');
        const voltar = qs('[data-vig-voltar]');
        const mensagem = qs('[data-vig-mensagem]');
        const aceite = qs('[data-vig-aceite]');
        const mapa = qs('[data-vig-mapa]');
        const jaVigiadas = new Set(dados.jaVigiadas || []);
        const cadencias = dados.cadencias || [];
        const elegiveis = dados.elegiveisCota || {};
        const ufsSegmento = dados.ufsSegmento || {};
        const cota = dados.cota || {};
        const ordemEtapas = ['cliente', 'cobertura', 'revisao'];
        const nomesEtapas = { cliente: 'Quem vigiar', cobertura: 'Onde e quando', revisao: 'Revisar e ativar' };
        const estado = { etapa: 'cliente', partes: new Set(), destinos: new Set(), dias: Number(dados.cadenciaPadrao) || 7, filtro: 'todos', ufFoco: '', previa: null, ocupado: false, incerto: false, versao: 0 };
        const normalizar = (v) => String(v ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLocaleLowerCase();
        const mobile = () => window.matchMedia('(max-width: 900px)').matches;
        const vagasCota = () => (Number(cota.limite) > 0 ? Math.max(0, Number(cota.disponiveis) || 0) : 0);
        // O selo da plataforma com as vagas usadas sobre o total, contadas no servidor. Vaga é
        // estoque, não período: sem o "Hoje" ou "no Mês" depois do contador.
        const seloVagas = () => window.seloConsumo({ tipo: 'cota', usado: Number(cota.limite) - vagasCota(), limite: Number(cota.limite) }, { periodo: false });
        const verificacoesNoMes = (dias) => Number((cadencias.find((c) => c.dias === dias) || {}).varreduras) || Math.max(1, Math.floor(30 / dias));
        const rotuloCurto = (rotulo) => String(rotulo || '').replace(' · ', ' ').replace(/º grau$/, 'º');
        const ufsDe = (destino) => ufsSegmento[String(destino).split('|')[0]] || [];
        const maiuscula = (texto) => String(texto || '').replace(/^./, (l) => l.toLocaleUpperCase());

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

        function rotuloCadencia(dias) {
            const c = cadencias.find((x) => x.dias === dias);
            return c ? c.rotulo : 'a cada ' + dias + ' dias';
        }

        // Desktop: o cartão vai até a base da janela e só as listas rolam por dentro.
        function ajustarAltura() {
            if (!telaContratar || telaContratar.hidden) return;
            if (mobile()) { telaContratar.style.removeProperty('--vig-altura'); return; }
            const topo = telaContratar.getBoundingClientRect().top + window.scrollY;
            // Piso de 420 px: abaixo disso as listas ficariam curtas demais, e a página rola.
            telaContratar.style.setProperty('--vig-altura', Math.max(420, Math.floor(window.innerHeight - topo - 16)) + 'px');
        }
        let quadroAltura = 0;
        on(window, 'resize', () => { cancelAnimationFrame(quadroAltura); quadroAltura = requestAnimationFrame(ajustarAltura); });

        function abrirContratacao(alvo, rascunho) {
            if (!telaContratar || !dados.habilitada) return;
            let refazerRevisao = false;
            // Reabrir a contratação em curso nunca descarta escolhas nem invalida um envio.
            if (!telaContratar.hidden) { qs('[data-vig-titulo]')?.focus(); return; }
            if (!estado.incerto) {
                estado.partes = new Set();
                estado.destinos = new Set();
                estado.dias = Number(dados.cadenciaPadrao) || 7;
                estado.previa = null;
                estado.filtro = 'todos';
                estado.ufFoco = '';
                qsa('[data-vig-parte-opcao]').forEach((c) => { c.checked = false; });
                qsa('[data-vig-destino-opcao]').forEach((c) => { c.checked = false; });
                qsa('[data-vig-filtro]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.vigFiltro === 'todos' ? 'true' : 'false'));
                const busca = qs('[data-vig-busca-parte]'); if (busca) busca.value = '';
                const radio = qsa('input[name="vig-frequencia"]').find((r) => Number(r.value) === estado.dias);
                if (radio) radio.checked = true;
                estado.etapa = 'cliente';
                if (rascunho) {
                    refazerRevisao = restaurarRascunho(rascunho);
                } else if (alvo) {
                    const caixa = qsa('[data-vig-parte-opcao]').find((c) => c.value === alvo);
                    if (caixa) { caixa.checked = true; estado.partes.add(alvo); estado.etapa = 'cobertura'; }
                }
            }
            telaCarteira && (telaCarteira.hidden = true);
            telaContratar.hidden = false;
            nota('');
            render();
            window.scrollTo(0, 0);
            ajustarAltura();
            qs('[data-vig-titulo]')?.focus({ preventScroll: true });
            const u = new URL(window.location.href);
            u.searchParams.set('nova', '1');
            history.replaceState(history.state, '', u);
            // Estava na revisão: o token antigo não serve mais; refaz no servidor (sem cobrança) e o
            // aceite volta desmarcado.
            if (refazerRevisao) revisar();
        }

        // Só o que ainda existe na tela volta: parte apagada ou tribunal fora da cobertura somem.
        // Devolve true quando o rascunho estava na revisão e ela precisa ser refeita.
        function restaurarRascunho(r) {
            const partes = new Set(Array.isArray(r.partes) ? r.partes : []);
            const destinos = new Set(Array.isArray(r.destinos) ? r.destinos : []);
            qsa('[data-vig-parte-opcao]').forEach((c) => { if (partes.has(c.value)) { c.checked = true; estado.partes.add(c.value); } });
            qsa('[data-vig-destino-opcao]').forEach((c) => { if (destinos.has(c.value)) { c.checked = true; estado.destinos.add(c.value); } });
            const radio = qsa('input[name="vig-frequencia"]').find((x) => Number(x.value) === Number(r.dias));
            if (radio) { radio.checked = true; estado.dias = Number(r.dias); }
            if (!estado.partes.size) { estado.etapa = 'cliente'; return false; }
            if (r.etapa === 'cobertura' || (r.etapa === 'revisao' && !estado.destinos.size)) { estado.etapa = 'cobertura'; return false; }
            if (r.etapa === 'revisao') { estado.etapa = 'cobertura'; return true; }
            estado.etapa = 'cliente';
            return false;
        }

        function guardarRascunho() {
            if (!telaContratar || telaContratar.hidden || estado.incerto || estado.etapa === 'resultado') return;
            try {
                sessionStorage.setItem(chaveRascunho, JSON.stringify({
                    etapa: estado.etapa, partes: Array.from(estado.partes), destinos: Array.from(estado.destinos), dias: estado.dias,
                }));
            } catch (_) {}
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
            descartarRascunho();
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
            if (estado.partes.size * estado.destinos.size > dados.loteMax) {
                nota('São ' + (estado.partes.size * estado.destinos.size) + ' combinações. O limite por contratação é ' + dados.loteMax + '; faça em partes.', true);
                return false;
            }
            if (alocar().novas === 0) { nota('Todas as combinações escolhidas já estão vigiadas. Escolha outro tribunal, grau ou cliente.', true); return false; }
            return true;
        }

        // ── Etapa 1: busca sem acento, por várias palavras e por CPF/CNPJ com ou sem pontuação ──
        const opcoesPartes = qsa('[data-vig-parte-linha]').map((linha) => {
            const caixa = linha.querySelector('[data-vig-parte-opcao]');
            const nome = caixa?.dataset.nome || '';
            return {
                linha, caixa, nome, n: normalizar(nome), nomeEl: linha.querySelector('[data-vig-nome]'),
                doc: normalizar(linha.dataset.doc).replace(/[^0-9a-z]/g, ''), tipo: linha.dataset.tipo, ja: Number(linha.dataset.ja) || 0,
            };
        });

        function realcar(o, termo) {
            if (!o.nomeEl) return;
            // O realce usa a posição no nome sem acento; só vale quando os dois têm o mesmo tamanho.
            const i = termo && o.n.length === o.nome.length ? o.n.indexOf(termo) : -1;
            o.nomeEl.innerHTML = i < 0 ? esc(o.nome)
                : esc(o.nome.slice(0, i)) + '<mark>' + esc(o.nome.slice(i, i + termo.length)) + '</mark>' + esc(o.nome.slice(i + termo.length));
        }

        function filtrarPartes() {
            if (!opcoesPartes.length) return;
            const palavras = normalizar(qs('[data-vig-busca-parte]')?.value).trim().split(/\s+/).filter(Boolean);
            const bate = (o) => palavras.every((p) => {
                const doc = p.replace(/[^0-9a-z]/g, '');
                return o.n.includes(p) || (doc.length >= 2 && /\d/.test(doc) && o.doc.includes(doc));
            });
            const noFiltro = (o) => estado.filtro === 'todos' || (estado.filtro === 'livres' ? o.ja === 0 : o.tipo === estado.filtro);
            const realce = palavras.find((p) => !/\d/.test(p));
            const contagem = { todos: 0, cliente: 0, participante: 0, livres: 0 };
            let visiveis = 0;
            opcoesPartes.forEach((o) => {
                const casa = bate(o);
                if (casa) {
                    contagem.todos++;
                    contagem[o.tipo] = (contagem[o.tipo] || 0) + 1;
                    if (o.ja === 0) contagem.livres++;
                }
                const mostra = casa && noFiltro(o);
                o.linha.hidden = !mostra;
                if (mostra) visiveis++;
                realcar(o, realce);
            });
            qsa('[data-vig-filtro-n]').forEach((el) => { el.textContent = String(contagem[el.dataset.vigFiltroN] || 0); });
            const vazio = qs('[data-vig-partes-vazia]'); if (vazio) vazio.hidden = visiveis > 0;
            const conta = qs('[data-vig-conta-partes]');
            if (conta) conta.textContent = visiveis === opcoesPartes.length ? opcoesPartes.length + ' com CPF/CNPJ' : visiveis + ' de ' + opcoesPartes.length;
            const marcar = qs('[data-vig-marcar="parte"]');
            if (marcar) {
                const faltam = opcoesPartes.filter((o) => !o.linha.hidden && !o.caixa.checked).length;
                marcar.disabled = faltam === 0;
                marcar.textContent = faltam === 0 && visiveis ? 'Todos marcados' : (visiveis === opcoesPartes.length ? 'Marcar todos' : 'Marcar os ' + visiveis + ' visíveis');
            }
        }

        function renderBandeja() {
            const chips = qs('[data-vig-chips]');
            if (!chips) return;
            const lista = Array.from(estado.partes);
            // No celular a faixa rola para o lado; no desktop ela mostra as 6 primeiras e um "+N".
            const mostrar = mobile() ? lista : lista.slice(0, 6);
            chips.innerHTML = mostrar.map((c) => '<span class="vig-chip"><span>' + esc(nomeDaParte(c)) + '</span>'
                + '<button type="button" data-vig-tirar="' + esc(c) + '" aria-label="Remover ' + esc(nomeDaParte(c)) + '">'
                + '<svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg></button></span>').join('')
                + (lista.length > mostrar.length ? '<span class="vig-chip vig-chip--mais">+' + (lista.length - mostrar.length) + '</span>' : '');
            chips.hidden = lista.length === 0;
            const dica = qs('[data-vig-dica]'); if (dica) dica.hidden = lista.length > 0;
            const rotulo = qs('[data-vig-bandeja-rotulo]'); if (rotulo) rotulo.hidden = lista.length === 0;
            const limpar = qs('[data-vig-limpar="parte"]'); if (limpar) limpar.hidden = lista.length === 0;
        }

        // ── Etapa 2 ──
        // Mesma ordem de `PreviaVigilancia::calcular` (parte a parte, destino a destino): é ela que
        // decide quais combinações ocupam as vagas da cota. O documento da parte ainda pode mudar o
        // custo de um destino, então a revisão do servidor continua sendo a palavra final.
        function alocar() {
            let vagas = estado.dias >= 7 ? vagasCota() : 0;
            const r = { combinacoes: estado.partes.size * estado.destinos.size, novas: 0, ja: 0, cota: 0, cobradas: 0, total: 0 };
            estado.partes.forEach((p) => estado.destinos.forEach((d) => {
                if (jaVigiadas.has(p + '|' + d)) { r.ja++; return; }
                r.novas++;
                if (vagas > 0 && elegiveis[d]) { vagas--; r.cota++; return; }
                r.cobradas++;
                r.total += precoDestino(d, estado.dias);
            }));
            r.total = Math.round(r.total * 100) / 100;
            return r;
        }

        function atualizarCobertura() {
            // "Já vigiada" frente às partes escolhidas: todas → desabilita; algumas → marca.
            const partes = Array.from(estado.partes);
            qsa('[data-vig-ja-destino]').forEach((el) => {
                const destino = el.dataset.vigJaDestino;
                const ja = partes.filter((p) => jaVigiadas.has(p + '|' + destino)).length;
                const todas = partes.length > 0 && ja === partes.length;
                el.hidden = ja === 0;
                el.textContent = ja === 0 ? '' : (partes.length === 1 || todas ? 'Já vigiada' : 'Já vigiada para ' + ja + ' de ' + partes.length);
                const rotulo = el.closest('label');
                if (!rotulo) return;
                rotulo.dataset.titulo = rotulo.dataset.titulo || rotulo.title;
                rotulo.title = rotulo.dataset.titulo + (ja ? ' · ' + el.textContent : '');
                rotulo.dataset.ja = todas ? 'todas' : (ja ? 'parcial' : '');
                const caixa = rotulo.querySelector('input');
                if (caixa) {
                    caixa.disabled = todas;
                    if (todas && caixa.checked) { caixa.checked = false; estado.destinos.delete(destino); }
                }
            });
            // Preço de cada frequência sobre os destinos ESCOLHIDOS (todos, se nenhum). De 7 dias
            // para cima, com vaga e destino elegível, o cartão diz o que a revisão vai dizer: R$ 0.
            const base = estado.destinos.size ? Array.from(estado.destinos) : Object.keys(dados.precosDestino || {});
            const algumElegivel = base.some((d) => elegiveis[d]);
            const vagas = vagasCota();
            // O cartão diz uma coisa só: o preço (ou "a partir de", se varia entre tribunais) ou a
            // cota. O preço fora da cota vai para o `title`, e a conta exata, para o rodapé.
            qsa('[data-vig-faixa]').forEach((el) => {
                const dias = Number(el.dataset.vigFaixa);
                const valores = base.map((d) => precoDestino(d, dias));
                if (!valores.length) return;
                const min = Math.min(...valores), max = Math.max(...valores);
                const preco = max <= 0 ? 'sem custo' : (min === max ? '' : 'a partir de ') + brl(min) + '/mês';
                const naCota = dias >= 7 && vagas > 0 && algumElegivel;
                if (naCota) el.innerHTML = seloVagas();
                else el.textContent = preco;
                const cartao = el.closest('[data-cadencia-opcao]');
                if (cartao) cartao.title = maiuscula(rotuloCadencia(dias)) + ', ' + (naCota
                    ? 'sem custo na cota do plano (' + plural(vagas, 'vaga livre', 'vagas livres') + '); fora dela, ' + preco + ' por combinação'
                    : preco + ' por combinação');
            });
            const conta = qs('[data-vig-conta-destinos]');
            if (conta) conta.textContent = estado.destinos.size ? plural(estado.destinos.size, 'tribunal/grau marcado', 'tribunais/graus marcados') : '1º e 2º grau por tribunal';
        }

        function renderRodape(etapa) {
            const resumo = qs('[data-vig-resumo]');
            const total = qs('[data-vig-total]');
            let texto = '', valor = null;
            if (!estado.incerto && etapa === 'cliente') {
                texto = estado.partes.size
                    ? '<b>' + plural(estado.partes.size, 'cliente selecionado', 'clientes selecionados') + '</b>' + (mobile() ? '' : ' · próximo: tribunais e frequência')
                    : 'Nenhum cliente selecionado';
            } else if (!estado.incerto && etapa === 'cobertura') {
                const c = alocar();
                if (!estado.destinos.size) {
                    texto = '<b>' + plural(estado.partes.size, 'cliente', 'clientes') + '</b> · marque ao menos um tribunal e grau';
                } else {
                    const detalhe = [c.cota ? c.cota + ' na cota' : '', c.cobradas ? plural(c.cobradas, 'cobrada', 'cobradas') : '', c.ja ? plural(c.ja, 'já vigiada', 'já vigiadas') : ''].filter(Boolean).join(' · ');
                    texto = '<b data-vig-combinacoes>' + plural(estado.partes.size, 'cliente', 'clientes') + ' × ' + plural(estado.destinos.size, 'tribunal/grau', 'tribunais/graus')
                        + ' = ' + plural(c.combinacoes, 'combinação', 'combinações') + '</b><br>' + esc(maiuscula(rotuloCadencia(estado.dias))) + (detalhe ? ' · ' + detalhe : '')
                        + (c.combinacoes > dados.loteMax ? ' · acima do limite de ' + dados.loteMax : '');
                    if (c.novas) valor = c.total;
                }
            }
            if (resumo) resumo.innerHTML = texto;
            if (total) {
                total.hidden = valor === null;
                const forte = qs('[data-vig-total-valor]');
                if (forte && valor !== null) forte.textContent = brl(valor);
            }
            const caixaAceite = qs('[data-vig-aceite-caixa]');
            if (caixaAceite) caixaAceite.hidden = etapa !== 'revisao' || estado.incerto;
        }

        // Toda troca de etapa volta ao topo: no celular a lista rola a página, e a etapa seguinte
        // abria no meio, com o usuário sem ver o começo dela.
        let etapaVista = null;
        function render() {
            if (!telaContratar) return;
            page.dataset.contratando = telaContratar.hidden ? 'false' : 'true';
            const etapa = estado.etapa;
            if (telaContratar.hidden) etapaVista = null;
            else if (etapaVista !== etapa) {
                if (etapaVista !== null) {
                    window.scrollTo(0, 0);
                    qsa('.vig-opcoes, .vig-tribunais, .vig-rev-lista, .vig-rev-lado, .vig-etapa--resultado', telaContratar).forEach((el) => { el.scrollTop = 0; });
                }
                etapaVista = etapa;
            }
            qsa('[data-vig-etapa]').forEach((el) => { el.hidden = el.dataset.vigEtapa !== etapa; });
            const indice = etapa === 'resultado' ? ordemEtapas.length : ordemEtapas.indexOf(etapa);
            const titulo = qs('[data-vig-titulo]');
            if (titulo) titulo.textContent = estado.incerto ? 'Confira a ativação anterior' : (etapa === 'resultado' ? 'Resultado da ativação' : 'Nova vigilância');
            const subtitulo = qs('[data-vig-subtitulo]');
            if (subtitulo) subtitulo.textContent = estado.incerto ? 'O envio anterior não teve resposta. Confira antes de tentar de novo.'
                : (etapa === 'resultado' ? 'Ativação enviada' : 'Etapa ' + (indice + 1) + ' de 3 · ' + nomesEtapas[etapa]);
            qsa('[data-vig-ir]').forEach((b) => {
                const i = ordemEtapas.indexOf(b.dataset.vigIr);
                b.setAttribute('aria-current', i === indice ? 'step' : 'false');
                b.dataset.feita = i < indice ? 'true' : 'false';
                b.disabled = estado.ocupado || estado.incerto || etapa === 'resultado'
                    || (i === 1 && estado.partes.size === 0) || (i === 2 && (estado.partes.size === 0 || estado.destinos.size === 0));
            });
            if (etapa === 'cliente') { filtrarPartes(); renderBandeja(); }
            if (etapa === 'cobertura') atualizarCobertura();
            renderRodape(etapa);

            voltar.hidden = etapa === 'resultado';
            avancar.hidden = false;
            voltar.textContent = etapa === 'cliente' ? 'Cancelar' : (etapa === 'revisao' && !mobile() ? 'Voltar e ajustar' : 'Voltar');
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
            guardarRascunho();
        }

        // Seleção de partes, destinos e frequência.
        on(telaContratar, 'change', (e) => {
            const parte = e.target.closest('[data-vig-parte-opcao]');
            if (parte) { parte.checked ? estado.partes.add(parte.value) : estado.partes.delete(parte.value); estado.previa = null; nota(''); render(); return; }
            const destino = e.target.closest('[data-vig-destino-opcao]');
            if (destino) { destino.checked ? estado.destinos.add(destino.value) : estado.destinos.delete(destino.value); estado.previa = null; nota(''); render(); return; }
            if (e.target.name === 'vig-frequencia') { estado.dias = Number(e.target.value); estado.previa = null; render(); return; }
            if (e.target === aceite) render();
        });
        on(qs('[data-vig-busca-parte]'), 'input', filtrarPartes);
        on(qs('[data-vig-busca-destino]'), 'input', (e) => {
            const termo = normalizar(e.target.value).trim();
            let visiveis = 0;
            qsa('[data-vig-tribunal-linha]').forEach((l) => {
                const bate = termo === '' || normalizar(l.dataset.busca).includes(termo);
                l.hidden = !bate;
                if (bate) visiveis++;
            });
            qsa('[data-vig-grupo]').forEach((g) => { g.hidden = !g.querySelector('[data-vig-tribunal-linha]:not([hidden])'); });
            const vazio = qs('[data-vig-destinos-vazia]'); if (vazio) vazio.hidden = visiveis > 0;
        });
        on(telaContratar, 'click', (e) => {
            const ir = e.target.closest('[data-vig-ir]');
            if (ir && !ir.disabled) { irPara(ir.dataset.vigIr); return; }
            const filtro = e.target.closest('[data-vig-filtro]');
            if (filtro) {
                estado.filtro = filtro.dataset.vigFiltro;
                qsa('[data-vig-filtro]').forEach((b) => b.setAttribute('aria-pressed', b === filtro ? 'true' : 'false'));
                filtrarPartes();
                return;
            }
            const tirar = e.target.closest('[data-vig-tirar]');
            if (tirar) {
                const chave = tirar.dataset.vigTirar;
                estado.partes.delete(chave);
                const caixa = qsa('[data-vig-parte-opcao]').find((c) => c.value === chave);
                if (caixa) caixa.checked = false;
                estado.previa = null;
                render();
                qs('[data-vig-busca-parte]')?.focus();
                return;
            }
            const condicoes = e.target.closest('[data-vig-condicoes]');
            if (condicoes) {
                const extra = qs('[data-vig-condicoes-extra]');
                const abrir = extra?.hidden;
                if (extra) extra.hidden = !abrir;
                condicoes.setAttribute('aria-expanded', abrir ? 'true' : 'false');
                condicoes.textContent = abrir ? 'Menos condições' : 'Todas as condições';
                return;
            }
            if (e.target.closest('[data-vig-foco-limpar]')) { focarUf(''); return; }
            const uf = e.target.closest('[data-vig-uf], [data-vig-uf-rotulo]');
            if (uf) {
                const sigla = uf.dataset.vigUf || uf.dataset.vigUfRotulo;
                if (mapa?.querySelector('[data-vig-uf="' + sigla + '"][role="button"]')) focarUf(estado.ufFoco === sigla ? '' : sigla);
                return;
            }
            const marcar = e.target.closest('[data-vig-marcar]');
            const limpar = e.target.closest('[data-vig-limpar]');
            if (!marcar && !limpar) return;
            const tipo = (marcar || limpar).dataset.vigMarcar || (marcar || limpar).dataset.vigLimpar;
            const sel = tipo === 'parte' ? '[data-vig-parte-opcao]' : '[data-vig-destino-opcao]';
            const conjunto = tipo === 'parte' ? estado.partes : estado.destinos;
            const grau = marcar?.dataset.grau;
            // Só o VISÍVEL: com filtro aplicado, marcar tudo contrataria quem foi filtrado fora.
            qsa(sel).filter((c) => !c.disabled && !c.closest('[hidden]') && (!grau || c.value.endsWith('|' + grau))).forEach((c) => {
                c.checked = !!marcar;
                marcar ? conjunto.add(c.value) : conjunto.delete(c.value);
            });
            estado.previa = null;
            nota('');
            render();
        });
        on(telaContratar, 'keydown', (e) => {
            const uf = e.target.closest?.('[data-vig-uf][role="button"]');
            if (!uf || (e.key !== 'Enter' && e.key !== ' ')) return;
            e.preventDefault();
            focarUf(estado.ufFoco === uf.dataset.vigUf ? '' : uf.dataset.vigUf);
        });

        on(voltar, 'click', () => {
            if (estado.ocupado) return;
            if (estado.etapa === 'cliente') { fecharContratacao(false); return; }
            irPara(estado.etapa === 'revisao' ? 'cobertura' : 'cliente');
            qs('[data-vig-titulo]')?.focus({ preventScroll: true });
        });
        on(avancar, 'click', () => {
            if (estado.ocupado) return;
            if (estado.incerto) { conferirRecibo(); return; }
            if (estado.etapa === 'cliente') { if (validarPartes()) { estado.etapa = 'cobertura'; nota(''); render(); qs('[data-vig-titulo]')?.focus({ preventScroll: true }); } return; }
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
                if (versao === estado.versao) { estado.ocupado = false; render(); qs('[data-vig-titulo]')?.focus({ preventScroll: true }); }
            }
        }

        // ── Etapa 3: mapa da cobertura ──
        const ufsCobertas = new Set();
        Object.values(ufsSegmento).forEach((lista) => (lista || []).forEach((uf) => ufsCobertas.add(uf)));

        // Estadual marcado > só federal > disponível, não marcado > sem cobertura. Combinação
        // recusada não pinta: o mapa mostra onde a contratação vai de fato procurar.
        function pintarMapa() {
            if (!mapa) return;
            const est = {}, fed = {};
            (estado.previa?.linhas || []).filter((l) => l.estado !== 'recusada').forEach((l) => {
                const alvo = String(l.destino).startsWith('8.') ? est : fed;
                ufsDe(l.destino).forEach((uf) => { (alvo[uf] = alvo[uf] || new Set()).add(rotuloCurto(l.rotulo)); });
            });
            if (estado.ufFoco && !est[estado.ufFoco] && !fed[estado.ufFoco]) estado.ufFoco = '';
            const conta = { est: 0, fed: 0, disp: 0, sem: 0 };
            qsa('[data-vig-uf]', mapa).forEach((g) => {
                const uf = g.dataset.vigUf;
                const cat = est[uf] ? 'est' : (fed[uf] ? 'fed' : (ufsCobertas.has(uf) ? 'disp' : 'sem'));
                conta[cat]++;
                const marcados = [...(est[uf] || []), ...(fed[uf] || [])];
                const ativa = marcados.length > 0;
                const texto = g.dataset.vigUfNome + ': ' + (ativa ? marcados.join(', ') + (cat === 'fed' ? ' (só Justiça Federal)' : '')
                    : (cat === 'disp' ? 'tem cobertura, não marcado' : 'sem cobertura hoje'));
                g.setAttribute('class', 'vig-mapa-uf vig-mapa-uf--' + cat + (ativa ? ' vig-mapa-uf--ativa' : '') + (estado.ufFoco === uf ? ' vig-mapa-uf--foco' : ''));
                const titulo = g.querySelector('title'); if (titulo) titulo.textContent = texto;
                if (ativa) {
                    g.removeAttribute('aria-hidden');
                    g.setAttribute('role', 'button');
                    g.setAttribute('tabindex', '0');
                    g.setAttribute('aria-label', texto);
                    g.setAttribute('aria-pressed', estado.ufFoco === uf ? 'true' : 'false');
                } else {
                    ['role', 'tabindex', 'aria-label', 'aria-pressed'].forEach((a) => g.removeAttribute(a));
                    g.setAttribute('aria-hidden', 'true');
                }
                const rotulo = mapa.querySelector('[data-vig-uf-rotulo="' + uf + '"]');
                if (rotulo) rotulo.setAttribute('class', 'vig-mapa-rotulo vig-mapa-rotulo--' + cat + (ativa ? ' vig-mapa-rotulo--ativa' : ''));
            });
            mapa.classList.toggle('vig-mapa--focado', !!estado.ufFoco);
            const legenda = qs('[data-vig-mapa-legenda]');
            if (legenda) legenda.innerHTML = [['est', 'Estadual'], ['fed', 'Só federal'], ['disp', 'Não marcado'], ['sem', 'Sem cobertura']]
                .map(([c, rotulo]) => '<li><span class="vig-mapa-amostra vig-mapa-amostra--' + c + '" aria-hidden="true"></span>' + rotulo + ' · ' + conta[c] + '</li>').join('');
        }

        // Clique num estado: a lista ao lado apaga os tribunais que não o alcançam.
        function focarUf(uf) {
            estado.ufFoco = uf;
            pintarMapa();
            const foco = estado.ufFoco;
            qsa('[data-vig-ufs]', qs('[data-vig-revisao]')).forEach((li) => {
                li.classList.toggle('vig-pilula--apagada', !!foco && !li.dataset.vigUfs.split(',').includes(foco));
            });
            const p = estado.previa;
            const sub = qs('[data-vig-rev-sub]');
            if (sub && p) {
                const titulo = foco && mapa?.querySelector('[data-vig-uf="' + foco + '"] title');
                const destinos = new Set((p.linhas || []).map((l) => l.destino)).size;
                sub.textContent = titulo ? titulo.textContent
                    : maiuscula(p.cadencia) + ' · ' + plural(destinos, 'tribunal/grau', 'tribunais/graus') + ' · ' + (mobile() ? 'toque' : 'clique') + ' num estado para filtrar';
            }
            const limpar = qs('[data-vig-foco-limpar]'); if (limpar) limpar.hidden = !foco;
        }

        function renderRevisao() {
            const p = estado.previa;
            const alvo = qs('[data-vig-revisao]');
            if (!p || !alvo) return;
            const linhas = p.linhas || [];
            const porParte = {};
            linhas.forEach((l) => { (porParte[l.alvo] = porParte[l.alvo] || []).push(l); });
            const identidades = {};
            (p.partes || []).forEach((i) => { identidades[i.chave] = i; });
            alvo.innerHTML = Object.keys(porParte).map((chave) => {
                const id = identidades[chave];
                return '<section class="vig-rev-parte"><header><strong>' + esc(id ? id.nome : nomeDaParte(chave)) + '</strong><span>' + esc(id ? id.documento : '') + '</span></header><ul>'
                    + porParte[chave].map((l) => {
                        let texto, classe = '';
                        if (l.estado === 'recusada') { texto = esc(l.motivo); classe = ' vig-pilula--recusada'; }
                        else if (l.estado === 'existente') { texto = 'já vigiada'; classe = ' vig-pilula--ja'; }
                        else if (l.inclusa) { texto = seloVagas(); classe = ' vig-pilula--cota'; }
                        else texto = esc(Number(l.mensal) <= 0 ? 'sem custo' : brl(l.mensal) + '/mês');
                        return '<li class="vig-pilula' + classe + '" data-vig-ufs="' + esc(ufsDe(l.destino).join(',')) + '"><b>' + esc(rotuloCurto(l.rotulo)) + '</b>' + texto + '</li>';
                    }).join('') + '</ul></section>';
            }).join('');

            const cobradas = Math.max(0, (p.novas || 0) - (p.incluidas || 0));
            const unitarios = Array.from(new Set(linhas.filter((l) => l.estado === 'nova' && !l.inclusa).map((l) => Number(l.preco_verificacao) || 0)));
            const total = qs('[data-vig-rev-total]'); if (total) total.textContent = brl(p.mensal_novo);
            const totalSub = qs('[data-vig-rev-total-sub]');
            if (totalSub) totalSub.textContent = Number(p.mensal_novo) <= 0
                ? (p.incluidas ? 'Tudo na cota do plano: sem cobrança.' : 'Sem cobrança nesta contratação.')
                : (p.por_verificacao ? 'Debitado a cada verificação; varia com os dias úteis do mês.' : 'Recorrente, debitado do saldo a cada ciclo mensal.');
            const custos = [];
            if (p.incluidas) custos.push([plural(p.incluidas, 'combinação na cota do plano', 'combinações na cota do plano'), '', brl(0)]);
            if (cobradas) custos.push([plural(cobradas, 'combinação cobrada', 'combinações cobradas'),
                p.por_verificacao
                    ? (unitarios.length === 1 ? brl(unitarios[0]) + ' por verificação' : 'preço avulso de cada tribunal') + ' · ~' + verificacoesNoMes(Number(p.frequencia_dias)) + '/mês'
                    : 'mensalidade de cada combinação',
                brl(p.mensal_novo)]);
            if (p.existentes) custos.push([plural(p.existentes, 'já vigiada', 'já vigiadas'), '', 'sem nova cobrança']);
            if (p.recusadas) custos.push([plural(p.recusadas, 'recusada', 'recusadas'), 'o motivo está na lista', '-']);
            custos.push(['Saldo atual', '', brl(p.saldo), true]);
            const dl = qs('[data-vig-rev-linhas]');
            if (dl) dl.innerHTML = custos.map(([titulo, sub, valor, saldo]) => '<div' + (saldo ? ' class="vig-rev-linhas__saldo"' : '') + '><dt>' + esc(titulo)
                + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</dt><dd>' + esc(valor) + '</dd></div>').join('');
            const aviso = qs('[data-vig-rev-saldo]');
            const saldoCurto = p.mensal_novo > 0 && p.saldo < p.primeiro_ciclo;
            if (aviso) {
                aviso.hidden = !saldoCurto;
                aviso.innerHTML = saldoCurto ? 'Seu saldo (' + esc(brl(p.saldo)) + ') não cobre o primeiro ciclo (' + esc(brl(p.primeiro_ciclo)) + '). O que não couber fica <strong>pausado</strong> até a recarga. <a href="' + esc(rotas.saldo) + '" data-link data-no-active>Recarregar saldo</a>' : '';
            }
            focarUf('');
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
            descartarRascunho();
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
            qs('[data-vig-titulo]')?.focus({ preventScroll: true });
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
            if (telaContratar) { telaCarteira && (telaCarteira.hidden = true); telaContratar.hidden = false; render(); ajustarAltura(); nota('Um envio anterior ficou sem resposta. Confira o resultado antes de continuar.', true); }
        } else if (params.get('nova') === '1') {
            abrirContratacao(params.get('alvo') || '', lerRascunho());
        }
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initVigilancia);
    else window.initVigilancia();
})();

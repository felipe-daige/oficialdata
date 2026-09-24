// Assistente em etapas das calculadoras. Só COLETA respostas e desenha; a conta é do PHP
// (AssistenteSentenca + motor). Spec: docs/produtos/calculos/assistente.md.
(function () {
    'use strict';

    const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const NUM2 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ETAPAS = {
        sentenca: ['processo', 'reu', 'valor', 'juros', 'indice', 'intimacao', 'sucumbencia', 'resultado'],
        atualizacao: ['valor', 'ate', 'indice_simples', 'juros_simples', 'resultado'],
    };
    const VALIDADE_RASCUNHO_MS = 7 * 24 * 3600 * 1000;

    function centsDoTexto(v) { const d = String(v || '').replace(/\D/g, ''); return d ? parseInt(d, 10) : 0; }
    function num(v) { const n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return Number.isFinite(n) ? n : 0; }
    function dataBr(iso) { if (!iso) return ''; const [a, m, d] = iso.split('-'); return d + '/' + m + '/' + a; }
    function csrf() { const m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function lerJson(id) { const el = document.getElementById(id); try { return JSON.parse(el.textContent || 'null') || {}; } catch (e) { return {}; } }
    function esc(s) { const d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    window.initCalculoAssistente = function initCalculoAssistente() {
        const root = document.getElementById('calc-assistente');
        if (!root) return;
        if (root.dataset.assistenteInit === '1') return;
        root.dataset.assistenteInit = '1';

        const dados = lerJson('assistente-dados');
        const fluxo = root.dataset.fluxo;
        const ordem = ETAPAS[fluxo];
        const el = (n) => root.querySelector('[data-el="' + n + '"]');
        const CHAVE = 'calc-assistente:' + root.dataset.usuario + ':' + (root.dataset.salvo || 'novo') + ':' + fluxo;

        const estado = {
            versao: 1, fluxo: fluxo, etapa: ordem[0],
            respostas: fluxo === 'sentenca'
                ? { virada_legal: true, data_calculo: dados.hoje, sucumbencia: null }
                : { data_calculo: dados.hoje, indice: 'ipca', juros: null },
            meta: { titulo: '', cliente_id: null, parte_autora: '', parte_re: '', numero_processo: '' },
        };

        // Cálculo salvo: respostas vêm do banco e abre direto no resultado.
        if (dados.salvo && dados.salvo.respostas_assistente) {
            Object.assign(estado.respostas, dados.salvo.respostas_assistente.respostas || {});
            estado.meta = { titulo: dados.salvo.titulo || '', cliente_id: dados.salvo.cliente_id, parte_autora: dados.salvo.parte_autora || '', parte_re: dados.salvo.parte_re || '', numero_processo: dados.salvo.numero_processo || '' };
            estado.etapa = 'resultado';
        }
        // Rascunho só nasce de edição REAL (abrir um salvo não grava nada) e só vale se for mais novo
        // que o registro — senão um rascunho abandonado, ou de outro navegador, mostraria um número
        // que não é o salvo, sem aviso.
        let tocado = false;
        try {
            const r = JSON.parse(localStorage.getItem(CHAVE) || 'null');
            const salvoEm = dados.salvo && dados.salvo.atualizado_em ? dados.salvo.atualizado_em : 0;
            if (r && r.em > salvoEm && Date.now() - r.em < VALIDADE_RASCUNHO_MS && r.dados && r.dados.fluxo === fluxo) {
                tocado = true;
                Object.assign(estado.respostas, r.dados.respostas || {});
                Object.assign(estado.meta, r.dados.meta || {});
                if (ordem.includes(r.dados.etapa)) estado.etapa = r.dados.etapa;
            } else if (r) { localStorage.removeItem(CHAVE); }
        } catch (e) { /* storage bloqueado: segue sem rascunho */ }
        // Sugestões do processo (?processo=): partes e número; valor/data só como sugestão na etapa.
        if (dados.sugestoes && !dados.salvo) aplicarProcesso(dados.sugestoes, false);

        function guardar() {
            if (!tocado) return;
            try { localStorage.setItem(CHAVE, JSON.stringify({ em: Date.now(), dados: { fluxo, etapa: estado.etapa, respostas: estado.respostas, meta: estado.meta } })); } catch (e) { /* idem */ }
        }
        window._assistenteApagarRascunho = function () { try { localStorage.removeItem(CHAVE); } catch (e) { /* idem */ } };

        function aplicarProcesso(p, avancar) {
            estado.respostas.processo_id = p.id;
            estado.meta.numero_processo = p.numero || '';
            estado.meta.parte_autora = p.autora || '';
            estado.meta.parte_re = p.re || '';
            if (p.cliente_id) estado.meta.cliente_id = p.cliente_id;
            estado.sugestao = p;
            if (avancar) irPara('reu');
        }

        // ── Leitura/escrita dos campos da etapa ──────────────────────────────────
        function secao(id) { return root.querySelector('[data-etapa="' + id + '"]'); }

        function preencher(id) {
            const s = secao(id);
            if (!s) return;
            s.querySelectorAll('[data-r]').forEach((c) => {
                const k = c.dataset.r;
                const v = estado.respostas[k];
                if (c.type === 'radio') c.checked = v !== undefined && v !== null && String(v === true ? 1 : v === false ? 0 : v) === c.value;
                else if (c.type === 'checkbox') c.checked = v !== false;
                else if (c.dataset.moeda !== undefined) c.value = v ? NUM2.format(v / 100) : '';
                else if (k !== 'busca_processo') c.value = v == null ? '' : v;
            });
            atualizarDependentes();
        }

        function ler(c) {
            const k = c.dataset.r;
            if (k === 'busca_processo') return;
            if (c.type === 'radio') {
                if (!c.checked) return;
                const booleano = ['sentenca_fixou', 'intimado_523'].includes(k);
                estado.respostas[k] = booleano ? c.value === '1' : c.value;
            } else if (c.type === 'checkbox') estado.respostas[k] = c.checked;
            else if (c.dataset.moeda !== undefined) { estado.respostas[k] = centsDoTexto(c.value); c.value = estado.respostas[k] ? NUM2.format(estado.respostas[k] / 100) : ''; }
            else if (['juros_taxa_mensal', 'sucumbencia_pct'].includes(k)) estado.respostas[k] = c.value === '' ? null : num(c.value);
            else estado.respostas[k] = c.value || null;
        }

        // Campos que dependem de outra resposta (mostrar/esconder, texto de ajuda).
        function atualizarDependentes() {
            const r = estado.respostas;
            const reu = r.reu || 'particular';
            const toggle = (n, on) => { const e = el(n); if (e) e.classList.toggle('hidden', !on); };
            const ajuda = el('ajuda-caso');
            if (ajuda && r.caso) ajuda.textContent = ajuda.dataset[r.caso];
            const desc = el('descricao-padrao'); if (desc) desc.textContent = desc.dataset[reu];
            const virada = el('texto-virada'); if (virada) virada.textContent = virada.dataset[reu];
            toggle('bloco-fixou', r.sentenca_fixou === true);
            toggle('bloco-intimacao', r.intimado_523 === true);
            toggle('bloco-juros', r.juros === 'mensal');
            root.querySelectorAll('[data-quando]').forEach((c) => c.classList.toggle('hidden', c.dataset.quando !== r.sucumbencia));
            // Juros "evento"/"citação"/"outra": a data é sempre pedida; na 1ª vez sugere a data-base.
            const sug = el('sugestao-valor');
            if (sug && estado.sugestao) {
                sug.classList.remove('hidden');
                sug.textContent = 'Valor da causa no processo: ' + BRL.format((estado.sugestao.valor_cents || 0) / 100)
                    + (estado.sugestao.distribuicao ? ', distribuído em ' + dataBr(estado.sugestao.distribuicao) : '')
                    + '. É o valor pedido no início, não o da condenação — confira.';
            }
        }

        // ── Validação por etapa: "Continuar" só habilita com a etapa completa ────
        function etapaValida(id) {
            const r = estado.respostas;
            switch (id) {
                case 'processo': return !!r.processo_id || r.avulso === true;
                case 'reu': return !!r.reu;
                case 'valor': return !!r.valor_cents && !!r.data_base && (fluxo !== 'sentenca' || !!r.caso);
                case 'juros': return !!r.juros_desde && !!r.data_juros;
                case 'indice': return r.sentenca_fixou === false || (r.sentenca_fixou === true && !!r.indice && r.juros_taxa_mensal !== null && r.juros_taxa_mensal !== undefined);
                case 'intimacao': return r.intimado_523 === false || (r.intimado_523 === true && !!r.data_intimacao);
                case 'sucumbencia': return r.sucumbencia === 'nao' || (r.sucumbencia === 'percentual' && r.sucumbencia_pct > 0) || (r.sucumbencia === 'fixo' && r.sucumbencia_fixo_cents > 0);
                case 'ate': return !!r.data_calculo && (!r.data_base || r.data_calculo > r.data_base);
                case 'indice_simples': return !!r.indice;
                case 'juros_simples': return r.juros === 'nao' || (r.juros === 'mensal' && r.juros_taxa_mensal > 0 && !!r.data_juros);
                default: return true;
            }
        }
        function mensagemDaEtapa(id) {
            if (id === 'ate' && estado.respostas.data_calculo && estado.respostas.data_base && estado.respostas.data_calculo <= estado.respostas.data_base) {
                return 'A data do cálculo precisa ser depois da data do valor.';
            }
            return '';
        }

        // ── Chips: uma linha curta por resposta dada, clicável ───────────────────
        function chips() {
            const r = estado.respostas;
            const lista = [];
            const idx = ordem.indexOf(estado.etapa);
            const passou = (id) => ordem.indexOf(id) < idx || estado.etapa === 'resultado';
            if (fluxo === 'sentenca') {
                if (passou('processo')) lista.push(['processo', r.processo_id ? (estado.meta.numero_processo || 'Processo') : 'Avulso']);
                if (passou('reu') && r.reu) lista.push(['reu', r.reu === 'fazenda' ? 'Fazenda Pública' : 'Particular']);
                if (passou('valor') && r.valor_cents) lista.push(['valor', BRL.format(r.valor_cents / 100) + ' em ' + dataBr(r.data_base)]);
                if (passou('juros') && r.data_juros) lista.push(['juros', 'Juros desde ' + dataBr(r.data_juros)]);
                if (passou('indice')) lista.push(['indice', r.sentenca_fixou ? 'Índice da sentença' : 'Padrão legal']);
                if (passou('intimacao')) lista.push(['intimacao', r.intimado_523 ? 'Com art. 523' : 'Sem art. 523']);
                if (passou('sucumbencia') && r.sucumbencia) lista.push(['sucumbencia', r.sucumbencia === 'nao' ? 'Sem sucumbência' : 'Sucumbência']);
            } else {
                if (passou('valor') && r.valor_cents) lista.push(['valor', BRL.format(r.valor_cents / 100) + ' em ' + dataBr(r.data_base)]);
                if (passou('ate')) lista.push(['ate', 'Até ' + dataBr(r.data_calculo)]);
                if (passou('indice_simples')) lista.push(['indice_simples', (r.indice || '').toUpperCase()]);
                if (passou('juros_simples') && r.juros) lista.push(['juros_simples', r.juros === 'nao' ? 'Sem juros' : r.juros_taxa_mensal + '% a.m.']);
            }
            el('chips').innerHTML = lista.map(([id, txt]) =>
                '<button type="button" data-ir="' + id + '" class="px-2 py-0.5 rounded border border-gray-300 bg-white text-sm text-gray-700 hover:border-gray-800">' + esc(txt) + '</button>'
            ).join('');
        }

        // ── Navegação ────────────────────────────────────────────────────────────
        function irPara(id) {
            estado.etapa = id;
            ordem.forEach((e) => { const s = secao(e); if (s) s.classList.toggle('hidden', e !== id); });
            const i = ordem.indexOf(id);
            const total = ordem.length - 1;
            el('progresso').textContent = id === 'resultado' ? 'Resultado' : 'Etapa ' + (i + 1) + ' de ' + total;
            el('barra').style.width = (id === 'resultado' ? 100 : Math.round((i / total) * 100)) + '%';
            el('navegacao').classList.toggle('hidden', id === 'resultado');
            root.querySelector('[data-acao="voltar"]').style.visibility = i === 0 ? 'hidden' : 'visible';
            esconderErro();
            preencher(id);
            chips();
            atualizarContinuar();
            guardar();
            if (id === 'resultado' && typeof window._assistenteResultado === 'function') window._assistenteResultado(estado, dados);
            const foco = secao(id) && secao(id).querySelector('input:not([type=hidden]),select');
            if (foco && id !== 'resultado') foco.focus({ preventScroll: true });
        }
        function atualizarContinuar() {
            const ok = etapaValida(estado.etapa);
            root.querySelector('[data-acao="continuar"]').disabled = !ok;
            const msg = mensagemDaEtapa(estado.etapa);
            if (msg) mostrarErro(msg); else esconderErro();
        }
        function mostrarErro(m) { const e = document.getElementById('assistente-erro'); e.textContent = m; e.classList.remove('hidden'); }
        function esconderErro() { document.getElementById('assistente-erro').classList.add('hidden'); }
        window._assistenteIrPara = irPara;
        window._assistenteMostrarErro = mostrarErro;

        // ── Busca de processo (etapa 1) ──────────────────────────────────────────
        let tBusca = null;
        let seqBusca = 0;
        async function buscarProcesso(q) {
            const minha = ++seqBusca;
            const caixa = el('resultados-processo');
            if (q.trim().length < 3) { caixa.innerHTML = ''; return; }
            try {
                const resp = await fetch(root.dataset.urlProcessos + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await resp.json();
                if (minha !== seqBusca) return;
                const lista = data.processos || [];
                caixa.innerHTML = lista.length === 0
                    ? '<p class="text-sm text-gray-500">Nenhum processo encontrado.</p>'
                    : lista.map((p, i) => '<button type="button" data-processo-idx="' + i + '" class="block w-full text-left border border-gray-300 rounded px-3 py-2 hover:bg-gray-50">'
                        + '<span class="block font-mono text-sm text-gray-900">' + esc(p.numero) + '</span>'
                        + '<span class="block text-sm text-gray-500">' + esc([p.classe, [p.autora, p.re].filter(Boolean).join(' × ')].filter(Boolean).join(' · ')) + '</span></button>').join('');
                caixa._lista = lista;
            } catch (e) { caixa.innerHTML = '<p class="text-sm text-gray-500">Não foi possível buscar agora.</p>'; }
        }

        // ── Eventos (delegados no root: sobrevivem ao re-render do resultado) ────
        root.addEventListener('input', (ev) => {
            const c = ev.target.closest('[data-r]');
            if (!c) return;
            if (c.dataset.r === 'busca_processo') { clearTimeout(tBusca); tBusca = setTimeout(() => buscarProcesso(c.value), 300); return; }
            if (c.dataset.moeda !== undefined || c.type === 'radio' || c.type === 'checkbox') return; // tratados no change
            tocado = true;
            ler(c); atualizarDependentes(); atualizarContinuar(); guardar();
        });
        root.addEventListener('change', (ev) => {
            const c = ev.target.closest('[data-r]');
            if (!c || c.dataset.r === 'busca_processo') return;
            tocado = true;
            ler(c);
            // Primeira escolha do "juros desde": sugere a data-base (o usuário ajusta).
            if (c.dataset.r === 'juros_desde' && !estado.respostas.data_juros) { estado.respostas.data_juros = estado.respostas.data_base || null; preencher('juros'); }
            // Fluxo simples: juros correm, por padrão, desde a data do valor (spec §2).
            if (c.dataset.r === 'juros' && c.value === 'mensal' && !estado.respostas.data_juros) { estado.respostas.data_juros = estado.respostas.data_base || null; preencher('juros_simples'); }
            atualizarDependentes(); atualizarContinuar(); guardar();
        });
        root.addEventListener('click', (ev) => {
            const ir = ev.target.closest('[data-ir]');
            if (ir) { irPara(ir.dataset.ir); return; }
            const proc = ev.target.closest('[data-processo-idx]');
            if (proc) { const lista = el('resultados-processo')._lista || []; tocado = true; aplicarProcesso(lista[+proc.dataset.processoIdx], true); return; }
            const acao = ev.target.closest('[data-acao]');
            if (!acao) return;
            const i = ordem.indexOf(estado.etapa);
            if (acao.dataset.acao === 'avulso') { tocado = true; estado.respostas.avulso = true; delete estado.respostas.processo_id; irPara(ordem[i + 1]); }
            if (acao.dataset.acao === 'continuar' && etapaValida(estado.etapa)) irPara(ordem[i + 1]);
            if (acao.dataset.acao === 'voltar' && i > 0) irPara(ordem[i - 1]);
        });
        root.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' && ev.target.matches('input:not([type=search])') && etapaValida(estado.etapa) && estado.etapa !== 'resultado') {
                ev.preventDefault(); irPara(ordem[ordem.indexOf(estado.etapa) + 1]);
            }
        });

        window._assistenteEstado = estado;
        irPara(estado.etapa);
    };

    // ── Resultado (Task 9) ───────────────────────────────────────────────────────
    let seqPrevia = 0;
    let recalculando = false;

    function corpo(estado) {
        return Object.assign({
            respostas_assistente: { versao: 1, fluxo: estado.fluxo, etapa: 'resultado', respostas: estado.respostas },
        }, estado.meta);
    }

    function tituloSugerido(estado) {
        const nome = estado.fluxo === 'sentenca' ? 'Cumprimento de sentença' : 'Atualização de valor';
        const partes = [estado.meta.parte_autora, estado.meta.parte_re].filter(Boolean).join(' × ');
        return nome + ' — ' + (partes || new Date().toLocaleDateString('pt-BR'));
    }

    async function postar(url, corpoJson, extraHeaders) {
        return fetch(url, {
            method: 'POST',
            headers: Object.assign({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() }, extraHeaders || {}),
            body: JSON.stringify(corpoJson),
        });
    }

    function linha(rotulo, cents, forte) {
        return '<div class="flex justify-between' + (forte ? ' pt-2 border-t border-gray-200 font-semibold text-gray-900' : ' text-gray-700') + '">'
            + '<dt>' + esc(rotulo) + '</dt><dd class="font-mono">' + BRL.format((cents || 0) / 100) + '</dd></div>';
    }

    function pintar(root, estado, m) {
        const q = (n) => root.querySelector('[data-el="' + n + '"]');
        const r = estado.respostas;
        const soma = (campo) => (m.linhas || []).reduce((a, l) => a + (l[campo] || 0), 0);
        const principalOriginal = soma('valor_original_cents');
        const correcao = soma('correcao_cents');
        const juros = m.juros_total_cents || 0;
        // Valor original sempre; as demais linhas só quando têm valor (sem 523 → sem linha de multa).
        const linhas = [[estado.fluxo === 'sentenca' ? 'Valor da condenação' : 'Valor original', principalOriginal]].concat([
            ['Correção' + ((m.linhas && m.linhas[0] && m.linhas[0].indice_label) ? ' (' + m.linhas[0].indice_label + ')' : ''), correcao],
            ['Juros', juros],
            ['Multa do art. 523 (10%)', m.multa_cents],
            ['Honorários do art. 523 (10%)', m.cumprimento_cents],
            ['Honorários de sucumbência', m.sucumbenciais_cents],
        ].filter(([, v]) => (v || 0) !== 0));

        q('total').textContent = BRL.format((m.total_devido_cents || 0) / 100);
        q('decomposicao').innerHTML = linhas.map(([rot, v]) => linha(rot, v)).join('') + linha('Total', m.total_devido_cents, true);
        const avisos = (m.avisos || []).concat(m.erro ? [m.erro] : []);
        q('ressalvas').classList.toggle('hidden', avisos.length === 0);
        q('ressalvas').innerHTML = avisos.map((a) => '<p class="text-sm rounded px-3 py-1.5" style="background-color: var(--ui-tint-amber-bg, #fffbeb); color: var(--ui-tint-amber-text, #92400e);">' + esc(a) + '</p>').join('');
        q('regime').textContent = (m.regime_label || '') + (m.base_legal ? ' — ' + m.base_legal : '');
        q('memoria').innerHTML = (m.linhas || []).map((l) => '<p>' + esc(l.descricao) + ': ' + BRL.format(l.valor_original_cents / 100) + ' em ' + dataBr(l.data)
            + ' → corrigido ' + BRL.format(l.valor_corrigido_cents / 100) + (l.juros_cents ? ', juros de ' + BRL.format(l.juros_cents / 100) + ' desde ' + dataBr(l.juros_desde) : '') + '.</p>').join('');
    }

    // Erro na prévia não pode deixar o número da conta ANTERIOR na tela, ao lado do campo já trocado.
    function limparResultado(root) {
        root.querySelector('[data-el="total"]').textContent = '—';
        root.querySelector('[data-el="decomposicao"]').innerHTML = '';
        root.querySelector('[data-el="ressalvas"]').classList.add('hidden');
    }

    async function recalcularResultado(root, estado) {
        const minha = ++seqPrevia;
        let valida = false;
        recalculando = true;
        root.querySelector('[data-el="calculando"]').classList.remove('hidden');
        botoesExport(root, false);
        try {
            const resp = await postar(root.dataset.urlPrevia, corpo(estado));
            const data = await resp.json().catch(() => ({}));
            if (minha !== seqPrevia) return; // só a última resposta pinta
            if (resp.status === 422) { limparResultado(root); window._assistenteMostrarErro(Object.values(data.errors || {})[0] || 'Confira as respostas.'); return; }
            if (!resp.ok) { limparResultado(root); window._assistenteMostrarErro(data.erro || 'Serviço de índices indisponível. Tente novamente.'); return; }
            pintar(root, estado, data.memoria);
            valida = true;
        } catch (e) {
            if (minha === seqPrevia) { limparResultado(root); window._assistenteMostrarErro('Falha de rede ao calcular.'); }
        } finally {
            if (minha === seqPrevia) {
                recalculando = false;
                root.querySelector('[data-el="calculando"]').classList.add('hidden');
                // PDF, Excel e Salvar só com uma prévia válida na tela.
                botoesExport(root, valida);
            }
        }
    }

    function botoesExport(root, on) {
        root.querySelectorAll('[data-acao="pdf"],[data-acao="excel"],[data-acao="salvar"]').forEach((b) => { b.disabled = !on; });
    }

    async function exportar(root, estado, formato) {
        if (recalculando) return; // export travado durante recálculo (README da área)
        const url = formato === 'pdf' ? root.dataset.urlPdf : root.dataset.urlExcel;
        try {
            const resp = await postar(url, corpo(estado));
            if (!resp.ok) { window._assistenteMostrarErro('Não foi possível gerar o arquivo. Tente novamente.'); return; }
            const blob = await resp.blob();
            const href = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = href;
            a.download = (estado.fluxo === 'sentenca' ? 'cumprimento-de-sentenca.' : 'atualizacao.') + (formato === 'pdf' ? 'pdf' : 'xlsx');
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
            URL.revokeObjectURL(href);
        } catch (e) { window._assistenteMostrarErro('Falha de rede ao exportar.'); }
    }

    async function salvar(root, estado) {
        const id = root.dataset.salvo;
        const c = corpo(estado);
        if (!c.titulo) c.titulo = tituloSugerido(estado);
        if (id) c._method = 'PUT';
        try {
            const resp = await postar(id ? '/app/atualizacao-judicial/' + id : '/app/atualizacao-judicial', c);
            const data = await resp.json().catch(() => ({}));
            if (resp.status === 422) { window._assistenteMostrarErro(Object.values(data.errors || {})[0] || 'Confira as respostas.'); return; }
            if (!resp.ok) { window._assistenteMostrarErro('Não foi possível salvar. Tente novamente.'); return; }
            window._assistenteApagarRascunho();
            if (data.redirect) { if (window.spaNavigate) window.spaNavigate(data.redirect); else window.location.href = data.redirect; }
        } catch (e) { window._assistenteMostrarErro('Falha de rede ao salvar.'); }
    }

    window._assistenteResultado = function (estado) {
        const root = document.getElementById('calc-assistente');
        if (!estado.meta.titulo) estado.meta.titulo = tituloSugerido(estado);
        root.querySelectorAll('[data-m]').forEach((c) => { c.value = estado.meta[c.dataset.m] == null ? '' : estado.meta[c.dataset.m]; });
        if (!root.dataset.resultadoInit) {
            root.dataset.resultadoInit = '1';
            // Título, partes, número e cliente: metadados do documento, fora das respostas (não mudam a conta).
            root.addEventListener('input', (ev) => {
                const c = ev.target.closest('[data-m]');
                if (!c) return;
                estado.meta[c.dataset.m] = c.dataset.m === 'cliente_id' ? (c.value ? +c.value : null) : c.value;
            });
            root.addEventListener('change', (ev) => {
                const c = ev.target.closest('select[data-m]');
                if (c) estado.meta.cliente_id = c.value ? +c.value : null;
            });
            root.addEventListener('change', (ev) => { if (ev.target.matches('[data-etapa="resultado"] [data-r="data_calculo"]')) recalcularResultado(root, estado); });
            root.addEventListener('click', (ev) => {
                const a = ev.target.closest('[data-acao]');
                if (!a) return;
                if (a.dataset.acao === 'pdf') exportar(root, estado, 'pdf');
                if (a.dataset.acao === 'excel') exportar(root, estado, 'excel');
                if (a.dataset.acao === 'salvar') salvar(root, estado);
                if (a.dataset.acao === 'avancado') {
                    ev.preventDefault();
                    const id = root.dataset.salvo;
                    if (!id) { window._assistenteMostrarErro('Salve o cálculo antes de editar em detalhe.'); return; }
                    if (!confirm('Ao editar em detalhe, este cálculo passa a abrir sempre no modo avançado. Continuar?')) return;
                    const url = '/app/atualizacao-judicial/' + id + '?avancado=1';
                    if (window.spaNavigate) window.spaNavigate(url); else window.location.href = url;
                }
            });
        }
        recalcularResultado(root, estado);
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initCalculoAssistente);
    else window.initCalculoAssistente();
})();

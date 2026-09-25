// Assistente em etapas das calculadoras. Só COLETA respostas e desenha; a conta é do PHP
// (AssistenteSentenca + motor). Spec: docs/produtos/calculos/assistente.md.
(function () {
    'use strict';

    const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const NUM2 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ETAPAS = {
        sentenca: ['partes', 'condenacao', 'correcao', 'honorarios', 'resultado'],
        atualizacao: ['valor', 'indices', 'resultado'],
    };
    const NOMES = {
        partes: 'Partes', condenacao: 'Condenação', correcao: 'Índice e juros', honorarios: 'Honorários',
        valor: 'Valor', indices: 'Índice e juros',
    };
    const VALIDADE_RASCUNHO_MS = 7 * 24 * 3600 * 1000;

    function centsDoTexto(v) { const d = String(v || '').replace(/\D/g, ''); return d ? parseInt(d, 10) : 0; }
    function num(v) { const n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return Number.isFinite(n) ? n : 0; }
    function mesBr(ym) { if (!ym) return ''; const [a, m] = String(ym).split('-'); return m + '/' + a; }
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
                ? { virada_legal: true, intimado_523: false, data_calculo: dados.hoje, sucumbencia: null }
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
        if (dados.sugestoes && !dados.salvo) aplicarProcesso(dados.sugestoes);

        function guardar() {
            if (!tocado) return;
            try { localStorage.setItem(CHAVE, JSON.stringify({ em: Date.now(), dados: { fluxo, etapa: estado.etapa, respostas: estado.respostas, meta: estado.meta } })); } catch (e) { /* idem */ }
        }
        window._assistenteApagarRascunho = function () { try { localStorage.removeItem(CHAVE); } catch (e) { /* idem */ } };

        function aplicarProcesso(p) {
            estado.respostas.processo_id = p.id;
            estado.meta.numero_processo = p.numero || '';
            estado.meta.parte_autora = p.autora || '';
            estado.meta.parte_re = p.re || '';
            if (p.cliente_id) estado.meta.cliente_id = p.cliente_id;
            estado.sugestao = p;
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
                else if (c.type === 'checkbox') c.checked = v === true || (v == null && c.defaultChecked);
                else if (c.dataset.moeda !== undefined) c.value = v ? NUM2.format(v / 100) : '';
                else c.value = v == null ? '' : v;
            });
            s.querySelectorAll('[data-m]').forEach((c) => { c.value = estado.meta[c.dataset.m] == null ? '' : estado.meta[c.dataset.m]; });
            atualizarDependentes();
        }

        function ler(c) {
            const k = c.dataset.r;
            if (c.type === 'radio') {
                if (!c.checked) return;
                estado.respostas[k] = k === 'sentenca_fixou' ? c.value === '1' : c.value;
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
                sug.textContent = 'Valor da causa: ' + BRL.format((estado.sugestao.valor_cents || 0) / 100)
                    + (estado.sugestao.distribuicao ? ' (distribuído em ' + dataBr(estado.sugestao.distribuicao) + ')' : '')
                    + '. Serve só de referência: o valor da causa não se confunde com o da condenação.';
            }
        }

        // ── Validação por etapa: "Continuar" só habilita com a etapa completa ────
        function etapaValida(id) {
            const r = estado.respostas;
            switch (id) {
                case 'partes': return !!r.reu;
                case 'condenacao': return !!r.caso && !!r.valor_cents && !!r.data_base && !!r.juros_desde && !!r.data_juros;
                case 'correcao': return r.sentenca_fixou === false || (r.sentenca_fixou === true && !!r.indice && r.juros_taxa_mensal !== null && r.juros_taxa_mensal !== undefined);
                case 'honorarios':
                    return (r.sucumbencia === 'nao' || (r.sucumbencia === 'percentual' && r.sucumbencia_pct > 0) || (r.sucumbencia === 'fixo' && r.sucumbencia_fixo_cents > 0))
                        && (r.intimado_523 !== true || !!r.data_intimacao);
                case 'valor': return !!r.valor_cents && !!r.data_base && !!r.data_calculo && r.data_calculo > r.data_base;
                case 'indices': return !!r.indice && (r.juros === 'nao' || (r.juros === 'mensal' && r.juros_taxa_mensal > 0 && !!r.data_juros));
                default: return true;
            }
        }
        function mensagemDaEtapa(id) {
            const r = estado.respostas;
            if (id === 'valor' && r.data_calculo && r.data_base && r.data_calculo <= r.data_base) {
                return 'A data final precisa ser posterior à data-base.';
            }
            return '';
        }

        // ── Passos: nome + resumo curto da resposta; os já respondidos são clicáveis ──
        function resumo(id) {
            const r = estado.respostas;
            const m = estado.meta;
            switch (id) {
                case 'partes': return r.reu ? ((r.reu === 'fazenda' ? 'Fazenda Pública' : 'Particular') + (m.parte_re ? ' · ' + m.parte_re : '')) : '';
                case 'condenacao': return r.valor_cents ? BRL.format(r.valor_cents / 100) : '';
                case 'correcao': return r.sentenca_fixou === true ? (r.indice || '').toUpperCase() + ' + ' + NUM2.format(r.juros_taxa_mensal || 0) + '% a.m.' : (r.sentenca_fixou === false ? 'Padrão legal' : '');
                case 'honorarios': {
                    if (!r.sucumbencia) return '';
                    const suc = r.sucumbencia === 'nao' ? 'Sem sucumbenciais' : (r.sucumbencia === 'percentual' ? r.sucumbencia_pct + '%' : BRL.format((r.sucumbencia_fixo_cents || 0) / 100));
                    return suc + (r.intimado_523 ? ' · art. 523' : '');
                }
                case 'valor': return r.valor_cents ? BRL.format(r.valor_cents / 100) + ' até ' + dataBr(r.data_calculo) : '';
                case 'indices': return r.juros ? (r.indice || '').toUpperCase() + (r.juros === 'mensal' ? ' + ' + NUM2.format(r.juros_taxa_mensal || 0) + '% a.m.' : ', sem juros') : '';
                default: return '';
            }
        }
        function passos() {
            const etapas = ordem.filter((e) => e !== 'resultado');
            const idx = estado.etapa === 'resultado' ? etapas.length : etapas.indexOf(estado.etapa);
            const nav = el('passos');
            nav.style.gridTemplateColumns = 'repeat(' + etapas.length + ', minmax(0, 1fr))';
            nav.innerHTML = etapas.map((id, i) => {
                const classe = i < idx ? 'ca-passo--feito' : (i === idx ? 'ca-passo--atual' : '');
                const clicavel = i < idx;
                return '<button type="button" class="ca-passo ' + classe + '"' + (clicavel ? ' data-ir="' + id + '"' : ' tabindex="-1"')
                    + (i === idx ? ' aria-current="step"' : '') + '>'
                    + '<span class="ca-passo-barra"></span>'
                    + '<span class="ca-passo-nome">' + (i + 1) + '. ' + esc(NOMES[id]) + '</span>'
                    + '<span class="ca-passo-resumo">' + (i < idx ? esc(resumo(id)) : '') + '</span></button>';
            }).join('');
        }

        // ── Navegação ────────────────────────────────────────────────────────────
        function irPara(id) {
            estado.etapa = id;
            ordem.forEach((e) => { const s = secao(e); if (s) s.classList.toggle('hidden', e !== id); });
            const i = ordem.indexOf(id);
            // No resultado a barra fica só com o Voltar (volta à última etapa): o usuário sempre tem saída.
            root.querySelector('[data-acao="continuar"]').classList.toggle('hidden', id === 'resultado');
            root.querySelectorAll('[data-acao="voltar"]').forEach((b) => { b.style.visibility = i === 0 ? 'hidden' : 'visible'; });
            esconderErro();
            preencher(id);
            passos();
            atualizarContinuar();
            guardar();
            if (id === 'resultado' && typeof window._assistenteResultado === 'function') window._assistenteResultado(estado, dados);
            const foco = secao(id) && secao(id).querySelector('input:not([type=hidden]):not([type=radio]):not([type=checkbox]),select');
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

        // ── Eventos (delegados no root: sobrevivem ao re-render do resultado) ────
        // Título, partes, número e cliente: metadados do documento, fora das respostas (não mudam a conta).
        function lerMeta(c) {
            tocado = true;
            estado.meta[c.dataset.m] = c.dataset.m === 'cliente_id' ? (c.value ? +c.value : null) : c.value;
            guardar();
        }
        root.addEventListener('input', (ev) => {
            const meta = ev.target.closest('[data-m]');
            if (meta) { lerMeta(meta); return; }
            const c = ev.target.closest('[data-r]');
            if (!c) return;
            if (c.dataset.moeda !== undefined || c.type === 'radio' || c.type === 'checkbox') return; // tratados no change
            tocado = true;
            ler(c); atualizarDependentes(); atualizarContinuar(); guardar();
        });
        root.addEventListener('change', (ev) => {
            const meta = ev.target.closest('select[data-m]');
            if (meta) { lerMeta(meta); return; }
            const c = ev.target.closest('[data-r]');
            if (!c) return;
            tocado = true;
            ler(c);
            // Primeira escolha do "juros desde": sugere a data-base (o usuário ajusta).
            if (c.dataset.r === 'juros_desde' && !estado.respostas.data_juros) { estado.respostas.data_juros = estado.respostas.data_base || null; preencher('condenacao'); }
            // Fluxo simples: juros correm, por padrão, desde a data do valor (spec §2).
            if (c.dataset.r === 'juros' && c.value === 'mensal' && !estado.respostas.data_juros) { estado.respostas.data_juros = estado.respostas.data_base || null; preencher('indices'); }
            atualizarDependentes(); atualizarContinuar(); guardar();
        });
        root.addEventListener('click', (ev) => {
            const ir = ev.target.closest('[data-ir]');
            if (ir) { irPara(ir.dataset.ir); return; }
            const acao = ev.target.closest('[data-acao]');
            if (!acao) return;
            const i = ordem.indexOf(estado.etapa);
            if (acao.dataset.acao === 'continuar' && etapaValida(estado.etapa)) irPara(ordem[i + 1]);
            if (acao.dataset.acao === 'voltar' && i > 0) irPara(ordem[i - 1]);
        });
        root.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' && ev.target.matches('input') && etapaValida(estado.etapa) && estado.etapa !== 'resultado') {
                ev.preventDefault(); irPara(ordem[ordem.indexOf(estado.etapa) + 1]);
            }
        });

        window._assistenteEstado = estado;
        irPara(estado.etapa);
    };

    // ── Resultado (Task 9) ───────────────────────────────────────────────────────
    let seqPrevia = 0;
    let recalculando = false;
    let dadosResultado = {};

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

    function brl(cents) { return BRL.format((cents || 0) / 100); }
    function pct(v) { return NUM2.format(v || 0).replace(/,00$/, '') + '%'; }

    // Rótulo do índice como aparece no select (a lista é a do catálogo, não repetir aqui).
    function rotuloIndice(root, slug) {
        const o = root.querySelector('select[data-r="indice"] option[value="' + slug + '"]');
        return o ? o.textContent.trim() : String(slug || '').toUpperCase();
    }

    const CASOS = { dano_moral: 'Dano moral', dano_material: 'Dano material', outro: 'Contratual ou outra' };
    const JUROS_DESDE = { citacao: 'citação, art. 405 CC', evento: 'evento danoso, Súm. 54 STJ', outra: 'termo fixado no título' };
    const SUMULA_CORRECAO = { dano_moral: 'arbitramento, Súm. 362 STJ', dano_material: 'efetivo prejuízo, Súm. 43 STJ' };
    const VIRADA = { particular: 'Lei 14.905 a partir de 30/08/2024 (IPCA + Taxa Legal)', fazenda: 'EC 113 a partir de 09/12/2021 (SELIC)' };

    // Índice e juros em uma frase. No padrão legal o motor devolve regime "Personalizado" (as fases
    // são montadas pelo AssistenteSentenca), então a frase vem do preset — nunca do regime_label.
    function fraseIndices(root, estado, dados, m) {
        const r = estado.respostas;
        if (estado.fluxo === 'sentenca') {
            const reu = r.reu || 'particular';
            if (r.sentenca_fixou !== true) return ((dados.descricoes || {})[reu] || 'Padrão legal');
            return rotuloIndice(root, r.indice) + ' + juros de ' + pct(r.juros_taxa_mensal) + ' ao mês, conforme o título'
                + (r.virada_legal !== false ? '; ' + VIRADA[reu] : ', até o fim') + '.';
        }
        return rotuloIndice(root, r.indice) + (r.juros === 'mensal' ? ' + juros de ' + pct(r.juros_taxa_mensal) + ' ao mês desde ' + dataBr(r.data_juros) : ', sem juros') + '.';
    }

    function premissas(root, estado, dados, m) {
        const r = estado.respostas;
        const itens = estado.fluxo === 'sentenca' ? [
            ['Executado', (estado.meta.parte_re ? estado.meta.parte_re + ' (' : '') + (r.reu === 'fazenda' ? 'Fazenda Pública' : 'particular') + (estado.meta.parte_re ? ')' : ''), 'partes'],
            ['Condenação', (CASOS[r.caso] || '') + ', ' + brl(r.valor_cents), 'condenacao'],
            ['Correção desde', dataBr(r.data_base) + (SUMULA_CORRECAO[r.caso] ? ' (' + SUMULA_CORRECAO[r.caso] + ')' : ''), 'condenacao'],
            ['Juros de mora desde', dataBr(r.data_juros) + (JUROS_DESDE[r.juros_desde] ? ' (' + JUROS_DESDE[r.juros_desde] + ')' : ''), 'condenacao'],
            ['Correção e juros', fraseIndices(root, estado, dados, m), 'correcao'],
            ['Honorários sucumbenciais', r.sucumbencia === 'percentual' ? pct(r.sucumbencia_pct) + ' sobre o débito atualizado' : (r.sucumbencia === 'fixo' ? brl(r.sucumbencia_fixo_cents) + ' (valor fixo)' : 'Não fixados'), 'honorarios'],
            ['Art. 523, §1º, CPC', r.intimado_523 ? 'Intimação em ' + dataBr(r.data_intimacao) + ', sem pagamento no prazo: multa de 10% e honorários de 10%' : 'Não incide', 'honorarios'],
        ] : [
            ['Valor original', brl(r.valor_cents) + ' em ' + dataBr(r.data_base), 'valor'],
            ['Correção e juros', fraseIndices(root, estado, dados, m), 'indices'],
        ];
        return itens.map(([rot, txt, etapa]) => '<dt>' + esc(rot) + '</dt><dd>' + esc(txt) + '</dd>'
            + '<button type="button" data-ir="' + etapa + '" aria-label="Alterar ' + esc(rot.toLowerCase()) + '">Alterar</button>').join('');
    }

    function linha(rotulo, cents, opts) {
        const o = opts || {};
        return '<div class="ca-linha' + (o.classe ? ' ' + o.classe : '') + '"><dt>'
            + (o.seg ? '<span class="ca-ponto ca-seg-' + o.seg + '"></span>' : '')
            + '<span>' + esc(rotulo) + (o.nota ? '<span class="ca-linha-nota">' + esc(o.nota) + '</span>' : '') + '</span></dt>'
            + '<dd>' + brl(cents) + '</dd></div>';
    }

    function pintar(root, estado, dados, m) {
        const q = (n) => root.querySelector('[data-el="' + n + '"]');
        const r = estado.respostas;
        const sentenca = estado.fluxo === 'sentenca';
        const soma = (campo) => (m.linhas || []).reduce((a, l) => a + (l[campo] || 0), 0);
        const original = soma('valor_original_cents');
        const correcao = soma('correcao_cents');
        const juros = m.juros_total_cents || 0;
        const debito = original + correcao + juros;
        const total = m.total_devido_cents || 0;
        // Acréscimos só quando têm valor (sem 523 → sem linha de multa).
        const acrescimos = [
            ['Multa de 10%', m.multa_cents, 'Art. 523, §1º, CPC'],
            ['Honorários advocatícios de 10%', m.cumprimento_cents, 'Fase de cumprimento, art. 523, §1º, CPC'],
            ['Honorários sucumbenciais', m.sucumbenciais_cents, r.sucumbencia === 'percentual' ? pct(r.sucumbencia_pct) + ' sobre o débito atualizado, conforme o título' : (r.sucumbencia === 'fixo' ? 'Valor fixado no título' : '')],
        ].filter(([, v]) => (v || 0) !== 0);
        const somaAcresc = acrescimos.reduce((a, [, v]) => a + (v || 0), 0);

        q('total').textContent = brl(total);
        const def = q('defasado');
        def.classList.toggle('hidden', !m.defasado);
        def.textContent = m.defasado && m.corrigido_ate ? 'Índices oficiais publicados até ' + m.corrigido_ate + '. Os meses posteriores entram assim que divulgados.' : '';

        // Barra de composição: só com total positivo (crédito maior que débito deixaria fatias negativas).
        const fatias = [[original, 1], [correcao, 2], [juros, 3], [somaAcresc, 4]].filter(([v]) => v > 0);
        q('barra').innerHTML = total > 0 && fatias.every(([v]) => v >= 0)
            ? fatias.map(([v, s]) => '<span class="ca-seg-' + s + '" style="flex:' + v + ' 1 0"></span>').join('') : '';

        const fator = original > 0 ? (original + correcao) / original : 0;
        let html = linha(sentenca ? 'Principal' : 'Valor original', original, { seg: 1, nota: (sentenca ? 'Condenação; correção desde ' : 'Data-base ') + dataBr(r.data_base) })
            + (correcao ? linha('Correção monetária', correcao, { seg: 2, nota: fator ? 'Fator acumulado ' + fator.toLocaleString('pt-BR', { minimumFractionDigits: 6, maximumFractionDigits: 6 }) : '' }) : '')
            + (juros ? linha('Juros de mora', juros, { seg: 3, nota: r.data_juros ? 'Desde ' + dataBr(r.data_juros) : '' }) : '');
        if (acrescimos.length) {
            html += linha(sentenca ? 'Débito atualizado (principal corrigido + juros)' : 'Subtotal', debito, { classe: 'ca-linha--sub' })
                + acrescimos.map(([rot, v, nota]) => linha(rot, v, { seg: 4, nota })).join('');
        }
        html += linha(sentenca ? 'Total do débito' : 'Total atualizado', total, { classe: 'ca-linha--total' });
        q('decomposicao').innerHTML = html;

        const avisos = (m.avisos || []).concat(m.erro ? [m.erro] : []);
        q('ressalvas').classList.toggle('hidden', avisos.length === 0);
        q('ressalvas').innerHTML = avisos.map((a) => '<p class="text-sm rounded px-3 py-1.5" style="background-color: var(--ui-tint-amber-bg, #fffbeb); color: var(--ui-tint-amber-text, #92400e);">' + esc(a) + '</p>').join('');

        q('premissas').innerHTML = premissas(root, estado, dados, m);
        q('regime').textContent = fraseIndices(root, estado, dados, m);
        q('memoria').innerHTML = (m.linhas || []).map((l) => '<div><p class="font-medium text-gray-900">' + esc(l.descricao) + '</p>'
            + '<p>' + brl(l.valor_original_cents) + ' em ' + dataBr(l.data) + ', corrigido para ' + brl(l.valor_corrigido_cents)
            + (l.juros_cents ? ', acrescido de juros de mora de ' + brl(l.juros_cents) + ' desde ' + dataBr(l.juros_desde) : '') + '.</p>'
            + ((l.trechos || []).length ? '<table class="ca-trechos"><thead><tr><th>Índice</th><th>De</th><th>Até</th><th class="num">Fator acumulado</th></tr></thead><tbody>'
                + l.trechos.map((t) => '<tr><td>' + esc(rotuloIndice(root, t.indice)) + '</td><td>' + esc(mesBr(t.mes_de)) + '</td><td>' + esc(mesBr(t.mes_ate)) + '</td><td class="num">'
                    + Number(t.fator || 0).toLocaleString('pt-BR', { minimumFractionDigits: 6, maximumFractionDigits: 6 }) + '</td></tr>').join('')
                + '</tbody></table>' : '')
            + '</div>').join('');

        // Número do processo abaixo do título (as partes já estão no título sugerido e no "Réu").
        const ident = estado.meta.numero_processo ? 'Processo ' + estado.meta.numero_processo : '';
        q('identificacao').textContent = ident;
        q('identificacao').classList.toggle('hidden', !ident);
    }

    // Erro na prévia não pode deixar o número da conta ANTERIOR na tela, ao lado do campo já trocado.
    function limparResultado(root) {
        root.querySelector('[data-el="total"]').textContent = '—';
        root.querySelector('[data-el="decomposicao"]').innerHTML = '';
        root.querySelector('[data-el="barra"]').innerHTML = '';
        root.querySelector('[data-el="defasado"]').classList.add('hidden');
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
            pintar(root, estado, dadosResultado, data.memoria);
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

    window._assistenteResultado = function (estado, dados) {
        dadosResultado = dados || {};
        const root = document.getElementById('calc-assistente');
        if (!estado.meta.titulo) estado.meta.titulo = tituloSugerido(estado);
        root.querySelectorAll('[data-m]').forEach((c) => { c.value = estado.meta[c.dataset.m] == null ? '' : estado.meta[c.dataset.m]; });
        if (!root.dataset.resultadoInit) {
            root.dataset.resultadoInit = '1';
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
                    if (!id) { window._assistenteMostrarErro('Salve o cálculo antes de abrir no modo avançado.'); return; }
                    if (!confirm('No modo avançado, este cálculo passa a abrir sempre no editor completo. Continuar?')) return;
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

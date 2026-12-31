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
        partes: 'Partes', condenacao: 'Valores', correcao: 'Índice e juros', honorarios: 'Honorários',
        valor: 'Valor e período', indices: 'Índice e juros',
    };

    // Digitação em reais: 10000 = R$ 10.000,00; aceita vírgula ou ponto decimal.
    function centsDoTexto(v) {
        let texto = String(v || '').trim().replace(/^R\$\s*/, '');
        // Um ponto com até dois centavos é decimal; 10.000 continua sendo milhar.
        if (/^\d+\.\d{0,2}$/.test(texto)) texto = texto.replace('.', ',');
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,2})?$/.test(texto)) return 0;
        const [reais, centavos = ''] = texto.replace(/\./g, '').split(',');
        const valor = Number(reais) * 100 + Number(centavos.padEnd(2, '0'));
        return Number.isSafeInteger(valor) ? valor : 0;
    }
    function formatarCampoMoeda(campo, centavos) {
        // Não apaga a entrada inválida: o usuário precisa vê-la para corrigir.
        if (centavos > 0) campo.value = NUM2.format(centavos / 100);
    }
    function num(v) { const n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return Number.isFinite(n) ? n : 0; }
    function mesBr(ym) { if (!ym) return ''; const [a, m] = String(ym).split('-'); return m + '/' + a; }
    function dataBr(iso) { if (!iso) return ''; const [a, m, d] = iso.split('-'); return d + '/' + m + '/' + a; }
    // Apenas datas sugeridas de preenchimento; valores e juros continuam no PHP.
    function vencimentoMensal(primeiro, deslocamento) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(primeiro || '')) return '';
        const [ano, mes, dia] = primeiro.split('-').map(Number);
        const ultimo = new Date(Date.UTC(ano, mes + deslocamento, 0));
        ultimo.setUTCDate(Math.min(dia, ultimo.getUTCDate()));
        return ultimo.toISOString().slice(0, 10);
    }

    function csrf() { const m = document.querySelector('meta[name="csrf-token"]'); return m ? m.getAttribute('content') : ''; }
    function lerJson(id) { const el = document.getElementById(id); try { return JSON.parse(el.textContent || 'null') || {}; } catch (e) { return {}; } }
    function esc(s) { const d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function novaVerba(tipo = 'principal') { return { descricao: '', natureza: tipo === 'custas' ? 'custas' : 'principal', situacao: tipo === 'pagamento' ? 'pago' : 'devido', valor_cents: 0, data_correcao: '', data_juros: null }; }

    // Formato antigo (uma condenação com caso/valor/data_base + lista de custas à parte) vira a lista
    // genérica de verbas — o servidor dá o mesmo número para os dois.
    const CASOS_ANTIGOS = { dano_moral: 'dano moral', dano_material: 'dano material', outro: 'valor da condenação' };
    const TIPOS_CUSTAS_ANTIGOS = { iniciais: 'Custas iniciais', preparo: 'Preparo de recurso', pericia: 'Honorários periciais', diligencia: 'Diligência de oficial de justiça', outra: 'Outra despesa' };
    function migrarFormatoAntigo(estado) {
        const r = estado.respostas;
        if (estado.fluxo !== 'sentenca' || !r.valor_cents || !r.data_base) return;
        const caso = r.caso === 'outro' && (r.caso_outro || '').trim() ? r.caso_outro.trim() : (CASOS_ANTIGOS[r.caso] || 'valor da condenação');
        const detalhe = r.juros_desde === 'outra' && (r.juros_outra || '').trim() ? ' · Juros desde: ' + r.juros_outra.trim() : '';
        const lista = [{ descricao: 'Condenação: ' + caso + detalhe, natureza: 'principal', situacao: 'devido', valor_cents: r.valor_cents, data_correcao: r.data_base, data_juros: r.data_juros || r.data_base }];
        if (r.tem_custas === true && Array.isArray(r.custas)) {
            r.custas.forEach((c) => {
                const desc = (c.descricao || '').trim() && (!c.tipo || c.tipo === 'outra') ? c.descricao.trim() : (TIPOS_CUSTAS_ANTIGOS[c.tipo] || 'Custas e despesas processuais');
                const juros = r.custas_juros === 'pagamento' ? c.data : (r.custas_juros === 'data' && r.custas_juros_data ? (r.custas_juros_data > c.data ? r.custas_juros_data : c.data) : null);
                lista.push({ descricao: desc, natureza: 'custas', situacao: 'devido', valor_cents: c.valor_cents, data_correcao: c.data, data_juros: juros });
            });
        }
        r.verbas = lista;
        ['valor_cents', 'caso', 'caso_outro', 'data_base', 'juros_desde', 'juros_outra', 'data_juros', 'tem_custas', 'custas', 'custas_juros', 'custas_juros_data'].forEach((k) => delete r[k]);
    }

    window.initCalculoAssistente = function initCalculoAssistente() {
        const root = document.getElementById('calc-assistente');
        if (!root) return;
        if (!window.criarAutosaveCalculo) {
            window.addEventListener('calculo:autosave-pronto', window.initCalculoAssistente, { once: true });
            return;
        }
        if (root.dataset.assistenteInit === '1') return;
        root.dataset.assistenteInit = '1';

        const dados = lerJson('assistente-dados');
        const fluxo = root.dataset.fluxo;
        const ordem = ETAPAS[fluxo];
        const el = (n) => root.querySelector('[data-el="' + n + '"]');

        const estado = {
            versao: 1, fluxo: fluxo, etapa: ordem[0],
            respostas: fluxo === 'sentenca'
                ? { virada_legal: true, intimado_523: false, data_calculo: dados.hoje, sucumbencia: null, verbas: [novaVerba()], custas_base_523: true }
                : { data_calculo: dados.hoje, indice: 'ipca', juros: null, pagamento: 'unico' },
            meta: { titulo: '', cliente_id: null, parte_autora: '', parte_re: '', numero_processo: '' },
        };

        // Cálculo salvo: respostas vêm do banco e abre direto no resultado.
        if (dados.salvo && dados.salvo.respostas_assistente) {
            Object.assign(estado.respostas, dados.salvo.respostas_assistente.respostas || {});
            migrarFormatoAntigo(estado);
            estado.meta = { titulo: dados.salvo.titulo || '', cliente_id: dados.salvo.cliente_id, parte_autora: dados.salvo.parte_autora || '', parte_re: dados.salvo.parte_re || '', numero_processo: dados.salvo.numero_processo || '' };
            estado.etapa = 'resultado';
        }
        const rascunho = dados.salvo?.rascunho;
        const autosave = window.criarAutosaveCalculo(root, {
            tipo: 'atualizacao',
            snapshot: () => ({ editor: fluxo, etapa: estado.etapa, dados: corpo(estado) }),
            titulo: () => tituloSugerido(estado),
        });
        root._autosave = autosave;
        const recuperar = autosave.recuperado || rascunho;
        if (recuperar) {
            Object.assign(estado.respostas, recuperar.dados.respostas_assistente?.respostas || {});
            migrarFormatoAntigo(estado);
            for (const chave of Object.keys(estado.meta)) estado.meta[chave] = recuperar.dados[chave] ?? '';
            if (ordem.includes(recuperar.etapa)) estado.etapa = recuperar.etapa;
        }
        let tocado = !!recuperar;
        let timerResultado;
        function guardar(navegacao = false) {
            if (navegacao) { autosave.stage(); return; }
            if (!tocado) return;
            seqPrevia++;
            botoesExport(root, false);
            autosave.changed();
            clearTimeout(timerResultado);
            if (estado.etapa === 'resultado') {
                limparResultado(root);
                timerResultado = setTimeout(() => recalcularResultado(root, estado), 400);
            }
        }
        if (dados.sugestoes && !dados.salvo && !recuperar) aplicarProcesso(dados.sugestoes);

        function aplicarProcesso(p) {
            estado.respostas.processo_id = p.id;
            estado.meta.numero_processo = p.numero || '';
            estado.meta.parte_autora = p.autora || '';
            estado.meta.parte_re = p.re || '';
            if (p.cliente_id) estado.meta.cliente_id = p.cliente_id;
            estado.sugestao = p;
            if (fluxo === 'atualizacao') {
                estado.respostas.valor_cents = p.valor_cents > 0 ? p.valor_cents : null;
                estado.respostas.data_base = p.distribuicao || '';
                estado.respostas.juros = 'nao';
            }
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
            if (id === 'condenacao') desenharVerbas();
            if (id === 'valor') desenharVencimentos(true);
            atualizarDependentes();
        }

        // ── Verbas: lista livre de tamanho variável. Desenhada só ao entrar na etapa e ao incluir/remover
        // item — redesenhar a cada tecla tiraria o foco do campo.
        function verbas() { if (!Array.isArray(estado.respostas.verbas)) estado.respostas.verbas = []; return estado.respostas.verbas; }
        const temCustas = () => verbas().some((v) => v.natureza === 'custas' && v.situacao !== 'pago');
        function desenharVerbas() {
            const lista = el('lista-verbas');
            if (!lista) return;
            const itens = verbas();
            const campo = 'auth-control w-full px-3 border border-gray-300 rounded text-sm';
            const grupos = [
                { tipo: 'principal', titulo: '', item: 'Valor a receber', adicionar: 'Adicionar outro valor', exemplo: 'Descreva o que está sendo cobrado' },
                { tipo: 'custas', titulo: 'Custas processuais', item: 'Despesa', adicionar: 'Adicionar custas ou despesas', exemplo: 'Descreva a despesa do processo', ajuda: 'Despesas pagas pelo credor que o executado deve devolver. Somam ao débito.' },
                { tipo: 'pagamento', titulo: 'Pagamentos a descontar', item: 'Pagamento recebido', adicionar: 'Adicionar pagamento recebido', exemplo: 'Descreva o pagamento do executado', ajuda: 'Valores já pagos pelo executado. São descontados do débito.' },
            ];
            lista.innerHTML = grupos.map((grupo) => {
                const linhas = itens.map((v, i) => ({ v, i })).filter(({ v }) =>
                    (v.situacao === 'pago' ? 'pagamento' : v.natureza) === grupo.tipo);
                const cabecalho = linhas.length && grupo.titulo
                    ? '<h3>' + grupo.titulo + '</h3><p class="ca-ajuda">' + grupo.ajuda + '</p>' : '';
                const campos = linhas.map(({ v, i }, n) => '<div class="ca-verba" data-i="' + i + '">'
                    + '<div class="ca-verba-cabeca"><strong>' + grupo.item + (linhas.length > 1 ? ' ' + (n + 1) : '') + '</strong>'
                    + (itens.length > 1 ? '<button type="button" data-verba-acao="remover" class="ca-link" aria-label="Remover ' + grupo.item.toLowerCase() + ' ' + (n + 1) + '">Remover</button>' : '') + '</div>'
                    + '<label class="block ca-verba-descricao"><span class="ca-rotulo">Descrição</span>'
                    + '<input type="text" data-verba="descricao" list="sugestoes-verbas" maxlength="150" placeholder="' + grupo.exemplo + '" value="' + esc(v.descricao || '') + '" class="' + campo + '"></label>'
                    + '<label class="block ca-verba-valor"><span class="ca-rotulo">Valor (R$)</span>'
                    + '<input type="text" inputmode="decimal" data-verba="valor_cents" placeholder="0,00" value="' + (v.valor_cents ? NUM2.format(v.valor_cents / 100) : '') + '" class="' + campo + ' text-right font-mono"></label>'
                    + '<label class="block"><span class="ca-rotulo">Corrigir a partir de</span>'
                    + '<input type="date" data-verba="data_correcao" value="' + esc(v.data_correcao || '') + '" class="' + campo + '"></label>'
                    + '<label class="block"><span class="ca-rotulo">Juros a partir de</span>'
                    + '<input type="date" data-verba="data_juros" aria-describedby="ca-juros-ajuda-' + i + '" value="' + esc(v.data_juros || '') + '" class="' + campo + '">'
                    + '<span class="ca-ajuda block" id="ca-juros-ajuda-' + i + '">Opcional. Em branco = sem juros.</span></label>'
                    + '</div>').join('');
                return '<div class="ca-valores-grupo" data-grupo="' + grupo.tipo + '">' + cabecalho + campos
                    + '<button type="button" data-verba-acao="adicionar" data-tipo="' + grupo.tipo + '" class="ca-link">+ ' + grupo.adicionar + '</button></div>';
            }).join('');
        }
        function lerVerba(campo, final) {
            const linhaEl = campo.closest('[data-i]');
            const item = verbas()[+linhaEl.dataset.i];
            if (!item) return;
            const k = campo.dataset.verba;
            tocado = true;
            if (k === 'valor_cents') {
                item.valor_cents = centsDoTexto(campo.value);
                if (final) formatarCampoMoeda(campo, item.valor_cents);
            } else item[k] = campo.value || (k === 'data_juros' ? null : '');
            atualizarDependentes(); atualizarContinuar(); guardar();
        }

        function ler(c) {
            const k = c.dataset.r;
            if (c.type === 'radio') {
                if (!c.checked) return;
                estado.respostas[k] = ['sentenca_fixou', 'virada_legal', 'custas_base_523'].includes(k) ? c.value === '1' : c.value;
            } else if (c.type === 'checkbox') estado.respostas[k] = c.checked;
            else if (c.dataset.moeda !== undefined) { estado.respostas[k] = centsDoTexto(c.value); formatarCampoMoeda(c, estado.respostas[k]); }
            else if (['juros_taxa_mensal', 'sucumbencia_pct'].includes(k)) estado.respostas[k] = c.value === '' ? null : num(c.value);
            else estado.respostas[k] = c.value || null;
        }

        function desenharVencimentos(forcar = false) {
            const r = estado.respostas;
            const lista = el('campos-vencimentos');
            const quantidade = Number(r.quantidade_parcelas);
            if (!lista || r.personalizar_vencimentos !== true || !Number.isInteger(quantidade) || quantidade < 2 || quantidade > 100) return;
            const datas = Array.isArray(r.vencimentos) ? r.vencimentos : [];
            const primeiro = r.primeiro_vencimento || datas[0] || r.data_base || dados.hoje;
            if (datas.length !== quantidade) {
                r.vencimentos = Array.from({ length: quantidade }, (_, i) => i < datas.length ? datas[i] : vencimentoMensal(primeiro, i));
                forcar = true;
            }
            if (!forcar && lista.children.length === quantidade) return;
            lista.innerHTML = r.vencimentos.map((data, i) => '<label class="block"><span class="ca-rotulo">Vencimento da parcela ' + (i + 1) + '</span><input type="date" data-vencimento="' + i + '" value="' + esc(data || '') + '" min="' + esc(r.data_base || '') + '" class="auth-control w-full px-3 border border-gray-300 rounded text-sm"></label>').join('');
        }
        function lerVencimento(campo) {
            tocado = true;
            estado.respostas.vencimentos[Number(campo.dataset.vencimento)] = campo.value;
            atualizarContinuar(); guardar();
        }
        function vencimentosValidos(r) {
            return Array.isArray(r.vencimentos) && r.vencimentos.length === Number(r.quantidade_parcelas)
                && r.vencimentos.every((data, i) => !!data && data >= r.data_base && (i === 0 || data > r.vencimentos[i - 1]));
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
            toggle('bloco-caso-outro', r.caso === 'outro');
            toggle('bloco-juros-outra', r.juros_desde === 'outra');
            toggle('bloco-fixou', r.sentenca_fixou === true);
            toggle('bloco-intimacao', r.intimado_523 === true);
            if (fluxo === 'sentenca') toggle('bloco-custas-523', temCustas());
            toggle('bloco-juros', r.juros === 'mensal');
            root.dataset.pagamento = r.pagamento || 'unico';
            toggle('bloco-parcelas', r.pagamento === 'parcelado');
            toggle('primeiro-vencimento-mensal', r.personalizar_vencimentos !== true);
            toggle('ajuda-vencimentos-mensais', r.personalizar_vencimentos !== true);
            toggle('vencimentos-personalizados', r.personalizar_vencimentos === true);
            desenharVencimentos();
            toggle('data-final-unica', r.pagamento !== 'parcelado');
            toggle('periodo-resultado', r.pagamento !== 'parcelado');
            const periodoAjuda = document.getElementById('ca-periodo-ajuda');
            if (periodoAjuda) periodoAjuda.classList.toggle('hidden', r.pagamento === 'parcelado');
            const avancado = root.querySelector('[data-acao="avancado"]');
            if (avancado) avancado.parentElement.classList.toggle('hidden', r.pagamento === 'parcelado');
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
                case 'condenacao': return verbas().length > 0
                    && verbas().every((v) => !!(v.descricao || '').trim() && v.valor_cents > 0 && !!v.data_correcao && (!r.data_calculo || v.data_correcao <= r.data_calculo))
                    && verbas().some((v) => v.natureza === 'principal' && v.situacao === 'devido');
                case 'correcao': return r.sentenca_fixou === false || (r.sentenca_fixou === true && !!r.indice && r.juros_taxa_mensal !== null && r.juros_taxa_mensal !== undefined);
                case 'honorarios':
                    return (r.sucumbencia === 'nao' || (r.sucumbencia === 'percentual' && r.sucumbencia_pct > 0) || (r.sucumbencia === 'fixo' && r.sucumbencia_fixo_cents > 0))
                        && (r.intimado_523 !== true || !!r.data_intimacao);
                case 'valor': return r.valor_cents > 0 && !!r.data_base && (r.pagamento === 'parcelado'
                    ? Number.isInteger(Number(r.quantidade_parcelas)) && Number(r.quantidade_parcelas) >= 2 && Number(r.quantidade_parcelas) <= 100 && Number(r.quantidade_parcelas) <= r.valor_cents && (r.personalizar_vencimentos === true ? vencimentosValidos(r) : !!r.primeiro_vencimento && r.primeiro_vencimento >= r.data_base)
                    : !!r.data_calculo && r.data_calculo > r.data_base);
                case 'indices': return !!r.indice && (r.juros === 'nao' || (r.juros === 'mensal' && r.juros_taxa_mensal > 0 && !!r.data_juros));
                default: return true;
            }
        }
        function mensagemDaEtapa(id) {
            const r = estado.respostas;
            if (id === 'valor' && r.pagamento === 'parcelado' && r.personalizar_vencimentos === true && !vencimentosValidos(r)) return 'Informe uma data por parcela, a partir da data-base e em ordem crescente.';
            if (id === 'valor' && r.pagamento === 'parcelado' && r.personalizar_vencimentos !== true && r.primeiro_vencimento && r.data_base && r.primeiro_vencimento < r.data_base) return 'O primeiro vencimento precisa ser na data do valor ou depois dela.';
            if (id === 'valor' && r.pagamento !== 'parcelado' && r.data_calculo && r.data_base && r.data_calculo <= r.data_base) {
                return 'A data final precisa ser posterior à data-base.';
            }
            if (id === 'condenacao' && verbas().some((v) => v.data_correcao && r.data_calculo && v.data_correcao > r.data_calculo)) {
                return 'A data de correção de cada verba precisa ser até a data do cálculo (' + dataBr(r.data_calculo) + ').';
            }
            if (id === 'condenacao' && verbas().length && verbas().every((v) => (v.descricao || '').trim() && v.valor_cents > 0 && v.data_correcao)
                && !verbas().some((v) => v.natureza === 'principal' && v.situacao === 'devido')) {
                return 'Inclua ao menos um valor a receber, além das custas e dos pagamentos.';
            }
            return '';
        }

        // ── Passos: nome + resumo curto da resposta; os já respondidos são clicáveis ──
        function resumo(id) {
            const r = estado.respostas;
            const m = estado.meta;
            switch (id) {
                case 'partes': return r.reu ? ((r.reu === 'fazenda' ? 'Fazenda Pública' : 'Particular') + (m.parte_re ? ' · ' + m.parte_re : '')) : '';
                case 'condenacao': {
                    const n = verbas().length;
                    const devido = verbas().filter((v) => v.situacao !== 'pago').reduce((a, v) => a + (v.valor_cents || 0), 0);
                    return n ? n + (n === 1 ? ' item · ' : ' itens · ') + BRL.format(devido / 100) : '';
                }
                case 'correcao': return r.sentenca_fixou === true ? (r.indice || '').toUpperCase() + ' + ' + NUM2.format(r.juros_taxa_mensal || 0) + '% a.m.' : (r.sentenca_fixou === false ? 'Padrão legal' : '');
                case 'honorarios': {
                    if (!r.sucumbencia) return '';
                    const suc = r.sucumbencia === 'nao' ? 'Sem sucumbenciais' : (r.sucumbencia === 'percentual' ? r.sucumbencia_pct + '%' : BRL.format((r.sucumbencia_fixo_cents || 0) / 100));
                    return suc + (r.intimado_523 ? ' · art. 523' : '');
                }
                case 'valor': return r.valor_cents ? BRL.format(r.valor_cents / 100) + (r.pagamento === 'parcelado' ? ' · ' + (r.quantidade_parcelas || '-') + ' parcelas' : ' até ' + dataBr(r.data_calculo)) : '';
                case 'indices': return r.juros ? (r.indice || '').toUpperCase() + (r.juros === 'mensal' ? ' + ' + NUM2.format(r.juros_taxa_mensal || 0) + '% a.m.' : ', sem juros') : '';
                default: return '';
            }
        }
        function passos() {
            const nomesCurtos = { partes: 'Partes', condenacao: 'Valores', correcao: 'Correção', honorarios: 'Honorários', valor: 'Valor e período', indices: 'Índice e juros' };
            const etapas = ordem.filter((e) => e !== 'resultado');
            const idx = estado.etapa === 'resultado' ? etapas.length : etapas.indexOf(estado.etapa);
            const nav = el('passos');
            nav.style.setProperty('--ca-etapas', etapas.length);
            el('etapa-atual').textContent = estado.etapa === 'resultado' ? 'Confira o resultado' : NOMES[estado.etapa];
            el('etapa-contagem').textContent = estado.etapa === 'resultado' ? 'Etapas concluídas' : 'Etapa ' + (idx + 1) + ' de ' + etapas.length;
            nav.innerHTML = etapas.map((id, i) => {
                const classe = i < idx ? 'ca-passo--feito' : (i === idx ? 'ca-passo--atual' : '');
                const clicavel = i < idx;
                return '<button type="button" class="ca-passo ' + classe + '"' + (clicavel ? ' data-ir="' + id + '"' : ' disabled')
                    + ' aria-label="' + (i + 1) + '. ' + esc(NOMES[id]) + '"'
                    + (i === idx ? ' aria-current="step"' : '') + '>'
                    + '<span class="ca-passo-barra"></span>'
                    + '<span class="ca-passo-nome"><span class="ca-passo-numero">' + (i + 1) + '.</span> '
                    + '<span class="ca-passo-longo">' + esc(NOMES[id]) + '</span>'
                    + '<span class="ca-passo-curto">' + esc(nomesCurtos[id]) + '</span></span>'
                    + '<span class="ca-passo-resumo">' + (i < idx ? esc(resumo(id)) : '') + '</span></button>';
            }).join('');
        }

        // ── Navegação ────────────────────────────────────────────────────────────
        function irPara(id) {
            estado.etapa = id;
            // Confirmar a prévia sugerida pelo processo também é uma ação de criação.
            if (id === 'resultado' && dados.sugestoes && !dados.salvo && !tocado) {
                tocado = true;
                autosave.changed();
            }
            root.dataset.etapa = id;
            ordem.forEach((e) => { const s = secao(e); if (s) s.classList.toggle('hidden', e !== id); });
            const i = ordem.indexOf(id);
            // No resultado a barra fica só com o Voltar (volta à última etapa): o usuário sempre tem saída.
            root.querySelectorAll('[data-acao="continuar"]').forEach((b) => b.classList.toggle('hidden', id === 'resultado'));
            root.querySelectorAll('[data-acao="voltar"]').forEach((b) => { b.style.visibility = i === 0 ? 'hidden' : 'visible'; });
            esconderErro();
            preencher(id);
            passos();
            atualizarContinuar();
            guardar(true);
            if (id === 'resultado' && typeof window._assistenteResultado === 'function') window._assistenteResultado(estado, dados);
            const foco = secao(id) && secao(id).querySelector('input:not([type=hidden]):not([type=radio]):not([type=checkbox]),select');
            if (foco && id !== 'resultado') foco.focus({ preventScroll: true });
        }
        function atualizarContinuar() {
            const ok = etapaValida(estado.etapa);
            root.querySelectorAll('[data-acao="continuar"]').forEach((continuar) => {
                continuar.disabled = !ok;
                continuar.textContent = ordem.indexOf(estado.etapa) === ordem.length - 2 ? 'Ver resultado' : 'Continuar';
            });
            el('orientacao').textContent = estado.etapa === 'resultado' ? '' : (ok ? 'Você pode avançar para a próxima etapa.' : 'Preencha os campos e selecione as opções para continuar.');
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
            const vencimento = ev.target.closest('[data-vencimento]');
            if (vencimento) { lerVencimento(vencimento); return; }
            const meta = ev.target.closest('[data-m]');
            if (meta) { lerMeta(meta); return; }
            const verba = ev.target.closest('[data-verba]');
            if (verba) { lerVerba(verba, false); return; }
            const c = ev.target.closest('[data-r]');
            if (!c) return;
            if (c.dataset.moeda !== undefined) {
                tocado = true;
                estado.respostas[c.dataset.r] = centsDoTexto(c.value);
                atualizarContinuar(); guardar();
                return; // Formata apenas no change; o rascunho acompanha cada digitação.
            }
            if (c.type === 'radio' || c.type === 'checkbox') return; // tratados no change
            tocado = true;
            ler(c); atualizarDependentes(); atualizarContinuar(); guardar();
        });
        root.addEventListener('change', (ev) => {
            const vencimento = ev.target.closest('[data-vencimento]');
            if (vencimento) { lerVencimento(vencimento); return; }
            const meta = ev.target.closest('select[data-m]');
            if (meta) { lerMeta(meta); return; }
            const verba = ev.target.closest('[data-verba]');
            if (verba) { lerVerba(verba, true); return; }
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
            const acaoVerba = ev.target.closest('[data-verba-acao]');
            if (acaoVerba) {
                tocado = true;
                const adicionar = acaoVerba.dataset.verbaAcao === 'adicionar';
                if (adicionar) verbas().push(novaVerba(acaoVerba.dataset.tipo));
                else verbas().splice(+acaoVerba.closest('[data-i]').dataset.i, 1);
                desenharVerbas();
                const foco = adicionar
                    ? el('lista-verbas').querySelector('[data-i="' + (verbas().length - 1) + '"] input')
                    : el('lista-verbas').querySelector('[data-verba-acao="adicionar"]');
                if (foco) foco.focus();
                atualizarDependentes(); atualizarContinuar(); guardar();
                return;
            }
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
        return nome + ' - ' + (partes || new Date().toLocaleDateString('pt-BR'));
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

    // Uma linha por verba: o que o usuário descreveu + as datas dele.
    function fraseVerba(v) {
        return brl(v.valor_cents)
            + (v.natureza === 'custas' ? ' · custas e despesas processuais' : '')
            + (v.situacao === 'pago' ? ' · paga pelo executado, abatida' : '')
            + '; correção monetária desde ' + dataBr(v.data_correcao)
            + (v.data_juros ? '; juros moratórios desde ' + dataBr(v.data_juros) : '; sem juros moratórios');
    }

    function premissas(root, estado, dados, m) {
        const r = estado.respostas;
        const itens = estado.fluxo === 'sentenca' ? [
            ['Executado', (estado.meta.parte_re ? estado.meta.parte_re + ' (' : '') + (r.reu === 'fazenda' ? 'Fazenda Pública' : 'particular') + (estado.meta.parte_re ? ')' : ''), 'partes'],
            ...(r.verbas || []).map((v) => [(v.descricao || '').trim() || 'Verba', fraseVerba(v), 'condenacao']),
            ['Correção e juros', fraseIndices(root, estado, dados, m), 'correcao'],
            ...((r.verbas || []).some((v) => v.natureza === 'custas' && v.situacao !== 'pago')
                ? [['Custas na base do art. 523', r.custas_base_523 === false ? 'Não: multa e honorários de 10% só sobre a condenação' : 'Sim: débito acrescido de custas (REsp 1.757.033)', 'honorarios']] : []),
            ['Honorários sucumbenciais', r.sucumbencia === 'percentual' ? pct(r.sucumbencia_pct) + ((r.verbas || []).some((v) => v.natureza === 'custas') ? ' sobre a condenação atualizada, sem as custas' : ' sobre o débito atualizado') : (r.sucumbencia === 'fixo' ? brl(r.sucumbencia_fixo_cents) + ' (valor fixo)' : 'Não fixados'), 'honorarios'],
            ['Art. 523, §1º, CPC', r.intimado_523 ? 'Intimação em ' + dataBr(r.data_intimacao) + ', sem pagamento no prazo: multa de 10% e honorários de 10%' : 'Não incide', 'honorarios'],
        ] : [
            ['Valor original', brl(r.valor_cents) + ' em ' + dataBr(r.data_base), 'valor'],
            ...(r.pagamento === 'parcelado' ? [['Pagamento', r.quantidade_parcelas + (r.personalizar_vencimentos === true ? ' parcelas com vencimentos escolhidos individualmente' : ' parcelas mensais, a partir de ' + dataBr(r.primeiro_vencimento)), 'valor']] : []),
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
        // Custas e pagamentos abatidos são linhas próprias: somá-los ao "Principal" diria que a
        // condenação é outra.
        const debitos = (m.linhas || []).filter((l) => l.tipo === 'debito');
        const soma = (campo) => debitos.reduce((a, l) => a + (l[campo] || 0), 0);
        const original = soma('valor_original_cents');
        const correcao = soma('correcao_cents');
        const juros = soma('juros_cents');
        const abatido = m.total_creditos_cents || 0;
        const custasCorr = m.total_custas_cents || 0;
        const debito = original + correcao + juros - abatido + custasCorr;
        const qtdVerbas = debitos.length;
        const total = m.total_devido_cents || 0;
        // Acréscimos só quando têm valor (sem 523 → sem linha de multa).
        const acrescimos = [
            ['Multa de 10%', m.multa_cents, 'Art. 523, §1º, CPC'],
            ['Honorários advocatícios de 10%', m.cumprimento_cents, 'Fase de cumprimento, art. 523, §1º, CPC'],
            ['Honorários sucumbenciais', m.sucumbenciais_cents, r.sucumbencia === 'percentual' ? pct(r.sucumbencia_pct) + (custasCorr ? ' sobre a condenação atualizada, sem as custas' : ' sobre o débito atualizado') + ', conforme o título' : (r.sucumbencia === 'fixo' ? 'Valor fixado no título' : '')],
        ].filter(([, v]) => (v || 0) !== 0);
        const somaAcresc = acrescimos.reduce((a, [, v]) => a + (v || 0), 0);

        q('total').textContent = brl(total);
        const parcelas = (m.linhas || []).filter((l) => l.vencimento);
        q('rotulo-total').textContent = parcelas.length ? 'Total das parcelas' : (sentenca ? 'Total do débito' : 'Valor atualizado');
        q('parcelas-resultado').classList.toggle('hidden', !parcelas.length);
        q('lista-parcelas').innerHTML = parcelas.map((l, i) => '<div class="ca-parcela"><div><strong>Parcela ' + (i + 1) + '</strong><small>Vencimento ' + dataBr(l.vencimento) + '</small><small>Base ' + brl(l.valor_original_cents) + ' · correção ' + brl(l.correcao_cents) + ' · juros ' + brl(l.juros_cents) + '</small></div><strong>' + brl(l.subtotal_cents) + '</strong></div>').join('');
        const def = q('defasado');
        def.classList.toggle('hidden', !m.defasado);
        def.textContent = m.defasado && m.corrigido_ate ? 'Índices oficiais publicados até ' + m.corrigido_ate + '. Os meses posteriores entram assim que divulgados.' : '';

        // Barra de composição: só com total positivo (crédito maior que débito deixaria fatias negativas).
        const fatias = [[original, 1], [correcao, 2], [juros, 3], [custasCorr, 5], [somaAcresc, 4]].filter(([v]) => v > 0);
        q('barra').innerHTML = total > 0 && fatias.every(([v]) => v >= 0)
            ? fatias.map(([v, s]) => '<span class="ca-seg-' + s + '" style="flex:' + v + ' 1 0"></span>').join('') : '';

        const fator = original > 0 ? (original + correcao) / original : 0;
        let html = linha(sentenca ? 'Principal' : 'Valor original', original, { seg: 1, nota: sentenca ? (qtdVerbas === 1 ? debitos[0].descricao + '; correção desde ' + dataBr(debitos[0].data) : qtdVerbas + ' verbas principais') : 'Data-base ' + dataBr(r.data_base) })
            + (correcao ? linha('Correção monetária', correcao, { seg: 2, nota: fator ? 'Fator acumulado ' + fator.toLocaleString('pt-BR', { minimumFractionDigits: 6, maximumFractionDigits: 6 }) : '' }) : '')
            + (juros ? linha('Juros moratórios', juros, { seg: 3, nota: sentenca ? (qtdVerbas === 1 && debitos[0].juros_desde ? 'Desde ' + dataBr(debitos[0].juros_desde) : 'Conforme o termo de cada verba') : (r.data_juros ? 'Desde ' + dataBr(r.data_juros) : '') }) : '')
            + (abatido ? '<div class="ca-linha"><dt><span>(−) Pagamentos do executado<span class="ca-linha-nota">Abatidos com correção e juros</span></span></dt><dd>− ' + brl(abatido) + '</dd></div>' : '')
            + (custasCorr ? linha('Custas e despesas processuais', custasCorr, { seg: 5, nota: 'Ressarcimento; correção monetária desde cada desembolso'
                + (m.juros_custas_cents ? ', juros moratórios de ' + brl(m.juros_custas_cents) : ', sem juros moratórios') }) : '');
        if (acrescimos.length) {
            html += linha(sentenca ? 'Débito atualizado' : 'Subtotal', debito, { classe: 'ca-linha--sub' })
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
        root.querySelector('[data-el="parcelas-resultado"]').classList.add('hidden');
        root.querySelector('[data-el="lista-parcelas"]').innerHTML = '';
        root.querySelector('[data-el="total"]').textContent = '-';
        root.querySelector('[data-el="decomposicao"]').innerHTML = '';
        root.querySelector('[data-el="barra"]').innerHTML = '';
        root.querySelector('[data-el="defasado"]').classList.add('hidden');
        root.querySelector('[data-el="ressalvas"]').classList.add('hidden');
    }

    async function recalcularResultado(root, estado) {
        const minha = ++seqPrevia;
        const snapshot = root._autosave.snapshot();
        let valida = false;
        recalculando = true;
        root.querySelector('[data-el="calculando"]').classList.remove('hidden');
        botoesExport(root, false);
        try {
            const resp = await postar(root.dataset.urlPrevia, corpo(estado));
            const data = await resp.json().catch(() => ({}));
            if (minha !== seqPrevia || !root.isConnected || estado.etapa !== 'resultado') return; // só a última resposta pinta
            if (resp.status === 422) { limparResultado(root); window._assistenteMostrarErro(Object.values(data.errors || {})[0] || 'Confira as respostas.'); return; }
            if (!resp.ok) { limparResultado(root); window._assistenteMostrarErro(data.erro || 'Serviço de índices indisponível. Tente novamente.'); return; }
            pintar(root, estado, dadosResultado, data.memoria);
            valida = true;
            root._autosave.valid(snapshot);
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

    async function exportar(root, estado, formato, modeloPdf = 'completo') {
        if (recalculando || root.querySelector('[data-acao="pdf"]').disabled) return; // export travado durante recálculo (README da área)
        const url = formato === 'pdf' ? root.dataset.urlPdf : root.dataset.urlExcel;
        const downloadDone = window.Downloads.begin(root.querySelector('[data-acao="pdf"]'));
        if (!downloadDone) return;
        try {
            const dados = corpo(estado);
            if (formato === 'pdf') {
                // O cálculo salvo dá ao PDF o Nº estável e a versão; a caixa só existe quando há bens levantados.
                const bens = root.querySelector('[data-incluir-bens]');
                Object.assign(dados, { modelo_pdf: modeloPdf, calculo_id: Number(root.dataset.salvo) || null }, bens ? { incluir_bens: bens.checked } : {});
            }
            const resp = await postar(url, dados);
            if (!resp.ok) { window._assistenteMostrarErro('Não foi possível gerar o arquivo. Tente novamente.'); return; }
            const blob = await resp.blob();
            const href = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = href;
            a.download = (estado.fluxo === 'sentenca' ? 'cumprimento-de-sentenca.' : 'atualizacao.') + (formato === 'pdf' ? modeloPdf + '.pdf' : 'xlsx');
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
            URL.revokeObjectURL(href);
        } catch (e) { window._assistenteMostrarErro('Falha de rede ao exportar.'); } finally { downloadDone(); }
    }

    // Nome é obrigatório e é do usuário: nada de título sugerido virando nome às escondidas.
    function marcarTitulo(root, invalido) {
        const campo = root.querySelector('[data-etapa="resultado"] [data-m="titulo"]');
        if (campo) campo.setAttribute('aria-invalid', invalido ? 'true' : 'false');
        root.querySelector('[data-el="titulo-erro"]').classList.toggle('hidden', !invalido);
        return campo;
    }

    async function salvar(root, estado) {
        await recalcularResultado(root, estado);
        await root._autosave.flush();
    }

    window._assistenteResultado = function (estado, dados) {
        dadosResultado = dados || {};
        const root = document.getElementById('calc-assistente');
        root.querySelectorAll('[data-m]').forEach((c) => { c.value = estado.meta[c.dataset.m] == null ? '' : estado.meta[c.dataset.m]; });
        const nome = root.querySelector('[data-etapa="resultado"] [data-m="titulo"]');
        if (nome) nome.placeholder = 'Ex.: ' + tituloSugerido(estado);
        marcarTitulo(root, false);
        if (!root.dataset.resultadoInit) {
            root.dataset.resultadoInit = '1';
            root.addEventListener('input', (ev) => { if (ev.target.matches('[data-etapa="resultado"] [data-m="titulo"]') && ev.target.value.trim()) marcarTitulo(root, false); });
            root.addEventListener('keydown', (ev) => { if (ev.key === 'Enter' && ev.target.matches('[data-etapa="resultado"] [data-m="titulo"]')) { ev.preventDefault(); if (!root.querySelector('[data-acao="salvar"]').disabled) salvar(root, estado); } });
            root.addEventListener('change', (ev) => { if (ev.target.matches('[data-etapa="resultado"] [data-r="data_calculo"]')) recalcularResultado(root, estado); });
            root.addEventListener('click', (ev) => {
                const a = ev.target.closest('[data-acao]');
                if (!a) return;
                if (a.dataset.acao === 'pdf') exportar(root, estado, 'pdf', a.dataset.modeloPdf);
                if (a.dataset.acao === 'excel') exportar(root, estado, 'excel');
                if (a.dataset.acao === 'salvar') salvar(root, estado);

            });
        }
        recalcularResultado(root, estado);
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initCalculoAssistente);
    else window.initCalculoAssistente();
})();

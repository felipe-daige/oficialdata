// Cálculo de Custo de Processo — docs/produtos/calculos/custo-processo.md.
//
// JS puro, sem framework nem build: mesmo padrão dos demais bundles de página do
// repo (public/js/*.js + window.init<Pagina> chamado pelo SPA em resources/js/spa.js).
// Estado da tela = objeto simples + render explícito + delegação de eventos no
// container. Sem camada reativa.
//
// Duas invariantes que atravessam o arquivo:
//   1. DINHEIRO É INTEIRO EM CENTAVOS. Só a formatação divide por 100.
//   2. O TOTAL NUNCA É CALCULADO AQUI. Toda soma vem de MotorCustoProcesso via
//      /previa — o JS só desenha. Duplicar a aritmética no front criaria duas
//      verdades, e a que o usuário exporta seria a do PHP.

(function () {
    'use strict';

    const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const NUM2 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const NUMH = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });

    function formatarBRL(cents) {
        return BRL.format(Number(cents || 0) / 100);
    }

    /** Máscara de moeda: só dígitos entram, o valor é o inteiro em centavos. */
    function centsDoInput(valor) {
        const digitos = String(valor || '').replace(/\D/g, '');
        return digitos ? parseInt(digitos, 10) : 0;
    }

    function displayCents(cents) {
        return NUM2.format(Number(cents || 0) / 100);
    }

    /** Aceita "1.234,56" e "1234.56"; devolve number. Vazio → 0. */
    function num(v) {
        const n = parseFloat(String(v == null ? '' : v).replace(',', '.'));
        return Number.isFinite(n) ? n : 0;
    }

    /** Limpa entrada decimal mantendo um único separador. */
    function limparDecimal(valor) {
        let v = String(valor || '').replace(/[^0-9.,]/g, '');
        const partes = v.replace(',', '.').split('.');
        if (partes.length > 2) v = partes[0] + ',' + partes.slice(1).join('');
        return v;
    }

    function lerJson(id, fallback) {
        const el = document.getElementById(id);
        if (!el) return fallback;
        try {
            const parsed = JSON.parse(el.textContent || 'null');
            return parsed === null ? fallback : parsed;
        } catch (e) {
            return fallback;
        }
    }

    function csrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    window.initCustoProcesso = function initCustoProcesso() {
        const root = document.getElementById('custo-processo');
        if (!root) return;
        if (!window.criarAutosaveCalculo) {
            window.addEventListener('calculo:autosave-pronto', window.initCustoProcesso, { once: true });
            return;
        }
        // O SPA dedupa o <script src>, mas chama o init a cada navegação; sem esta
        // trava os listeners empilhariam e a prévia dispararia N vezes por tecla.
        if (root.dataset.custoInit === '1') return;
        root.dataset.custoInit = '1';

        const estado = lerJson('custo-estado', {});
        const catalogo = lerJson('custo-catalogo', {});
        let memoria = lerJson('custo-memoria', null);

        const idSalvo = root.dataset.salvo ? parseInt(root.dataset.salvo, 10) : null;
        const urlPrevia = root.dataset.urlPrevia;

        const lista = root.querySelector('[data-lista="itens"]');
        const vazio = root.querySelector('[data-el="itens-vazio"]');
        const caixaErros = document.getElementById('custo-erros');
        const tpl = document.getElementById('tpl-item');

        let timer = null;
        let requisicaoAtual = 0;
        let calculando = false;
        let etapa = 1;
        const autosave = window.criarAutosaveCalculo(root, {
            tipo: 'custo',
            snapshot: () => ({ editor: 'custo', etapa: String(etapa), dados: payload() }),
            titulo: () => 'Custo do processo: ' + new Date().toLocaleDateString('pt-BR'),
        });
        if (autosave.recuperado) Object.assign(estado, autosave.recuperado.dados);
        const etapas = [
            ['Por quanto tempo você vai atuar?', 'Identifique o cálculo e estime a duração. Você poderá ajustar tudo depois.'],
            ['O que será necessário para tocar o processo?', 'Adicione itens do catálogo ou crie um custo. Informe os valores da sua realidade; o resumo acompanha as mudanças.'],
            ['Confira quanto o processo vai custar', window.AssistenteCalculo ? 'Revise o total, os reembolsos e a distribuição por mês antes de confirmar e salvar.' : 'Revise o total, os reembolsos e a distribuição por mês. O resultado é salvo automaticamente na sua conta.'],
        ];

        function irEtapa(destino, focar = true) {
            etapa = Math.max(1, Math.min(3, destino));
            root.querySelectorAll('[data-etapa]').forEach((bloco) => { bloco.hidden = Number(bloco.dataset.etapa) !== etapa; });
            root.querySelectorAll('.cp-passos [data-passo]').forEach((botao) => {
                if (Number(botao.dataset.passo) === etapa) botao.setAttribute('aria-current', 'step');
                else botao.removeAttribute('aria-current');
            });
            root.querySelector('[data-etapa-heading]').textContent = etapas[etapa - 1][0];
            root.querySelector('[data-etapa-descricao]').textContent = etapas[etapa - 1][1];
            root.querySelector('[data-etapa-contador]').textContent = 'Etapa ' + etapa + ' de 3';
            root.querySelectorAll('[data-acao="anterior"]').forEach((botao) => { botao.hidden = etapa === 1; });
            root.querySelectorAll('[data-acao="proximo"]').forEach((botao) => {
                botao.hidden = etapa === 3;
                botao.textContent = etapa === 1 ? 'Continuar para custos →' : 'Conferir resultado →';
            });
            root.querySelectorAll('[data-acao="salvar"]').forEach((botao) => { botao.hidden = etapa !== 3; });
            if (focar) {
                autosave.stage();
                if (etapa === 3 && podeExportar()) autosave.valid(autosave.snapshot());
            }
            if (focar) root.querySelector('[data-etapa-titulo]').focus();
        }

        // Associa os rótulos aos campos sem repetir IDs nos itens clonados.
        let sequenciaCampo = 0;
        function rotularCampos(container) {
            container.querySelectorAll('input, select, textarea').forEach((campo) => {
                const label = campo.previousElementSibling;
                if (label && label.tagName === 'LABEL') {
                    campo.id = 'cp-campo-' + (++sequenciaCampo);
                    label.htmlFor = campo.id;
                }
            });
        }
        rotularCampos(root);

        // ─── Hidratação dos campos escalares ──────────────────────────────────
        root.querySelectorAll('[data-campo]').forEach((el) => {
            const valor = estado[el.dataset.campo];
            if (valor !== undefined && valor !== null) {
                // semanas_mes chega como float do PHP (4.33) e o usuário digita
                // em pt-BR; sem a troca o campo abriria com ponto e o próximo
                // `input` do usuário viraria "4.33,5".
                el.value = el.dataset.campo === 'semanas_mes'
                    ? String(valor).replace('.', ',')
                    : valor;
            }
        });

        // ─── Linhas de custo ──────────────────────────────────────────────────
        function addItem(dados) {
            const frag = tpl.content.cloneNode(true);
            const bloco = frag.querySelector('[data-item]');
            const d = dados || {};

            const set = (chave, valor) => {
                const el = bloco.querySelector('[data-i="' + chave + '"]');
                if (!el) return;
                if (el.type === 'checkbox') el.checked = !!valor;
                else el.value = valor === null || valor === undefined ? '' : valor;
            };

            set('categoria', d.categoria || 'outros');
            set('descricao', d.descricao || '');
            set('tipo', d.tipo || 'avulso');
            set('quantidade', d.quantidade !== undefined ? String(d.quantidade).replace('.', ',') : '1');
            set('horas', d.horas !== undefined ? String(d.horas).replace('.', ',') : '');
            set('frequencia', d.frequencia || 'mes');
            set('valor_unit', displayCents(d.valor_unit_cents || 0));
            set('mes_inicio', d.mes_inicio || 1);
            // `meses` vazio = "até o fim do período"; 0 nunca é intenção do
            // usuário, então null e undefined viram string vazia, não "0".
            set('meses', d.meses === null || d.meses === undefined ? '' : d.meses);
            set('alocacao_pct', d.alocacao_pct !== undefined ? String(d.alocacao_pct).replace('.', ',') : '100');
            set('reembolsavel', !!d.reembolsavel);

            rotularCampos(bloco);
            lista.appendChild(frag);
            sincronizarItem(lista.lastElementChild);
            atualizarVazio();
        }

        /**
         * Mostra só os campos que o tipo da linha usa e ajusta os rótulos —
         * "R$" sozinho é ambíguo entre por hora, por mês e por unidade.
         */
        function sincronizarItem(bloco) {
            if (!bloco) return;
            const tipo = bloco.querySelector('[data-i="tipo"]').value;
            const frequencia = bloco.querySelector('[data-i="frequencia"]').value;
            bloco.querySelector('[data-i="ajuda-tipo"]').textContent = tipo === 'hora'
                ? 'Informe as horas por pessoa e a frequência. Use “total” para um esforço fechado, como a preparação da inicial.'
                : tipo === 'recorrente'
                    ? 'O valor mensal será multiplicado pela quantidade e pelos meses de duração deste item.'
                    : 'Despesa pontual: quantidade × valor por unidade, lançada uma vez no mês de início.';

            const mostrar = (chave, condicao) => {
                const el = bloco.querySelector('[data-i="' + chave + '"]');
                if (el) el.classList.toggle('hidden', !condicao);
            };

            mostrar('wrap-horas', tipo === 'hora');
            mostrar('wrap-frequencia', tipo === 'hora');
            // Avulso é desembolso pontual e frequência "total" já é esforço
            // fechado: nos dois casos a duração não multiplica nada.
            mostrar('wrap-meses', tipo !== 'avulso' && !(tipo === 'hora' && frequencia === 'total'));

            const rotuloQtd = bloco.querySelector('[data-i="rotulo-quantidade"]');
            if (rotuloQtd) rotuloQtd.textContent = tipo === 'hora' ? 'Pessoas' : 'Qtd.';

            const rotuloValor = bloco.querySelector('[data-i="rotulo-valor"]');
            if (rotuloValor) {
                rotuloValor.textContent = tipo === 'hora'
                    ? 'R$ / hora'
                    : (tipo === 'recorrente' ? 'R$ / mês' : 'R$ / unidade');
            }
        }

        function sincronizarTodos() {
            lista.querySelectorAll('[data-item]').forEach(sincronizarItem);
        }

        function atualizarVazio() {
            if (vazio) vazio.classList.toggle('hidden', lista.children.length > 0);
        }

        function lerItens() {
            return Array.from(lista.querySelectorAll('[data-item]')).map((bloco) => {
                const v = (chave) => {
                    const el = bloco.querySelector('[data-i="' + chave + '"]');
                    if (!el) return null;
                    return el.type === 'checkbox' ? el.checked : el.value;
                };
                const tipo = v('tipo');
                const meses = String(v('meses') || '').trim();

                return {
                    categoria: v('categoria'),
                    descricao: v('descricao') || '',
                    tipo: tipo,
                    quantidade: num(v('quantidade')),
                    horas: num(v('horas')),
                    // Fora do tipo `hora` a frequência não significa nada; mandar
                    // null evita que o backend guarde lixo e o leia de volta.
                    frequencia: tipo === 'hora' ? v('frequencia') : null,
                    valor_unit_cents: centsDoInput(v('valor_unit')),
                    mes_inicio: Math.max(1, parseInt(v('mes_inicio'), 10) || 1),
                    meses: meses === '' ? null : Math.max(1, parseInt(meses, 10) || 1),
                    alocacao_pct: num(v('alocacao_pct')),
                    reembolsavel: !!v('reembolsavel'),
                };
            });
        }

        function campo(chave) {
            const el = root.querySelector('[data-campo="' + chave + '"]');
            return el ? el.value : '';
        }

        function payload() {
            const clienteId = campo('cliente_id');

            return {
                titulo: campo('titulo'),
                cliente_id: clienteId === '' ? null : parseInt(clienteId, 10),
                numero_processo: campo('numero_processo'),
                descricao: campo('descricao'),
                observacoes: campo('observacoes'),
                duracao_meses: Math.max(1, parseInt(campo('duracao_meses'), 10) || 1),
                dias_uteis_mes: Math.max(1, parseInt(campo('dias_uteis_mes'), 10) || 1),
                semanas_mes: num(campo('semanas_mes')) || 4.33,
                itens: lerItens(),
            };
        }

        // ─── Render do resumo ─────────────────────────────────────────────────
        function el(nome) {
            return root.querySelector('[data-el="' + nome + '"]');
        }

        function linhaDl(rotulo, valor, forte) {
            return '<div class="flex items-baseline justify-between gap-2">'
                + '<dt class="text-sm ' + (forte ? 'font-semibold text-gray-700' : 'text-gray-500') + '">' + rotulo + '</dt>'
                + '<dd class="text-sm font-mono ' + (forte ? 'font-bold text-gray-900' : 'text-gray-700') + '">' + valor + '</dd>'
                + '</div>';
        }

        function escapar(texto) {
            const div = document.createElement('div');
            div.textContent = texto == null ? '' : String(texto);
            return div.innerHTML;
        }

        function temValor() {
            return !!memoria && (memoria.linhas || []).some((l) => Number(l.total_cents || 0) > 0);
        }

        function podeExportar() {
            return !calculando && temValor();
        }

        function atualizarBotoesExport() {
            const ok = podeExportar();
            root.querySelectorAll('[data-acao="exportar-pdf"], [data-acao="exportar-excel"]').forEach((b) => {
                b.disabled = !ok;
                b.classList.toggle('opacity-50', !ok);
                b.classList.toggle('cursor-not-allowed', !ok);
            });
        }

        function renderMemoria() {
            atualizarBotoesExport();
            if (!memoria) {
                el('total').textContent = '-';
                el('periodo').textContent = 'Aguardando recálculo';
                ['totais', 'categorias', 'fluxo', 'avisos'].forEach(nome => { el(nome).style.visibility = 'hidden'; });
                lista.querySelectorAll('[data-i="total"], [data-i="detalhe"]').forEach(alvo => { alvo.style.visibility = 'hidden'; });
                return;
            }

            ['totais', 'categorias', 'fluxo', 'avisos'].forEach(nome => { el(nome).style.visibility = ''; });
            lista.querySelectorAll('[data-i="total"], [data-i="detalhe"]').forEach(alvo => { alvo.style.visibility = ''; });
            const m = memoria;

            el('total').innerHTML = formatarBRL(m.total_cents);

            const meses = Number(m.duracao_meses || 0);
            el('periodo').textContent = 'em ' + meses + (meses === 1 ? ' mês' : ' meses')
                + ' · ' + m.dias_uteis_mes + ' dias úteis/mês · ' + NUMH.format(m.semanas_mes) + ' semanas/mês';

            el('totais').innerHTML = [
                linhaDl('Horas de equipe', NUMH.format(m.horas_totais || 0) + ' h'),
                linhaDl('Média por mês', formatarBRL(m.media_mensal_cents)),
                linhaDl('Reembolsável pelo cliente', formatarBRL(m.total_reembolsavel_cents)),
                linhaDl('Custo líquido (não volta)', formatarBRL(m.custo_liquido_cents), true),
            ].join('');

            // Categorias
            const cats = m.por_categoria || [];
            el('categorias').innerHTML = cats.length
                ? cats.map((c) => {
                    return '<div>'
                        + '<div class="flex items-baseline justify-between gap-2">'
                        + '<span class="text-sm text-gray-600">' + escapar(c.label) + '</span>'
                        + '<span class="text-sm font-mono text-gray-900">' + formatarBRL(c.total_cents) + '</span>'
                        + '</div>'
                        + '<div class="mt-1 h-1.5 bg-gray-100 rounded overflow-hidden">'
                        + '<div class="h-full bg-gray-700" style="width: ' + Math.min(100, Number(c.pct || 0)) + '%"></div>'
                        + '</div>'
                        + '<div class="text-sm text-gray-500 mt-0.5">' + NUMH.format(c.pct || 0) + '% do total</div>'
                        + '</div>';
                }).join('')
                : '<p class="text-sm text-gray-500">Nenhuma linha de custo ainda.</p>';

            // Fluxo mensal
            el('fluxo').innerHTML = (m.fluxo_mensal || []).map((f) => {
                return '<tr>'
                    + '<td class="px-3 py-1.5 text-gray-600">Mês ' + f.mes + '</td>'
                    + '<td class="px-3 py-1.5 text-right font-mono text-gray-900">' + formatarBRL(f.total_cents) + '</td>'
                    + '<td class="px-3 py-1.5 text-right font-mono text-gray-500">' + formatarBRL(f.acumulado_cents) + '</td>'
                    + '</tr>';
            }).join('');

            // Avisos (linha recortada pelo período, por exemplo)
            const caixaAvisos = el('avisos');
            const avisos = m.avisos || [];
            if (avisos.length) {
                caixaAvisos.innerHTML = avisos.map(function (a) {
                    return '<p class="text-sm" style="color: #92400e;">' + escapar(a) + '</p>';
                }).join('');
                caixaAvisos.classList.remove('hidden');
                caixaAvisos.style.backgroundColor = 'var(--ui-tint-amber-bg)';
            } else {
                caixaAvisos.classList.add('hidden');
                caixaAvisos.innerHTML = '';
            }

            // Total e memória de cada linha, casados por posição: o motor devolve
            // as linhas na mesma ordem em que o payload as mandou.
            const blocos = lista.querySelectorAll('[data-item]');
            (m.linhas || []).forEach((l, i) => {
                const bloco = blocos[i];
                if (!bloco) return;
                const alvoTotal = bloco.querySelector('[data-i="total"]');
                if (alvoTotal) alvoTotal.innerHTML = formatarBRL(l.total_cents);
                const alvoDetalhe = bloco.querySelector('[data-i="detalhe"]');
                if (alvoDetalhe) {
                    const alocada = Number(l.alocacao_pct) < 100
                        ? ' → ' + NUMH.format(l.alocacao_pct) + '% de ' + formatarBRL(l.bruto_cents)
                        : '';
                    alvoDetalhe.textContent = (l.detalhe || '') + alocada;
                }
            });
        }

        // ─── Recálculo ────────────────────────────────────────────────────────
        function agendarRecalculo() {
            autosave.changed();
            memoria = null;
            renderMemoria();
            // Invalida a prévia já na edição, inclusive durante o debounce.
            requisicaoAtual++;
            calculando = true;
            atualizarBotoesExport();
            clearTimeout(timer);
            timer = setTimeout(recalcular, 400);
        }

        async function recalcular() {
            const indicador = el('calculando');
            if (indicador) indicador.classList.remove('hidden');
            // Trava o export enquanto o resumo na tela está desatualizado — sem
            // isso dá pra baixar o PDF do cálculo ANTERIOR ao que está no form.
            calculando = true;
            atualizarBotoesExport();
            // Guarda contra resposta fora de ordem: só a última requisição pinta a tela.
            const meu = ++requisicaoAtual;
            const snapshot = autosave.snapshot();
            memoria = null;

            try {
                const resp = await fetch(urlPrevia, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf(),
                    },
                    body: JSON.stringify(payload()),
                });

                if (meu !== requisicaoAtual) return;

                if (resp.ok) {
                    const data = await resp.json();
                    if (meu !== requisicaoAtual) return;
                    if (meu !== requisicaoAtual || !root.isConnected) return;
                    memoria = data.memoria || null;
                    esconderErro();
                    renderMemoria();
                    if (temValor() && etapa === 3) autosave.valid(snapshot);
                } else if (resp.status === 422) {
                    memoria = null;
                    const data = await resp.json().catch(() => ({}));
                    mostrarErrosValidacao(data.errors || {});
                } else if (resp.status === 419) {
                    memoria = null;
                    mostrarErro('Sua sessão expirou. Recarregue a página e tente novamente.');
                } else {
                    memoria = null;
                    mostrarErro('Não foi possível calcular agora. Tente novamente em instantes.');
                }
            } catch (e) {
                if (meu === requisicaoAtual) { memoria = null; mostrarErro('Falha de rede ao calcular.'); }
            } finally {
                if (meu === requisicaoAtual) {
                    calculando = false;
                    if (indicador) indicador.classList.add('hidden');
                    atualizarBotoesExport();
                }
            }
        }

        function mostrarErro(msg) {
            caixaErros.textContent = msg;
            caixaErros.classList.remove('hidden');
        }

        function mostrarErrosValidacao(errors) {
            const chaves = Object.keys(errors);
            if (chaves.some((chave) => chave.startsWith('itens.'))) irEtapa(2);
            else if (chaves.some((chave) => ['titulo', 'duracao_meses', 'dias_uteis_mes', 'semanas_mes', 'cliente_id'].includes(chave))) irEtapa(1);
            const msgs = Object.values(errors).flat();
            mostrarErro(msgs.length ? msgs.join(' ') : 'Há campos a corrigir antes de calcular.');
        }

        function esconderErro() {
            caixaErros.classList.add('hidden');
            caixaErros.textContent = '';
        }

        // ─── Salvar e exportar ────────────────────────────────────────────────
        async function salvar() {
            await recalcular();
            await autosave.flush();
        }

        async function exportar(formato) {
            // Guarda também aqui: o botão desabilitado é a defesa visual, esta é a
            // funcional (teclado, script, clique durante recálculo).
            if (!podeExportar()) {
                mostrarErro('Informe ao menos uma linha de custo com valor antes de exportar.');
                return;
            }

            const url = formato === 'pdf' ? root.dataset.urlPdf : root.dataset.urlExcel;
            const downloadDone = window.Downloads.begin(root.querySelector('[data-acao="exportar-pdf"]'));
            if (!downloadDone) return;
            try {
                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf(),
                    },
                    // O cálculo salvo dá ao PDF o Nº estável e a versão.
                    body: JSON.stringify(Object.assign(payload(), { calculo_id: Number(root.dataset.salvo) || null })),
                });

                if (!resp.ok) {
                    mostrarErro('Não foi possível gerar o arquivo. Tente novamente.');
                    return;
                }

                const blob = await resp.blob();
                const href = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = href;
                a.download = 'custo-processo.' + (formato === 'pdf' ? 'pdf' : 'xlsx');
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(href);
            } catch (e) {
                mostrarErro('Falha de rede ao exportar.');
            } finally { downloadDone(); }
        }

        // ─── Eventos ──────────────────────────────────────────────────────────
        root.addEventListener('input', (e) => {
            const alvo = e.target;

            if (alvo.matches('[data-i="valor_unit"]')) {
                alvo.value = displayCents(centsDoInput(alvo.value));
            } else if (alvo.matches('[data-i="quantidade"], [data-i="horas"], [data-i="alocacao_pct"], [data-campo="semanas_mes"]')) {
                alvo.value = limparDecimal(alvo.value);
            }

            if (alvo.matches('[data-campo], [data-i]')) agendarRecalculo();
        });

        root.addEventListener('change', (e) => {
            if (e.target.matches('[data-i="tipo"], [data-i="frequencia"]')) {
                sincronizarItem(e.target.closest('[data-item]'));
            }
            if (e.target.matches('[data-campo], [data-i]')) agendarRecalculo();
        });

        root.addEventListener('click', (e) => {
            const passo = e.target.closest('[data-passo]');
            if (passo) { irEtapa(Number(passo.dataset.passo)); return; }
            const botao = e.target.closest('[data-acao]');
            if (!botao) return;
            const acao = botao.dataset.acao;

            if (acao === 'proximo') {
                irEtapa(etapa + 1);
            } else if (acao === 'anterior') {
                irEtapa(etapa - 1);
            } else if (acao === 'add-item') {
                addItem({ categoria: 'outros', tipo: 'avulso', quantidade: 1, alocacao_pct: 100 });
                agendarRecalculo();
            } else if (acao === 'add-catalogo') {
                const grupo = catalogo[botao.dataset.categoria];
                const sugestao = grupo && grupo.itens ? grupo.itens[parseInt(botao.dataset.indice, 10)] : null;
                if (sugestao) {
                    addItem({
                        categoria: botao.dataset.categoria,
                        descricao: sugestao.descricao,
                        tipo: sugestao.tipo,
                        frequencia: sugestao.frequencia || 'mes',
                        quantidade: 1,
                        alocacao_pct: 100,
                        reembolsavel: sugestao.reembolsavel,
                    });
                    agendarRecalculo();
                }
            } else if (acao === 'del-item') {
                const bloco = botao.closest('[data-item]');
                if (bloco) bloco.remove();
                atualizarVazio();
                agendarRecalculo();
            } else if (acao === 'salvar') {
                salvar();
            } else if (acao === 'exportar-pdf') {
                exportar('pdf');
            } else if (acao === 'exportar-excel') {
                exportar('excel');
            }
        });

        // ─── Boot ─────────────────────────────────────────────────────────────
        (estado.itens || []).forEach(addItem);
        sincronizarTodos();
        atualizarVazio();
        renderMemoria();
        irEtapa(Number(autosave.recuperado?.etapa || root.dataset.etapaSalva) || (idSalvo ? 3 : 1), false);
        if (root.dataset.rascunho === '1' || autosave.recuperado) recalcular();
    };

    // Primeira carga (hit direto na URL): o SPA só chama o init nas navegações.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initCustoProcesso);
    } else {
        window.initCustoProcesso();
    }
})();

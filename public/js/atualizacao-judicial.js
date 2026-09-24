// Atualização de débito judicial / honorários — docs/produtos/calculos/atualizacao-judicial.md.
//
// JS puro, sem framework nem build: mesmo padrão dos demais bundles de página do
// repo (public/js/*.js + window.init<Pagina> chamado pelo SPA em resources/js/spa.js).
// O estado da tela é um objeto simples + render explícito + delegação de eventos
// no container — sem camada reativa.
//
// Invariante que atravessa o arquivo: DINHEIRO É INTEIRO EM CENTAVOS. Só a
// formatação divide por 100. Nenhum valor monetário vira float no caminho.

(function () {
    'use strict';

    const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
    const NUM2 = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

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

    /** Limpa entrada percentual mantendo um único separador decimal. */
    function limparPct(valor) {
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

    window.initAtualizacaoJudicial = function initAtualizacaoJudicial() {
        const root = document.getElementById('calc-judicial');
        if (!root) return;
        // O SPA dedupa o <script src>, mas chama o init a cada navegação; sem esta
        // trava os listeners empilhariam e a prévia dispararia N vezes por tecla.
        if (root.dataset.calcInit === '1') return;
        root.dataset.calcInit = '1';

        const estado = lerJson('calc-estado', {});
        const presets = lerJson('calc-presets', {});
        let memoria = lerJson('calc-memoria', null);

        const idSalvo = root.dataset.salvo ? parseInt(root.dataset.salvo, 10) : null;
        const urlPrevia = root.dataset.urlPrevia;

        const listaLancamentos = root.querySelector('[data-lista="lancamentos"]');
        const listaFases = root.querySelector('[data-lista="fases"]');
        const blocoFases = root.querySelector('[data-bloco="fases"]');
        const caixaErros = document.getElementById('calc-erros');

        // ─── Rascunho local ───────────────────────────────────────────────────
        // Nada era guardado até clicar em Salvar: recarregar a página apagava tudo (reclamação
        // de cliente, 2026-09-24). O rascunho é o próprio payload(), que tem o formato do
        // `estado` — então entra por cima dele ANTES da hidratação, e a tela se monta sozinha.
        // Chave por usuário + cálculo; some ao salvar ou ao descartar. Conveniência do
        // navegador, não persistência: storage bloqueado só desliga o recurso.
        const CHAVE_RASCUNHO = 'oficialdata.calc-atualizacao.rascunho:'
            + (root.dataset.usuario || '0') + ':' + (idSalvo || 'novo');
        const RASCUNHO_VALIDADE_MS = 7 * 24 * 3600 * 1000;
        let rascunhoRestaurado = false;

        try {
            const r = JSON.parse(localStorage.getItem(CHAVE_RASCUNHO) || 'null');
            if (r && r.dados && Date.now() - (r.em || 0) < RASCUNHO_VALIDADE_MS) {
                Object.assign(estado, r.dados);
                rascunhoRestaurado = true;
            } else if (r) {
                localStorage.removeItem(CHAVE_RASCUNHO);
            }
        } catch (e) { /* storage indisponível */ }

        function guardarRascunho() {
            try {
                localStorage.setItem(CHAVE_RASCUNHO, JSON.stringify({ em: Date.now(), dados: payload() }));
            } catch (e) { /* storage cheio ou bloqueado */ }
        }

        function apagarRascunho() {
            try { localStorage.removeItem(CHAVE_RASCUNHO); } catch (e) { /* idem */ }
        }

        // ─── Hidratação dos campos escalares ──────────────────────────────────
        root.querySelectorAll('[data-campo]').forEach((el) => {
            const chave = el.dataset.campo;
            const valor = estado[chave];
            if (el.type === 'checkbox') {
                el.checked = !!valor;
            } else if (el.type === 'radio') {
                el.checked = String(valor ?? '') === el.value;
            } else if (valor !== undefined && valor !== null) {
                el.value = valor;
            }
        });

        // Campos de moeda (honorários fixos) guardam os centavos no dataset.
        root.querySelectorAll('[data-moeda]').forEach((el) => {
            const cents = parseInt(estado[el.dataset.moeda] || 0, 10) || 0;
            el.dataset.cents = String(cents);
            el.value = displayCents(cents);
        });

        function campo(nome) {
            const el = root.querySelector('[data-campo="' + nome + '"]');
            if (!el) return '';
            if (el.type === 'checkbox') return el.checked;
            return el.value;
        }

        function campoRadio(nome) {
            const el = root.querySelector('[data-campo="' + nome + '"]:checked');
            return el ? el.value : null;
        }

        function moedaCents(nome) {
            const el = root.querySelector('[data-moeda="' + nome + '"]');
            return el ? parseInt(el.dataset.cents || '0', 10) : 0;
        }

        // ─── Lançamentos ──────────────────────────────────────────────────────
        function addLancamento(dados) {
            const tpl = document.getElementById('tpl-lancamento');
            const linha = tpl.content.firstElementChild.cloneNode(true);
            const d = dados || {};

            linha.querySelector('[data-l="tipo"]').value = d.tipo || 'debito';
            linha.querySelector('[data-l="descricao"]').value = d.descricao || '';
            const inputValor = linha.querySelector('[data-l="valor"]');
            const cents = parseInt(d.valor_cents || 0, 10) || 0;
            inputValor.dataset.cents = String(cents);
            inputValor.value = cents ? displayCents(cents) : '';
            linha.querySelector('[data-l="data"]').value = d.data || '';
            linha.querySelector('[data-l="data_inicio_juros"]').value = d.data_inicio_juros || '';

            listaLancamentos.appendChild(linha);
            atualizarEstadoLinhas();
        }

        /** Custas e despesas não rendem juros — o campo "juros desde" é ruído ali. */
        function atualizarEstadoLinhas() {
            listaLancamentos.querySelectorAll('tr').forEach((tr) => {
                const tipo = tr.querySelector('[data-l="tipo"]').value;
                const juros = tr.querySelector('[data-l="data_inicio_juros"]');
                const rendeJuros = tipo === 'debito' || tipo === 'credito';
                juros.disabled = !rendeJuros;
                juros.style.opacity = rendeJuros ? '' : '0.4';
                if (!rendeJuros) juros.value = '';
            });
            const podeRemover = listaLancamentos.querySelectorAll('tr').length > 1;
            listaLancamentos.querySelectorAll('[data-acao="del-lancamento"]').forEach((b) => {
                b.style.visibility = podeRemover ? '' : 'hidden';
            });
        }

        function lerLancamentos() {
            return Array.from(listaLancamentos.querySelectorAll('tr')).map((tr) => ({
                tipo: tr.querySelector('[data-l="tipo"]').value,
                descricao: tr.querySelector('[data-l="descricao"]').value || null,
                valor_cents: parseInt(tr.querySelector('[data-l="valor"]').dataset.cents || '0', 10),
                data: tr.querySelector('[data-l="data"]').value || null,
                data_inicio_juros: tr.querySelector('[data-l="data_inicio_juros"]').value || null,
            }));
        }

        // ─── Fases (regime personalizado) ─────────────────────────────────────
        function addFase(dados) {
            const tpl = document.getElementById('tpl-fase');
            const bloco = tpl.content.firstElementChild.cloneNode(true);
            const d = dados || {};

            bloco.querySelector('[data-f="data_inicio"]').value = d.data_inicio || '';
            bloco.querySelector('[data-f="indice"]').value = d.indice || 'ipca';
            bloco.querySelector('[data-f="juros_taxa_mensal"]').value =
                d.juros_taxa_mensal !== undefined && d.juros_taxa_mensal !== null ? String(d.juros_taxa_mensal) : '0';
            bloco.querySelector('[data-f="juros_composto"]').checked = !!d.juros_composto;
            bloco.querySelector('[data-f="juros_indice"]').value = d.juros_indice || '';
            bloco.querySelector('[data-f="rotulo-legal"]').textContent = d.rotulo || '';

            listaFases.appendChild(bloco);
            renumerarFases();
        }

        /**
         * A 1ª fase é sempre aberta: não tem data de início e não pode ser removida.
         * O backend ignora `data_inicio` do índice 0, mas esconder o campo evita o
         * usuário digitar uma data que silenciosamente não faz nada.
         */
        function renumerarFases() {
            const blocos = Array.from(listaFases.children);
            blocos.forEach((bloco, i) => {
                bloco.querySelector('[data-f="ordem"]').textContent =
                    i === 0 ? 'Fase 1 (desde o início)' : 'Fase ' + (i + 1);
                bloco.querySelector('[data-f="wrap-data"]').style.display = i === 0 ? 'none' : '';
                bloco.querySelector('[data-acao="del-fase"]').style.visibility =
                    i === 0 || blocos.length <= 1 ? 'hidden' : '';
            });
        }

        function lerFases() {
            return Array.from(listaFases.children).map((bloco, i) => ({
                data_inicio: i === 0 ? null : (bloco.querySelector('[data-f="data_inicio"]').value || null),
                indice: bloco.querySelector('[data-f="indice"]').value,
                juros_taxa_mensal: num(bloco.querySelector('[data-f="juros_taxa_mensal"]').value),
                juros_composto: bloco.querySelector('[data-f="juros_composto"]').checked,
                juros_indice: bloco.querySelector('[data-f="juros_indice"]').value || null,
                rotulo: bloco.querySelector('[data-f="rotulo-legal"]').textContent || null,
            }));
        }

        function ehPersonalizado() {
            return campoRadio('regime') === 'personalizado';
        }

        function sincronizarVisibilidade() {
            blocoFases.classList.toggle('hidden', !ehPersonalizado());

            // Percentual × valor fixo: só um dos dois inputs fica visível por verba.
            ['sucumbenciais', 'contratados'].forEach((verba) => {
                const tipo = campoRadio('tipo_' + verba) || 'percentual';
                root.querySelectorAll('[data-verba="' + verba + '"]').forEach((el) => {
                    el.classList.toggle('hidden', el.dataset.quandoTipo !== tipo);
                });
            });

            root.querySelectorAll('[data-regime-opt]').forEach((label) => {
                const ativo = label.dataset.regimeOpt === campoRadio('regime');
                label.style.borderColor = ativo ? '#1f2937' : 'var(--ui-border)';
                label.style.backgroundColor = ativo ? 'var(--ui-surface-muted)' : 'var(--ui-surface)';
            });
        }

        // ─── Payload ──────────────────────────────────────────────────────────
        function payload() {
            const personalizado = ehPersonalizado();
            return {
                titulo: campo('titulo'),
                parte_autora: campo('parte_autora') || null,
                parte_re: campo('parte_re') || null,
                numero_processo: campo('numero_processo') || null,
                cliente_id: campo('cliente_id') ? parseInt(campo('cliente_id'), 10) : null,
                valor_causa_base_cents: 0,
                regime: campoRadio('regime') || 'taxa_legal',
                data_correcao: campo('data_correcao') || null,
                // Fora do personalizado o índice é ditado pelo próprio regime —
                // mandar um valor aqui só confundiria a leitura da memória.
                indice_correcao: personalizado ? (campo('indice_correcao') || 'ipca') : null,
                fases: personalizado ? lerFases() : null,
                juros_taxa_mensal: num(campo('juros_taxa_mensal') || 1),
                juros_composto: !!campo('juros_composto'),
                multa_pct: num(campo('multa_pct')),
                multa_sobre_juros: !!campo('multa_sobre_juros'),
                honorarios_sobre_multa: !!campo('honorarios_sobre_multa'),
                tipo_sucumbenciais: campoRadio('tipo_sucumbenciais') || 'percentual',
                tipo_contratados: campoRadio('tipo_contratados') || 'percentual',
                pct_sucumbenciais: num(campo('pct_sucumbenciais')),
                pct_contratados: num(campo('pct_contratados')),
                sucumbenciais_fixo_cents: moedaCents('sucumbenciais_fixo_cents'),
                contratados_fixo_cents: moedaCents('contratados_fixo_cents'),
                lancamentos: lerLancamentos(),
            };
        }

        // ─── Render da memória ────────────────────────────────────────────────
        function linhaDl(rotulo, valor, forte) {
            const peso = forte ? 'font-bold text-gray-900' : 'text-gray-700';
            return '<div class="flex items-baseline justify-between gap-2">'
                + '<dt class="text-sm text-gray-500">' + rotulo + '</dt>'
                + '<dd class="' + peso + ' font-mono text-sm">' + valor + '</dd>'
                + '</div>';
        }

        /**
         * PDF e planilha só liberam com cálculo de verdade na tela.
         *
         * Não exigimos que o cálculo esteja SALVO: o export monta o documento a
         * partir do payload enviado, não do banco, então um cálculo preenchido e
         * ainda não salvo exporta os números certos. O que não pode é baixar
         * documento vazio — e nem baixar durante o recálculo, quando a memória
         * na tela ainda é a do estado anterior.
         */
        function podeExportar() {
            if (calculando || !memoria) return false;
            const linhas = memoria.linhas || [];
            if (linhas.length === 0) return false;

            // Uma linha só existe de fato se tiver valor; lançamento em branco
            // (recém-adicionado) não conta.
            return linhas.some((l) => Math.abs(parseInt(l.valor_original_cents || 0, 10)) > 0);
        }

        function atualizarBotoesExport() {
            const liberado = podeExportar();
            root.querySelectorAll('[data-acao="exportar-pdf"], [data-acao="exportar-excel"]').forEach((b) => {
                b.disabled = !liberado;
                b.style.opacity = liberado ? '' : '0.45';
                b.style.cursor = liberado ? '' : 'not-allowed';
                b.title = liberado ? '' : 'Informe ao menos um lançamento com valor para exportar.';
            });
        }

        function renderMemoria() {
            const el = (sel) => root.querySelector('[data-el="' + sel + '"]');
            const m = memoria;

            atualizarBotoesExport();

            if (!m) {
                el('totais').innerHTML = '<p class="text-sm text-gray-400">Preencha um lançamento com valor e data para ver o cálculo.</p>';
                el('honorarios').innerHTML = '';
                el('linhas').innerHTML = '';
                el('regime-label').textContent = '';
                el('avisos').classList.add('hidden');
                return;
            }

            el('regime-label').textContent = (m.regime_label || '') + (m.base_legal ? ' — ' + m.base_legal : '');

            el('totais').innerHTML = [
                linhaDl('Débitos (c/ juros)', formatarBRL(m.total_debitos_cents)),
                linhaDl('Créditos (c/ juros)', '−' + formatarBRL(m.total_creditos_cents)),
                linhaDl('Juros', formatarBRL(m.juros_total_cents)),
                linhaDl('Principal atualizado', formatarBRL(m.principal_atualizado_cents), true),
                linhaDl('Multa', formatarBRL(m.multa_cents)),
                linhaDl('Custas e despesas', formatarBRL(m.total_custas_cents)),
                '<div class="pt-2 mt-1 border-t border-gray-200">'
                    + linhaDl('TOTAL GERAL', formatarBRL(m.total_geral_cents), true) + '</div>',
            ].join('');

            el('honorarios').innerHTML = [
                linhaDl('Sucumbenciais', formatarBRL(m.sucumbenciais_cents)),
                linhaDl('Contratados', formatarBRL(m.contratados_cents)),
            ].join('');

            // Avisos: índice defasado, vigência da Taxa Legal, falha de índice.
            const avisos = [];
            if (m.defasado) {
                avisos.push(['#b45309', 'Índice ainda não publicado para o mês-alvo — corrigido até ' + (m.corrigido_ate || '—') + '.']);
            }
            (m.avisos || []).forEach((a) => avisos.push(['#b45309', a]));
            if (m.erro) avisos.push(['#dc2626', m.erro]);

            const caixaAvisos = el('avisos');
            if (avisos.length) {
                caixaAvisos.innerHTML = avisos.map(function (a) {
                    return '<p class="text-sm" style="color: ' + a[0] + '">' + a[1] + '</p>';
                }).join('');
                caixaAvisos.classList.remove('hidden');
            } else {
                caixaAvisos.classList.add('hidden');
            }

            el('linhas').innerHTML = (m.linhas || []).map(function (l) {
                const desc = l.descricao || '(sem descrição)';
                const meta = [l.indice_label, l.data ? l.data.split('-').reverse().join('/') : null]
                    .filter(Boolean).join(' · ');
                return '<tr>'
                    + '<td class="px-2 py-1.5"><span class="block text-gray-800">' + desc + '</span>'
                    + '<span class="block text-sm text-gray-400">' + meta + '</span></td>'
                    + '<td class="px-2 py-1.5 text-right font-mono">' + formatarBRL(l.valor_corrigido_cents) + '</td>'
                    + '<td class="px-2 py-1.5 text-right font-mono">' + formatarBRL(l.juros_cents) + '</td>'
                    + '</tr>';
            }).join('');
        }

        // ─── Prévia ao vivo ───────────────────────────────────────────────────
        let timer = null;
        let requisicaoAtual = 0;
        let calculando = false;

        function agendarRecalculo() {
            // Todo gesto do usuário passa por aqui — é o ponto único para guardar o rascunho.
            guardarRascunho();
            sincronizarVisibilidade();
            clearTimeout(timer);
            timer = setTimeout(recalcular, 400);
        }

        async function recalcular() {
            const indicador = root.querySelector('[data-el="calculando"]');
            if (indicador) indicador.classList.remove('hidden');
            // Trava o export enquanto a memória na tela está desatualizada — sem
            // isso dá pra baixar o PDF do cálculo ANTERIOR ao que está no form.
            calculando = true;
            atualizarBotoesExport();
            // Guarda contra resposta fora de ordem: só a última requisição pinta a tela.
            const meu = ++requisicaoAtual;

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
                    memoria = data.memoria || null;
                    esconderErro();
                    renderMemoria();
                } else if (resp.status === 422) {
                    const data = await resp.json().catch(() => ({}));
                    mostrarErrosValidacao(data.errors || {});
                } else if (resp.status === 419) {
                    mostrarErro('Sua sessão expirou. Recarregue a página e tente novamente.');
                } else {
                    mostrarErro('Não foi possível calcular agora. Tente novamente em instantes.');
                }
            } catch (e) {
                if (meu === requisicaoAtual) mostrarErro('Falha de rede ao calcular.');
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
            const msgs = Object.values(errors).flat();
            mostrarErro(msgs.length ? msgs.join(' ') : 'Há campos a corrigir antes de calcular.');
        }

        function esconderErro() {
            caixaErros.classList.add('hidden');
            caixaErros.textContent = '';
        }

        // ─── Salvar e exportar ────────────────────────────────────────────────
        async function salvar() {
            const url = idSalvo
                ? '/app/atualizacao-judicial/' + idSalvo
                : '/app/atualizacao-judicial';
            const corpo = payload();
            if (idSalvo) corpo._method = 'PUT';

            try {
                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf(),
                    },
                    body: JSON.stringify(corpo),
                });

                if (resp.status === 422) {
                    const data = await resp.json().catch(() => ({}));
                    mostrarErrosValidacao(data.errors || {});
                    return;
                }
                if (!resp.ok) {
                    mostrarErro('Não foi possível salvar. Tente novamente.');
                    return;
                }

                const data = await resp.json();
                apagarRascunho();
                if (data.redirect) {
                    if (window.spaNavigate) window.spaNavigate(data.redirect);
                    else window.location.href = data.redirect;
                }
            } catch (e) {
                mostrarErro('Falha de rede ao salvar.');
            }
        }

        async function exportar(formato) {
            // Guarda também aqui: o botão desabilitado é a defesa visual, esta é a
            // funcional (teclado, script, clique durante recálculo).
            if (!podeExportar()) {
                mostrarErro('Informe ao menos um lançamento com valor antes de exportar.');
                return;
            }

            const url = formato === 'pdf' ? root.dataset.urlPdf : root.dataset.urlExcel;
            try {
                const resp = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf(),
                    },
                    body: JSON.stringify(payload()),
                });

                if (!resp.ok) {
                    mostrarErro('Não foi possível gerar o arquivo. Tente novamente.');
                    return;
                }

                const blob = await resp.blob();
                const href = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = href;
                a.download = 'atualizacao-judicial.' + (formato === 'pdf' ? 'pdf' : 'xlsx');
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(href);
            } catch (e) {
                mostrarErro('Falha de rede ao exportar.');
            }
        }

        /**
         * Aplica um preset de sentença: troca para o regime personalizado e
         * preenche a timeline com os marcos legais vindos do backend
         * (PresetSentenca é a fonte única das datas — nunca hardcodar aqui).
         */
        function aplicarPreset(chave) {
            const modelo = presets[chave];
            if (!modelo || !modelo.length) return;

            const temEdicao = listaFases.children.length > 0 && root.dataset.fasesTocadas === '1';
            if (temEdicao && !window.confirm('Substituir as fases atuais pelo preset?')) return;

            const radio = root.querySelector('[data-campo="regime"][value="personalizado"]');
            if (radio) radio.checked = true;

            listaFases.innerHTML = '';
            modelo.forEach((f, i) => addFase({
                data_inicio: i === 0 ? '' : (f.data_inicio || ''),
                indice: f.indice,
                juros_taxa_mensal: f.juros_taxa_mensal,
                juros_composto: f.juros_composto,
                juros_indice: f.juros_indice,
                rotulo: f.rotulo,
            }));

            root.dataset.fasesTocadas = '0';
            agendarRecalculo();
        }

        // ─── Listeners (delegação a partir do container) ──────────────────────
        root.addEventListener('input', (e) => {
            const alvo = e.target;

            if (alvo.matches('[data-moeda], [data-l="valor"]')) {
                const cents = centsDoInput(alvo.value);
                alvo.dataset.cents = String(cents);
                alvo.value = cents ? displayCents(cents) : '';
            } else if (alvo.matches('[data-campo^="pct_"], [data-campo="multa_pct"], [data-f="juros_taxa_mensal"]')) {
                alvo.value = limparPct(alvo.value);
            }

            if (alvo.closest('[data-lista="fases"]')) root.dataset.fasesTocadas = '1';

            agendarRecalculo();
        });

        root.addEventListener('change', (e) => {
            if (e.target.matches('[data-l="tipo"]')) atualizarEstadoLinhas();
            if (e.target.closest('[data-lista="fases"]')) root.dataset.fasesTocadas = '1';
            agendarRecalculo();
        });

        root.addEventListener('click', (e) => {
            const botao = e.target.closest('[data-acao], [data-preset]');
            if (!botao) return;

            if (botao.dataset.preset) {
                e.preventDefault();
                aplicarPreset(botao.dataset.preset);
                return;
            }

            switch (botao.dataset.acao) {
                case 'add-lancamento':
                    addLancamento();
                    agendarRecalculo();
                    break;
                case 'del-lancamento':
                    if (listaLancamentos.querySelectorAll('tr').length > 1) {
                        botao.closest('tr').remove();
                        atualizarEstadoLinhas();
                        agendarRecalculo();
                    }
                    break;
                case 'add-fase':
                    addFase();
                    root.dataset.fasesTocadas = '1';
                    agendarRecalculo();
                    break;
                case 'del-fase': {
                    const bloco = botao.closest('[data-fase]');
                    // A 1ª fase é a âncora aberta do regime — renumerarFases() já
                    // esconde o botão dela, mas o índice é a guarda de verdade.
                    const indice = bloco ? Array.from(listaFases.children).indexOf(bloco) : -1;
                    if (bloco && indice > 0 && listaFases.children.length > 1) {
                        bloco.remove();
                        renumerarFases();
                        root.dataset.fasesTocadas = '1';
                        agendarRecalculo();
                    }
                    break;
                }
                case 'salvar':
                    e.preventDefault();
                    salvar();
                    break;
                case 'exportar-pdf':
                    exportar('pdf');
                    break;
                case 'exportar-excel':
                    exportar('excel');
                    break;
                case 'descartar-rascunho':
                    apagarRascunho();
                    window.location.reload();
                    break;
            }
        });

        // ─── Boot ─────────────────────────────────────────────────────────────
        if (estado.lancamentos && estado.lancamentos.length) {
            estado.lancamentos.forEach(addLancamento);
        } else {
            addLancamento();
        }

        if (estado.fases && estado.fases.length) {
            estado.fases.forEach((f, i) => addFase({
                data_inicio: i === 0 ? '' : (f.data_inicio || ''),
                indice: f.indice,
                juros_taxa_mensal: f.juros_taxa_mensal,
                juros_composto: f.juros_composto,
                juros_indice: f.juros_indice,
                rotulo: f.rotulo,
            }));
        } else {
            // Semeia a 1ª fase pelos campos escalares — continuidade visual com o
            // regime simples quando o usuário troca para "personalizado".
            addFase({
                indice: estado.indice_correcao || 'ipca',
                juros_taxa_mensal: estado.juros_taxa_mensal || '1',
                juros_composto: estado.juros_composto,
            });
        }
        root.dataset.fasesTocadas = '0';

        sincronizarVisibilidade();
        renderMemoria();

        if (rascunhoRestaurado) {
            // Avisa em vez de restaurar calado: num cálculo salvo, o rascunho pode estar à frente
            // da versão do servidor, e a pessoa precisa saber que ainda não salvou.
            const aviso = document.createElement('div');
            aviso.className = 'mb-4 rounded border px-4 py-2 text-sm flex flex-wrap items-center justify-between gap-2';
            aviso.style.borderColor = 'var(--ui-border)';
            aviso.style.backgroundColor = 'var(--ui-surface-muted)';
            aviso.innerHTML = '<span>Recuperamos o que você tinha preenchido e ainda não salvou.</span>'
                + '<button type="button" data-acao="descartar-rascunho" class="text-sm underline text-gray-600">'
                + 'Descartar e começar de novo</button>';
            caixaErros.parentNode.insertBefore(aviso, caixaErros);
        }

        if (idSalvo || rascunhoRestaurado) recalcular();
    };

    // Primeira carga (hit direto na URL): o SPA só chama o init nas navegações.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initAtualizacaoJudicial);
    } else {
        window.initAtualizacaoJudicial();
    }
})();

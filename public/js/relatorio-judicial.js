(function () {
    'use strict';
    const moeda = valor => Number(valor).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const escape = texto => String(texto ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
    window.initRelatorioJudicial = function () {
        const raiz = document.getElementById('judicial-page');
        if (!raiz || raiz._judicialAtivo) return;
        raiz._judicialAtivo = true;
        raiz.dataset.bound = '1';
        const dados = JSON.parse(raiz.querySelector('#judicial-catalogo').textContent);
        const form = raiz.querySelector('#judicial-form');
        const porId = id => raiz.querySelector('#' + id);
        let ufs = new Set(), oferta = null, comprando = false, encerrado = false, timer, leitura = null, pedidoAtual = null, aba = 'ambos';
        const eventos = new AbortController();
        const ouvir = (el, nome, fn) => el.addEventListener(nome, fn, { signal: eventos.signal });
        const classe = () => form.elements.classe.value;
        const documento = () => form.elements.documento.value.toUpperCase().replace(/[^0-9A-Z]/g, '');
        // 11 dígitos é CPF e 14 é CNPJ. Documento vazio ou incompleto NÃO é PJ: é natureza
        // indefinida, e nela o mapa mostra as duas — antes caía em PJ sem dizer nada na tela.
        const pessoaDoDoc = () => { const n = documento(); return n.length === 11 ? 'PF' : n.length === 14 ? 'PJ' : null; };
        const visao = () => pessoaDoDoc() || aba;
        const rotuloPessoa = alvo => alvo === 'PF' ? 'CPF' : alvo === 'PJ' ? 'CNPJ' : 'CPF ou CNPJ';
        const marcaPessoas = pessoas => pessoas.length === 2 ? 'CPF e CNPJ' : pessoas[0] === 'PF' ? 'só CPF' : 'só CNPJ';
        const esferas = () => Array.from(form.querySelectorAll('[name="esferas"]:checked')).map(el => el.value);
        const guardar = () => {
            if (encerrado) return;
            // Rascunho preso à entrada de histórico e à conta/ator. Nunca em localStorage.
            try { history.replaceState(Object.assign({}, history.state, { oficialdataJudicial: {
                contexto: raiz.dataset.judicialContexto, campos: Object.fromEntries(new FormData(form)),
                esferas: esferas(), ufs: Array.from(ufs), aba, oferta, pedidoId: pedidoAtual
            } }), '', location.href); } catch (_) { /* Histórico indisponível. */ }
        };
        const noEscopo = f => (classe() === 'aprofundado' || f.tipo === (classe() === 'certidoes' ? 'certidoes' : 'processos')) && esferas().includes(f.esfera);
        // Em "Ambos" a mesma chave chega pelas duas listas: uma entrada por chave, guardando quem
        // ela atende, porque é disso que o mapa e a prévia precisam. A aba não entra no orçamento:
        // preço e compra continuam saindo do documento digitado.
        const fontes = () => {
            const alvo = visao();
            if (alvo !== 'ambos') return dados.fontes[alvo].filter(noEscopo).map(f => ({ ...f, pessoas: [alvo] }));
            const unicas = new Map();
            ['PF', 'PJ'].forEach(p => dados.fontes[p].filter(noEscopo).forEach(f => {
                const anterior = unicas.get(f.chave);
                unicas.set(f.chave, anterior
                    ? { ...anterior, ufs: Array.from(new Set(anterior.ufs.concat(f.ufs))), pessoas: anterior.pessoas.concat(p) }
                    : { ...f, pessoas: [p] });
            }));
            return Array.from(unicas.values());
        };
        const sincronizarAbas = () => {
            const travada = pessoaDoDoc(), alvo = visao();
            form.querySelectorAll('[data-judicial-aba]').forEach(el => {
                el.setAttribute('aria-pressed', String(el.dataset.judicialAba === alvo));
                el.disabled = travada !== null;
            });
            porId('judicial-legenda-tem').textContent = `Com fonte para ${rotuloPessoa(alvo)}`;
            porId('judicial-aba-nota').textContent = travada
                ? `Documento informado: o mapa está restrito a ${rotuloPessoa(travada)}.`
                : 'Sem documento identificado: o mapa mostra as fontes de CPF e de CNPJ. Informe o documento para restringir.';
        };
        const pintar = (mapa, selecionadas, fontesMapa) => {
            mapa.querySelectorAll('[data-mapa-uf]').forEach(el => {
                const uf = el.dataset.mapaUf, qtd = fontesMapa.filter(f => f.ufs.includes(uf)).length;
                el.dataset.categoria = qtd ? 'processos' : 'sem';
                el.setAttribute('aria-checked', String(selecionadas.has(uf)));
                el.setAttribute('aria-label', `${uf}: ${qtd} fontes estaduais ou regionais${selecionadas.has(uf) ? ', selecionado' : ''}`);
            });
            mapa.querySelectorAll('[data-mapa-rotulo]').forEach(el => {
                const uf = el.dataset.mapaRotulo;
                el.dataset.categoria = fontesMapa.some(f => f.ufs.includes(uf)) ? 'processos' : 'sem';
                el.classList.toggle('rel-mapa__rotulo--selecionado', selecionadas.has(uf));
            });
        };
        const atualizar = () => {
            const lista = fontes(), selecionadas = lista.filter(f => !f.ufs.length || f.ufs.some(uf => ufs.has(uf)));
            pintar(form.querySelector('[data-judicial-mapa]'), ufs, lista);
            form.querySelectorAll('[data-judicial-uf]').forEach(el => el.setAttribute('aria-pressed', String(ufs.has(el.dataset.judicialUf))));
            const semFonte = Array.from(ufs).filter(uf => !lista.some(f => f.ufs.includes(uf)));
            sincronizarAbas();
            porId('judicial-selecao-resumo').textContent = `${ufs.size} UFs selecionadas · ${selecionadas.length} fontes candidatas para ${rotuloPessoa(visao())}.` + (semFonte.length ? ` Sem fonte estadual ou regional: ${semFonte.join(', ')}.` : '');
            porId('judicial-fontes-previa').innerHTML = selecionadas.map(f => `<div class="judicial-fonte"><strong>${escape(f.nome)}</strong>${visao() === 'ambos' ? `<em class="judicial-fonte-pessoas">${escape(marcaPessoas(f.pessoas))}</em>` : ''}<span>${escape(f.ufs.length ? f.ufs.join(', ') : 'Escopo próprio, independente de UF')}</span><p>${escape(f.limite)}</p></div>`).join('') || '<p>Selecione estados e esferas para ver as fontes candidatas.</p>';
        };
        const invalidar = () => {
            oferta = null; leitura?.abort();
            porId('judicial-revisao').hidden = true;
            porId('judicial-aceite').checked = false;
            porId('judicial-contratar').disabled = true;
            porId('judicial-compra-feedback').textContent = '';
            guardar();
        };
        const selecionar = uf => { if (comprando) return; ufs.has(uf) ? ufs.delete(uf) : ufs.add(uf); invalidar(); atualizar(); };
        ouvir(form, 'input', () => { invalidar(); atualizar(); });
        ouvir(form, 'change', () => { invalidar(); atualizar(); });
        ouvir(form.querySelector('[data-judicial-todas]'), 'click', () => { ufs = new Set(dados.ufs); invalidar(); atualizar(); });
        ouvir(form.querySelector('[data-judicial-limpar]'), 'click', () => { ufs.clear(); invalidar(); atualizar(); });
        ouvir(form, 'click', e => {
            const alvoAba = e.target.closest('[data-judicial-aba]');
            // Trocar de aba só repinta o mapa: não mexe no orçamento já calculado.
            if (alvoAba) { if (!alvoAba.disabled) { aba = alvoAba.dataset.judicialAba; atualizar(); } return; }
            const el = e.target.closest('[data-mapa-uf], [data-mapa-rotulo], [data-judicial-uf]');
            if (el) selecionar(el.dataset.mapaUf || el.dataset.mapaRotulo || el.dataset.judicialUf);
        });
        ouvir(form, 'keydown', e => {
            const el = e.target.closest('[data-mapa-uf]');
            if (el && [' ', 'Enter'].includes(e.key)) { e.preventDefault(); selecionar(el.dataset.mapaUf); }
        });
        async function request(url, corpo, signal) {
            const res = await fetch(url, { method: corpo ? 'POST' : 'GET', credentials: 'same-origin', signal,
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: corpo ? JSON.stringify(corpo) : undefined });
            const json = await res.json();
            if (!res.ok || json.success === false) throw new Error(Object.values(json.errors || {}).flat()[0] || json.error || json.message || 'Não foi possível concluir. Tente novamente.');
            return json;
        }
        ouvir(form, 'submit', async e => {
            e.preventDefault(); invalidar();
            const feedback = porId('judicial-feedback');
            if (!ufs.size || !esferas().length) { feedback.textContent = 'Selecione ao menos uma UF e uma esfera.'; return; }
            const corpo = Object.fromEntries(new FormData(form));
            Object.keys(corpo).forEach(k => { if (!corpo[k]) delete corpo[k]; });
            corpo.documento = documento(); corpo.ufs = Array.from(ufs).sort(); corpo.esferas = esferas();
            leitura = new AbortController(); const atual = leitura;
            feedback.textContent = 'Conferindo cobertura e orçamento…';
            try {
                const json = await request('/app/relatorios/judicial/orcamento', corpo, atual.signal);
                if (encerrado || atual !== leitura) return;
                oferta = json.orcamento; guardar();
                mostrarOferta();
                feedback.textContent = oferta.fontes.length ? 'Orçamento pronto. Revise as fontes antes de confirmar.' : 'Nenhuma fonte aplicável; ajuste a seleção ou os dados.';
                porId('judicial-revisao').scrollIntoView({ block: 'start', behavior: 'smooth' });
            } catch (err) { if (err.name !== 'AbortError') feedback.textContent = err.message; }
        });
        function mostrarOferta() {
                porId('judicial-orcamento').innerHTML = `<h3>${escape(oferta.nome)}</h3><p>UFs: ${escape(oferta.ufs.join(', '))} · Esferas: ${escape(oferta.esferas.map(s => dados.esferas[s]).join(', '))}</p><div class="judicial-precos">${oferta.preco.servico > 0 ? `<span>Serviço <strong>${moeda(oferta.preco.servico)}</strong></span>` : ''}<span>Fontes <strong>${moeda(oferta.preco.fontes)}</strong></span><span>Total <strong>${moeda(oferta.preco.total)}</strong></span></div><p>${escape(oferta.regra)}</p><details open><summary>${oferta.fontes.length} fontes no orçamento</summary>${oferta.fontes.map(f => `<div class="judicial-fonte"><strong>${escape(f.nome)} · ${moeda(f.preco)}</strong><p>${escape(f.limite)}</p></div>`).join('')}</details><details ${oferta.excluidas.length ? 'open' : ''}><summary>${oferta.excluidas.length} fontes sem os requisitos, fora do preço</summary>${oferta.excluidas.map(f => `<div class="judicial-fonte"><strong>${escape(f.nome)}</strong><p>${escape(f.detalhe)}</p></div>`).join('')}</details>`;
                porId('judicial-revisao').hidden = false;
        }
        ouvir(porId('judicial-aceite'), 'change', () => { porId('judicial-contratar').disabled = comprando || !oferta?.fontes.length || !porId('judicial-aceite').checked; });
        ouvir(porId('judicial-editar'), 'click', () => { invalidar(); form.scrollIntoView({ block: 'start' }); });
        async function acompanhar(id) {
            if (encerrado || !raiz.isConnected) return;
            leitura?.abort(); leitura = new AbortController();
            try {
                const json = await request(`/app/relatorios/judicial/pedidos/${id}`, null, leitura.signal);
                if (encerrado) return;
                mostrarPedido(json.pedido);
            } catch (err) { if (err.name !== 'AbortError') { porId('judicial-andamento').textContent = err.message; timer = setTimeout(() => acompanhar(id), 8000); } }
        }
        function mostrarPedido(pedido) {
            pedidoAtual = pedido.id; guardar();
            const primeiraExibicao = porId('judicial-resultado').hidden;
            form.hidden = true; porId('judicial-revisao').hidden = true; porId('judicial-resultado').hidden = false;
            pintar(porId('judicial-resultado-mapa'), new Set(pedido.judicial.ufs), pedido.judicial.fontes);
            // O mapa de resultado é informativo; não muda um pedido contratado.
            porId('judicial-resultado-mapa').querySelectorAll('[data-mapa-uf]').forEach(el => { el.setAttribute('role', 'img'); el.removeAttribute('tabindex'); el.removeAttribute('aria-checked'); });
            porId('judicial-andamento').innerHTML = `<h3>${escape(pedido.tipo_rotulo || pedido.judicial.nome)}</h3><p>${escape(pedido.rotulo)} · ${escape(pedido.preco_label)}</p>${pedido.erro ? `<p>${escape(pedido.erro)}</p>` : ''}${pedido.cobertura_parcial ? '<p>Entrega parcial: confira as fontes sem conclusão no relatório e nos lotes.</p>' : ''}${pedido.download_url ? `<p><a class="judicial-botao judicial-botao--principal" href="${escape(pedido.download_url)}" target="_blank" rel="noopener">Baixar PDF</a></p>` : ''}`;
            porId('judicial-resultado-fontes').innerHTML = `<p>UFs contratadas: ${escape(pedido.judicial.ufs.join(', '))}. ${pedido.judicial.fontes.length} fontes.</p>${pedido.judicial.fontes.map(f => `<div class="judicial-fonte"><strong>${escape(f.nome)}</strong><p>${escape(f.limite)}</p></div>`).join('')}<div class="judicial-mapa-acoes">${pedido.lotes.map(l => `<a href="${escape(l.url)}" data-link>Ver respostas do lote #${l.id}</a>`).join('')}</div>`;
            clearTimeout(timer);
            if (primeiraExibicao) porId('judicial-resultado').scrollIntoView({ block: 'start' });
            if (pedido.aberto) timer = setTimeout(() => acompanhar(pedido.id), 5000);
        }
        ouvir(porId('judicial-contratar'), 'click', async () => {
            if (comprando || !oferta?.fontes.length || !porId('judicial-aceite').checked) return;
            comprando = true; porId('judicial-contratar').disabled = true;
            form.inert = true; porId('judicial-editar').disabled = true;
            const token = oferta.orcamento_id;
            try {
                const json = await request('/app/relatorios/judicial', { orcamento_id: token, aceite: true });
                if (encerrado) return;
                mostrarPedido(json.pedido);
            } catch (err) {
                if (!encerrado) porId('judicial-compra-feedback').textContent = `${err.message} Ao tentar novamente, a mesma confirmação será reutilizada.`;
            } finally {
                comprando = false; form.inert = false; porId('judicial-editar').disabled = false;
                porId('judicial-contratar').disabled = !oferta?.fontes.length || !porId('judicial-aceite').checked;
            }
        });
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.relatorioJudicial = () => {
            encerrado = true; leitura?.abort(); eventos.abort(); clearTimeout(timer);
            raiz._judicialAtivo = false;
        };
        const salvo = history.state?.oficialdataJudicial;
        if (salvo?.contexto === raiz.dataset.judicialContexto) {
            ufs = new Set((salvo.ufs || []).filter(uf => dados.ufs.includes(uf)));
            aba = ['ambos', 'PF', 'PJ'].includes(salvo.aba) ? salvo.aba : 'ambos';
            Object.entries(salvo.campos || {}).forEach(([nome, valor]) => {
                if (nome === 'esferas') return;
                const campo = form.elements.namedItem(nome);
                if (campo) campo.value = valor;
            });
            form.querySelectorAll('[name="esferas"]').forEach(el => { el.checked = (salvo.esferas || []).includes(el.value); });
            oferta = salvo.oferta; pedidoAtual = salvo.pedidoId;
            if (oferta) mostrarOferta();
        }
        atualizar();
        const pedidoId = new URL(location.href).searchParams.get('pedido') || pedidoAtual;
        if (/^\d+$/.test(pedidoId || '')) acompanhar(pedidoId);
    };
    document.addEventListener('spa:navegou', window.initRelatorioJudicial);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initRelatorioJudicial);
    else window.initRelatorioJudicial();
})();

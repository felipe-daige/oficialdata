(function () {
    'use strict';
    let currentRoot = null;
    function initConsultaLoteDetalhe() {
        const root = document.getElementById('consulta-lote-detalhe-root');
        if (!root || (root === currentRoot && root.dataset.initialized === '1')) return;
        if (window._cleanupFunctions?.consultaLoteDetalhe) window._cleanupFunctions.consultaLoteDetalhe();
        const card = root.querySelector('.rede-oficial');
        if (!card) return;
        currentRoot = root; root.dataset.initialized = '1';
        const disclosure = root.querySelector('#rede-acompanhamento-concluido');
        let rede = {}, alvoId = '', documento = '', fonte = '', signature = '', closed = false;
        let stream = null, pollTimer = null, clock = null, reloadTimer = null, reconnectTimer = null;
        let polling = false, terminalHandled = false, requestVersion = 0, partialTimer = null;
        let entranceFrame = null;
        let fonteEscolhida = false, responseKey = '', responseFailed = false, responseAbort = null;
        const abort = new AbortController();
        const q = selector => card.querySelector(selector);
        const text = (selector, value) => { const el = q(selector); if (el) el.textContent = value || ''; };
        const terminal = () => ['finalizado', 'erro', 'timeout'].includes(rede.status);
        const alvo = () => (rede.alvos || []).find(a => a.id === alvoId);
        const selecionada = () => (alvo()?.fontes || []).find(f => f.chave === fonte);
        const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        function timer() {
            const inicio = Date.parse(rede.iniciado_em), fim = rede.encerrado_em ? Date.parse(rede.encerrado_em) : Date.now();
            if (!Number.isFinite(inicio) || !Number.isFinite(fim)) { text('[data-rede-tempo]', '—'); return; }
            const seconds = Math.max(0, Math.floor((fim - inicio) / 1000));
            const parts = [Math.floor(seconds / 60), seconds % 60];
            text('[data-rede-tempo]', parts.map(n => String(n).padStart(2, '0')).join(':'));
        }
        function draw() {
            if (closed || !root.isConnected) return;
            const map = q('.rede-map'), svg = q('.rede-conexoes');
            if (map.dataset.muitas === 'true') { svg.innerHTML = ''; return; }
            const r = map.getBoundingClientRect(), hub = q('.rede-selo').getBoundingClientRect();
            if (!r.width || !r.height) return;
            const attrs = (el, values) => Object.entries(values).forEach(([key, value]) => {
                if (el.getAttribute(key) !== String(value)) el.setAttribute(key, value);
            });
            const compact = window.matchMedia('(max-width: 520px)').matches;
            const cx = hub.left - r.left + hub.width / 2, cy = hub.top - r.top + hub.height / 2;
            svg.setAttribute('viewBox', `0 0 ${r.width} ${r.height}`);
            const nodes = Array.from(q('.rede-nodes').children);
            // Keep SVG paths mounted: polling, selection and resize must not restart motion.
            if (svg.children.length !== nodes.length || svg.dataset.signature !== signature) {
                svg.dataset.signature = signature;
                svg.innerHTML = nodes.map(() => '<g><ellipse/><path class="lift"/><path data-rede-braco/><circle r="3"/></g>').join('');
            }
            nodes.forEach((node, i) => {
                const n = node.getBoundingClientRect(), x = n.left - r.left + n.width / 2;
                const bottom = n.bottom - r.top;
                const edge = compact ? n.left - r.left - 9 : (i % 2 === 0 ? n.left - r.left - 5 : n.right - r.left + 5);
                const anchorX = compact ? edge : x;
                const y = compact ? n.top - r.top + n.height / 2 : Math.min(r.height - 17, bottom + (i < 2 ? 65 : 25));
                const border = node.querySelector('.rede-source-border');
                attrs(border, {viewBox:`0 0 ${n.width} ${n.height}`});
                attrs(border.firstElementChild, {width:Math.max(0,n.width - 2),height:Math.max(0,n.height - 2)});
                const state = terminal() ? (node.classList.contains('recebida') ? 'recebida' : 'falha') : node.dataset.estado;
                const group = svg.children[i], [shadow, lift, arm, dot] = group.children;
                attrs(shadow, {cx:x, cy:bottom + 8, rx:compact ? 0 : n.width * .38, ry:7});
                attrs(lift, {d:compact ? `M${n.left - r.left} ${y} H${edge}` : `M${x} ${bottom + 4} V${y}`});
                const result = node.dataset.desfecho;
                const color = result === 'erro' ? 'erro' : result === 'indeterminado' || ['em_emissao','aguardando_retorno'].includes(state) ? 'indeterminado' : state;
                attrs(arm, {class:color, d:compact ? `M${anchorX} ${y} C${anchorX} ${cy} ${anchorX} ${cy} ${cx} ${cy}` : `M${x} ${y} C${(x + cx) / 2} ${y} ${(x + cx) / 2} ${cy} ${cx} ${cy}`});
                attrs(dot, {cx:anchorX, cy:y});
            });
        }
        function inspect() {
            const f = selecionada();
            text('[data-rede-fonte-nome]', f?.nome || 'Selecione uma fonte');
            text('[data-rede-fonte-estado]', f?.label || '');
            let explain = f?.estado === 'recebida' ? 'A consulta desta fonte foi concluída. A resposta e os comprovantes disponíveis aparecem abaixo.'
                : f?.estado === 'falha' ? 'Esta fonte não concluiu a consulta. O resultado consolidado informa o tratamento e os valores devolvidos quando aplicável.'
                : f?.estado === 'aguardando_retorno' ? 'A origem não respondeu. O sistema fará novas tentativas automaticamente; acompanhe o tratamento do valor reservado no resultado.'
                : f?.estado === 'em_emissao' ? 'O pedido foi recebido, mas o documento ainda está em emissão na origem. Acompanhe os marcos na resposta preservada.'
                : f?.estado === 'nao_aplicada' ? 'Esta fonte não se aplica a este alvo e não foi cobrada.'
                : f?.estado === 'processando' ? 'Aguardamos a resposta da origem. O tempo depende da fonte; você pode continuar trabalhando.'
                : 'Aguardando execução. A numeração é a ordem registrada pelo motor para este alvo; outros alvos podem rodar em paralelo.';
            if (f?.estado === 'recebida' && f.desfecho === 'indeterminado') explain = 'A origem respondeu, mas o resultado ficou indeterminado. Consulte a resposta para conferir os motivos.';
            if (f?.estado === 'recebida' && f.desfecho === 'erro') explain = 'A origem respondeu com erro nos dados do alvo. Consulte a resposta preservada para identificar o motivo.';
            if (f?.aviso && f.estado === 'processando') explain += ' ' + f.aviso;
            if (f?.ressalva) explain += ' ' + f.ressalva;
            text('[data-rede-explicacao]', explain);
            const btn = q('[data-rede-resposta]');
            btn.hidden = !responseFailed;
            btn.disabled = !f?.disponivel || !(f?.resultado_id || alvo()?.resultado_id);
            btn.textContent = 'Tentar abrir resposta novamente';
        }
        function render() {
            if (closed || !root.isConnected) return;
            const alvos = rede.alvos || [];
            if (!alvos.some(a => a.id === alvoId)) {
                alvoId = (alvos.find(a => a.documento && a.documento === documento) || alvos[0])?.id || '';
            }
            const a = alvo(), fontes = a?.fontes || [];
            documento = a?.documento || documento;
            if (!fonteEscolhida) {
                const disponiveis = fontes.filter(f => f.disponivel);
                const recente = disponiveis.reduce((last, f) => !last || (f.em || '') >= (last.em || '') ? f : last, null);
                if (recente) fonte = recente.chave;
            }
            if (!fontes.some(f => f.chave === fonte)) fonte = (fontes.find(f => f.estado === 'processando') || fontes[0])?.chave || '';
            const recebidas = fontes.filter(f => f.estado === 'recebida').length;
            const borda = q('[data-rede-borda]');
            const entregues = fontes.length ? recebidas / fontes.length * 100 : 0;
            borda.setAttribute('stroke-dasharray', `${entregues} 100`);
            const parcial = fontes.some(f => ['falha', 'em_emissao', 'aguardando_retorno'].includes(f.estado));
            text('[data-rede-status]', terminal() ? (rede.status === 'erro' || rede.status === 'timeout' ? 'Consulta não concluída' : parcial ? 'Consulta encerrada · conclusão parcial' : 'Consulta concluída') : rede.status === 'pendente' ? 'Aguardando execução' : 'Consultando fontes');
            text('[data-rede-identidade]', a?.nome || 'Alvos da consulta');
            text('[data-rede-documento]', `${a?.documento || ''} · ${rede.total_alvos || alvos.length} alvo(s) no lote`);
            text('[data-rede-alvo-nome]', a?.nome || 'Aguardando identificação');
            text('[data-rede-alvo-documento]', a?.documento || '');
            text('[data-rede-alvos-total]', `${alvos.length} alvo(s) disponível(is) · Explorar ↓`);
            text('[data-rede-contagem]', `${recebidas} de ${fontes.length} respostas preservadas`);
            text('[data-rede-mensagem]', terminal() ? (rede.status === 'finalizado' ? 'Consulta concluída. Confira os resultados.' : 'Consulta encerrada. Confira os resultados disponíveis.') : recebidas ? 'Confira as respostas já disponíveis.' : 'O andamento das fontes aparece nesta rede.');
            text('[data-rede-ordem]', fontes.some(f => f.ordem) ? 'Ordem por alvo' : 'Preparando fontes');
            const select = q('#rede-alvo-select');
            const opts = alvos.map(a => `<option value="${esc(a.id)}">${esc(a.nome)} · ${esc(a.documento)}</option>`).join('');
            if (select.innerHTML !== opts) select.innerHTML = opts;
            select.value = alvoId;
            const pagina = Math.floor(Math.max(0,fontes.findIndex(f => f.chave === fonte)) / 6);
            const visiveis = fontes.slice(pagina * 6, pagina * 6 + 6);
            const nextSignature = `${alvoId}:${pagina}:${fontes.map(f => f.chave).join(',')}`;
            q('.rede-map-nav').hidden = fontes.length <= 6;
            q('[data-rede-anterior]').disabled = pagina === 0;
            q('[data-rede-proxima]').disabled = (pagina + 1) * 6 >= fontes.length;
            text('[data-rede-pagina]', `${pagina * 6 + 1}–${Math.min(fontes.length,(pagina + 1) * 6)} de ${fontes.length} fontes`);
            if (signature !== nextSignature) {
                signature = nextSignature;
                const marca = f => f.marca?.logo
                    ? `<span class="rede-mark rede-mark-imagem" style="background-color:${esc(f.marca.logo_fundo || '#ffffff')} !important" aria-hidden="true"><img src="/${esc(f.marca.logo.replace(/^\//, ''))}" alt=""></span>`
                    : `<span class="rede-mark" aria-hidden="true">${esc(f.sigla)}</span>`;
                const item = (f, tray) => `<button type="button" class="${tray ? 'rede-tray-source' : 'rede-node'}" data-fonte="${esc(f.chave)}" aria-controls="rede-fonte-detalhe"><span class="${tray ? 'rede-marker' : 'rede-number'}" data-numero></span>${tray ? '' : `<svg class="rede-source-border" aria-hidden="true"><rect x="1" y="1" rx="12" pathLength="100"/></svg><span class="rede-outcome" aria-hidden="true"></span>`}${marca(f)}<span><strong>${esc(f.nome)}</strong><small></small></span></button>`;
                q('.rede-nodes').innerHTML = visiveis.map(f => item(f, false)).join('');
                q('.rede-tray-items').innerHTML = fontes.map(f => item(f, true)).join('');
            }
            const map = q('.rede-map'); map.dataset.muitas = 'false';
            const mobile = window.matchMedia('(max-width: 520px)').matches;
            const positions = mobile ? [[20,15],[80,17],[80,40],[80,87],[20,87],[20,40]] : [[22,16],[76,20],[87,49],[73,84],[24,87],[11,48]];
            card.querySelectorAll('[data-fonte]').forEach(btn => {
                const f = fontes.find(f => f.chave === btn.dataset.fonte);
                btn.className = (btn.classList.contains('rede-node') ? 'rede-node ' : 'rede-tray-source ') + f.estado;
                btn.dataset.estado = f.estado;
                btn.dataset.desfecho = f.desfecho || (f.estado === 'recebida' ? 'sucesso' : f.estado === 'falha' ? 'erro' : '');
                const icon = btn.querySelector('.rede-outcome');
                if (icon) icon.textContent = f.estado === 'processando' ? '↻' : ['em_emissao','aguardando_retorno'].includes(f.estado) ? '…' : btn.dataset.desfecho === 'sucesso' ? '✓' : btn.dataset.desfecho === 'erro' ? '×' : btn.dataset.desfecho === 'indeterminado' ? '?' : '';
                btn.setAttribute('aria-pressed', String(f.chave === fonte));
                btn.setAttribute('aria-label', `${f.ordem ? f.ordem + ' · ' : ''}${f.nome}: ${f.label}`);
                btn.querySelector('[data-numero]').textContent = f.ordem ? String(f.ordem).padStart(2, '0') : '·';
                btn.querySelector('small').textContent = f.label;
                if (btn.classList.contains('rede-node')) {
                    const pos = positions[visiveis.indexOf(f) % 6];
                    btn.style.left = pos[0] + '%'; btn.style.top = pos[1] + '%';
                }
            });
            q('.rede-inspect').id = 'rede-fonte-detalhe';
            const events = fontes.filter(f => f.em).sort((a,b) => a.em.localeCompare(b.em));
            q('[data-rede-atividade]').innerHTML = events.length ? events.map(f => `<li><span>${esc(new Date(f.em).toLocaleTimeString('pt-BR'))} · ${esc(f.nome)}</span>${esc(f.label)}</li>`).join('') : '<li>Aguardando a primeira resposta registrada.</li>';
            inspect(); timer(); draw();
            syncResponse();
            if (terminal()) card.classList.remove('rede-entrando');
            if (terminal() && clock) { clearInterval(clock); clock = null; }
        }
        function apply(snapshot) {
            if (!snapshot || closed) return;
            if (snapshot.rede) {
                // Snapshot atrasado do canal anterior não sobrescreve uma reconsulta.
                if (snapshot.rede.tab_id && root.dataset.tabId && snapshot.rede.tab_id !== root.dataset.tabId) return;
                rede = snapshot.rede; render();
            }
            const status = snapshot.rede?.multiuf ? snapshot.rede.status : snapshot.status;
            if (status === 'finalizado' && Number(snapshot.total_resultados || 0) === 0) {
                text('[data-rede-status]', 'Consulta encerrada · aguardando resultados persistidos');
                text('[data-rede-mensagem]', 'Aguardando os resultados ficarem disponíveis.');
                if (stream) { stream.close(); stream = null; }
                clearTimeout(reconnectTimer); if (clock) { clearInterval(clock); clock = null; }
                return;
            }
            if (['finalizado','erro','timeout'].includes(status) && !terminalHandled) {
                terminalHandled = true;
                if (stream) { stream.close(); stream = null; }
                clearTimeout(reconnectTimer);
                if (clock) { clearInterval(clock); clock = null; }
                if (!snapshot.rede) { rede.status = snapshot.status; rede.encerrado_em = new Date().toISOString(); render(); }
                // Atualiza os resultados consolidados existentes, preservando a rede no retorno.
                reloadTimer = setTimeout(() => {
                    if (closed) return;
                    const url = root.dataset.detailUrl || location.pathname;
                    if (window.navigateTo) window.navigateTo(url, {updateHistory:false}); else location.href = url;
                }, 1200);
            }
        }
        async function poll() {
            if (closed || polling || terminalHandled) return;
            polling = true;
            clearTimeout(pollTimer);
            try {
                const response = await fetch(root.dataset.statusUrl, {signal:abort.signal, credentials:'same-origin', headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                const data = await response.json();
                if (closed) return;
                if (response.ok && data.success) apply(data);
                else if ([401,403,404].includes(response.status)) { text('[data-rede-status]', 'Acompanhamento indisponível. Retorne pelo histórico.'); cleanup(); return; }
            } catch (err) { if (!closed) text('[data-rede-status]', 'Reconectando · sua consulta continua em segundo plano'); }
            finally { polling = false; if (!closed && !terminalHandled) pollTimer = setTimeout(poll, 5000); }
        }
        function openStream() {
            if (closed || terminalHandled || !root.dataset.tabId || !root.dataset.streamUrl) return;
            if (stream) stream.close();
            stream = new EventSource(root.dataset.streamUrl + '?tab_id=' + encodeURIComponent(root.dataset.tabId), {withCredentials:true});
            stream.onmessage = event => {
                if (closed) return;
                try { const data = JSON.parse(event.data); if (['finalizado','erro','timeout'].includes(data.status)) poll(); else if (!polling) poll(); } catch (_) { /* heartbeat */ }
            };
            stream.onerror = () => {
                if (stream) stream.close(); stream = null;
                clearTimeout(reconnectTimer);
                if (!closed && !terminalHandled) reconnectTimer = setTimeout(openStream, 5000);
            };
        }
        function clearResponse() {
            if (partialTimer) { clearInterval(partialTimer); partialTimer = null; }
            if (responseAbort) { responseAbort.abort(); responseAbort = null; }
            requestVersion++; responseKey = ''; responseFailed = false;
            q('[data-rede-resposta]').hidden = true;
            const panel = q('[data-rede-resposta-html]');
            panel.hidden = true; panel.innerHTML = ''; panel.removeAttribute('aria-busy');
        }
        function syncResponse() {
            // A conclusão recolhida já tem o resultado completo fora da rede.
            if (disclosure && !disclosure.open) return;
            const f = selecionada(), a = alvo();
            if (!f?.disponivel || !(f.resultado_id || a?.resultado_id)) {
                if (responseKey) clearResponse();
                return;
            }
            const key = JSON.stringify([rede.tab_id, a.resultado_id, f.chave, f.executada, f.em, f.estado, f.desfecho]);
            if (key === responseKey) return;
            clearResponse(); responseKey = key;
            responseDetails();
        }
        async function responseDetails() {
            const f = selecionada(), a = alvo(); if (!f?.disponivel || !(f.resultado_id || a?.resultado_id)) return;
            const version = ++requestVersion, panel = q('[data-rede-resposta-html]');
            responseFailed = false; inspect();
            responseAbort = new AbortController();
            const responseSignal = responseAbort.signal;
            panel.hidden = false; panel.textContent = 'Carregando resposta preservada…'; panel.setAttribute('aria-busy', 'true');
            try {
                const res = await fetch(f.resposta_url || `${root.dataset.redeRespostaBase}?resposta_id=${a.resultado_id}&fonte=${encodeURIComponent(f.chave)}`, {signal:responseSignal, credentials:'same-origin', headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                const data = await res.json(); if (closed || version !== requestVersion) return;
                if (!res.ok || !data.success) throw new Error('resposta');
                panel.innerHTML = data.html; panel.hidden = false;
                panel.querySelectorAll('script').forEach(old => { const fresh = document.createElement('script'); fresh.textContent = old.textContent; old.replaceWith(fresh); });
                partialTimer = window.__comprovanteATempo || null;
            } catch (_) { if (!closed && version === requestVersion) { responseFailed = true; panel.hidden = false; panel.textContent = 'Não foi possível abrir a resposta. Tente novamente.'; } }
            finally { if (!closed && version === requestVersion) { responseAbort = null; panel.removeAttribute('aria-busy'); inspect(); } }
        }
        function onClick(event) {
            const source = event.target.closest('[data-fonte]');
            if (source) { fonteEscolhida = true; fonte = source.dataset.fonte; clearResponse(); render(); }
            if (event.target.closest('[data-rede-abrir-alvos]')) {
                const list = q('#rede-lista-alvos'); list.hidden = !list.hidden;
                q('[data-rede-abrir-alvos]').setAttribute('aria-expanded',String(!list.hidden));
                if (!list.hidden) q('#rede-alvo-select').focus();
            }
            if (event.target.closest('[data-rede-anterior], [data-rede-proxima]')) {
                const fontes = alvo()?.fontes || [], pagina = Math.floor(Math.max(0,fontes.findIndex(f => f.chave === fonte)) / 6);
                const dir = event.target.closest('[data-rede-proxima]') ? 1 : -1;
                fonteEscolhida = true; fonte = fontes[(pagina + dir) * 6]?.chave || fonte; clearResponse(); render();
            }
            if (event.target.closest('[data-rede-resposta]')) responseDetails();
        }
        function onEntranceEnd(event) {
            if (event.animationName === 'rede-entrada') card.classList.remove('rede-entrando');
        }
        function scrollToProcessing() {
            if (terminal() || root.dataset.processingScrollDone === '1') return;
            // O SPA restaura o scroll depois dos inits. Espera a montagem e esse ajuste;
            // histórico, paginação e âncoras preservam a posição escolhida pelo usuário.
            entranceFrame = requestAnimationFrame(() => {
                entranceFrame = requestAnimationFrame(() => {
                    entranceFrame = null;
                    if (closed || !root.isConnected || terminal() || location.hash || window.scrollY > 4) return;
                    const stage = q('.rede-stage');
                    if (!stage || !stage.getBoundingClientRect().height) return;
                    const headers = Array.from(document.querySelectorAll('[data-topbar], .mobile-auth-topbar'));
                    const headerHeight = Math.max(0, ...headers.map(el => el.getBoundingClientRect().height));
                    stage.style.scrollMarginTop = `${headerHeight + 16}px`;
                    root.dataset.processingScrollDone = '1';
                    stage.scrollIntoView({
                        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
                        block: 'start'
                    });
                });
            });
        }
        function onChange(event) { if (event.target.id === 'rede-alvo-select') { alvoId = event.target.value; documento = ''; fonte = ''; fonteEscolhida = false; clearResponse(); render(); } }
        const observer = new ResizeObserver(render);
        function cleanup() {
            closed = true; card.classList.remove('rede-entrando'); card.removeEventListener('animationend',onEntranceEnd); abort.abort(); if (stream) stream.close();
            if (responseAbort) responseAbort.abort();
            if (entranceFrame !== null) cancelAnimationFrame(entranceFrame);
            [pollTimer,reloadTimer,reconnectTimer].forEach(clearTimeout); if (clock) clearInterval(clock);
            if (partialTimer) clearInterval(partialTimer);
            if (disclosure) disclosure.removeEventListener('toggle',render);
            if (currentRoot === root) currentRoot = null;
            observer.disconnect(); card.removeEventListener('click',onClick); card.removeEventListener('change',onChange);
            q('.rede-conexoes').innerHTML = ''; delete root.dataset.initialized;
        }
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaLoteDetalhe = cleanup;
        if (disclosure) disclosure.addEventListener('toggle',render);
        card.addEventListener('click',onClick); card.addEventListener('change',onChange);
        try { rede = JSON.parse(root.dataset.rede || '{}'); } catch (_) {}
        if (['pendente','processando'].includes(root.dataset.status)) {
            rede.status = root.dataset.status; rede.encerrado_em = null;
            if (rede.tab_id !== root.dataset.tabId) { rede.iniciado_em = null; rede.alvos = []; }
        }
        if (!terminal() && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            card.classList.add('rede-entrando'); card.addEventListener('animationend',onEntranceEnd);
        }
        render(); observer.observe(q('.rede-map'));
        scrollToProcessing();
        if (!terminal()) { clock = setInterval(timer,1000); openStream(); poll(); }
        else if (root.dataset.awaitResult === '1') { poll(); }
    }
    window.initConsultaLoteDetalhe = initConsultaLoteDetalhe;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',initConsultaLoteDetalhe,{once:true});
    else initConsultaLoteDetalhe();
})();

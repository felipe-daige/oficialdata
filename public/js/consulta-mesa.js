/* Mesa Editorial: uma resposta por fonte, preservando os nós, formulários e documentos. */
(function () {
    if (window.initConsultaMesa) { window.initConsultaMesa(); return; }
    const mounted = new WeakSet();
    const previewMounted = new WeakSet();
    const previews = new Map();
    const previewObservers = new Map();
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    function previewUrl(link) {
        if (!link) return null;
        try {
            const url = new URL(link.dataset.previewUrl, location.href);
            if (url.origin !== location.origin || !/^\/app\/consulta\/resultado\/\d+\/comprovante\/[a-z0-9_]+$/.test(url.pathname)) return null;
            url.search = '?miniatura=1';
            return url.href;
        } catch { return null; }
    }
    function loadPreview(url) {
        if (!previews.has(url)) {
            if (previews.size >= 24) previews.delete(previews.keys().next().value);
            previews.set(url, fetch(url, {credentials:'same-origin', redirect:'error', signal:AbortSignal.timeout(15000), headers:{Accept:'image/jpeg'}})
                .then(async response => {
                    if (!response.ok || !response.headers.get('content-type')?.startsWith('image/jpeg')) throw new Error('Prévia indisponível');
                    const blob = await response.blob();
                    if (blob.size > 1024 * 1024) throw new Error('Prévia indisponível');
                    return new Promise((resolve, reject) => {
                        const reader = new FileReader(); reader.onload = () => resolve(reader.result); reader.onerror = reject; reader.readAsDataURL(blob);
                    });
                }).catch(() => null));
        }
        return previews.get(url);
    }
    function preparePreview(card) {
        const cover = card.querySelector('.consulta-mesa__document-cover');
        const link = card.querySelector('.consulta-mesa__evidence [data-preview-url]');
        const url = previewUrl(link);
        if (!cover || !url || previewMounted.has(cover)) return;
        previewMounted.add(cover);
        cover.classList.add('consulta-mesa__document-cover--preview');
        cover.removeAttribute('aria-hidden');
        let button = cover.querySelector('button');
        if (!button) {
            button = document.createElement('button'); button.type = 'button';
            button.className = 'consulta-mesa__preview-open';
            button.setAttribute('aria-label', 'Abrir documento: '+(link.dataset.previewNome || 'comprovante'));
            cover.replaceChildren(button);
        }
        button.addEventListener('click', () => link.click());
        if (button.querySelector('img')) return;
        const message = document.createElement('span'); message.className = 'consulta-mesa__preview-message';
        message.textContent = 'Carregando prévia…'; message.setAttribute('role','status');
        button.replaceChildren(message);button.setAttribute('aria-busy','true');
        const start = async () => {
            const src = await loadPreview(url);
            if (!cover.isConnected) return;
            button.removeAttribute('aria-busy');
            if (!src) { message.textContent = 'Prévia indisponível. Abra o documento.'; return; }
            const img = document.createElement('img');img.alt = 'Primeira página de '+(link.dataset.previewNome || 'comprovante');img.decoding = 'async';img.src = src;
            button.replaceChildren(img);
        };
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(entries => {
                if (entries.some(entry => entry.isIntersecting) && !card.hidden && card.closest('.consulta-mesa')?.dataset.mode === 'analise') {
                    observer.disconnect();previewObservers.delete(cover);start();
                }
            }, {rootMargin:'80px'});
            observer.observe(cover);
            previewObservers.set(cover, observer);
        } else if (!card.hidden && card.closest('.consulta-mesa')?.dataset.mode === 'analise') start();
    }
    function init() {
        document.querySelectorAll('.consulta-ficha .consulta-fontes-mosaic').forEach(mosaic => {
            if (mounted.has(mosaic)) return;
            const cards = Array.from(mosaic.querySelectorAll('[data-fonte-chave]'))
                .sort((a, b) => Number(a.style.getPropertyValue('--consulta-mosaic-order')) - Number(b.style.getPropertyValue('--consulta-mosaic-order')));
            if (!cards.length) return;
            mounted.add(mosaic);
            let section = mosaic.closest('.consulta-mesa');
            if (!section) {
                section = document.createElement('section');
                section.className = 'consulta-mesa';
                section.setAttribute('aria-label', 'Análise das fontes');
                section.innerHTML = `<div class="consulta-mesa__modes" role="tablist" aria-label="Vista do resultado"><button type="button" role="tab" data-mode="analise">Mesa de análise</button><button type="button" role="tab" data-mode="panorama">Panorama</button></div><div class="consulta-mesa__workspace"><aside class="consulta-mesa__sidebar"><label class="consulta-mesa__search"><span class="sr-only">Buscar fonte pelo nome ou resultado</span><input type="search" placeholder="Buscar fonte" autocomplete="off"></label><label class="consulta-mesa__mobile"><span class="sr-only">Trocar fonte</span><select aria-label="Fonte em análise"></select></label><nav class="consulta-mesa__index" aria-label="Selecionar fonte"></nav></aside><div class="consulta-mesa__content" role="tabpanel"></div></div><p class="consulta-mesa__empty" role="status" hidden>Nenhuma fonte encontrada. Tente outro nome ou resultado.</p>`;
                mosaic.before(section);
                section.querySelector('.consulta-mesa__content').append(mosaic);
            }
            const page = section.closest('.consulta-resultado');
            const actions = page?.querySelector('.consulta-resultado__acoes-topo') || page?._mesaActions;
            if (actions) page._mesaActions = actions;
            if (actions && (!actions.isConnected || !actions.closest('.consulta-mesa'))) {
                const toolbar = document.createElement('div');
                toolbar.className = 'consulta-mesa__toolbar';
                const modes = section.querySelector('.consulta-mesa__modes');
                modes.before(toolbar);
                toolbar.append(modes, actions);
            }
            const index = section.querySelector('.consulta-mesa__index');
            const mobile = section.querySelector('.consulta-mesa__mobile select');
            // O relatório e as fontes também têm inputs; somente este campo filtra a mesa.
            const search = section.querySelector('.consulta-mesa__search input');
            const pane = section.querySelector('.consulta-mesa__content');
            pane.id = mosaic.closest('[data-resultado-detalhe]').id + '-painel';
            index.replaceChildren(); mobile.replaceChildren();
            const requested = new URLSearchParams(location.search).get('fonte');
            let selected = cards.find(card => card.dataset.fonteChave === section.dataset.selected)
                || cards.find(card => card.dataset.fonteChave === requested)
                || cards.find(card => card.querySelector('[data-preview-url], .consulta-fonte-leitura__acoes a')) || cards[0];
            let mode = section.dataset.mode || 'analise';
            const entries = cards.map((card, i) => {
                const header = card.querySelector('.consulta-fonte-leitura > button');
                const body = header && document.getElementById(header.getAttribute('aria-controls'));
                const title = card.querySelector('[data-card-titulo]')?.textContent.trim() || card.dataset.fonteChave;
                const status = card.querySelector('.consulta-fonte-leitura__resultado')?.textContent.trim() || 'Resposta da fonte';
                const originalState = card.dataset.estadoFonte || 'informativo';
                const state = ['nao_encontrado', 'informativo'].includes(originalState) && normalize(status) === 'sem processos'
                    ? 'sem_processos' : originalState;
                const positive = ['regular', 'documento', 'sem_processos'].includes(state);
                card.dataset.estadoVisual = state;
                // Marcas institucionais preservam a placa definida pelo catálogo nos dois temas.
                header?.querySelectorAll('span[aria-hidden][style*="width:"], img').forEach(mark => {
                    const background = mark.style.getPropertyValue('background-color');
                    if (background) mark.style.setProperty('background-color', background, 'important');
                });
                if (body && !card.dataset.editorialComposed) {
                    const origin = header?.querySelector('.consulta-fonte-leitura__origem');
                    if (origin) header.querySelector('[data-card-titulo]')?.parentElement.append(origin);
                    const panoramaResult = document.createElement('span');
                    panoramaResult.className = 'consulta-mesa__panorama-result';
                    panoramaResult.textContent = status;
                    header?.querySelector(':scope > span:first-child')?.append(panoramaResult);
                    const mobileStatus = document.createElement('span');
                    mobileStatus.className = 'consulta-mesa__mobile-status';
                    mobileStatus.textContent = status;
                    if (positive) {
                        mobileStatus.classList.add('consulta-mesa__mobile-status--positivo');
                    }
                    header?.querySelector('[data-card-titulo]')?.parentElement.append(mobileStatus);
                    const reading = document.createElement('div'); reading.className = 'consulta-mesa__reading';
                    while (body.firstChild) reading.append(body.firstChild);
                    const result = card.querySelector('.consulta-fonte-leitura__resultado');
                    if (result) reading.prepend(result);
                    if (result && positive) result.classList.add('consulta-mesa__document-result');
                    if (result && ['irregular', 'atencao', 'nao_encontrado'].includes(state)) result.classList.add('consulta-mesa__status-alerta');
                    const summary = card.querySelector('.consulta-fonte-leitura__resumo');
                    const evidence = document.createElement('aside'); evidence.className = 'consulta-mesa__evidence';
                    evidence.setAttribute('aria-label', 'Documentos e autenticidade da fonte');
                    const actions = summary?.querySelector('.consulta-fonte-leitura__acoes');
                    const extraDocuments = Array.from(reading.querySelectorAll('[data-comprovante-posicao]'));
                    if ((actions && actions.children.length) || extraDocuments.length) {
                        const heading = document.createElement('h3'); heading.textContent = 'Documentos da fonte';
                        const fileIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                        fileIcon.classList.add('consulta-mesa__document-icon');
                        fileIcon.setAttribute('viewBox', '0 0 48 60'); fileIcon.setAttribute('aria-hidden', 'true');
                        fileIcon.innerHTML = '<path d="M8 2h22l10 10v46H8V2Zm22 0v12h10M15 26h18M15 34h18M15 42h12" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />';
                        const cover = document.createElement('div');
                        cover.className = 'consulta-mesa__document-cover';
                        cover.setAttribute('aria-hidden', 'true');
                        cover.append(fileIcon);
                        evidence.append(cover);
                        const name = document.createElement('p'); name.className = 'consulta-mesa__document-name';
                        name.textContent = actions?.querySelector('[data-preview-nome]')?.dataset.previewNome || title;
                        evidence.append(heading, name);
                        if (actions) evidence.append(actions);
                        extraDocuments.forEach(document => evidence.append(document));
                        body.dataset.hasEvidence = 'true';
                    }
                    if (summary) {
                        summary.querySelector('.consulta-fonte-leitura__datas')?.remove();
                        // A mensagem completa já está no corpo. O formulário de entrada permanece acessível.
                        summary.querySelector(':scope > p')?.remove();
                        if (summary.querySelector('form')) reading.prepend(summary); else summary.remove();
                    }
                    body.append(reading);
                    if (evidence.children.length) body.append(evidence);
                    reading.querySelectorAll('.consulta-mesa__parametros').forEach(params => body.append(params));
                    card.dataset.editorialComposed = 'true';
                }
                const option = document.createElement('option'); option.value = String(i); option.textContent = title + ' · ' + status; mobile.append(option);
                const button = document.createElement('button'); button.type = 'button';
                const icon = header?.querySelector('[aria-hidden="true"][style*="width:"]');
                if (icon) button.append(icon.cloneNode(true));
                const text = document.createElement('span'); text.className = 'consulta-mesa__source-text';
                const name = document.createElement('strong'); name.textContent = title;
                const label = document.createElement('small'); label.textContent = status;
                label.classList.add('consulta-mesa__index-status');
                button.dataset.estadoVisual = state;
                if (positive) label.classList.add('consulta-mesa__index-status--positivo');
                text.append(name, label); button.append(text); index.append(button);
                button.addEventListener('click', () => select(card));
                header?.addEventListener('click', event => {
                    event.stopImmediatePropagation(); event.preventDefault(); select(card);
                    header.focus({preventScroll: true});
                }, true);
                card.addEventListener('consulta:selecionar-fonte', () => { search.value = ''; select(card); });
                return {card, header, body, button, option, search: normalize(title + ' ' + status)};
            });
            function select(card) { selected = card; mode = 'analise'; search.value = ''; render(); }
            function render() {
                const query = normalize(search.value.trim());
                const matches = entries.filter(entry => entry.search.includes(query));
                section.classList.toggle('consulta-mesa--buscando', Boolean(query));
                section.dataset.mode = mode; section.dataset.selected = selected.dataset.fonteChave;
                mobile.value = String(cards.indexOf(selected));
                section.querySelectorAll('.consulta-mesa__modes [role=tab]').forEach(button => {
                    const active = button.dataset.mode === mode;
                    button.id = pane.id + '-tab-' + button.dataset.mode;
                    button.setAttribute('aria-controls', pane.id);
                    if (active) pane.setAttribute('aria-labelledby', button.id);
                    button.setAttribute('aria-selected', String(active)); button.tabIndex = active ? 0 : -1;
                });
                entries.forEach(entry => {
                    const visible = matches.includes(entry);
                    entry.button.hidden = !visible; entry.option.hidden = !visible;
                    entry.button.setAttribute('aria-current', String(entry.card === selected));
                    entry.card.hidden = mode === 'analise' ? entry.card !== selected : !visible;
                    entry.body?.classList.remove('hidden');
                    entry.header?.setAttribute('aria-expanded', String(mode === 'analise' && entry.card === selected));
                    const label = entry.header?.querySelector('[data-toggle-ver]');
                    if (label) label.textContent = mode === 'panorama' ? 'Ler resposta' : 'Fonte selecionada';
                });
                section.querySelector('.consulta-mesa__empty').hidden = matches.length !== 0;
                if (mode === 'analise') preparePreview(selected);
            }
            mobile.addEventListener('change', () => select(cards[Number(mobile.value)]));
            search.addEventListener('input', render);
            const tabs = Array.from(section.querySelectorAll('.consulta-mesa__modes [role=tab]'));
            tabs.forEach(button => {
                button.addEventListener('click', () => { mode = button.dataset.mode; render(); });
                button.addEventListener('keydown', event => {
                    if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
                    event.preventDefault(); const next = event.key === 'Home' ? tabs[0] : event.key === 'End' ? tabs.at(-1) : tabs.find(tab => tab !== button);
                    next.click(); next.focus();
                });
            });
            index.addEventListener('keydown', event => {
                if (!['ArrowUp','ArrowDown','Home','End'].includes(event.key)) return;
                const buttons = entries.map(entry => entry.button).filter(button => !button.hidden);
                if (!buttons.length) return;
                event.preventDefault(); const current = buttons.indexOf(document.activeElement);
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (current + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length;
                buttons[next].focus(); buttons[next].click();
            });
            cards.forEach(card => mosaic.append(card));
            mosaic.querySelectorAll('.consulta-fontes-mosaic-column').forEach(column => column.remove());
            render();
        });
    }
    window.initConsultaMesa = init;
    init();
    new MutationObserver(records => {
        previewObservers.forEach((observer, cover) => {
            if (!cover.isConnected) { observer.disconnect(); previewObservers.delete(cover); }
        });
        if (records.some(record => Array.from(record.addedNodes).some(node => node.nodeType === 1 && (node.matches?.('.consulta-ficha, .consulta-fontes-mosaic') || node.querySelector?.('.consulta-ficha, .consulta-fontes-mosaic'))))) init();
    }).observe(document.body, {childList: true, subtree: true});
})();

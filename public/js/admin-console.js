(function () {
    if (window.__adminConsole) return;
    window.__adminConsole = true;
    let request = null;
    let generation = 0;
    const close = () => {
        generation++;
        request?.abort();
        const grid = document.querySelector('[data-ac-grid]');
        const panel = grid?.querySelector('[data-ac-context]');
        if (panel) { panel.hidden = true; panel.innerHTML = ''; }
        if (grid) grid.dataset.selected = 'false';
        const url = new URL(location.href);
        ['conta', 'pessoa', 'item'].forEach(key => url.searchParams.delete(key));
        history.pushState({}, '', url);
        document.querySelector('[data-ac-select][aria-current=true]')?.focus();
    };
    document.addEventListener('click', async event => {
        if (event.target.closest('[data-ac-close]')) {event.preventDefault(); close(); return;}
        const link = event.target.closest('[data-ac-select]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button) return;
        const grid = link.closest('[data-ac-grid]');
        const panel = grid?.querySelector('[data-ac-context]');
        if (!panel) return;
        event.preventDefault();
        event.stopPropagation();
        request?.abort();
        request = new AbortController();
        const token = ++generation;
        grid.querySelectorAll('[data-ac-select]').forEach(l => l.setAttribute('aria-current',String(l === link)));
        grid.dataset.selected = 'true';
        panel.hidden = false;
        panel.setAttribute('aria-busy', 'true');
        panel.innerHTML = '<p class="ac-loading" role="status">Carregando contexto…</p>';
        history.pushState({}, '', link.href);
        try {
            const response = await fetch(`/app/admin/contexto/${encodeURIComponent(link.dataset.acSelect)}/${encodeURIComponent(link.dataset.id)}`, {signal:request.signal, headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}});
            if (!response.ok) throw Error(`Não foi possível abrir o contexto (${response.status}).`);
            const html = await response.text();
            if (token !== generation || !panel.isConnected) return;
            panel.innerHTML = html;
            panel.querySelector('[data-ac-focus]')?.focus({preventScroll:true});
        } catch (error) {
            if (error.name !== 'AbortError' && token === generation && panel.isConnected) {
                panel.innerHTML = '<p class="ac-error" role="alert">Contexto indisponível. Selecione novamente para tentar.</p><button data-admin-button="secondary" class="ac-btn" data-ac-close>Voltar à lista</button>';
            }
        } finally { if (token === generation) panel.removeAttribute('aria-busy'); }
    }, true);
    window.addEventListener('admin:buscar', () => document.dispatchEvent(new KeyboardEvent('keydown',{key:'k',ctrlKey:true,bubbles:true})));
    document.addEventListener('spa:navegou', () => {generation++; request?.abort();});
})();
(function(){
    if(window.__adminSources)return;window.__adminSources=true;
    let abort=null,version=0,previous=null;
    async function source(line,push=true){
        const url=line.querySelector('[data-edicao-url]')?.dataset.edicaoUrl;
        if(!url)return;
        previous=line.querySelector('summary');abort?.abort();abort=new AbortController();const token=++version;
        let panel=document.querySelector('[data-af-context]');
        if(!panel){panel=document.createElement('aside');panel.className='af af-context';panel.dataset.afContext='';panel.setAttribute('aria-label','Gestão da fonte selecionada');line.closest('.admin-page').append(panel);}
        panel.hidden=false;panel.innerHTML='<button data-admin-button="secondary" class="ac-btn" data-af-close>← Voltar às fontes</button><p role="status">Carregando fonte…</p>';
        if(push){const target=new URL(location.href);target.searchParams.set('fonte',line.dataset.fonte);history.pushState({},'',target);}
        try{const endpoint=new URL(url,location.origin);new URL(location.href).searchParams.forEach((v,k)=>endpoint.searchParams.set(k,v));endpoint.searchParams.set('_console','1');const response=await fetch(endpoint,{signal:abort.signal,headers:{'X-Requested-With':'XMLHttpRequest',Accept:'text/html'}});if(!response.ok)throw Error(response.status);const html=await response.text();if(token!==version||!panel.isConnected)return;panel.innerHTML='<button data-admin-button="secondary" class="ac-btn" data-af-close>← Voltar às fontes</button><h2 tabindex="-1">Gestão da fonte</h2>'+html;panel.querySelector('h2').focus();}
        catch(error){if(error.name!=='AbortError'&&token===version)panel.innerHTML='<button data-admin-button="secondary" class="ac-btn" data-af-close>Voltar às fontes</button><p role="alert">Fonte indisponível. Selecione novamente para tentar.</p>';}
    }
    document.addEventListener('click',event=>{
        if(event.target.closest('[data-af-close]')){abort?.abort();version++;document.querySelector('[data-af-context]').hidden=true;const url=new URL(location.href);url.searchParams.delete('fonte');history.pushState({},'',url);previous?.focus();return;}
        const summary=event.target.closest('[data-fonte] > summary');if(!summary)return;
        event.preventDefault();event.stopPropagation();source(summary.closest('[data-fonte]'));
    },true);
    function restore(){abort?.abort();version++;const key=new URL(location.href).searchParams.get('fonte');const line=key&&document.querySelector('[data-fonte="'+CSS.escape(key)+'"]');if(line)source(line,false);}
    document.addEventListener('spa:navegou',restore);restore();
})();
(function(){
    if(window.__adminConfirm)return;window.__adminConfirm=true;
    const accepted=new WeakSet();let dialog=null;
    document.addEventListener('submit',event=>{
        const form=event.target.closest('form[data-ac-confirm]');if(!form)return;
        if(accepted.has(form)){accepted.delete(form);return;}
        event.preventDefault();const submitter=event.submitter;
        if(!dialog){dialog=document.createElement('dialog');dialog.className='ac ac-card ac-confirm';dialog.innerHTML='<h2>Confirmar decisão</h2><p data-confirm-text></p><div class="ac-actions"><button data-admin-button="secondary" class="ac-btn" data-confirm-cancel>Cancelar</button><button data-admin-button="primary" class="ac-btn ac-primary" data-confirm-ok>Confirmar</button></div>';document.body.append(dialog);}
        dialog.querySelector('[data-confirm-text]').textContent=form.dataset.acConfirm;
        dialog.querySelector('[data-confirm-cancel]').onclick=()=>dialog.close();
        dialog.querySelector('[data-confirm-ok]').onclick=()=>{dialog.close();accepted.add(form);form.requestSubmit(submitter);};
        dialog.showModal();dialog.querySelector('[data-confirm-cancel]').focus();
    });
})();

// Usa o conteúdo já autorizado e renderizado, inclusive fichas e painéis carregados por AJAX.
(function () {
    const limparTexto = texto => (texto || '').replace(/\s+/g, ' ').trim();
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    document.addEventListener('beforetoggle', event => {
        const menu = event.target;
        if (event.newState !== 'open' || !menu.matches('[data-admin-local-nav] .sidebar__flyout')) return;
        const busca = menu.querySelector('[data-admin-local-search]');
        const resultados = menu.querySelector('[data-admin-local-results]');
        const destinos = [];
        const vistos = new Set();
        const app = document.getElementById('app');
        for (const el of app.querySelectorAll('h2, h3, details > summary, a[href], form[data-admin-action-form]')) {
            if (el.closest('[hidden], dialog:not([open]), [aria-hidden="true"], .sr-only') || !el.getClientRects().length) continue;
            const link = el.matches('a');
            if (link && (el.origin !== location.origin || !el.pathname.startsWith('/app/') || el.hasAttribute('download'))) continue;
            if (el.closest('nav[aria-label^="Telas de "]')) continue;
            const texto = el.matches('form') ? el.querySelector('label, button[type="submit"]')?.textContent : el.getAttribute('aria-label') || el.textContent.trim() || el.title;
            let nome = limparTexto(texto);
            if (!nome) continue;
            const linha = el.closest('tr');
            const registro = limparTexto(linha?.querySelector('th, td')?.textContent);
            if (link && registro && !registro.includes(nome)) nome += ' · ' + registro.slice(0, 90);
            const chave = link ? el.href : nome;
            if (vistos.has(chave)) continue;
            vistos.add(chave);
            destinos.push({el, link, nome, termo: normalizar(nome)});
        }
        busca.value = '';
        function listar() {
            const termo = normalizar(busca.value.trim());
            const fragmento = document.createDocumentFragment();
            for (const destino of destinos.filter(item => item.termo.includes(termo))) {
                const botao = document.createElement('button');
                botao.type = 'button';
                botao.className = 'sidebar__group-menu-item';
                botao.textContent = destino.nome;
                botao.onclick = () => {
                    menu.hidePopover();
                    if (matchMedia('(max-width: 767px)').matches) window.closeSidebarDrawer?.();
                    if (destino.link) { destino.el.click(); return; }
                    if (destino.el.matches('summary') && !destino.el.parentElement.open) destino.el.click();
                    const foco = destino.el.querySelector('input:not([type="hidden"]), select, textarea') || destino.el;
                    if (!foco.matches('input, select, textarea, [tabindex]')) foco.tabIndex = -1;
                    foco.focus({preventScroll:true});
                    destino.el.scrollIntoView({block:'center'});
                };
                fragmento.append(botao);
            }
            if (!fragmento.childElementCount) fragmento.append('Nenhum destino encontrado.');
            resultados.replaceChildren(fragmento);
        }
        busca.oninput = listar;
        listar();
    }, true);
})();

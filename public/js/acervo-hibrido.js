(function () {
    'use strict';
    if(!window.__acervoLimpaLogout){
        window.__acervoLimpaLogout=true;
        // O shell sobrevive às trocas de tela; limpar também quando o logout ocorre em outra view.
        document.addEventListener('submit',e=>{
            if(!e.target.action?.includes('/logout'))return;
            try{Object.keys(sessionStorage).filter(k=>k.startsWith('acervo:rascunho:')).forEach(k=>sessionStorage.removeItem(k));}catch(_){}
        });
    }
    window.initAcervoHibrido = function () {
        const page = document.querySelector('.acervo-hibrido');
        const box = document.querySelector('[data-acervo-cadastro]');
        if (!page || !box || page._hibrido) return;
        page._hibrido = true;
        const lifetime = new AbortController();
        const body = box.querySelector('[data-cadastro-corpo]');
        const message = box.querySelector('[data-cadastro-mensagem]');
        const next = box.querySelector('[data-cadastro-avancar]');
        const back = box.querySelector('[data-cadastro-voltar]');
        const money = n => Number(n).toLocaleString('pt-BR', {style:'currency',currency:'BRL'});
        const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        let options, step = 'parte', selected = '', destinations = [], days, quote, busy = false, timer, version = 0, uncertain = false, restoring = false;
        const storage = 'acervo:rascunho:' + page.dataset.acervoUsuario;
        const on = (el, event, fn) => el?.addEventListener(event, fn, {signal:lifetime.signal});
        const observer = new MutationObserver(() => { if (!page.isConnected) dispose(); });
        function dispose() { lifetime.abort(); version++; clearTimeout(timer); observer.disconnect(); }
        observer.observe(document.body, {childList:true,subtree:true});
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.acervoHibrido = dispose;
        function notice(text, error = false) { if (lifetime.signal.aborted || !page.isConnected) return; message.textContent = text; message.setAttribute('role', error ? 'alert' : 'status'); }
        async function api(url, payload) {
            const response = await fetch(url, {method:payload ? 'POST':'GET', credentials:'same-origin',signal:AbortSignal.any([lifetime.signal, AbortSignal.timeout(30000)]),
                headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]')?.content || ''},
                ...(payload ? {body:JSON.stringify(payload)} : {})});
            const result = await response.json().catch(() => ({}));
            if (!response.ok) { const error = new Error([401,419].includes(response.status) ? 'Sua sessão expirou. Entre novamente antes de continuar.' : result.erro || result.message || 'Não foi possível concluir. Tente novamente.'); error.status = response.status; throw error; }
            return result;
        }
        function draft() { try { sessionStorage.setItem(storage, JSON.stringify({selected,destinations,days,pending:uncertain ? quote?.token : null})); } catch (_) {} }
        function clearDraft() { try { sessionStorage.removeItem(storage); } catch (_) {} }
        function urlState(value, replace = false) { if(restoring || lifetime.signal.aborted || !page.isConnected)return;const u = new URL(location.href); const before=u.href; if (value) u.searchParams.set('cadastro',value); else u.searchParams.delete('cadastro'); if(u.href!==before)history[replace?'replaceState':'pushState'](history.state,'',u); }
        function payload() { return {alvos:[selected],destinos:destinations,frequencia_dias:Number(days)}; }
        function identity() { const p = options?.partes.find(p => p.chave === selected); return p ? `<div class="acervo-cadastro__identidade"><strong>${esc(p.nome)}</strong><p>${esc(p.tipo)} · ${esc(p.documento_formatado)}</p></div>` : ''; }
        function render() {
            if (lifetime.signal.aborted || !page.isConnected) return;
            draft(); urlState(step === 'resultado' ? 'resultado' : step);
            next.disabled = busy; back.disabled = busy || uncertain;
            box.querySelector('[data-cadastro-sair]').disabled = busy || uncertain;
            box.querySelectorAll('[data-etapa]').forEach(b => { b.setAttribute('aria-current',b.dataset.etapa === step ? 'step':'false'); b.disabled = busy || uncertain || (b.dataset.etapa !== 'parte' && !selected) || (b.dataset.etapa === 'revisao' && !quote); });
            back.hidden = step === 'parte' || step === 'resultado'; next.hidden = step === 'resultado';
            box.querySelector('h2').textContent = ({parte:'Quem você quer monitorar?',cobertura:'Onde acompanhar esta parte?',revisao:'Revise seu monitoramento',enviando:'Ativando monitoramento…',resultado:'Resultado da ativação'})[step];
            if(uncertain){next.textContent='Conferir ativação';next.disabled=busy;next.hidden=false;back.hidden=true;body.innerHTML=identity()+'<p>Confira o resultado do envio anterior. Esta ação apenas lê o recibo, sem enviar outra contratação.</p>';return;}
            if (step === 'parte') {
                next.textContent = 'Escolher cobertura'; next.disabled = busy || !selected || !options?.habilitada;
                body.innerHTML = '<label>Buscar no seu cadastro<input type="search" data-buscar-parte placeholder="Nome, CPF ou CNPJ"></label><div class="acervo-cadastro__lista">' + (options?.partes || []).map(p => `<label class="acervo-cadastro__opcao" data-parte-texto="${esc(p.nome+' '+p.documento+' '+p.documento_formatado)}"><input type="radio" name="acervo-parte" value="${esc(p.chave)}" ${selected===p.chave?'checked':''}><span>${esc(p.nome)}<small>${esc(p.tipo)} · ${esc(p.documento_formatado)}</small></span></label>`).join('') + '</div><p data-sem-partes hidden>Nenhuma parte encontrada. Cadastre a parte antes de contratar a vigilância.</p><a href="/app/clientes" data-link>Ir ao cadastro de clientes →</a>';
                if (!options?.partes.length) body.querySelector('[data-sem-partes]').hidden = false;
            } else if (step === 'cobertura') {
                next.textContent = 'Revisar monitoramento'; next.disabled = busy || !destinations.length;
                body.innerHTML = identity() + `<p>${options.cota.disponiveis} de ${options.cota.limite} vagas semanais disponíveis na conta. A inclusão depende do destino e da frequência; confira o valor efetivo na revisão.</p><label>Buscar tribunal e grau<input type="search" data-buscar-destino></label><div class="acervo-cadastro__lista">` + options.destinos.map(d => {
                    const active = options.existentes.includes(selected+'|'+d.chave);
                    return `<label class="acervo-cadastro__opcao" data-destino-texto="${esc(d.rotulo)}"><input type="checkbox" value="${esc(d.chave)}" data-destino ${active?'disabled':''} ${destinations.includes(d.chave)?'checked':''}><span>${esc(d.rotulo)}${active?'<small>Já contratado · gerencie em Vigilância</small>':''}</span></label>`;
                }).join('') + '</div><p data-sem-destinos hidden>Nenhum destino disponível neste filtro.</p><label>Frequência de busca<select data-cadencia>' + options.cadencias.map(c => `<option value="${c.dias}" ${Number(days)===c.dias?'selected':''}>${esc(c.rotulo)}</option>`).join('') + '</select></label>';
                body.querySelector('[data-sem-destinos]').hidden = options.destinos.length > 0;
            } else if (step === 'revisao') {
                next.textContent = uncertain ? 'Conferir ativação' : 'Ativar monitoramento'; next.disabled = busy || (!uncertain && !quote?.novas);
                body.innerHTML = identity() + '<div class="acervo-cadastro__lista">' + quote.linhas.map(l => `<div class="acervo-cadastro__opcao"><span>${esc(l.rotulo)}<small>${l.estado==='recusada'?esc(l.motivo):l.estado==='existente'?'Já contratado; sem nova cobrança':l.inclusa?'Incluída no plano':l.por_verificacao?money(l.preco_verificacao)+'/verificação':money(l.mensal)+'/mês'}</small></span></div>`).join('') + `</div><dl><dt>Frequência</dt><dd>${esc(quote.cadencia)}</dd><dt>Combinações novas</dt><dd>${quote.novas}</dd><dt>Incluídas no plano</dt><dd>${quote.incluidas}</dd><dt>${quote.por_verificacao?'Estimativa mensal':'Valor recorrente novo'}</dt><dd>${money(quote.mensal_novo)}/mês</dd><dt>${quote.por_verificacao?'Primeira rodada':'Primeiro ciclo'}</dt><dd>${money(quote.primeiro_ciclo)}</dd><dt>Saldo atual</dt><dd>${money(quote.saldo)}</dd></dl><p>${quote.por_verificacao?'Cada verificação usa o preço avulso vigente para sua conta; o total do mês depende das consultas realizadas.':'O primeiro ciclo é cobrado pelo processamento inicial.'} Sem saldo ou com origem indisponível, aplicam-se as pausas do serviço; ativação não significa busca concluída.</p><label class="acervo-cadastro__opcao"><input type="checkbox" data-aceite><span>Conferi a parte, a cobertura e os valores e autorizo esta contratação, inclusive as combinações incluídas no plano.</span></label>`;
            }
            if(busy)body.querySelectorAll('input,select,button').forEach(el=>el.disabled=true);
        }
        async function loadCoverage() {
            busy = true; quote = null; const v = ++version; render(); notice('Conferindo cobertura…');
            try { const data = await api(box.dataset.opcoes+'?alvo='+encodeURIComponent(selected)); if(v!==version)return; options=data; destinations=destinations.filter(d=>data.destinos.some(x=>x.chave===d)&&!data.existentes.includes(selected+'|'+d)); step='cobertura';notice(''); }
            catch(e) { if(e.name!=='AbortError')notice(e.message,true); }
            finally { if(v===version){busy=false;render();} }
        }
        async function review() {
            busy=true;quote=null;const v=++version;render();notice('Calculando valores atuais…');
            try { const data=await api(box.dataset.previa,payload());if(v!==version)return;if(!Number.isFinite(data.mensal_novo)||!Number.isFinite(data.primeiro_ciclo)||!data.token)throw Error('Orçamento indisponível. Tente novamente.');quote=data;step='revisao';notice(data.novas?'':'Todas as combinações já estão contratadas ou indisponíveis. Gerencie as existentes em Vigilância.'); }
            catch(e){if(e.name!=='AbortError')notice(e.message,true);}
            finally{if(v===version){busy=false;render();}}
        }
        async function poll(tab, attempt=0) {
            if(!page.isConnected||attempt>120)return;
            try {const r=await api(box.dataset.status+'?tab='+encodeURIComponent(tab));const p=body.querySelector('[data-linha-base]');if(!p)return;p.textContent=r.estado==='ausente'?'A busca inicial está na fila ou seu progresso não está mais disponível. Consulte o acervo ou a gestão.':`${r.mensagem||'Busca inicial em andamento'} · ${r.feitos||0}/${r.total||0} · ${r.achados||0} processos encontrados`;if(['concluido','erro'].includes(r.estado)||(r.estado==='ausente'&&attempt>=12))return;timer=setTimeout(()=>poll(tab,attempt+1),2500);}
            catch(e){if(e.name!=='AbortError')notice('Não foi possível atualizar a busca inicial. A ativação já foi registrada; consulte a gestão.',true);}
        }
        function result(r) {uncertain=false;busy=false;step='resultado';clearDraft();render();clearDraft();notice(`${r.criadas} monitoramentos ativados · ${r.ja_ativas} já existentes · ${r.falhas.length} recusados.`);body.innerHTML=`<p>${r.por_verificacao?'Estimativa mensal':'Valor recorrente novo'}: ${money(r.mensal_novo)}/mês.</p>`+r.falhas.map(f=>`<p>${esc(f.tribunal)} · ${f.grau}º grau: ${esc(f.motivo)}</p>`).join('')+'<p data-linha-base>Monitoramento ativado não significa busca inicial concluída.</p>';if(r.tab_id)poll(r.tab_id);}
        async function activate() {
            if(!uncertain&&!body.querySelector('[data-aceite]')?.checked){notice('Confirme o aceite antes de ativar.',true);return;}
            busy=true;render();notice(uncertain?'Conferindo o resultado do envio anterior…':'Ativando monitoramento…');
            try {if(uncertain){const receipt=await api(box.dataset.recibo+'?token='+encodeURIComponent(quote.token));if(receipt.estado==='nao_confirmado'){notice('Envio ainda não confirmado. Confira novamente ou consulte a gestão antes de tentar outra contratação.',true);return;}result(receipt);}else{uncertain=true;draft();result(await api(box.dataset.ativar,{...payload(),previa_token:quote.token,aceite:true}));}}
            catch(e){if(e.name==='AbortError')return;if(e.status===409){uncertain=false;quote=null;step='cobertura';notice(e.message,true);}else if(e.status&&e.status<500){uncertain=false;notice(e.message,true);}else{uncertain=true;notice('A resposta não chegou. Confira a ativação para evitar um novo envio.',true);}}
            finally{busy=false;if(step!=='resultado')render();}
        }
        async function start(alvo, restore = false) {
            if(busy||uncertain)return;
            restoring=restore;
            if(!box.hidden&&selected&&alvo&&alvo!==selected&&!await window.confirmarAcao('Descartar este rascunho e escolher outra parte?','Descartar'))return;
            box.hidden=false; page.querySelector('[data-acervo-resumo]')?.setAttribute('hidden','');page.querySelectorAll('[data-grupo-corpo]').forEach(e=>e.classList.add('hidden'));
            if(!page.contains(box))page.prepend(box);
            busy=true;notice('Carregando seu cadastro…');
            let saved;const requested=new URL(location.href).searchParams.get('cadastro');
            try{const stored=JSON.parse(sessionStorage.getItem(storage));if(restore||stored?.pending)saved=stored;}catch(_){}
            try {options=await api(box.dataset.opcoes);selected=alvo||'';destinations=[];days=options.padrao;quote=null;step='parte';if(saved&&options.partes.some(p=>p.chave===saved.selected)){selected=saved.selected;destinations=saved.destinations||[];days=saved.days||days;}if(!options.habilitada)notice('A vigilância de partes está indisponível no momento.',true);else notice('');}
            catch(e){notice(e.message,true);}
            finally{busy=false;render();box.querySelector('h2').focus();box.scrollIntoView({block:'start'});}
            if(saved?.pending){quote={token:saved.pending};step='revisao';uncertain=true;busy=false;render();await activate();restoring=false;urlState(step,true);return;}
            if(restore&&selected&&['cobertura','revisao'].includes(requested)){await loadCoverage();if(requested==='revisao'&&destinations.length)await review();}
            restoring=false;urlState(step,restore);
        }
        async function close() {if(busy||uncertain)return false;if(step!=='resultado'&&selected&&!await window.confirmarAcao('Descartar o rascunho e voltar ao acervo?','Descartar'))return false;box.hidden=true;quote=null;selected='';clearDraft();urlState('');page.querySelector('[data-acervo-resumo]')?.removeAttribute('hidden');return true;}
        on(next,'click',()=>{if(busy)return;if(step==='parte')loadCoverage();else if(step==='cobertura')review();else if(step==='revisao')activate();});
        on(back,'click',()=>{if(busy||uncertain)return;quote=null;step=step==='revisao'?'cobertura':'parte';render();});
        on(box.querySelector('[data-cadastro-sair]'),'click',close);
        on(box,'click',e=>{const b=e.target.closest('[data-etapa]');if(!b||b.disabled)return;if(b.dataset.etapa==='revisao')review();else if(b.dataset.etapa==='cobertura')loadCoverage();else{quote=null;step=b.dataset.etapa;render();}});
        on(body,'change',e=>{if(e.target.name==='acervo-parte'){selected=e.target.value;destinations=[];quote=null;next.disabled=!options.habilitada;draft();}if(e.target.matches('[data-destino]')){destinations=[...body.querySelectorAll('[data-destino]:checked')].map(e=>e.value);quote=null;next.disabled=!destinations.length;draft();}if(e.target.matches('[data-cadencia]')){days=Number(e.target.value);quote=null;draft();}});
        on(body,'input',e=>{const part=e.target.matches('[data-buscar-parte]');if(!part&&!e.target.matches('[data-buscar-destino]'))return;const attr=part?'parteTexto':'destinoTexto';const q=e.target.value.toLocaleLowerCase();let count=0;body.querySelectorAll(part?'[data-parte-texto]':'[data-destino-texto]').forEach(row=>{row.hidden=!row.dataset[attr].toLocaleLowerCase().includes(q);if(!row.hidden)count++;});body.querySelector(part?'[data-sem-partes]':'[data-sem-destinos]').hidden=count>0;});
        // Captura antes do listener legado para que trocar de parte respeite o rascunho.
        page.addEventListener('click',e=>{const launch=e.target.closest('[data-monitorar-parte]');if(launch){e.preventDefault();start(launch.dataset.monitorarParte||page.dataset.acervoAlvo);return;}if(e.target.closest('[data-abrir-grupo],[data-voltar-clientes]')){if(!box.hidden){const alvo=e.target;e.stopImmediatePropagation();e.preventDefault();close().then(ok=>{if(ok)alvo.click();});return;}const all=!!e.target.closest('[data-voltar-clientes]');page.querySelector('[data-acervo-resumo]')?.toggleAttribute('hidden',!all);const key=e.target.closest('[data-abrir-grupo]')?.dataset.abrirGrupo||'';page.dataset.acervoAlvo=key;const select=page.querySelector('[data-carteira-seletor]');if(select)select.value=key;}},{capture:true,signal:lifetime.signal});
        on(page.querySelector('[data-carteira-busca]'),'input',e=>{const q=e.target.value.toLocaleLowerCase();page.querySelectorAll('.acervo-clientes__nav [data-abrir-grupo]').forEach(b=>b.hidden=!b.textContent.toLocaleLowerCase().includes(q));});
        on(page.querySelector('[data-carteira-seletor]'),'change',e=>{const b=[...page.querySelectorAll('.acervo-clientes__nav [data-abrir-grupo]')].find(b=>b.dataset.abrirGrupo===e.target.value);(b||page.querySelector('[data-voltar-clientes]'))?.click();});
        on(page,'click',e=>{if(!e.target.closest('[data-abrir-grupo],[data-voltar-clientes]')||!box.hidden)return;const u=new URL(location.href);const key=page.dataset.acervoAlvo;if(key&&key!=='sem-vinculo')u.searchParams.set('alvo',key);else u.searchParams.delete('alvo');history.replaceState(history.state,'',u);
            // A parte é escolhida localmente: os links do servidor precisam acompanhar a escolha.
            page.querySelectorAll('[data-acervo-visoes] a').forEach(link=>{const destination=new URL(link.href);if(key&&key!=='sem-vinculo')destination.searchParams.set('alvo',key);else destination.searchParams.delete('alvo');link.href=destination.href;});
        });
        const target=page.dataset.acervoAlvo;
        if(target)[...page.querySelectorAll('.acervo-clientes__nav [data-abrir-grupo]')].find(b=>b.dataset.abrirGrupo===target)?.click();
        if(new URL(location.href).searchParams.has('cadastro'))start(target,true);
    };
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',window.initAcervoHibrido);else window.initAcervoHibrido();
    document.addEventListener('spa:navegou', window.initAcervoHibrido);
})();

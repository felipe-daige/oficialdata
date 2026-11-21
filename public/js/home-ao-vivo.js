/* Home Ao vivo: demonstração local, catálogo vivo e busca sem PII na URL de cadastro. */
(() => {
    'use strict';
    let dispose = () => {};
    const money = value => new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}).format(value);
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    function init() {
        const home = document.querySelector('[data-home-live]');
        if (!home) { dispose(); return; }
        if (home.dataset.liveReady) return;
        dispose();
        home.dataset.liveReady = '1';
        const controller = new AbortController(), cleanups = [];
        const on = (el, event, fn, opts = {}) => el.addEventListener(event, fn, {...opts, signal: controller.signal});
        dispose = () => {controller.abort(); cleanups.forEach(f => f()); delete home.dataset.liveReady;};
        // Local journey: automatic cycle pauses while the visitor interacts.
        // Without JavaScript, the three anchor destinations remain readable in order.
        const demo = home.querySelector('[data-demonstracao]');
        if (demo) {
            const tabs = [...demo.querySelectorAll('[data-demo-aba]')];
            const panels = [...demo.querySelectorAll('[data-demo-etapa]')];
            const playback = demo.querySelector('[data-demo-pausar]');
            const motion = matchMedia('(prefers-reduced-motion: reduce)');
            const duration = 4000;
            let selected = '1', elapsed = 0, lastTick = 0, frame = 0;
            let visible = false, paused = false, motionOverride = false;
            let transition;
            demo.dataset.demoReady = '1';
            demo.querySelector('.od-demo__abas').setAttribute('role', 'tablist');
            const canRun = () => !paused && (!motion.matches || motionOverride)
                && visible && !document.hidden
                && (!demo.contains(document.activeElement) || document.activeElement === playback)
                && !demo.querySelector('[data-busca] input').value.trim();
            const tick = time => {
                if (!canRun()) { syncPlayback(); return; }
                if (lastTick) elapsed += time - lastTick;
                lastTick = time;
                if (elapsed >= duration) {
                    select(tabs[(tabs.findIndex(tab => tab.dataset.demoAba === selected) + 1) % tabs.length].dataset.demoAba);
                    return;
                }
                tabs.find(tab => tab.dataset.demoAba === selected).style.setProperty('--demo-progress', elapsed / duration);
                frame = requestAnimationFrame(tick);
            };
            const syncPlayback = () => {
                cancelAnimationFrame(frame);
                frame = 0;
                lastTick = 0;
                const stopped = paused || (motion.matches && !motionOverride);
                playback.hidden = false;
                playback.setAttribute('aria-pressed', String(stopped));
                playback.querySelector('span').textContent = stopped ? 'Reproduzir sequência' : 'Pausar sequência';
                playback.querySelector('[data-demo-simbolo]').setAttribute('d', stopped ? 'M6 3l10 7-10 7z' : 'M5 4h3v12H5zm7 0h3v12h-3z');
                demo.dataset.demoPlayback = canRun() ? 'playing' : 'paused';
                if (canRun()) frame = requestAnimationFrame(tick);
            };
            const select = (key, focus = false, animate = true) => {
                selected = key;
                elapsed = 0;
                lastTick = 0;
                transition?.cancel();
                tabs.forEach(tab => {
                    const active = tab.dataset.demoAba === key;
                    tab.style.setProperty('--demo-progress', '0');
                    tab.setAttribute('aria-selected', String(active));
                    tab.tabIndex = active ? 0 : -1;
                    if (active && focus) tab.focus({preventScroll: true});
                });
                panels.forEach(panel => {
                    const inactive = panel.dataset.demoEtapa !== key;
                    panel.hidden = inactive;
                    panel.inert = inactive;
                    panel.setAttribute('aria-hidden', String(inactive));
                });
                if (animate && !motion.matches) {
                    transition = panels.find(panel => panel.dataset.demoEtapa === key).animate(
                        [{opacity: .5, transform: 'translateY(6px)'}, {opacity: 1, transform: 'translateY(0)'}],
                        {duration: 280, easing: 'ease-out'}
                    );
                }
                syncPlayback();
            };
            tabs.forEach((tab, index) => {
                tab.setAttribute('role', 'tab');
                tab.setAttribute('aria-controls', panels[index].id);
                panels[index].setAttribute('role', 'tabpanel');
                panels[index].setAttribute('aria-labelledby', tab.id);
                panels[index].tabIndex = 0;
                on(tab, 'click', event => { event.preventDefault(); select(tab.dataset.demoAba); });
                on(tab, 'keydown', event => {
                    let next;
                    if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                    if (event.key === 'ArrowLeft') next = (index + tabs.length - 1) % tabs.length;
                    if (event.key === 'Home') next = 0;
                    if (event.key === 'End') next = tabs.length - 1;
                    if (next === undefined) return;
                    event.preventDefault(); select(tabs[next].dataset.demoAba, true);
                });
            });
            demo.querySelectorAll('[data-demo-proxima]').forEach(link => on(link, 'click', event => {
                event.preventDefault(); select(link.dataset.demoProxima, true);
            }));
            const fromHash = () => {
                const panel = panels.find(panel => '#' + panel.id === location.hash);
                if (panel || location.hash === '#consultar') select(panel?.dataset.demoEtapa || '1');
            };
            on(playback, 'click', () => {
                if (motion.matches && !motionOverride) { motionOverride = true; paused = false; }
                else paused = !paused;
                syncPlayback();
            });
            on(demo, 'focusin', syncPlayback);
            on(demo, 'focusout', () => queueMicrotask(syncPlayback));
            on(demo, 'input', syncPlayback);
            on(document, 'visibilitychange', syncPlayback);
            on(motion, 'change', () => { motionOverride = false; transition?.cancel(); syncPlayback(); });
            const observer = new IntersectionObserver(([entry]) => {
                visible = entry.isIntersecting && entry.intersectionRatio >= .15;
                syncPlayback();
            }, {threshold: [0, .15]});
            observer.observe(demo.querySelector('.od-demo__jornada'));
            cleanups.push(() => { observer.disconnect(); cancelAnimationFrame(frame); transition?.cancel(); });
            select('1', false, false); fromHash(); on(window, 'hashchange', fromHash);
        }
        const cat=home.querySelector('[data-cat2]'), json=home.querySelector('#catalogo-dados');
        if(cat&&json){
            const sources=JSON.parse(json.textContent), norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
            sources.forEach(f=>f.key=norm(`${f.n} ${f.o} ${f.g}`));
            const input=cat.querySelector('input'), results=cat.querySelector('[data-cat2-res]');
            const search=()=>{
                const q=norm(input.value.trim());results.hidden=q.length<2;if(q.length<2)return;
                const found=sources.filter(f=>q.split(/\s+/).every(t=>f.key.includes(t)));
                results.innerHTML=found.length?`<div class="cat2__res-topo"><span><strong>${found.length}</strong> fontes encontradas</span><button type="button" class="link" data-abrir="modal-catalogo">Ver no catálogo completo</button></div>${found.slice(0,6).map(f=>`<div class="cat2__item"><strong>${escape(f.n)}</strong><small>${escape(f.o||f.g)} · ${escape(f.d)}</small><span>${f.p===0?'Grátis':(f.a?'a partir de ':'')+escape(money(f.p))}</span></div>`).join('')}`:'<p class="cat2__vazio">Nenhuma fonte com esse termo. Tente o nome do órgão ou o assunto.</p>';
            };
            on(input,'input',search);cat.querySelectorAll('[data-termo]').forEach(b=>on(b,'click',()=>{input.value=b.dataset.termo;search();input.focus({preventScroll:true});}));
            search();
        }
        // `document`, não `home`: a cópia do hero (partials/home/orbita) fica FORA de
        // [data-home-live], e com escopo em `home` ela ficava sem máscara, sem selo e sem submit.
        document.querySelectorAll('form[data-busca]').forEach(form=>{
            const input=form.querySelector('input'), badge=form.querySelector('.search__badge'),hint=form.querySelector('.search__hint'),button=form.querySelector('button');
            const cpf=d=>{if(/^(\d)\1+$/.test(d))return false;for(let n=9;n<11;n++){let s=0;for(let i=0;i<n;i++)s+=+d[i]*(n+1-i);if((s*10%11)%10!==+d[n])return false;}return true;};
            const cnpj=d=>{if(/^(.)\1+$/.test(d)||!/^\w{12}\d{2}$/.test(d))return false;for(let n=12;n<14;n++){let s=0,p=n===12?5:6;for(let i=0;i<n;i++){s+=(d.charCodeAt(i)-48)*p;p=p===2?9:p-1;}const r=s%11;if((r<2?0:11-r)!==+d[n])return false;}return true;};
            const cnj=d=>{let r=0;for(const c of d.slice(0,7)+d.slice(9)+'00')r=(r*10+(+c))%97;return 98-r===+d.slice(7,9);};
            const detect=value=>{
                const v=value.trim(),d=v.replace(/[.\/\s-]/g,'').toUpperCase();
                if(!v)return {type:'vazio'};
                // Matrícula: prefixo explícito ("matrícula 12345", "mat. 12.345") ou CNM de 16 dígitos. Número
                // curto solto não vira matrícula: é o começo de um CPF sendo digitado.
                if(/^(matr[ií]cula|matr\.?|mat\.?|cnm)(\s|\.|:|#|$)/i.test(v)){const m=v.replace(/^(matr[ií]cula|matr\.?|mat\.?|cnm)\s*(n[º°o]?\.?)?\s*[:#-]?\s*/i,'');return /\d/.test(m)?{type:'matricula',ok:true}:{type:'parcial'};}
                if(/^\d{16}$/.test(d))return {type:'matricula',ok:true};
                if(/^(AC|AL|AP|AM|BA|CE|DF|ES|GO|MA|MT|MS|MG|PA|PB|PR|PE|PI|RJ|RN|RS|RO|RR|SC|SP|SE|TO)\s*[-\/]?\s*\d{3,7}$/i.test(v))return {type:'oab',ok:true};
                if(/^[0-9A-Z]{12}\d{2}$/.test(d))return {type:'cnpj',ok:cnpj(d),value:d};
                if(/^\d{11}$/.test(d))return {type:'cpf',ok:cpf(d)};
                if(/^\d{20}$/.test(d))return {type:'processo',ok:cnj(d)};
                if(/^[\p{L}\s.'-]{3,}$/u.test(v))return {type:'nome',ok:true};
                return {type:'parcial'};
            };
            const labels={cnpj:'CNPJ válido',cpf:'CPF válido',matricula:'Matrícula',processo:'Processo CNJ',oab:'OAB',nome:'Nome',parcial:'Continue digitando',vazio:''};
            const hints={cnpj:'Ficha cadastral grátis, sem cadastro. Outras fontes com a sua conta, com preço antes de confirmar.',cpf:'Veja as fontes e os preços para este CPF antes de criar conta.',matricula:'Veja visualização e certidão da matrícula, com preço, antes de criar conta.',processo:'Crie sua conta para acompanhar movimentações nos tribunais cobertos.',oab:'Crie sua conta para monitorar processos por OAB.',nome:'Busca por nome pede conta. Algumas fontes exigem finalidade declarada.',parcial:'Digite um CNPJ completo, CPF, processo, UF e número da OAB ou "matrícula 12345".',vazio:'Consulta CNPJ grátis, sem cadastro. CPF, matrícula, processo e OAB com a sua conta.'};
            const update=()=>{
                const r=detect(input.value),invalid=r.ok===false;
                badge.hidden=!labels[r.type];badge.querySelector('span:last-child').textContent=invalid?(r.type==='processo'?'Confira os dígitos do processo':`Confira os dígitos do ${r.type.toUpperCase()}`):labels[r.type];
                badge.classList.toggle('is-alerta',invalid);badge.classList.toggle('is-neutro',['nome','parcial'].includes(r.type));
                input.setAttribute('aria-invalid',String(invalid));hint.textContent=invalid?'Os dígitos verificadores não conferem. Revise o documento.':hints[r.type];
                button.disabled=invalid||['parcial','vazio'].includes(r.type);button.textContent=['cnpj','vazio'].includes(r.type)?'Consultar grátis':r.type==='processo'?'Criar conta e acompanhar':r.type==='oab'?'Criar conta e monitorar':r.type==='cpf'?'Ver consultas para este CPF':r.type==='matricula'?'Ver consultas desta matrícula':'Criar conta e consultar';
                form.dataset.tipo=r.type;return r;
            };
            on(input,'input',()=>{form.parentElement.querySelectorAll('[data-exemplo]').forEach(c=>c.setAttribute('aria-pressed','false'));update();});
            on(form,'submit',e=>{
                const r=update();e.preventDefault();if(!r.ok)return;
                if(r.type==='cnpj'){const url=new URL(form.action);url.searchParams.set('cnpj',r.value);location.assign(url.href);}
                // CPF vai por POST (nunca na URL) para a prévia de fontes e preços; a sessão leva o
                // documento até a consulta depois do cadastro. ConsultaPretendidaController.
                else if((r.type==='cpf'||r.type==='matricula')&&form.dataset.consultar){const f=document.createElement('form');f.method='POST';f.action=form.dataset.consultar;f.hidden=true;[['_token',(document.querySelector('meta[name="csrf-token"]')||{}).content||''],['documento',input.value],['tipo',r.type==='matricula'?'matricula':'documento']].forEach(([n,v])=>{const i=document.createElement('input');i.type='hidden';i.name=n;i.value=v;f.appendChild(i);});document.body.appendChild(f);f.submit();}
                else {const url=new URL(form.dataset.signup);url.searchParams.set('origem','home-'+r.type);location.assign(url.href);}
            });
            form.parentElement.querySelectorAll('[data-exemplo]').forEach(b=>on(b,'click',()=>{input.value=b.dataset.exemplo;form.parentElement.querySelectorAll('[data-exemplo]').forEach(c=>c.setAttribute('aria-pressed',String(c===b)));update();input.focus({preventScroll:true});}));update();
        });
    }
    window.initInicio=init;
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
    document.addEventListener('contentLoaded',init);
    addEventListener('pagehide',()=>dispose());addEventListener('pageshow',init);
})();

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
        const calm = matchMedia('(prefers-reduced-motion: reduce)');
        const mobile = matchMedia('(max-width: 760px)');
        dispose = () => {controller.abort(); cleanups.forEach(f => f()); delete home.dataset.liveReady;};
        // Static security-print curves: generated once, never animated on the rendering thread.
        home.querySelectorAll('[data-rosette], [data-ondas]').forEach(svg => {
            if (svg.childElementCount) return;
            const rose = svg.hasAttribute('data-rosette');
            svg.setAttribute('viewBox', rose ? '0 0 860 860' : '0 0 1200 620');
            for (let k = 0; k < (rose ? 30 : 44); k++) {
                let d = '';
                for (let i = 0; i <= (rose ? 450 : 200); i++) {
                    const t = i / 450 * Math.PI * 2, phase = k / 30 * Math.PI * 2;
                    const r = 250 + 62 * Math.sin(9*t+phase) + 26*Math.sin(23*t-phase*2)+k*1.6;
                    const x = rose ? 430+r*Math.cos(t) : i*6;
                    const y = rose ? 430+r*Math.sin(t) : k/43*620+9*Math.sin(x/38+k*.55)+5*Math.sin(x/13-k);
                    d += `${i ? 'L':'M'}${x.toFixed(1)} ${y.toFixed(1)}`;
                }
                const path = document.createElementNS('http://www.w3.org/2000/svg','path');
                path.setAttribute('d', d+(rose?'Z':'')); svg.append(path);
            }
        });
        const live = home.querySelector('[data-live]');
        if (live) {
            const rows = [...live.querySelectorAll('.live__fontes li')], data = rows.map(r => r.dataset);
            const sum = data.reduce((n,d) => n+Number(d.preco),0), positives = data.filter(d=>d.tom==='pos').length;
            const box = document.createElement('div'); box.className='cons-story';
            box.innerHTML = `<div class="cons-story__seg" aria-hidden="true">${data.map(()=>'<i><b></b></i>').join('')}</div><div class="cons-story__stage" tabindex="0" aria-label="Demonstração: toque à direita para avançar, à esquerda para voltar; deslize para trocar de fonte"><div class="cons-story__card" aria-live="off"></div></div><div class="cons-story__nav"><button type="button" data-ant>Anterior</button><span data-pos role="status"></span><button type="button" data-prox>Próxima</button></div>`;
            live.querySelector('.live__head').after(box);
            const stage=box.querySelector('.cons-story__stage'), card=box.querySelector('.cons-story__card');
            const segments=[...box.querySelectorAll('.cons-story__seg i')];
            const pause=document.createElement('button'); pause.type='button';pause.className='live__pause';pause.textContent='Pausar animação';pause.setAttribute('aria-pressed','false');
            live.append(pause);
            let index=calm.matches ? data.length : 0, elapsed=0, desktopElapsed=0, visible=false, paused=false, held=false, hovered=false, resolved=false, started=false, raf=0, last=0;
            const running=()=>visible&&!document.hidden&&!paused&&!held&&!hovered&&!calm.matches;
            const needsFrame=()=>running()&&(mobile.matches?index<data.length:desktopElapsed<5000);
            const syncPause=()=>{
                live.classList.toggle('is-paused',!running());
                pause.textContent=paused?'Retomar animação':'Pausar animação';pause.setAttribute('aria-pressed',String(paused));
                pause.hidden=calm.matches;
                if(needsFrame()&&!raf)raf=requestAnimationFrame(tick);
                if(!needsFrame()){cancelAnimationFrame(raf);raf=0;last=0;}
            };
            function updateSegments() {
                segments.forEach((s,j)=>{s.className=j<index?'is-done':j===index?'is-current':'';});
            }
            function resolve() {
                if(index>=data.length)return;
                resolved=true; card.classList.add('is-resolved');
            }
            function show(next, transition=true, manual=false) {
                const old=index;index=Math.max(0,Math.min(next,data.length));elapsed=0;resolved=false;
                stage.querySelector('.cons-story__leaving')?.remove();
                if(transition&&!calm.matches&&card.childElementCount){
                    const leaving=card.cloneNode(true);leaving.className='cons-story__card cons-story__leaving';leaving.setAttribute('aria-hidden','true');leaving.removeAttribute('aria-live');
                    leaving.style.setProperty('--slide',old>index?'6%':'-6%');stage.append(leaving);
                    leaving.animate([{transform:'translateX(0)',opacity:1},{transform:`translateX(${old>index?'6%':'-6%'})`,opacity:0}],{duration:420,easing:'cubic-bezier(.2,.7,.2,1)'}).finished.then(()=>leaving.remove());
                }
                card.classList.remove('is-resolved');
                if(index===data.length){
                    card.innerHTML=`<div class="cons-story__fim"><div class="cons-story__totais"><div><b>${data.length}</b><small>responderam</small></div><div><b>${positives}</b><small>apontamentos</small></div><div><b>${escape(money(sum))}</b><small>cobrado</small></div></div>${live.querySelector('.live__dossie').outerHTML}</div>`;
                    box.querySelector('[data-pos]').textContent='Resumo';box.querySelector('[data-prox]').textContent='Ver de novo';
                    card.classList.add('is-resolved');
                } else {
                    const d=data[index];
                    card.innerHTML=`<div class="cons-story__topo"><img src="${escape(d.logo)}" alt="" width="42" height="42"><div><strong>${escape(d.nome)}</strong><small>${escape(d.orgao)}</small></div></div><div class="cons-story__answer"><p class="cons-story__loading">Consultando ${escape(d.nome)}</p><div class="cons-story__result"><p class="cons-story__veredito" data-tom="${escape(d.tom)}">${escape(d.resultado)}</p><p class="cons-story__prova">${escape(d.prova)}</p><p class="cons-story__preco">${escape(money(+d.preco))} por esta fonte</p></div></div>`;
                    box.querySelector('[data-pos]').textContent=`${index+1} de ${data.length}`;box.querySelector('[data-prox]').textContent='Próxima';
                    if(manual||calm.matches)resolve();
                }
                box.querySelector('[data-ant]').disabled=index===0;
                updateSegments();
                if(transition&&!calm.matches)card.animate([{transform:`translateX(${old>index?'-6%':'6%'})`,opacity:0},{transform:'translateX(0)',opacity:1}],{duration:420,easing:'cubic-bezier(.2,.7,.2,1)'});
                syncPause();
            }
            function desktop() {
                let count=0, charged=0, found=0;
                rows.forEach((r,i)=>{
                    const start=250+i*260, done=desktopElapsed>=start+Number(r.dataset.tempo);
                    const state=done?'pronto':desktopElapsed>=start?'consultando':'espera';
                    if(r.dataset.estado!==state){r.dataset.estado=state;r.querySelector('.live__txt').textContent=done?r.dataset.resultado:state==='consultando'?'Consultando':'Na fila';}
                    if(done){count++;charged+=+r.dataset.preco;if(r.dataset.tom==='pos')found++;}
                });
                live.querySelector('[data-live-contagem]').textContent=`${count} de ${data.length} fontes`;
                live.querySelector('[data-live-achados]').textContent=found;
                live.querySelector('[data-live-total]').textContent=money(charged);
                live.querySelector('.live__barra i').style.setProperty('--p',count/data.length);
                live.classList.toggle('is-rodando',count<data.length);
                live.classList.toggle('is-carimbando',count===data.length);
            }
            function tick(now) {
                raf=0;
                const delta=last?Math.min(now-last,100):0;last=now;
                if(running()){
                    if(mobile.matches&&index<data.length){elapsed+=delta;if(elapsed>=650&&!resolved)resolve();if(elapsed>=2400)show(index+1);}
                    else if(!mobile.matches&&desktopElapsed<5000){desktopElapsed+=delta;desktop();}
                }
                if(needsFrame()&&!raf)raf=requestAnimationFrame(tick);
            }
            function restart(){paused=false;desktopElapsed=calm.matches?5000:0;show(0,true,calm.matches);desktop();}
            const move=dir=>{paused=true;show(index===data.length&&dir>0?0:index+dir,true,true);};
            on(box.querySelector('[data-prox]'),'click',()=>{if(index===data.length){restart();}else move(1);});
            on(box.querySelector('[data-ant]'),'click',()=>move(-1));
            on(pause,'click',()=>{paused=!paused;syncPause();});
            on(live.querySelector('[data-live-repetir]'),'click',restart);
            on(stage,'keydown',e=>{if(['ArrowLeft','ArrowRight'].includes(e.key)){e.preventDefault();move(e.key==='ArrowLeft'?-1:1);}});
            let pointer=null;
            on(stage,'pointerdown',e=>{if(e.pointerType==='mouse'&&e.button!==0)return;pointer={x:e.clientX,y:e.clientY,time:performance.now()};held=true;syncPause();});
            on(window,'pointerup',e=>{
                if(!pointer)return;
                const p=pointer;pointer=null;held=false;syncPause();
                const dx=e.clientX-p.x,dy=e.clientY-p.y;
                if(Math.abs(dx)>40&&Math.abs(dx)>Math.abs(dy))move(dx<0?1:-1);
                else if(Math.abs(dx)<12&&Math.abs(dy)<12&&performance.now()-p.time<450){const rect=stage.getBoundingClientRect();move(e.clientX-rect.left>rect.width/2?1:-1);}
            });
            on(window,'pointercancel',()=>{pointer=null;held=false;syncPause();});
            on(stage,'pointerenter',e=>{if(e.pointerType==='mouse'){hovered=true;syncPause();}});
            on(stage,'pointerleave',()=>{hovered=false;syncPause();});
            on(document,'visibilitychange',syncPause);
            const adapt=()=>{live.classList.toggle('live--story',mobile.matches);syncPause();};
            on(mobile,'change',adapt);on(calm,'change',()=>{if(calm.matches){desktopElapsed=5000;desktop();show(data.length,false);}syncPause();});
            const observer=new IntersectionObserver(entries=>{
                visible=entries[0].isIntersecting;
                if(visible&&!started){started=true;if(!calm.matches){desktopElapsed=0;desktop();show(0,false);}}
                syncPause();
            },{threshold:.12});observer.observe(live);cleanups.push(()=>observer.disconnect());
            show(index,false);adapt();cleanups.push(()=>{cancelAnimationFrame(raf);box.remove();pause.remove();});
        }
        const steps=[...home.querySelectorAll('[data-passo]')], frames=[...home.querySelectorAll('[data-quadro]')];
        const storyObserver=new IntersectionObserver(entries=>entries.forEach(e=>{
            if(!e.isIntersecting)return;
            steps.forEach(p=>p.classList.toggle('is-ativo',p===e.target));
            frames.forEach(p=>p.classList.toggle('is-ativo',p.dataset.quadro===e.target.dataset.passo));
        }),{rootMargin:'-35% 0px -40% 0px'});steps.forEach(s=>storyObserver.observe(s));cleanups.push(()=>storyObserver.disconnect());
        const cat=home.querySelector('[data-cat2]'), json=home.querySelector('#catalogo-dados');
        if(cat&&json){
            const sources=JSON.parse(json.textContent), norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
            sources.forEach(f=>f.key=norm(`${f.n} ${f.o} ${f.g}`));
            const input=cat.querySelector('input'), results=cat.querySelector('[data-cat2-res]'), groups=home.querySelector('[data-cat2-grupos]');
            const search=()=>{
                const q=norm(input.value.trim());results.hidden=q.length<2;groups.hidden=q.length>=2;if(q.length<2)return;
                const found=sources.filter(f=>q.split(/\s+/).every(t=>f.key.includes(t)));
                results.innerHTML=found.length?`<div class="cat2__res-topo"><span><strong>${found.length}</strong> fontes encontradas</span><button type="button" class="link" data-abrir="modal-catalogo">Ver no catálogo completo</button></div>${found.slice(0,6).map(f=>`<div class="cat2__item"><strong>${escape(f.n)}</strong><small>${escape(f.o||f.g)} · ${escape(f.d)}</small><span>${f.p===0?'Grátis':(f.a?'a partir de ':'')+escape(money(f.p))}</span></div>`).join('')}`:'<p class="cat2__vazio">Nenhuma fonte com esse termo. Tente o nome do órgão ou o assunto.</p>';
            };
            on(input,'input',search);cat.querySelectorAll('[data-termo]').forEach(b=>on(b,'click',()=>{input.value=b.dataset.termo;search();input.focus({preventScroll:true});}));
            search();
        }
        home.querySelectorAll('form[data-busca]').forEach(form=>{
            const input=form.querySelector('input'), badge=form.querySelector('.search__badge'),hint=form.querySelector('.search__hint'),button=form.querySelector('button');
            const cpf=d=>{if(/^(\d)\1+$/.test(d))return false;for(let n=9;n<11;n++){let s=0;for(let i=0;i<n;i++)s+=+d[i]*(n+1-i);if((s*10%11)%10!==+d[n])return false;}return true;};
            const cnpj=d=>{if(/^(.)\1+$/.test(d)||!/^\w{12}\d{2}$/.test(d))return false;for(let n=12;n<14;n++){let s=0,p=n===12?5:6;for(let i=0;i<n;i++){s+=(d.charCodeAt(i)-48)*p;p=p===2?9:p-1;}const r=s%11;if((r<2?0:11-r)!==+d[n])return false;}return true;};
            const cnj=d=>{let r=0;for(const c of d.slice(0,7)+d.slice(9)+'00')r=(r*10+(+c))%97;return 98-r===+d.slice(7,9);};
            const detect=value=>{
                const v=value.trim(),d=v.replace(/[.\/\s-]/g,'').toUpperCase();
                if(!v)return {type:'vazio'};
                if(/^(AC|AL|AP|AM|BA|CE|DF|ES|GO|MA|MT|MS|MG|PA|PB|PR|PE|PI|RJ|RN|RS|RO|RR|SC|SP|SE|TO)\s*[-\/]?\s*\d{3,7}$/i.test(v))return {type:'oab',ok:true};
                if(/^[0-9A-Z]{12}\d{2}$/.test(d))return {type:'cnpj',ok:cnpj(d),value:d};
                if(/^\d{11}$/.test(d))return {type:'cpf',ok:cpf(d)};
                if(/^\d{20}$/.test(d))return {type:'processo',ok:cnj(d)};
                if(/^[\p{L}\s.'-]{3,}$/u.test(v))return {type:'nome',ok:true};
                return {type:'parcial'};
            };
            const labels={cnpj:'CNPJ válido',cpf:'CPF válido',processo:'Processo CNJ',oab:'OAB',nome:'Nome',parcial:'Continue digitando',vazio:''};
            const hints={cnpj:'Ficha cadastral grátis, sem cadastro. Outras fontes com a sua conta, com preço antes de confirmar.',cpf:'Consultas de CPF pedem conta. Ela é grátis e não pede cartão.',processo:'Crie sua conta para acompanhar movimentações nos tribunais cobertos.',oab:'Crie sua conta para monitorar processos por OAB.',nome:'Busca por nome pede conta. Algumas fontes exigem finalidade declarada.',parcial:'Digite um CNPJ completo, CPF, processo ou UF e número da OAB.',vazio:'Consulta CNPJ grátis, sem cadastro. CPF, processo e OAB com a sua conta.'};
            const update=()=>{
                const r=detect(input.value),invalid=r.ok===false;
                badge.hidden=!labels[r.type];badge.querySelector('span:last-child').textContent=invalid?(r.type==='processo'?'Confira os dígitos do processo':`Confira os dígitos do ${r.type.toUpperCase()}`):labels[r.type];
                badge.classList.toggle('is-alerta',invalid);badge.classList.toggle('is-neutro',['nome','parcial'].includes(r.type));
                input.setAttribute('aria-invalid',String(invalid));hint.textContent=invalid?'Os dígitos verificadores não conferem. Revise o documento.':hints[r.type];
                button.disabled=invalid||['parcial','vazio'].includes(r.type);button.textContent=r.type==='cnpj'?'Consultar grátis':r.type==='processo'?'Criar conta e acompanhar':r.type==='oab'?'Criar conta e monitorar':'Criar conta e consultar';
                form.dataset.tipo=r.type;return r;
            };
            on(input,'input',()=>{form.parentElement.querySelectorAll('[data-exemplo]').forEach(c=>c.setAttribute('aria-pressed','false'));update();});
            on(form,'submit',e=>{
                const r=update();e.preventDefault();if(!r.ok)return;
                if(r.type==='cnpj'){const url=new URL(form.action);url.searchParams.set('cnpj',r.value);location.assign(url.href);}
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

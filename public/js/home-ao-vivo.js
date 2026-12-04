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
        const controller = new AbortController();
        const on = (el, event, fn, opts = {}) => el.addEventListener(event, fn, {...opts, signal: controller.signal});
        dispose = () => {controller.abort(); delete home.dataset.liveReady;};
        // "Você poderá consultar": no desktop é índice + painel (sempre um aberto, troca no hover,
        // clique ou setas); no celular é acordeão (o clique no aberto fecha). Estado no aria-expanded.
        const assuntos=home.querySelector('[data-assuntos]');
        if(assuntos){
            const botoes=[...assuntos.querySelectorAll('[data-assunto]')],lado=matchMedia('(min-width: 900px)');
            const painel=b=>document.getElementById(b.getAttribute('aria-controls'));
            const abrir=(b,alternar)=>{
                const aberto=b.getAttribute('aria-expanded')==='true';
                if(aberto&&(lado.matches||!alternar))return;
                botoes.forEach(o=>{const on=o===b&&!aberto;o.setAttribute('aria-expanded',String(on));painel(o).toggleAttribute('data-fechado',!on);});
            };
            botoes.forEach((b,i)=>{
                on(b,'click',()=>abrir(b,true));
                on(b,'pointerenter',e=>{if(lado.matches&&e.pointerType==='mouse')abrir(b,false);});
                on(b,'keydown',e=>{
                    const alvo={ArrowDown:i+1,ArrowUp:i-1,Home:0,End:botoes.length-1}[e.key];if(alvo===undefined)return;
                    e.preventDefault();const p=botoes[(alvo+botoes.length)%botoes.length];p.focus();if(lado.matches)abrir(p,false);
                });
            });
            on(lado,'change',()=>{if(lado.matches&&!botoes.some(b=>b.getAttribute('aria-expanded')==='true'))abrir(botoes[0],false);});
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

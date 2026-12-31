/* Home Ao vivo: demonstração local, catálogo vivo e busca sem PII na URL de cadastro. */
(() => {
    'use strict';
    let dispose = () => {};
    const money = value => new Intl.NumberFormat('pt-BR', {style: 'currency', currency: 'BRL'}).format(value);
    const escape = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    function ligarAbas(abas, selecionar, on) {
        let atual = Math.max(0, abas.findIndex(aba => aba.getAttribute('aria-selected') === 'true'));

        function marcar(indice) {
            atual = indice;
            abas.forEach((aba, i) => {
                aba.setAttribute('aria-selected', String(i === indice));
                aba.tabIndex = i === indice ? 0 : -1;
            });
        }

        function abrir(indice) {
            marcar(indice);
            selecionar(indice);
        }

        abas.forEach((aba, i) => {
            on(aba, 'click', () => abrir(i));
            on(aba, 'keydown', evento => {
                const destino = {
                    ArrowLeft: (i - 1 + abas.length) % abas.length,
                    ArrowRight: (i + 1) % abas.length,
                    Home: 0,
                    End: abas.length - 1,
                }[evento.key];
                if (destino === undefined) return;
                evento.preventDefault();
                abrir(destino);
                abas[destino].focus({preventScroll: true});
            });
        });

        return {marcar, abrir, atual: () => atual};
    }

    // Abertura da ficha do topo: as partículas escrevem um CPF, viram uma pessoa e pousam no avatar e
    // nos ícones. Toca uma vez por carga, quando a ficha aparece. Clique ou foco adianta a ficha.
    function abrirFicha(corpo, signal) {
        if (!corpo?.classList.contains('rede__corpo--espera')) return;
        if (!window.EstudioParticulas) { corpo.classList.remove('rede__corpo--espera'); return; }
        corpo.dataset.abertura = '1';
        corpo.querySelectorAll('.rede__achados > li').forEach((linha, i) => linha.style.setProperty('--ordem', i + 1));
        const canvas = document.createElement('canvas');
        canvas.className = 'rede__particulas';
        canvas.setAttribute('aria-hidden', 'true');
        corpo.append(canvas);
        const prazos = [], em = (ms, fn) => prazos.push(setTimeout(fn, ms));
        const fim = new AbortController();
        let particulas = null, entregue = false;

        function encerrar() {
            prazos.forEach(clearTimeout);
            fim.abort();
            observer.disconnect();
            particulas?.parar();
            canvas.remove();
            corpo.classList.remove('rede__corpo--espera', 'rede__corpo--nasce');
        }
        function entregar() {
            if (entregue) return;
            if (!particulas) { encerrar(); return; }
            entregue = true;
            prazos.forEach(clearTimeout);
            // A ficha é inclinada: a escala volta das medidas da tela para as do canvas.
            const base = canvas.getBoundingClientRect(), escala = canvas.offsetWidth / base.width;
            particulas.entregar([...corpo.querySelectorAll('.rede__avatar, .rede__icone')].map(alvo => {
                const r = alvo.getBoundingClientRect();
                return [(r.left - base.left + r.width / 2) * escala, (r.top - base.top + r.height / 2) * escala, r.width * escala / 2];
            }));
            em(420, () => {
                canvas.classList.add('rede__particulas--sai');
                corpo.classList.replace('rede__corpo--espera', 'rede__corpo--nasce');
            });
            em(1700, encerrar);
        }
        function comecar() {
            if (fim.signal.aborted) return;
            particulas = window.EstudioParticulas.montar(canvas);
            [[150, '000'], [380, '000.000'], [610, '000.000.000'], [840, '000.000.000-00']].forEach(([ms, texto]) =>
                em(ms, () => particulas.sinal({modo: 'digitando', texto})));
            em(1750, () => particulas.sinal({modo: 'tipo', tipo: 'cpf'}));
            em(3900, entregar);
        }

        const observer = new IntersectionObserver(entradas => {
            if (!entradas.some(entrada => entrada.isIntersecting)) return;
            observer.disconnect();
            Promise.resolve(document.fonts?.load('800 40px Archivo')).catch(() => {}).then(comecar);
        }, {threshold: .25});
        observer.observe(corpo);
        canvas.addEventListener('click', entregar);
        corpo.addEventListener('focusin', encerrar, {signal: fim.signal});
        signal.addEventListener('abort', encerrar, {once: true, signal: fim.signal});
    }

    function init() {
        const home = document.querySelector('[data-home-live]');
        if (!home) { dispose(); return; }
        if (home.dataset.liveReady) return;
        dispose();
        home.dataset.liveReady = '1';
        const controller = new AbortController();
        const on = (el, event, fn, opts = {}) => el.addEventListener(event, fn, {...opts, signal: controller.signal});
        dispose = () => {controller.abort(); delete home.dataset.liveReady;};
        // "Para quem": a deriva lenta das imagens só roda com a seção na tela (o CSS a deixa pausada
        // sem [data-anima]); o observer cai junto com os listeners no dispose.
        const publicos=home.querySelector('[data-publicos]');
        if(publicos&&'IntersectionObserver' in window){
            const io=new IntersectionObserver(([e])=>publicos.toggleAttribute('data-anima',e.isIntersecting));
            io.observe(publicos);controller.signal.addEventListener('abort',()=>io.disconnect(),{once:true});
        }
        // Perguntas frequentes (09/12/2026): altura animada ao abrir e fechar o <details>, com a
        // resposta entrando de leve. Movimento reduzido: o abrir nativo, sem animação.
        if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches && 'animate' in Element.prototype){
            home.querySelectorAll('.faq details').forEach(item=>{
                const resumo=item.querySelector('summary'), corpo=item.querySelector('summary + *');
                if(!resumo||!corpo)return;
                const animar=(de,para,depois)=>{
                    item.dataset.animando='1';
                    const a=item.animate({height:[de+'px',para+'px']},{duration:320,easing:'cubic-bezier(.2,.7,.2,1)'});
                    a.onfinish=a.oncancel=()=>{delete item.dataset.animando;depois();};
                };
                on(resumo,'click',e=>{
                    e.preventDefault();
                    if(item.dataset.animando)return;
                    const de=item.offsetHeight;
                    if(!item.open){
                        item.open=true;
                        animar(de,item.offsetHeight,()=>{});
                        corpo.animate([{opacity:0,transform:'translateY(-6px)'},{opacity:1,transform:'none'}],{duration:280,delay:60,easing:'ease-out',fill:'backwards'});
                    }else{
                        animar(de,resumo.offsetHeight+(item.offsetHeight-item.clientHeight),()=>{item.open=false;});
                    }
                });
            });
        }

        abrirFicha(home.querySelector('[data-rede] .rede__corpo'), controller.signal);

        // Sem o acordeão, o resumo e o PDF continuam disponíveis.
        const linhas = [...home.querySelectorAll('[data-rede-card]')].map(botao => ({
            botao,
            painel: document.getElementById(botao.getAttribute('aria-controls')),
        }));
        linhas.forEach(({botao}) => {
            botao.disabled = false;
            on(botao, 'click', () => {
                const abrir = botao.getAttribute('aria-expanded') === 'false';
                linhas.forEach(({botao: linha, painel}) => {
                    const expandida = abrir && linha === botao;
                    linha.setAttribute('aria-expanded', String(expandida));
                    painel.hidden = !expandida;
                });
            });
        });

        // "O que você descobre" (09/12/2026): seletor no estilo stories. Passa sozinho a cada 5 s
        // enquanto as abas estão na tela e ninguém tocou numa aba; com movimento reduzido, não gira.
        const descobre=home.querySelector('[data-descobre]');
        if(descobre){
            const abas=[...descobre.querySelectorAll('[data-descobre-aba]')], paineis=[...descobre.querySelectorAll('[data-descobre-painel]')];
            const reduz=window.matchMedia('(prefers-reduced-motion: reduce)');
            let atual=0, tocou=false, abasVisiveis=false, timer=null;
            const mostrar=(i,foco)=>{
                atual=i;
                abas.forEach((a,k)=>{a.setAttribute('aria-selected',String(k===i));a.tabIndex=k===i?0:-1;a.classList.remove('is-girando');});
                paineis.forEach((p,k)=>{p.toggleAttribute('data-inativo',k!==i);p.inert=k!==i;});
                if(timer!==null){void abas[i].offsetWidth;abas[i].classList.add('is-girando');}
                if(foco)abas[i].focus();
            };
            const girar=()=>{
                clearInterval(timer);
                timer=null;
                if(abasVisiveis&&!tocou&&!reduz.matches){
                    timer=setInterval(()=>mostrar((atual+1)%abas.length),5000);
                }
                mostrar(atual);
            };
            const parar=()=>{tocou=true;girar();};
            abas.forEach((a,i)=>{
                on(a,'click',()=>{parar();mostrar(i);});
                on(a,'keydown',e=>{const d={ArrowRight:1,ArrowLeft:-1,Home:-atual,End:abas.length-1-atual}[e.key];if(d!==undefined){e.preventDefault();parar();mostrar((atual+d+abas.length)%abas.length,true);}});
            });
            // Links diretos para #cat-* continuam abrindo o assunto correspondente.
            const abrirAssunto = hash => {
                const i = paineis.findIndex(p => '#' + p.id === hash);
                if (i < 0) return;
                parar();
                mostrar(i);
                return paineis[i];
            };
            const porHash = () => {
                const painel = abrirAssunto(location.hash);
                if (painel && painel !== document.activeElement) {
                    requestAnimationFrame(() => descobre.scrollIntoView({block: 'start'}));
                }
            };
            on(window,'hashchange',porHash);
            descobre.setAttribute('data-pronto','');
            mostrar(0);porHash();
            if('IntersectionObserver' in window){
                const io=new IntersectionObserver(([e])=>{
                    abasVisiveis=e.intersectionRatio>=.6;
                    girar();
                },{threshold:.6});
                io.observe(descobre.querySelector('.descobre__abas'));
                on(reduz,'change',girar);
                controller.signal.addEventListener('abort',()=>{io.disconnect();clearInterval(timer);},{once:true});
            }
        }
        const comoFunciona = home.querySelector('[data-como-funciona]');
        if (comoFunciona && 'IntersectionObserver' in window) {
            const lista = comoFunciona.querySelector('ol');
            const telas = [...lista.querySelectorAll('[data-tela]')];
            const abas = [...comoFunciona.querySelectorAll('[role="tab"]')];
            const celular = window.matchMedia('(max-width: 699px)');
            const reduz = window.matchMedia('(prefers-reduced-motion: reduce)');
            const seletor = ligarAbas(abas, indice => {
                atualizarPaineis(indice);
                telas[indice].scrollIntoView({inline: 'start', block: 'nearest', behavior: reduz.matches ? 'auto' : 'smooth'});
            }, on);

            function atualizarPaineis(indice) {
                telas.forEach((tela, i) => {
                    if (celular.matches) {
                        tela.setAttribute('role', 'tabpanel');
                        tela.setAttribute('aria-labelledby', abas[i].id);
                        tela.setAttribute('aria-hidden', String(i !== indice));
                    } else {
                        tela.removeAttribute('role');
                        tela.removeAttribute('aria-labelledby');
                        tela.removeAttribute('aria-hidden');
                    }
                });
            }

            const observer = new IntersectionObserver(entradas => {
                if (!celular.matches) return;
                const visivel = entradas.find(entrada => entrada.intersectionRatio >= .6);
                if (!visivel) return;
                // Uma troca rápida pode deixar na fila eventos de um passo que já saiu da tela.
                const centro = lista.getBoundingClientRect().left + lista.clientWidth / 2;
                const {left, right} = visivel.target.getBoundingClientRect();
                if (left > centro || right < centro) return;
                const indice = telas.indexOf(visivel.target);
                seletor.marcar(indice);
                atualizarPaineis(indice);
            }, {root: lista, threshold: .6});
            telas.forEach(tela => observer.observe(tela));
            on(comoFunciona.querySelector('.como-funciona__proximo'), 'click', () => seletor.abrir((seletor.atual() + 1) % telas.length));
            on(celular, 'change', () => atualizarPaineis(seletor.atual()));
            controller.signal.addEventListener('abort', () => {
                observer.disconnect();
                comoFunciona.removeAttribute('data-pronto');
            }, {once: true});
            comoFunciona.setAttribute('data-pronto', '');
            atualizarPaineis(seletor.atual());
        }

        const planos = home.querySelector('[data-home-planos]');
        const abasPlanos = planos ? [...planos.querySelectorAll('[data-planos-seletor] [role="tab"]')] : [];
        if (abasPlanos.length) {
            const paineis = abasPlanos.map(aba => document.getElementById(aba.getAttribute('aria-controls')));
            const celular = window.matchMedia('(max-width: 699px)');
            const seletor = ligarAbas(abasPlanos, mostrarPlano, on);

            function mostrarPlano(indice) {
                paineis.forEach((painel, i) => {
                    painel.toggleAttribute('data-inativo', i !== indice);
                    if (celular.matches) {
                        painel.setAttribute('role', 'tabpanel');
                        painel.setAttribute('aria-labelledby', abasPlanos[i].id);
                    } else {
                        painel.removeAttribute('role');
                        painel.removeAttribute('aria-labelledby');
                    }
                });
            }

            on(celular, 'change', () => mostrarPlano(seletor.atual()));
            controller.signal.addEventListener('abort', () => planos.removeAttribute('data-pronto'), {once: true});
            mostrarPlano(seletor.atual());
            planos.setAttribute('data-pronto', '');
        }

        const barraFixa = home.querySelector('[data-barra-fixa]');
        if (barraFixa && 'IntersectionObserver' in window) {
            const celular = window.matchMedia('(max-width: 699px)');
            const secoesComAcoes = home.querySelectorAll('#topo, [data-fechamento], [data-cta-final]');
            const rodape = document.querySelector('footer.od-home-footer');
            const cookies = document.getElementById('cookie-consent-banner');
            const bloqueios = [...secoesComAcoes, rodape].filter(Boolean);
            const naTela = elemento => {
                const {top, bottom} = elemento.getBoundingClientRect();
                return top < window.innerHeight && bottom > 0;
            };

            function atualizarBarra() {
                const avisoFechado = !cookies || cookies.classList.contains('hidden');
                const visivel = celular.matches && avisoFechado && !bloqueios.some(naTela);
                barraFixa.hidden = !visivel;
                document.documentElement.toggleAttribute('data-barra-fixa', visivel);
            }

            const observer = new IntersectionObserver(atualizarBarra);
            bloqueios.forEach(elemento => observer.observe(elemento));
            const avisoObserver = new MutationObserver(atualizarBarra);
            if (cookies) avisoObserver.observe(cookies, {attributes: true, attributeFilter: ['class']});
            on(celular, 'change', atualizarBarra);
            controller.signal.addEventListener('abort', () => {
                observer.disconnect();
                avisoObserver.disconnect();
                barraFixa.hidden = true;
                document.documentElement.removeAttribute('data-barra-fixa');
            }, {once: true});
            atualizarBarra();
        }

        const cat=home.querySelector('[data-cat2]'), json=home.querySelector('#catalogo-dados');
        if(cat&&json){
            const sources=JSON.parse(json.textContent), norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
            sources.forEach(f=>f.key=norm(`${f.n} ${f.o} ${f.g}`));
            const input=cat.querySelector('input'), results=cat.querySelector('[data-cat2-res]'), destaques=cat.querySelector('[data-cat2-destaques]');
            const search=()=>{
                const q=norm(input.value.trim());results.hidden=q.length<2;destaques.hidden=!results.hidden;if(results.hidden)return;
                const found=sources.filter(f=>q.split(/\s+/).every(t=>f.key.includes(t)));
                results.innerHTML=found.length?`<div class="cat2__res-topo"><span><strong>${found.length}</strong> fontes encontradas</span><button type="button" class="link" data-abrir="modal-catalogo">Ver no catálogo completo</button></div>${found.slice(0,6).map(f=>`<div class="cat2__item"><strong>${escape(f.n)}</strong><small>${escape(f.o||f.g)} · ${escape(f.d)}</small><span>${f.p===0?'Grátis':(f.a?'a partir de ':'')+escape(money(f.p))}</span></div>`).join('')}`:'<p class="cat2__vazio">Nenhuma fonte com esse termo. Tente o nome do órgão ou o assunto.</p>';
            };
            on(input,'input',search);
            // "Para quem": o público sem página própria leva à busca do catálogo já filtrada. O
            // href (#fontes-home) faz a rolagem; sem foco no campo para não abrir o teclado no celular.
            home.querySelectorAll('[data-termo-catalogo]').forEach(l=>on(l,'click',()=>{input.value=l.dataset.termoCatalogo;search();}));
            search();
        }
        // Campo de busca (`partials/home/busca`): sem uso na home desde 09/12/2026, quando a faixa
        // "Faça uma consulta agora" saiu. Fica pronto para voltar: detecta CNPJ, CPF, matrícula,
        // processo e OAB e manda cada um ao fluxo certo. `document`, não `home`, porque já morou fora.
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
